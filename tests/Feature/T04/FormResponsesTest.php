<?php

namespace Tests\Feature\T04;

use App\Enums\FormStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

class FormResponsesTest extends T04TestCase
{
    public function test_per_form_responses_page_returns_dynamic_columns_and_formatted_latest_values(): void
    {
        $this->seedRegionFixtures();

        $admin = User::factory()->admin()->create();
        $csA = User::factory()->create(['name' => 'CS A']);
        $csB = User::factory()->create(['name' => 'CS B']);

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Jamaah', 'required' => true]),
            $this->selectField('fld_paket', 'paket', ['label' => 'Paket']),
            $this->regionField('fld_provinsi', 'provinsi', 'province', null, ['label' => 'Provinsi']),
            $this->fileField('fld_berkas', 'berkas', ['label' => 'KTP']),
            $this->currencyField('fld_biaya', 'biaya', ['label' => 'Biaya']),
            [
                'id' => 'fld_judul',
                'type' => 'heading',
                'width' => 12,
                'text' => 'Judul',
            ],
        ], 'Form Respons');

        $version = $this->publishedVersion($form);
        $file = $this->createStoredFile($version, 'fld_berkas', $csA, 'ktp.pdf', 'application/pdf', 100);

        $s1 = $this->createSubmission($csA, $form, [
            'fld_nama' => 'Budi',
            'fld_paket' => 'reguler',
            'fld_provinsi' => '31',
            'fld_berkas' => [(string) $file->id],
            'fld_biaya' => 1500000,
        ], $version, Carbon::parse('2026-12-18 09:00:00', 'UTC'));

        $this->addRevision($s1, $csB, [
            'fld_nama' => 'Budi Santoso',
            'fld_paket' => 'premium',
            'fld_provinsi' => '31',
            'fld_berkas' => [(string) $file->id],
            'fld_biaya' => 1250000,
        ], 'Koreksi nama', Carbon::parse('2026-12-18 10:00:00', 'UTC'));

        $s2 = $this->createSubmission($csB, $form, [
            'fld_nama' => 'Siti',
        ], $version, Carbon::parse('2026-12-18 11:00:00', 'UTC'));

        $this->actingAs($csA)
            ->get(route('forms.submissions.index', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/submissions/index')
                ->where('form.id', $form->id)
                ->where('form.name', 'Form Respons')
                ->where('form.status', 'published')
                ->has('columns', 5)
                ->where('columns.0', ['key' => 'nama', 'label' => 'Nama Jamaah'])
                ->where('columns.1.key', 'paket')
                ->where('columns.4.key', 'biaya')
                ->has('submissions.data', 2)
                ->where('submissions.meta.total', 2)
                ->where('submissions.data.0.id', $s2->id)
                ->where('submissions.data.0.values.nama', 'Siti')
                ->where('submissions.data.0.values.paket', '')
                ->where('submissions.data.1.id', $s1->id)
                ->where('submissions.data.1.values.nama', 'Budi Santoso')
                ->where('submissions.data.1.values.paket', 'Premium')
                ->where('submissions.data.1.values.provinsi', 'Daerah Khusus Ibukota Jakarta')
                ->where('submissions.data.1.values.berkas', 'ktp.pdf')
                ->where('submissions.data.1.values.biaya', 'Rp 1.250.000')
                ->where('submissions.data.1.current_revision_no', 2)
                ->where('submissions.data.1.last_edited_by.name', 'CS B')
                ->where('submissions.data.1.is_deleted', false)
                ->where('filters.created_by', null)
            );

        $this->actingAs($csA)
            ->get(route('forms.submissions.index', ['form' => $form, 'created_by' => $csA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.created_by', $csA->id)
                ->has('submissions.data', 1)
                ->where('submissions.data.0.id', $s1->id)
                ->where('submissions.meta.total', 1)
            );
    }

    public function test_columns_union_versions_and_values_follow_each_submission_version(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
            $this->textField('fld_lama', 'lama', ['label' => 'Field Lama']),
        ], 'Form Versi');

        $v1 = $this->publishedVersion($form);
        $s1 = $this->createSubmission($cs, $form, [
            'fld_nama' => 'Lama',
            'fld_lama' => 'Nilai Lama',
        ], $v1, Carbon::parse('2026-12-17 08:00:00', 'UTC'));

        $form = $this->publishNewVersion($admin, $form, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama Terbaru']),
            $this->textField('fld_baru', 'baru', ['label' => 'Field Baru']),
        ]);

        $v2 = $this->publishedVersion($form);
        $s2 = $this->createSubmission($cs, $form, [
            'fld_nama' => 'Baru',
            'fld_baru' => 'Nilai Baru',
        ], $v2, Carbon::parse('2026-12-18 08:00:00', 'UTC'));

        $this->actingAs($cs)
            ->get(route('forms.submissions.index', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('columns', 3)
                ->where('columns.0', ['key' => 'nama', 'label' => 'Nama Terbaru'])
                ->where('columns.1', ['key' => 'baru', 'label' => 'Field Baru'])
                ->where('columns.2', ['key' => 'lama', 'label' => 'Field Lama'])
                ->where('submissions.data.0.id', $s2->id)
                ->where('submissions.data.0.values.nama', 'Baru')
                ->where('submissions.data.0.values.baru', 'Nilai Baru')
                ->where('submissions.data.0.values.lama', '')
                ->where('submissions.data.1.id', $s1->id)
                ->where('submissions.data.1.values.nama', 'Lama')
                ->where('submissions.data.1.values.baru', '')
                ->where('submissions.data.1.values.lama', 'Nilai Lama')
            );
    }

    public function test_per_form_responses_access_draft_visibility_and_trashed_handling(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Akses');

        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Budi']);

        $this->get(route('forms.submissions.index', $form))
            ->assertRedirect(route('login'));

        // CS may only see active submissions; trashed filter is Admin-only.
        $this->actingAs($cs)
            ->get(route('forms.submissions.index', ['form' => $form, 'trashed' => 'only']))
            ->assertForbidden();

        $submission->delete();

        $this->actingAs($cs)
            ->get(route('forms.submissions.index', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.meta.total', 0)
                ->has('submissions.data', 0)
            );

        $this->actingAs($admin)
            ->get(route('forms.submissions.index', ['form' => $form, 'trashed' => 'only']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.meta.total', 1)
                ->where('submissions.data.0.id', $submission->id)
                ->where('submissions.data.0.is_deleted', true)
            );

        // Draft forms are hidden from CS but visible as an empty responses page for Admin.
        $draftForm = $this->createFormViaService($admin, 'Form Draft');

        $this->actingAs($cs)
            ->get(route('forms.submissions.index', $draftForm))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('forms.submissions.index', $draftForm))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/submissions/index')
                ->where('form.status', 'draft')
                ->has('columns', 0)
                ->where('submissions.meta.total', 0)
            );

        // /forms includes the active submission count used by the responses button.
        $this->actingAs($cs)
            ->get(route('forms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/index')
                ->where('forms.0.id', $form->id)
                ->where('forms.0.submissions_count', 0)
            );

        // Archived forms remain accessible for historical responses.
        $form->update(['status' => FormStatus::Archived]);

        $this->actingAs($cs)
            ->get(route('forms.submissions.index', $form))
            ->assertOk();
    }

    public function test_duplicate_field_labels_are_disambiguated_in_columns(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $form = $this->publishFields($admin, [
            $this->textField('fld_nama_satu', 'nama_satu', ['label' => 'Nama Lengkap']),
            $this->textField('fld_nama_dua', 'nama_dua', ['label' => 'Nama Lengkap']),
            $this->textField('fld_alamat', 'alamat', ['label' => 'Alamat']),
        ], 'Form Label Ganda');

        $this->actingAs($cs)
            ->get(route('forms.submissions.index', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('columns', 3)
                ->where('columns.0', ['key' => 'nama_satu', 'label' => 'Nama Lengkap'])
                ->where('columns.1', ['key' => 'nama_dua', 'label' => 'Nama Lengkap (2)'])
                ->where('columns.2', ['key' => 'alamat', 'label' => 'Alamat'])
            );
    }
}
