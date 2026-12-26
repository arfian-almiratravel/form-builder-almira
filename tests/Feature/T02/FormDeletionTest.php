<?php

namespace Tests\Feature\T02;

use App\Enums\FormStatus;
use App\Models\ActivityLog;
use App\Models\File;
use App\Models\Form;
use App\Models\FormSheetIntegration;
use App\Models\FormSheetSyncLog;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\SubmissionImport;
use App\Models\SubmissionImportError;
use App\Models\SubmissionRevision;
use App\Models\TelegramNotificationLog;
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
        Storage::fake('imports');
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

    public function test_published_form_can_be_deleted_directly_without_archiving(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->createFormViaService($admin, 'Form Published Langsung Hapus');
        $draft = $this->setDraftSchema($form, $this->validSingleFieldSchema());
        $this->actingAs($admin)
            ->postJson(route('admin.forms.publish', $form), ['version_id' => $draft->id])
            ->assertOk();
        $form->refresh();
        $this->assertSame(FormStatus::Published, $form->status);

        // Semua form dapat dihapus (can_delete=true) meskipun published.
        $this->actingAs($admin)
            ->get(route('admin.forms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms', function ($forms) use ($form): bool {
                    $forms = collect($forms)->map(fn ($row) => (array) $row)->keyBy('id');

                    return ($forms[$form->id]['status'] ?? null) === 'published'
                        && ($forms[$form->id]['can_delete'] ?? null) === true;
                })
            );

        $url = route('admin.forms.destroy', $form);

        // CS dan konfirmasi salah/kosong tetap ditolak tanpa perubahan data.
        $this->actingAs($cs)
            ->delete($url, ['confirmation_name' => $form->name])
            ->assertForbidden();
        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete($url, ['confirmation_name' => 'Nama Salah'])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasErrors(['confirmation_name' => 'Nama form yang diketik tidak sesuai.']);
        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete($url, [])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasErrors(['confirmation_name' => 'Ketik nama form untuk konfirmasi penghapusan.']);

        $this->assertDatabaseHas('forms', ['id' => $form->id]);
        $this->assertSame(0, ActivityLog::query()->where('action', 'form_deleted')->count());

        // Hapus langsung tanpa arsip; konfirmasi dengan spasi tepi tetap valid.
        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete($url, ['confirmation_name' => '  '.$form->name.'  '])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form dihapus permanen.');

        $this->assertDatabaseMissing('forms', ['id' => $form->id]);
        $this->assertSame(0, FormVersion::query()->where('form_id', $form->id)->count());
        $this->assertSame(1, ActivityLog::query()->where('action', 'form_deleted')->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function makePublishedFormWithSubmission(User $admin, User $creator, string $name): array
    {
        $form = $this->createFormViaService($admin, $name);
        $draft = $this->setDraftSchema($form, $this->validSingleFieldSchema());
        $this->actingAs($admin)
            ->postJson(route('admin.forms.publish', $form), ['version_id' => $draft->id])
            ->assertOk();
        $form->refresh();
        /** @var FormVersion $published */
        $published = FormVersion::query()->findOrFail($form->current_version_id);

        $submission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $published->id,
            'created_by' => $creator->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'last_edited_by' => null,
            'last_edited_at' => null,
            'idempotency_key' => (string) Str::uuid(),
        ]);

        SubmissionRevision::query()->create([
            'submission_id' => $submission->id,
            'revision_no' => 1,
            'answers' => ['fld_nama_lengkap' => 'Jawaban'],
            'change_reason' => null,
            'edited_by' => $creator->id,
            'created_at' => now('UTC'),
        ]);

        return [$form, $published, $submission];
    }

    public function test_draft_and_archived_forms_with_submissions_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        // Draft dengan submission (data langsung) tetap dapat dihapus permanen.
        $draftForm = $this->createFormViaService($admin, 'Form Draft Ada Submission');
        $draftVersion = $this->workingDraft($draftForm);
        $draftSubmission = Submission::query()->create([
            'form_id' => $draftForm->id,
            'form_version_id' => $draftVersion->id,
            'created_by' => $cs->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'last_edited_by' => null,
            'last_edited_at' => null,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        SubmissionRevision::query()->create([
            'submission_id' => $draftSubmission->id,
            'revision_no' => 1,
            'answers' => [],
            'change_reason' => null,
            'edited_by' => $cs->id,
            'created_at' => now('UTC'),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.forms.destroy', $draftForm), [
                'confirmation_name' => $draftForm->name,
            ])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form dihapus permanen.');
        $this->assertDatabaseMissing('forms', ['id' => $draftForm->id]);
        $this->assertDatabaseMissing('submissions', ['id' => $draftSubmission->id]);
        $this->assertDatabaseMissing('submission_revisions', ['submission_id' => $draftSubmission->id]);

        // Archived dengan submission (termasuk soft-deleted) juga dapat dihapus permanen.
        [$archivedForm, $archivedVersion, $archivedSubmission] = $this->makePublishedFormWithSubmission(
            $admin,
            $cs,
            'Form Arsip Ada Submission',
        );
        $trashedSubmission = Submission::query()->create([
            'form_id' => $archivedForm->id,
            'form_version_id' => $archivedVersion->id,
            'created_by' => $cs->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'last_edited_by' => null,
            'last_edited_at' => null,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $trashedSubmission->delete();
        $this->actingAs($admin)
            ->postJson(route('admin.forms.archive', $archivedForm))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.forms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms', function ($forms) use ($archivedForm): bool {
                    $forms = collect($forms)->map(fn ($row) => (array) $row)->keyBy('id');

                    return ($forms[$archivedForm->id]['status'] ?? null) === 'archived'
                        && ($forms[$archivedForm->id]['can_delete'] ?? null) === true
                        && ($forms[$archivedForm->id]['submissions_count'] ?? null) === 1;
                })
            );

        $this->actingAs($admin)
            ->delete(route('admin.forms.destroy', $archivedForm), [
                'confirmation_name' => $archivedForm->name,
            ])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form dihapus permanen.');
        $this->assertDatabaseMissing('forms', ['id' => $archivedForm->id]);
        $this->assertDatabaseMissing('submissions', ['id' => $archivedSubmission->id]);
        $this->assertDatabaseMissing('submissions', ['id' => $trashedSubmission->id]);
    }

    public function test_delete_form_with_submissions_and_all_dependencies_cleans_database_and_files(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $otherAdmin = User::factory()->admin()->create();
        [$form, $published, $submission] = $this->makePublishedFormWithSubmission($admin, $cs, 'Form Dengan Semua Data');
        $draft = $this->workingDraft($form);

        // Form lain dengan submission tidak boleh ikut terhapus.
        [$otherForm, $otherVersion, $otherSubmission] = $this->makePublishedFormWithSubmission($admin, $cs, 'Form Lain Tetap Aman');

        // Submission kedua yang sudah soft-deleted + revisi.
        $trashedSubmission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $published->id,
            'created_by' => $cs->id,
            'submitted_at' => now('UTC'),
            'current_revision_no' => 1,
            'last_edited_by' => null,
            'last_edited_at' => null,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        SubmissionRevision::query()->create([
            'submission_id' => $trashedSubmission->id,
            'revision_no' => 1,
            'answers' => [],
            'change_reason' => null,
            'edited_by' => $cs->id,
            'created_at' => now('UTC'),
        ]);
        $trashedSubmission->delete();

        // Aset form + file fisik.
        $asset = app(FormAssetService::class)->store(
            $form,
            $admin,
            UploadedFile::fake()->image('logo.png', 10, 10),
        );
        $assetPath = $asset->path;
        Storage::disk('form_assets')->assertExists($assetPath);

        // File unggahan submission + file draft + file fisik.
        $submissionFilePath = 'files/'.$form->id.'/'.$published->id.'/submission.pdf';
        Storage::disk('files')->put($submissionFilePath, 'submission-file');
        $submissionFile = File::query()->create([
            'form_version_id' => $published->id,
            'field_id' => 'fld_nama_lengkap',
            'uploaded_by' => $cs->id,
            'submission_id' => $submission->id,
            'original_name' => 'submission.pdf',
            'disk' => 'files',
            'path' => $submissionFilePath,
            'mime_type' => 'application/pdf',
            'size_bytes' => 15,
            'checksum_sha256' => hash('sha256', 'submission-file'),
        ]);
        $draftFilePath = 'files/'.$form->id.'/'.$draft->id.'/draft.pdf';
        Storage::disk('files')->put($draftFilePath, 'draft-file');
        $draftFile = File::query()->create([
            'form_version_id' => $draft->id,
            'field_id' => 'fld_nama_lengkap',
            'uploaded_by' => $admin->id,
            'submission_id' => null,
            'original_name' => 'draft.pdf',
            'disk' => 'files',
            'path' => $draftFilePath,
            'mime_type' => 'application/pdf',
            'size_bytes' => 10,
            'checksum_sha256' => hash('sha256', 'draft-file'),
        ]);

        // Draft pengguna.
        SubmissionDraft::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $draft->id,
            'user_id' => $cs->id,
            'answers' => [],
        ]);

        // Import + error + file import.
        $importPath = 'import-'.Str::uuid()->toString().'.csv';
        Storage::disk('imports')->put($importPath, "Nama\nA\n");
        $import = SubmissionImport::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $published->id,
            'created_by' => $admin->id,
            'original_name' => 'import.csv',
            'disk' => 'imports',
            'file_path' => $importPath,
            'file_size' => 8,
            'file_extension' => 'csv',
            'source_mode' => SubmissionImport::SOURCE_COLUMNS,
            'source_columns' => [['key' => 'col:0', 'label' => 'Nama', 'kind' => 'column']],
            'status' => SubmissionImport::STATUS_COMPLETED,
            'total_rows' => 1,
            'processed_rows' => 1,
            'imported_rows' => 1,
        ]);
        $importError = SubmissionImportError::query()->create([
            'submission_import_id' => $import->id,
            'row_number' => 3,
            'errors' => [['field' => 'Baris', 'message' => 'Contoh error.']],
        ]);

        // Integrasi Google Sheets + log sinkronisasi.
        $integration = FormSheetIntegration::query()->create([
            'form_id' => $form->id,
            'name' => 'Sync Semua Data',
            'spreadsheet_id' => 'spreadsheet-semua-data',
            'sheet_name' => 'Sheet1',
            'is_active' => false,
            'export_existing' => false,
            'created_by' => $admin->id,
        ]);
        $syncLog = FormSheetSyncLog::query()->create([
            'form_sheet_integration_id' => $integration->id,
            'submission_id' => $submission->id,
            'status' => FormSheetSyncLog::STATUS_DELIVERED,
            'attempts' => 1,
        ]);

        // Log notifikasi Telegram.
        $telegramLog = TelegramNotificationLog::query()->create([
            'form_id' => $form->id,
            'submission_id' => $submission->id,
            'chat_id' => '-100123456789',
            'chat_title' => 'Grup CS',
            'status' => TelegramNotificationLog::STATUS_SENT,
            'attempts' => 1,
            'sent_at' => now('UTC'),
        ]);

        // Konfirmasi salah/kosong tidak menghapus apa pun.
        $url = route('admin.forms.destroy', $form);
        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete($url, ['confirmation_name' => 'Salah'])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasErrors('confirmation_name');
        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete($url, [])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasErrors('confirmation_name');
        $this->assertDatabaseHas('forms', ['id' => $form->id]);
        $this->assertDatabaseHas('submissions', ['id' => $submission->id]);
        Storage::disk('files')->assertExists($submissionFilePath);
        Storage::disk('imports')->assertExists($importPath);

        // Hapus tanpa perlu arsip.
        $this->actingAs($admin)
            ->from(route('admin.forms.index'))
            ->delete($url, ['confirmation_name' => $form->name])
            ->assertRedirect(route('admin.forms.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form dihapus permanen.');

        $this->assertDatabaseMissing('forms', ['id' => $form->id]);
        $this->assertDatabaseMissing('form_versions', ['id' => $published->id]);
        $this->assertDatabaseMissing('form_versions', ['id' => $draft->id]);
        $this->assertDatabaseMissing('submissions', ['id' => $submission->id]);
        $this->assertDatabaseMissing('submissions', ['id' => $trashedSubmission->id]);
        $this->assertDatabaseMissing('submission_revisions', ['submission_id' => $submission->id]);
        $this->assertDatabaseMissing('submission_revisions', ['submission_id' => $trashedSubmission->id]);
        $this->assertDatabaseMissing('submission_drafts', ['form_id' => $form->id]);
        $this->assertDatabaseMissing('form_assets', ['id' => $asset->id]);
        $this->assertDatabaseMissing('files', ['id' => $submissionFile->id]);
        $this->assertDatabaseMissing('files', ['id' => $draftFile->id]);
        $this->assertDatabaseMissing('submission_imports', ['id' => $import->id]);
        $this->assertDatabaseMissing('submission_import_errors', ['id' => $importError->id]);
        $this->assertDatabaseMissing('form_sheet_integrations', ['id' => $integration->id]);
        $this->assertDatabaseMissing('form_sheet_sync_logs', ['id' => $syncLog->id]);
        $this->assertDatabaseMissing('telegram_notification_logs', ['id' => $telegramLog->id]);

        Storage::disk('form_assets')->assertMissing($assetPath);
        Storage::disk('files')->assertMissing($submissionFilePath);
        Storage::disk('files')->assertMissing($draftFilePath);
        Storage::disk('imports')->assertMissing($importPath);

        // Form lain beserta submission-nya tetap utuh.
        $this->assertDatabaseHas('forms', ['id' => $otherForm->id]);
        $this->assertDatabaseHas('form_versions', ['id' => $otherVersion->id]);
        $this->assertDatabaseHas('submissions', ['id' => $otherSubmission->id]);

        // Log lama tetap ada + log form_deleted baru dengan metadata aman.
        $log = ActivityLog::query()->where('action', 'form_deleted')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(Form::class, $log->subject_type);
        $this->assertSame($form->id, $log->subject_id);
        $this->assertSame([
            'form_id' => $form->id,
            'form_name' => 'Form Dengan Semua Data',
            'form_slug' => $form->slug,
        ], $log->metadata);
        $this->assertTrue(ActivityLog::query()
            ->where('action', 'form_created')
            ->where('subject_id', $form->id)
            ->exists());
        $this->assertDatabaseHas('users', ['id' => $otherAdmin->id]);
    }
}
