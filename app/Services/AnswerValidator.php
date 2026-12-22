<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Enums\RegionLevel;
use App\Models\File;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative final answer validation and canonicalization
 * (docs/03-form-schema.md §5, §6.1, §6.3).
 */
final class AnswerValidator
{
    public function __construct(
        private readonly ConditionalLogicEvaluator $logic,
        private readonly FormSchemaReader $reader,
        private readonly AnswerCanonicalizer $canonicalizer,
        private readonly RegionService $regions,
    ) {}

    /**
     * Validate final answers against a published form version schema and
     * return canonical answers containing only visible answerable fields.
     *
     * @param  array<array-key, mixed>  $schema
     * @param  array<array-key, mixed>  $rawAnswers
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateFinal(
        array $schema,
        array $rawAnswers,
        ?User $user,
        FormVersion $version,
        ?Submission $existingSubmission = null,
        ?string $guestToken = null,
    ): array {
        $fields = $this->reader->answerableFields($schema);
        /** @var array<string, list<string>> $errors */
        $errors = [];

        $hasUnknownKey = false;

        foreach (array_keys($rawAnswers) as $key) {
            if (! is_string($key) || ! array_key_exists($key, $fields)) {
                $hasUnknownKey = true;
                break;
            }
        }

        if ($hasUnknownKey) {
            $errors['answers'][] = 'Jawaban berisi field yang tidak dikenal.';
        }

        /** @var array<string, mixed> $stringKeyedAnswers */
        $stringKeyedAnswers = [];

        foreach ($rawAnswers as $key => $value) {
            if (is_string($key)) {
                $stringKeyedAnswers[$key] = $value;
            }
        }

        $visibility = $this->logic->computeVisibility($schema, $stringKeyedAnswers);

        $fileIdsToLoad = [];
        /** @var array<string, list<string>> $regionCodesByLevel */
        $regionCodesByLevel = [];

        foreach ($fields as $fieldId => $field) {
            if (($visibility[$fieldId] ?? false) !== true) {
                continue;
            }

            $type = $this->reader->typeOf($field);
            $raw = $stringKeyedAnswers[$fieldId] ?? null;

            if ($type === FieldType::FileUpload && is_array($raw) && array_is_list($raw)) {
                foreach ($raw as $item) {
                    if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                        $fileIdsToLoad[] = (int) $item;
                    }
                }
            }

