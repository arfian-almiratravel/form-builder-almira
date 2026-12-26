<?php

namespace App\Services\SubmissionImport;

use App\Models\SubmissionImport;
use Generator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Parser file CSV/XLSX form builder lama.
 *
 * Mendukung dua format sumber:
 * - columns: baris header = nama kolom/field.
 * - pairs: metadata di awal + pasangan kolom "Nama n"/"Nilai n" (termasuk
 *   pasangan tambahan yang jumlahnya melebihi header).
 */
final class ImportFileParser
{
    private const DELIMITERS = [',', ';', "\t", '|'];

    private const PAIR_LABEL_HEADER = '/^(?:nama|name)(?:\s*ke)?\s*\d*$/iu';

    private const PAIR_VALUE_HEADER = '/^(?:nilai|value)(?:\s*ke)?\s*\d*$/iu';

    private const PREVIEW_ROW_LIMIT = 5;

    private const XLSX_CHUNK_ROWS = 200;

    /**
     * @return array{
     *     source_mode: string,
     *     headers: list<string>,
     *     source_keys: list<array{key: string, label: string, kind: string}>,
     *     preview_rows: list<array{row_number: int, values: array<string, string>}>,
     *     total_rows: int
     * }
     */
    public function inspect(string $absolutePath, string $extension): array
    {
        $header = [];
        $analysis = null;
        $sourceKeys = [];
        $pairLabels = [];
        $rawPreview = [];
        $totalRows = 0;

        foreach ($this->records($absolutePath, $extension) as $record) {
            if ($record['type'] === 'header') {
                $header = $record['cells'];
                $analysis = $this->analyzeHeader($header);

                if ($analysis['mode'] === SubmissionImport::SOURCE_COLUMNS) {
                    foreach ($header as $index => $label) {
                        $sourceKeys[] = [
                            'key' => 'col:'.$index,
                            'label' => $label !== '' ? $label : 'Kolom '.($index + 1),
                            'kind' => 'column',
                        ];
                    }
                } else {
                    for ($index = 0; $index < $analysis['pair_start']; $index++) {
                        $label = $header[$index] ?? '';

                        $sourceKeys[] = [
                            'key' => 'col:'.$index,
                            'label' => $label !== '' ? $label : 'Kolom '.($index + 1),
                            'kind' => 'metadata',
                        ];
                    }
                }

                continue;
            }

            if ($analysis === null) {
                throw new ImportFileException('Baris header tidak ditemukan.');
            }

            $totalRows++;
            $parsed = $this->buildRowValues($analysis, $header, $record['cells']);

            if ($analysis['mode'] === SubmissionImport::SOURCE_PAIRS) {
                $cellCount = count($record['cells']);

                for ($index = $analysis['pair_start']; $index + 1 < $cellCount; $index += 2) {
                    $label = ImportText::displayLabel($this->cellAt($record['cells'], $index));

                    if ($label === '') {
                        continue;
                    }

                    $key = 'pair:'.ImportText::labelKey($label);

                    if (! array_key_exists($key, $pairLabels)) {
                        $pairLabels[$key] = $label;
                    }
                }
            }

            if ($totalRows <= self::PREVIEW_ROW_LIMIT) {
                $rawPreview[] = [
                    'row_number' => $record['row_number'],
                    'values' => $parsed['values'],
                ];
            }
        }

        if ($analysis === null) {
            throw new ImportFileException('File kosong atau tidak memiliki baris header.');
        }

        if ($analysis['mode'] === SubmissionImport::SOURCE_PAIRS) {
            if ($pairLabels === []) {
                throw new ImportFileException('Tidak menemukan pasangan Nama/Nilai pada file.');
            }

            foreach ($pairLabels as $key => $label) {
                $sourceKeys[] = [
                    'key' => $key,
                    'label' => $label,
                    'kind' => 'pair',
                ];
            }
        }

        if ($totalRows === 0) {
            throw new ImportFileException('File tidak memiliki baris data.');
        }

        $previewRows = [];

        foreach ($rawPreview as $row) {
            $values = [];

            foreach ($sourceKeys as $source) {
                $rawValue = $row['values'][$source['key']] ?? '';
                $values[$source['key']] = ImportText::trimValue($rawValue);
            }

            $previewRows[] = [
                'row_number' => $row['row_number'],
                'values' => $values,
            ];
        }

        return [
            'source_mode' => $analysis['mode'],
            'headers' => $header,
            'source_keys' => $sourceKeys,
            'preview_rows' => $previewRows,
            'total_rows' => $totalRows,
        ];
    }

