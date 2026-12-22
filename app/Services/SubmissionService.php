<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Mail\SubmissionSubmittedMail;
use App\Models\File;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\SubmissionRevision;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Final submission creation: idempotent, transactional, with queued email
 * after commit (docs/04-contracts.md §5, docs/02-data-model.md §2.7-2.9).
 */
final class SubmissionService
{
    public function __construct(
        private readonly AnswerValidator $answerValidator,
        private readonly FormSchemaReader $reader,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * @param  array<array-key, mixed>  $rawAnswers
     * @return array{status: 'created'|'existing', submission: Submission}
     *
     * @throws ValidationException
     */
    public function submit(
        Form $form,
        ?User $user,
        array $rawAnswers,
        string $idempotencyKey,
        ?string $ipAddress = null,
        ?string $respondentName = null,
        ?string $respondentContact = null,
        ?string $guestToken = null,
    ): array {
        $guestTokenNormalized = $guestToken !== null && $guestToken !== ''
            ? strtolower($guestToken)
            : null;

        if ($user === null && $guestTokenNormalized === null) {
            throw ValidationException::withMessages([
                'guest_token' => ['Token pengisi tidak valid.'],
            ]);
        }

        $existing = Submission::withTrashed()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $this->resolveExisting($existing, $user, $guestTokenNormalized);
        }

        $formName = $form->name;

        try {
            $submission = DB::transaction(function () use ($form, $user, $rawAnswers, $idempotencyKey, $ipAddress, $respondentName, $respondentContact, $guestTokenNormalized): Submission {
                $freshForm = Form::query()->find($form->id);

                if ($freshForm === null || $freshForm->status !== FormStatus::Published) {
                    abort(404);
                }

                $published = null;

                if ($freshForm->current_version_id !== null) {
                    $published = FormVersion::query()
                        ->whereKey($freshForm->current_version_id)
                        ->where('status', FormVersionStatus::Published->value)
                        ->first();
                }

                if ($published === null) {
                    abort(404);
                }

                $draft = null;

                if ($user !== null) {
                    $draft = SubmissionDraft::query()
                        ->where('form_id', $freshForm->id)
                        ->where('user_id', $user->id)
                        ->lockForUpdate()
                        ->first();
                }

                $canonicalAnswers = $this->answerValidator->validateFinal(
                    $published->schema,
                    $rawAnswers,
                    $user,
                    $published,
                    null,
                    $guestTokenNormalized,
                );

                $resolvedRespondentName = $respondentName !== null ? trim($respondentName) : '';

                if ($resolvedRespondentName === '' && $user !== null) {
                    $resolvedRespondentName = $user->name;
                }

                if ($resolvedRespondentName === '') {
                    throw ValidationException::withMessages([
                        'respondent_name' => ['Nama pengisi wajib diisi.'],
                    ]);
                }

                $resolvedRespondentContact = $respondentContact !== null ? trim($respondentContact) : '';
                $resolvedRespondentContact = $resolvedRespondentContact !== ''
                    ? $resolvedRespondentContact
                    : null;

                $now = Carbon::now('UTC');

                $submission = Submission::query()->create([
                    'form_id' => $freshForm->id,
                    'form_version_id' => $published->id,
                    'created_by' => $user?->id,
                    'respondent_name' => $resolvedRespondentName,
                    'respondent_contact' => $resolvedRespondentContact,
                    'guest_token' => $user === null ? $guestTokenNormalized : null,
                    'submitted_at' => $now,
                    'current_revision_no' => 1,
                    'last_edited_by' => null,
                    'last_edited_at' => null,
                    'idempotency_key' => $idempotencyKey,
                ]);

                SubmissionRevision::query()->create([
                    'submission_id' => $submission->id,
                    'revision_no' => 1,
                    'answers' => $canonicalAnswers,
                    'change_reason' => null,
                    'edited_by' => $user?->id,
                    'created_at' => $now,
                ]);

                $fileIds = $this->referencedFileIds($canonicalAnswers, $published->schema);

                if ($fileIds !== []) {
                    File::query()
                        ->whereIn('id', $fileIds)
                        ->update(['submission_id' => $submission->id]);
                }

                if ($draft !== null) {
                    $draft->delete();
                }

                $this->activityLogger->log(
                    $user,
                    'submission_submitted',
                    $submission,
                    [
                        'form_id' => $freshForm->id,
                        'submission_id' => $submission->id,
                        'revision_no' => 1,
                    ],
                    $ipAddress,
                );

                return $submission;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Submission::withTrashed()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $this->resolveExisting($existing, $user, $guestTokenNormalized);
            }

            throw $exception;
        }

        if ($user !== null) {
            $this->queueSubmittedMail($submission, $formName, $user);
        }

        return ['status' => 'created', 'submission' => $submission->refresh()];
    }

    /**
     * @return array{status: 'existing', submission: Submission}
     */
    private function resolveExisting(Submission $existing, ?User $user, ?string $guestToken): array
    {
        $isOwner = $user !== null
            ? $existing->created_by === $user->id
            : ($existing->created_by === null
                && $guestToken !== null
                && is_string($existing->guest_token)
                && hash_equals($existing->guest_token, $guestToken));

        if (! $isOwner) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Kunci pengiriman sudah digunakan.'],
            ]);
        }

        return ['status' => 'existing', 'submission' => $existing];
    }

    /**
     * @param  array<string, mixed>  $canonicalAnswers
     * @param  array<string, mixed>  $schema
     * @return list<int>
     */
    private function referencedFileIds(array $canonicalAnswers, array $schema): array
    {
        $ids = [];

        foreach ($this->reader->answerableFields($schema) as $fieldId => $field) {
            if ($this->reader->typeOf($field) !== FieldType::FileUpload) {
                continue;
            }

            $value = $canonicalAnswers[$fieldId] ?? null;

            if (! is_array($value)) {
                continue;
            }

            foreach ($value as $item) {
                if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                    $ids[] = (int) $item;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    private function queueSubmittedMail(Submission $submission, string $formName, User $creator): void
    {
        $submittedAt = $submission->submitted_at
            ->copy()
            ->timezone('Asia/Jakarta')
            ->format('d-m-Y H:i').' WIB';

        try {
            Mail::to($creator->email)->queue(new SubmissionSubmittedMail(
                $submission->id,
                $formName,
                $submittedAt,
            ));
        } catch (Throwable $exception) {
            Log::warning('Submission confirmation email failed to queue.', [
                'submission_id' => $submission->id,
                'exception' => $exception::class,
            ]);

            $this->safeLogEmailFailure($submission, $creator);

            return;
        }

        try {
            $this->activityLogger->log($creator, 'email_queued', $submission, [
                'form_id' => $submission->form_id,
                'submission_id' => $submission->id,
                'email_to_user_id' => $creator->id,
            ]);
        } catch (Throwable) {
            // Auxiliary audit logging must not affect the committed submission.
        }
    }

    private function safeLogEmailFailure(Submission $submission, User $creator): void
    {
        try {
            $this->activityLogger->log($creator, 'email_failed', $submission, [
                'form_id' => $submission->form_id,
                'submission_id' => $submission->id,
                'email_to_user_id' => $creator->id,
            ]);
        } catch (Throwable) {
            // Email failure must never break an already committed submission.
        }
    }
}