            if ($type === FieldType::RegionSelect && is_string($raw)) {
                $value = trim($raw);
                $level = $this->regionLevelOf($field);

                if ($value !== '' && $level !== null) {
                    $regionCodesByLevel[$level->value][] = $value;
                }
            }
        }

        /** @var array<int, File> $loadedFiles */
        $loadedFiles = [];

        if ($fileIdsToLoad !== []) {
            $loadedFiles = File::query()
                ->whereIn('id', array_values(array_unique($fileIdsToLoad)))
                ->get()
                ->keyBy('id')
                ->all();
        }

        /** @var array<string, array<string, string|null>> $regionMaps */
        $regionMaps = [];

        foreach ($regionCodesByLevel as $levelValue => $codes) {
            $level = RegionLevel::tryFrom($levelValue);

            if ($level !== null) {
                $regionMaps[$levelValue] = $this->regions->parentCodesFor($level, $codes);
            }
        }

        /** @var array<string, mixed> $canonicalValues */
        $canonicalValues = [];

        foreach ($fields as $fieldId => $field) {
            if (($visibility[$fieldId] ?? false) !== true) {
                continue;
            }

            $hasKey = array_key_exists($fieldId, $stringKeyedAnswers);
            $raw = $hasKey ? $stringKeyedAnswers[$fieldId] : null;
            $type = $this->reader->typeOf($field);

            $canonicalValues[$fieldId] = $this->validateField(
                $fieldId,
                $field,
                $raw,
                $hasKey,
                $type,
                $fields,
                $stringKeyedAnswers,
                $visibility,
                $loadedFiles,
                $regionMaps,
                $user,
                $version,
                $existingSubmission,
                $errors,
                $guestToken,
            );
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->canonicalizer->assemble($fields, $visibility, $canonicalValues);
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $answers
     * @param  array<string, bool>  $visibility
     * @param  array<int, File>  $loadedFiles
     * @param  array<string, array<string, string|null>>  $regionMaps
     * @param  array<string, list<string>>  $errors
     */
    private function validateField(
        string $fieldId,
        array $field,
        mixed $raw,
        bool $hasKey,
        ?FieldType $type,
        array $fields,
        array $answers,
        array $visibility,
        array $loadedFiles,
        array $regionMaps,
        ?User $user,
        FormVersion $version,
        ?Submission $existingSubmission,
        array &$errors,
        ?string $guestToken = null,
    ): mixed {
        if ($type === null || ! $type->isAnswerable()) {
            return null;
        }

        if ($type === FieldType::FileUpload) {
            return $this->validateFileField(
                $fieldId,
                $field,
                $raw,
                $hasKey,
                $loadedFiles,
                $user,
                $version,
                $existingSubmission,
                $errors,
                $guestToken,
            );
        }

        $isMissing = ! $hasKey || $raw === null || (is_string($raw) && trim($raw) === '');

        if ($isMissing) {
            if (($field['required'] ?? false) === true) {
                $this->addError($errors, $fieldId, 'Wajib diisi.');
            }

            return null;
        }

        return match ($type) {
            FieldType::Text => $this->validateText($fieldId, $field, $raw, false, $errors),
            FieldType::Textarea => $this->validateText($fieldId, $field, $raw, true, $errors),
            FieldType::Email => $this->validateEmail($fieldId, $raw, $errors),
            FieldType::Phone => $this->validatePhone($fieldId, $raw, $errors),
            FieldType::Number, FieldType::Currency, FieldType::Stepper => $this->validateInteger($fieldId, $field, $type, $raw, $errors),
            FieldType::DateParts => $this->validateDate($fieldId, $field, $raw, $errors),
            FieldType::Select, FieldType::Radio => $this->validateOption($fieldId, $field, $raw, $errors),
            FieldType::RegionSelect => $this->validateRegion($fieldId, $field, $raw, $fields, $answers, $visibility, $regionMaps, $errors),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, list<string>>  $errors
     */
    private function validateText(
        string $fieldId,
        array $field,
        mixed $raw,
        bool $isTextarea,
        array &$errors,
    ): ?string {
        if (! is_string($raw)) {
            $this->addError($errors, $fieldId, 'Harus berupa teks.');

            return null;
        }

        $value = trim($raw);
        $validation = is_array($field['validation'] ?? null) ? $field['validation'] : [];
        $min = is_int($validation['minLength'] ?? null) ? $validation['minLength'] : 0;
        $maxDefault = $isTextarea ? 5000 : 255;
        $max = is_int($validation['maxLength'] ?? null) ? $validation['maxLength'] : $maxDefault;
        $length = mb_strlen($value);

        if ($length < $min) {
            $this->addError($errors, $fieldId, "Minimal {$min} karakter.");
        }

        if ($length > $max) {
            $this->addError($errors, $fieldId, "Maksimal {$max} karakter.");
        }

        return $value;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function validateEmail(string $fieldId, mixed $raw, array &$errors): ?string
    {
        if (! is_string($raw)) {
            $this->addError($errors, $fieldId, 'Harus berupa alamat email.');

            return null;
        }

        $value = trim($raw);

        if (mb_strlen($value) > 254) {
            $this->addError($errors, $fieldId, 'Alamat email maksimal 254 karakter.');

            return $value;
        }

        if (Validator::make(['email' => $value], ['email' => ['email']])->fails()) {
            $this->addError($errors, $fieldId, 'Format email tidak valid.');
        }

        return $value;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function validatePhone(string $fieldId, mixed $raw, array &$errors): ?string
    {
        if (! is_string($raw)) {
            $this->addError($errors, $fieldId, 'Harus berupa nomor telepon.');

            return null;
        }

        $value = trim($raw);
        $length = mb_strlen($value);
        $digits = preg_match_all('/\d/', $value);
        $patternValid = preg_match('/^\+?[0-9][0-9\s\-()]{5,19}$/', $value) === 1;

        if (! $patternValid || $length < 6 || $length > 20 || $digits < 6 || $digits > 15) {
            $this->addError($errors, $fieldId, 'Nomor telepon tidak valid.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, list<string>>  $errors
     */
    private function validateInteger(
        string $fieldId,
        array $field,
        FieldType $type,
        mixed $raw,
        array &$errors,
    ): ?int {
        if (! is_int($raw)) {
            $this->addError($errors, $fieldId, 'Harus berupa bilangan bulat.');

            return null;
        }

        $validation = is_array($field['validation'] ?? null) ? $field['validation'] : [];
        $min = is_int($validation['min'] ?? null) ? $validation['min'] : null;
        $max = is_int($validation['max'] ?? null) ? $validation['max'] : null;

        if ($type === FieldType::Currency) {
            $min ??= 0;
            $max ??= 999_999_999_999;
        } elseif ($type === FieldType::Stepper) {
            $min ??= 0;
            $max ??= 9999;
        }

        if ($min !== null && $raw < $min) {
            $this->addError($errors, $fieldId, "Nilai minimal {$min}.");
        }

        if ($max !== null && $raw > $max) {
            $this->addError($errors, $fieldId, "Nilai maksimal {$max}.");
        }

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, list<string>>  $errors
     */
    private function validateDate(string $fieldId, array $field, mixed $raw, array &$errors): ?string
    {
        if (! is_string($raw)) {
            $this->addError($errors, $fieldId, 'Tanggal tidak valid.');

            return null;
        }

        $value = trim($raw);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) !== 1) {
            $this->addError($errors, $fieldId, 'Format tanggal harus YYYY-MM-DD.');

            return $value;
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if (! checkdate($month, $day, $year)) {
            $this->addError($errors, $fieldId, 'Tanggal tidak valid.');

            return $value;
        }

        $validation = is_array($field['validation'] ?? null) ? $field['validation'] : [];
        $minDate = is_string($validation['minDate'] ?? null) ? $validation['minDate'] : null;
        $maxDate = is_string($validation['maxDate'] ?? null) ? $validation['maxDate'] : null;

        if ($minDate !== null && $value < $minDate) {
            $this->addError($errors, $fieldId, "Tanggal minimal {$minDate}.");
        }

        if ($maxDate !== null && $value > $maxDate) {
            $this->addError($errors, $fieldId, "Tanggal maksimal {$maxDate}.");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, list<string>>  $errors
     */
    private function validateOption(string $fieldId, array $field, mixed $raw, array &$errors): ?string
    {
        if (! is_string($raw)) {
            $this->addError($errors, $fieldId, 'Pilihan tidak valid.');

            return null;
        }

        $value = trim($raw);
        $allowed = [];
        $options = $field['options'] ?? null;

        if (is_array($options)) {
            foreach ($options as $option) {
                if (is_array($option) && is_string($option['value'] ?? null)) {
                    $allowed[] = $option['value'];
                }
            }
        }

        if (! in_array($value, $allowed, true)) {
            $this->addError($errors, $fieldId, 'Pilihan tidak valid.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $answers
     * @param  array<string, bool>  $visibility
     * @param  array<string, array<string, string|null>>  $regionMaps
     * @param  array<string, list<string>>  $errors
     */
    private function validateRegion(
        string $fieldId,
        array $field,
        mixed $raw,
        array $fields,
        array $answers,
        array $visibility,
        array $regionMaps,
        array &$errors,
    ): ?string {
        if (! is_string($raw)) {
            $this->addError($errors, $fieldId, 'Kode wilayah tidak valid.');

            return null;
        }

        $value = trim($raw);
        $level = $this->regionLevelOf($field);

        if ($level === null) {
            $this->addError($errors, $fieldId, 'Level wilayah tidak valid.');

            return null;
        }

        $map = $regionMaps[$level->value] ?? [];

        if (! array_key_exists($value, $map)) {
            $this->addError($errors, $fieldId, 'Kode wilayah tidak valid.');

            return $value;
        }

        $parentLevel = $level->parentLevel();

        if ($parentLevel === null) {
            return $value;
        }

        $dependsOn = $field['dependsOn'] ?? null;

        if (! is_string($dependsOn) || $dependsOn === '' || ! isset($fields[$dependsOn])) {
            $this->addError($errors, $fieldId, 'Field induk wilayah tidak valid.');

            return $value;
        }

        $parentField = $fields[$dependsOn];
        $parentFieldLevel = $this->regionLevelOf($parentField);

        if ($parentFieldLevel !== $parentLevel) {
            $this->addError($errors, $fieldId, 'Field induk wilayah tidak valid.');

            return $value;
        }

        $parentVisible = ($visibility[$dependsOn] ?? false) === true;
        $parentRaw = $answers[$dependsOn] ?? null;
        $parentValue = is_string($parentRaw) ? trim($parentRaw) : '';

        if (! $parentVisible || $parentValue === '') {
            $this->addError($errors, $fieldId, 'Field induk wilayah harus diisi terlebih dahulu.');

            return $value;
        }

        $expectedParentCode = $map[$value] ?? null;

        if ($expectedParentCode === null || $expectedParentCode !== $parentValue) {
            $this->addError($errors, $fieldId, 'Kode wilayah tidak sesuai dengan induk yang dipilih.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<int, File>  $loadedFiles
     * @param  array<string, list<string>>  $errors
     * @return list<string>
     */
    private function validateFileField(
        string $fieldId,
        array $field,
        mixed $raw,
        bool $hasKey,
        array $loadedFiles,
        ?User $user,
        FormVersion $version,
        ?Submission $existingSubmission,
        array &$errors,
        ?string $guestToken = null,
    ): array {
        $isEmpty = ! $hasKey || $raw === null || (is_array($raw) && $raw === []);

        if ($isEmpty) {
            if (($field['required'] ?? false) === true) {
                $this->addError($errors, $fieldId, 'Minimal 1 file wajib diunggah.');
            }

            return [];
        }

        if (! is_array($raw) || ! array_is_list($raw)) {
            $this->addError($errors, $fieldId, 'Jawaban file harus berupa daftar ID file.');

            return [];
        }

        /** @var list<string> $ids */
        $ids = [];
        $shapeValid = true;

        foreach ($raw as $item) {
            if (! is_string($item) || preg_match('/^[1-9][0-9]*$/', $item) !== 1) {
                $shapeValid = false;
                break;
            }

            $ids[] = $item;
        }

        if (! $shapeValid) {
            $this->addError($errors, $fieldId, 'ID file harus berupa string angka yang valid.');

            return [];
        }

        if (count($ids) !== count(array_unique($ids))) {
            $this->addError($errors, $fieldId, 'File duplikat tidak diperbolehkan.');
        }

        $maxFiles = $this->reader->maxFilesFor($field);

        if (count($ids) > $maxFiles) {
            $this->addError($errors, $fieldId, "Maksimal {$maxFiles} file.");
        }

        $accept = $this->reader->acceptFor($field);

        foreach ($ids as $idString) {
            $file = $loadedFiles[(int) $idString] ?? null;

            if ($file === null) {
                $this->addError($errors, $fieldId, 'File tidak ditemukan.');

                continue;
            }

            $belongsToExistingSubmission = $existingSubmission !== null
                && $file->submission_id === $existingSubmission->id;
            $belongsToActor = $user !== null
                ? $file->uploaded_by === $user->id
                : ($guestToken !== null
                    && $file->uploaded_by === null
                    && is_string($file->guest_token)
                    && hash_equals($file->guest_token, $guestToken));

            if (! $belongsToExistingSubmission && ! $belongsToActor) {
                $this->addError($errors, $fieldId, 'File bukan milik pengguna.');

                continue;
            }

            if ($file->field_id !== $fieldId) {
                $this->addError($errors, $fieldId, 'File tidak sesuai dengan field.');

                continue;
            }

            if ($file->form_version_id !== $version->id) {
                $this->addError($errors, $fieldId, 'File tidak sesuai dengan versi form.');

                continue;
            }

            if ($file->submission_id !== null && ! $belongsToExistingSubmission) {
                $this->addError($errors, $fieldId, 'File sudah terikat pada submission lain.');

                continue;
            }

            if (! in_array($file->mime_type, $accept, true)) {
                $this->addError($errors, $fieldId, 'Tipe file tidak diizinkan.');

                continue;
            }

            if ($file->size_bytes <= 0 || $file->size_bytes > FileStorageService::MAX_BYTES) {
                $this->addError($errors, $fieldId, 'Ukuran file tidak valid.');

                continue;
            }

            if ($file->disk !== FileStorageService::DISK) {
                $this->addError($errors, $fieldId, 'File tidak valid.');

                continue;
            }
        }

        return $this->canonicalizer->canonicalFileIds($ids);
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function regionLevelOf(array $field): ?RegionLevel
    {
        $level = $field['level'] ?? null;

        return is_string($level) ? RegionLevel::tryFrom($level) : null;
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
