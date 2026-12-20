<?php

namespace App\Services;

use App\Enums\FieldType;

/**
 * Small read-only helper for traversing a stored form schema document.
 */
final class FormSchemaReader
{
    /**
     * @var list<string>
     */
    public const DEFAULT_ACCEPT = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    /**
     * All field definitions in schema order (answerable and presentation).
     *
     * @param  array<array-key, mixed>  $schema
     * @return list<array<string, mixed>>
     */
    public function fields(array $schema): array
    {
        $fields = [];
        $sections = $schema['sections'] ?? null;

        if (! is_array($sections)) {
            return $fields;
        }

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }

            $sectionFields = $section['fields'] ?? null;

            if (! is_array($sectionFields)) {
                continue;
            }

            foreach ($sectionFields as $field) {
                if (is_array($field)) {
                    /** @var array<string, mixed> $field */
                    $fields[] = $field;
                }
            }
        }

        return $fields;
    }

    /**
     * Answerable field definitions keyed by field ID, in schema order.
     *
     * @param  array<array-key, mixed>  $schema
     * @return array<string, array<string, mixed>>
     */
    public function answerableFields(array $schema): array
    {
        $result = [];

        foreach ($this->fields($schema) as $field) {
            $typeValue = $field['type'] ?? null;
            $type = is_string($typeValue) ? FieldType::tryFrom($typeValue) : null;

            if ($type === null || ! $type->isAnswerable()) {
                continue;
            }

            $id = $field['id'] ?? null;

            if (is_string($id) && $id !== '') {
                $result[$id] = $field;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    public function typeOf(array $field): ?FieldType
    {
        $type = $field['type'] ?? null;

        return is_string($type) ? FieldType::tryFrom($type) : null;
    }

    /**
     * Accepted MIME types for a file_upload field (default per docs/03 §4.2).
     *
     * @param  array<string, mixed>  $field
     * @return list<string>
     */
    public function acceptFor(array $field): array
    {
        $accept = $field['accept'] ?? null;

        if (! is_array($accept) || $accept === []) {
            return self::DEFAULT_ACCEPT;
        }

        $result = [];

        foreach ($accept as $mime) {
            if (is_string($mime) && $mime !== '') {
                $result[] = $mime;
            }
        }

        return $result === [] ? self::DEFAULT_ACCEPT : array_values(array_unique($result));
    }

    /**
     * @param  array<string, mixed>  $field
     */
    public function maxFilesFor(array $field): int
    {
        $maxFiles = $field['maxFiles'] ?? 1;

        if (is_int($maxFiles) && $maxFiles >= 1) {
            return min($maxFiles, 5);
        }

        return 1;
    }
}
