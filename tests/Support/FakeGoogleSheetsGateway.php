<?php

namespace Tests\Support;

use App\Models\GoogleAccount;
use App\Services\GoogleSheets\GoogleSheetsException;
use App\Services\GoogleSheets\GoogleSheetsGateway;

final class FakeGoogleSheetsGateway implements GoogleSheetsGateway
{
    public bool $configured = true;

    public ?GoogleSheetsException $exception = null;

    public ?int $lastAccountId = null;

    /**
     * @var array<string, array<string, array{sheet_id: int, rows: list<list<mixed>>}>>
     */
    public array $spreadsheets = [];

    /**
     * @var list<array{method: string, args: array<int, mixed>}>
     */
    public array $calls = [];

    /**
     * @var list<array{spreadsheet_id: string, sheet_id: int, row: int, column: int, text: string, runs: list<array{start: int, uri: string|null}>}>
     */
    public array $cellLinks = [];

    private int $nextSheetId = 100;

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function forAccount(?GoogleAccount $account): GoogleSheetsGateway
    {
        $this->lastAccountId = $account?->id;

        return $this;
    }

    public function listSheets(string $spreadsheetId): array
    {
        $this->guard();
        $this->calls[] = ['method' => 'listSheets', 'args' => [$spreadsheetId]];

        if (! isset($this->spreadsheets[$spreadsheetId])) {
            throw new GoogleSheetsException('Spreadsheet tidak ditemukan. Periksa link/ID spreadsheet.');
        }

        $result = [];

        foreach ($this->spreadsheets[$spreadsheetId] as $sheetName => $sheet) {
            $result[] = ['sheet_id' => $sheet['sheet_id'], 'title' => $sheetName];
        }

        return $result;
    }

    public function createSpreadsheet(string $title): array
    {
        $this->guard();
        $this->calls[] = ['method' => 'createSpreadsheet', 'args' => [$title]];

        $index = count($this->spreadsheets) + 1;
        $spreadsheetId = '1FakeCreatedSpreadsheet'.str_pad((string) $index, 8, '0', STR_PAD_LEFT);
        $this->seedSpreadsheet($spreadsheetId);
        $sheetId = $this->seedSheet($spreadsheetId, 'Sheet1');

        return [
            'spreadsheet_id' => $spreadsheetId,
            'sheets' => [['sheet_id' => $sheetId, 'title' => 'Sheet1']],
        ];
    }

