<?php

namespace Tests\Feature\T02;

use App\Enums\FormStatus;
use App\Models\ActivityLog;
use App\Models\File;
use App\Models\Form;
use App\Models\FormSheetIntegration;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\User;
use App\Services\FormAssetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsFormFixtures;
use Tests\TestCase;

class FormDeletionTest extends TestCase
{
    use BuildsFormFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('form_assets');
        Storage::fake('files');
    }

    public function test_admin_can_permanently_delete_draft_form_without_submissions_and_cleanup_related_data(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->createFormViaService($admin, 'Form Draft Tes');
        $draft = $this->workingDraft($form);

        $asset = app(FormAssetService::class)->store(
            $form,
            $admin,
            UploadedFile::fake()->image('logo.png', 10, 10),
        );
        $assetPath = $asset->path;
        Storage::disk('form_assets')->assertExists($assetPath);

        $filePath = 'files/'.$form->id.'/'.$draft->id.'/draft.pdf';
        Storage::disk('files')->put($filePath, 'draft-file-content');
        $file = File::query()->create([
            'form_version_id' => $draft->id,
            'field_id' => 'fld_berkas',
            'uploaded_by' => $admin->id,
            'submission_id' => null,
            'original_name' => 'draft.pdf',
            'disk' => 'files',
            'path' => $filePath,
            'mime_type' => 'application/pdf',
            'size_bytes' => 18,
            'checksum_sha256' => hash('sha256', 'draft-file-content'),
        ]);

        SubmissionDraft::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $draft->id,
            'user_id' => $admin->id,
            'answers' => [],
        ]);

        $integration = FormSheetIntegration::query()->create([
            'form_id' => $form->id,
            'name' => 'Draft Sync',
            'spreadsheet_id' => 'draft-spreadsheet',
            'sheet_name' => 'Sheet1',
            'is_active' => false,
            'export_existing' => false,
            'created_by' => $admin->id,
        ]);

        $url = route('admin.forms.destroy', $form);

        $this->delete($url, ['confirmation_name' => $form->name])
            ->assertRedirect(route('login'));

        $this->actingAs($cs)
            ->delete($url, ['confirmation_name' => $form->name])
            ->assertForbidden();

        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete($url, ['confirmation_name' => 'Nama Salah'])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasErrors('confirmation_name');

        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete($url, [])
            ->assertSessionHasErrors('confirmation_name');

        $this->assertDatabaseHas('forms', ['id' => $form->id]);
        $this->assertDatabaseHas('form_versions', ['id' => $draft->id]);
        $this->assertDatabaseHas('form_assets', ['id' => $asset->id]);
        $this->assertDatabaseHas('files', ['id' => $file->id]);
        Storage::disk('form_assets')->assertExists($assetPath);
        Storage::disk('files')->assertExists($filePath);

        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete($url, ['confirmation_name' => '  '.$form->name.'  '])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form dihapus permanen.');

        $this->assertDatabaseMissing('forms', ['id' => $form->id]);
        $this->assertDatabaseMissing('form_versions', ['id' => $draft->id]);
        $this->assertDatabaseMissing('form_assets', ['id' => $asset->id]);
        $this->assertDatabaseMissing('files', ['id' => $file->id]);
        $this->assertDatabaseMissing('submission_drafts', ['form_id' => $form->id]);
        $this->assertDatabaseMissing('form_sheet_integrations', ['id' => $integration->id]);
        Storage::disk('form_assets')->assertMissing($assetPath);
        Storage::disk('files')->assertMissing($filePath);

        $log = ActivityLog::query()->where('action', 'form_deleted')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(Form::class, $log->subject_type);
        $this->assertSame($form->id, $log->subject_id);
        $this->assertSame([
            'form_id' => $form->id,
            'form_name' => 'Form Draft Tes',
            'form_slug' => $form->slug,
        ], $log->metadata);

        // Log lama form tetap tersimpan dan riwayat menampilkan penghapusan.
        $this->assertSame(1, ActivityLog::query()
            ->where('action', 'form_created')
            ->where('subject_id', $form->id)
            ->count());

        $this->actingAs($admin)
            ->get(route('admin.history.index', ['action' => 'form_deleted']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.meta.total', 1)
                ->where('activities.data.0.action_label', 'Menghapus form')
                ->where('activities.data.0.summary', 'Form "Form Draft Tes" dihapus permanen.')
                ->where('activities.data.0.subject_type', 'form')
                ->where('activities.data.0.subject_label', 'Form Draft Tes')
                ->where('activities.data.0.subject_url', null)
            );
    }

    public function test_admin_can_permanently_delete_archived_form_without_submissions_but_published_must_be_archived_first(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->createFormViaService($admin, 'Form Arsip Tanpa Submission');
        $draft = $this->setDraftSchema($form, $this->validSingleFieldSchema());
        $this->actingAs($admin)
            ->postJson(route('admin.forms.publish', $form), ['version_id' => $draft->id])
            ->assertOk();

        // Published tidak dapat dihapus langsung meskipun belum ada submission.
        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete(route('admin.forms.destroy', $form), [
                'confirmation_name' => $form->name,
            ])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasErrors(['form' => 'Form yang sudah dipublikasikan harus diarsipkan terlebih dahulu sebelum dapat dihapus permanen.']);
        $this->assertDatabaseHas('forms', ['id' => $form->id]);

        // Setelah diarsipkan dan tanpa submission, hapus permanen diizinkan.
        $this->actingAs($admin)
            ->postJson(route('admin.forms.archive', $form))
            ->assertOk();
        $form->refresh();
        $this->assertSame(FormStatus::Archived, $form->status);

        $this->actingAs($admin)
            ->get(route('admin.forms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms', function ($forms) use ($form): bool {
                    $forms = collect($forms)->map(fn ($row) => (array) $row)->keyBy('id');

                    return ($forms[$form->id]['status'] ?? null) === 'archived'
                        && ($forms[$form->id]['can_delete'] ?? null) === true;
                })
            );

        $versionsCount = FormVersion::query()->where('form_id', $form->id)->count();
        $this->assertGreaterThan(0, $versionsCount);

        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete(route('admin.forms.destroy', $form), [
                'confirmation_name' => $form->name,
            ])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form dihapus permanen.');

        $this->assertDatabaseMissing('forms', ['id' => $form->id]);
        $this->assertSame(0, FormVersion::query()->where('form_id', $form->id)->count());
        $this->assertSame(1, ActivityLog::query()->where('action', 'form_deleted')->count());
    }

    public function test_delete_rejects_draft_with_submission_published_and_archived_with_submissions(): void
    {
        $admin = User::factory()->admin()->create();

        // Draft yang secara data sudah memiliki submission ditolak.
        $draftWithSubmission = $this->createFormViaService($admin, 'Form Draft Ada Submission');
        $draftVersion = $this->workingDraft($draftWithSubmission);
        Submission::query()->create([
            'form_id' => $draftWithSubmission->id,
            'form_version_id' => $draftVersion->id,
            'created_by' => $admin->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'last_edited_by' => null,
            'last_edited_at' => null,
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete(route('admin.forms.destroy', $draftWithSubmission), [
                'confirmation_name' => $draftWithSubmission->name,
            ])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasErrors(['form' => 'Form yang sudah memiliki submission tidak dapat dihapus permanen.']);

        $this->assertDatabaseHas('forms', ['id' => $draftWithSubmission->id]);
        $this->assertDatabaseHas('form_versions', ['id' => $draftVersion->id]);
        $this->assertSame(0, ActivityLog::query()->where('action', 'form_deleted')->count());

        // Form published ditolak.
        $published = $this->createFormViaService($admin, 'Form Published Hapus');
        $draft = $this->setDraftSchema($published, $this->validSingleFieldSchema());
        $this->actingAs($admin)
            ->postJson(route('admin.forms.publish', $published), ['version_id' => $draft->id])
            ->assertOk();

        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete(route('admin.forms.destroy', $published), [
                'confirmation_name' => $published->name,
            ])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasErrors(['form' => 'Form yang sudah dipublikasikan harus diarsipkan terlebih dahulu sebelum dapat dihapus permanen.']);

        $this->assertSame(FormStatus::Published, $published->fresh()->status);
        $this->assertDatabaseHas('forms', ['id' => $published->id]);

        // Form archived yang pernah punya submission (meski sudah soft-deleted) ditolak.
        $this->actingAs($admin)
            ->postJson(route('admin.forms.archive', $published))
            ->assertOk();
        $published->refresh();
        $this->assertSame(FormStatus::Archived, $published->status);
        $this->assertNotNull($published->current_version_id);

        $trashedSubmission = Submission::query()->create([
            'form_id' => $published->id,
            'form_version_id' => $published->current_version_id,
            'created_by' => $admin->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'last_edited_by' => null,
            'last_edited_at' => null,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $trashedSubmission->delete();

        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete(route('admin.forms.destroy', $published), [
                'confirmation_name' => $published->name,
            ])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasErrors(['form' => 'Form yang sudah memiliki submission tidak dapat dihapus permanen.']);

        $this->assertSame(FormStatus::Archived, $published->fresh()->status);
        $this->assertDatabaseHas('forms', ['id' => $published->id]);
        $this->assertSame(0, ActivityLog::query()->where('action', 'form_deleted')->count());

        $this->actingAs($admin)
            ->get(route('admin.forms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms', function ($forms) use ($published): bool {
                    $forms = collect($forms)->map(fn ($row) => (array) $row)->keyBy('id');

                    return ($forms[$published->id]['can_delete'] ?? null) === false;
                })
            );
    }
}
