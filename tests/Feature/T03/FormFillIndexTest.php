<?php

namespace Tests\Feature\T03;

use App\Models\File;
use App\Models\Form;
use App\Models\SubmissionDraft;
use App\Models\User;
use App\Services\DraftService;
use App\Services\FormArchiver;
use App\Support\Iso8601;
use Inertia\Testing\AssertableInertia as Assert;

class FormFillIndexTest extends T03TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function simpleFields(): array
    {
        return [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', [
                'label' => 'Nama Lengkap',
                'required' => true,
            ]),
            [
                'id' => 'fld_berkas',
                'type' => 'file_upload',
                'key' => 'berkas',
                'label' => 'Berkas',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'multiple' => true,
                'maxFiles' => 2,
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'visibleWhen' => null,
            ],
        ];
    }

    public function test_forms_index_lists_only_published_forms_sorted_by_name_with_own_draft_marker(): void
    {
        $admin = User::factory()->admin()->create();
        $csA = User::factory()->create();
        $csB = User::factory()->create();

        $alpha = $this->publishFields($admin, $this->simpleFields(), 'Alpha Umroh');
        $alpha->description = 'Paket umroh reguler';
        $alpha->save();

        $beta = $this->publishFields($admin, $this->simpleFields(), 'Beta Haji');
        $draftOnly = $this->createFormViaService($admin, 'Gamma Draft');
        $archived = $this->publishFields($admin, $this->simpleFields(), 'Delta Arsip');
        app(FormArchiver::class)->archive($archived, $admin);

        $draftA = SubmissionDraft::query()->create([
            'form_id' => $beta->id,
            'form_version_id' => $this->publishedVersion($beta)->id,
            'user_id' => $csA->id,
            'answers' => ['fld_nama_lengkap' => 'Draft A'],
        ]);

        SubmissionDraft::query()->create([
            'form_id' => $alpha->id,
            'form_version_id' => $this->publishedVersion($alpha)->id,
            'user_id' => $csB->id,
            'answers' => ['fld_nama_lengkap' => 'Draft B'],
        ]);

        $this->actingAs($csA)->get('/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/index')
                ->has('forms', 2)
                ->where('forms.0.id', $alpha->id)
                ->where('forms.0.name', 'Alpha Umroh')
                ->where('forms.0.description', 'Paket umroh reguler')
                ->where('forms.0.published_version_no', 1)
                ->where('forms.0.draft', null)
                ->where('forms.1.id', $beta->id)
                ->where('forms.1.name', 'Beta Haji')
                ->where('forms.1.description', null)
                ->where('forms.1.published_version_no', 1)
                ->where('forms.1.draft.updated_at', Iso8601::utcRequired($draftA->refresh()->updated_at))
            );

        // User B only sees their own draft on Alpha.
        $this->actingAs($csB)->get('/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('forms', 2)
                ->where('forms.0.draft.updated_at', fn ($value) => is_string($value))
                ->where('forms.1.draft', null)
            );

        // Draft-only and archived forms never appear.
        $this->assertNull($draftOnly->current_version_id);
        $this->assertSame('archived', $archived->refresh()->status->value);
    }

    public function test_forms_index_requires_login_and_admin_can_view(): void
    {
        $this->get('/forms')->assertRedirect(route('login'));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/forms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('forms/index')->has('forms', 0));
    }

    public function test_fill_page_returns_published_form_props_draft_and_referenced_files(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $form = $this->publishFields($admin, $this->simpleFields(), 'Form Isi');
        $version = $this->publishedVersion($form);

        $referenced = $this->createStoredFile($version, 'fld_berkas', $user, 'ktp.jpg', 'image/jpeg', 2048);
        $this->createStoredFile($version, 'fld_berkas', $user, 'tidak-dipakai.png', 'image/png', 100);
        $draft = SubmissionDraft::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $version->id,
            'user_id' => $user->id,
            'answers' => [
                'fld_nama_lengkap' => 'Nama Draft',
                'fld_berkas' => [(string) $referenced->id],
            ],
        ]);

        $this->actingAs($user)->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('form.id', $form->id)
                ->where('form.name', 'Form Isi')
                ->where('version.id', $version->id)
                ->where('version.version_no', 1)
                ->where('version.schema.schemaVersion', 1)
                ->where('draft.answers.fld_nama_lengkap', 'Nama Draft')
                ->where('draft.answers.fld_berkas', [(string) $referenced->id])
                ->where('draft.updated_at', Iso8601::utcRequired($draft->refresh()->updated_at))
                ->where('files.'.$referenced->id.'.id', $referenced->id)
                ->where('files.'.$referenced->id.'.original_name', 'ktp.jpg')
                ->where('files.'.$referenced->id.'.mime_type', 'image/jpeg')
                ->where('files.'.$referenced->id.'.size_bytes', 2048)
                ->where('files.'.$referenced->id.'.preview_url', '/files/'.$referenced->id)
                ->where('files.'.$referenced->id.'.download_url', '/files/'.$referenced->id.'/download')
                ->has('files', 1)
                ->where('upgradeNotice', null)
            );
    }

    public function test_fill_page_without_draft_has_null_draft_and_empty_files(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $form = $this->publishFields($admin, $this->simpleFields());
        $version = $this->publishedVersion($form);

        $this->createStoredFile($version, 'fld_berkas', $user);

        $this->actingAs($user)->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('draft', null)
                ->where('files', [])
                ->where('upgradeNotice', null)
            );
    }

    public function test_fill_page_returns_404_for_draft_archived_and_missing_forms_and_requires_login(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $draftForm = $this->createFormViaService($admin, 'Form Draft');
        $archived = $this->publishFields($admin, $this->simpleFields(), 'Form Arsip');
        app(FormArchiver::class)->archive($archived, $admin);

        $this->actingAs($cs)->get(route('forms.fill', $draftForm))->assertNotFound();
        $this->actingAs($cs)->get(route('forms.fill', $archived))->assertNotFound();
        $this->actingAs($cs)->get('/forms/999999/fill')->assertNotFound();

        auth()->logout();
        $published = $this->publishedFieldsSafe($admin);

        $this->get(route('forms.fill', $published))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('draft', null)
                ->where('files', [])
                ->where('upgradeNotice', null)
                ->where('submitted', false)
            );
    }

    private function publishedFieldsSafe(User $admin): Form
    {
        return $this->publishFields($admin, $this->simpleFields(), 'Form Publik');
    }

    public function test_get_fill_migrates_old_draft_to_latest_published_version_and_returns_notice(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $v1Fields = [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', ['label' => 'Nama', 'required' => true]),
            $this->textField('fld_dihapus', 'dihapus', ['label' => 'Dihapus']),
            $this->textField('fld_tipe_berubah', 'tipe_berubah', ['label' => 'Tipe Berubah']),
            [
                'id' => 'fld_berkas',
                'type' => 'file_upload',
                'key' => 'berkas',
                'label' => 'Berkas',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'multiple' => true,
                'maxFiles' => 2,
                'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
                'visibleWhen' => null,
            ],
        ];

        $form = $this->publishFields($admin, $v1Fields, 'Form Migrasi');
        $v1 = $this->publishedVersion($form);
        $file = $this->createStoredFile($v1, 'fld_berkas', $user, 'lama.jpg', 'image/jpeg', 512);

        app(DraftService::class)->saveDraft($form, $v1, $user, [
            'fld_nama_lengkap' => 'Nama Lama',
            'fld_dihapus' => 'Hapus Saya',
            'fld_tipe_berubah' => '123',
            'fld_berkas' => [(string) $file->id],
        ]);

        $v2Fields = [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', ['label' => 'Nama', 'required' => true]),
            $this->textField('fld_baru', 'baru', ['label' => 'Field Baru']),
            [
                'id' => 'fld_tipe_berubah',
                'type' => 'number',
                'key' => 'tipe_berubah',
                'label' => 'Tipe Berubah',
                'placeholder' => null,
                'helpText' => null,
                'required' => false,
                'width' => 12,
                'visibleWhen' => null,
            ],
            $v1Fields[3],
        ];

        $this->publishNewVersion($admin, $form, $v2Fields);
        $form->refresh();
        $v2 = $this->publishedVersion($form);

        $this->assertNotSame($v1->id, $v2->id);

        $this->actingAs($user)->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('version.id', $v2->id)
                ->where('version.version_no', 2)
                ->where('upgradeNotice', DraftService::UPGRADE_NOTICE)
                ->where('draft.answers.fld_nama_lengkap', 'Nama Lama')
                ->where('draft.answers.fld_berkas', [(string) $file->id])
                ->missing('draft.answers.fld_dihapus')
                ->missing('draft.answers.fld_tipe_berubah')
                ->missing('draft.answers.fld_baru')
                ->where('files.'.$file->id.'.original_name', 'lama.jpg')
            );

        $draft = SubmissionDraft::query()->where('form_id', $form->id)->where('user_id', $user->id)->firstOrFail();
        $this->assertSame($v2->id, $draft->form_version_id);
        $this->assertSame('Nama Lama', $draft->answers['fld_nama_lengkap'] ?? null);
        $this->assertArrayNotHasKey('fld_dihapus', $draft->answers);
        $this->assertArrayNotHasKey('fld_tipe_berubah', $draft->answers);
        $this->assertArrayNotHasKey('fld_baru', $draft->answers);

        // Referenced unbound file is rebound to the new published version.
        $this->assertSame($v2->id, File::query()->findOrFail($file->id)->form_version_id);

        // Second open: already migrated, no notice.
        $this->actingAs($user)->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('upgradeNotice', null)
                ->where('draft.answers.fld_nama_lengkap', 'Nama Lama')
            );
    }
}