    /**
     * Stream baris data beserta nilai per source key dan payload hash fallback.
     *
     * @return Generator<int, array{
     *     row_number: int,
     *     values: array<string, string>,
     *     hash_values: array<string, mixed>
     * }>
     */
    public function rows(string $absolutePath, string $extension): Generator
    {
        $header = [];
        $analysis = null;

        foreach ($this->records($absolutePath, $extension) as $record) {
            if ($record['type'] === 'header') {
                $header = $record['cells'];
                $analysis = $this->analyzeHeader($header);

                continue;
            }

            if ($analysis === null) {
                throw new ImportFileException('Baris header tidak ditemukan.');
            }

            $parsed = $this->buildRowValues($analysis, $header, $record['cells']);

            yield [
                'row_number' => $record['row_number'],
                'values' => $parsed['values'],
                'hash_values' => $parsed['hash_values'],
            ];
        }

        if ($analysis === null) {
            throw new ImportFileException('File kosong atau tidak memiliki baris header.');
        }
    }

    /**
     * @param  list<string>  $header
     * @return array{mode: string, pair_start: int}
     */
    private function analyzeHeader(array $header): array
    {
        $pairStart = null;

        for ($index = 0; $index + 1 < count($header); $index++) {
            $labelHeader = ImportText::displayLabel($header[$index]);
            $valueHeader = ImportText::displayLabel($header[$index + 1]);

            if (
                preg_match(self::PAIR_LABEL_HEADER, $labelHeader) === 1
                && preg_match(self::PAIR_VALUE_HEADER, $valueHeader) === 1
            ) {
                $pairStart = $index;
                break;
            }
        }

        if ($pairStart !== null) {
            return [
                'mode' => SubmissionImport::SOURCE_PAIRS,
                'pair_start' => $pairStart,
            ];
        }

        return [
            'mode' => SubmissionImport::SOURCE_COLUMNS,
            'pair_start' => count($header),
        ];
    }

    /**
     * @param  array{mode: string, pair_start: int}  $analysis
     * @param  list<string>  $header
     * @param  list<string>  $cells
     * @return array{values: array<string, string>, hash_values: array<string, mixed>}
     */
    private function buildRowValues(array $analysis, array $header, array $cells): array
    {
        $values = [];

        if ($analysis['mode'] === SubmissionImport::SOURCE_COLUMNS) {
            $hashValues = [];

            foreach ($header as $index => $label) {
                $key = 'col:'.$index;
                $raw = $this->cellAt($cells, $index);
                $values[$key] = $raw;
                $hashValues[$key] = ImportText::trimValue($raw);
            }

            return [
                'values' => $values,
                'hash_values' => $hashValues,
            ];
        }

        $waktuValue = '';

        for ($index = 0; $index < $analysis['pair_start']; $index++) {
            $key = 'col:'.$index;
            $raw = $this->cellAt($cells, $index);
            $values[$key] = $raw;

            if (ImportText::labelKey($header[$index] ?? '') === 'waktu') {
                $waktuValue = ImportText::trimValue($raw);
            }
        }

        $cellCount = count($cells);

        for ($index = $analysis['pair_start']; $index + 1 < $cellCount; $index += 2) {
            $label = ImportText::displayLabel($this->cellAt($cells, $index));

            if ($label === '') {
                continue;
            }

            $key = 'pair:'.ImportText::labelKey($label);
            $raw = $this->cellAt($cells, $index + 1);

            if (! array_key_exists($key, $values) || (ImportText::trimValue($values[$key]) === '' && ImportText::trimValue($raw) !== '')) {
                $values[$key] = $raw;
            }
        }

        $pairs = [];

        foreach ($values as $key => $raw) {
            if (Str::startsWith($key, 'pair:')) {
                $pairs[substr($key, 5)] = ImportText::trimValue($raw);
            }
        }

        ksort($pairs);

        return [
            'values' => $values,
            'hash_values' => [
                'waktu' => $waktuValue,
                'pairs' => $pairs,
            ],
        ];
    }

