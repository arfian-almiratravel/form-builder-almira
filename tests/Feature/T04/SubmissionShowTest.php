<?php

namespace Tests\Feature\T04;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

class SubmissionShowTest extends T04TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function fullFields(): array
    {
        return [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->textField('fld_catatan', 'catatan', ['label' => 'Catatan']),
            $this->selectField('fld_paket', 'paket', ['label' => 'Paket']),
            $this->fileField('fld_berkas', 'berkas', ['label' => 'Berkas']),
            $this->dateField('fld_tanggal', 'tanggal', ['label' => 'Tanggal']),
            $this->numberField('fld_umur', 'umur', ['label' => 'Umur']),
            $this->currencyField('fld_biaya', 'biaya', ['label' => 'Biaya']),
            $this->regionField('fld_provinsi', 'provinsi', 'province', null, ['label' => 'Provinsi']),
        ];
    }

    public function test_show_returns_contract_props_answers_files_revisions_and_formatted_diff(): void
    {
        $this->seedRegionFixtures();

        $admin = User::factory()->admin()->create();
        $creator = User::factory()->create(['name' => 'Pembuat']);
        $editor = User::factory()->create(['name' => 'Pengedit']);
        $viewer = User::factory()->create(['name' => 'Pelihat']);
        $form = $this->publishFields($admin, $this->fullFields(), 'Form Detail');
        $version = $this->publishedVersion($form);

        $oldFile = $this->createStoredFile($version, 'fld_berkas', $creator, 'berkas-lama.pdf', 'application/pdf', 256);
        $newFile = $this->createStoredFile($version, 'fld_berkas', $creator, 'berkas-baru.png', 'image/png', 512);

        $rev1Answers = [
            'fld_nama' => 'Nama Lama',
            'fld_catatan' => 'Catatan Tetap',
            'fld_paket' => 'reguler',
            'fld_berkas' => [(string) $oldFile->id],
            'fld_tanggal' => '2025-01-01',
            'fld_umur' => 20,
            'fld_biaya' => 1_000_000,
            'fld_provinsi' => '31',
        ];
        $rev2Answers = [
            'fld_nama' => 'Nama Baru',
            'fld_catatan' => 'Catatan Tetap',
            'fld_paket' => 'premium',
            'fld_berkas' => [(string) $newFile->id],
            'fld_tanggal' => '2025-02-01',
            'fld_umur' => 30,
            'fld_biaya' => 2_500_000,
            'fld_provinsi' => '32',
        ];

        $submission = $this->createSubmission(
            $creator,
            $form,
            $rev1Answers,
            null,
            Carbon::parse('2026-12-17T01:00:00Z'),
        );
        $oldFile->update(['submission_id' => $submission->id]);
        $newFile->update(['submission_id' => $submission->id]);
        $this->addRevision(
            $submission,
            $editor,
            $rev2Answers,
            'Perubahan data',
            Carbon::parse('2026-12-17T02:00:00Z'),
        );

        $this->actingAs($viewer)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->where('submission', [
                    'id' => $submission->id,
                    'form_id' => $form->id,
                    'form_name' => 'Form Detail',
                    'created_by' => ['id' => $creator->id, 'name' => 'Pembuat'],
                    'submitted_at' => '2026-12-17T01:00:00Z',
                    'current_revision_no' => 2,
                    'last_edited_by' => ['id' => $editor->id, 'name' => 'Pengedit'],
                    'last_edited_at' => '2026-12-17T02:00:00Z',
                    'deleted_at' => null,
                    'recorded_at' => null,
                    'recorded_by' => null,
                    'submitter_ip' => null,
                    'submitter_user_agent' => null,
                    'submitter_page_url' => null,
                ])
                ->where('schema.schemaVersion', 1)
                ->where('schema.sections.0.fields.0.id', 'fld_nama')
                ->where('answers', function ($answers) use ($rev2Answers): bool {
                    $answers = $answers instanceof Collection ? $answers->all() : (array) $answers;
                    ksort($answers);
                    ksort($rev2Answers);

                    return $answers === $rev2Answers;
                })
                ->has('files', 1)
                ->where('regionNames', function ($names): bool {
                    $names = $names instanceof Collection
                        ? $names->all()
                        : (array) $names;

                    return $names === ['province' => [32 => 'Jawa Barat']];
                })
                ->where('files.'.$newFile->id, [
                    'id' => $newFile->id,
                    'original_name' => 'berkas-baru.png',
                    'mime_type' => 'image/png',
                    'size_bytes' => 512,
                    'preview_url' => '/files/'.$newFile->id,
                    'download_url' => '/files/'.$newFile->id.'/download',
                ])
                ->missing('files.'.$oldFile->id)
                ->has('revisions', 2)
                ->where('revisions.0.revision_no', 2)
                ->where('revisions.0.edited_by', ['id' => $editor->id, 'name' => 'Pengedit'])
                ->where('revisions.0.created_at', '2026-12-17T02:00:00Z')
                ->where('revisions.0.change_reason', 'Perubahan data')
                ->where('revisions.0.changes', [
                    ['field_id' => 'fld_nama', 'label' => 'Nama', 'before' => 'Nama Lama', 'after' => 'Nama Baru'],
                    ['field_id' => 'fld_paket', 'label' => 'Paket', 'before' => 'Reguler', 'after' => 'Premium'],
                    ['field_id' => 'fld_berkas', 'label' => 'Berkas', 'before' => 'berkas-lama.pdf', 'after' => 'berkas-baru.png'],
                    ['field_id' => 'fld_tanggal', 'label' => 'Tanggal', 'before' => '2025-01-01', 'after' => '2025-02-01'],
                    ['field_id' => 'fld_umur', 'label' => 'Umur', 'before' => '20', 'after' => '30'],
                    ['field_id' => 'fld_biaya', 'label' => 'Biaya', 'before' => 'Rp 1.000.000', 'after' => 'Rp 2.500.000'],
                    ['field_id' => 'fld_provinsi', 'label' => 'Provinsi', 'before' => 'Daerah Khusus Ibukota Jakarta', 'after' => 'Jawa Barat'],
                ])
                ->where('revisions.1.revision_no', 1)
                ->where('revisions.1.edited_by', ['id' => $creator->id, 'name' => 'Pembuat'])
                ->where('revisions.1.created_at', '2026-12-17T01:00:00Z')
                ->where('revisions.1.change_reason', null)
                ->where('revisions.1.changes', [])
            );
    }

    public function test_show_resolves_region_names_for_current_revision_and_omits_unknown_codes(): void
    {
        $this->seedRegionFixtures();

        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->regionField('fld_provinsi', 'provinsi', 'province', null, ['label' => 'Provinsi']),
            $this->regionField('fld_kota', 'kota', 'regency', 'fld_provinsi', ['label' => 'Kota']),
            $this->regionField('fld_kecamatan', 'kecamatan', 'district', 'fld_kota', ['label' => 'Kecamatan']),
            $this->regionField('fld_desa', 'desa', 'village', 'fld_kecamatan', ['label' => 'Desa']),
            $this->regionField('fld_provinsi_hilang', 'provinsi_hilang', 'province', null, ['label' => 'Provinsi Hilang']),
        ], 'Form Wilayah');

        $submission = $this->createSubmission($cs, $form, [
            'fld_provinsi' => '31',
            'fld_kota' => '31.71',
            'fld_kecamatan' => '31.71.01',
            'fld_desa' => '31.71.01.1001',
            'fld_provinsi_hilang' => '99',
        ], null, Carbon::parse('2026-12-17T01:00:00Z'));

        $this->actingAs($cs)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->where('regionNames', function ($names): bool {
                    $names = $names instanceof Collection
                        ? $names->all()
                        : (array) $names;

                    return $names === [
                        'province' => [31 => 'Daerah Khusus Ibukota Jakarta'],
                        'regency' => ['31.71' => 'Kota Administrasi Jakarta Pusat'],
                        'district' => ['31.71.01' => 'Gambir'],
                        'village' => ['31.71.01.1001' => 'Gambir'],
                    ];
                })
            );
    }

    public function test_show_diff_places_unknown_fields_last_with_best_available_label_and_empty_string(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->textField('fld_lama', 'lama', ['label' => 'Field Lama']),
        ], 'Form Versi Lama');

        $this->publishNewVersion($admin, $form, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);

        $submission = $this->createSubmission(
            $cs,
            $form,
            ['fld_nama' => 'Awal', 'fld_lama' => 'Isi Lama'],
            null,
            Carbon::parse('2026-12-17T01:00:00Z'),
        );
        $this->addRevision(
            $submission,
            $cs,
            ['fld_nama' => 'Berubah', 'fld_lama' => ''],
            null,
            Carbon::parse('2026-12-17T02:00:00Z'),
        );

        $this->actingAs($cs)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('revisions.0.changes', [
                    ['field_id' => 'fld_nama', 'label' => 'Nama', 'before' => 'Awal', 'after' => 'Berubah'],
                    ['field_id' => 'fld_lama', 'label' => 'Field Lama', 'before' => 'Isi Lama', 'after' => ''],
                ])
            );
    }

    public function test_deleted_submission_show_is_admin_only(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);
        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Isi'], null, Carbon::parse('2026-12-17T01:00:00Z'));
        $submission->delete();

        $this->actingAs($cs)
            ->get(route('submissions.show', $submission))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->where('submission.id', $submission->id)
                ->where('submission.deleted_at', fn ($v) => is_string($v) && str_ends_with($v, 'Z'))
            );
    }

    public function test_show_reflects_current_revision_answers_and_version_schema_after_newer_publish(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Detail Versi');

        $submission = $this->createSubmission(
            $cs,
            $form,
            ['fld_nama' => 'Versi Satu'],
            null,
            Carbon::parse('2026-12-17T01:00:00Z'),
        );

        $this->publishNewVersion($admin, $form, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->textField('fld_baru', 'baru', ['label' => 'Field Baru']),
        ]);

        $this->actingAs($cs)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/show')
                ->where('schema.sections.0.fields', function ($fields): bool {
                    $ids = collect($fields)->pluck('id')->all();

                    return $ids === ['fld_nama'];
                })
                ->where('answers', function ($answers): bool {
                    $answers = $answers instanceof Collection ? $answers->all() : (array) $answers;

                    return $answers === ['fld_nama' => 'Versi Satu'];
                })
            );
    }
}
