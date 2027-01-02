<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Enums\RegionLevel;
use App\Models\Form;
use App\Models\FormAsset;

final class FormSchemaValidator
{
    public function __construct(private readonly RegionService $regions) {}

    /**
     * @var list<string>
     */
    private const ACCEPTED_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /**
     * @var list<string>
     */
    private const THEME_COLOR_KEYS = [
        'primaryColor',
        'buttonTextColor',
        'backgroundColor',
        'surfaceColor',
        'textColor',
    ];

    /**
     * @var list<string>
     */
    private const OPERATORS = ['eq', 'neq', 'in', 'not_in', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty'];

    /**
     * Structural validation for saving a builder draft (docs/03-form-schema.md §7.1).
     *
     * @param  array<array-key, mixed>  $schema
     * @return list<string>
     */
    public function validateForSaveDraft(array $schema, ?Form $form = null): array
    {
        $errors = [];

        if (($schema['schemaVersion'] ?? null) !== 1) {
            $errors[] = 'schemaVersion harus bernilai 1.';
        }

        if (array_key_exists('settings', $schema) && ! is_array($schema['settings'])) {
            $errors[] = 'settings harus berupa objek.';
        }

        $sections = $schema['sections'] ?? null;

        if (! is_array($sections)) {
            $errors[] = 'sections harus berupa array.';

            return $errors;
        }

        $seenSectionIds = [];
        $seenFieldIds = [];

        foreach ($sections as $sectionIndex => $section) {
            $sectionLabel = 'Section #'.((int) $sectionIndex + 1);

            if (! is_array($section)) {
                $errors[] = "{$sectionLabel} harus berupa objek.";

                continue;
            }

            $sectionId = $section['id'] ?? null;

            if (! is_string($sectionId) || ! str_starts_with($sectionId, 'sec_')) {
                $errors[] = "{$sectionLabel}: id harus berupa string berawalan sec_.";
            } elseif (isset($seenSectionIds[$sectionId])) {
                $errors[] = "{$sectionLabel}: id section duplikat ({$sectionId}).";
            } else {
                $seenSectionIds[$sectionId] = true;
            }

            if (array_key_exists('title', $section) && $section['title'] !== null && ! is_string($section['title'])) {
                $errors[] = "{$sectionLabel}: title harus berupa string.";
            }

            if (array_key_exists('description', $section) && $section['description'] !== null && ! is_string($section['description'])) {
                $errors[] = "{$sectionLabel}: description harus berupa string atau null.";
            }

            $fields = $section['fields'] ?? null;

            if (! is_array($fields)) {
                $errors[] = "{$sectionLabel}: fields harus berupa array.";

                continue;
            }

            foreach ($fields as $fieldIndex => $field) {
                $fieldLabel = "{$sectionLabel} field #".((int) $fieldIndex + 1);

                if (! is_array($field)) {
                    $errors[] = "{$fieldLabel} harus berupa objek.";

                    continue;
                }

                $fieldId = $field['id'] ?? null;

                if (! is_string($fieldId) || ! str_starts_with($fieldId, 'fld_')) {
                    $errors[] = "{$fieldLabel}: id harus berupa string berawalan fld_.";
                } elseif (isset($seenFieldIds[$fieldId])) {
                    $errors[] = "{$fieldLabel}: id field duplikat ({$fieldId}).";
                } else {
                    $seenFieldIds[$fieldId] = true;
                }

                $type = $this->fieldType($field);

                if ($type === null) {
                    $errors[] = "{$fieldLabel}: type field tidak valid.";
                }

                $width = $field['width'] ?? null;

                if (! is_int($width) || $width < 1 || $width > 12) {
                    $errors[] = "{$fieldLabel}: width harus integer 1–12.";
                }

                if ($type === null || ! $type->isAnswerable()) {
                    continue;
                }

                $label = $field['label'] ?? null;

                if (! array_key_exists('label', $field) || ($label !== null && ! is_string($label))) {
                    $errors[] = "{$fieldLabel}: label harus berupa string.";
                }

                if (array_key_exists('key', $field) && $field['key'] !== null && ! is_string($field['key'])) {
                    $errors[] = "{$fieldLabel}: nama internal field harus berupa teks.";
                }

                if (array_key_exists('required', $field) && ! is_bool($field['required'])) {
                    $errors[] = "{$fieldLabel}: required harus boolean.";
                }

                if (array_key_exists('visibleWhen', $field) && $field['visibleWhen'] !== null && ! is_array($field['visibleWhen'])) {
                    $errors[] = "{$fieldLabel}: visibleWhen harus berupa objek atau null.";
                }
            }
        }

        return $errors;
    }

    /**
     * Full validation before publishing a form version (docs/03-form-schema.md §7.2).
     *
     * @param  array<array-key, mixed>  $schema
     * @return list<string>
     */
    public function validateForPublish(array $schema, Form $form): array
    {
        $errors = $this->validateForSaveDraft($schema, $form);

        $sections = $schema['sections'] ?? null;

        if (! is_array($sections)) {
            return $errors;
        }

        if ($sections === []) {
            $errors[] = 'Minimal satu section diperlukan.';
        }

        /** @var array<string, array{type: FieldType, field: array<array-key, mixed>}> $fieldsById */
        $fieldsById = [];
        /** @var array<string, int> $fieldOrder */
        $fieldOrder = [];
        /** @var list<int> $referencedAssetIds */
        $referencedAssetIds = [];
        $seenKeys = [];
        $answerableCount = 0;
        $fieldOrderIndex = 0;

        foreach ($sections as $sectionIndex => $section) {
            if (! is_array($section)) {
                continue;
            }

            $sectionLabel = 'Section #'.((int) $sectionIndex + 1);

            $title = $section['title'] ?? null;

            if (! is_string($title) || trim($title) === '') {
                $errors[] = "{$sectionLabel}: title wajib diisi.";
            }

            $fields = $section['fields'] ?? null;

            if (! is_array($fields)) {
                continue;
            }

            foreach ($fields as $fieldIndex => $field) {
                if (! is_array($field)) {
                    continue;
                }

                $fieldId = $field['id'] ?? null;
                $type = $this->fieldType($field);

                if (! is_string($fieldId) || $type === null) {
                    continue;
                }

                $fieldLabel = "Field {$fieldId}";

                if (! isset($fieldOrder[$fieldId])) {
                    $fieldOrder[$fieldId] = $fieldOrderIndex;
                }
                $fieldOrderIndex++;

                if (! isset($fieldsById[$fieldId])) {
                    $fieldsById[$fieldId] = ['type' => $type, 'field' => $field];
                }

                if (! $type->isAnswerable()) {
                    $this->validatePresentationField($type, $field, $fieldLabel, $errors, $referencedAssetIds);

                    continue;
                }

                $answerableCount++;

                if (preg_match('/^fld_[a-z0-9_]{4,48}$/', $fieldId) !== 1) {
                    $errors[] = "{$fieldLabel}: format id harus ^fld_[a-z0-9_]{4,48}$.";
                }

                $label = $field['label'] ?? null;

                if (! is_string($label) || trim($label) === '') {
                    $errors[] = "{$fieldLabel}: label wajib diisi.";
                } elseif (mb_strlen(trim($label)) > 200) {
                    $errors[] = "{$fieldLabel}: label maksimal 200 karakter.";
                }

                $key = $field['key'] ?? null;

                if (! is_string($key) || $key === '') {
                    $errors[] = "{$fieldLabel}: nama internal field wajib diisi.";
                } else {
                    if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1) {
                        $errors[] = "{$fieldLabel}: nama internal field tidak valid.";
                    }

                    if (isset($seenKeys[$key])) {
                        $errors[] = "{$fieldLabel}: nama internal field duplikat.";
                    } else {
                        $seenKeys[$key] = true;
                    }
                }

                if (array_key_exists('placeholder', $field) && $field['placeholder'] !== null) {
                    if (! is_string($field['placeholder']) || mb_strlen(trim($field['placeholder'])) > 200) {
                        $errors[] = "{$fieldLabel}: placeholder harus string maksimal 200 karakter.";
                    }
                }

                if (array_key_exists('helpText', $field) && $field['helpText'] !== null) {
                    if (! is_string($field['helpText']) || mb_strlen(trim($field['helpText'])) > 500) {
                        $errors[] = "{$fieldLabel}: helpText harus string maksimal 500 karakter.";
                    }
                }

                if (! array_key_exists('required', $field) || ! is_bool($field['required'])) {
                    $errors[] = "{$fieldLabel}: required wajib berupa boolean.";
                }

                $hasDefault = array_key_exists('defaultValue', $field) && $field['defaultValue'] !== null;

                $this->validateFieldType(
                    $type,
                    $field,
                    $fieldLabel,
                    $hasDefault,
                    $field['defaultValue'] ?? null,
                    $errors,
                );
            }
        }

        if ($answerableCount === 0) {
            $errors[] = 'Minimal satu field answerable diperlukan.';
        }

        foreach ($fieldsById as $fieldId => $info) {
            if (! $info['type']->isAnswerable()) {
                continue;
            }

            $this->validateVisibleWhen($fieldId, $info['field'], $fieldsById, $errors);
        }

        foreach ($fieldsById as $fieldId => $info) {
            if ($info['type'] !== FieldType::RegionSelect) {
                continue;
            }

            $this->validateRegionDependsOn($fieldId, $info['field'], $fieldsById, $fieldOrder, $errors);
        }

        $this->validateVisibleWhenCycles($fieldsById, $errors);
        $this->validateSettings($schema, $errors, $referencedAssetIds);
        $this->validateAssetOwnership($form, $referencedAssetIds, $errors);

        return $errors;
    }

