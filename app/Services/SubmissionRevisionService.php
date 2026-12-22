<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Models\File;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Submission editing as immutable new revisions with optimistic locking
 * (docs/02-data-model.md §2.8, docs/04-contracts.md §6 PUT /submissions/{id}).
 */
final class SubmissionRevisionService
{
    public const CONFLICT_MESSAGE = 'Submission telah diubah oleh pengguna lain. Muat ulang halaman sebelum menyimpan.';

    public const TRASHED_MESSAGE = 'Submission terhapus tidak dapat diedit.';

    public function __construct(
        private readonly AnswerValidator $answerValidator,
        private readonly FormSchemaReader $reader,
        private readonly ActivityLogger $activityLogger,
        private readonly GoogleSheetSyncDispatcher $sheetSyncDispatcher,
    ) {}

    /**
     * @param  array<array-key, mixed>  $rawAnswers
     *
     * @throws ValidationException
     */
    public function update(
        Submission $submission,
        User $user,
        array $rawAnswers,
        int $baseRevisionNo,
        ?string $changeReason = null,
        ?string $ipAddress = null,
    ): Submission {
        $updated = DB::transaction(function () use (
            $submission,
            $user,
            $rawAnswers,
            $baseRevisionNo,
            $changeReason,
            $ipAddress,
        ): Submission {
            /** @var Submission|null $locked */
            $locked = Submission::withTrashed()
                ->whereKey($submission->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                abort(404);
            }

            if ($locked->trashed()) {
                throw ValidationException::withMessages([
                    'submission' => [self::TRASHED_MESSAGE],
                ]);
            }

            if ($locked->current_revision_no !== $baseRevisionNo) {
                throw ValidationException::withMessages([
                    'base_revision_no' => [self::CONFLICT_MESSAGE],
                ]);
            }

            /** @var FormVersion|null $version */
            $version = FormVersion::query()->find($locked->form_version_id);

            if ($version === null) {
                abort(404);
            }

            $canonicalAnswers = $this->answerValidator->validateFinal(
                $version->schema,
                $rawAnswers,
                $user,
                $version,
                $locked,
            );

            $nextRevisionNo = $locked->current_revision_no + 1;
            $now = Carbon::now('UTC');

            SubmissionRevision::query()->create([
                'submission_id' => $locked->id,
                'revision_no' => $nextRevisionNo,
                'answers' => $canonicalAnswers,
                'change_reason' => $this->normalizeChangeReason($changeReason),
                'edited_by' => $user->id,
                'created_at' => $now,
            ]);

            $fileIds = $this->referencedFileIds($canonicalAnswers, $version->schema);

            if ($fileIds !== []) {
                // Newly uploaded files (including POST /files with this
                // submission_id already bound) stay bound; only unbound files
                // are attached here. Files from older revisions are never
                // detached, preserving revision history (docs/02 §2.9).
                File::query()
                    ->whereIn('id', $fileIds)
                    ->whereNull('submission_id')
                    ->update(['submission_id' => $locked->id]);
            }

            $locked->last_edited_by = $user->id;
            $locked->last_edited_at = $now;
            $locked->current_revision_no = $nextRevisionNo;
            $locked->save();

            $this->activityLogger->log(
                $user,
                'submission_edited',
                $locked,
                [
                    'form_id' => $locked->form_id,
                    'submission_id' => $locked->id,
                    'revision_no' => $nextRevisionNo,
                ],
                $ipAddress,
            );

            return $locked;
        });

        $this->sheetSyncDispatcher->dispatchSubmission($updated->form_id, $updated->id);

        return $updated;
    }

    private function normalizeChangeReason(?string $changeReason): ?string
    {
        if ($changeReason === null) {
            return null;
        }

        $trimmed = trim($changeReason);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<string, mixed>  $canonicalAnswers
     * @param  array<array-key, mixed>  $schema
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
}
