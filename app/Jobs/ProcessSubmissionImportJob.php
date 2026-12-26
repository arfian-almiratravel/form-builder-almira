<?php

namespace App\Jobs;

use App\Enums\FieldType;
use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\SubmissionImport;
use App\Models\SubmissionImportError;
use App\Models\SubmissionRevision;
use App\Services\FormSchemaReader;
use App\Services\SubmissionImport\ImportDateParser;
use App\Services\SubmissionImport\ImportFileException;
use App\Services\SubmissionImport\ImportFileParser;
use App\Services\SubmissionImport\ImportRowNormalizer;
use App\Services\SubmissionImport\ImportText;
use App\Services\SubmissionImport\SubmissionImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class ProcessSubmissionImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $importId) {}

    public function handle(
        ImportFileParser $parser,
        ImportRowNormalizer $rowNormalizer,
        FormSchemaReader $reader,
        SubmissionImportService $importService,
        ImportDateParser $dateParser,
    ): void {
        /** @var SubmissionImport|null $import */
        $import = SubmissionImport::query()->with(['form', 'formVersion'])->find($this->importId);

        if ($import === null || $import->status !== SubmissionImport::STATUS_QUEUED) {
            return;
        }

        $form = $import->form;
        $version = $import->formVersion;

        if ($form === null || $version === null) {
            $this->markFailed($import, 'Form atau versi form tujuan tidak ditemukan.');

            return;
        }

        if ($form->status !== FormStatus::Published) {
            $this->markFailed($import, 'Form tujuan tidak lagi berstatus published.');

            return;
        }

        if ($form->current_version_id !== $version->id || $version->status !== FormVersionStatus::Published) {
            $this->markFailed($import, 'Versi published form tujuan berubah setelah pemetaan disimpan. Unggah ulang file untuk memetakan ulang.');

            return;
        }

        $mapping = is_array($import->mapping) ? $import->mapping : [];
        $fields = $reader->answerableFields($version->schema);
        $fieldTargets = [];
        $oldIdKey = null;
        $submittedAtKey = null;

        foreach ($mapping as $sourceKey => $target) {
            if (! is_string($target) || $target === SubmissionImport::TARGET_IGNORE) {
                continue;
            }

            if ($target === SubmissionImport::TARGET_OLD_ID) {
                $oldIdKey = $sourceKey;

                continue;
            }

            if ($target === SubmissionImport::TARGET_SUBMITTED_AT) {
                $submittedAtKey = $sourceKey;

                continue;
            }

            if (! array_key_exists($target, $fields) || $reader->typeOf($fields[$target]) === FieldType::FileUpload) {
                $this->markFailed($import, 'Mapping kolom tidak sesuai dengan schema form.');

                return;
            }

            $fieldTargets[$target] = $sourceKey;
        }

        if ($fieldTargets === []) {
            $this->markFailed($import, 'Mapping kolom tidak sesuai dengan schema form.');

            return;
        }

        $disk = Storage::disk($import->disk !== '' ? $import->disk : 'imports');

        if (! $disk->exists($import->file_path)) {
            $this->markFailed($import, 'File import tidak ditemukan di penyimpanan.');

            return;
        }

        $startedAt = Carbon::now('UTC');

        $import->forceFill([
            'status' => SubmissionImport::STATUS_PROCESSING,
            'started_at' => $startedAt,
            'finished_at' => null,
            'processed_rows' => 0,
            'imported_rows' => 0,
            'skipped_rows' => 0,
            'failed_rows' => 0,
            'error_message' => null,
        ])->save();

        SubmissionImportError::query()->where('submission_import_id', $import->id)->delete();

        $processed = 0;
        $imported = 0;
        $skipped = 0;
        $failed = 0;
        $lastFlush = microtime(true);

        try {
            foreach ($parser->rows($disk->path($import->file_path), $import->file_extension) as $row) {
                $outcome = $this->processRow(
                    $import,
                    $version,
                    $row,
                    $fieldTargets,
                    $oldIdKey,
                    $submittedAtKey,
                    $startedAt,
                    $rowNormalizer,
                    $dateParser,
                    $importService,
                );

                $processed++;

                if ($outcome === 'imported') {
                    $imported++;
                } elseif ($outcome === 'skipped') {
                    $skipped++;
                } else {
                    $failed++;
                }

                if ($processed % 25 === 0 || microtime(true) - $lastFlush >= 1.0) {
                    $import->forceFill([
                        'processed_rows' => $processed,
                        'imported_rows' => $imported,
                        'skipped_rows' => $skipped,
                        'failed_rows' => $failed,
                    ])->save();
                    $lastFlush = microtime(true);
                }
            }
        } catch (Throwable $exception) {
            Log::error('Submission import processing failed.', [
                'import_id' => $import->id,
                'exception' => $exception::class,
            ]);

            $import->forceFill([
                'status' => SubmissionImport::STATUS_FAILED,
                'total_rows' => max($processed, $import->total_rows),
                'processed_rows' => $processed,
                'imported_rows' => $imported,
                'skipped_rows' => $skipped,
                'failed_rows' => $failed,
                'error_message' => $exception instanceof ImportFileException
                    ? $exception->getMessage()
                    : 'File import gagal diproses. Periksa file lalu unggah ulang.',
                'finished_at' => Carbon::now('UTC'),
            ])->save();

            return;
        }

        if ($processed === 0) {
            $import->forceFill([
                'status' => SubmissionImport::STATUS_FAILED,
                'error_message' => 'File tidak memiliki baris data.',
                'finished_at' => Carbon::now('UTC'),
            ])->save();

            return;
        }

        $import->forceFill([
            'status' => $failed > 0
                ? SubmissionImport::STATUS_COMPLETED_WITH_ERRORS
                : SubmissionImport::STATUS_COMPLETED,
            'total_rows' => $processed,
            'processed_rows' => $processed,
            'imported_rows' => $imported,
            'skipped_rows' => $skipped,
            'failed_rows' => $failed,
            'error_message' => null,
            'finished_at' => Carbon::now('UTC'),
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Submission import job failed.', [
            'import_id' => $this->importId,
            'exception' => $exception !== null ? $exception::class : null,
        ]);

        SubmissionImport::query()
            ->whereKey($this->importId)
            ->whereIn('status', [SubmissionImport::STATUS_QUEUED, SubmissionImport::STATUS_PROCESSING])
            ->update([
                'status' => SubmissionImport::STATUS_FAILED,
                'error_message' => 'Proses import gagal atau melewati batas waktu. Unggah ulang file untuk mencoba lagi.',
                'finished_at' => Carbon::now('UTC'),
            ]);
    }

    private function markFailed(SubmissionImport $import, string $message): void
    {
        $import->forceFill([
            'status' => SubmissionImport::STATUS_FAILED,
            'error_message' => $message,
            'finished_at' => Carbon::now('UTC'),
        ])->save();
    }

    /**
     * @param  array{
     *     row_number: int,
     *     values: array<string, string>,
     *     hash_values: array<string, mixed>
     * }  $row
     * @param  array<string, string>  $fieldTargets
     * @return 'imported'|'skipped'|'failed'
     */
    private function processRow(
        SubmissionImport $import,
        FormVersion $version,
        array $row,
        array $fieldTargets,
        ?string $oldIdKey,
        ?string $submittedAtKey,
        Carbon $defaultSubmittedAt,
        ImportRowNormalizer $rowNormalizer,
        ImportDateParser $dateParser,
        SubmissionImportService $importService,
    ): string {
        $values = $row['values'];
        $sourceId = null;

        if ($oldIdKey !== null) {
            $oldId = ImportText::trimValue($values[$oldIdKey] ?? '');

            if ($oldId !== '') {
                if (mb_strlen($oldId) > 191) {
                    return $this->recordFailure($import, $row['row_number'], [[
                        'field' => 'ID Submission Lama',
                        'message' => 'ID melebihi 191 karakter.',
                    ]]);
                }

                $sourceId = $oldId;
            }
        }

        if ($sourceId === null) {
            $sourceId = $importService->fallbackSourceId($row['hash_values']);
        }

        if (Submission::withTrashed()
            ->where('form_id', $import->form_id)
            ->where('import_source_id', $sourceId)
            ->exists()) {
            return 'skipped';
        }

        $submittedAt = $defaultSubmittedAt;

        if ($submittedAtKey !== null) {
            $rawSubmittedAt = ImportText::trimValue($values[$submittedAtKey] ?? '');

            if ($rawSubmittedAt !== '') {
                $parsedSubmittedAt = $dateParser->parse($rawSubmittedAt);

                if ($parsedSubmittedAt === null) {
                    return $this->recordFailure($import, $row['row_number'], [[
                        'field' => 'Tanggal Submit Lama',
                        'message' => 'Tanggal submit tidak dikenali.',
                    ]]);
                }

                $submittedAt = $parsedSubmittedAt;
            }
        }

        $rawByFieldId = [];

        foreach ($fieldTargets as $fieldId => $sourceKey) {
            $rawByFieldId[$fieldId] = $values[$sourceKey] ?? '';
        }

        $normalized = $rowNormalizer->normalize($version->schema, $rawByFieldId);

        if ($normalized['errors'] !== []) {
            return $this->recordFailure($import, $row['row_number'], $normalized['errors']);
        }

        $now = Carbon::now('UTC');

        try {
            DB::transaction(function () use ($import, $version, $submittedAt, $now, $sourceId, $normalized): void {
                $submission = Submission::query()->create([
                    'form_id' => $import->form_id,
                    'form_version_id' => $version->id,
                    'created_by' => null,
                    'guest_token' => null,
                    'submitter_ip' => null,
                    'submitter_user_agent' => null,
                    'submitter_page_url' => null,
                    'submitted_at' => $submittedAt,
                    'current_revision_no' => 1,
                    'last_edited_by' => null,
                    'last_edited_at' => null,
                    'recorded_at' => $submittedAt,
                    'recorded_by' => null,
                    'submission_import_id' => $import->id,
                    'import_source_id' => $sourceId,
                    'idempotency_key' => (string) Str::uuid(),
                ]);

                SubmissionRevision::query()->create([
                    'submission_id' => $submission->id,
                    'revision_no' => 1,
                    'answers' => $normalized['answers'],
                    'change_reason' => null,
                    'edited_by' => null,
                    'created_at' => $now,
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $duplicateExists = Submission::withTrashed()
                ->where('form_id', $import->form_id)
                ->where('import_source_id', $sourceId)
                ->first() !== null;

            if ($duplicateExists) {
                return 'skipped';
            }

            Log::warning('Submission import row violated a unique constraint.', [
                'import_id' => $import->id,
                'row_number' => $row['row_number'],
                'exception' => $exception::class,
            ]);

            return $this->recordFailure($import, $row['row_number'], [[
                'field' => 'Baris',
                'message' => 'Baris gagal disimpan karena konflik data.',
            ]]);
        } catch (Throwable $exception) {
            Log::warning('Submission import row failed.', [
                'import_id' => $import->id,
                'row_number' => $row['row_number'],
                'exception' => $exception::class,
            ]);

            return $this->recordFailure($import, $row['row_number'], [[
                'field' => 'Baris',
                'message' => 'Terjadi kesalahan saat menyimpan baris. Periksa kembali file lalu coba lagi.',
            ]]);
        }

        return 'imported';
    }

    /**
     * @param  list<array{field: string, message: string}>  $errors
     * @return 'failed'
     */
    private function recordFailure(SubmissionImport $import, int $rowNumber, array $errors): string
    {
        SubmissionImportError::query()->create([
            'submission_import_id' => $import->id,
            'row_number' => $rowNumber,
            'errors' => $errors,
        ]);

        return 'failed';
    }
}
