<?php

namespace Tests\Feature\T04;

use App\Models\ActivityLog;
use App\Models\File;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

class SubmissionDeleteRestoreTest extends T04TestCase
{
    public function test_admin_soft_deletes_submission_logs_and_hides_it_from_default_list(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ], 'Form Hapus');
        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Akan dihapus'], null, Carbon::parse('2026-12-17T01:00:00Z'));

        $this->actingAs($admin)
            ->from(route('submissions.index'))
            ->delete(route('submissions.destroy', $submission))
            ->assertRedirect(route('submissions.index'))
            ->assertSessionHas('success', 'Submission dipindahkan ke sampah.');

        $fresh = Submission::withTrashed()->findOrFail($submission->id);
        $this->assertTrue($fresh->trashed());
        $this->assertNotNull($fresh->deleted_at);
        $this->assertSame(1, Submission::withTrashed()->count());

        $log = ActivityLog::query()->where('action', 'submission_deleted')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($submission->getMorphClass(), $log->subject_type);
        $this->assertSame($submission->id, $log->subject_id);
        $this->assertAnswerMapSame([
            'form_id' => $form->id,
            'submission_id' => $submission->id,
        ], $log->metadata ?? []);

        // Default list hides it; admin trash filter shows it.
        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('submissions.meta.total', 0));

        $this->actingAs($admin)
            ->get(route('submissions.index', ['trashed' => 'only']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('submissions.meta.total', 1)
                ->where('submissions.data.0.id', $submission->id)
                ->where('submissions.data.0.is_deleted', true)
            );

        // Show: Admin allowed, CS 404.
        $this->actingAs($admin)
            ->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('submission.id', $submission->id));

        $this->actingAs($cs)
            ->get(route('submissions.show', $submission))
            ->assertNotFound();
    }

    public function test_cs_cannot_delete_or_restore_and_cannot_see_deleted_submissions(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);
        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Isi']);

        $this->actingAs($cs)
            ->delete(route('submissions.destroy', $submission))
            ->assertForbidden();

        $this->assertFalse(Submission::withTrashed()->findOrFail($submission->id)->trashed());
        $this->assertSame(0, ActivityLog::query()->where('action', 'submission_deleted')->count());

        $submission->delete();

        $this->actingAs($cs)
            ->post(route('submissions.restore', $submission))
            ->assertForbidden();

        $this->assertTrue(Submission::withTrashed()->findOrFail($submission->id)->trashed());
        $this->assertSame(0, ActivityLog::query()->where('action', 'submission_restored')->count());

        $this->actingAs($cs)->get(route('submissions.show', $submission))->assertNotFound();
        $this->actingAs($cs)
            ->get(route('submissions.edit', $submission))
            ->assertRedirect(route('submissions.show', $submission))
            ->assertSessionHas('error', 'Submission terhapus tidak dapat diedit.');
    }

    public function test_repeated_delete_is_info_without_duplicate_log_and_restore_recovers_submission(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
        ]);
        $submission = $this->createSubmission($cs, $form, ['fld_nama' => 'Isi']);

        $this->actingAs($admin)
            ->from(route('submissions.index'))
            ->delete(route('submissions.destroy', $submission))
            ->assertRedirect(route('submissions.index'))
            ->assertSessionHas('success', 'Submission dipindahkan ke sampah.');

        $this->actingAs($admin)
            ->from(route('submissions.index'))
            ->delete(route('submissions.destroy', $submission))
            ->assertRedirect(route('submissions.index'))
            ->assertSessionHas('info', 'Submission sudah berada di sampah.');

        $this->assertSame(1, ActivityLog::query()->where('action', 'submission_deleted')->count());

        $this->actingAs($admin)
            ->from(route('submissions.index'))
            ->post(route('submissions.restore', $submission))
            ->assertRedirect(route('submissions.index'))
            ->assertSessionHas('success', 'Submission dipulihkan.');

        $fresh = Submission::withTrashed()->findOrFail($submission->id);
        $this->assertFalse($fresh->trashed());
        $this->assertNull($fresh->deleted_at);

        $restoreLog = ActivityLog::query()->where('action', 'submission_restored')->firstOrFail();
        $this->assertSame($admin->id, $restoreLog->user_id);
        $this->assertAnswerMapSame([
            'form_id' => $form->id,
            'submission_id' => $submission->id,
        ], $restoreLog->metadata ?? []);

        $this->actingAs($cs)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('submissions.meta.total', 1));

        $this->actingAs($cs)->get(route('submissions.show', $submission))->assertOk();

        // Restoring an active submission does not duplicate the audit log.
        $this->actingAs($admin)
            ->from(route('submissions.index'))
            ->post(route('submissions.restore', $submission))
            ->assertSessionHas('info', 'Submission tidak berada di sampah.');
        $this->assertSame(1, ActivityLog::query()->where('action', 'submission_restored')->count());
    }

    public function test_file_access_follows_submission_deleted_state_and_keeps_old_revision_files(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $otherCs = User::factory()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama', 'required' => true]),
            $this->fileField('fld_berkas', 'berkas', ['label' => 'Berkas']),
        ]);
        $version = $this->publishedVersion($form);

        $oldFile = $this->createStoredFile($version, 'fld_berkas', $cs, 'lama.pdf', 'application/pdf', 200);
        $newFile = $this->createStoredFile($version, 'fld_berkas', $cs, 'baru.pdf', 'application/pdf', 200);

        $submission = $this->createSubmission($cs, $form, [
            'fld_nama' => 'Nama',
            'fld_berkas' => [(string) $oldFile->id],
        ], $version, Carbon::parse('2026-12-17T01:00:00Z'));
        $oldFile->update(['submission_id' => $submission->id]);
        $newFile->update(['submission_id' => $submission->id]);

        $this->addRevision($submission, $cs, [
            'fld_nama' => 'Nama',
            'fld_berkas' => [(string) $newFile->id],
        ]);

        // Old-revision file remains accessible while submission is active.
        $this->actingAs($otherCs)->get('/files/'.$oldFile->id)->assertOk();
        $this->actingAs($otherCs)->get('/files/'.$newFile->id)->assertOk();

        $submission->delete();

        $this->actingAs($cs)->get('/files/'.$oldFile->id)->assertForbidden();
        $this->actingAs($cs)->get('/files/'.$newFile->id.'/download')->assertForbidden();
        $this->actingAs($admin)->get('/files/'.$oldFile->id)->assertOk();
        $this->actingAs($admin)->get('/files/'.$newFile->id.'/download')->assertOk();

        $submission->restore();

        $this->actingAs($cs)->get('/files/'.$oldFile->id)->assertOk();
        $this->actingAs($cs)->get('/files/'.$newFile->id.'/download')->assertOk();
    }
}
