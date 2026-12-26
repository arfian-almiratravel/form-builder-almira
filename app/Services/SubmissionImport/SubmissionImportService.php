<?php

namespace App\Services\SubmissionImport;

use App\Enums\FieldType;
use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Jobs\ProcessSubmissionImportJob;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\SubmissionImport;
use App\Models\User;
use App\Services\FormSchemaReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SubmissionImportService
{
    public function __construct(
        private readonly ImportFileParser $parser,
        private readonly FormSchemaReader $reader,
    ) {}

    /**
     * Simpan file import privat lalu validasi struktur awalnya.
     *
     * @throws ValidationException
     */
    public function createFromUpload(int $formId, UploadedFile $file, User $actor): SubmissionImport
    {
        /** @var Form|null $form */
        $form = Form::query()->with('currentVersion')->find($formId);

        if ($form === null) {
            throw ValidationException::withMessages([
                'form_id' => ['Form tujuan tidak ditemukan.'],
            ]);
        }

        $version = $this->resolveCurrentPublishedVersion($form);

        if ($version === null) {
            throw ValidationException::withMessages([
                'form_id' => ['Form tujuan harus berstatus published dan memiliki versi published.'],
            ]);
        }

        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['csv', 'txt', 'xlsx'], true)) {
            throw ValidationException::withMessages([
                'file' => ['Format file harus CSV atau XLSX.'],
            ]);
        }

        $originalName = basename($file->getClientOriginalName());
        $originalName = $originalName !== '' ? mb_substr($originalName, 0, 255) : 'import.'.$extension;
        $storedName = Str::uuid()->toString().'.'.$extension;
        $disk = Storage::disk('imports');
        $storedPath = $disk->putFileAs('', $file, $storedName);

        if (! is_string($storedPath) || $storedPath === '') {
            throw ValidationException::withMessages([
                'file' => ['File gagal disimpan. Silakan coba lagi.'],
            ]);
        }

        $storedPath = ltrim($storedPath, '/');

        try {
            $analysis = $this->parser->inspect($disk->path($storedPath), $extension);
        } catch (ImportFileException $exception) {
            $disk->delete($storedPath);

            throw ValidationException::withMessages([
                'file' => [$exception->getMessage()],
            ]);
        } catch (Throwable $exception) {
            $disk->delete($storedPath);
            Log::warning('Submission import file inspection failed.', [
                'form_id' => $form->id,
                'exception' => $exception::class,
            ]);

            throw ValidationException::withMessages([
                'file' => ['File tidak dapat dibaca. Pastikan format CSV/XLSX valid.'],
            ]);
        }

        try {
            $fileSize = (int) $disk->size($storedPath);

            $import = SubmissionImport::query()->create([
                'form_id' => $form->id,
                'form_version_id' => $version->id,
                'created_by' => $actor->id,
                'original_name' => $originalName,
                'disk' => 'imports',
                'file_path' => $storedPath,
                'file_size' => max(0, $fileSize),
                'file_extension' => $extension,
                'source_mode' => $analysis['source_mode'],
                'source_columns' => $analysis['source_keys'],
                'status' => SubmissionImport::STATUS_UPLOADED,
                'mapping' => null,
                'total_rows' => $analysis['total_rows'],
                'processed_rows' => 0,
                'imported_rows' => 0,
                'skipped_rows' => 0,
                'failed_rows' => 0,
            ]);
        } catch (Throwable $exception) {
            $disk->delete($storedPath);
            Log::warning('Submission import record creation failed.', [
                'form_id' => $form->id,
                'exception' => $exception::class,
            ]);

            throw ValidationException::withMessages([
                'file' => ['Import gagal disiapkan. Silakan coba lagi.'],
            ]);
        }

        return $import;
    }

    /**
     * Validasi mapping final lalu jadwalkan job queue.
     *
     * @param  array<array-key, mixed>  $mappingInput
     * @return array{import: SubmissionImport, started: bool}
     *
     * @throws ValidationException
     */
    public function startImport(SubmissionImport $import, array $mappingInput): array
    {
        /** @var array{import: SubmissionImport, started: bool} $result */
        $result = DB::transaction(function () use ($import, $mappingInput): array {
            /** @var SubmissionImport $locked */
            $locked = SubmissionImport::query()
                ->whereKey($import->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SubmissionImport::STATUS_UPLOADED) {
                return ['import' => $locked, 'started' => false];
            }

            /** @var Form|null $form */
            $form = Form::query()->whereKey($locked->form_id)->lockForUpdate()->first();

            if ($form === null) {
                throw ValidationException::withMessages([
                    'mapping' => ['Form tujuan tidak ditemukan.'],
                ]);
            }

            $version = $this->resolveCurrentPublishedVersion($form);

            if ($version === null) {
                throw ValidationException::withMessages([
                    'mapping' => ['Form tujuan tidak lagi berstatus published.'],
                ]);
            }

            $sourceColumns = $this->sourceColumns($locked);
            $mapping = $this->validateMapping($mappingInput, $sourceColumns, $version->schema);

            $locked->form_version_id = $version->id;
            $locked->mapping = $mapping;
            $locked->status = SubmissionImport::STATUS_QUEUED;
            $locked->error_message = null;
            $locked->started_at = null;
            $locked->finished_at = null;
            $locked->processed_rows = 0;
            $locked->imported_rows = 0;
            $locked->skipped_rows = 0;
            $locked->failed_rows = 0;
            $locked->save();

            return ['import' => $locked, 'started' => true];
        });

        if ($result['started']) {
            try {
                ProcessSubmissionImportJob::dispatch($result['import']->id);
            } catch (Throwable $exception) {
                $result['import']->forceFill([
                    'status' => SubmissionImport::STATUS_FAILED,
                    'error_message' => 'Gagal menjadwalkan proses import.',
                    'finished_at' => now(),
                ])->save();

                Log::error('Submission import job dispatch failed.', [
                    'import_id' => $result['import']->id,
                    'exception' => $exception::class,
                ]);

                throw ValidationException::withMessages([
                    'mapping' => ['Gagal menjadwalkan proses import. Silakan unggah ulang file.'],
                ]);
            }
        }

        /** @var SubmissionImport $fresh */
        $fresh = $result['import']->refresh();

        return [
            'import' => $fresh,
            'started' => $result['started'],
        ];
    }

    /**
     * @return list<array{key: string, label: string, kind: string}>
     */
    public function sourceColumns(SubmissionImport $import): array
    {
        $result = [];
        $rawColumns = $import->source_columns;

        if (! is_array($rawColumns)) {
            return [];
        }

        foreach ($rawColumns as $column) {
            if (
                ! is_array($column)
                || ! is_string($column['key'] ?? null)
                || ! is_string($column['label'] ?? null)
                || ! is_string($column['kind'] ?? null)
            ) {
                continue;
            }

            $result[] = [
                'key' => $column['key'],
                'label' => $column['label'],
                'kind' => $column['kind'],
            ];
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @param  list<array{key: string, label: string, kind: string}>  $sourceColumns
     * @param  array<array-key, mixed>  $schema
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public function validateMapping(array $input, array $sourceColumns, array $schema): array
    {
        if ($sourceColumns === []) {
            throw ValidationException::withMessages([
                'mapping' => ['Struktur kolom file tidak tersedia. Unggah ulang file.'],
            ]);
        }

        /** @var array<string, array<string, mixed>> $targetFields */
        $targetFields = [];

        foreach ($this->reader->answerableFields($schema) as $fieldId => $field) {
            if ($this->reader->typeOf($field) === FieldType::FileUpload) {
                continue;
            }

            $targetFields[$fieldId] = $field;
        }

        $specials = [
            SubmissionImport::TARGET_IGNORE,
            SubmissionImport::TARGET_OLD_ID,
            SubmissionImport::TARGET_SUBMITTED_AT,
        ];
        /** @var array<string, int> $targetUsage */
        $targetUsage = [];
        /** @var list<string> $errors */
        $errors = [];
        $mappedFields = 0;
        $normalized = [];

        foreach ($sourceColumns as $source) {
            $key = $source['key'];
            $rawTarget = $input[$key] ?? SubmissionImport::TARGET_IGNORE;
            $target = is_string($rawTarget) ? trim($rawTarget) : '';

            if ($target === '') {
                $target = SubmissionImport::TARGET_IGNORE;
            }

            if ($target !== SubmissionImport::TARGET_IGNORE && ! in_array($target, $specials, true) && ! array_key_exists($target, $targetFields)) {
                $errors[] = 'Mapping kolom "'.$source['label'].'" tidak valid.';

                continue;
            }

            if ($target !== SubmissionImport::TARGET_IGNORE) {
                $targetUsage[$target] = ($targetUsage[$target] ?? 0) + 1;

                if ($targetUsage[$target] > 1) {
                    $errors[] = 'Satu field atau kolom khusus hanya dapat dipetakan dari satu kolom sumber.';
                }

                if (array_key_exists($target, $targetFields)) {
                    $mappedFields++;
                }
            }

            $normalized[$key] = $target;
        }

        if ($mappedFields === 0) {
            $errors[] = 'Petakan minimal satu kolom ke field form.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages([
                'mapping' => array_values(array_unique($errors)),
            ]);
        }

        return $normalized;
    }

    public function resolveCurrentPublishedVersion(Form $form): ?FormVersion
    {
        if ($form->status !== FormStatus::Published || $form->current_version_id === null) {
            return null;
        }

        $version = FormVersion::query()->find($form->current_version_id);

        if (
            $version === null
            || $version->form_id !== $form->id
            || $version->status !== FormVersionStatus::Published
        ) {
            return null;
        }

        return $version;
    }

    /**
     * @param  array<string, mixed>  $hashValues
     */
    public function fallbackSourceId(array $hashValues): string
    {
        $canonical = $this->sortRecursively($hashValues);
        $json = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return 'hash:'.hash('sha256', $json);
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function sortRecursively(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->sortRecursively($item);
            }
        }

        return $value;
    }
}
