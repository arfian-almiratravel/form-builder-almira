<?php

namespace App\Services\GoogleSheets;

use Google\Client;
use Google\Service\Sheets;
use Google\Service\Sheets\AddSheetRequest;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\BatchUpdateValuesRequest;
use Google\Service\Sheets\DeleteDimensionRequest;
use Google\Service\Sheets\DimensionRange;
use Google\Service\Sheets\InsertDimensionRequest;
use Google\Service\Sheets\Request as SheetsRequest;
use Google\Service\Sheets\SheetProperties;
use Google\Service\Sheets\ValueRange;
use Throwable;

final class GoogleApiSheetsGateway implements GoogleSheetsGateway
{
    public function isConfigured(): bool
    {
        $path = config('services.google_sheets.service_account_path');

        return is_string($path) && $path !== '' && is_file($path) && is_readable($path);
    }

    public function getSheetId(string $spreadsheetId, string $sheetName): ?int
    {
        try {
            $spreadsheet = $this->sheets()->spreadsheets->get($spreadsheetId, [
                'fields' => 'sheets.properties(sheetId,title)',
            ]);

            foreach ($spreadsheet->getSheets() ?? [] as $sheet) {
                $properties = $sheet->getProperties();

                if ($properties !== null && $properties->getTitle() === $sheetName) {
                    return (int) $properties->getSheetId();
                }
            }

            return null;
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Gagal membaca spreadsheet Google Sheets.');
        }
    }

    public function createSheet(string $spreadsheetId, string $sheetName): int
    {
        try {
            $properties = new SheetProperties;
            $properties->setTitle($sheetName);

            $addSheet = new AddSheetRequest;
            $addSheet->setProperties($properties);

            $request = new SheetsRequest;
            $request->setAddSheet($addSheet);

            $body = new BatchUpdateSpreadsheetRequest;
            $body->setRequests([$request]);

            $response = $this->sheets()->spreadsheets->batchUpdate($spreadsheetId, $body);
            $replies = $response->getReplies();
            $reply = is_array($replies) ? ($replies[0] ?? null) : null;
            $added = $reply?->getAddSheet();
            $sheetId = $added?->getProperties()?->getSheetId();

            if (! is_int($sheetId)) {
                throw new GoogleSheetsException('Google Sheets tidak mengembalikan ID tab baru.');
            }

            return $sheetId;
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Gagal membuat tab baru di Google Sheets.');
        }
    }

    public function getValues(string $spreadsheetId, string $range): array
    {
        try {
            $response = $this->sheets()->spreadsheets_values->get($spreadsheetId, $range);
            $values = $response->getValues();

            if (! is_array($values)) {
                return [];
            }

            return array_values(array_map(
                static fn (mixed $row): array => is_array($row) ? array_values($row) : [],
                $values,
            ));
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Gagal membaca data dari Google Sheets.');
        }
    }

    public function batchUpdateValues(string $spreadsheetId, array $valueRanges): void
    {
        if ($valueRanges === []) {
            return;
        }

        try {
            $data = [];

            foreach ($valueRanges as $valueRange) {
                $range = new ValueRange;
                $range->setRange($valueRange['range']);
                $range->setValues($valueRange['values']);
                $data[] = $range;
            }

            $body = new BatchUpdateValuesRequest;
            $body->setValueInputOption('RAW');
            $body->setData($data);

            $this->sheets()->spreadsheets_values->batchUpdate($spreadsheetId, $body);
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Gagal menulis data ke Google Sheets.');
        }
    }

    public function insertColumns(string $spreadsheetId, int $sheetId, int $startIndex, int $count): void
    {
        if ($count <= 0) {
            return;
        }

        try {
            $range = new DimensionRange;
            $range->setSheetId($sheetId);
            $range->setDimension('COLUMNS');
            $range->setStartIndex($startIndex);
            $range->setEndIndex($startIndex + $count);

            $insert = new InsertDimensionRequest;
            $insert->setRange($range);
            $insert->setInheritFromBefore($startIndex > 0);

            $request = new SheetsRequest;
            $request->setInsertDimension($insert);

            $body = new BatchUpdateSpreadsheetRequest;
            $body->setRequests([$request]);

            $this->sheets()->spreadsheets->batchUpdate($spreadsheetId, $body);
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Gagal menambahkan kolom baru di Google Sheets.');
        }
    }

    public function deleteRows(string $spreadsheetId, int $sheetId, array $rowIndexes): void
    {
        $indexes = array_values(array_unique(array_filter(
            $rowIndexes,
            static fn (int $index): bool => $index >= 0,
        )));

        if ($indexes === []) {
            return;
        }

        rsort($indexes);

        try {
            $requests = [];

            foreach ($indexes as $index) {
                $range = new DimensionRange;
                $range->setSheetId($sheetId);
                $range->setDimension('ROWS');
                $range->setStartIndex($index);
                $range->setEndIndex($index + 1);

                $delete = new DeleteDimensionRequest;
                $delete->setRange($range);

                $request = new SheetsRequest;
                $request->setDeleteDimension($delete);
                $requests[] = $request;
            }

            $body = new BatchUpdateSpreadsheetRequest;
            $body->setRequests($requests);

            $this->sheets()->spreadsheets->batchUpdate($spreadsheetId, $body);
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Gagal menghapus baris di Google Sheets.');
        }
    }

    private function sheets(): Sheets
    {
        $path = config('services.google_sheets.service_account_path');

        if (! is_string($path) || $path === '' || ! is_file($path) || ! is_readable($path)) {
            throw new GoogleSheetsException('Kredensial Google Service Account belum dikonfigurasi di server.');
        }

        try {
            $client = new Client;
            $client->setAuthConfig($path);
            $client->addScope(Sheets::SPREADSHEETS);
            $client->setApplicationName((string) config('app.name', 'Form Builder Almira'));

            return new Sheets($client);
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Kredensial Google Service Account tidak dapat dibaca.');
        }
    }
}