    /**
     * @return Generator<int, array{
     *     type: 'header'|'row',
     *     row_number: int,
     *     cells: list<string>
     * }>
     */
    private function records(string $absolutePath, string $extension): Generator
    {
        if (strtolower($extension) === 'xlsx') {
            yield from $this->xlsxRecords($absolutePath);

            return;
        }

        yield from $this->csvRecords($absolutePath);
    }

    /**
     * @return Generator<int, array{
     *     type: 'header'|'row',
     *     row_number: int,
     *     cells: list<string>
     * }>
     */
    private function csvRecords(string $absolutePath): Generator
    {
        $handle = @fopen($absolutePath, 'rb');

        if ($handle === false) {
            throw new ImportFileException('File import tidak dapat dibaca.');
        }

        try {
            $firstLine = fgets($handle);

            if ($firstLine === false) {
                throw new ImportFileException('File kosong atau tidak memiliki baris header.');
            }

            $bomLength = str_starts_with($firstLine, "\xEF\xBB\xBF") ? 3 : 0;

            if ($bomLength === 3) {
                $firstLine = substr($firstLine, 3);
            }

            $recordNumber = 0;
            $delimiter = ',';
            $firstTrimmed = rtrim($firstLine, "\r\n");

            if (preg_match('/^sep=([,;|\t])$/i', $firstTrimmed, $matches) === 1) {
                $delimiter = $matches[1];
                $recordNumber = 1;
            } else {
                $delimiter = $this->detectDelimiter($firstLine);

                if (fseek($handle, $bomLength) !== 0) {
                    throw new ImportFileException('File import tidak dapat dibaca.');
                }
            }

            $headerFound = false;

            while (($fields = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                $recordNumber++;
                $cells = [];

                foreach ($fields as $field) {
                    $cells[] = $this->ensureUtf8($field === null ? '' : (string) $field);
                }

                if ($this->isRowEmpty($cells)) {
                    continue;
                }

                if (! $headerFound) {
                    $headerFound = true;
                    $normalizedHeader = $this->normalizeHeader($cells);

                    if ($normalizedHeader === []) {
                        throw new ImportFileException('Baris header tidak ditemukan.');
                    }

                    yield [
                        'type' => 'header',
                        'row_number' => $recordNumber,
                        'cells' => $normalizedHeader,
                    ];

                    continue;
                }

                yield [
                    'type' => 'row',
                    'row_number' => $recordNumber,
                    'cells' => $cells,
                ];
            }

            if (! $headerFound) {
                throw new ImportFileException('File kosong atau tidak memiliki baris header.');
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return Generator<int, array{
     *     type: 'header'|'row',
     *     row_number: int,
     *     cells: list<string>
     * }>
     */
    private function xlsxRecords(string $absolutePath): Generator
    {
        try {
            $reader = IOFactory::createReaderForFile($absolutePath);
            $spreadsheet = $reader->load($absolutePath);
        } catch (Throwable $exception) {
            throw new ImportFileException('File XLSX tidak dapat dibaca.', 0, $exception);
        }

        try {
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestDataRow();
            $highestColumn = $sheet->getHighestDataColumn();
            $highestColumnIndex = max(1, Coordinate::columnIndexFromString($highestColumn));
            $lastColumnLetter = Coordinate::stringFromColumnIndex($highestColumnIndex);
            $headerFound = false;

            for ($startRow = 1; $startRow <= $highestRow; $startRow += self::XLSX_CHUNK_ROWS) {
                $endRow = min($highestRow, $startRow + self::XLSX_CHUNK_ROWS - 1);
                $range = 'A'.$startRow.':'.$lastColumnLetter.$endRow;
                $rows = $sheet->rangeToArray($range, null, true, true, false);

                foreach ($rows as $offset => $rowCells) {
                    $rowNumber = $startRow + (int) $offset;
                    $cells = [];

                    foreach ($rowCells as $cell) {
                        $cells[] = $this->cellToString($cell);
                    }

                    if ($this->isRowEmpty($cells)) {
                        continue;
                    }

                    if (! $headerFound) {
                        $headerFound = true;
                        $normalizedHeader = $this->normalizeHeader($cells);

                        if ($normalizedHeader === []) {
                            throw new ImportFileException('Baris header tidak ditemukan.');
                        }

                        yield [
                            'type' => 'header',
                            'row_number' => $rowNumber,
                            'cells' => $normalizedHeader,
                        ];

                        continue;
                    }

                    yield [
                        'type' => 'row',
                        'row_number' => $rowNumber,
                        'cells' => $cells,
                    ];
                }
            }

            if (! $headerFound) {
                throw new ImportFileException('File kosong atau tidak memiliki baris header.');
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @param  list<string>  $cells
     * @return list<string>
     */
    private function normalizeHeader(array $cells): array
    {
        $header = [];

        foreach ($cells as $cell) {
            $header[] = ImportText::displayLabel($cell);
        }

        while ($header !== [] && $header[count($header) - 1] === '') {
            array_pop($header);
        }

        return $header;
    }

    private function detectDelimiter(string $line): string
    {
        $best = ',';
        $bestCount = 0;

        foreach (self::DELIMITERS as $delimiter) {
            $count = $this->countDelimiterOutsideQuotes($line, $delimiter);

            if ($count > $bestCount) {
                $bestCount = $count;
                $best = $delimiter;
            }
        }

        return $best;
    }

    private function countDelimiterOutsideQuotes(string $line, string $delimiter): int
    {
        $count = 0;
        $inQuotes = false;
        $length = strlen($line);

        for ($index = 0; $index < $length; $index++) {
            $character = $line[$index];

            if ($character === '"') {
                if ($inQuotes && $index + 1 < $length && $line[$index + 1] === '"') {
                    $index++;

                    continue;
                }

                $inQuotes = ! $inQuotes;

                continue;
            }

            if (! $inQuotes && $character === $delimiter) {
                $count++;
            }
        }

        return $count;
    }

    private function ensureUtf8(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            throw new ImportFileException('Encoding file tidak didukung. Gunakan CSV UTF-8 atau XLSX.');
        }

        if (str_starts_with($value, "\xEF\xBB\xBF")) {
            return substr($value, 3);
        }

        return $value;
    }

    private function cellToString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_bool($value)) {
            return $value ? '1' : '';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            if (! is_finite($value)) {
                return '';
            }

            if (floor($value) === $value && abs($value) < 1.0e15) {
                return number_format($value, 0, '.', '');
            }

            return rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
        }

        if (is_string($value)) {
            $string = $this->ensureUtf8($value);

            return str_starts_with($string, "\xEF\xBB\xBF") ? substr($string, 3) : $string;
        }

        return '';
    }

    /**
     * @param  list<string>  $cells
     */
    private function isRowEmpty(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (preg_match('/^[\s\x{00A0}\x{202F}]*$/u', $cell) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $cells
     */
    private function cellAt(array $cells, int $index): string
    {
        return $cells[$index] ?? '';
    }
}