    /**
     * @param  array<array-key, mixed>  $field
     */
    private function fieldType(array $field): ?FieldType
    {
        $value = $field['type'] ?? null;

        return is_string($value) ? FieldType::tryFrom($value) : null;
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $errors
     * @param  list<int>  $referencedAssetIds
     */
    private function validatePresentationField(
        FieldType $type,
        array $field,
        string $label,
        array &$errors,
        array &$referencedAssetIds,
    ): void {
        if ($type === FieldType::Heading) {
            $text = $field['text'] ?? null;

            if (! is_string($text) || trim($text) === '' || mb_strlen(trim($text)) > 200) {
                $errors[] = "{$label}: heading wajib memiliki text 1–200 karakter.";
            }

            return;
        }

        if ($type === FieldType::Paragraph) {
            $text = $field['text'] ?? null;

            if (! is_string($text) || trim($text) === '' || mb_strlen(trim($text)) > 5000) {
                $errors[] = "{$label}: paragraph wajib memiliki text 1–5000 karakter.";
            }

            return;
        }

        if ($type === FieldType::Image) {
            $assetId = $field['assetId'] ?? null;

            if (! is_int($assetId) || $assetId <= 0) {
                $errors[] = "{$label}: image wajib memiliki assetId yang valid.";
            } else {
                $referencedAssetIds[] = $assetId;
            }

            if (array_key_exists('alt', $field) && $field['alt'] !== null) {
                if (! is_string($field['alt']) || mb_strlen(trim($field['alt'])) > 200) {
                    $errors[] = "{$label}: alt harus string maksimal 200 karakter.";
                }
            }

            if (array_key_exists('caption', $field) && $field['caption'] !== null) {
                if (! is_string($field['caption']) || mb_strlen(trim($field['caption'])) > 300) {
                    $errors[] = "{$label}: caption harus string maksimal 300 karakter.";
                }
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $errors
     */
    private function validateFieldType(
        FieldType $type,
        array $field,
        string $label,
        bool $hasDefault,
        mixed $defaultValue,
        array &$errors,
    ): void {
        switch ($type) {
            case FieldType::Text:
                $this->validateTextType($field, $label, $hasDefault, $defaultValue, $errors, 255, 255);
                break;
            case FieldType::Textarea:
                $this->validateTextType($field, $label, $hasDefault, $defaultValue, $errors, 10000, 5000);
                break;
            case FieldType::Email:
                $this->validateEmailDefault($label, $hasDefault, $defaultValue, $errors);
                break;
            case FieldType::Phone:
                $this->validatePhoneDefault($label, $hasDefault, $defaultValue, $errors);
                break;
            case FieldType::Number:
            case FieldType::Currency:
            case FieldType::Stepper:
                $this->validateIntegerType($type, $field, $label, $hasDefault, $defaultValue, $errors);
                break;
            case FieldType::DateParts:
                $this->validateDatePartsType($field, $label, $hasDefault, $defaultValue, $errors);
                break;
            case FieldType::Select:
            case FieldType::Radio:
                $this->validateOptionType($type, $field, $label, $hasDefault, $defaultValue, $errors);
                break;
            case FieldType::RegionSelect:
                $this->validateRegionDefault($field, $label, $hasDefault, $defaultValue, $errors);
                break;
            case FieldType::FileUpload:
                $this->validateFileUploadType($field, $label, $hasDefault, $errors);
                break;
            case FieldType::Heading:
            case FieldType::Paragraph:
            case FieldType::Image:
            case FieldType::PaymentInfo:
                break;
        }
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $errors
     */
    private function validateTextType(
        array $field,
        string $label,
        bool $hasDefault,
        mixed $defaultValue,
        array &$errors,
        int $maxAllowed,
        int $defaultMax,
    ): void {
        $min = 0;
        $max = $defaultMax;

        $validation = $this->optionalArray($field, 'validation', $label, $errors);

        if ($validation !== null) {
            if (array_key_exists('minLength', $validation)) {
                $value = $validation['minLength'];

                if (! is_int($value) || $value < 0) {
                    $errors[] = "{$label}: validation.minLength harus integer ≥ 0.";
                } else {
                    $min = $value;
                }
            }

            if (array_key_exists('maxLength', $validation)) {
                $value = $validation['maxLength'];

                if (! is_int($value) || $value < 1 || $value > $maxAllowed) {
                    $errors[] = "{$label}: validation.maxLength harus integer 1–{$maxAllowed}.";
                } else {
                    $max = $value;
                }
            }

            if ($min > $max) {
                $errors[] = "{$label}: validation.minLength tidak boleh lebih besar dari maxLength.";
            }
        }

        if (! $hasDefault) {
            return;
        }

        if (! is_string($defaultValue)) {
            $errors[] = "{$label}: defaultValue harus berupa string.";

            return;
        }

        $length = mb_strlen(trim($defaultValue));

        if ($length < $min || $length > $max) {
            $errors[] = "{$label}: defaultValue di luar batas panjang {$min}–{$max}.";
        }
    }

    /**
     * @param  list<string>  $errors
     */
    private function validateEmailDefault(string $label, bool $hasDefault, mixed $defaultValue, array &$errors): void
    {
        if (! $hasDefault) {
            return;
        }

        if (! is_string($defaultValue)) {
            $errors[] = "{$label}: defaultValue harus berupa string email.";

            return;
        }

        $trimmed = trim($defaultValue);

        if (mb_strlen($trimmed) > 254 || filter_var($trimmed, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = "{$label}: defaultValue harus email valid maksimal 254 karakter.";
        }
    }

    /**
     * @param  list<string>  $errors
     */
    private function validatePhoneDefault(string $label, bool $hasDefault, mixed $defaultValue, array &$errors): void
    {
        if (! $hasDefault) {
            return;
        }

        if (! is_string($defaultValue)) {
            $errors[] = "{$label}: defaultValue harus berupa string telepon.";

            return;
        }

        $trimmed = trim($defaultValue);
        $length = mb_strlen($trimmed);

        if ($length < 6 || $length > 20 || preg_match('/^\+?[0-9][0-9\s\-()]{5,19}$/', $trimmed) !== 1) {
            $errors[] = "{$label}: defaultValue harus nomor telepon valid 6–20 karakter.";

            return;
        }

        $digits = preg_replace('/\D/', '', $trimmed);

        if (! is_string($digits) || strlen($digits) < 6 || strlen($digits) > 15) {
            $errors[] = "{$label}: defaultValue harus mengandung 6–15 digit.";
        }
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $errors
     */
    private function validateIntegerType(
        FieldType $type,
        array $field,
        string $label,
        bool $hasDefault,
        mixed $defaultValue,
        array &$errors,
    ): void {
        $min = match ($type) {
            FieldType::Currency, FieldType::Stepper => 0,
            default => null,
        };
        $max = match ($type) {
            FieldType::Currency => 999999999999,
            FieldType::Stepper => 9999,
            default => null,
        };

        $validation = $this->optionalArray($field, 'validation', $label, $errors);

        if ($validation !== null) {
            if (array_key_exists('min', $validation)) {
                $value = $validation['min'];

                if (! is_int($value)) {
                    $errors[] = "{$label}: validation.min harus integer.";
                } else {
                    $min = $value;
                }
            }

            if (array_key_exists('max', $validation)) {
                $value = $validation['max'];

                if (! is_int($value)) {
                    $errors[] = "{$label}: validation.max harus integer.";
                } else {
                    $max = $value;
                }
            }

            if ($min !== null && $max !== null && $min > $max) {
                $errors[] = "{$label}: validation.min tidak boleh lebih besar dari max.";
            }
        }

        if (! $hasDefault) {
            return;
        }

        if (! is_int($defaultValue)) {
            $errors[] = "{$label}: defaultValue harus integer.";

            return;
        }

        if (($min !== null && $defaultValue < $min) || ($max !== null && $defaultValue > $max)) {
            $errors[] = "{$label}: defaultValue di luar rentang yang diizinkan.";
        }
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $errors
     */
    private function validateDatePartsType(
        array $field,
        string $label,
        bool $hasDefault,
        mixed $defaultValue,
        array &$errors,
    ): void {
        $minDate = null;
        $maxDate = null;

        $validation = $this->optionalArray($field, 'validation', $label, $errors);

        if ($validation !== null) {
            if (array_key_exists('minDate', $validation) && $validation['minDate'] !== null) {
                if (! $this->isValidDate($validation['minDate'])) {
                    $errors[] = "{$label}: validation.minDate harus tanggal YYYY-MM-DD valid.";
                } else {
                    $minDate = (string) $validation['minDate'];
                }
            }

            if (array_key_exists('maxDate', $validation) && $validation['maxDate'] !== null) {
                if (! $this->isValidDate($validation['maxDate'])) {
                    $errors[] = "{$label}: validation.maxDate harus tanggal YYYY-MM-DD valid.";
                } else {
                    $maxDate = (string) $validation['maxDate'];
                }
            }

            if ($minDate !== null && $maxDate !== null && $minDate > $maxDate) {
                $errors[] = "{$label}: validation.minDate tidak boleh lebih besar dari maxDate.";
            }
        }

        if (! $hasDefault) {
            return;
        }

        if (! $this->isValidDate($defaultValue)) {
            $errors[] = "{$label}: defaultValue harus tanggal YYYY-MM-DD valid.";

            return;
        }

        $default = (string) $defaultValue;

        if (($minDate !== null && $default < $minDate) || ($maxDate !== null && $default > $maxDate)) {
            $errors[] = "{$label}: defaultValue di luar rentang tanggal.";
        }
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $errors
     */
    private function validateOptionType(
        FieldType $type,
        array $field,
        string $label,
        bool $hasDefault,
        mixed $defaultValue,
        array &$errors,
    ): void {
        $options = $field['options'] ?? null;
        /** @var list<string> $optionValues */
        $optionValues = [];

        if (! is_array($options) || count($options) < 1 || count($options) > 100) {
            $errors[] = "{$label}: options wajib berisi 1–100 opsi.";
        } else {
            $seenValues = [];

            foreach ($options as $optionIndex => $option) {
                $optionLabel = "{$label} opsi #".((int) $optionIndex + 1);

                if (! is_array($option)) {
                    $errors[] = "{$optionLabel}: harus berupa objek.";

                    continue;
                }

                $value = $option['value'] ?? null;

                if (! is_string($value) || preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $value) !== 1) {
                    $errors[] = "{$optionLabel}: value tidak valid.";
                } elseif (isset($seenValues[$value])) {
                    $errors[] = "{$optionLabel}: value duplikat ({$value}).";
                } else {
                    $seenValues[$value] = true;
                    $optionValues[] = $value;
                }

                $optionText = $option['label'] ?? null;

                if (! is_string($optionText) || trim($optionText) === '' || mb_strlen(trim($optionText)) > 150) {
                    $errors[] = "{$optionLabel}: label wajib string 1–150 karakter.";
                }
            }
        }

        if ($hasDefault) {
            if (! is_string($defaultValue)) {
                $errors[] = "{$label}: defaultValue harus berupa string.";
            } elseif ($optionValues !== [] && ! in_array($defaultValue, $optionValues, true)) {
                $errors[] = "{$label}: defaultValue harus salah satu option.value.";
            }
        }

        if ($type === FieldType::Radio && array_key_exists('layout', $field) && $field['layout'] !== null) {
            $layout = $field['layout'];

            if (! is_array($layout)) {
                $errors[] = "{$label}: layout harus berupa objek.";
            } elseif (array_key_exists('optionColumns', $layout)) {
                $columns = $layout['optionColumns'];

                if (! is_int($columns) || ! in_array($columns, [1, 2, 3], true)) {
                    $errors[] = "{$label}: layout.optionColumns harus 1, 2, atau 3.";
                }
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $errors
     */
    private function validateRegionDefault(
        array $field,
        string $label,
        bool $hasDefault,
        mixed $defaultValue,
        array &$errors,
    ): void {
        $levelValue = $field['level'] ?? null;
        $level = is_string($levelValue) ? RegionLevel::tryFrom($levelValue) : null;

        if ($level === null) {
            $errors[] = "{$label}: level region_select tidak valid.";
        }

        if (! $hasDefault) {
            return;
        }

        if (! is_string($defaultValue) || trim($defaultValue) === '' || mb_strlen(trim($defaultValue)) > 15) {
            $errors[] = "{$label}: defaultValue harus kode wilayah yang valid.";

            return;
        }

        if ($level !== null && ! $this->regions->exists($level, trim($defaultValue))) {
            $errors[] = "{$label}: defaultValue harus kode wilayah yang valid.";
        }
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $errors
     */
    private function validateFileUploadType(array $field, string $label, bool $hasDefault, array &$errors): void
    {
        $multiple = false;

        if (array_key_exists('multiple', $field)) {
            if (! is_bool($field['multiple'])) {
                $errors[] = "{$label}: multiple harus boolean.";
            } else {
                $multiple = $field['multiple'];
            }
        }

        $maxFiles = 1;

        if (array_key_exists('maxFiles', $field)) {
            $value = $field['maxFiles'];

            if (! is_int($value) || $value < 1 || $value > 5) {
                $errors[] = "{$label}: maxFiles harus integer 1–5.";
            } else {
                $maxFiles = $value;
            }
        }

        if (! $multiple && $maxFiles !== 1) {
            $errors[] = "{$label}: jika multiple=false maka maxFiles harus 1.";
        }

        if (array_key_exists('accept', $field)) {
            $accept = $field['accept'];

            if (! is_array($accept) || $accept === []) {
                $errors[] = "{$label}: accept harus array MIME tidak kosong.";
            } else {
                foreach ($accept as $mime) {
                    if (! is_string($mime) || ! in_array($mime, self::ACCEPTED_MIMES, true)) {
                        $errors[] = "{$label}: accept berisi MIME yang tidak diizinkan.";
                    }
                }
            }
        }

        if ($hasDefault) {
            $errors[] = "{$label}: file_upload tidak mendukung defaultValue.";
        }
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $errors
     * @return array<array-key, mixed>|null
     */
    private function optionalArray(array $field, string $key, string $label, array &$errors): ?array
    {
        if (! array_key_exists($key, $field) || $field[$key] === null) {
            return null;
        }

        if (! is_array($field[$key])) {
            $errors[] = "{$label}: {$key} harus berupa objek.";

            return null;
        }

        return $field[$key];
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  array<string, array{type: FieldType, field: array<array-key, mixed>}>  $fieldsById
     * @param  list<string>  $errors
     */
    private function validateVisibleWhen(
        string $fieldId,
        array $field,
        array $fieldsById,
        array &$errors,
    ): void {
        $visibleWhen = $field['visibleWhen'] ?? null;

        if ($visibleWhen === null || ! is_array($visibleWhen)) {
            return;
        }

        $label = "Field {$fieldId} visibleWhen";
        $logic = $visibleWhen['logic'] ?? null;

        if (! is_string($logic) || ! in_array($logic, ['all', 'any'], true)) {
            $errors[] = "{$label}: logic harus all atau any.";
        }

        $conditions = $visibleWhen['conditions'] ?? null;

        if (! is_array($conditions) || count($conditions) < 1 || count($conditions) > 10) {
            $errors[] = "{$label}: conditions wajib berisi 1–10 kondisi.";

            return;
        }

        foreach ($conditions as $conditionIndex => $condition) {
            $conditionLabel = "{$label} kondisi #".((int) $conditionIndex + 1);

            if (! is_array($condition)) {
                $errors[] = "{$conditionLabel}: harus berupa objek.";

                continue;
            }

            $targetId = $condition['fieldId'] ?? null;

            if (! is_string($targetId) || $targetId === '') {
                $errors[] = "{$conditionLabel}: fieldId wajib diisi.";

                continue;
            }

            if ($targetId === $fieldId) {
                $errors[] = "{$conditionLabel}: fieldId tidak boleh merujuk dirinya sendiri.";

                continue;
            }

            if (! isset($fieldsById[$targetId])) {
                $errors[] = "{$conditionLabel}: fieldId {$targetId} tidak ditemukan di schema.";

                continue;
            }

            $targetType = $fieldsById[$targetId]['type'];

            if (! $targetType->isAnswerable()) {
                $errors[] = "{$conditionLabel}: fieldId tidak boleh merujuk field presentasi.";

                continue;
            }

            $operator = $condition['operator'] ?? null;

            if (! is_string($operator) || ! in_array($operator, self::OPERATORS, true)) {
                $errors[] = "{$conditionLabel}: operator tidak valid.";

                continue;
            }

            $hasValue = array_key_exists('value', $condition);
            $this->validateConditionValue($operator, $condition['value'] ?? null, $hasValue, $targetType, $conditionLabel, $errors);
        }
    }

    /**
     * @param  list<string>  $errors
     */
    private function validateConditionValue(
        string $operator,
        mixed $value,
        bool $hasValue,
        FieldType $targetType,
        string $label,
        array &$errors,
    ): void {
        if ($operator === 'empty' || $operator === 'not_empty') {
            if ($hasValue && $value !== null) {
                $errors[] = "{$label}: operator {$operator} tidak memerlukan value.";
            }

            return;
        }

        if ($targetType === FieldType::FileUpload) {
            $errors[] = "{$label}: operator {$operator} tidak diizinkan untuk field file_upload.";

            return;
        }

        if ($operator === 'eq' || $operator === 'neq') {
            if (! $this->matchesConditionType($value, $targetType)) {
                $errors[] = "{$label}: tipe value tidak cocok dengan tipe field target.";
            }

            return;
        }

        if ($operator === 'in' || $operator === 'not_in') {
            if (! is_array($value) || count($value) < 1 || count($value) > 20) {
                $errors[] = "{$label}: value untuk {$operator} harus array 1–20 nilai.";

                return;
            }

            foreach ($value as $item) {
                if (! $this->matchesConditionType($item, $targetType)) {
                    $errors[] = "{$label}: salah satu nilai tidak cocok dengan tipe field target.";

                    return;
                }
            }

            return;
        }

        // gt, gte, lt, lte
        if ($targetType === FieldType::DateParts) {
            if (! is_string($value) || ! $this->isValidDate($value)) {
                $errors[] = "{$label}: value untuk {$operator} harus tanggal ISO valid.";
            }

            return;
        }

        if (in_array($targetType, [FieldType::Number, FieldType::Currency, FieldType::Stepper], true)) {
            if (! is_int($value) && ! is_float($value)) {
                $errors[] = "{$label}: value untuk {$operator} harus berupa angka.";
            }

            return;
        }

        $errors[] = "{$label}: operator {$operator} tidak didukung untuk tipe field target.";
    }

    private function matchesConditionType(mixed $value, FieldType $targetType): bool
    {
        if (in_array($targetType, [FieldType::Number, FieldType::Currency, FieldType::Stepper], true)) {
            return is_int($value) || is_float($value);
        }

        if ($targetType === FieldType::DateParts) {
            return is_string($value) && $this->isValidDate($value);
        }

        if ($targetType === FieldType::FileUpload) {
            return false;
        }

        return is_string($value);
    }

    /**
     * @param  array<array-key, mixed>  $field
     * @param  array<string, array{type: FieldType, field: array<array-key, mixed>}>  $fieldsById
     * @param  array<string, int>  $fieldOrder
     * @param  list<string>  $errors
     */
    private function validateRegionDependsOn(
        string $fieldId,
        array $field,
        array $fieldsById,
        array $fieldOrder,
        array &$errors,
    ): void {
        $levelValue = $field['level'] ?? null;
        $level = is_string($levelValue) ? RegionLevel::tryFrom($levelValue) : null;

        if ($level === null) {
            return;
        }

        $dependsOn = $field['dependsOn'] ?? null;
        $parentLevel = $level->parentLevel();

        if ($parentLevel === null) {
            if ($dependsOn !== null) {
                $errors[] = "Field {$fieldId}: dependsOn untuk level province harus null.";
            }

            return;
        }

        if (! is_string($dependsOn) || $dependsOn === '') {
            $errors[] = "Field {$fieldId}: dependsOn wajib menunjuk field region_select level {$parentLevel->value}.";

            return;
        }

        if ($dependsOn === $fieldId) {
            $errors[] = "Field {$fieldId}: dependsOn tidak boleh merujuk dirinya sendiri.";

            return;
        }

        if (! isset($fieldsById[$dependsOn])) {
            $errors[] = "Field {$fieldId}: dependsOn {$dependsOn} tidak ditemukan di schema.";

            return;
        }

        $parent = $fieldsById[$dependsOn];

        if ($parent['type'] !== FieldType::RegionSelect) {
            $errors[] = "Field {$fieldId}: dependsOn harus berupa field region_select.";

            return;
        }

        $parentLevelValue = $parent['field']['level'] ?? null;
        $actualParentLevel = is_string($parentLevelValue) ? RegionLevel::tryFrom($parentLevelValue) : null;

        if ($actualParentLevel !== $parentLevel) {
            $errors[] = "Field {$fieldId}: dependsOn harus level {$parentLevel->value}, bukan ".($actualParentLevel->value ?? 'tidak valid').'.';

            return;
        }

        $parentOrder = $fieldOrder[$dependsOn] ?? null;
        $currentOrder = $fieldOrder[$fieldId] ?? null;

        if ($parentOrder !== null && $currentOrder !== null && $parentOrder > $currentOrder) {
            $errors[] = "Field {$fieldId}: field induk wilayah harus berada di atas field ini (urutan terbalik).";
        }
    }

    /**
     * @param  array<string, array{type: FieldType, field: array<array-key, mixed>}>  $fieldsById
     * @param  list<string>  $errors
     */
    private function validateVisibleWhenCycles(array $fieldsById, array &$errors): void
    {
        /** @var array<string, list<string>> $graph */
        $graph = [];
        /** @var array<string, int> $indegree */
        $indegree = [];

        foreach ($fieldsById as $fieldId => $info) {
            if (! $info['type']->isAnswerable()) {
                continue;
            }

            $visibleWhen = $info['field']['visibleWhen'] ?? null;

            if (! is_array($visibleWhen)) {
                continue;
            }

            $conditions = $visibleWhen['conditions'] ?? null;

            if (! is_array($conditions)) {
                continue;
            }

            foreach ($conditions as $condition) {
                if (! is_array($condition)) {
                    continue;
                }

                $targetId = $condition['fieldId'] ?? null;

                if (! is_string($targetId) || $targetId === $fieldId || ! isset($fieldsById[$targetId])) {
                    continue;
                }

                if (! $fieldsById[$targetId]['type']->isAnswerable()) {
                    continue;
                }

                $graph[$fieldId] ??= [];
                $graph[$targetId] ??= [];
                $indegree[$fieldId] ??= 0;
                $indegree[$targetId] ??= 0;
                $graph[$fieldId][] = $targetId;
                $indegree[$targetId]++;
            }
        }

        if ($graph === []) {
            return;
        }

        $queue = [];

        foreach ($indegree as $node => $degree) {
            if ($degree === 0) {
                $queue[] = $node;
            }
        }

        $visited = 0;
        $head = 0;

        while ($head < count($queue)) {
            $node = $queue[$head];
            $head++;

            $visited++;

            foreach ($graph[$node] ?? [] as $target) {
                $indegree[$target]--;

                if ($indegree[$target] === 0) {
                    $queue[] = $target;
                }
            }
        }

        if ($visited < count($indegree)) {
            $errors[] = 'visibleWhen tidak boleh membentuk siklus dependency.';
        }
    }

    /**
     * @param  array<array-key, mixed>  $schema
     * @param  list<string>  $errors
     * @param  list<int>  $referencedAssetIds
     */
    private function validateSettings(array $schema, array &$errors, array &$referencedAssetIds): void
    {
        $settings = $schema['settings'] ?? null;

        if (! is_array($settings)) {
            $errors[] = 'settings wajib berupa objek.';

            return;
        }

        if (array_key_exists('submitLabel', $settings)) {
            $value = $settings['submitLabel'];

            if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > 80) {
                $errors[] = 'settings.submitLabel harus string 1–80 karakter.';
            }
        }

        if (array_key_exists('successMessage', $settings)) {
            $value = $settings['successMessage'];

            if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > 255) {
                $errors[] = 'settings.successMessage harus string 1–255 karakter.';
            }
        }

        $redirectEnabled = false;

        if (array_key_exists('submitRedirectEnabled', $settings)) {
            $value = $settings['submitRedirectEnabled'];

            if (! is_bool($value)) {
                $errors[] = 'settings.submitRedirectEnabled harus boolean.';
            } else {
                $redirectEnabled = $value;
            }
        }

        $redirectUrl = $settings['submitRedirectUrl'] ?? null;

        if ($redirectUrl !== null && ! is_string($redirectUrl)) {
            $errors[] = 'settings.submitRedirectUrl harus string atau null.';
        } elseif (is_string($redirectUrl) && mb_strlen(trim($redirectUrl)) > 2048) {
            $errors[] = 'settings.submitRedirectUrl maksimal 2048 karakter.';
        }

        if ($redirectEnabled) {
            if (! is_string($redirectUrl) || trim($redirectUrl) === '') {
                $errors[] = 'settings.submitRedirectUrl wajib diisi saat pengalihan tombol kirim aktif.';
            } elseif (! $this->isValidHttpsUrl($redirectUrl)) {
                $errors[] = 'settings.submitRedirectUrl harus URL https:// yang valid (contoh https://wa.me/628123456789).';
            }
        }

        $header = $settings['header'] ?? null;

        if (! is_array($header)) {
            $errors[] = 'settings.header wajib berupa objek.';
        } else {
            $title = $header['title'] ?? null;

            if (! is_string($title) || trim($title) === '' || mb_strlen(trim($title)) > 200) {
                $errors[] = 'settings.header.title harus string 1–200 karakter.';
            }

            if (array_key_exists('subtitle', $header) && $header['subtitle'] !== null) {
                if (! is_string($header['subtitle']) || mb_strlen(trim($header['subtitle'])) > 300) {
                    $errors[] = 'settings.header.subtitle harus string maksimal 300 karakter.';
                }
            }

            if (array_key_exists('assetId', $header) && $header['assetId'] !== null) {
                $assetId = $header['assetId'];

                if (! is_int($assetId) || $assetId <= 0) {
                    $errors[] = 'settings.header.assetId harus ID aset yang valid atau null.';
                } else {
                    $referencedAssetIds[] = $assetId;
                }
            }
        }

        $theme = $settings['theme'] ?? null;

        if (! is_array($theme)) {
            $errors[] = 'settings.theme wajib berupa objek.';
        } else {
            foreach (self::THEME_COLOR_KEYS as $colorKey) {
                $color = $theme[$colorKey] ?? null;

                if (! is_string($color) || ! $this->isHexColor($color)) {
                    $errors[] = "settings.theme.{$colorKey} harus berwarna hex #RRGGBB.";
                }
            }
        }

        $footer = $settings['footer'] ?? null;

        if (! is_array($footer)) {
            $errors[] = 'settings.footer wajib berupa objek.';
        } else {
            $backgroundColor = $footer['backgroundColor'] ?? null;

            if (! is_string($backgroundColor) || ! $this->isHexColor($backgroundColor)) {
                $errors[] = 'settings.footer.backgroundColor harus berwarna hex #RRGGBB.';
            }

            if (array_key_exists('text', $footer) && $footer['text'] !== null) {
                if (! is_string($footer['text']) || mb_strlen(trim($footer['text'])) > 300) {
                    $errors[] = 'settings.footer.text harus string maksimal 300 karakter.';
                }
            }
        }
    }

    /**
     * @param  list<int>  $referencedAssetIds
     * @param  list<string>  $errors
     */
    private function validateAssetOwnership(Form $form, array $referencedAssetIds, array &$errors): void
    {
        $ids = array_values(array_unique($referencedAssetIds));

        if ($ids === []) {
            return;
        }

        $owned = FormAsset::query()
            ->where('form_id', $form->id)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        foreach ($ids as $id) {
            if (! in_array($id, $owned, true)) {
                $errors[] = "Aset gambar {$id} bukan milik form ini.";
            }
        }
    }

    private function isHexColor(string $value): bool
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
    }

    private function isValidHttpsUrl(string $value): bool
    {
        $trimmed = trim($value);

        if ($trimmed === '' || mb_strlen($trimmed) > 2048 || preg_match('/\s/', $trimmed) === 1) {
            return false;
        }

        if (filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($trimmed);

        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && is_string($parts['host'] ?? null)
            && $parts['host'] !== '';
    }

    private function isValidDate(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $parts = explode('-', $value);

        return count($parts) === 3 && checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]);
    }
}
