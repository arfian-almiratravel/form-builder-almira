<?php

namespace Tests\Feature\T04;

use App\Enums\FormStatus;
use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Submission;
use App\Models\SubmissionImport;
use App\Models\SubmissionImportError;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\FormDeleter;
use App\Support\PermissionCatalog;
use DateTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SubmissionImportTest extends T04TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('imports');
    }

    /**
     * @return array<array-key, mixed>
     */
    private function propArray(mixed $value): array
    {
        $decoded = json_decode(json_encode($value, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function makeImportForm(User $admin): Form
    {
        return $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Sesuai dengan CV anda', 'required' => true]),
            [
                'id' => 'fld_nomor_wa',
                'type' => 'phone',
                'key' => 'nomor_wa',
                'label' => 'Nomor Whatsapp',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'visibleWhen' => null,
            ],
            [
                'id' => 'fld_alasan',
                'type' => 'textarea',
                'key' => 'alasan',
                'label' => 'Kenapa ingin bergabung ke Almira Travel?',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'validation' => ['minLength' => 0, 'maxLength' => 5000],
                'visibleWhen' => null,
            ],
            $this->selectField('fld_paket', 'paket', [
                'label' => 'Paket',
                'required' => true,
                'options' => [
                    ['value' => 'reguler', 'label' => 'Reguler'],
                    ['value' => 'premium', 'label' => 'Premium'],
                ],
            ]),
            $this->dateField('fld_tanggal', 'tanggal_lahir', ['label' => 'Tanggal Lahir']),
            $this->currencyField('fld_gaji', 'gaji', [
                'label' => 'Sebutkan Nominal Angka Cukup untuk Gaji Anda',
                'required' => true,
            ]),
            $this->regionField('fld_provinsi', 'provinsi', 'province', null, ['label' => 'Provinsi']),
            $this->regionField('fld_kota', 'kota', 'regency', 'fld_provinsi', ['label' => 'Kota/Kabupaten']),
            [
                'id' => 'fld_karya',
                'type' => 'textarea',
                'key' => 'karya',
                'label' => 'Karya',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'validation' => ['minLength' => 0, 'maxLength' => 5000],
                'visibleWhen' => null,
            ],
            $this->textField('fld_catatan', 'catatan', [
                'label' => 'Catatan',
                'visibleWhen' => [
                    'logic' => 'all',
                    'conditions' => [
                        ['fieldId' => 'fld_paket', 'operator' => 'eq', 'value' => 'premium'],
                    ],
                ],
            ]),
            $this->fileField('fld_berkas', 'berkas', ['label' => 'Berkas Pendukung']),
            $this->textField('fld_wajib_lain', 'wajib_lain', [
                'label' => 'Field Wajib Tidak Ada di Sumber',
                'required' => true,
            ]),
        ], 'Form Lamaran Kerja');
    }

    /**
     * @param  list<array{Waktu: string, pairs: list<array{0: string, 1: string}>}>  $rows
     */
    private function pairsCsv(array $rows): string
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

        foreach ($rows as $row) {
            $line = [
                $row['Waktu'],
                'Belum di Baca',
                'www.almira-travel.com/lamarankerja',
                '',
                '',
            ];

            foreach ($row['pairs'] as $pair) {
                $line[] = $pair[0];
                $line[] = $pair[1];
            }

            fputcsv($stream, $line, ',', '"', '');
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);
        $this->assertIsString($content);

        return $content;
    }

    /**
     * @return list<array{Waktu: string, pairs: list<array{0: string, 1: string}>}>
     */
    private function samplePairRows(): array
    {
        return [
            [
                'Waktu' => 'Kamis, 2 Oktober 2025 2:41 pm',
                'pairs' => [
                    ['Nama Sesuai dengan CV anda', 'Jeni ariansyah'],
                    ['Nomor Whatsapp', "081282837935\t"],
                    ['Kenapa ingin bergabung ke Almira Travel?', "1.\tSaya memiliki latar belakang.\n2.\tSaya ingin bergabung."],
                    ['Paket', 'Premium'],
                    ['Tanggal Lahir', '14 Februari 1990'],
                    ['Karya :', "Karya satu\nKarya dua"],
                    ['Provinsi', 'Daerah Khusus Ibukota Jakarta'],
                    ['Kota/Kabupaten', 'Kota Administrasi Jakarta Pusat'],
                    ['Sebutkan Nominal Angka Cukup untuk Gaji Anda', "7000000\t"],
                    ['Catatan', 'Catatan untuk paket premium'],
                ],
            ],
            [
                'Waktu' => 'Selasa, 14 Februari 2023 10:06 am',
                'pairs' => [
                    ['Nama Sesuai dengan CV anda', 'Alisa Islamiati'],
                    ['Nomor Whatsapp', "085691977217\t"],
                    ['Kenapa ingin bergabung ke Almira Travel?', 'Ingin berkembang bersama Almira Travel.'],
                    ['Paket', 'reguler'],
                    ['Tanggal Lahir', '2 Oktober 1995'],
                    ['Karya :', 'Karya kedua'],
                    ['Provinsi', 'daerah khusus ibukota jakarta'],
                    ['Kota/Kabupaten', 'kota administrasi jakarta pusat'],
                    ['Sebutkan Nominal Angka Cukup untuk Gaji Anda', 'Rp 4.000.000,-'],
                    ['Catatan', 'Catatan tetap tersimpan walau reguler'],
                ],
            ],
            [
                'Waktu' => 'Rabu, 15 Maret 2023 6:54 pm',
                'pairs' => [
                    ['Nama Sesuai dengan CV anda', 'Muhammad Tri Ardiyanto'],
                    ['Nomor Whatsapp', "087881766331\t"],
                    ['Kenapa ingin bergabung ke Almira Travel?', 'Tertarik bergabung.'],
                    ['Paket', 'Premium'],
                    ['Tanggal Lahir', '1 Januari 1991'],
                    ['Karya :', 'Karya ketiga'],
                    ['Provinsi', 'Daerah Khusus Ibukota Jakarta'],
                    ['Kota/Kabupaten', 'Kota Administrasi Jakarta Pusat'],
                    ['Sebutkan Nominal Angka Cukup untuk Gaji Anda', 'negotiable'],
                    ['Catatan', 'Catatan ketiga'],
                ],
            ],
            [
                'Waktu' => 'Rabu, 15 Februari 2023 6:23 am',
                'pairs' => [
                    ['Nama Sesuai dengan CV anda', 'Zaini Ramdani'],
                    ['Nomor Whatsapp', "082219199363\t"],
                    ['Kenapa ingin bergabung ke Almira Travel?', 'Ingin bergabung.'],
                    ['Paket', 'Gold'],
                    ['Tanggal Lahir', '4 Juli 1992'],
                    ['Karya :', 'Karya keempat'],
                    ['Provinsi', 'Daerah Khusus Ibukota Jakarta'],
                    ['Kota/Kabupaten', 'Kota Administrasi Jakarta Pusat'],
                    ['Sebutkan Nominal Angka Cukup untuk Gaji Anda', '5000000'],
                    ['Catatan', 'Catatan keempat'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function samplePairMapping(): array
    {
        return [
            'col:0' => SubmissionImport::TARGET_SUBMITTED_AT,
            'col:1' => SubmissionImport::TARGET_IGNORE,
            'col:2' => SubmissionImport::TARGET_IGNORE,
            'col:3' => SubmissionImport::TARGET_IGNORE,
            'col:4' => SubmissionImport::TARGET_IGNORE,
            'pair:nama sesuai dengan cv anda' => 'fld_nama',
            'pair:nomor whatsapp' => 'fld_nomor_wa',
            'pair:kenapa ingin bergabung ke almira travel?' => 'fld_alasan',
            'pair:paket' => 'fld_paket',
            'pair:tanggal lahir' => 'fld_tanggal',
            'pair:karya :' => 'fld_karya',
            'pair:provinsi' => 'fld_provinsi',
            'pair:kota/kabupaten' => 'fld_kota',
            'pair:sebutkan nominal angka cukup untuk gaji anda' => 'fld_gaji',
            'pair:catatan' => 'fld_catatan',
        ];
    }

    public function test_pair_csv_upload_mapping_and_sync_import_normalizes_lenient_rows_and_reports_errors(): void
    {
        $this->seedRegionFixtures();
        $admin = User::factory()->admin()->create();
        $form = $this->makeImportForm($admin);
        $csv = $this->pairsCsv($this->samplePairRows());

        $uploadResponse = $this->actingAs($admin)
            ->post(route('submissions.import.store'), [
                'form_id' => $form->id,
                'file' => UploadedFile::fake()->createWithContent('lamaran.csv', $csv),
            ]);

        $import = SubmissionImport::query()->firstOrFail();
        $uploadResponse->assertRedirect(route('submissions.import.mapping', $import));
        $this->assertSame($form->id, $import->form_id);
        $this->assertSame($form->current_version_id, $import->form_version_id);
        $this->assertSame($admin->id, $import->created_by);
        $this->assertSame('lamaran.csv', $import->original_name);
        $this->assertSame('imports', $import->disk);
        $this->assertSame('csv', $import->file_extension);
        $this->assertSame(SubmissionImport::SOURCE_PAIRS, $import->source_mode);
        $this->assertSame(4, $import->total_rows);
        $this->assertSame(SubmissionImport::STATUS_UPLOADED, $import->status);
        Storage::disk('imports')->assertExists($import->file_path);

        $this->actingAs($admin)
            ->get(route('submissions.import.mapping', $import))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/import/mapping')
                ->has('sourceKeys', 15)
                ->where('sourceKeys', function ($keys): bool {
                    $keys = $this->propArray($keys);
                    $labels = array_column($keys, 'label');
                    $kinds = array_column($keys, 'kind');

                    return array_slice($labels, 0, 5) === ['Waktu', 'Status', 'URL', 'CS - Nama', 'CS - Telepon']
                        && array_slice($kinds, 0, 5) === ['metadata', 'metadata', 'metadata', 'metadata', 'metadata']
                        && in_array('Karya :', $labels, true)
                        && in_array('Sebutkan Nominal Angka Cukup untuk Gaji Anda', $labels, true)
                        && ! in_array('Nama 1', $labels, true)
                        && count($labels) === 15;
                })
                ->has('previewRows', 4)
                ->where('mapping', function ($mapping): bool {
                    $mapping = $this->propArray($mapping);

                    return ($mapping['col:0'] ?? null) === SubmissionImport::TARGET_SUBMITTED_AT
                        && ($mapping['col:1'] ?? null) === SubmissionImport::TARGET_IGNORE
                        && ($mapping['col:2'] ?? null) === SubmissionImport::TARGET_IGNORE
                        && ($mapping['col:3'] ?? null) === SubmissionImport::TARGET_IGNORE
                        && ($mapping['col:4'] ?? null) === SubmissionImport::TARGET_IGNORE
                        && ($mapping['pair:nama sesuai dengan cv anda'] ?? null) === 'fld_nama'
                        && ($mapping['pair:nomor whatsapp'] ?? null) === 'fld_nomor_wa'
                        && ($mapping['pair:kenapa ingin bergabung ke almira travel?'] ?? null) === 'fld_alasan'
                        && ($mapping['pair:paket'] ?? null) === 'fld_paket'
                        && ($mapping['pair:tanggal lahir'] ?? null) === 'fld_tanggal'
                        && ($mapping['pair:karya :'] ?? null) === 'fld_karya'
                        && ($mapping['pair:provinsi'] ?? null) === 'fld_provinsi'
                        && ($mapping['pair:kota/kabupaten'] ?? null) === 'fld_kota'
                        && ($mapping['pair:sebutkan nominal angka cukup untuk gaji anda'] ?? null) === 'fld_gaji'
                        && ($mapping['pair:catatan'] ?? null) === 'fld_catatan';
                })
                ->where('targetFields', function ($fields): bool {
                    $fields = $this->propArray($fields);
                    $ids = array_column($fields, 'id');

                    return in_array('fld_nama', $ids, true)
                        && in_array('fld_kota', $ids, true)
                        && ! in_array('fld_berkas', $ids, true);
                })
            )
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/import/mapping')
                ->where('previewRows', function ($rows): bool {
                    $rows = $this->propArray($rows);

                    return count($rows) === 4
                        && ($rows[0]['values']['col:0'] ?? null) === 'Kamis, 2 Oktober 2025 2:41 pm'
                        && ($rows[0]['values']['pair:nomor whatsapp'] ?? null) === '081282837935';
                })
            );

        $this->actingAs($admin)
            ->post(route('submissions.import.mapping.save', $import), [
                'mapping' => $this->samplePairMapping(),
            ])
            ->assertRedirect(route('submissions.import.show', $import))
            ->assertSessionHas('success');

        $import->refresh();
        $this->assertSame(SubmissionImport::STATUS_COMPLETED_WITH_ERRORS, $import->status);
        $this->assertSame(4, $import->total_rows);
        $this->assertSame(4, $import->processed_rows);
        $this->assertSame(2, $import->imported_rows);
        $this->assertSame(0, $import->skipped_rows);
        $this->assertSame(2, $import->failed_rows);
        $this->assertNull($import->error_message);
        $this->assertNotNull($import->started_at);
        $this->assertNotNull($import->finished_at);

        $submissions = Submission::query()->with('revisions')->orderBy('submitted_at')->get();
        $this->assertCount(2, $submissions);
        $row2 = $submissions[0];
        $row1 = $submissions[1];

        foreach ([$row1, $row2] as $submission) {
            $this->assertSame($form->id, $submission->form_id);
            $this->assertSame($form->current_version_id, $submission->form_version_id);
            $this->assertNull($submission->created_by);
            $this->assertNull($submission->guest_token);
            $this->assertNull($submission->submitter_ip);
            $this->assertNull($submission->submitter_user_agent);
            $this->assertNull($submission->submitter_page_url);
            $this->assertNull($submission->recorded_by);
            $this->assertNull($submission->last_edited_by);
            $this->assertNull($submission->last_edited_at);
            $this->assertSame(1, $submission->current_revision_no);
            $this->assertNotNull($submission->recorded_at);
            $this->assertTrue($submission->isRecorded());
            $this->assertSame('Publik', $submission->respondentDisplayName());
            $this->assertSame($import->id, $submission->submission_import_id);
            $this->assertStringStartsWith('hash:', (string) $submission->import_source_id);
            $this->assertSame(69, strlen((string) $submission->import_source_id));
            $this->assertTrue(Str::isUuid($submission->idempotency_key));

            $revision = $submission->revisions->first();
            $this->assertInstanceOf(SubmissionRevision::class, $revision);
            $this->assertSame(1, $revision->revision_no);
            $this->assertNull($revision->edited_by);
        }

        $this->assertSame('2025-10-02 07:41:00', $row1->submitted_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2025-10-02 07:41:00', $row1->recorded_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2023-02-14 03:06:00', $row2->submitted_at?->utc()->format('Y-m-d H:i:s'));

        $answers1 = $row1->revisions->firstOrFail()->answers;
        $expectedAnswers1 = [
            'fld_nama' => 'Jeni ariansyah',
            'fld_nomor_wa' => '081282837935',
            'fld_alasan' => "1.\tSaya memiliki latar belakang.\n2.\tSaya ingin bergabung.",
            'fld_paket' => 'premium',
            'fld_tanggal' => '1990-02-14',
            'fld_gaji' => 7000000,
            'fld_provinsi' => '31',
            'fld_kota' => '31.71',
            'fld_karya' => "Karya satu\nKarya dua",
            'fld_catatan' => 'Catatan untuk paket premium',
            'fld_berkas' => [],
            'fld_wajib_lain' => null,
        ];
        $actualAnswers1 = $answers1;
        ksort($expectedAnswers1);
        ksort($actualAnswers1);
        $this->assertSame($expectedAnswers1, $actualAnswers1);
        $this->assertCount(12, $answers1);

        $answers2 = $row2->revisions->firstOrFail()->answers;
        $this->assertSame('Alisa Islamiati', $answers2['fld_nama']);
        $this->assertSame('085691977217', $answers2['fld_nomor_wa']);
        $this->assertSame('reguler', $answers2['fld_paket']);
        $this->assertSame('1995-10-02', $answers2['fld_tanggal']);
        $this->assertSame(4000000, $answers2['fld_gaji']);
        $this->assertSame('31', $answers2['fld_provinsi']);
        $this->assertSame('31.71', $answers2['fld_kota']);
        // Nilai field conditional tetap disimpan walau kondisi saat ini tidak terpenuhi.
        $this->assertSame('Catatan tetap tersimpan walau reguler', $answers2['fld_catatan']);
        $this->assertNull($answers2['fld_wajib_lain']);

        $errors = SubmissionImportError::query()
            ->where('submission_import_id', $import->id)
            ->orderBy('row_number')
            ->get();
        $this->assertCount(2, $errors);
        $this->assertSame(5, $errors[0]->row_number);
        $this->assertSame([[
            'field' => 'Sebutkan Nominal Angka Cukup untuk Gaji Anda',
            'message' => 'Nilai bukan angka bulat yang valid.',
        ]], $errors[0]->errors);
        $this->assertSame(6, $errors[1]->row_number);
        $this->assertSame([[
            'field' => 'Paket',
            'message' => 'Pilihan tidak dikenali pada opsi field.',
        ]], $errors[1]->errors);

        // Tidak ada efek samping notifikasi/email/activity submit biasa.
        Mail::assertNothingQueued();
        $this->assertSame(0, ActivityLog::query()->where('action', 'submission_submitted')->count());

        // Detail import & detail submission dapat dibuka.
        $this->actingAs($admin)
            ->get(route('submissions.import.show', $import))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/import/show')
                ->where('import.status', SubmissionImport::STATUS_COMPLETED_WITH_ERRORS)
                ->has('mappingRows', 15)
                ->has('failedRows.data', 2)
                ->where('failedRows.data.0.row_number', 5)
            );

        $this->actingAs($admin)
            ->get(route('submissions.show', $row1))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->where('submission.id', $row1->id)
                ->where('submission.created_by.name', 'Publik')
            );

        // Re-import file yang sama: dua baris valid dilewati (hash sama), dua baris invalid tetap gagal.
        $this->actingAs($admin)
            ->post(route('submissions.import.store'), [
                'form_id' => $form->id,
                'file' => UploadedFile::fake()->createWithContent('lamaran.csv', $csv),
            ])
            ->assertRedirect();

        $secondImport = SubmissionImport::query()->orderByDesc('id')->firstOrFail();
        $this->assertNotSame($import->id, $secondImport->id);

        $this->actingAs($admin)
            ->post(route('submissions.import.mapping.save', $secondImport), [
                'mapping' => $this->samplePairMapping(),
            ])
            ->assertRedirect(route('submissions.import.show', $secondImport));

        $secondImport->refresh();
        $this->assertSame(SubmissionImport::STATUS_COMPLETED_WITH_ERRORS, $secondImport->status);
        $this->assertSame(4, $secondImport->processed_rows);
        $this->assertSame(0, $secondImport->imported_rows);
        $this->assertSame(2, $secondImport->skipped_rows);
        $this->assertSame(2, $secondImport->failed_rows);
        $this->assertSame(2, Submission::query()->count());
        $this->assertSame(2, SubmissionImportError::query()->where('submission_import_id', $secondImport->id)->count());
    }

    public function test_import_page_requires_permission_and_custom_role_can_access(): void
    {
        $cs = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Akses Import');

        $this->actingAs($admin)
            ->post(route('submissions.import.store'), [
                'form_id' => $form->id,
                'file' => UploadedFile::fake()->createWithContent('data.csv', "Nama\nA\n"),
            ])
            ->assertRedirect();
        $import = SubmissionImport::query()->firstOrFail();

        $this->actingAs($cs)->get(route('submissions.import.index'))->assertForbidden();
        $this->actingAs($cs)
            ->post(route('submissions.import.store'), [
                'form_id' => $form->id,
                'file' => UploadedFile::fake()->createWithContent('data.csv', "Nama\nA\n"),
            ])
            ->assertForbidden();
        $this->actingAs($cs)->get(route('submissions.import.mapping', $import))->assertForbidden();
        $this->actingAs($cs)->get(route('submissions.import.show', $import))->assertForbidden();
        $this->actingAs($cs)
            ->post(route('submissions.import.mapping.save', $import), [
                'mapping' => ['col:0' => 'fld_nama'],
            ])
            ->assertForbidden();

        $role = Role::query()->create([
            'name' => 'Importir',
            'slug' => 'importir',
            'description' => null,
            'is_system' => false,
        ]);
        $permission = Permission::query()
            ->where('key', PermissionCatalog::SUBMISSIONS_IMPORT)
            ->firstOrFail();
        $role->permissions()->attach($permission->id);

        $importer = User::factory()->create([
            'name' => 'Petugas Import',
            'email' => 'importir@example.test',
            'role_id' => $role->id,
            'password_set_at' => now(),
            'two_factor_method' => 'email',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($importer)
            ->get(route('submissions.import.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/import/index')
                ->where('auth.can.importSubmissions', true)
                ->where('auth.can.viewSubmissions', false)
                ->has('formOptions', 1)
                ->where('formOptions.0.id', $form->id)
            );

        $this->actingAs($importer)->get(route('submissions.index'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('submissions.import.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.importSubmissions', true));
    }

    public function test_mapping_validation_rejects_duplicate_targets_file_upload_and_all_ignored(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->makeImportForm($admin);
        $csv = $this->pairsCsv($this->samplePairRows());

        $this->actingAs($admin)
            ->post(route('submissions.import.store'), [
                'form_id' => $form->id,
                'file' => UploadedFile::fake()->createWithContent('lamaran.csv', $csv),
            ])
            ->assertRedirect();
        $import = SubmissionImport::query()->firstOrFail();

        $base = $this->samplePairMapping();
        $duplicateTarget = $base;
        $duplicateTarget['pair:nomor whatsapp'] = 'fld_nama';

        $this->actingAs($admin)
            ->from(route('submissions.import.mapping', $import))
            ->post(route('submissions.import.mapping.save', $import), ['mapping' => $duplicateTarget])
            ->assertRedirect(route('submissions.import.mapping', $import))
            ->assertSessionHasErrors('mapping');
        $this->assertSame(SubmissionImport::STATUS_UPLOADED, $import->fresh()->status);

        $fileTarget = $base;
        $fileTarget['pair:karya :'] = 'fld_berkas';

        $this->actingAs($admin)
            ->from(route('submissions.import.mapping', $import))
            ->post(route('submissions.import.mapping.save', $import), ['mapping' => $fileTarget])
            ->assertRedirect(route('submissions.import.mapping', $import))
            ->assertSessionHasErrors('mapping');

        $allIgnored = array_fill_keys(array_keys($base), SubmissionImport::TARGET_IGNORE);

        $this->actingAs($admin)
            ->from(route('submissions.import.mapping', $import))
            ->post(route('submissions.import.mapping.save', $import), ['mapping' => $allIgnored])
            ->assertRedirect(route('submissions.import.mapping', $import))
            ->assertSessionHasErrors('mapping');

        $this->assertSame(SubmissionImport::STATUS_UPLOADED, $import->fresh()->status);
        $this->assertSame(0, Submission::query()->count());
        $this->assertSame(0, SubmissionImportError::query()->count());
    }

    public function test_upload_rejects_draft_or_archived_form_and_invalid_file_without_leaving_file(): void
    {
        $admin = User::factory()->admin()->create();
        $draftForm = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Draft');
        $draftForm->status = FormStatus::Draft;
        $draftForm->save();

        $this->actingAs($admin)
            ->from(route('submissions.import.index'))
            ->post(route('submissions.import.store'), [
                'form_id' => $draftForm->id,
                'file' => UploadedFile::fake()->createWithContent('data.csv', "Nama\nA\n"),
            ])
            ->assertRedirect(route('submissions.import.index'))
            ->assertSessionHasErrors('form_id');

        $published = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Published');

        $this->actingAs($admin)
            ->from(route('submissions.import.index'))
            ->post(route('submissions.import.store'), [
                'form_id' => $published->id,
                'file' => UploadedFile::fake()->createWithContent('kosong.csv', "Nama\n"),
            ])
            ->assertRedirect(route('submissions.import.index'))
            ->assertSessionHasErrors('file');

        $this->actingAs($admin)
            ->from(route('submissions.import.index'))
            ->post(route('submissions.import.store'), [
                'form_id' => $published->id,
                'file' => UploadedFile::fake()->createWithContent('data.pdf', "Nama\nA\n"),
            ])
            ->assertRedirect(route('submissions.import.index'))
            ->assertSessionHasErrors('file');

        $this->assertSame(0, SubmissionImport::query()->count());
        $this->assertSame([], Storage::disk('imports')->allFiles());
    }

    public function test_columns_csv_with_old_submission_id_and_txt_extension_imports_and_skips_duplicates(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Lengkap', 'required' => true]),
            [
                'id' => 'fld_nomor_wa',
                'type' => 'phone',
                'key' => 'nomor_wa',
                'label' => 'Nomor WhatsApp',
                'placeholder' => null,
                'helpText' => null,
                'required' => true,
                'width' => 12,
                'visibleWhen' => null,
            ],
        ], 'Form Data Lama');

        $csv = implode("\n", [
            'ID Submission Lama,Waktu,Nama Lengkap,Nomor WhatsApp,Status,URL',
            "OLD-001,\"Senin, 13 Februari 2023 10:55 am\",Budi Santoso,\"081311115904\t\",Belum di Baca,www.almira-travel.com/lamarankerja",
            'OLD-002,14/02/2023 09:30,Siti Aminah,085218329600,Belum di Baca,www.almira-travel.com/lamarankerja',
            ',"2023-02-15 08:00:00",Rina Tanpa ID,081234567890,Belum di Baca,www.almira-travel.com/lamarankerja',
        ])."\n";

        $this->actingAs($admin)
            ->post(route('submissions.import.store'), [
                'form_id' => $form->id,
                'file' => UploadedFile::fake()->createWithContent('lama.txt', $csv),
            ])
            ->assertRedirect();

        $import = SubmissionImport::query()->firstOrFail();
        $this->assertSame(SubmissionImport::SOURCE_COLUMNS, $import->source_mode);
        $this->assertSame('txt', $import->file_extension);
        $this->assertSame(3, $import->total_rows);

        $this->actingAs($admin)
            ->get(route('submissions.import.mapping', $import))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/import/mapping')
                ->where('mapping', function ($mapping): bool {
                    $mapping = $this->propArray($mapping);

                    return array_keys($mapping) === ['col:0', 'col:1', 'col:2', 'col:3', 'col:4', 'col:5']
                        && $mapping['col:0'] === SubmissionImport::TARGET_OLD_ID
                        && $mapping['col:1'] === SubmissionImport::TARGET_SUBMITTED_AT
                        && $mapping['col:2'] === 'fld_nama'
                        && $mapping['col:3'] === 'fld_nomor_wa'
                        && $mapping['col:4'] === SubmissionImport::TARGET_IGNORE
                        && $mapping['col:5'] === SubmissionImport::TARGET_IGNORE;
                })
            );

        $mapping = [
            'col:0' => SubmissionImport::TARGET_OLD_ID,
            'col:1' => SubmissionImport::TARGET_SUBMITTED_AT,
            'col:2' => 'fld_nama',
            'col:3' => 'fld_nomor_wa',
            'col:4' => SubmissionImport::TARGET_IGNORE,
            'col:5' => SubmissionImport::TARGET_IGNORE,
        ];

        $this->actingAs($admin)
            ->post(route('submissions.import.mapping.save', $import), ['mapping' => $mapping])
            ->assertRedirect(route('submissions.import.show', $import));

        $import->refresh();
        $this->assertSame(SubmissionImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(3, $import->imported_rows);
        $this->assertSame(0, $import->failed_rows);
        $this->assertSame(0, $import->skipped_rows);

        $first = Submission::query()->where('import_source_id', 'OLD-001')->firstOrFail();
        $second = Submission::query()->where('import_source_id', 'OLD-002')->firstOrFail();
        $third = Submission::query()->where('import_source_id', 'like', 'hash:%')->firstOrFail();

        $this->assertSame('2023-02-13 03:55:00', $first->submitted_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2023-02-14 02:30:00', $second->submitted_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2023-02-15 01:00:00', $third->submitted_at?->utc()->format('Y-m-d H:i:s'));

        $this->assertSame('Budi Santoso', $first->revisions->firstOrFail()->answers['fld_nama']);
        $this->assertSame('081311115904', $first->revisions->firstOrFail()->answers['fld_nomor_wa']);
        $this->assertSame('Siti Aminah', $second->revisions->firstOrFail()->answers['fld_nama']);
        $this->assertSame('Rina Tanpa ID', $third->revisions->firstOrFail()->answers['fld_nama']);

        // Impor ulang dengan ID lama sama tetapi isi berbeda tetap dilewati; baris tanpa ID memakai hash.
        $modifiedCsv = implode("\n", [
            'ID Submission Lama,Waktu,Nama Lengkap,Nomor WhatsApp,Status,URL',
            'OLD-001,"Selasa, 14 Februari 2023 10:06 am",Budi Baru,081311115999,Belum di Baca,www.almira-travel.com/lamarankerja',
            'OLD-002,"Rabu, 15 Maret 2023 6:54 pm",Siti Baru,085218329999,Belum di Baca,www.almira-travel.com/lamarankerja',
            ',"2023-02-15 08:00:00",Rina Tanpa ID,081234567890,Belum di Baca,www.almira-travel.com/lamarankerja',
        ])."\n";

        $this->actingAs($admin)
            ->post(route('submissions.import.store'), [
                'form_id' => $form->id,
                'file' => UploadedFile::fake()->createWithContent('lama-ulang.csv', $modifiedCsv),
            ])
            ->assertRedirect();

        $secondImport = SubmissionImport::query()->orderByDesc('id')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('submissions.import.mapping.save', $secondImport), ['mapping' => $mapping])
            ->assertRedirect(route('submissions.import.show', $secondImport));

        $secondImport->refresh();
        $this->assertSame(SubmissionImport::STATUS_COMPLETED, $secondImport->status);
        $this->assertSame(3, $secondImport->processed_rows);
        $this->assertSame(0, $secondImport->imported_rows);
        $this->assertSame(3, $secondImport->skipped_rows);
        $this->assertSame(0, $secondImport->failed_rows);
        $this->assertSame(3, Submission::query()->count());
        $this->assertSame('Budi Santoso', $first->fresh()->revisions->firstOrFail()->answers['fld_nama']);
    }

    public function test_xlsx_upload_auto_maps_and_imports_dates_and_numbers(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
            $this->dateField('fld_tanggal', 'tanggal_lahir', ['label' => 'Tanggal Lahir']),
            $this->numberField('fld_gaji', 'gaji', ['label' => 'Gaji']),
        ], 'Form XLSX');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['Nama', 'Tanggal Lahir', 'Gaji'], null, 'A1');
        $sheet->setCellValue('A2', 'Andi');
        $sheet->setCellValue('B2', new DateTime('1990-02-14'));
        $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('dd-mm-yyyy');
        $sheet->setCellValue('C2', 7000000);

        $tempPath = tempnam(sys_get_temp_dir(), 'import-xlsx-');
        $this->assertIsString($tempPath);
        (new Xlsx($spreadsheet))->save($tempPath);
        $spreadsheet->disconnectWorksheets();

        try {
            $this->actingAs($admin)
                ->post(route('submissions.import.store'), [
                    'form_id' => $form->id,
                    'file' => new UploadedFile(
                        $tempPath,
                        'data-lama.xlsx',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        null,
                        true,
                    ),
                ])
                ->assertRedirect();
        } finally {
            @unlink($tempPath);
        }

        $import = SubmissionImport::query()->firstOrFail();
        $this->assertSame(SubmissionImport::SOURCE_COLUMNS, $import->source_mode);
        $this->assertSame('xlsx', $import->file_extension);
        $this->assertSame(1, $import->total_rows);

        $this->actingAs($admin)
            ->get(route('submissions.import.mapping', $import))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/import/mapping')
                ->where('mapping', function ($mapping): bool {
                    $mapping = $this->propArray($mapping);

                    return ($mapping['col:0'] ?? null) === 'fld_nama'
                        && ($mapping['col:1'] ?? null) === 'fld_tanggal'
                        && ($mapping['col:2'] ?? null) === 'fld_gaji';
                })
            );

        $this->actingAs($admin)
            ->post(route('submissions.import.mapping.save', $import), [
                'mapping' => [
                    'col:0' => 'fld_nama',
                    'col:1' => 'fld_tanggal',
                    'col:2' => 'fld_gaji',
                ],
            ])
            ->assertRedirect(route('submissions.import.show', $import));

        $import->refresh();
        $this->assertSame(SubmissionImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(1, $import->imported_rows);

        $submission = Submission::query()->firstOrFail();
        $answers = $submission->revisions->firstOrFail()->answers;
        $this->assertSame('Andi', $answers['fld_nama']);
        $this->assertSame('1990-02-14', $answers['fld_tanggal']);
        $this->assertSame(7000000, $answers['fld_gaji']);
    }

    public function test_form_permanent_delete_cleans_up_imports_and_stored_files(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Draft Dengan Import');
        $draft = $this->workingDraft($form);
        $path = 'draft-import.csv';
        Storage::disk('imports')->put($path, "Nama\nA\n");

        $import = SubmissionImport::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $draft->id,
            'created_by' => $admin->id,
            'original_name' => 'draft-import.csv',
            'disk' => 'imports',
            'file_path' => $path,
            'file_size' => 8,
            'file_extension' => 'csv',
            'source_mode' => SubmissionImport::SOURCE_COLUMNS,
            'source_columns' => [['key' => 'col:0', 'label' => 'Nama', 'kind' => 'column']],
            'status' => SubmissionImport::STATUS_UPLOADED,
            'total_rows' => 1,
        ]);
        SubmissionImportError::query()->create([
            'submission_import_id' => $import->id,
            'row_number' => 2,
            'errors' => [['field' => 'Baris', 'message' => 'Contoh error.']],
        ]);

        app(FormDeleter::class)->deleteDraft($form, $admin);

        $this->assertDatabaseMissing('submission_imports', ['id' => $import->id]);
        $this->assertDatabaseMissing('submission_import_errors', ['submission_import_id' => $import->id]);
        Storage::disk('imports')->assertMissing($path);
        $this->assertDatabaseMissing('forms', ['id' => $form->id]);
    }
}
