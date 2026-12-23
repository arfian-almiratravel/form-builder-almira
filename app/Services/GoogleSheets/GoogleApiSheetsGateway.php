<?php

namespace App\Services\GoogleSheets;

use App\Models\GoogleAccount;
use App\Services\Google\GoogleOAuthService;
use Google\Client;
use Google\Service\Sheets;
use Google\Service\Sheets\AddSheetRequest;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\BatchUpdateValuesRequest;
use Google\Service\Sheets\CellData;
use Google\Service\Sheets\DeleteDimensionRequest;
use Google\Service\Sheets\DimensionRange;
use Google\Service\Sheets\ExtendedValue;
use Google\Service\Sheets\GridRange;
use Google\Service\Sheets\InsertDimensionRequest;
use Google\Service\Sheets\Link;
use Google\Service\Sheets\Request as SheetsRequest;
use Google\Service\Sheets\RowData;
use Google\Service\Sheets\SheetProperties;
use Google\Service\Sheets\Spreadsheet;
use Google\Service\Sheets\SpreadsheetProperties;
use Google\Service\Sheets\TextFormat;
use Google\Service\Sheets\TextFormatRun;
use Google\Service\Sheets\UpdateCellsRequest;
use Google\Service\Sheets\ValueRange;
use Throwable;

final class GoogleApiSheetsGateway implements GoogleSheetsGateway
{
    public function __construct(
        private readonly ?GoogleAccount $account = null,
        private readonly ?GoogleOAuthService $oauth = null,
    ) {}

    public function forAccount(?GoogleAccount $account): GoogleSheetsGateway
    {
        return new self($account, $this->oauth ?? app(GoogleOAuthService::class));
    }

    public function isConfigured(): bool
    {
        if ($this->account !== null) {
            return ($this->account->access_token !== null && $this->account->access_token !== '')
                || $this->account->hasRefreshToken();
        }

        $path = config('services.google_sheets.service_account_path');

        return is_string($path) && $path !== '' && is_file($path) && is_readable($path);
    }

    public function listSheets(string $spreadsheetId): array
    {
        try {
            $spreadsheet = $this->sheets()->spreadsheets->get($spreadsheetId, [
                'fields' => 'sheets.properties(sheetId,title)',
            ]);

            return $this->mapSheets($spreadsheet->getSheets() ?? []);
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Gagal membaca daftar tab Google Sheets.');
        }
    }

    public function createSpreadsheet(string $title): array
    {
        try {
            $properties = new SpreadsheetProperties;
            $properties->setTitle($title);

            $spreadsheet = new Spreadsheet;
            $spreadsheet->setProperties($properties);

            $created = $this->sheets()->spreadsheets->create($spreadsheet, [
                'fields' => 'spreadsheetId,sheets.properties(sheetId,title)',
            ]);

            $spreadsheetId = (string) $created->getSpreadsheetId();

            if ($spreadsheetId === '') {
                throw new GoogleSheetsException('Google Sheets tidak mengembalikan ID spreadsheet baru.');
            }

            return [
                'spreadsheet_id' => $spreadsheetId,
                'sheets' => $this->mapSheets($created->getSheets() ?? []),
            ];
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Gagal membuat spreadsheet baru di Google Sheets.');
        }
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

    public function setCellLinks(string $spreadsheetId, int $sheetId, array $updates): void
    {
        if ($updates === []) {
            return;
        }

        try {
            $requests = [];

            foreach ($updates as $update) {
                $rowData = new RowData;
                $cellData = new CellData;
                $runs = [];

                foreach ($update['runs'] as $run) {
                    $textFormat = new TextFormat;

                    if ($run['uri'] !== null) {
                        $link = new Link;
                        $link->setUri($run['uri']);
                        $textFormat->setLink($link);
                    }

                    $textFormatRun = new TextFormatRun;
                    $textFormatRun->setStartIndex($run['start']);
                    $textFormatRun->setFormat($textFormat);
                    $runs[] = $textFormatRun;
                }

                $cellData->setTextFormatRuns($runs);

                $value = new ExtendedValue;
                $value->setStringValue($update['text']);
                $cellData->setUserEnteredValue($value);

                $rowData->setValues([$cellData]);

                $range = new GridRange;
                $range->setSheetId($sheetId);
                $range->setStartRowIndex($update['row'] - 1);
                $range->setEndRowIndex($update['row']);
                $range->setStartColumnIndex($update['column'] - 1);
                $range->setEndColumnIndex($update['column']);

                $updateCells = new UpdateCellsRequest;
                $updateCells->setRange($range);
                $updateCells->setRows([$rowData]);
                $updateCells->setFields('userEnteredValue,textFormatRuns');

                $request = new SheetsRequest;
                $request->setUpdateCells($updateCells);
                $requests[] = $request;
            }

            $body = new BatchUpdateSpreadsheetRequest;
            $body->setRequests($requests);

            $this->sheets()->spreadsheets->batchUpdate($spreadsheetId, $body);
        } catch (Throwable $exception) {
            throw GoogleSheetsException::fromThrowable($exception, 'Gagal menerapkan link file di Google Sheets.');
        }
    }

    /**
     * @param  array<int, mixed>  $sheets
     * @return list<array{sheet_id: int, title: string}>
     */
    private function mapSheets(array $sheets): array
    {
        $result = [];

        foreach ($sheets as $sheet) {
            if (! is_object($sheet) || ! method_exists($sheet, 'getProperties')) {
                continue;
            }

            $properties = $sheet->getProperties();

            if ($properties === null) {
                continue;
            }

            $result[] = [
                'sheet_id' => (int) $properties->getSheetId(),
                'title' => (string) $properties->getTitle(),
            ];
        }

        return $result;
    }

    private function sheets(): Sheets
    {
        if ($this->account !== null) {
            $oauth = $this->oauth ?? app(GoogleOAuthService::class);
            $accessToken = $oauth->validAccessToken($this->account);

            try {
                $client = new Client;
                $client->setAccessToken($accessToken);
                $client->setApplicationName((string) config('app.name', 'Form Builder Almira'));

                return new Sheets($client);
            } catch (Throwable $exception) {
                throw GoogleSheetsException::fromThrowable($exception, 'Gagal menyiapkan koneksi Google Sheets untuk akun Google.');
            }
        }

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