    public function seedSpreadsheet(string $spreadsheetId): void
    {
        $this->spreadsheets[$spreadsheetId] ??= [];
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    public function seedSheet(string $spreadsheetId, string $sheetName, array $rows = [], ?int $sheetId = null): int
    {
        $this->seedSpreadsheet($spreadsheetId);
        $id = $sheetId ?? $this->nextSheetId++;
        $this->spreadsheets[$spreadsheetId][$sheetName] = [
            'sheet_id' => $id,
            'rows' => array_map(static fn (array $row): array => array_values($row), $rows),
        ];

        return $id;
    }

    /**
     * @return list<list<mixed>>
     */
    public function sheetRows(string $spreadsheetId, string $sheetName): array
    {
        return $this->spreadsheets[$spreadsheetId][$sheetName]['rows'] ?? [];
    }

    public function getSheetId(string $spreadsheetId, string $sheetName): ?int
    {
        $this->guard();
        $this->calls[] = ['method' => 'getSheetId', 'args' => [$spreadsheetId, $sheetName]];

        if (! isset($this->spreadsheets[$spreadsheetId])) {
            throw new GoogleSheetsException('Spreadsheet tidak ditemukan. Periksa link/ID spreadsheet.');
        }

        return $this->spreadsheets[$spreadsheetId][$sheetName]['sheet_id'] ?? null;
    }

    public function createSheet(string $spreadsheetId, string $sheetName): int
    {
        $this->guard();
        $this->calls[] = ['method' => 'createSheet', 'args' => [$spreadsheetId, $sheetName]];

        if (! isset($this->spreadsheets[$spreadsheetId])) {
            throw new GoogleSheetsException('Spreadsheet tidak ditemukan. Periksa link/ID spreadsheet.');
        }

        return $this->seedSheet($spreadsheetId, $sheetName);
    }

    public function getValues(string $spreadsheetId, string $range): array
    {
        $this->guard();
        $this->calls[] = ['method' => 'getValues', 'args' => [$spreadsheetId, $range]];

        [$sheetName, $a1] = $this->parseFullRange($range);
        $rows = $this->spreadsheets[$spreadsheetId][$sheetName]['rows'] ?? null;

        if ($rows === null) {
            throw new GoogleSheetsException('Tab tidak ditemukan.');
        }

        [$startCol, $endCol, $startRow, $endRow] = $this->parseA1($a1);
        $maxRow = $endRow ?? count($rows);
        $maxRow = min($maxRow, count($rows));
        $result = [];

        for ($rowIndex = max(0, $startRow - 1); $rowIndex < $maxRow; $rowIndex++) {
            $row = $rows[$rowIndex] ?? [];
            $maxCol = $endCol ?? max(count($row), 0);
            $slice = [];

            for ($colIndex = $startCol; $colIndex < $maxCol; $colIndex++) {
                $slice[] = $row[$colIndex] ?? '';
            }

            $result[] = $slice;
        }

        return $this->trimTrailingBlankRows($result);
    }

    public function batchUpdateValues(string $spreadsheetId, array $valueRanges): void
    {
        $this->guard();
        $this->calls[] = ['method' => 'batchUpdateValues', 'args' => [$spreadsheetId, $valueRanges]];

        if (! isset($this->spreadsheets[$spreadsheetId])) {
            throw new GoogleSheetsException('Spreadsheet tidak ditemukan. Periksa link/ID spreadsheet.');
        }

        foreach ($valueRanges as $valueRange) {
            [$sheetName, $a1] = $this->parseFullRange($valueRange['range']);

            if (! isset($this->spreadsheets[$spreadsheetId][$sheetName])) {
                throw new GoogleSheetsException('Tab tidak ditemukan.');
            }

            [$startCol, , $startRow] = $this->parseA1($a1);
            $sheet = &$this->spreadsheets[$spreadsheetId][$sheetName];

            foreach ($valueRange['values'] as $rowOffset => $values) {
                $rowIndex = $startRow - 1 + $rowOffset;

                while (count($sheet['rows']) <= $rowIndex) {
                    $sheet['rows'][] = [];
                }

                foreach (array_values($values) as $colOffset => $value) {
                    $colIndex = $startCol + $colOffset;

                    while (count($sheet['rows'][$rowIndex]) <= $colIndex) {
                        $sheet['rows'][$rowIndex][] = '';
                    }

                    $sheet['rows'][$rowIndex][$colIndex] = $value;
                }
            }

            unset($sheet);
        }
    }

    public function insertColumns(string $spreadsheetId, int $sheetId, int $startIndex, int $count): void
    {
        $this->guard();
        $this->calls[] = ['method' => 'insertColumns', 'args' => [$spreadsheetId, $sheetId, $startIndex, $count]];

        $sheetName = $this->sheetNameById($spreadsheetId, $sheetId);
        $sheet = &$this->spreadsheets[$spreadsheetId][$sheetName];

        foreach ($sheet['rows'] as &$row) {
            $row = array_values($row);
            $padding = max(0, $startIndex - count($row));

            if ($padding > 0) {
                $row = array_merge($row, array_fill(0, $padding, ''));
            }

            array_splice($row, $startIndex, 0, array_fill(0, $count, ''));
        }
        unset($row, $sheet);
    }

    public function deleteRows(string $spreadsheetId, int $sheetId, array $rowIndexes): void
    {
        $this->guard();
        $this->calls[] = ['method' => 'deleteRows', 'args' => [$spreadsheetId, $sheetId, $rowIndexes]];

        $sheetName = $this->sheetNameById($spreadsheetId, $sheetId);
        $sheet = &$this->spreadsheets[$spreadsheetId][$sheetName];
        $indexes = array_values(array_unique($rowIndexes));
        rsort($indexes);

        foreach ($indexes as $index) {
            if ($index >= 0 && $index < count($sheet['rows'])) {
                array_splice($sheet['rows'], $index, 1);
            }
        }

        unset($sheet);
    }

    public function setCellLinks(string $spreadsheetId, int $sheetId, array $updates): void
    {
        $this->guard();
        $this->calls[] = ['method' => 'setCellLinks', 'args' => [$spreadsheetId, $sheetId, $updates]];
        $this->sheetNameById($spreadsheetId, $sheetId);

        foreach ($updates as $update) {
            $this->cellLinks[] = [
                'spreadsheet_id' => $spreadsheetId,
                'sheet_id' => $sheetId,
                'row' => $update['row'],
                'column' => $update['column'],
                'text' => $update['text'],
                'runs' => $update['runs'],
            ];
        }
    }

    private function guard(): void
    {
        if ($this->exception !== null) {
            throw $this->exception;
        }
    }

    private function sheetNameById(string $spreadsheetId, int $sheetId): string
    {
        foreach ($this->spreadsheets[$spreadsheetId] ?? [] as $sheetName => $sheet) {
            if ($sheet['sheet_id'] === $sheetId) {
                return $sheetName;
            }
        }

        throw new GoogleSheetsException('Tab tidak ditemukan.');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function parseFullRange(string $range): array
    {
        if (preg_match("/^'((?:[^']|'')+)'!(.+)$/", $range, $matches) !== 1) {
            throw new \RuntimeException('Invalid A1 range: '.$range);
        }

        return [str_replace("''", "'", $matches[1]), $matches[2]];
    }

    /**
     * @return array{0: int, 1: int|null, 2: int, 3: int|null}
     */
    private function parseA1(string $a1): array
    {
        if (preg_match('/^([A-Z]+)(\d+)?(?::([A-Z]+)(\d+)?)?$/', $a1, $matches) !== 1) {
            throw new \RuntimeException('Invalid A1: '.$a1);
        }

        $startCol = $this->columnIndex($matches[1]) - 1;
        $endCol = isset($matches[3]) && $matches[3] !== '' ? $this->columnIndex($matches[3]) : null;
        $startRow = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : 1;
        $endRow = isset($matches[4]) && $matches[4] !== '' ? (int) $matches[4] : null;

        return [$startCol, $endCol, $startRow, $endRow];
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index;
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @return list<list<mixed>>
     */
    private function trimTrailingBlankRows(array $rows): array
    {
        while ($rows !== []) {
            $last = $rows[count($rows) - 1];
            $nonBlank = false;

            foreach ($last as $cell) {
                if ($cell !== '' && $cell !== null) {
                    $nonBlank = true;
                    break;
                }
            }

            if ($nonBlank) {
                break;
            }

            array_pop($rows);
        }

        if ($rows === []) {
            return [];
        }

        $lastIndex = count($rows) - 1;
        $last = $rows[$lastIndex];

        while ($last !== [] && ($last[count($last) - 1] === '' || $last[count($last) - 1] === null)) {
            array_pop($last);
        }

        $rows[$lastIndex] = $last;

        return $rows;
    }
}
