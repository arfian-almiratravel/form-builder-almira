<?php

namespace App\Services\SubmissionImport;

use App\Enums\FieldType;
use App\Services\FormSchemaReader;

/**
 * Mengubah nilai mentah satu baris import menjadi canonical answers
 * (semua field answerable, urut schema) dengan pengumpulan error per field.
 */
final class ImportRowNormalizer
{
    public function __construct(
        private readonly FormSchemaReader $reader,
        private readonly ImportValueNormalizer $normalizer,
    ) {}

    /**
     * @param  array<array-key, mixed>  $schema
     * @param  array<string, string>  $rawByFieldId
     * @return array{
     *     answers: array<string, mixed>,
     *     errors: list<array{field: string, message: string}>
     * }
     */
    public function normalize(array $schema, array $rawByFieldId): array
    {
        $fields = $this->reader->answerableFields($schema);
        /** @var array<string, mixed> $canonicalValues */
        $canonicalValues = [];
        /** @var list<array{field: string, message: string}> $errors */
        $errors = [];
        /** @var list<string> $regionFieldIds */
        $regionFieldIds = [];

        foreach ($fields as $fieldId => $field) {
            $type = $this->reader->typeOf($field);

            if ($type === FieldType::FileUpload) {
                $canonicalValues[$fieldId] = [];

                continue;
            }

            if ($type === FieldType::RegionSelect) {
                $regionFieldIds[] = $fieldId;

                continue;
            }

            $this->normalizeField($fieldId, $field, $rawByFieldId[$fieldId] ?? '', null, $canonicalValues, $errors);
        }

        $pending = $regionFieldIds;
        /** @var array<string, string|null> $resolvedRegionCodes */
        $resolvedRegionCodes = [];

        while ($pending !== []) {
            $progress = false;

            foreach ($pending as $index => $fieldId) {
                $field = $fields[$fieldId];
                $dependsOn = $field['dependsOn'] ?? null;

                if (is_string($dependsOn) && in_array($dependsOn, $pending, true)) {
                    continue;
                }

                $parentCode = is_string($dependsOn) && is_string($resolvedRegionCodes[$dependsOn] ?? null)
                    ? $resolvedRegionCodes[$dependsOn]
                    : null;

                $this->normalizeField(
                    $fieldId,
                    $field,
                    $rawByFieldId[$fieldId] ?? '',
                    $parentCode,
                    $canonicalValues,
                    $errors,
                );

                $resolvedRegionCodes[$fieldId] = is_string($canonicalValues[$fieldId] ?? null)
                    ? $canonicalValues[$fieldId]
                    : null;
                unset($pending[$index]);
                $progress = true;
            }

            if (! $progress) {
                $firstId = array_values($pending)[0];

                $this->normalizeField(
                    $firstId,
                    $fields[$firstId],
                    $rawByFieldId[$firstId] ?? '',
                    null,
                    $canonicalValues,
                    $errors,
                );
                $resolvedRegionCodes[$firstId] = is_string($canonicalValues[$firstId] ?? null)
                    ? $canonicalValues[$firstId]
                    : null;
                unset($pending[$firstId]);
            }
        }

        $answers = [];

        foreach ($fields as $fieldId => $field) {
            $type = $this->reader->typeOf($field);

            if ($type === FieldType::FileUpload) {
                $answers[$fieldId] = [];

                continue;
            }

            $answers[$fieldId] = $canonicalValues[$fieldId] ?? null;
        }

        return [
            'answers' => $answers,
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $canonicalValues
     * @param  list<array{field: string, message: string}>  $errors
     */
    private function normalizeField(
        string $fieldId,
        array $field,
        string $raw,
        ?string $parentRegionCode,
        array &$canonicalValues,
        array &$errors,
    ): bool {
        if (ImportText::trimValue($raw) === '') {
            $canonicalValues[$fieldId] = null;

            return false;
        }

        $result = $this->normalizer->normalize($field, $raw, $parentRegionCode);

        if ($result['ok']) {
            $canonicalValues[$fieldId] = $result['value'];

            return true;
        }

        $label = is_string($field['label'] ?? null) ? ImportText::displayLabel($field['label']) : '';
        $errors[] = [
            'field' => $label !== '' ? $label : $fieldId,
            'message' => $result['error'] ?? 'Nilai tidak valid.',
        ];
        $canonicalValues[$fieldId] = null;

        return false;
    }
}
