<?php

namespace App\Services;

use App\Enums\FieldType;

/**
 * Helpers that normalize and assemble canonical final answers
 * (docs/03-form-schema.md §6.1 and §6.3).
 */
final class AnswerCanonicalizer
{
    /**
     * @param  array<string, mixed>  $field
     */
    public function isFileField(array $field): bool
    {
        $type = $field['type'] ?? null;
        $enum = is_string($type) ? FieldType::tryFrom($type) : null;

        return $enum === FieldType::FileUpload;
    }

    /**
     * Empty canonical value for a visible field: [] for file_upload, null otherwise.
     *
     * @param  array<string, mixed>  $field
     */
    public function emptyValue(array $field): mixed
    {
        return $this->isFileField($field) ? [] : null;
    }

    /**
     * Assemble final answers: only visible answerable fields, in schema order.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<string, bool>  $visibility
     * @param  array<string, mixed>  $canonicalValues
     * @return array<string, mixed>
     */
    public function assemble(array $fields, array $visibility, array $canonicalValues): array
    {
        $result = [];

        foreach ($fields as $fieldId => $field) {
            if (($visibility[$fieldId] ?? false) !== true) {
                continue;
            }

            $result[$fieldId] = array_key_exists($fieldId, $canonicalValues)
                ? $canonicalValues[$fieldId]
                : $this->emptyValue($field);
        }

        return $result;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function canonicalFileIds(array $ids): array
    {
        $unique = [];

        foreach ($ids as $id) {
            $value = (string) $id;

            if ($value !== '' && ! in_array($value, $unique, true)) {
                $unique[] = $value;
            }
        }

        return $unique;
    }
}
