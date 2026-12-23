<?php

namespace App\Services;

use App\Jobs\SyncFormSheetChunkJob;
use App\Mail\FormSheetSyncFailedMail;
use App\Models\Form;
use App\Models\FormSheetIntegration;
use App\Models\FormSheetSyncLog;
use App\Models\GoogleAccount;
use App\Models\Submission;
use App\Services\GoogleSheets\GoogleSheetsException;
use App\Services\GoogleSheets\GoogleSheetsGateway;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class GoogleSheetSyncService
{
    public const CHUNK_SIZE = 50;

    private const META_COUNT = 7;

    public function __construct(
        private readonly SubmissionExporter $exporter,
        private readonly GoogleSheetsGateway $gateway,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function gatewayConfigured(): bool
    {
        return $this->gateway->isConfigured();
    }

    /**
     * Normalisasi input link/ID spreadsheet menjadi ID saja.
     */
    public static function normalizeSpreadsheetId(string $input): ?string
    {
        $trimmed = trim($input);

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('~/spreadsheets/d/([a-zA-Z0-9_-]+)~', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        if (preg_match('/^[a-zA-Z0-9_-]{20,}$/', $trimmed) === 1) {
            return $trimmed;
        }

        return null;
    }

    /**
     * @return array{ok: true, spreadsheet_id: string, sheet_name: string, sheet_id: int, message: string}
     */
    public function testConnection(
        string $spreadsheetId,
        string $sheetName,
        ?Form $form = null,
        ?GoogleAccount $account = null,
    ): array {
        $normalizedId = self::normalizeSpreadsheetId($spreadsheetId);

        if ($normalizedId === null) {
            throw new GoogleSheetsException('Link atau ID spreadsheet tidak valid.');
        }

        $sheetName = trim($sheetName);

        if ($sheetName === '') {
            throw new GoogleSheetsException('Nama tab wajib diisi.');
        }

        $gateway = $this->gateway->forAccount($account);
        [$sheetId, $created] = $this->resolveSheetId($gateway, $normalizedId, $sheetName);

        $message = $created
            ? "Koneksi berhasil. Tab \"{$sheetName}\" dibuat di spreadsheet."
            : "Koneksi berhasil ke tab \"{$sheetName}\".";

        if ($form !== null) {
            $model = $this->exporter->columnsForForm($form->id);
            $headerRow = $this->readHeaderRow($gateway, $normalizedId, $sheetName);

            if ($this->allBlank($headerRow)) {
                $lastCol = $this->columnLetter(count($model['headings']));
                $this->writeRange(
                    $gateway,
                    $normalizedId,
                    $sheetName,
                    'A1:'.$lastCol.'1',
                    [$model['headings']],
                );
                $message = $created
                    ? "Koneksi berhasil. Tab \"{$sheetName}\" dibuat dan header kolom disiapkan."
                    : "Koneksi berhasil. Header kolom pada tab \"{$sheetName}\" disiapkan.";
            } else {
                $headerMap = $this->buildHeaderMap($headerRow);

                if (! isset($headerMap['submission_id'])) {
                    throw new GoogleSheetsException(
                        "Tab \"{$sheetName}\" sudah berisi data tetapi kolom submission_id tidak ditemukan. Gunakan tab kosong atau pertahankan kolom submission_id.",
                    );
                }

                // Pastikan akun punya izin tulis (Editor), bukan hanya baca.
                $this->writeRange(
                    $gateway,
                    $normalizedId,
                    $sheetName,
                    $this->columnLetter($headerMap['submission_id']).'1',
                    [['submission_id']],
                );
                $message = "Koneksi dan izin tulis ke tab \"{$sheetName}\" berhasil.";
            }
        }

        return [
            'ok' => true,
            'spreadsheet_id' => $normalizedId,
            'sheet_name' => $sheetName,
            'sheet_id' => $sheetId,
            'message' => $message,
        ];
    }

    /**
     * Sinkronkan header/kolom aplikasi berdasarkan nama header. Kolom yang
     * dipindah tetap dikenali; kolom field baru ditambahkan di ujung kanan
     * tanpa menggeser kolom manual yang sudah ada.
     */
    public function syncHeader(Form $form, FormSheetIntegration $integration): FormSheetIntegration
    {
        $spreadsheetId = $integration->spreadsheet_id;
        $sheetName = $integration->sheet_name;
        $gateway = $this->gatewayForIntegration($integration);
        [$sheetId] = $this->resolveSheetId($gateway, $spreadsheetId, $sheetName);

        $model = $this->exporter->columnsForForm($form->id);
        $desiredHeadings = $model['headings'];
        $desiredFields = $model['fields'];
        $headerRow = $this->readHeaderRow($gateway, $spreadsheetId, $sheetName);
        $storedFields = $this->normalizeFieldColumns($integration->field_columns);

        if ($this->allBlank($headerRow)) {
            $lastCol = $this->columnLetter(count($desiredHeadings));
            $this->writeRange(
                $gateway,
                $spreadsheetId,
                $sheetName,
                'A1:'.$lastCol.'1',
                [$desiredHeadings],
            );
            $storedFields = $desiredFields;
            $headerMap = $this->buildHeaderMap($desiredHeadings);
        } else {
            $headerMap = $this->buildHeaderMap($headerRow);

            if (! isset($headerMap['submission_id'])) {
                throw new GoogleSheetsException(
                    "Tab \"{$sheetName}\" tidak memiliki kolom submission_id. Kolom submission_id wajib ada sebagai kunci baris; kolom lain bebas dipindah atau dihapus.",
                );
            }

            if ($storedFields === null) {
                $storedFields = [];

                foreach ($desiredFields as $field) {
                    if (isset($headerMap[$field['label']])) {
                        $storedFields[] = $field;
                    }
                }
            }

            $storedKeys = [];

            foreach ($storedFields as $field) {
                $storedKeys[$field['key']] = true;
            }

            $desiredByKey = [];

            foreach ($desiredFields as $field) {
                $desiredByKey[$field['key']] = $field;
            }

            $headerRanges = [];

            // Perbarui label header untuk field yang sama (termasuk jika kolomnya dipindah).
            foreach ($storedFields as $index => $field) {
                $key = $field['key'];
                $desired = $desiredByKey[$key] ?? null;

                if ($desired === null) {
                    continue;
                }

                $newLabel = $desired['label'];
                $oldLabel = $field['label'];

                if ($newLabel === $oldLabel) {
                    continue;
                }

                if (isset($headerMap[$oldLabel])) {
                    $columnIndex = $headerMap[$oldLabel];
                    unset($headerMap[$oldLabel]);
                    $headerMap[$newLabel] = $columnIndex;
                    $headerRanges[] = [
                        'range' => $this->sheetRange($sheetName, $this->columnLetter($columnIndex).'1'),
                        'values' => [[$newLabel]],
                    ];
                }

                $storedFields[$index]['label'] = $newLabel;
            }

            $maxColumn = $this->maxHeaderColumn($headerRow);

            foreach ($desiredFields as $field) {
                if (isset($storedKeys[$field['key']])) {
                    continue;
                }

                if (isset($headerMap[$field['label']])) {
                    $storedFields[] = $field;
                    $storedKeys[$field['key']] = true;

                    continue;
                }

                $maxColumn++;
                $headerMap[$field['label']] = $maxColumn;
                $headerRanges[] = [
                    'range' => $this->sheetRange($sheetName, $this->columnLetter($maxColumn).'1'),
                    'values' => [[$field['label']]],
                ];
                $storedFields[] = $field;
                $storedKeys[$field['key']] = true;
            }

            if ($headerRanges !== []) {
                $gateway->batchUpdateValues($spreadsheetId, $headerRanges);
            }
        }

        $integration->forceFill([
            'sheet_id' => $sheetId,
            'field_columns' => $storedFields,
            'app_columns_count' => $this->countMappedAppColumns($headerMap, $storedFields),
        ])->save();

        return $integration->refresh();
    }

    public function syncHeaderForIntegration(int $integrationId): void
    {
        $integration = FormSheetIntegration::query()
            ->whereKey($integrationId)
            ->where('is_active', true)
            ->first();

        if ($integration === null) {
            return;
        }

        $this->withIntegrationLock($integrationId, function () use ($integrationId): void {
            $fresh = FormSheetIntegration::query()
                ->with('form')
                ->whereKey($integrationId)
                ->where('is_active', true)
                ->first();

            if ($fresh === null) {
                return;
            }

            $this->syncHeader($fresh->form, $fresh);
        });
    }

    public function syncHeaderForForm(int $formId): void
    {
        $integrationIds = FormSheetIntegration::query()
            ->where('form_id', $formId)
            ->where('is_active', true)
            ->pluck('id');

        foreach ($integrationIds as $integrationId) {
            $this->syncHeaderForIntegration((int) $integrationId);
        }
    }

    public function syncSubmissionForIntegration(int $integrationId, int $submissionId): void
    {
        $initial = FormSheetIntegration::query()->find($integrationId);

        if ($initial === null || ! $initial->is_active) {
            return;
        }

        $this->withIntegrationLock($integrationId, function () use ($integrationId, $submissionId): void {
            $integration = FormSheetIntegration::query()
                ->with('form')
                ->find($integrationId);

            if ($integration === null || ! $integration->is_active) {
                return;
            }

            $fresh = Submission::withTrashed()
                ->with(['formVersion', 'creator', 'lastEditor'])
                ->find($submissionId);

            if ($fresh === null) {
                return;
            }

            $log = $this->markLogPending($integration, $fresh->id);

            try {
                $integration = $this->syncHeader($integration->form, $integration);

                if ($fresh->trashed()) {
                    $this->deleteRowsForSubmission($integration, $fresh->id);
                    $this->markLogDeleted($log);
                } else {
                    $this->upsertRows($integration, [$fresh]);
                    $this->markLogDelivered($log);
                }

                $integration->forceFill([
                    'last_synced_at' => Carbon::now('UTC'),
                    'last_error' => null,
                    'last_error_at' => null,
                ])->save();

                $this->safeLog('form_sheet_synced', $fresh, [
                    'form_id' => $fresh->form_id,
                    'integration_id' => $integration->id,
                    'submission_id' => $fresh->id,
                    'status' => $fresh->trashed() ? 'deleted' : 'synced',
                ]);
            } catch (Throwable $exception) {
                $this->markLogFailed($log, $this->safeErrorMessage($exception));
                $this->recordFailure($integration->id, $exception);
                throw $exception;
            }
        });
    }

    public function syncSubmission(Submission $submission): void
    {
        $integrationIds = FormSheetIntegration::query()
            ->where('form_id', $submission->form_id)
            ->where('is_active', true)
            ->pluck('id');

        foreach ($integrationIds as $integrationId) {
            try {
                $this->syncSubmissionForIntegration((int) $integrationId, $submission->id);
            } catch (Throwable) {
                // Failure has already been recorded per connection by syncSubmissionForIntegration.
            }
        }
    }

    public function startSyncAll(FormSheetIntegration $integration): void
    {
        if (! $integration->is_active) {
            throw new GoogleSheetsException('Aktifkan integrasi sebelum menjalankan sinkronisasi.');
        }

        $total = Submission::query()->where('form_id', $integration->form_id)->count();

        $integration->forceFill([
            'sync_status' => FormSheetIntegration::STATUS_QUEUED,
            'sync_total' => $total,
            'sync_processed' => 0,
            'sync_started_at' => Carbon::now('UTC'),
            'sync_finished_at' => null,
            'last_error' => null,
            'last_error_at' => null,
        ])->save();

        $this->safeLog('form_sheet_sync_started', $integration->form, [
            'form_id' => $integration->form_id,
            'integration_id' => $integration->id,
            'sync_total' => $total,
        ]);

        SyncFormSheetChunkJob::dispatch($integration->id, 0);
    }

    /**
     * @return array{has_more: bool, next_after_id: int|null, completed: bool}
     */
    public function processChunk(int $integrationId, int $afterId): array
    {
        $initial = FormSheetIntegration::query()->find($integrationId);

        if ($initial === null) {
            return ['has_more' => false, 'next_after_id' => null, 'completed' => false];
        }

        return $this->withIntegrationLock($integrationId, function () use ($integrationId, $afterId): array {
            $integration = FormSheetIntegration::query()
                ->with('form')
                ->find($integrationId);

            if ($integration === null || ! $integration->is_active) {
                return ['has_more' => false, 'next_after_id' => null, 'completed' => false];
            }

            $form = $integration->form;
            $integration = $this->syncHeader($form, $integration);

            if ($integration->sync_status === FormSheetIntegration::STATUS_QUEUED) {
                $integration->forceFill([
                    'sync_status' => FormSheetIntegration::STATUS_RUNNING,
                    'sync_started_at' => $integration->sync_started_at ?? Carbon::now('UTC'),
                ])->save();
            }

            $chunk = Submission::query()
                ->with(['formVersion', 'creator', 'lastEditor'])
                ->where('form_id', $form->id)
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit(self::CHUNK_SIZE)
                ->get();

            if ($chunk->isEmpty()) {
                $this->reconcileAndComplete($integration, $form);

                return ['has_more' => false, 'next_after_id' => null, 'completed' => true];
            }

            /** @var list<Submission> $submissions */
            $submissions = array_values($chunk->all());
            $logs = $this->markLogsPending($integration, $submissions);

            try {
                $this->upsertRows($integration, $submissions);
            } catch (Throwable $exception) {
                $this->markLogsFailed($logs, $this->safeErrorMessage($exception));
                throw $exception;
            }

            $this->markLogsDelivered($logs);

            $lastId = (int) $submissions[count($submissions) - 1]->id;
            $integration->forceFill([
                'sync_processed' => $integration->sync_processed + count($submissions),
                'last_synced_at' => Carbon::now('UTC'),
                'last_error' => null,
                'last_error_at' => null,
            ])->save();

            $hasMore = Submission::query()
                ->where('form_id', $form->id)
                ->where('id', '>', $lastId)
                ->exists();

            if ($hasMore) {
                return ['has_more' => true, 'next_after_id' => $lastId, 'completed' => false];
            }

            $this->reconcileAndComplete($integration, $form);

            return ['has_more' => false, 'next_after_id' => null, 'completed' => true];
        });
    }

    public function recordFailure(int $integrationId, Throwable $exception, bool $markSyncFailed = false): void
    {
        $integration = FormSheetIntegration::query()->find($integrationId);

        if ($integration === null) {
            return;
        }

        $message = $this->safeErrorMessage($exception);
        $wasFailing = $integration->last_error !== null;
        $now = Carbon::now('UTC');

        $attributes = [
            'last_error' => $message,
            'last_error_at' => $now,
        ];

        if ($markSyncFailed) {
            $attributes['sync_status'] = FormSheetIntegration::STATUS_FAILED;
            $attributes['sync_finished_at'] = $now;
        }

        $integration->forceFill($attributes)->save();

        Log::warning('Google Sheets sync failed.', [
            'form_id' => $integration->form_id,
            'integration_id' => $integration->id,
            'exception' => $exception::class,
        ]);

        $this->safeLog('form_sheet_sync_failed', $integration->form, [
            'form_id' => $integration->form_id,
            'integration_id' => $integration->id,
            'status' => $markSyncFailed ? 'failed' : 'error',
        ]);

        if (! $wasFailing) {
            $this->notifyFailure($integration, $message);
        }
    }

    /**
     * @param  list<Submission>  $submissions
     */
    private function upsertRows(FormSheetIntegration $integration, array $submissions): void
    {
        if ($submissions === []) {
            return;
        }

        $fieldColumns = $this->normalizeFieldColumns($integration->field_columns) ?? [];
        $data = $this->exporter->buildForSubmissions($integration->form_id, $submissions, $fieldColumns);
        $rows = $data['rows'];
        $fileLinksBySubmission = $data['file_links'];

        if ($rows === []) {
            return;
        }

        $gateway = $this->gatewayForIntegration($integration);
        $headerMap = $this->buildHeaderMap(
            $this->readHeaderRow($gateway, $integration->spreadsheet_id, $integration->sheet_name),
        );
        $idColumn = $headerMap['submission_id'] ?? null;

        if ($idColumn === null) {
            throw new GoogleSheetsException(
                "Tab \"{$integration->sheet_name}\" tidak memiliki kolom submission_id.",
            );
        }

        $idRows = $this->columnValues($gateway, $integration, $idColumn);
        $rowBySubmissionId = [];

        foreach ($idRows as $index => $row) {
            $value = $this->cellToString($row[0] ?? '');

            if ($value === '' || $value === 'submission_id') {
                continue;
            }

            if (! isset($rowBySubmissionId[$value])) {
                $rowBySubmissionId[$value] = $index + 1;
            }
        }

        /** @var array<int, string> $keysByIndex */
        $keysByIndex = [];

        foreach (SubmissionExporter::META_HEADERS as $index => $heading) {
            $keysByIndex[$index] = $heading;
        }

        foreach ($fieldColumns as $index => $field) {
            $keysByIndex[self::META_COUNT + $index] = $field['key'];
        }

        /** @var array<string, string> $labelByKey */
        $labelByKey = [];

        foreach (SubmissionExporter::META_HEADERS as $heading) {
            $labelByKey[$heading] = $heading;
        }

        foreach ($fieldColumns as $field) {
            $labelByKey[$field['key']] = $field['label'];
        }

        $nextRow = max(count($idRows), 1) + 1;
        $ranges = [];
        /** @var list<array{row: int, column: int, text: string, runs: list<array{start: int, uri: string|null}>}> $linkUpdates */
        $linkUpdates = [];

        foreach ($rows as $index => $row) {
            $submission = $submissions[$index] ?? null;

            if (! $submission instanceof Submission) {
                continue;
            }

            $submissionId = (string) $submission->id;
            $rowNumber = $rowBySubmissionId[$submissionId] ?? null;

            if ($rowNumber === null) {
                $rowNumber = $nextRow;
                $nextRow++;
                $rowBySubmissionId[$submissionId] = $rowNumber;
            }

            /** @var array<int, int|string> $cellsByColumn */
            $cellsByColumn = [];

            foreach ($row as $valueIndex => $cell) {
                $key = $keysByIndex[$valueIndex] ?? null;

                if ($key === null) {
                    continue;
                }

                $label = $labelByKey[$key] ?? null;

                if ($label === null) {
                    continue;
                }

                $columnIndex = $headerMap[$label] ?? null;

                if ($columnIndex === null) {
                    // Kolom sudah dihapus Admin dari sheet: jangan ditulis ulang.
                    continue;
                }

                $cellsByColumn[$columnIndex] = is_int($cell) ? $cell : (string) $cell;
            }

            if ($cellsByColumn === []) {
                continue;
            }

            foreach ($fileLinksBySubmission[$submission->id] ?? [] as $fieldKey => $files) {
                $label = $labelByKey[$fieldKey] ?? null;
                $columnIndex = $label !== null ? ($headerMap[$label] ?? null) : null;

                if ($label === null || $columnIndex === null) {
                    continue;
                }

                $cellText = $cellsByColumn[$columnIndex] ?? null;

                if (! is_string($cellText) || $cellText === '') {
                    continue;
                }

                $runs = $this->buildFileLinkRuns($cellText, $files);

                if ($runs !== []) {
                    $linkUpdates[] = [
                        'row' => $rowNumber,
                        'column' => $columnIndex,
                        'text' => $cellText,
                        'runs' => $runs,
                    ];
                }
            }

            ksort($cellsByColumn, SORT_NUMERIC);
            $columns = array_keys($cellsByColumn);
            $startColumn = $columns[0];
            $previousColumn = $startColumn;
            $groupValues = [$cellsByColumn[$startColumn]];

            foreach (array_slice($columns, 1) as $columnIndex) {
                if ($columnIndex === $previousColumn + 1) {
                    $groupValues[] = $cellsByColumn[$columnIndex];
                    $previousColumn = $columnIndex;

                    continue;
                }

                $ranges[] = [
                    'range' => $this->sheetRange(
                        $integration->sheet_name,
                        $this->columnLetter($startColumn).$rowNumber.':'.$this->columnLetter($previousColumn).$rowNumber,
                    ),
                    'values' => [$groupValues],
                ];

                $startColumn = $columnIndex;
                $previousColumn = $columnIndex;
                $groupValues = [$cellsByColumn[$columnIndex]];
            }

            $ranges[] = [
                'range' => $this->sheetRange(
                    $integration->sheet_name,
                    $this->columnLetter($startColumn).$rowNumber.':'.$this->columnLetter($previousColumn).$rowNumber,
                ),
                'values' => [$groupValues],
            ];
        }

        $gateway->batchUpdateValues($integration->spreadsheet_id, $ranges);

        if ($linkUpdates !== []) {
            $sheetId = $integration->sheet_id;

            if ($sheetId === null) {
                [$sheetId] = $this->resolveSheetId($gateway, $integration->spreadsheet_id, $integration->sheet_name);
                $integration->forceFill(['sheet_id' => $sheetId])->save();
            }

            $gateway->setCellLinks($integration->spreadsheet_id, $sheetId, $linkUpdates);
        }
    }

    /**
     * @param  list<array{id: int, name: string}>  $files
     * @return list<array{start: int, uri: string|null}>
     */
    private function buildFileLinkRuns(string $cellText, array $files): array
    {
        $runs = [];
        $totalUnits = $this->utf16Length($cellText);
        $searchOffset = 0;

        foreach ($files as $file) {
            $name = $file['name'];

            if ($name === '') {
                continue;
            }

            $charPosition = mb_strpos($cellText, $name, $searchOffset, 'UTF-8');

            if ($charPosition === false) {
                continue;
            }

            $start = $this->utf16Length(mb_substr($cellText, 0, $charPosition, 'UTF-8'));
            $end = $start + $this->utf16Length($name);

            if ($runs === [] && $start > 0) {
                $runs[] = ['start' => 0, 'uri' => null];
            }

            $runs[] = [
                'start' => $start,
                'uri' => route('files.show', ['file' => $file['id']]),
            ];

            if ($end < $totalUnits) {
                $runs[] = ['start' => $end, 'uri' => null];
            }

            $searchOffset = $charPosition + mb_strlen($name, 'UTF-8');
        }

        return $runs;
    }

    private function utf16Length(string $value): int
    {
        $encoded = mb_convert_encoding($value, 'UTF-16LE', 'UTF-8');

        return intdiv(strlen($encoded), 2);
    }

    private function deleteRowsForSubmission(FormSheetIntegration $integration, int $submissionId): void
    {
        $gateway = $this->gatewayForIntegration($integration);
        $sheetId = $integration->sheet_id;

        if ($sheetId === null) {
            [$sheetId] = $this->resolveSheetId($gateway, $integration->spreadsheet_id, $integration->sheet_name);
            $integration->forceFill(['sheet_id' => $sheetId])->save();
        }

        $headerMap = $this->buildHeaderMap(
            $this->readHeaderRow($gateway, $integration->spreadsheet_id, $integration->sheet_name),
        );
        $idColumn = $headerMap['submission_id'] ?? null;

        if ($idColumn === null) {
            throw new GoogleSheetsException(
                "Tab \"{$integration->sheet_name}\" tidak memiliki kolom submission_id.",
            );
        }

        $idRows = $this->columnValues($gateway, $integration, $idColumn);
        $rowIndexes = [];

        foreach ($idRows as $index => $row) {
            if ($index === 0) {
                continue;
            }

            if ($this->cellToString($row[0] ?? '') === (string) $submissionId) {
                $rowIndexes[] = $index;
            }
        }

        if ($rowIndexes !== []) {
            $gateway->deleteRows($integration->spreadsheet_id, $sheetId, $rowIndexes);
        }
    }

    private function reconcileAndComplete(FormSheetIntegration $integration, Form $form): void
    {
        $gateway = $this->gatewayForIntegration($integration);
        $activeIds = Submission::query()
            ->where('form_id', $form->id)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $activeSet = [];

        foreach ($activeIds as $id) {
            $activeSet[(string) $id] = true;
        }

        $sheetId = $integration->sheet_id;

        if ($sheetId === null) {
            [$sheetId] = $this->resolveSheetId($gateway, $integration->spreadsheet_id, $integration->sheet_name);
        }

        $headerMap = $this->buildHeaderMap(
            $this->readHeaderRow($gateway, $integration->spreadsheet_id, $integration->sheet_name),
        );
        $idColumn = $headerMap['submission_id'] ?? null;

        if ($idColumn === null) {
            throw new GoogleSheetsException(
                "Tab \"{$integration->sheet_name}\" tidak memiliki kolom submission_id.",
            );
        }

        $idRows = $this->columnValues($gateway, $integration, $idColumn);
        $staleRowIndexes = [];
        $staleSubmissionIds = [];

        foreach ($idRows as $index => $row) {
            if ($index === 0) {
                continue;
            }

            $value = $this->cellToString($row[0] ?? '');

            if (preg_match('/^[1-9][0-9]*$/', $value) === 1 && ! isset($activeSet[$value])) {
                $staleRowIndexes[] = $index;
                $staleSubmissionIds[] = (int) $value;
            }
        }

        if ($staleRowIndexes !== []) {
            $gateway->deleteRows($integration->spreadsheet_id, $sheetId, $staleRowIndexes);
        }

        $now = Carbon::now('UTC');

        if ($staleSubmissionIds !== []) {
            FormSheetSyncLog::query()
                ->where('form_sheet_integration_id', $integration->id)
                ->whereIn('submission_id', array_values(array_unique($staleSubmissionIds)))
                ->update([
                    'status' => FormSheetSyncLog::STATUS_DELETED,
                    'last_error' => null,
                    'delivered_at' => null,
                    'last_attempt_at' => $now,
                    'updated_at' => $now,
                ]);
        }

        $trashedIds = Submission::onlyTrashed()
            ->where('form_id', $form->id)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($trashedIds !== []) {
            FormSheetSyncLog::query()
                ->where('form_sheet_integration_id', $integration->id)
                ->whereIn('submission_id', $trashedIds)
                ->update([
                    'status' => FormSheetSyncLog::STATUS_DELETED,
                    'last_error' => null,
                    'delivered_at' => null,
                    'last_attempt_at' => $now,
                    'updated_at' => $now,
                ]);
        }

        $count = count($activeIds);

        $integration->forceFill([
            'sheet_id' => $sheetId,
            'sync_status' => FormSheetIntegration::STATUS_COMPLETED,
            'sync_total' => $count,
            'sync_processed' => $count,
            'sync_finished_at' => $now,
            'last_synced_at' => $now,
            'last_error' => null,
            'last_error_at' => null,
        ])->save();

        $this->safeLog('form_sheet_sync_completed', $form, [
            'form_id' => $form->id,
            'integration_id' => $integration->id,
            'synced_total' => $count,
            'deleted_stale_rows' => count($staleRowIndexes),
        ]);
    }

    /**
     * @return array{0: int, 1: bool}
     */
    private function resolveSheetId(GoogleSheetsGateway $gateway, string $spreadsheetId, string $sheetName): array
    {
        $sheetId = $gateway->getSheetId($spreadsheetId, $sheetName);

        if ($sheetId !== null) {
            return [$sheetId, false];
        }

        return [$gateway->createSheet($spreadsheetId, $sheetName), true];
    }

    /**
     * @return list<string>
     */
    private function readHeaderRow(GoogleSheetsGateway $gateway, string $spreadsheetId, string $sheetName): array
    {
        $rows = $gateway->getValues(
            $spreadsheetId,
            $this->sheetRange($sheetName, 'A1:ZZ1'),
        );
        $row = $rows[0] ?? [];

        return array_map(fn (mixed $cell): string => $this->cellToString($cell), $row);
    }

    /**
     * @param  list<mixed>  $headerRow
     * @return array<string, int> 1-based column index keyed by header label
     */
    private function buildHeaderMap(array $headerRow): array
    {
        $map = [];

        foreach ($headerRow as $index => $cell) {
            $label = $this->cellToString($cell);

            if ($label !== '' && ! isset($map[$label])) {
                $map[$label] = $index + 1;
            }
        }

        return $map;
    }

    /**
     * @param  list<mixed>  $headerRow
     */
    private function maxHeaderColumn(array $headerRow): int
    {
        $max = 0;

        foreach ($headerRow as $index => $cell) {
            if ($this->cellToString($cell) !== '') {
                $max = $index + 1;
            }
        }

        return $max;
    }

    /**
     * @return list<array{key: string, label: string}>|null
     */
    private function normalizeFieldColumns(mixed $fields): ?array
    {
        if (! is_array($fields)) {
            return null;
        }

        $result = [];
        $seen = [];

        foreach ($fields as $field) {
            if (! is_array($field)) {
                continue;
            }

            $key = $field['key'] ?? null;
            $label = $field['label'] ?? null;

            if (! is_string($key) || $key === '' || ! is_string($label) || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $result[] = ['key' => $key, 'label' => $label];
        }

        return $result;
    }

    /**
     * @param  array<string, int>  $headerMap
     * @param  list<array{key: string, label: string}>  $storedFields
     */
    private function countMappedAppColumns(array $headerMap, array $storedFields): int
    {
        $count = 0;

        foreach (SubmissionExporter::META_HEADERS as $heading) {
            if (isset($headerMap[$heading])) {
                $count++;
            }
        }

        foreach ($storedFields as $field) {
            if (isset($headerMap[$field['label']])) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return list<list<mixed>>
     */
    private function columnValues(GoogleSheetsGateway $gateway, FormSheetIntegration $integration, int $columnIndex): array
    {
        $letter = $this->columnLetter($columnIndex);

        return $gateway->getValues(
            $integration->spreadsheet_id,
            $this->sheetRange($integration->sheet_name, $letter.':'.$letter),
        );
    }

    /**
     * @param  list<list<int|float|string|null>>  $values
     */
    private function writeRange(
        GoogleSheetsGateway $gateway,
        string $spreadsheetId,
        string $sheetName,
        string $a1,
        array $values,
    ): void {
        $gateway->batchUpdateValues($spreadsheetId, [
            [
                'range' => $this->sheetRange($sheetName, $a1),
                'values' => $values,
            ],
        ]);
    }

    /**
     * @param  list<string>  $row
     */
    private function allBlank(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function cellToString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function sheetRange(string $sheetName, string $a1): string
    {
        return "'".str_replace("'", "''", $sheetName)."'!".$a1;
    }

    private function columnLetter(int $index): string
    {
        $letter = '';

        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $letter = chr(65 + $remainder).$letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter === '' ? 'A' : $letter;
    }

    private function gatewayForIntegration(FormSheetIntegration $integration): GoogleSheetsGateway
    {
        if ($integration->auth_type !== FormSheetIntegration::AUTH_OAUTH) {
            return $this->gateway->forAccount(null);
        }

        $account = $integration->googleAccount;

        if ($account === null) {
            throw new GoogleSheetsException(
                'Akun Google untuk koneksi ini belum terhubung. Pilih akun Google yang terhubung atau hubungkan ulang akun Google.',
            );
        }

        return $this->gateway->forAccount($account);
    }

    private function markLogPending(FormSheetIntegration $integration, int $submissionId): FormSheetSyncLog
    {
        /** @var FormSheetSyncLog $log */
        $log = FormSheetSyncLog::query()->firstOrNew([
            'form_sheet_integration_id' => $integration->id,
            'submission_id' => $submissionId,
        ]);

        $log->forceFill([
            'status' => FormSheetSyncLog::STATUS_PENDING,
            'attempts' => $log->attempts + 1,
            'last_error' => null,
            'last_attempt_at' => Carbon::now('UTC'),
            'delivered_at' => null,
        ])->save();

        return $log;
    }

    /**
     * @param  list<Submission>  $submissions
     * @return list<FormSheetSyncLog>
     */
    private function markLogsPending(FormSheetIntegration $integration, array $submissions): array
    {
        $logs = [];

        foreach ($submissions as $submission) {
            $logs[] = $this->markLogPending($integration, $submission->id);
        }

        return $logs;
    }

    private function markLogDelivered(FormSheetSyncLog $log): void
    {
        $log->forceFill([
            'status' => FormSheetSyncLog::STATUS_DELIVERED,
            'last_error' => null,
            'delivered_at' => Carbon::now('UTC'),
        ])->save();
    }

    /**
     * @param  list<FormSheetSyncLog>  $logs
     */
    private function markLogsDelivered(array $logs): void
    {
        foreach ($logs as $log) {
            $this->markLogDelivered($log);
        }
    }

    private function markLogFailed(FormSheetSyncLog $log, string $message): void
    {
        $log->forceFill([
            'status' => FormSheetSyncLog::STATUS_FAILED,
            'last_error' => mb_substr($message, 0, 1000),
            'delivered_at' => null,
        ])->save();
    }

    /**
     * @param  list<FormSheetSyncLog>  $logs
     */
    private function markLogsFailed(array $logs, string $message): void
    {
        foreach ($logs as $log) {
            $this->markLogFailed($log, $message);
        }
    }

    private function markLogDeleted(FormSheetSyncLog $log): void
    {
        $log->forceFill([
            'status' => FormSheetSyncLog::STATUS_DELETED,
            'last_error' => null,
            'delivered_at' => null,
        ])->save();
    }

    private function notifyFailure(FormSheetIntegration $integration, string $message): void
    {
        $integration->loadMissing(['form', 'creator']);
        $recipient = $integration->creator;

        if (! $recipient->is_active) {
            return;
        }

        $form = $integration->form;

        try {
            Mail::to($recipient->email)->queue(new FormSheetSyncFailedMail(
                integrationId: $integration->id,
                connectionName: $integration->displayName(),
                formName: $form->name,
                spreadsheetUrl: 'https://docs.google.com/spreadsheets/d/'.$integration->spreadsheet_id.'/edit',
                errorMessage: $message,
                integrationUrl: route('admin.forms.google-sheet.edit', [
                    'form' => $form->slug,
                    'connection' => $integration->id,
                ]),
            ));
        } catch (Throwable $exception) {
            Log::warning('Google Sheets failure email could not be queued.', [
                'form_id' => $integration->form_id,
                'integration_id' => $integration->id,
                'exception' => $exception::class,
            ]);
        }
    }

    private function safeErrorMessage(Throwable $exception): string
    {
        if ($exception instanceof GoogleSheetsException) {
            return mb_substr($exception->getMessage(), 0, 1000);
        }

        return 'Gagal sinkronisasi ke Google Sheets. Coba lagi beberapa saat.';
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withIntegrationLock(int $integrationId, callable $callback): mixed
    {
        try {
            return Cache::lock('google-sheet-sync:integration:'.$integrationId, 180)->block(15, $callback);
        } catch (LockTimeoutException $exception) {
            throw new GoogleSheetsException(
                'Sinkronisasi lain untuk koneksi Google Sheets ini sedang berjalan. Coba lagi sebentar lagi.',
                0,
                $exception,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function safeLog(string $action, ?Model $subject, array $metadata): void
    {
        try {
            $this->activityLogger->log(null, $action, $subject, $metadata);
        } catch (Throwable) {
            // Audit logging must never fail a sync.
        }
    }
}
