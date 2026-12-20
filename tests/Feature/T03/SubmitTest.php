<?php

namespace Tests\Feature\T03;

use App\Mail\SubmissionSubmittedMail;
use App\Models\ActivityLog;
use App\Models\Form;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\SubmissionRevision;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;

class SubmitTest extends T03TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function submitFields(): array
    {
        return [
            $this->textField('fld_nama_lengkap', 'nama_lengkap', [
                'label' => 'Nama Lengkap',
                'required' => true,
            ]),
            $this->textField('fld_catatan', 'catatan', [
                'label' => 'Catatan',
                'required' => false,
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

    /**
     * @param  array<string, mixed>  $answers
     */
    private function submitForm(
        User $user,
        Form $form,
        array $answers,
        ?string $idempotencyKey = null,
    ): TestResponse {
        return $this->from(route('forms.fill', $form))
            ->actingAs($user)
            ->post(route('forms.submit', $form), [
                'answers' => $answers,
                'idempotency_key' => $idempotencyKey ?? (string) Str::uuid(),
            ]);
    }

    public function test_valid_submit_creates_submission_revision_binds_files_deletes_draft_logs_and_queues_one_email(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $otherCs = User::factory()->create();
        $form = $this->publishFields($admin, $this->submitFields(), 'Form Kirim');
        $version = $this->publishedVersion($form);

        $file = $this->createStoredFile($version, 'fld_berkas', $cs, 'rahasia.jpg', 'image/jpeg', 1234);

        $this->from(route('forms.fill', $form))->actingAs($cs)
            ->put(route('forms.draft.save', $form), ['answers' => ['fld_nama_lengkap' => 'Draft Lama']])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Draft tersimpan.');

        // Draft and fill pages never queue an email.
        $this->actingAs($cs)->get(route('forms.fill', $form))->assertOk();
        Mail::assertNothingQueued();

        $this->assertDatabaseCount('submissions', 0);

        $key = (string) Str::uuid();
        $startedAt = Carbon::now('UTC');

        $response = $this->submitForm($cs, $form, [
            'fld_nama_lengkap' => '  Nama Rahasia  ',
            'fld_berkas' => [(string) $file->id],
        ], $key);

        $submission = Submission::query()->firstOrFail();

        $response->assertRedirect(route('submissions.show', $submission))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Form berhasil dikirim.');

        $this->assertSame($form->id, $submission->form_id);
        $this->assertSame($version->id, $submission->form_version_id);
        $this->assertSame($cs->id, $submission->created_by);
        $this->assertSame(1, $submission->current_revision_no);
        $this->assertNull($submission->last_edited_by);
        $this->assertNull($submission->last_edited_at);
        $this->assertSame($key, $submission->idempotency_key);
        $this->assertTrue($submission->submitted_at->utc()->greaterThanOrEqualTo($startedAt->copy()->subSecond()));
        $this->assertTrue($submission->submitted_at->utc()->lessThanOrEqualTo(Carbon::now('UTC')->addSecond()));

        $revision = SubmissionRevision::query()->firstOrFail();
        $this->assertSame($submission->id, $revision->submission_id);
        $this->assertSame(1, $revision->revision_no);
        $this->assertSame($cs->id, $revision->edited_by);
        $this->assertNull($revision->change_reason);
        $this->assertAnswerMapSame([
            'fld_nama_lengkap' => 'Nama Rahasia',
            'fld_catatan' => null,
            'fld_berkas' => [(string) $file->id],
        ], $revision->answers);
        $this->assertTrue($revision->created_at?->utc()->equalTo($submission->submitted_at->utc()) ?? false);

        $this->assertSame(0, SubmissionDraft::query()->count());
        $this->assertSame($submission->id, $file->refresh()->submission_id);

        $submittedLog = ActivityLog::query()->where('action', 'submission_submitted')->firstOrFail();
        $this->assertSame($cs->id, $submittedLog->user_id);
        $this->assertSame($submission->getMorphClass(), $submittedLog->subject_type);
        $this->assertSame($submission->id, $submittedLog->subject_id);
        $this->assertAnswerMapSame([
            'form_id' => $form->id,
            'submission_id' => $submission->id,
            'revision_no' => 1,
        ], $submittedLog->metadata ?? []);

        $this->assertTrue(ActivityLog::query()->where('action', 'email_queued')->exists());

        $allMetadata = json_encode(ActivityLog::query()->pluck('metadata')->all());
        $this->assertIsString($allMetadata);
        $this->assertStringNotContainsString('Nama Rahasia', $allMetadata);
        $this->assertStringNotContainsString('rahasia.jpg', $allMetadata);
        $this->assertStringNotContainsString($cs->email, $allMetadata);

        Mail::assertQueued(SubmissionSubmittedMail::class, 1);
        Mail::assertQueued(SubmissionSubmittedMail::class, function (SubmissionSubmittedMail $mail) use ($cs, $otherCs, $submission): bool {
            $this->assertTrue($mail->hasTo($cs->email));
            $this->assertFalse($mail->hasTo($otherCs->email));

            $html = $mail->render();
            $this->assertStringContainsString('Form Kirim', $html);
            $this->assertStringContainsString('#'.$submission->id, $html);
            $this->assertStringNotContainsString('Nama Rahasia', $html);
            $this->assertStringNotContainsString('rahasia.jpg', $html);

            return true;
        });

        // Stub submission detail route is reachable after redirect.
        $this->actingAs($cs)->get(route('submissions.show', $submission))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('submissions/show')
                ->where('submission.id', $submission->id)
            );
    }

    public function test_admin_can_submit_and_receives_email_to_admin_address(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, $this->submitFields(), 'Form Admin Submit');

        $this->submitForm($admin, $form, ['fld_nama_lengkap' => 'Nama Admin'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $submission = Submission::query()->firstOrFail();
        $this->assertSame($admin->id, $submission->created_by);

        Mail::assertQueued(SubmissionSubmittedMail::class, function (SubmissionSubmittedMail $mail) use ($admin): bool {
            return $mail->hasTo($admin->email);
        });
    }

    public function test_idempotency_key_prevents_duplicate_submissions_and_rejects_other_users(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $other = User::factory()->create();
        $form = $this->publishFields($admin, $this->submitFields(), 'Form Idempoten');
        $key = (string) Str::uuid();

        // Double click with same payload/key.
        $first = $this->submitForm($cs, $form, ['fld_nama_lengkap' => 'Nama Satu'], $key);
        $submission = Submission::query()->firstOrFail();

        $first->assertRedirect(route('submissions.show', $submission))
            ->assertSessionHas('success', 'Form berhasil dikirim.');

        $second = $this->submitForm($cs, $form, ['fld_nama_lengkap' => 'Nama Satu'], $key);
        $second->assertRedirect(route('submissions.show', $submission))
            ->assertSessionHas('info', 'Form ini sudah dikirim sebelumnya.');

        $this->assertSame(1, Submission::query()->count());
        $this->assertSame(1, SubmissionRevision::query()->count());
        $this->assertSame(1, SubmissionRevision::query()->firstOrFail()->revision_no);
        Mail::assertQueued(SubmissionSubmittedMail::class, 1);

        // Same key sent by another user is rejected without creating a submission.
        $this->submitForm($other, $form, ['fld_nama_lengkap' => 'Nama Lain'], $key)
            ->assertRedirect(route('forms.fill', $form))
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(1, Submission::query()->count());
        $this->assertSame(1, SubmissionRevision::query()->count());
        Mail::assertQueued(SubmissionSubmittedMail::class, 1);

        // Invalid or missing UUID.
        $this->submitForm($cs, $form, ['fld_nama_lengkap' => 'Nama'], 'bukan-uuid')
            ->assertSessionHasErrors('idempotency_key');

        $this->from(route('forms.fill', $form))->actingAs($cs)
            ->post(route('forms.submit', $form), ['answers' => ['fld_nama_lengkap' => 'Nama']])
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(1, Submission::query()->count());
    }

    public function test_validation_failure_rolls_back_and_preserves_draft_and_file_binding(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->submitFields(), 'Form Rollback Validasi');
        $version = $this->publishedVersion($form);
        $file = $this->createStoredFile($version, 'fld_berkas', $cs);

        $this->from(route('forms.fill', $form))->actingAs($cs)
            ->put(route('forms.draft.save', $form), [
                'answers' => [
                    'fld_nama_lengkap' => 'Draft Tersimpan',
                    'fld_berkas' => [(string) $file->id],
                ],
            ])->assertSessionHasNoErrors();

        $this->submitForm($cs, $form, [
            'fld_nama_lengkap' => '   ',
            'fld_berkas' => [(string) $file->id],
        ])->assertSessionHasErrors('answers.fld_nama_lengkap');

        $this->assertDatabaseCount('submissions', 0);
        $this->assertDatabaseCount('submission_revisions', 0);
        $this->assertSame(1, SubmissionDraft::query()->count());
        $this->assertSame('Draft Tersimpan', SubmissionDraft::query()->firstOrFail()->answers['fld_nama_lengkap'] ?? null);
        $this->assertNull($file->refresh()->submission_id);
        $this->assertSame(0, ActivityLog::query()->where('action', 'submission_submitted')->count());
        Mail::assertNothingQueued();
    }

    public function test_transaction_rolls_back_all_writes_when_a_later_step_fails(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->submitFields(), 'Form Rollback Atomik');
        $version = $this->publishedVersion($form);
        $file = $this->createStoredFile($version, 'fld_berkas', $cs);

        $this->from(route('forms.fill', $form))->actingAs($cs)
            ->put(route('forms.draft.save', $form), ['answers' => ['fld_nama_lengkap' => 'Draft']])
            ->assertSessionHasNoErrors();

        SubmissionRevision::creating(function (): void {
            throw new RuntimeException('boom');
        });

        try {
            $this->withoutExceptionHandling()->submitForm($cs, $form, [
                'fld_nama_lengkap' => 'Nama',
                'fld_berkas' => [(string) $file->id],
            ]);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('boom', $exception->getMessage());
        } finally {
            SubmissionRevision::flushEventListeners();
        }

        $this->assertDatabaseCount('submissions', 0);
        $this->assertDatabaseCount('submission_revisions', 0);
        $this->assertSame(1, SubmissionDraft::query()->count());
        $this->assertNull($file->refresh()->submission_id);
        $this->assertSame(0, ActivityLog::query()->where('action', 'submission_submitted')->count());
        Mail::assertNothingQueued();
    }

    public function test_email_failure_does_not_cancel_an_already_committed_submission(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->submitFields(), 'Form Email Gagal');

        Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

        $this->submitForm($cs, $form, ['fld_nama_lengkap' => 'Nama Tetap Tersimpan'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Form berhasil dikirim.');

        $this->assertSame(1, Submission::query()->count());
        $this->assertSame(1, SubmissionRevision::query()->count());
        $this->assertSame('Nama Tetap Tersimpan', SubmissionRevision::query()->firstOrFail()->answers['fld_nama_lengkap'] ?? null);

        $failedLog = ActivityLog::query()->where('action', 'email_failed')->firstOrFail();
        $this->assertAnswerMapSame([
            'form_id' => $form->id,
            'submission_id' => Submission::query()->firstOrFail()->id,
            'email_to_user_id' => $cs->id,
        ], $failedLog->metadata ?? []);
        $this->assertStringNotContainsString($cs->email, json_encode($failedLog->metadata));
    }

    public function test_old_submission_keeps_its_form_version_after_new_version_is_published(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();
        $form = $this->publishFields($admin, $this->submitFields(), 'Form Versi Lama');
        $v1 = $this->publishedVersion($form);

        $this->submitForm($cs, $form, ['fld_nama_lengkap' => 'Nama Versi Satu'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $submission = Submission::query()->firstOrFail();
        $this->assertSame($v1->id, $submission->form_version_id);

        $this->publishNewVersion($admin, $form, $this->submitFields());
        $form->refresh();
        $v2 = $this->publishedVersion($form);
        $this->assertNotSame($v1->id, $v2->id);

        $submission->refresh();
        $this->assertSame($v1->id, $submission->form_version_id);
        $this->assertAnswerMapSame(
            ['fld_nama_lengkap' => 'Nama Versi Satu', 'fld_catatan' => null, 'fld_berkas' => []],
            SubmissionRevision::query()->firstOrFail()->answers,
        );
    }
}
