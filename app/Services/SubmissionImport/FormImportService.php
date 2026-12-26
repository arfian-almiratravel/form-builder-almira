<?php

namespace App\Services\SubmissionImport;

use App\Enums\FormVersionStatus;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\SubmissionImport;
use App\Models\User;
use App\Services\FormPublisher;
use App\Services\FormVersionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Wizard "Buat Form dari Import Data": menyimpan file sementara, mengusulkan
 * field baru dari kolom/label non-metadata, lalu membuat draft/published form
 * beserta SubmissionImport terpetakan saat opsi publish + lanjut import dipilih.
 */
final class FormImportService
{
    public const DISK = 'imports';

    public const WIZARD_DIR = 'form-wizard';

    /**
     * Tipe field yang dapat dibuat dari wizard tanpa konfigurasi tambahan
     * (opsi/wilayah/upload file diatur lanjut di builder).
     *
     * @var list<string>
     */
    public const ALLOWED_FIELD_TYPES = [
        'text',
        'textarea',
        'email',
        'phone',
        'number',
        'currency',
        'stepper',
        'date_parts',
    ];

    private const WIZARD_TTL_SECONDS = 86400;

    /**
     * @var array<string, list<string>>
     */
    private const TYPE_KEYWORDS = [
        'email' => ['email', 'e mail', 'surel'],
        'phone' => ['whatsapp', 'whats app', 'wa', 'telepon', 'telp', 'phone', 'handphone', 'hp', 'mobile'],
        'date_parts' => ['tanggal', 'tgl', 'lahir', 'birth', 'birthday', 'date'],
        'currency' => ['nominal', 'gaji', 'salary', 'currency', 'harga', 'biaya', 'tarif', 'rupiah'],
        'number' => ['umur', 'usia', 'jumlah', 'quantity', 'qty'],
        'textarea' => [
            'ceritakan', 'alasan', 'kenapa', 'mengapa', 'karya', 'deskripsi', 'penjelasan',
            'catatan', 'pesan', 'komentar', 'pengalaman', 'motivasi', 'kelebihan',
            'kekurangan', 'harapan', 'kritik', 'saran',
        ],
    ];

    public function __construct(
        private readonly ImportFileParser $parser,
        private readonly ImportMappingSuggester $suggester,
        private readonly FormVersionService $versionService,
        private readonly FormPublisher $publisher,
        private readonly SubmissionImportService $importService,
    ) {}

