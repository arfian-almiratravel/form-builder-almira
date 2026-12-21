<?php

namespace App\Services;

use App\Enums\FormVersionStatus;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\SubmissionRevision;

/**
 * Builds dynamic response-table columns (union of non-draft form versions)
 * and formatted row values for the per-form responses page.
 */
final class SubmissionResponseTable
{
    public function __construct(
        private readonly FormSchemaReader $reader,
        private readonly SubmissionDiffService $diff,
    ) {}

    /**
     * Ordered columns keyed by field `key` (fallback field_id), matching the
     * export column model: newest version fields first, then keys that only
     * exist in older versions.
     *
     * @return list<array{key: string, label: string}>
     */
    public function columns(int $formId): array
    {
        $versions = FormVersion::query()
            ->where('form_id', $formId)
            ->whereIn('status', [
                FormVersionStatus::Published->value,
                FormVersionStatus::Archived->value,
            ])
            ->orderByDesc('version_no')
            ->orderByDesc('id')
            ->get();

        $columns = [];

        foreach ($versions as $version) {
            $schema = $version->schema;

            foreach ($this->reader->answerableFields($schema) as $fieldId => $field) {
                $keyValue = $field['key'] ?? null;
                $key = is_string($keyValue) && $keyValue !== '' ? $keyValue : $fieldId;

                if (isset($columns[$key])) {
                    continue;
                }

                $labelValue = $field['label'] ?? null;
                $label = is_string($labelValue) && $labelValue !== '' ? $labelValue : $key;

                $columns[$key] = ['key' => $key, 'label' => $label];
            }
        }

        $result = [];
        $usedLabels = [];

        foreach ($columns as $column) {
            $labelValue = trim($column['label']);
            $base = $labelValue !== '' ? $labelValue : $column['key'];
            $label = $base;
            $counter = 2;

            while (isset($usedLabels[$label])) {
                $label = $base.' ('.$counter.')';
                $counter++;
            }

            $usedLabels[$label] = true;
            $result[] = ['key' => $column['key'], 'label' => $label];
        }

        return $result;
    }

    /**
     * @param  list<Submission>  $submissions  formVersion, creator, lastEditor loaded
     * @param  list<array{key: string, label: string}>  $columns
     * @return array<int, array<string, string>> submission_id => [column key => display value]
     */
    public function values(array $submissions, array $columns): array
    {
        if ($submissions === []) {
            return [];
        }

        $submissionIds = array_map(
            static fn (Submission $submission): int => $submission->id,
            $submissions,
        );

        /** @var array<int, array<int, SubmissionRevision>> $revisionsBySubmission */
        $revisionsBySubmission = [];

        foreach (
            SubmissionRevision::query()
                ->whereIn('submission_id', $submissionIds)
                ->orderBy('revision_no')
                ->get() as $revision
        ) {
            $revisionsBySubmission[$revision->submission_id][$revision->revision_no] = $revision;
        }

        $result = [];

        foreach ($submissions as $submission) {
            /** @var FormVersion $version */
            $version = $submission->formVersion;
            $schema = $version->schema;
            $revision = $revisionsBySubmission[$submission->id][$submission->current_revision_no] ?? null;
            $answers = $revision !== null ? $revision->answers : [];
            $formatted = $this->diff->formatAnswers($schema, $answers);

            $row = [];

            foreach ($columns as $column) {
                $row[$column['key']] = '';
            }

            foreach ($this->reader->answerableFields($schema) as $fieldId => $field) {
                $keyValue = $field['key'] ?? null;
                $key = is_string($keyValue) && $keyValue !== '' ? $keyValue : $fieldId;

                if (array_key_exists($key, $row)) {
                    $row[$key] = $formatted[$fieldId] ?? '';
                }
            }

            $result[$submission->id] = $row;
        }

        return $result;
    }
}
