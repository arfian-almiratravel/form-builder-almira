<?php

namespace App\Services\GoogleSheets;

use App\Models\GoogleAccount;

interface GoogleSheetsGateway
{
    public function forAccount(?GoogleAccount $account): GoogleSheetsGateway;

    public function isConfigured(): bool;

    /**
     * @return list<array{sheet_id: int, title: string}>
     */
    public function listSheets(string $spreadsheetId): array;

    /**
     * @return array{spreadsheet_id: string, sheets: list<array{sheet_id: int, title: string}>}
     */
    public function createSpreadsheet(string $title): array;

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

    /**
     * Terapkan rich-text hyperlink pada sel (1-based row/column) sekaligus
     * menulis ulang teks sel. Setiap run dengan `uri` null menghapus format
     * link mulai indeks tersebut.
     *
     * @param  list<array{row: int, column: int, text: string, runs: list<array{start: int, uri: string|null}>}>  $updates
     */
    public function setCellLinks(string $spreadsheetId, int $sheetId, array $updates): void;
}
