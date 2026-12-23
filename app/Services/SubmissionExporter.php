<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Enums\FormVersionStatus;
use App\Enums\RegionLevel;
use App\Models\File;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Support\SubmissionFilters;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Submission export data builder and xlsx/csv renderers
 * (docs/04-contracts.md §6, docs/03-form-schema.md §9).
 */
final class SubmissionExporter
{
    /**
     * Metadata column headers, in contract order.
     *
     * @var list<string>
     */
    public const META_HEADERS = [
        'submission_id',
        'form_version_no',
        'pengisi',
        'submitted_at',
        'current_revision_no',
        'last_edited_by',
        'last_edited_at',
    ];

    private const CURRENCY_FORMAT = 'Rp #,##0';

    public function __construct(
        private readonly FormSchemaReader $reader,
        private readonly RegionService $regions,
    ) {}

    /**
     * Field columns (key + final unique label) for a form, union of all
     * published/archived versions, newest version first. Labels are sanitized
     * like export headings.
     *
     * @return array{headings: list<string>, fields: list<array{key: string, label: string}>}
     */
    public function columnsForForm(int $formId): array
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

        /** @var array<string, array{key: string, label: string}> $columns */
        $columns = [];

        foreach ($versions as $version) {
            foreach ($this->reader->answerableFields($version->schema) as $fieldId => $field) {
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

        $headings = self::META_HEADERS;
        /** @var array<string, true> $usedHeadings */
        $usedHeadings = array_fill_keys(self::META_HEADERS, true);
        /** @var list<array{key: string, label: string}> $fields */
        $fields = [];

        foreach ($columns as $column) {
            $label = trim($column['label']);
            $base = $label !== '' ? $label : $column['key'];
            $heading = $base;
            $counter = 2;

            while (isset($usedHeadings[$heading])) {
                $heading = $base.' ('.$counter.')';
                $counter++;
            }

            $usedHeadings[$heading] = true;
            $heading = $this->sanitizeString($heading);
            $fields[] = ['key' => $column['key'], 'label' => $heading];
            $headings[] = $heading;
        }

        return ['headings' => $headings, 'fields' => $fields];
    }

    /**
     * Build headings/rows for specific submissions (used by export and Google
     * Sheets sync). If $fieldColumns is given, its order/labels are used;
     * otherwise the default export column model is used.
     *
     * @param  iterable<Submission>  $submissions
     * @param  list<array{key: string, label: string}>|null  $fieldColumns
     * @return array{
     *     headings: list<string>,
     *     rows: list<list<int|string>>,
     *     currency_cells: array<int, list<int>>,
     *     file_links: array<int, array<string, list<array{id: int, name: string}>>>,
     *     rows_count: int
     * }
     */
    public function buildForSubmissions(int $formId, iterable $submissions, ?array $fieldColumns = null): array
    {
        $columns = $fieldColumns ?? $this->columnsForForm($formId)['fields'];
        $headings = self::META_HEADERS;

        foreach ($columns as $column) {
            $headings[] = $column['label'];
        }

        $submissionList = [];

        foreach ($submissions as $submission) {
            $submission->loadMissing(['formVersion', 'creator', 'lastEditor']);
            $submissionList[] = $submission;
        }

        $versions = FormVersion::query()
            ->where('form_id', $formId)
            ->whereIn('status', [
                FormVersionStatus::Published->value,
                FormVersionStatus::Archived->value,
            ])
            ->orderByDesc('version_no')
            ->orderByDesc('id')
            ->get();

        /** @var array<int, array<string, array{field: array<string, mixed>, field_id: string}>> $fieldsByVersion */
        $fieldsByVersion = [];

        foreach ($versions as $version) {
            $keyMap = [];

            foreach ($this->reader->answerableFields($version->schema) as $fieldId => $field) {
                $keyValue = $field['key'] ?? null;
                $key = is_string($keyValue) && $keyValue !== '' ? $keyValue : $fieldId;
                $keyMap[$key] = ['field' => $field, 'field_id' => $fieldId];
            }

            $fieldsByVersion[$version->id] = $keyMap;
        }

        $submissionIds = [];

        foreach ($submissionList as $submission) {
            $submissionIds[] = $submission->id;
        }

        /** @var array<int, array<int, SubmissionRevision>> $revisionsBySubmission */
        $revisionsBySubmission = [];

        if ($submissionIds !== []) {
            foreach (
                SubmissionRevision::query()
                    ->whereIn('submission_id', $submissionIds)
                    ->orderBy('revision_no')
                    ->get() as $revision
            ) {
                $revisionsBySubmission[$revision->submission_id][$revision->revision_no] = $revision;
            }
        }

        /** @var array<int, array<string, mixed>> $currentAnswersBySubmission */
        $currentAnswersBySubmission = [];
        $fileIds = [];
        /** @var array<string, list<string>> $regionCodesByLevel */
        $regionCodesByLevel = [];

        foreach ($submissionList as $submission) {
            $revision = $revisionsBySubmission[$submission->id][$submission->current_revision_no] ?? null;
            /** @var array<string, mixed> $answers */
            $answers = $revision !== null ? $revision->answers : [];
            $currentAnswersBySubmission[$submission->id] = $answers;

            $keyMap = $fieldsByVersion[$submission->form_version_id] ?? [];

            foreach ($keyMap as $entry) {
                $fieldId = $entry['field_id'];
                $field = $entry['field'];
                $type = $this->reader->typeOf($field);
                $value = $answers[$fieldId] ?? null;

                if ($type === FieldType::FileUpload && is_array($value)) {
                    foreach ($value as $item) {
                        if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                            $fileIds[] = (int) $item;
                        }
                    }
                }

                if ($type === FieldType::RegionSelect && is_string($value)) {
                    $code = trim($value);
                    $levelValue = $field['level'] ?? null;

                    if (
                        $code !== ''
                        && is_string($levelValue)
                        && RegionLevel::tryFrom($levelValue) !== null
                    ) {
                        $regionCodesByLevel[$levelValue][] = $code;
                    }
                }
            }
        }

        /** @var array<string, string> $fileNames */
        $fileNames = [];

        if ($fileIds !== []) {
            foreach (File::query()->whereIn('id', array_values(array_unique($fileIds)))->get() as $file) {
                $fileNames[(string) $file->id] = $file->original_name;
            }
        }

        /** @var array<string, array<string, string>> $regionNames */
        $regionNames = [];

        foreach ($regionCodesByLevel as $levelValue => $codes) {
            $level = RegionLevel::tryFrom($levelValue);

            if ($level !== null) {
                $regionNames[$levelValue] = $this->regions->namesFor($level, $codes);
            }
        }

        /** @var list<list<int|string>> $rows */
        $rows = [];
        /** @var array<int, list<int>> $currencyCells */
        $currencyCells = [];
        /** @var array<int, array<string, list<array{id: int, name: string}>>> $fileLinks */
        $fileLinks = [];
        $dataRowNumber = 2;
        $metaColumnCount = count(self::META_HEADERS);

        foreach ($submissionList as $submission) {
            $answers = $currentAnswersBySubmission[$submission->id] ?? [];
            $keyMap = $fieldsByVersion[$submission->form_version_id] ?? [];

            /** @var list<int|string> $row */
            $row = [
                $submission->id,
                $submission->formVersion->revision_no ?? $submission->formVersion->version_no,
                $submission->respondentDisplayName(),
                $this->formatDateTime($submission->submitted_at),
                $submission->current_revision_no,
                $submission->lastEditor->name ?? '',
                $this->formatDateTime($submission->last_edited_at),
            ];

            $currencyColumns = [];
            $fieldIndex = 0;

            foreach ($columns as $column) {
                $key = $column['key'];
                $entry = $keyMap[$key] ?? null;

                if ($entry === null) {
                    $row[] = '';
                    $fieldIndex++;

                    continue;
                }

                $field = $entry['field'];
                $fieldId = $entry['field_id'];
                $value = $answers[$fieldId] ?? null;
                $formatted = $this->formatFieldValue($field, $value, $fileNames, $regionNames);
                $row[] = $formatted;

                if ($this->reader->typeOf($field) === FieldType::FileUpload) {
                    $links = [];

                    if (is_array($value)) {
                        foreach ($value as $item) {
                            if (! is_scalar($item)) {
                                continue;
                            }

                            $fileId = (string) $item;

                            if (
                                preg_match('/^[1-9][0-9]*$/', $fileId) !== 1
                                || ! isset($fileNames[$fileId])
                                || $fileNames[$fileId] === ''
                            ) {
                                continue;
                            }

                            $links[] = [
                                'id' => (int) $fileId,
                                'name' => $fileNames[$fileId],
                            ];
                        }
                    }

                    if ($links !== []) {
                        $fileLinks[$submission->id][$key] = $links;
                    }
                }

                if (
                    $this->reader->typeOf($field) === FieldType::Currency
                    && is_int($formatted)
                ) {
                    $currencyColumns[] = $metaColumnCount + $fieldIndex;
                }

                $fieldIndex++;
            }

            $sanitizedRow = [];

            foreach ($row as $cell) {
                $sanitizedRow[] = is_string($cell) ? $this->sanitizeString($cell) : $cell;
            }

            $rows[] = $sanitizedRow;

            if ($currencyColumns !== []) {
                $currencyCells[$dataRowNumber] = $currencyColumns;
            }

            $dataRowNumber++;
        }

        return [
            'headings' => $headings,
            'rows' => $rows,
            'currency_cells' => $currencyCells,
            'file_links' => $fileLinks,
            'rows_count' => count($rows),
        ];
    }

