<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Enums\RegionLevel;
use App\Models\File;

/**
 * Human-readable revision diff (docs/04-contracts.md §6 submissions.show,
 * docs/03-form-schema.md §9 display formats).
 */
final class SubmissionDiffService
{
    public function __construct(
        private readonly FormSchemaReader $reader,
        private readonly RegionService $regions,
    ) {}

    /**
     * @param  array<array-key, mixed>  $schema
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     * @param  array<string, string>  $fallbackLabels  field_id => label for fields removed from the schema
     * @return list<array{field_id: string, label: string, before: string, after: string}>
     */
    public function diff(array $schema, array $before, array $after, array $fallbackLabels = []): array
    {
        $fields = $this->reader->answerableFields($schema);
        $fileNames = $this->loadFileNames($fields, $before, $after);
        $regionNames = $this->loadRegionNames($fields, $before, $after);

        $changes = [];

        foreach ($fields as $fieldId => $field) {
            $beforeValue = $before[$fieldId] ?? null;
            $afterValue = $after[$fieldId] ?? null;

            if ($beforeValue === $afterValue) {
                continue;
            }

            $beforeDisplay = $this->formatValue($field, $beforeValue, $fileNames, $regionNames);
            $afterDisplay = $this->formatValue($field, $afterValue, $fileNames, $regionNames);

            if ($beforeDisplay === $afterDisplay) {
                continue;
            }

            $changes[] = [
                'field_id' => $fieldId,
                'label' => $this->fieldLabel($field, $fieldId),
                'before' => $beforeDisplay,
                'after' => $afterDisplay,
            ];
        }

        $unknownIds = $this->unknownFieldIds($fields, $before, $after);

        foreach ($unknownIds as $fieldId) {
            $beforeValue = $before[$fieldId] ?? null;
            $afterValue = $after[$fieldId] ?? null;

            if ($beforeValue === $afterValue) {
                continue;
            }

            $beforeDisplay = $this->formatValue(null, $beforeValue, $fileNames, $regionNames);
            $afterDisplay = $this->formatValue(null, $afterValue, $fileNames, $regionNames);

            if ($beforeDisplay === $afterDisplay) {
                continue;
            }

            $fallback = $fallbackLabels[$fieldId] ?? null;
            $label = is_string($fallback) && $fallback !== '' ? $fallback : $fieldId;

            $changes[] = [
                'field_id' => $fieldId,
                'label' => $label,
                'before' => $beforeDisplay,
                'after' => $afterDisplay,
            ];
        }

        return $changes;
    }