    /**
     * @throws ValidationException
     */
    public function analyzeUpload(UploadedFile $file, User $actor): string
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['csv', 'txt', 'xlsx'], true)) {
            throw ValidationException::withMessages([
                'file' => ['Format file harus CSV atau XLSX.'],
            ]);
        }

        $originalName = basename($file->getClientOriginalName());
        $originalName = $originalName !== '' ? mb_substr($originalName, 0, 255) : 'import.'.$extension;
        $token = Str::uuid()->toString();
        $disk = Storage::disk(self::DISK);
        $storedPath = $disk->putFileAs(self::WIZARD_DIR, $file, $token.'.'.$extension);

        if (! is_string($storedPath) || $storedPath === '') {
            throw ValidationException::withMessages([
                'file' => ['File gagal disimpan. Silakan coba lagi.'],
            ]);
        }

        $storedPath = ltrim($storedPath, '/');

        try {
            $analysis = $this->parser->inspect($disk->path($storedPath), $extension);
            $proposal = $this->propose(
                $analysis['source_keys'],
                $analysis['source_mode'],
                $analysis['preview_rows'],
            );

            if ($proposal['fields'] === []) {
                throw new ImportFileException('Tidak menemukan kolom field yang dapat dijadikan field form.');
            }
        } catch (ImportFileException $exception) {
            $disk->delete($storedPath);

            throw ValidationException::withMessages([
                'file' => [$exception->getMessage()],
            ]);
        } catch (Throwable $exception) {
            $disk->delete($storedPath);
            Log::warning('Form import wizard file analysis failed.', [
                'exception' => $exception::class,
            ]);

            throw ValidationException::withMessages([
                'file' => ['File tidak dapat dibaca. Pastikan format CSV/XLSX valid.'],
            ]);
        }

        $meta = [
            'original_name' => $originalName,
            'extension' => $extension,
            'file_path' => $storedPath,
            'created_by' => $actor->id,
            'created_at' => Carbon::now('UTC')->toIso8601String(),
        ];
        $metaPath = $this->metaPath($token);

        try {
            $disk->put($metaPath, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (Throwable $exception) {
            $disk->delete([$storedPath, $metaPath]);
            Log::warning('Form import wizard metadata write failed.', [
                'exception' => $exception::class,
            ]);

            throw ValidationException::withMessages([
                'file' => ['File gagal disiapkan. Silakan coba lagi.'],
            ]);
        }

        $this->cleanupStaleWizardFiles();

        return $token;
    }

    /**
     * @return array{
     *     token: string,
     *     original_name: string,
     *     extension: string,
     *     file_path: string,
     *     analysis: array{
     *         source_mode: string,
     *         headers: list<string>,
     *         source_keys: list<array{key: string, label: string, kind: string}>,
     *         preview_rows: list<array{row_number: int, values: array<string, string>}>,
     *         total_rows: int
     *     }
     * }|null
     */
    public function resolveWizard(string $token): ?array
    {
        if (! Str::isUuid($token)) {
            return null;
        }

        $disk = Storage::disk(self::DISK);
        $metaPath = $this->metaPath($token);

        if (! $disk->exists($metaPath)) {
            return null;
        }

        try {
            $raw = $disk->get($metaPath);
            $meta = is_string($raw)
                ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR)
                : null;
        } catch (Throwable) {
            $this->deleteWizardFiles($token);

            return null;
        }

        if (
            ! is_array($meta)
            || ! is_string($meta['original_name'] ?? null)
            || ! is_string($meta['extension'] ?? null)
            || ! is_string($meta['file_path'] ?? null)
            || ! in_array($meta['extension'], ['csv', 'txt', 'xlsx'], true)
        ) {
            $this->deleteWizardFiles($token);

            return null;
        }

        $filePath = $meta['file_path'];

        if (! $disk->exists($filePath)) {
            $this->deleteWizardFiles($token);

            return null;
        }

        try {
            $analysis = $this->parser->inspect($disk->path($filePath), $meta['extension']);
        } catch (Throwable) {
            $this->deleteWizardFiles($token);

            return null;
        }

        return [
            'token' => $token,
            'original_name' => $meta['original_name'],
            'extension' => $meta['extension'],
            'file_path' => $filePath,
            'analysis' => $analysis,
        ];
    }

    /**
     * @param  array{
     *     token: string,
     *     original_name: string,
     *     extension: string,
     *     file_path: string,
     *     analysis: array{
     *         source_mode: string,
     *         headers: list<string>,
     *         source_keys: list<array{key: string, label: string, kind: string}>,
     *         preview_rows: list<array{row_number: int, values: array<string, string>}>,
     *         total_rows: int
     *     }
     * }  $wizard
     * @return array{
     *     token: string,
     *     original_name: string,
     *     source_mode: string,
     *     total_rows: int,
     *     default_name: string,
     *     proposed_fields: list<array{
     *         source_key: string,
     *         source_label: string,
     *         source_kind: string,
     *         default_label: string,
     *         suggested_type: string,
     *         preview_value: string
     *     }>,
     *     excluded_columns: list<array{
     *         source_key: string,
     *         source_label: string,
     *         target_label: string
     *     }>,
     *     preview_rows: list<array{row_number: int, values: array<string, string>}>
     * }
     */
    public function presentWizard(array $wizard): array
    {
        $analysis = $wizard['analysis'];
        $proposal = $this->propose($analysis['source_keys'], $analysis['source_mode'], $analysis['preview_rows']);

        return [
            'token' => $wizard['token'],
            'original_name' => $wizard['original_name'],
            'source_mode' => $analysis['source_mode'],
            'total_rows' => $analysis['total_rows'],
            'default_name' => $this->defaultFormName($wizard['original_name']),
            'proposed_fields' => $proposal['fields'],
            'excluded_columns' => $proposal['excluded'],
            'preview_rows' => $analysis['preview_rows'],
        ];
    }

    /**
     * @param  list<array{key: string, label: string, kind: string}>  $sourceColumns
     * @param  list<array{row_number: int, values: array<string, string>}>  $previewRows
     * @return array{
     *     fields: list<array{
     *         source_key: string,
     *         source_label: string,
     *         source_kind: string,
     *         default_label: string,
     *         suggested_type: string,
     *         preview_value: string
     *     }>,
     *     excluded: list<array{
     *         source_key: string,
     *         source_label: string,
     *         target_label: string
     *     }>
     * }
     */
    public function propose(array $sourceColumns, string $sourceMode, array $previewRows): array
    {
        $fields = [];
        $excluded = [];
        /** @var list<string> $usedSpecialTargets */
        $usedSpecialTargets = [];

        foreach ($sourceColumns as $source) {
            if ($this->isExcludedColumn($source, $sourceMode)) {
                $target = $this->excludedTarget($source, $sourceMode, $usedSpecialTargets);
                $excluded[] = [
                    'source_key' => $source['key'],
                    'source_label' => $source['label'],
                    'target_label' => $this->specialTargetLabel($target),
                ];

                continue;
            }

            $label = ImportText::displayLabel($source['label']);
            $previewValue = '';

            foreach ($previewRows as $row) {
                $value = $row['values'][$source['key']] ?? '';

                if ($value !== '') {
                    $previewValue = $value;

                    break;
                }
            }

            $fields[] = [
                'source_key' => $source['key'],
                'source_label' => $source['label'],
                'source_kind' => $source['kind'],
                'default_label' => $this->truncateLabel($label !== '' ? $label : 'Field'),
                'suggested_type' => $this->guessType($label),
                'preview_value' => $previewValue,
            ];
        }

        return [
            'fields' => $fields,
            'excluded' => $excluded,
        ];
    }

    /**
     * Buat form dari wizard import.
     *
     * @param  array<array-key, mixed>  $input
     * @return array{form: Form, import: SubmissionImport|null, action: 'draft'|'publish_import'}
     *
     * @throws ValidationException
     */
    public function createFromWizard(string $token, array $input, User $actor): array
    {
        $wizard = $this->resolveWizard($token);

        if ($wizard === null) {
            throw ValidationException::withMessages([
                'wizard' => ['File import sementara tidak ditemukan atau sudah kedaluwarsa. Unggah ulang file.'],
            ]);
        }

        $analysis = $wizard['analysis'];
        $proposal = $this->propose($analysis['source_keys'], $analysis['source_mode'], $analysis['preview_rows']);
        $candidateKeys = [];

        foreach ($proposal['fields'] as $candidate) {
            $candidateKeys[$candidate['source_key']] = true;
        }

        $rawFields = is_array($input['fields'] ?? null) ? $input['fields'] : [];
        /** @var list<array{source_key: string, label: string, type: string, required: bool}> $includedFields */
        $includedFields = [];
        /** @var array<string, list<string>> $errors */
        $errors = [];
        $seenSourceKeys = [];

        foreach ($rawFields as $index => $rawField) {
            if (! is_array($rawField)) {
                continue;
            }

            $include = array_key_exists('include', $rawField) ? (bool) $rawField['include'] : true;

            if (! $include) {
                continue;
            }

            $sourceKey = is_string($rawField['source_key'] ?? null) ? trim($rawField['source_key']) : '';
            $label = is_string($rawField['label'] ?? null) ? trim($rawField['label']) : '';
            $type = is_string($rawField['type'] ?? null) ? trim($rawField['type']) : '';
            $required = (bool) ($rawField['required'] ?? false);

            if ($sourceKey === '' || ! isset($candidateKeys[$sourceKey])) {
                $errors['fields.'.$index.'.source_key'][] = 'Kolom sumber tidak valid untuk field form.';

                continue;
            }

            if (isset($seenSourceKeys[$sourceKey])) {
                $errors['fields.'.$index.'.source_key'][] = 'Kolom sumber duplikat.';

                continue;
            }

            $seenSourceKeys[$sourceKey] = true;

            if ($label === '' || mb_strlen($label) > 200) {
                $errors['fields.'.$index.'.label'][] = 'Label field wajib diisi, maksimal 200 karakter.';
            }

            if (! in_array($type, self::ALLOWED_FIELD_TYPES, true)) {
                $errors['fields.'.$index.'.type'][] = 'Tipe field tidak didukung pada wizard import.';
            }

            $includedFields[] = [
                'source_key' => $sourceKey,
                'label' => $label,
                'type' => $type,
                'required' => $required,
            ];
        }

        if ($includedFields === []) {
            $errors['fields'][] = 'Pilih minimal satu field untuk dibuat.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $name = trim(is_string($input['name'] ?? null) ? $input['name'] : '');
        $categoryId = isset($input['category_id']) && is_numeric($input['category_id'])
            ? (int) $input['category_id']
            : null;
        $action = ($input['action'] ?? 'draft') === 'publish_import' ? 'publish_import' : 'draft';
        $built = $this->buildSchema($name, $includedFields);
        $disk = Storage::disk(self::DISK);
        $finalFilePath = null;

        try {
            /** @var array{form: Form, import: SubmissionImport|null, action: 'draft'|'publish_import'} $result */
            $result = DB::transaction(function () use (
                $actor,
                $name,
                $categoryId,
                $action,
                $built,
                $analysis,
                $wizard,
                $disk,
                &$finalFilePath,
            ): array {
                $form = $this->versionService->createFormWithDefaultDraft($actor, $name, $categoryId);
                $draft = $this->versionService->workingDraft($form);
                $savedDraft = $this->versionService->saveDraft($form, $draft->id, $built['schema']);
                $import = null;

                if ($action === 'publish_import') {
                    $this->publisher->publish($form, $savedDraft->id, $actor);
                    $form->refresh();
                    $published = FormVersion::query()->find($form->current_version_id);

                    if ($published === null || $published->status !== FormVersionStatus::Published) {
                        throw new RuntimeException('Versi published form baru tidak ditemukan.');
                    }

                    $finalPath = Str::uuid()->toString().'.'.$wizard['extension'];

                    if (! $disk->copy($wizard['file_path'], $finalPath)) {
                        throw new RuntimeException('File import gagal disalin.');
                    }

                    $finalFilePath = $finalPath;
                    $prefill = $this->prefillMapping(
                        $analysis['source_keys'],
                        $analysis['source_mode'],
                        $built['field_ids'],
                    );
                    $mapping = $this->importService->validateMapping(
                        $prefill,
                        $analysis['source_keys'],
                        $published->schema,
                    );

                    $import = SubmissionImport::query()->create([
                        'form_id' => $form->id,
                        'form_version_id' => $published->id,
                        'created_by' => $actor->id,
                        'original_name' => $wizard['original_name'],
                        'disk' => self::DISK,
                        'file_path' => $finalPath,
                        'file_size' => (int) $disk->size($finalPath),
                        'file_extension' => $wizard['extension'],
                        'source_mode' => $analysis['source_mode'],
                        'source_columns' => $analysis['source_keys'],
                        'status' => SubmissionImport::STATUS_UPLOADED,
                        'mapping' => $mapping,
                        'total_rows' => $analysis['total_rows'],
                        'processed_rows' => 0,
                        'imported_rows' => 0,
                        'skipped_rows' => 0,
                        'failed_rows' => 0,
                    ]);
                }

                return [
                    'form' => $form->refresh(),
                    'import' => $import,
                    'action' => $action,
                ];
            });
        } catch (Throwable $exception) {
            if ($finalFilePath !== null) {
                $disk->delete($finalFilePath);
            }

            throw $exception;
        }

        $this->deleteWizardFiles($token);

        return $result;
    }

    public function defaultFormName(string $originalName): string
    {
        $base = pathinfo($originalName, PATHINFO_FILENAME);
        $base = preg_replace('/\s*\(\d+\)\s*$/u', '', trim($base)) ?? trim($base);
        $parts = preg_split('/\s+-\s+/u', $base);

        if (is_array($parts) && count($parts) > 1) {
            $last = trim((string) end($parts));

            if ($last !== '') {
                $base = $last;
            }
        }

        $collapsed = preg_replace('/\s+/u', ' ', $base);
        $base = trim(is_string($collapsed) ? $collapsed : $base);

        if ($base === '') {
            $base = 'Form Import Data';
        }

        return mb_substr($base, 0, 255);
    }

    public function guessType(string $label): string
    {
        $match = ImportText::matchKey($label);

        if ($match === '') {
            return 'text';
        }

        foreach (self::TYPE_KEYWORDS as $type => $keywords) {
            foreach ($keywords as $keyword) {
                if (preg_match('/\b'.preg_quote($keyword, '/').'\b/', $match) === 1) {
                    return $type;
                }
            }
        }

        return 'text';
    }

    /**
     * @param  array{key: string, label: string, kind: string}  $source
     */
    private function isExcludedColumn(array $source, string $sourceMode): bool
    {
        if ($source['kind'] === 'metadata') {
            return true;
        }

        if ($sourceMode !== SubmissionImport::SOURCE_COLUMNS || $source['kind'] !== 'column') {
            return false;
        }

        $match = ImportText::matchKey($source['label']);

        return in_array($match, $this->suggester->ignoreKeys(), true)
            || in_array($match, $this->suggester->dateKeys(), true)
            || in_array($match, $this->suggester->oldIdKeys(), true);
    }

    /**
     * @param  array{key: string, label: string, kind: string}  $source
     * @param  list<string>  $usedSpecialTargets
     */
    private function excludedTarget(array $source, string $sourceMode, array &$usedSpecialTargets): string
    {
        if (! $this->isExcludedColumn($source, $sourceMode)) {
            return SubmissionImport::TARGET_IGNORE;
        }

        $match = ImportText::matchKey($source['label']);

        if (in_array($match, $this->suggester->ignoreKeys(), true)) {
            return SubmissionImport::TARGET_IGNORE;
        }

        $special = null;

        if (in_array($match, $this->suggester->dateKeys(), true)) {
            $special = SubmissionImport::TARGET_SUBMITTED_AT;
        } elseif (in_array($match, $this->suggester->oldIdKeys(), true)) {
            $special = SubmissionImport::TARGET_OLD_ID;
        }

        if ($special !== null && ! in_array($special, $usedSpecialTargets, true)) {
            $usedSpecialTargets[] = $special;

            return $special;
        }

        return SubmissionImport::TARGET_IGNORE;
    }

    private function specialTargetLabel(string $target): string
    {
        if ($target === SubmissionImport::TARGET_SUBMITTED_AT) {
            return 'Tanggal Submit Lama';
        }

        if ($target === SubmissionImport::TARGET_OLD_ID) {
            return 'ID Submission Lama';
        }

        return 'Diabaikan';
    }

    private function truncateLabel(string $label): string
    {
        $label = trim($label);

        return $label === '' ? 'Field' : mb_substr($label, 0, 200);
    }

    /**
     * @param  list<array{source_key: string, label: string, type: string, required: bool}>  $includedFields
     * @return array{schema: array<string, mixed>, field_ids: array<string, string>}
     */
    private function buildSchema(string $name, array $includedFields): array
    {
        /** @var array<string, true> $usedIds */
        $usedIds = [];
        /** @var array<string, true> $usedKeys */
        $usedKeys = [];
        $schemaFields = [];
        $fieldIds = [];

        foreach ($includedFields as $inputField) {
            $fieldId = $this->nextFieldId($inputField['label'], $inputField['type'], $usedIds);
            $fieldKey = $this->nextFieldKey($inputField['label'], $inputField['type'], $usedKeys);
            $field = [
                'id' => $fieldId,
                'type' => $inputField['type'],
                'key' => $fieldKey,
                'label' => $inputField['label'],
                'placeholder' => null,
                'helpText' => null,
                'required' => $inputField['required'],
                'width' => 12,
                'visibleWhen' => null,
            ];

            if ($inputField['type'] === 'text') {
                $field['validation'] = ['minLength' => 0, 'maxLength' => 255];
            } elseif ($inputField['type'] === 'textarea') {
                $field['validation'] = ['minLength' => 0, 'maxLength' => 5000];
            } elseif ($inputField['type'] === 'currency') {
                $field['validation'] = ['min' => 0, 'max' => 999999999999];
            } elseif ($inputField['type'] === 'stepper') {
                $field['validation'] = ['min' => 0, 'max' => 9999];
            }

            $schemaFields[] = $field;
            $fieldIds[$inputField['source_key']] = $fieldId;
        }

        $schema = $this->versionService->defaultSchema($name);
        $schema['sections'][0]['fields'] = $schemaFields;

        return [
            'schema' => $schema,
            'field_ids' => $fieldIds,
        ];
    }

    /**
     * @param  array<string, true>  $usedIds
     */
    private function nextFieldId(string $label, string $type, array &$usedIds): string
    {
        $base = trim(Str::slug($label, '_'), '_');

        if (strlen($base) < 4) {
            $base = trim($base.'_field', '_');
        }

        if ($base === '') {
            $base = $type.'_field';
        }

        if (strlen($base) < 4) {
            $base = str_pad($base, 4, '_');
        }

        $base = substr($base, 0, 48);
        $id = 'fld_'.$base;
        $suffix = 2;

        while (isset($usedIds[$id])) {
            $suffixText = '_'.$suffix;
            $id = 'fld_'.substr($base, 0, 48 - strlen($suffixText)).$suffixText;
            $suffix++;
        }

        $usedIds[$id] = true;

        return $id;
    }

    /**
     * @param  array<string, true>  $usedKeys
     */
    private function nextFieldKey(string $label, string $type, array &$usedKeys): string
    {
        $base = Str::slug($label, '_');

        if ($base === '') {
            $base = $type;
        }

        if (preg_match('/^[a-z]/', $base) !== 1) {
            $base = 'field_'.$base;
        }

        $base = substr($base, 0, 64);
        $key = $base;
        $suffix = 2;

        while (isset($usedKeys[$key])) {
            $suffixText = '_'.$suffix;
            $key = substr($base, 0, 64 - strlen($suffixText)).$suffixText;
            $suffix++;
        }

        $usedKeys[$key] = true;

        return $key;
    }

    /**
     * @param  list<array{key: string, label: string, kind: string}>  $sourceColumns
     * @param  array<string, string>  $fieldIdsBySourceKey
     * @return array<string, string>
     */
    private function prefillMapping(array $sourceColumns, string $sourceMode, array $fieldIdsBySourceKey): array
    {
        $mapping = [];
        /** @var list<string> $usedSpecialTargets */
        $usedSpecialTargets = [];

        foreach ($sourceColumns as $source) {
            $key = $source['key'];

            if (isset($fieldIdsBySourceKey[$key])) {
                $mapping[$key] = $fieldIdsBySourceKey[$key];

                continue;
            }

            $mapping[$key] = $this->excludedTarget($source, $sourceMode, $usedSpecialTargets);
        }

        return $mapping;
    }

    private function metaPath(string $token): string
    {
        return self::WIZARD_DIR.'/'.$token.'.json';
    }

    private function deleteWizardFiles(string $token): void
    {
        $disk = Storage::disk(self::DISK);
        $metaPath = $this->metaPath($token);
        $filePath = null;

        if ($disk->exists($metaPath)) {
            try {
                $raw = $disk->get($metaPath);
                $meta = is_string($raw) ? json_decode($raw, true) : null;

                if (is_array($meta) && is_string($meta['file_path'] ?? null)) {
                    $filePath = $meta['file_path'];
                }
            } catch (Throwable) {
                $filePath = null;
            }
        }

        if ($filePath !== null) {
            $disk->delete($filePath);
        }

        $disk->delete($metaPath);
    }

    private function cleanupStaleWizardFiles(): void
    {
        $disk = Storage::disk(self::DISK);
        $cutoff = Carbon::now('UTC')->getTimestamp() - self::WIZARD_TTL_SECONDS;
        $files = $disk->files(self::WIZARD_DIR);

        foreach ($files as $path) {
            try {
                $modified = $disk->lastModified($path);
            } catch (Throwable) {
                continue;
            }

            if ($modified <= 0 || $modified >= $cutoff) {
                continue;
            }

            $basename = basename($path);
            $disk->delete($path);

            if (! str_ends_with($basename, '.json')) {
                $token = pathinfo($basename, PATHINFO_FILENAME);

                if (Str::isUuid($token)) {
                    $disk->delete($this->metaPath($token));
                }
            }
        }
    }
}
