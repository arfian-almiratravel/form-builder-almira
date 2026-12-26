<?php

namespace App\Http\Controllers;

use App\Enums\FieldType;
use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Http\Requests\SaveSubmissionImportMappingRequest;
use App\Http\Requests\StoreSubmissionImportRequest;
use App\Models\Form;
use App\Models\SubmissionImport;
use App\Models\SubmissionImportError;
use App\Models\User;
use App\Services\FormSchemaReader;
use App\Services\SubmissionImport\ImportFileException;
use App\Services\SubmissionImport\ImportFileParser;
use App\Services\SubmissionImport\ImportMappingSuggester;
use App\Services\SubmissionImport\SubmissionImportService;
use App\Support\Iso8601;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SubmissionImportController extends Controller
{
    public function index(Request $request): Response
    {
        $paginator = SubmissionImport::query()
            ->with(['form', 'formVersion', 'creator'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $imports = [];

        foreach ($paginator->items() as $import) {
            $imports[] = $this->presentImport($import);
        }

        $forms = Form::query()
            ->with('currentVersion')
            ->where('status', FormStatus::Published->value)
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $formOptions = [];

        foreach ($forms as $form) {
            $version = $form->currentVersion;

            if ($version === null || $version->status !== FormVersionStatus::Published) {
                continue;
            }

            $formOptions[] = [
                'id' => $form->id,
                'name' => $form->name,
                'slug' => $form->slug,
                'published_version_no' => $version->version_no,
                'published_revision_no' => $version->revision_no ?? 1,
            ];
        }

        return Inertia::render('submissions/import/index', [
            'formOptions' => $formOptions,
            'imports' => [
                'data' => $imports,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'links' => [
                    'prev' => $paginator->previousPageUrl(),
                    'next' => $paginator->nextPageUrl(),
                ],
            ],
        ]);
    }

    public function store(
        StoreSubmissionImportRequest $request,
        SubmissionImportService $importService,
    ): RedirectResponse {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $validated = $request->validated();
        $file = $validated['file'] ?? null;

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'file' => ['File import tidak valid.'],
            ]);
        }

        $import = $importService->createFromUpload((int) $validated['form_id'], $file, $user);

        return redirect()
            ->route('submissions.import.mapping', $import)
            ->with('success', 'File berhasil diunggah. Petakan kolom ke field form lalu mulai import.');
    }

    public function editMapping(
        Request $request,
        SubmissionImport $submissionImport,
        SubmissionImportService $importService,
        ImportFileParser $parser,
        ImportMappingSuggester $suggester,
        FormSchemaReader $reader,
    ): Response|RedirectResponse {
        $import = $submissionImport->load(['form', 'formVersion', 'creator']);

        if ($import->status !== SubmissionImport::STATUS_UPLOADED) {
            return redirect()
                ->route('submissions.import.show', $import)
                ->with('info', 'Import ini sudah diproses.');
        }

        $form = $import->form;

        if ($form === null) {
            return redirect()
                ->route('submissions.import.index')
                ->with('error', 'Form tujuan tidak ditemukan.');
        }

        $version = $importService->resolveCurrentPublishedVersion($form);

        if ($version === null) {
            return redirect()
                ->route('submissions.import.index')
                ->with('error', 'Form tujuan tidak lagi berstatus published.');
        }

        $disk = Storage::disk($import->disk !== '' ? $import->disk : 'imports');

        if (! $disk->exists($import->file_path)) {
            return redirect()
                ->route('submissions.import.index')
                ->with('error', 'File import tidak ditemukan di penyimpanan.');
        }

        try {
            $analysis = $parser->inspect($disk->path($import->file_path), $import->file_extension);
        } catch (ImportFileException $exception) {
            return redirect()
                ->route('submissions.import.index')
                ->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            Log::warning('Submission import mapping preview failed.', [
                'import_id' => $import->id,
                'exception' => $exception::class,
            ]);

            return redirect()
                ->route('submissions.import.index')
                ->with('error', 'File import tidak dapat dibaca. Unggah ulang file.');
        }

        $sourceColumns = $importService->sourceColumns($import);

        if ($sourceColumns === []) {
            $sourceColumns = $analysis['source_keys'];
        }

        $targetFields = [];

        foreach ($reader->answerableFields($version->schema) as $fieldId => $field) {
            $type = $reader->typeOf($field);

            if ($type === null || $type === FieldType::FileUpload) {
                continue;
            }

            $label = is_string($field['label'] ?? null) && trim($field['label']) !== ''
                ? $field['label']
                : $fieldId;

            $targetFields[] = [
                'id' => $fieldId,
                'label' => $label,
                'type' => $type->value,
            ];
        }

        $mapping = $suggester->suggest($sourceColumns, $version->schema);

        if (is_array($import->mapping)) {
            foreach ($mapping as $key => $suggestedTarget) {
                $savedTarget = $import->mapping[$key] ?? null;

                if (is_string($savedTarget)) {
                    $mapping[$key] = $savedTarget;
                }
            }
        }

        return Inertia::render('submissions/import/mapping', [
            'import' => $this->presentImport($import),
            'targetVersion' => [
                'id' => $version->id,
                'version_no' => $version->version_no,
                'revision_no' => $version->revision_no ?? 1,
            ],
            'sourceKeys' => $sourceColumns,
            'targetFields' => $targetFields,
            'mapping' => $mapping,
            'previewRows' => $analysis['preview_rows'],
        ]);
    }

    public function storeMapping(
        SaveSubmissionImportMappingRequest $request,
        SubmissionImport $submissionImport,
        SubmissionImportService $importService,
    ): RedirectResponse {
        $validated = $request->validated();
        /** @var array<array-key, mixed> $mapping */
        $mapping = is_array($validated['mapping'] ?? null) ? $validated['mapping'] : [];

        $result = $importService->startImport($submissionImport, $mapping);
        $import = $result['import'];

        if (! $result['started']) {
            return redirect()
                ->route('submissions.import.show', $import)
                ->with('info', 'Import ini sudah diproses.');
        }

        $finishedImmediately = in_array($import->status, [
            SubmissionImport::STATUS_COMPLETED,
            SubmissionImport::STATUS_COMPLETED_WITH_ERRORS,
            SubmissionImport::STATUS_FAILED,
        ], true);

        return redirect()
            ->route('submissions.import.show', $import)
            ->with(
                'success',
                $finishedImmediately
                    ? 'Import selesai diproses.'
                    : 'Import dijadwalkan. Proses berjalan di latar belakang; pantau progres di halaman ini.',
            );
    }

    public function show(
        Request $request,
        SubmissionImport $submissionImport,
        SubmissionImportService $importService,
        FormSchemaReader $reader,
    ): Response {
        $import = $submissionImport->load(['form', 'formVersion', 'creator']);

        $errorPaginator = SubmissionImportError::query()
            ->where('submission_import_id', $import->id)
            ->orderBy('row_number')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        $failedRows = [];

        foreach ($errorPaginator->items() as $errorRow) {
            $errors = [];

            foreach ($errorRow->errors as $item) {
                if (
                    is_array($item)
                    && is_string($item['field'] ?? null)
                    && is_string($item['message'] ?? null)
                ) {
                    $errors[] = [
                        'field' => $item['field'],
                        'message' => $item['message'],
                    ];
                }
            }

            $failedRows[] = [
                'id' => $errorRow->id,
                'row_number' => $errorRow->row_number,
                'errors' => $errors,
            ];
        }

        $sourceColumns = $importService->sourceColumns($import);
        $savedMapping = is_array($import->mapping) ? $import->mapping : null;
        $fields = $import->formVersion !== null
            ? $reader->answerableFields($import->formVersion->schema)
            : [];
        $mappingRows = [];

        if ($savedMapping !== null) {
            foreach ($sourceColumns as $source) {
                $key = $source['key'];
                $target = is_string($savedMapping[$key] ?? null)
                    ? $savedMapping[$key]
                    : SubmissionImport::TARGET_IGNORE;

                $mappingRows[] = [
                    'source_key' => $key,
                    'source_label' => $source['label'],
                    'source_kind' => $source['kind'],
                    'target' => $target,
                    'target_label' => $this->targetLabel($target, $fields),
                ];
            }
        }

        return Inertia::render('submissions/import/show', [
            'import' => $this->presentImport($import),
            'mappingRows' => $mappingRows,
            'failedRows' => [
                'data' => $failedRows,
                'meta' => [
                    'current_page' => $errorPaginator->currentPage(),
                    'last_page' => $errorPaginator->lastPage(),
                    'per_page' => $errorPaginator->perPage(),
                    'total' => $errorPaginator->total(),
                ],
                'links' => [
                    'prev' => $errorPaginator->previousPageUrl(),
                    'next' => $errorPaginator->nextPageUrl(),
                ],
            ],
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     */
    private function targetLabel(string $target, array $fields): string
    {
        if ($target === SubmissionImport::TARGET_OLD_ID) {
            return 'ID Submission Lama';
        }

        if ($target === SubmissionImport::TARGET_SUBMITTED_AT) {
            return 'Tanggal Submit Lama';
        }

        if ($target === SubmissionImport::TARGET_IGNORE) {
            return 'Diabaikan';
        }

        $field = $fields[$target] ?? null;
        $label = is_array($field) && is_string($field['label'] ?? null) ? trim($field['label']) : '';

        return $label !== '' ? $label : $target;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentImport(SubmissionImport $import): array
    {
        $form = $import->form;
        $version = $import->formVersion;
        $creator = $import->creator;

        return [
            'id' => $import->id,
            'form' => [
                'id' => $import->form_id,
                'name' => $form !== null ? $form->name : 'Form #'.$import->form_id,
                'slug' => $form !== null ? $form->slug : '',
                'status' => $form !== null ? $form->status->value : '',
            ],
            'form_version' => $version !== null ? [
                'id' => $version->id,
                'version_no' => $version->version_no,
                'revision_no' => $version->revision_no ?? 1,
            ] : null,
            'original_name' => $import->original_name,
            'file_size' => $import->file_size,
            'file_extension' => $import->file_extension,
            'source_mode' => $import->source_mode,
            'status' => $import->status,
            'total_rows' => $import->total_rows,
            'processed_rows' => $import->processed_rows,
            'imported_rows' => $import->imported_rows,
            'skipped_rows' => $import->skipped_rows,
            'failed_rows' => $import->failed_rows,
            'error_message' => $import->error_message,
            'created_by' => $creator !== null ? [
                'id' => $creator->id,
                'name' => $creator->name,
            ] : null,
            'created_at' => Iso8601::utcRequired($import->created_at ?? now()),
            'started_at' => Iso8601::utc($import->started_at),
            'finished_at' => Iso8601::utc($import->finished_at),
        ];
    }
}
