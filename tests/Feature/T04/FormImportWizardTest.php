<?php

namespace Tests\Feature\T04;

use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\FormCategory;
use App\Models\FormVersion;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Submission;
use App\Models\SubmissionImport;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class FormImportWizardTest extends T04TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('imports');
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    private function pairsCsv(string $waktu, array $pairs): string
    {
        $header = [
            'Waktu', 'Status', 'URL', 'CS - Nama', 'CS - Telepon',
            'Nama 1', 'Nilai 1', 'Nama 2', 'Nilai 2', 'Nama 3', 'Nilai 3',
            'Nama 4', 'Nilai 4', 'Nama 5', 'Nilai 5',
        ];

        $stream = fopen('php://temp', 'r+');
        $this->assertIsResource($stream);
        fwrite($stream, "sep=,\n");
        fputcsv($stream, $header, ',', '"', '');
        $row = [$waktu, 'Belum di Baca', 'www.almira-travel.com/lamarankerja', '', ''];

        foreach ($pairs as $pair) {
            $row[] = $pair[0];
            $row[] = $pair[1];
        }

        fputcsv($stream, $row, ',', '"', '');
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);
        $this->assertIsString($content);

        return $content;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    private function uploadPairFile(string $waktu, array $pairs, string $filename = 'www almira-travel com - Formulir Data - Form Lamaran Kerja (1).csv'): string
    {
        $response = $this->actingAs(User::query()->where('email', 'admin@example.test')->firstOrFail())
            ->post(route('admin.forms.import.analyze'), [
                'file' => UploadedFile::fake()->createWithContent($filename, $this->pairsCsv($waktu, $pairs)),
            ]);
        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $token = basename(parse_url($location, PHP_URL_PATH) ?? '');

        return $token;
    }

    private function makeAdmin(): User
    {
        return User::factory()->admin()->create(['email' => 'admin@example.test']);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function samplePairs(): array
    {
        return [
            ['Nama Sesuai dengan CV anda', 'Jeni ariansyah'],
            ['Nomor Whatsapp', "081282837935\t"],
            ['Email', 'jeni@example.test'],
            ['Kenapa ingin bergabung ke Almira Travel?', "1.\tAlasan satu.\n2.\tAlasan dua."],
            ['Tanggal Lahir', '14 Februari 1990'],
            ['Umur', '35'],
            ['Karya :', "Karya satu\nKarya dua"],
            ['Screenshot Test', 'berducdn.com/img/contoh.jpg'],
            ['Sebutkan Nominal Angka Cukup untuk Gaji Anda', 'Rp 7.000.000,-'],
            ['Sebutkan Bulan dan Tahun terakhir anda Umrah', 'Belum pernah umroh'],
        ];
    }

    public function test_analyze_pair_csv_proposes_fields_with_guessed_types_and_excludes_metadata(): void
    {
        $admin = $this->makeAdmin();
        FormCategory::query()->firstOrCreate(
            ['name' => 'Umum'],
            ['sort_order' => 1, 'is_active' => true],
        );
        $token = $this->uploadPairFile('Kamis, 2 Oktober 2025 2:41 pm', $this->samplePairs());

        $this->assertTrue(Str::isUuid($token));
        Storage::disk('imports')->assertExists('form-wizard/'.$token.'.csv');
        Storage::disk('imports')->assertExists('form-wizard/'.$token.'.json');

        $this->actingAs($admin)
            ->get(route('admin.forms.import.review', ['token' => $token]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/import')
                ->where('wizard.token', $token)
                ->where('wizard.original_name', 'www almira-travel com - Formulir Data - Form Lamaran Kerja (1).csv')
                ->where('wizard.source_mode', 'pairs')
                ->where('wizard.total_rows', 1)
                ->where('wizard.default_name', 'Form Lamaran Kerja')
                ->where('wizard.proposed_fields', function ($fields): bool {
                    $fields = $this->propArray($fields);

                    if (count($fields) !== 10) {
                        return false;
                    }

                    $expected = [
                        ['Nama Sesuai dengan CV anda', 'text'],
                        ['Nomor Whatsapp', 'phone'],
                        ['Email', 'email'],
                        ['Kenapa ingin bergabung ke Almira Travel?', 'textarea'],
                        ['Tanggal Lahir', 'date_parts'],
                        ['Umur', 'number'],
                        ['Karya :', 'textarea'],
                        ['Screenshot Test', 'text'],
                        ['Sebutkan Nominal Angka Cukup untuk Gaji Anda', 'currency'],
                        ['Sebutkan Bulan dan Tahun terakhir anda Umrah', 'text'],
                    ];

                    foreach ($expected as $index => [$label, $type]) {
                        if (
                            ($fields[$index]['source_label'] ?? null) !== $label
                            || ($fields[$index]['default_label'] ?? null) !== $label
                            || ($fields[$index]['suggested_type'] ?? null) !== $type
                            || ($fields[$index]['source_kind'] ?? null) !== 'pair'
                        ) {
                            return false;
                        }
                    }

                    return ($fields[0]['source_key'] ?? null) === 'pair:nama sesuai dengan cv anda'
                        && ($fields[1]['preview_value'] ?? null) === '081282837935'
                        && in_array('Waktu', array_column($fields, 'source_label'), true) === false
                        && in_array('Status', array_column($fields, 'source_label'), true) === false
                        && in_array('URL', array_column($fields, 'source_label'), true) === false
                        && in_array('CS - Nama', array_column($fields, 'source_label'), true) === false
                        && in_array('CS - Telepon', array_column($fields, 'source_label'), true) === false;
                })
                ->where('wizard.excluded_columns', function ($columns): bool {
                    $columns = $this->propArray($columns);
                    $byLabel = [];

                    foreach ($columns as $column) {
                        $byLabel[$column['source_label'] ?? ''] = $column['target_label'] ?? null;
                    }

                    return count($columns) === 5
                        && ($byLabel['Waktu'] ?? null) === 'Tanggal Submit Lama'
                        && ($byLabel['Status'] ?? null) === 'Diabaikan'
                        && ($byLabel['URL'] ?? null) === 'Diabaikan'
                        && ($byLabel['CS - Nama'] ?? null) === 'Diabaikan'
                        && ($byLabel['CS - Telepon'] ?? null) === 'Diabaikan';
                })
                ->where('categories', function ($categories): bool {
                    $categories = $this->propArray($categories);
                    $names = array_column($categories, 'name');

                    return in_array('Umum', $names, true);
                })
                ->where('default_category_id', fn ($id): bool => is_int($id) && $id > 0)
                ->where('allowed_field_types', [
                    'text', 'textarea', 'email', 'phone', 'number', 'currency', 'stepper', 'date_parts',
                ])
            );
    }

    /**
     * @return array<array-key, mixed>
     */
    private function propArray(mixed $value): array
    {
        $decoded = json_decode(json_encode($value, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    public function test_analyze_columns_csv_excludes_metadata_and_truncates_long_labels(): void
    {
        $admin = $this->makeAdmin();
        $longLabel = trim(str_repeat('Pertanyaan Panjang ', 20));
        $csv = implode("\n", [
            "ID,Kode Unik,Waktu,Status,URL,CS - Nama,CS - Telepon,Nama Lengkap,Email,Tanggal Lahir,Umur,Gaji,{$longLabel}",
            'OLD-1,KODE-1,"Senin, 13 Februari 2023 10:55 am",Belum di Baca,www.example.test,Admin,0812,Budi,budi@example.test,1990-02-14,35,7000000,Isian panjang',
        ])."\n";

        $response = $this->actingAs($admin)
            ->post(route('admin.forms.import.analyze'), [
                'file' => UploadedFile::fake()->createWithContent('data-lama.csv', $csv),
            ]);
        $response->assertRedirect();
        $token = basename(parse_url((string) $response->headers->get('Location'), PHP_URL_PATH) ?? '');

        $this->actingAs($admin)
            ->get(route('admin.forms.import.review', ['token' => $token]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('wizard.source_mode', 'columns')
                ->where('wizard.proposed_fields', function ($fields) use ($longLabel): bool {
                    $fields = $this->propArray($fields);
                    $labels = array_column($fields, 'source_label');
                    $types = array_column($fields, 'suggested_type');

                    return $labels === [
                        'Kode Unik', 'Nama Lengkap', 'Email', 'Tanggal Lahir', 'Umur', 'Gaji', $longLabel,
                    ]
                        && $types === ['text', 'text', 'email', 'date_parts', 'number', 'currency', 'text']
                        && mb_strlen((string) ($fields[6]['default_label'] ?? '')) === 200;
                })
                ->where('wizard.excluded_columns', function ($columns): bool {
                    $columns = $this->propArray($columns);
                    $targets = [];

                    foreach ($columns as $column) {
                        $targets[$column['source_label'] ?? ''] = $column['target_label'] ?? null;
                    }

                    return count($columns) === 6
                        && ($targets['ID'] ?? null) === 'ID Submission Lama'
                        && ($targets['Waktu'] ?? null) === 'Tanggal Submit Lama'
                        && ($targets['Status'] ?? null) === 'Diabaikan'
                        && ($targets['URL'] ?? null) === 'Diabaikan'
                        && ($targets['CS - Nama'] ?? null) === 'Diabaikan'
                        && ($targets['CS - Telepon'] ?? null) === 'Diabaikan';
                })
            );
    }

    public function test_draft_action_creates_draft_form_with_selected_fields_and_deletes_wizard_file(): void
    {
        $admin = $this->makeAdmin();
        $token = $this->uploadPairFile('Kamis, 2 Oktober 2025 2:41 pm', $this->samplePairs());
        $category = FormCategory::query()->firstOrCreate(
            ['name' => 'Umum'],
            ['sort_order' => 1, 'is_active' => true],
        );
        $defaultCategoryId = $category->id;

        $fields = [
            ['source_key' => 'pair:nama sesuai dengan cv anda', 'include' => true, 'label' => 'Nama Lengkap Pelamar', 'type' => 'text', 'required' => true],
            ['source_key' => 'pair:nomor whatsapp', 'include' => true, 'label' => 'Nomor Whatsapp', 'type' => 'phone', 'required' => false],
            ['source_key' => 'pair:email', 'include' => true, 'label' => 'Email', 'type' => 'email', 'required' => false],
            ['source_key' => 'pair:kenapa ingin bergabung ke almira travel?', 'include' => true, 'label' => 'Kenapa ingin bergabung ke Almira Travel?', 'type' => 'textarea', 'required' => false],
            ['source_key' => 'pair:tanggal lahir', 'include' => true, 'label' => 'Tanggal Lahir', 'type' => 'date_parts', 'required' => false],
            ['source_key' => 'pair:umur', 'include' => true, 'label' => 'Umur', 'type' => 'number', 'required' => false],
            ['source_key' => 'pair:karya :', 'include' => true, 'label' => 'Karya :', 'type' => 'text', 'required' => false],
            ['source_key' => 'pair:screenshot test', 'include' => false, 'label' => 'Screenshot Test', 'type' => 'text', 'required' => false],
            ['source_key' => 'pair:sebutkan nominal angka cukup untuk gaji anda', 'include' => true, 'label' => 'Sebutkan Nominal Angka Cukup untuk Gaji Anda', 'type' => 'currency', 'required' => false],
            ['source_key' => 'pair:sebutkan bulan dan tahun terakhir anda umrah', 'include' => true, 'label' => 'Sebutkan Bulan dan Tahun terakhir anda Umrah', 'type' => 'text', 'required' => false],
        ];

        // Pindahkan urutan: field Email di atas Nomor Whatsapp.
        [$fields[1], $fields[2]] = [$fields[2], $fields[1]];

        $this->actingAs($admin)
            ->post(route('admin.forms.import.store', ['token' => $token]), [
                'name' => 'Form Lamaran Kerja Baru',
                'category_id' => $defaultCategoryId,
                'action' => 'draft',
                'fields' => $fields,
            ])
            ->assertRedirect();

        $form = Form::query()->where('name', 'Form Lamaran Kerja Baru')->firstOrFail();
        $this->assertSame($defaultCategoryId, $form->category_id);
        $this->assertSame(FormStatus::Draft, $form->status);
        $this->assertNull($form->current_version_id);

        $version = FormVersion::query()->where('form_id', $form->id)->where('status', 'draft')->firstOrFail();
        $this->assertSame(1, $version->version_no);
        /** @var list<array<string, mixed>> $schemaFields */
        $schemaFields = $version->schema['sections'][0]['fields'] ?? [];
        $this->assertCount(9, $schemaFields);
        $this->assertSame('Nama Lengkap Pelamar', $schemaFields[0]['label']);
        $this->assertTrue($schemaFields[0]['required']);
        $this->assertSame('text', $schemaFields[0]['type']);
        $this->assertSame('email', $schemaFields[1]['type']);
        $this->assertSame('phone', $schemaFields[2]['type']);
        $this->assertSame('Karya :', $schemaFields[6]['label']);
        $this->assertSame('text', $schemaFields[6]['type']);
        $this->assertNotContains('Screenshot Test', array_column($schemaFields, 'label'));
        $this->assertSame('Form Lamaran Kerja Baru', $version->schema['settings']['header']['title']);
        $this->assertSame(1, FormVersion::query()->where('form_id', $form->id)->count());
        $this->assertSame(0, SubmissionImport::query()->count());
        $this->assertSame(0, Submission::query()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'form_created', 'subject_id' => $form->id]);

        Storage::disk('imports')->assertMissing('form-wizard/'.$token.'.csv');
        Storage::disk('imports')->assertMissing('form-wizard/'.$token.'.json');
        $this->assertSame([], Storage::disk('imports')->allFiles());
    }

    public function test_publish_and_import_action_creates_published_form_prefills_mapping_and_can_import_data(): void
    {
        $admin = $this->makeAdmin();
        $headers = 'ID Submission Lama,Waktu,Nama Lengkap,Email,Tanggal Lahir,Gaji,Status';
        $csv = implode("\n", [
            $headers,
            'OLD-001,"Senin, 13 Februari 2023 10:55 am",Budi Santoso,budi@example.test,14 Februari 1990,7000000,Belum di Baca',
            'OLD-002,"Selasa, 14 Februari 2023 10:06 am",Siti Aminah,siti@example.test,1995-10-02,"Rp 5.000.000,-",Belum di Baca',
        ])."\n";

        $response = $this->actingAs($admin)->post(route('admin.forms.import.analyze'), [
            'file' => UploadedFile::fake()->createWithContent('data jamaah.csv', $csv),
        ]);
        $response->assertRedirect();
        $token = basename(parse_url((string) $response->headers->get('Location'), PHP_URL_PATH) ?? '');

        $this->actingAs($admin)
            ->post(route('admin.forms.import.store', ['token' => $token]), [
                'name' => 'Form Data Jamaah Lama',
                'category_id' => null,
                'action' => 'publish_import',
                'fields' => [
                    ['source_key' => 'col:2', 'include' => true, 'label' => 'Nama Lengkap', 'type' => 'text', 'required' => false],
                    ['source_key' => 'col:3', 'include' => true, 'label' => 'Email', 'type' => 'email', 'required' => false],
                    ['source_key' => 'col:4', 'include' => true, 'label' => 'Tanggal Lahir', 'type' => 'date_parts', 'required' => false],
                    ['source_key' => 'col:5', 'include' => true, 'label' => 'Gaji', 'type' => 'currency', 'required' => false],
                ],
            ])
            ->assertRedirect();

        $form = Form::query()->where('name', 'Form Data Jamaah Lama')->firstOrFail();
        $this->assertSame(FormStatus::Published, $form->status);
        $version = FormVersion::query()->findOrFail($form->current_version_id);
        $this->assertSame(FormVersionStatus::Published, $version->status);
        $this->assertSame(1, $version->version_no);
        $schemaFields = $version->schema['sections'][0]['fields'] ?? [];
        $this->assertCount(4, $schemaFields);
        $fieldIdBySource = [
            'col:2' => $schemaFields[0]['id'],
            'col:3' => $schemaFields[1]['id'],
            'col:4' => $schemaFields[2]['id'],
            'col:5' => $schemaFields[3]['id'],
        ];

        $import = SubmissionImport::query()->firstOrFail();
        $this->assertSame($form->id, $import->form_id);
        $this->assertSame($version->id, $import->form_version_id);
        $this->assertSame($admin->id, $import->created_by);
        $this->assertSame('data jamaah.csv', $import->original_name);
        $this->assertSame('columns', $import->source_mode);
        $this->assertSame(2, $import->total_rows);
        $this->assertSame(SubmissionImport::STATUS_UPLOADED, $import->status);
        $this->assertSame('imports', $import->disk);
        $this->assertNotSame('', $import->file_path);
        $this->assertFalse(str_starts_with((string) $import->file_path, 'form-wizard/'));
        Storage::disk('imports')->assertExists($import->file_path);
        Storage::disk('imports')->assertMissing('form-wizard/'.$token.'.csv');
        Storage::disk('imports')->assertMissing('form-wizard/'.$token.'.json');

        $mapping = $import->mapping ?? [];
        $this->assertSame($fieldIdBySource['col:2'], $mapping['col:2'] ?? null);
        $this->assertSame($fieldIdBySource['col:3'], $mapping['col:3'] ?? null);
        $this->assertSame($fieldIdBySource['col:4'], $mapping['col:4'] ?? null);
        $this->assertSame($fieldIdBySource['col:5'], $mapping['col:5'] ?? null);
        $this->assertSame(SubmissionImport::TARGET_OLD_ID, $mapping['col:0'] ?? null);
        $this->assertSame(SubmissionImport::TARGET_SUBMITTED_AT, $mapping['col:1'] ?? null);
        $this->assertSame(SubmissionImport::TARGET_IGNORE, $mapping['col:6'] ?? null);

        $this->actingAs($admin)
            ->get(route('submissions.import.mapping', $import))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/import/mapping')
                ->where('mapping', function ($mapping) use ($fieldIdBySource): bool {
                    $mapping = $this->propArray($mapping);

                    return ($mapping['col:2'] ?? null) === $fieldIdBySource['col:2']
                        && ($mapping['col:3'] ?? null) === $fieldIdBySource['col:3']
                        && ($mapping['col:4'] ?? null) === $fieldIdBySource['col:4']
                        && ($mapping['col:5'] ?? null) === $fieldIdBySource['col:5']
                        && ($mapping['col:0'] ?? null) === SubmissionImport::TARGET_OLD_ID
                        && ($mapping['col:1'] ?? null) === SubmissionImport::TARGET_SUBMITTED_AT
                        && ($mapping['col:6'] ?? null) === SubmissionImport::TARGET_IGNORE;
                })
            );

        $this->actingAs($admin)
            ->post(route('submissions.import.mapping.save', $import), ['mapping' => $mapping])
            ->assertRedirect(route('submissions.import.show', $import));

        $import->refresh();
        $this->assertSame(SubmissionImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(2, $import->imported_rows);
        $this->assertSame(0, $import->failed_rows);

        $submissions = Submission::query()->orderBy('submitted_at')->get();
        $this->assertCount(2, $submissions);
        $first = $submissions[0];
        $this->assertSame('OLD-001', $first->import_source_id);
        $this->assertSame('2023-02-13 03:55:00', $first->submitted_at?->utc()->format('Y-m-d H:i:s'));
        $answers = $first->revisions->firstOrFail()->answers;
        $this->assertSame('Budi Santoso', $answers[$fieldIdBySource['col:2']]);
        $this->assertSame('budi@example.test', $answers[$fieldIdBySource['col:3']]);
        $this->assertSame('1990-02-14', $answers[$fieldIdBySource['col:4']]);
        $this->assertSame(7000000, $answers[$fieldIdBySource['col:5']]);

        $second = $submissions[1];
        $this->assertSame('OLD-002', $second->import_source_id);
        $this->assertSame(5000000, $second->revisions->firstOrFail()->answers[$fieldIdBySource['col:5']]);

        $this->assertTrue(ActivityLog::query()->where('action', 'form_created')->where('subject_id', $form->id)->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'form_published')->where('subject_id', $form->id)->exists());
        Mail::assertNothingQueued();
    }

    public function test_publish_import_requires_permissions_while_draft_only_needs_forms_manage(): void
    {
        $admin = $this->makeAdmin();
        $token = $this->uploadPairFile('Kamis, 2 Oktober 2025 2:41 pm', $this->samplePairs());

        $role = Role::query()->create([
            'name' => 'Pengelola Form Import',
            'slug' => 'pengelola-form-import',
            'description' => null,
            'is_system' => false,
        ]);
        $permission = Permission::query()->where('key', PermissionCatalog::FORMS_MANAGE)->firstOrFail();
        $role->permissions()->attach($permission->id);
        $manager = User::factory()->create([
            'name' => 'Pengelola Form',
            'email' => 'pengelola.form@example.test',
            'role_id' => $role->id,
            'password_set_at' => now(),
            'two_factor_method' => 'email',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($manager)
            ->get(route('admin.forms.import.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms/import')
                ->where('wizard', null)
                ->where('auth.can.manageForms', true)
                ->where('auth.can.publishForms', false)
                ->where('auth.can.importSubmissions', false)
            );

        $this->actingAs($manager)
            ->get(route('admin.forms.import.review', ['token' => $token]))
            ->assertOk();

        $fields = [
            ['source_key' => 'pair:nama sesuai dengan cv anda', 'include' => true, 'label' => 'Nama', 'type' => 'text', 'required' => false],
        ];

        $this->actingAs($manager)
            ->post(route('admin.forms.import.store', ['token' => $token]), [
                'name' => 'Form Tidak Boleh Publish',
                'category_id' => null,
                'action' => 'publish_import',
                'fields' => $fields,
            ])
            ->assertForbidden();

        $this->assertSame(0, Form::query()->count());
        $this->assertSame(0, SubmissionImport::query()->count());

        $this->actingAs($manager)
            ->post(route('admin.forms.import.store', ['token' => $token]), [
                'name' => 'Form Draft Dari Import',
                'category_id' => null,
                'action' => 'draft',
                'fields' => $fields,
            ])
            ->assertRedirect();

        $form = Form::query()->where('name', 'Form Draft Dari Import')->firstOrFail();
        $this->assertSame(FormStatus::Draft, $form->status);
        $this->assertSame(0, SubmissionImport::query()->count());

        $cs = User::factory()->create();
        $this->actingAs($cs)->get(route('admin.forms.import.index'))->assertForbidden();
        $this->actingAs($cs)->post(route('admin.forms.import.analyze'), [
            'file' => UploadedFile::fake()->createWithContent('data.csv', "Nama\nA\n"),
        ])->assertForbidden();
    }

    public function test_unknown_token_invalid_files_and_validation_errors_are_handled(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.forms.import.review', ['token' => (string) Str::uuid()]))
            ->assertRedirect(route('admin.forms.import.index'))
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->from(route('admin.forms.import.index'))
            ->post(route('admin.forms.import.analyze'), [
                'file' => UploadedFile::fake()->createWithContent('kosong.csv', "Nama\n"),
            ])
            ->assertRedirect(route('admin.forms.import.index'))
            ->assertSessionHasErrors('file');
        $this->assertSame([], Storage::disk('imports')->allFiles());

        $this->actingAs($admin)
            ->from(route('admin.forms.import.index'))
            ->post(route('admin.forms.import.analyze'), [
                'file' => UploadedFile::fake()->createWithContent('hanya-metadata.csv', "Waktu,Status,URL,CS - Nama,CS - Telepon\nSenin,Belum,www.example.test,Admin,0812\n"),
            ])
            ->assertRedirect(route('admin.forms.import.index'))
            ->assertSessionHasErrors('file');
        $this->assertSame([], Storage::disk('imports')->allFiles());

        $this->actingAs($admin)
            ->from(route('admin.forms.import.index'))
            ->post(route('admin.forms.import.analyze'), [
                'file' => UploadedFile::fake()->create('data.pdf', 10),
            ])
            ->assertRedirect(route('admin.forms.import.index'))
            ->assertSessionHasErrors('file');

        $token = $this->uploadPairFile('Kamis, 2 Oktober 2025 2:41 pm', $this->samplePairs());

        $this->actingAs($admin)
            ->from(route('admin.forms.import.review', ['token' => $token]))
            ->post(route('admin.forms.import.store', ['token' => $token]), [
                'name' => 'Form Validasi',
                'category_id' => null,
                'action' => 'draft',
                'fields' => [
                    ['source_key' => 'pair:nama sesuai dengan cv anda', 'include' => true, 'label' => '', 'type' => 'text', 'required' => false],
                ],
            ])
            ->assertRedirect(route('admin.forms.import.review', ['token' => $token]))
            ->assertSessionHasErrors('fields.0.label');

        $this->actingAs($admin)
            ->from(route('admin.forms.import.review', ['token' => $token]))
            ->post(route('admin.forms.import.store', ['token' => $token]), [
                'name' => 'Form Validasi',
                'category_id' => null,
                'action' => 'draft',
                'fields' => [
                    ['source_key' => 'pair:nama sesuai dengan cv anda', 'include' => false, 'label' => 'Nama', 'type' => 'text', 'required' => false],
                ],
            ])
            ->assertRedirect(route('admin.forms.import.review', ['token' => $token]))
            ->assertSessionHasErrors('fields');

        $this->actingAs($admin)
            ->from(route('admin.forms.import.review', ['token' => $token]))
            ->post(route('admin.forms.import.store', ['token' => $token]), [
                'name' => 'Form Validasi',
                'category_id' => null,
                'action' => 'draft',
                'fields' => [
                    ['source_key' => 'pair:tidak ada', 'include' => true, 'label' => 'Nama', 'type' => 'text', 'required' => false],
                ],
            ])
            ->assertRedirect(route('admin.forms.import.review', ['token' => $token]))
            ->assertSessionHasErrors('fields.0.source_key');

        $this->assertSame(0, Form::query()->count());
        Storage::disk('imports')->assertExists('form-wizard/'.$token.'.csv');
    }

    public function test_xlsx_upload_can_analyze_and_create_draft_form(): void
    {
        $admin = $this->makeAdmin();
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['Nama Lengkap', 'Nomor WhatsApp', 'Kota'], null, 'A1');
        $sheet->fromArray(['Andi', '08123456789', 'Jakarta'], null, 'A2');
        $tempPath = tempnam(sys_get_temp_dir(), 'wizard-xlsx-');
        $this->assertIsString($tempPath);
        (new Xlsx($spreadsheet))->save($tempPath);
        $spreadsheet->disconnectWorksheets();

        try {
            $response = $this->actingAs($admin)
                ->post(route('admin.forms.import.analyze'), [
                    'file' => new UploadedFile(
                        $tempPath,
                        'data-xlsx.xlsx',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        null,
                        true,
                    ),
                ]);
            $response->assertRedirect();
            $token = basename(parse_url((string) $response->headers->get('Location'), PHP_URL_PATH) ?? '');
        } finally {
            @unlink($tempPath);
        }

        $this->actingAs($admin)
            ->get(route('admin.forms.import.review', ['token' => $token]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('wizard.source_mode', 'columns')
                ->where('wizard.total_rows', 1)
                ->where('wizard.proposed_fields.0.default_label', 'Nama Lengkap')
                ->where('wizard.proposed_fields.1.suggested_type', 'phone')
                ->where('wizard.proposed_fields.2.suggested_type', 'text')
            );

        $this->actingAs($admin)
            ->post(route('admin.forms.import.store', ['token' => $token]), [
                'name' => 'Form Dari XLSX',
                'category_id' => null,
                'action' => 'draft',
                'fields' => [
                    ['source_key' => 'col:0', 'include' => true, 'label' => 'Nama Lengkap', 'type' => 'text', 'required' => false],
                    ['source_key' => 'col:1', 'include' => true, 'label' => 'Nomor WhatsApp', 'type' => 'phone', 'required' => false],
                    ['source_key' => 'col:2', 'include' => true, 'label' => 'Kota', 'type' => 'text', 'required' => false],
                ],
            ])
            ->assertRedirect();

        $form = Form::query()->where('name', 'Form Dari XLSX')->firstOrFail();
        $this->assertSame(FormStatus::Draft, $form->status);
        Storage::disk('imports')->assertMissing('form-wizard/'.$token.'.xlsx');
    }
}
