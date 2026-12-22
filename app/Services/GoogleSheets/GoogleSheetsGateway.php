<?php

namespace App\Services\GoogleSheets;

interface GoogleSheetsGateway
{
    public function isConfigured(): bool;

    public function getSheetId(string $spreadsheetId, string $sheetName): ?int;

    public function createSheet(string $spreadsheetId, string $sheetName): int;

    /**
     * @return list<list<mixed>>
     */
    public function getValues(string $spreadsheetId, string $range): array;

    /**
     * @param  list<array{range: string, values: list<list<int|float|string|null>>}>  $valueRanges
     */
    public function batchUpdateValues(string $spreadsheetId, array $valueRanges): void;

    public function insertColumns(string $spreadsheetId, int $sheetId, int $startIndex, int $count): void;

    /**
     * @param  list<int>  $rowIndexes  0-based row indexes
     */
    public function deleteRows(string $spreadsheetId, int $sheetId, array $rowIndexes): void;
}
