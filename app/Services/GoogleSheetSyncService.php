<?php

namespace App\Services;

use App\Jobs\SyncFormSheetChunkJob;
use App\Models\Form;
use App\Models\FormSheetIntegration;
use App\Models\Submission;
use App\Services\GoogleSheets\GoogleSheetsException;
use App\Services\GoogleSheets\GoogleSheetsGateway;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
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
    public function testConnection(string $spreadsheetId, string $sheetName, ?Form $form = null): array
    {
        $normalizedId = self::normalizeSpreadsheetId($spreadsheetId);

        if ($normalizedId === null) {
            throw new GoogleSheetsException('Link atau ID spreadsheet tidak valid.');
        }

        $sheetName = trim($sheetName);

        if ($sheetName === '') {
            throw new GoogleSheetsException('Nama tab wajib diisi.');
        }

        [$sheetId, $created] = $this->resolveSheetId($normalizedId, $sheetName);

        $message = $created
            ? "Koneksi berhasil. Tab \"{$sheetName}\" dibuat di spreadsheet."
            : "Koneksi berhasil ke tab \"{$sheetName}\".";

        if ($form !== null) {
            $model = $this->exporter->columnsForForm($form->id);
            $headerRow = $this->readHeaderRow($normalizedId, $sheetName);

            if ($this->allBlank($headerRow)) {
                $lastCol = $this->columnLetter(count($model['headings']));
                $this->writeRange(
                    $normalizedId,
                    $sheetName,
                    'A1:'.$lastCol.'1',
                    [$model['headings']],
                );
                $message = $created
                    ? "Koneksi berhasil. Tab \"{$sheetName}\" dibuat dan header kolom disiapkan."
                    : "Koneksi berhasil. Header kolom pada tab \"{$sheetName}\" disiapkan.";
            } else {
                $metaHeaders = array_slice($headerRow, 0, self::META_COUNT);
                $metaHeaders = array_pad($metaHeaders, self::META_COUNT, '');

                if ($metaHeaders !== SubmissionExporter::META_HEADERS) {
                    throw new GoogleSheetsException(
                        "Tab \"{$sheetName}\" sudah berisi header yang tidak dikenali. Gunakan tab kosong atau tab dengan header kolom aplikasi yang sesuai.",
                    );
                }

                // Pastikan Service Account punya izin tulis (Editor), bukan hanya baca.
                $lastMetaCol = $this->columnLetter(self::META_COUNT);
                $this->writeRange(
                    $normalizedId,
                    $sheetName,
                    'A1:'.$lastMetaCol.'1',
                    [SubmissionExporter::META_HEADERS],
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
     * Sinkronkan header/kolom aplikasi. Kolom baru disisipkan di batas akhir
     * kolom aplikasi (sebelum kolom manual di kanan) agar kolom manual aman.
     */
    public function syncHeader(Form $form, FormSheetIntegration $integration): FormSheetIntegration
    {
        $spreadsheetId = $integration->spreadsheet_id;
        $sheetName = $integration->sheet_name;
        [$sheetId] = $this->resolveSheetId($spreadsheetId, $sheetName);

        $model = $this->exporter->columnsForForm($form->id);
        $desiredHeadings = $model['headings'];
        $desiredFields = $model['fields'];
        $headerRow = $this->readHeaderRow($spreadsheetId, $sheetName);
        $storedFields = $integration->field_columns;

        if ($storedFields === null) {
            if ($this->allBlank($headerRow)) {
                $lastCol = $this->columnLetter(count($desiredHeadings));
                $this->writeRange(
                    $spreadsheetId,
                    $sheetName,
                    'A1:'.$lastCol.'1',
                    [$desiredHeadings],
                );
                $storedFields = $desiredFields;
            } else {
                $existingPrefix = array_slice($headerRow, 0, count($desiredHeadings));
                $existingPrefix = array_pad($existingPrefix, count($desiredHeadings), '');

                if ($existingPrefix !== $desiredHeadings) {
                    throw new GoogleSheetsException(
                        "Header tab \"{$sheetName}\" tidak sesuai dengan kolom aplikasi. Gunakan tab kosong atau tab dengan header yang sesuai.",
                    );
                }

                $storedFields = $desiredFields;
            }
        } else {
            $expectedExisting = array_merge(
                SubmissionExporter::META_HEADERS,
                array_map(static fn (array $field): string => $field['label'], $storedFields),
            );
            $existingHeaders = array_slice($headerRow, 0, count($expectedExisting));
            $existingHeaders = array_pad($existingHeaders, count($expectedExisting), '');

            if ($existingHeaders !== $expectedExisting) {
                throw new GoogleSheetsException(
                    "Header kolom aplikasi di tab \"{$sheetName}\" berubah atau tidak sesuai. Kembalikan header kolom aplikasi atau gunakan tab baru.",
                );
            }

            $desiredMap = [];

            foreach ($desiredFields as $field) {
                $desiredMap[$field['key']] = $field['label'];
            }

            $storedKeys = [];
            $headerRanges = [];

            foreach ($storedFields as $index => $field) {
                $storedKeys[$field['key']] = true;

                if (! isset($desiredMap[$field['key']])) {
                    continue;
                }

                $newLabel = $desiredMap[$field['key']];

                if ($newLabel === $field['label']) {
                    continue;
                }

                $columnIndex = self::META_COUNT + $index + 1;
                $headerRanges[] = [
                    'range' => $this->sheetRange($sheetName, $this->columnLetter($columnIndex).'1'),
                    'values' => [[$newLabel]],
                ];
                $storedFields[$index]['label'] = $newLabel;
            }

            $newFields = [];

            foreach ($desiredFields as $field) {
                if (! isset($storedKeys[$field['key']])) {
                    $newFields[] = $field;
                }
            }

            if ($newFields !== []) {
                $startIndex = self::META_COUNT + count($storedFields);
                $this->gateway->insertColumns($spreadsheetId, $sheetId, $startIndex, count($newFields));

                foreach ($newFields as $offset => $field) {
                    $columnIndex = $startIndex + $offset + 1;
                    $headerRanges[] = [
                        'range' => $this->sheetRange($sheetName, $this->columnLetter($columnIndex).'1'),
                        'values' => [[$field['label']]],
                    ];
                    $storedFields[] = $field;
                }
            }

            if ($headerRanges !== []) {
                $this->gateway->batchUpdateValues($spreadsheetId, $headerRanges);
            }
        }

        $integration->forceFill([
            'sheet_id' => $sheetId,
            'field_columns' => $storedFields,
            'app_columns_count' => self::META_COUNT + count($storedFields),
        ])->save();

        return $integration->refresh();
    }

    public function syncHeaderForForm(int $formId): void
    {
        $integration = FormSheetIntegration::query()
            ->where('form_id', $formId)
            ->where('is_active', true)
            ->first();

        if ($integration === null) {
            return;
        }

        $this->withFormLock($formId, function () use ($formId): void {
            $fresh = FormSheetIntegration::query()
                ->with('form')
                ->where('form_id', $formId)
                ->where('is_active', true)
                ->first();

            if ($fresh === null) {
                return;
            }

            $this->syncHeader($fresh->form, $fresh);
        });
    }

    public function syncSubmission(Submission $submission): void
    {
        $integration = FormSheetIntegration::query()
            ->where('form_id', $submission->form_id)
            ->where('is_active', true)
            ->first();

        if ($integration === null) {
            return;
        }

        $this->withFormLock($submission->form_id, function () use ($submission): void {
            $integration = FormSheetIntegration::query()
                ->with('form')
                ->where('form_id', $submission->form_id)
                ->where('is_active', true)
                ->first();

            if ($integration === null) {
                return;
            }

            $integration = $this->syncHeader($integration->form, $integration);
            $fresh = Submission::withTrashed()
                ->with(['formVersion', 'creator', 'lastEditor'])
                ->find($submission->id);

            if ($fresh === null) {
                return;
            }

            if ($fresh->trashed()) {
                $this->deleteRowsForSubmission($integration, $fresh->id);
            } else {
                $this->upsertRows($integration, [$fresh]);
            }

            $integration->forceFill([
                'last_synced_at' => Carbon::now('UTC'),
                'last_error' => null,
                'last_error_at' => null,
            ])->save();

            $this->safeLog('form_sheet_synced', $fresh, [
                'form_id' => $fresh->form_id,
                'submission_id' => $fresh->id,
                'status' => $fresh->trashed() ? 'deleted' : 'synced',
            ]);
        });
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

        return $this->withFormLock($initial->form_id, function () use ($integrationId, $afterId): array {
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

            $this->upsertRows($integration, array_values($chunk->all()));

            $lastId = (int) $chunk->last()->id;
            $integration->forceFill([
                'sync_processed' => $integration->sync_processed + $chunk->count(),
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

        $message = $exception instanceof GoogleSheetsException
            ? $exception->getMessage()
            : 'Gagal sinkronisasi ke Google Sheets. Coba lagi beberapa saat.';
        $message = mb_substr($message, 0, 1000);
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
            'status' => $markSyncFailed ? 'failed' : 'error',
        ]);
    }

    public function recordFailureForForm(int $formId, Throwable $exception, bool $markSyncFailed = false): void
    {
        $integration = FormSheetIntegration::query()
            ->where('form_id', $formId)
            ->where('is_active', true)
            ->first();

        if ($integration !== null) {
            $this->recordFailure($integration->id, $exception, $markSyncFailed);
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

        $fieldColumns = $integration->field_columns ?? [];
        $data = $this->exporter->buildForSubmissions($integration->form_id, $submissions, $fieldColumns);
        $headings = $data['headings'];
        $rows = $data['rows'];

        if ($rows === []) {
            return;
        }

        $idRows = $this->gateway->getValues(
            $integration->spreadsheet_id,
            $this->sheetRange($integration->sheet_name, 'A:A'),
        );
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

        $nextRow = max(count($idRows), 1) + 1;
        $lastColumn = $this->columnLetter(count($headings));
        $ranges = [];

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

            $normalizedRow = [];

            foreach ($row as $cell) {
                $normalizedRow[] = is_int($cell) ? $cell : (string) $cell;
            }

            $ranges[] = [
                'range' => $this->sheetRange(
                    $integration->sheet_name,
                    'A'.$rowNumber.':'.$lastColumn.$rowNumber,
                ),
                'values' => [$normalizedRow],
            ];
        }

        $this->gateway->batchUpdateValues($integration->spreadsheet_id, $ranges);
    }

    private function deleteRowsForSubmission(FormSheetIntegration $integration, int $submissionId): void
    {
        $sheetId = $integration->sheet_id;

        if ($sheetId === null) {
            [$sheetId] = $this->resolveSheetId($integration->spreadsheet_id, $integration->sheet_name);
            $integration->forceFill(['sheet_id' => $sheetId])->save();
        }

        $idRows = $this->gateway->getValues(
            $integration->spreadsheet_id,
            $this->sheetRange($integration->sheet_name, 'A:A'),
        );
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
            $this->gateway->deleteRows($integration->spreadsheet_id, $sheetId, $rowIndexes);
        }
    }

    private function reconcileAndComplete(FormSheetIntegration $integration, Form $form): void
    {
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
            [$sheetId] = $this->resolveSheetId($integration->spreadsheet_id, $integration->sheet_name);
        }

        $idRows = $this->gateway->getValues(
            $integration->spreadsheet_id,
            $this->sheetRange($integration->sheet_name, 'A:A'),
        );
        $staleRowIndexes = [];

        foreach ($idRows as $index => $row) {
            if ($index === 0) {
                continue;
            }

            $value = $this->cellToString($row[0] ?? '');

            if (preg_match('/^[1-9][0-9]*$/', $value) === 1 && ! isset($activeSet[$value])) {
                $staleRowIndexes[] = $index;
            }
        }

        if ($staleRowIndexes !== []) {
            $this->gateway->deleteRows($integration->spreadsheet_id, $sheetId, $staleRowIndexes);
        }

        $now = Carbon::now('UTC');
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
            'synced_total' => $count,
            'deleted_stale_rows' => count($staleRowIndexes),
        ]);
    }

    /**
     * @return array{0: int, 1: bool}
     */
    private function resolveSheetId(string $spreadsheetId, string $sheetName): array
    {
        $sheetId = $this->gateway->getSheetId($spreadsheetId, $sheetName);

        if ($sheetId !== null) {
            return [$sheetId, false];
        }

        return [$this->gateway->createSheet($spreadsheetId, $sheetName), true];
    }

    /**
     * @return list<string>
     */
    private function readHeaderRow(string $spreadsheetId, string $sheetName): array
    {
        $rows = $this->gateway->getValues(
            $spreadsheetId,
            $this->sheetRange($sheetName, 'A1:ZZ1'),
        );
        $row = $rows[0] ?? [];

        return array_map(fn (mixed $cell): string => $this->cellToString($cell), $row);
    }

    /**
     * @param  list<list<int|float|string|null>>  $values
     */
    private function writeRange(string $spreadsheetId, string $sheetName, string $a1, array $values): void
    {
        $this->gateway->batchUpdateValues($spreadsheetId, [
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

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withFormLock(int $formId, callable $callback): mixed
    {
        try {
            return Cache::lock('google-sheet-sync:form:'.$formId, 180)->block(15, $callback);
        } catch (LockTimeoutException $exception) {
            throw new GoogleSheetsException(
                'Sinkronisasi lain untuk form ini sedang berjalan. Coba lagi sebentar lagi.',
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