    /**
     * @return array{
     *     headings: list<string>,
     *     rows: list<list<int|string>>,
     *     currency_cells: array<int, list<int>>,
     *     file_links: array<int, array<string, list<array{id: int, name: string}>>>,
     *     rows_count: int
     * }
     */
    public function build(SubmissionFilters $filters): array
    {
        if ($filters->formId === null) {
            return [
                'headings' => self::META_HEADERS,
                'rows' => [],
                'currency_cells' => [],
                'file_links' => [],
                'rows_count' => 0,
            ];
        }

        $formId = $filters->formId;

        /** @var Builder<Submission> $query */
        $query = Submission::query()->with(['formVersion', 'creator', 'lastEditor']);
        $filters->apply($query);

        $submissions = $query->orderByDesc('submitted_at')->orderByDesc('id')->get();

        return $this->buildForSubmissions($formId, $submissions);
    }

    /**
     * @param  array{
     *     headings: list<string>,
     *     rows: list<list<int|string>>,
     *     currency_cells: array<int, list<int>>,
     *     rows_count: int
     * }  $data
     */
    public function toXlsx(array $data): string
    {
        $content = Excel::raw(
            new SubmissionExport($data['headings'], $data['rows'], $data['currency_cells'], self::CURRENCY_FORMAT),
            ExcelWriter::XLSX,
        );

        return $content;
    }

