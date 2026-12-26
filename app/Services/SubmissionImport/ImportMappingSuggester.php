<?php

namespace App\Services\SubmissionImport;

use App\Enums\FieldType;
use App\Models\SubmissionImport;
use App\Services\FormSchemaReader;

/**
 * Saran mapping otomatis dari source key hasil parser ke field form tujuan.
 */
final class ImportMappingSuggester
{
    public function __construct(private readonly FormSchemaReader $reader) {}

    /**
     * @param  list<array{key: string, label: string, kind: string}>  $sourceColumns
     * @param  array<array-key, mixed>  $schema
     * @return array<string, string> source key => target field ID / special target
     */
    public function suggest(array $sourceColumns, array $schema): array
    {
        $fieldByMatchKey = [];

        foreach ($this->reader->answerableFields($schema) as $fieldId => $field) {
            if ($this->reader->typeOf($field) === FieldType::FileUpload) {
                continue;
            }

            $candidates = [];

            if (is_string($field['label'] ?? null)) {
                $candidates[] = ImportText::matchKey($field['label']);
            }

            if (is_string($field['key'] ?? null)) {
                $candidates[] = ImportText::matchKey($field['key']);
            }

            foreach ($candidates as $candidate) {
                if ($candidate !== '' && ! array_key_exists($candidate, $fieldByMatchKey)) {
                    $fieldByMatchKey[$candidate] = $fieldId;
                }
            }
        }

        $usedTargets = [];
        $mapping = [];

        foreach ($sourceColumns as $source) {
            $match = ImportText::matchKey($source['label']);
            $kind = $source['kind'];
            $target = SubmissionImport::TARGET_IGNORE;

            if ($kind === 'metadata') {
                if (in_array($match, $this->ignoreKeys(), true)) {
                    $mapping[$source['key']] = SubmissionImport::TARGET_IGNORE;

                    continue;
                }

                $special = $this->specialTargetFor($match);

                if ($special !== null) {
                    if (! in_array($special, $usedTargets, true)) {
                        $target = $special;
                    }
                } elseif (isset($fieldByMatchKey[$match])) {
                    $fieldId = $fieldByMatchKey[$match];

                    if (! in_array($fieldId, $usedTargets, true)) {
                        $target = $fieldId;
                    }
                }
            } else {
                if (isset($fieldByMatchKey[$match])) {
                    $fieldId = $fieldByMatchKey[$match];

                    if (! in_array($fieldId, $usedTargets, true)) {
                        $target = $fieldId;
                    }
                } elseif (! in_array($match, $this->ignoreKeys(), true)) {
                    $special = $this->specialTargetFor($match);

                    if ($special !== null && ! in_array($special, $usedTargets, true)) {
                        $target = $special;
                    }
                }
            }

            if ($target !== SubmissionImport::TARGET_IGNORE) {
                $usedTargets[] = $target;
            }

            $mapping[$source['key']] = $target;
        }

        return $mapping;
    }

    private function specialTargetFor(string $matchKey): ?string
    {
        if (in_array($matchKey, $this->dateKeys(), true)) {
            return SubmissionImport::TARGET_SUBMITTED_AT;
        }

        if (in_array($matchKey, $this->oldIdKeys(), true)) {
            return SubmissionImport::TARGET_OLD_ID;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function ignoreKeys(): array
    {
        return [
            'status',
            'url',
            'cs',
            'cs nama',
            'cs name',
            'cs telepon',
            'cs phone',
            'cs email',
        ];
    }

    /**
     * @return list<string>
     */
    private function dateKeys(): array
    {
        return [
            'waktu',
            'tanggal',
            'tanggal submit',
            'tanggal submit lama',
            'tanggal kirim',
            'tanggal dibuat',
            'waktu kirim',
            'waktu submit',
            'waktu pengiriman',
            'tanggal pengiriman',
            'submitted at',
            'submission time',
            'submit time',
            'timestamp',
            'created at',
        ];
    }

    /**
     * @return list<string>
     */
    private function oldIdKeys(): array
    {
        return [
            'id',
            'id lama',
            'id submission',
            'id submission lama',
            'submission id',
            'submission id lama',
            'old id',
            'old submission id',
            'legacy id',
            'legacy submission id',
        ];
    }
}