    /**
     * Format every answerable field of one submission snapshot for tables.
     *
     * @param  array<array-key, mixed>  $schema
     * @param  array<array-key, mixed>  $answers
     * @return array<string, string> field_id => display string
     */
    public function formatAnswers(array $schema, array $answers): array
    {
        $fields = $this->reader->answerableFields($schema);
        $fileNames = $this->loadFileNames($fields, [], $answers);
        $regionNames = $this->loadRegionNames($fields, [], $answers);
        $formatted = [];

        foreach ($fields as $fieldId => $field) {
            $formatted[$fieldId] = $this->formatValue(
                $field,
                $answers[$fieldId] ?? null,
                $fileNames,
                $regionNames,
            );
        }

        return $formatted;
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     * @return array<int|string, string>
     */
    private function loadFileNames(array $fields, array $before, array $after): array
    {
        $ids = [];

        foreach ($fields as $fieldId => $field) {
            if ($this->reader->typeOf($field) !== FieldType::FileUpload) {
                continue;
            }

            foreach ([$before, $after] as $answers) {
                $value = $answers[$fieldId] ?? null;

                if (! is_array($value)) {
                    continue;
                }

                foreach ($value as $item) {
                    if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                        $ids[] = (int) $item;
                    }
                }
            }
        }

        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach (File::query()->whereIn('id', array_values(array_unique($ids)))->get() as $file) {
            $names[(string) $file->id] = $file->original_name;
        }

        return $names;
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     * @return array<string, array<string, string>>
     */
    private function loadRegionNames(array $fields, array $before, array $after): array
    {
        /** @var array<string, list<string>> $codesByLevel */
        $codesByLevel = [];

        foreach ($fields as $fieldId => $field) {
            if ($this->reader->typeOf($field) !== FieldType::RegionSelect) {
                continue;
            }

            $levelValue = $field['level'] ?? null;

            if (! is_string($levelValue) || RegionLevel::tryFrom($levelValue) === null) {
                continue;
            }

            foreach ([$before, $after] as $answers) {
                $value = $answers[$fieldId] ?? null;

                if (is_string($value)) {
                    $trimmed = trim($value);

                    if ($trimmed !== '') {
                        $codesByLevel[$levelValue][] = $trimmed;
                    }
                }
            }
        }

        $result = [];

        foreach ($codesByLevel as $levelValue => $codes) {
            $level = RegionLevel::tryFrom($levelValue);

            if ($level !== null) {
                $result[$levelValue] = $this->regions->namesFor($level, $codes);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $field
     * @param  array<int|string, string>  $fileNames
     * @param  array<string, array<string, string>>  $regionNames
     */
    private function formatValue(?array $field, mixed $value, array $fileNames, array $regionNames): string
    {
        if ($value === null) {
            return '';
        }

        $type = $field !== null ? $this->reader->typeOf($field) : null;

        if ($type === FieldType::FileUpload) {
            return $this->formatFiles($value, $fileNames);
        }

        if ($type === FieldType::Select || $type === FieldType::Radio) {
            return $this->formatOption($field, $value);
        }

        if ($type === FieldType::RegionSelect) {
            return $this->formatRegion($field, $value, $regionNames);
        }

        if ($type === FieldType::Currency) {
            if (is_int($value)) {
                return 'Rp '.number_format($value, 0, ',', '.');
            }

            if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
                return 'Rp '.number_format((int) trim($value), 0, ',', '.');
            }

            return is_scalar($value) ? (string) $value : '';
        }

        if ($type === FieldType::DateParts) {
            return is_scalar($value) ? (string) $value : '';
        }

        if (is_array($value)) {
            $parts = [];

            foreach ($value as $item) {
                if (is_scalar($item)) {
                    $parts[] = (string) $item;
                }
            }

            return implode('; ', $parts);
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  array<int|string, string>  $fileNames
     */
    private function formatFiles(mixed $value, array $fileNames): string
    {
        if (! is_array($value) || $value === []) {
            return '';
        }

        $parts = [];

        foreach ($value as $item) {
            if (! is_scalar($item)) {
                continue;
            }

            $id = (string) $item;

            if ($id === '') {
                continue;
            }

            $parts[] = $fileNames[$id] ?? $id;
        }

        return implode('; ', $parts);
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function formatOption(array $field, mixed $value): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $raw = (string) $value;
        $options = $field['options'] ?? null;

        if (is_array($options)) {
            foreach ($options as $option) {
                if (! is_array($option)) {
                    continue;
                }

                $optionValue = $option['value'] ?? null;

                if (! is_string($optionValue) || $optionValue !== $raw) {
                    continue;
                }

                $label = $option['label'] ?? null;

                if (is_string($label) && $label !== '') {
                    return $label;
                }

                break;
            }
        }

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, array<string, string>>  $regionNames
     */
    private function formatRegion(array $field, mixed $value, array $regionNames): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $code = trim((string) $value);

        if ($code === '') {
            return '';
        }

        $levelValue = $field['level'] ?? null;

        if (is_string($levelValue) && isset($regionNames[$levelValue][$code])) {
            return $regionNames[$levelValue][$code];
        }

        return $code;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function fieldLabel(array $field, string $fallback): string
    {
        $label = $field['label'] ?? null;

        return is_string($label) && $label !== '' ? $label : $fallback;
    }

    /**
     * Answer keys not present in the current schema, in stable first-seen
     * order across before/after answers.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     * @return list<string>
     */
    private function unknownFieldIds(array $fields, array $before, array $after): array
    {
        $ids = [];

        foreach ([$before, $after] as $answers) {
            foreach (array_keys($answers) as $key) {
                if (is_string($key) && ! isset($fields[$key]) && ! in_array($key, $ids, true)) {
                    $ids[] = $key;
                }
            }
        }

        return $ids;
    }
}