    /**
     * @param  array{
     *     headings: list<string>,
     *     rows: list<list<int|string>>,
     *     currency_cells: array<int, list<int>>,
     *     rows_count: int
     * }  $data
     */
    public function toCsv(array $data): string
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new \RuntimeException('Gagal membuat file CSV.');
        }

        fputcsv($stream, $data['headings'], ',', '"', '');

        foreach ($data['rows'] as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        if (! is_string($content)) {
            throw new \RuntimeException('Gagal membuat file CSV.');
        }

        return $content;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<int|string, string>  $fileNames
     * @param  array<string, array<string, string>>  $regionNames
     */
    private function formatFieldValue(array $field, mixed $value, array $fileNames, array $regionNames): int|string
    {
        if ($value === null) {
            return '';
        }

        $type = $this->reader->typeOf($field);

        if ($type === FieldType::FileUpload) {
            return $this->formatFiles($value, $fileNames);
        }

        if ($type === FieldType::Select || $type === FieldType::Radio) {
            return $this->formatOption($field, $value);
        }

        if ($type === FieldType::RegionSelect) {
            return $this->formatRegion($field, $value, $regionNames);
        }

        if ($type === FieldType::Currency || $type === FieldType::Number || $type === FieldType::Stepper) {
            if (is_int($value)) {
                return $value;
            }

            if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
                return (int) trim($value);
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

    private function formatDateTime(?CarbonInterface $value): string
    {
        if ($value === null) {
            return '';
        }

        return $value->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s');
    }

    /**
     * Escape strings that could be interpreted as formulas by Excel/CSV
     * (docs/06-acceptance.md AC-58).
     */
    private function sanitizeString(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $first = $value[0];

        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
