<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Models\File;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\SubmissionDraft;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Draft persistence, privacy-friendly migration and partial validation
 * (docs/03-form-schema.md §6.2 and §8, docs/02-data-model.md §2.6).
 */
final class DraftService
{
    public const UPGRADE_NOTICE = 'Form telah diperbarui. Periksa kembali jawaban Anda sebelum mengirim.';

    public function __construct(private readonly FormSchemaReader $reader) {}

    /**
     * Migrate the user's draft to the latest published version when needed.
     *
     * @return array{draft: SubmissionDraft|null, migrated: bool}
     */
    public function migrateIfNeeded(Form $form, FormVersion $published, User $user): array
    {
        return DB::transaction(function () use ($form, $published, $user): array {
            $draft = SubmissionDraft::query()
                ->where('form_id', $form->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($draft === null) {
                return ['draft' => null, 'migrated' => false];
            }

            $migrated = $this->migrateLockedDraft($draft, $published);

            return ['draft' => $draft->refresh(), 'migrated' => $migrated];
        });
    }

    /**
     * Replace the user's draft answers for the latest published version.
     *
     * @param  array<array-key, mixed>  $answers
     */
    public function saveDraft(Form $form, FormVersion $published, User $user, array $answers): SubmissionDraft
    {
        return DB::transaction(function () use ($form, $published, $user, $answers): SubmissionDraft {
            $draft = SubmissionDraft::query()
                ->where('form_id', $form->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($draft !== null) {
                $this->migrateLockedDraft($draft, $published);
            }

            /** @var array<string, mixed> $normalizedAnswers */
            $normalizedAnswers = [];

            foreach ($answers as $key => $value) {
                if (is_string($key)) {
                    $normalizedAnswers[$key] = $value;
                }
            }

            $this->validateDraftAnswers($published->schema, $normalizedAnswers, $user, $published);
            $this->rebindReferencedFiles($normalizedAnswers, $published, $user);

            if ($draft === null) {
                $draft = SubmissionDraft::query()->create([
                    'form_id' => $form->id,
                    'form_version_id' => $published->id,
                    'user_id' => $user->id,
                    'answers' => $normalizedAnswers,
                ]);
            } else {
                $draft->form_version_id = $published->id;
                $draft->answers = $normalizedAnswers;
                $draft->save();
            }

            return $draft->refresh();
        });
    }

    /**
     * Validate draft answers per §6.2: known keys, basic shapes, and file
     * ownership/unbound checks. Does not enforce required/format/options/
     * conditional logic/region relations.
     *
     * @param  array<array-key, mixed>  $schema
     * @param  array<array-key, mixed>  $answers
     *
     * @throws ValidationException
     */
    public function validateDraftAnswers(array $schema, array $answers, User $user, FormVersion $version): void
    {
        $fields = $this->reader->answerableFields($schema);
        /** @var array<string, list<string>> $errors */
        $errors = [];
        /** @var array<string, string> $answerFieldTypes */
        $answerFieldTypes = [];
        $fileIdsToLoad = [];

        foreach ($answers as $key => $value) {
            if (! is_string($key) || ! isset($fields[$key])) {
                $errors['answers'][] = 'Jawaban berisi field yang tidak dikenal.';

                continue;
            }

            $type = $this->reader->typeOf($fields[$key]);
            $answerFieldTypes[$key] = $type instanceof FieldType ? $type->value : '';

            if ($type === FieldType::FileUpload && is_array($value) && array_is_list($value)) {
                foreach ($value as $item) {
                    if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                        $fileIdsToLoad[] = (int) $item;
                    }
                }
            }
        }

        /** @var array<int, File> $loadedFiles */
        $loadedFiles = [];

        if ($fileIdsToLoad !== []) {
            $loadedFiles = File::query()
                ->with('formVersion:id,form_id')
                ->whereIn('id', array_values(array_unique($fileIdsToLoad)))
                ->get()
                ->keyBy('id')
                ->all();
        }

        foreach ($answers as $key => $value) {
            if (! is_string($key) || ! isset($fields[$key])) {
                continue;
            }

            $field = $fields[$key];
            $typeValue = $answerFieldTypes[$key] ?? '';

            if ($typeValue === FieldType::FileUpload->value) {
                $this->validateDraftFileValue($key, $value, $loadedFiles, $user, $version, $errors);

                continue;
            }

            if ($value !== null && ! is_string($value) && ! is_int($value)) {
                $this->addError($errors, $key, 'Nilai jawaban tidak valid.');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<int, File>  $loadedFiles
     * @param  array<string, list<string>>  $errors
     */
    private function validateDraftFileValue(
        string $fieldId,
        mixed $value,
        array $loadedFiles,
        User $user,
        FormVersion $version,
        array &$errors,
    ): void {
        if ($value === null) {
            return;
        }

        if (! is_array($value) || ! array_is_list($value)) {
            $this->addError($errors, $fieldId, 'Nilai file harus berupa daftar ID file.');

            return;
        }

        foreach ($value as $item) {
            if (! is_string($item) || preg_match('/^[1-9][0-9]*$/', $item) !== 1) {
                $this->addError($errors, $fieldId, 'ID file harus berupa string angka yang valid.');

                continue;
            }

            $file = $loadedFiles[(int) $item] ?? null;

            if ($file === null) {
                $this->addError($errors, $fieldId, 'File tidak ditemukan.');

                continue;
            }

            if ($file->uploaded_by !== $user->id) {
                $this->addError($errors, $fieldId, 'File bukan milik pengguna.');

                continue;
            }

            if ($file->field_id !== $fieldId) {
                $this->addError($errors, $fieldId, 'File tidak sesuai dengan field.');

                continue;
            }

            if ($file->submission_id !== null) {
                $this->addError($errors, $fieldId, 'File sudah terikat pada submission.');

                continue;
            }

            if ($file->form_version_id !== $version->id) {
                if ($file->formVersion->form_id !== $version->form_id) {
                    $this->addError($errors, $fieldId, 'File bukan milik form ini.');
                }
            }
        }
    }

    /**
     * Migrate a locked draft to the latest published version in place.
     * Returns true when the draft version changed.
     */
    private function migrateLockedDraft(SubmissionDraft $draft, FormVersion $published): bool
    {
        if ($draft->form_version_id === $published->id) {
            return false;
        }

        /** @var FormVersion|null $oldVersion */
        $oldVersion = FormVersion::query()->find($draft->form_version_id);
        $oldSchema = $oldVersion !== null ? $oldVersion->schema : [];
        $oldFields = $this->reader->answerableFields($oldSchema);
        $newFields = $this->reader->answerableFields($published->schema);
        $oldAnswers = $draft->answers;

        /** @var array<string, array<string, mixed>> $fileAnswersByField */
        $fileAnswersByField = [];
        $candidateFileIds = [];
        $preserved = [];

        foreach ($oldAnswers as $key => $value) {
            $oldField = $oldFields[$key] ?? null;
            $newField = $newFields[$key] ?? null;

            if ($oldField === null || $newField === null) {
                continue;
            }

            $oldType = $oldField['type'] ?? null;
            $newType = $newField['type'] ?? null;

            if (! is_string($oldType) || ! is_string($newType) || $oldType !== $newType) {
                continue;
            }

            if ($newType === FieldType::FileUpload->value) {
                if (! is_array($value) || ! array_is_list($value)) {
                    continue;
                }

                $stringIds = [];

                foreach ($value as $item) {
                    if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                        $stringIds[] = $item;
                        $candidateFileIds[] = (int) $item;
                    }
                }

                $fileAnswersByField[$key] = ['ids' => $stringIds];
                $preserved[$key] = $stringIds;

                continue;
            }

            if ($value !== null && ! is_string($value) && ! is_int($value)) {
                continue;
            }

            $preserved[$key] = $value;
        }

        /** @var array<int, File> $loadedFiles */
        $loadedFiles = [];

        if ($candidateFileIds !== []) {
            $loadedFiles = File::query()
                ->with('formVersion:id,form_id')
                ->whereIn('id', array_values(array_unique($candidateFileIds)))
                ->where('uploaded_by', $draft->user_id)
                ->whereNull('submission_id')
                ->get()
                ->keyBy('id')
                ->all();
        }

        $keptFileIds = [];

        foreach ($fileAnswersByField as $fieldId => $data) {
            $kept = [];

            /** @var list<string> $ids */
            $ids = is_array($data['ids'] ?? null) ? $data['ids'] : [];

            foreach ($ids as $idString) {
                $file = $loadedFiles[(int) $idString] ?? null;

                if ($file === null || $file->field_id !== $fieldId) {
                    continue;
                }

                if (
                    $file->form_version_id !== $published->id
                    && $file->formVersion->form_id !== $published->form_id
                ) {
                    continue;
                }

                $kept[] = $idString;
                $keptFileIds[] = $file->id;
            }

            $preserved[$fieldId] = array_values(array_unique($kept));
        }

        if ($keptFileIds !== []) {
            File::query()
                ->whereIn('id', array_values(array_unique($keptFileIds)))
                ->where('uploaded_by', $draft->user_id)
                ->whereNull('submission_id')
                ->update(['form_version_id' => $published->id]);
        }

        /** @var array<string, mixed> $newAnswers */
        $newAnswers = [];

        foreach ($newFields as $fieldId => $field) {
            if (! array_key_exists($fieldId, $preserved)) {
                continue;
            }

            $newAnswers[$fieldId] = $preserved[$fieldId];
        }

        $draft->form_version_id = $published->id;
        $draft->answers = $newAnswers;
        $draft->save();

        return true;
    }

    /**
     * Keep unbound files referenced by a newly saved draft aligned with the
     * latest published version when the field ID/type is preserved.
     *
     * @param  array<string, mixed>  $answers
     */
    private function rebindReferencedFiles(array $answers, FormVersion $published, User $user): void
    {
        $fields = $this->reader->answerableFields($published->schema);
        /** @var array<string, list<string>> $idsByField */
        $idsByField = [];
        $allIds = [];

        foreach ($fields as $fieldId => $field) {
            if ($this->reader->typeOf($field) !== FieldType::FileUpload) {
                continue;
            }

            $value = $answers[$fieldId] ?? null;

            if (! is_array($value) || ! array_is_list($value)) {
                continue;
            }

            $ids = [];

            foreach ($value as $item) {
                if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                    $ids[] = $item;
                    $allIds[] = (int) $item;
                }
            }

            if ($ids !== []) {
                $idsByField[$fieldId] = $ids;
            }
        }

        if ($allIds === []) {
            return;
        }

        $files = File::query()
            ->whereIn('id', array_values(array_unique($allIds)))
            ->where('uploaded_by', $user->id)
            ->whereNull('submission_id')
            ->where('form_version_id', '!=', $published->id)
            ->get();

        $toUpdate = [];

        foreach ($files as $file) {
            foreach ($idsByField as $fieldId => $ids) {
                if ($file->field_id === $fieldId && in_array((string) $file->id, $ids, true)) {
                    $toUpdate[] = $file->id;
                    break;
                }
            }
        }

        if ($toUpdate !== []) {
            File::query()
                ->whereIn('id', array_values(array_unique($toUpdate)))
                ->where('uploaded_by', $user->id)
                ->whereNull('submission_id')
                ->update(['form_version_id' => $published->id]);
        }
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function addError(array &$errors, string $fieldId, string $message): void
    {
        $key = 'answers.'.$fieldId;
        $existing = $errors[$key] ?? [];

        if (! in_array($message, $existing, true)) {
            $existing[] = $message;
        }

        $errors[$key] = $existing;
    }
}
