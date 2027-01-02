<?php

namespace App\Http\Controllers;

use App\Enums\FieldType;
use App\Enums\FormStatus;
use App\Enums\RegionLevel;
use App\Http\Requests\FormSubmissionIndexRequest;
use App\Http\Requests\SubmissionExportRequest;
use App\Http\Requests\SubmissionIndexRequest;
use App\Http\Requests\UpdateSubmissionRecordingRequest;
use App\Http\Requests\UpdateSubmissionRequest;
use App\Models\File;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\PaymentSetting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\ActivityHistoryService;
use App\Services\ActivityLogger;
use App\Services\FileStorageService;
use App\Services\FormSchemaReader;
use App\Services\GoogleSheetSyncDispatcher;
use App\Services\RegionService;
use App\Services\SubmissionDiffService;
use App\Services\SubmissionExporter;
use App\Services\SubmissionRecordingService;
use App\Services\SubmissionResponseTable;
use App\Services\SubmissionRevisionService;
use App\Support\Iso8601;
use App\Support\PermissionCatalog;
use App\Support\SubmissionFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class SubmissionController extends Controller
{
    public function __construct(
        private readonly FormSchemaReader $reader,
        private readonly FileStorageService $fileStorage,
        private readonly SubmissionDiffService $diffService,
        private readonly SubmissionRevisionService $revisionService,
        private readonly SubmissionExporter $exporter,
        private readonly SubmissionResponseTable $responseTable,
        private readonly ActivityLogger $activityLogger,
        private readonly GoogleSheetSyncDispatcher $sheetSyncDispatcher,
        private readonly RegionService $regions,
    ) {}

    public function index(SubmissionIndexRequest $request): Response
    {
        $filters = SubmissionFilters::fromValidated($request->validated());

        /** @var Builder<Submission> $query */
        $query = Submission::query()->with(['form', 'formVersion', 'creator', 'lastEditor']);
        $filters->apply($query);

        $paginator = $query
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        /** @var list<Submission> $items */
        $items = array_values($paginator->items());
        $rows = [];

        foreach ($items as $submission) {
            $rows[] = [
                'id' => $submission->id,
                'form_id' => $submission->form_id,
                'form_slug' => $submission->form->slug,
                'form_name' => $submission->form->name,
                'form_version_no' => $submission->formVersion->revision_no ?? $submission->formVersion->version_no,
                'created_by' => [
                    'id' => $submission->creator?->id,
                    'name' => $submission->respondentDisplayName(),
                ],
                'submitted_at' => Iso8601::utcRequired($submission->submitted_at),
                'current_revision_no' => $submission->current_revision_no,
                'last_edited_at' => Iso8601::utc($submission->last_edited_at),
                'last_edited_by' => $submission->lastEditor !== null ? [
                    'id' => $submission->lastEditor->id,
                    'name' => $submission->lastEditor->name,
                ] : null,
                'is_deleted' => $submission->trashed(),
                'deleted_at' => Iso8601::utc($submission->deleted_at),
                'is_recorded' => $submission->recorded_at !== null,
            ];
        }

        return Inertia::render('submissions/index', [
            'filters' => $filters->toArray(),
            'formOptions' => $this->formOptions(),
            'userOptions' => $this->userOptions(),
            'chart' => $this->formChartPayload($filters),
            'submissions' => [
                'data' => $rows,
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

    /**
     * Aggregate filtered submissions per form for the bar chart. Uses the same
     * filters as the table, but when both date filters are empty defaults to
     * the last 30 days (Asia/Jakarta). Includes all filtered rows, not just the
     * current table page.
     *
     * @return array{
     *     period: array{date_from: string|null, date_to: string|null, is_default: bool},
     *     data: list<array{form_id: int, form_name: string, total: int}>,
     *     total: int
     * }
     */
    private function formChartPayload(SubmissionFilters $filters): array
    {
        $chartFilters = $filters->withDefaultPeriodIfEmpty();

        /** @var Builder<Submission> $chartQuery */
        $chartQuery = Submission::query();
        $chartFilters->apply($chartQuery);

        $rows = $chartQuery
            ->selectRaw('submissions.form_id as form_id, COUNT(*) as total')
            ->groupBy('submissions.form_id')
            ->orderByDesc('total')
            ->get();

        $formIds = [];
        $countsByForm = [];

        foreach ($rows as $row) {
            $formId = (int) $row->getAttribute('form_id');
            $formIds[] = $formId;
            $countsByForm[$formId] = (int) $row->getAttribute('total');
        }

        $formNames = $formIds === []
            ? collect()
            : Form::query()->whereIn('id', $formIds)->pluck('name', 'id');

        $data = [];

        foreach ($countsByForm as $formId => $count) {
            $data[] = [
                'form_id' => $formId,
                'form_name' => (string) ($formNames->get($formId) ?? 'Form #'.$formId),
                'total' => $count,
            ];
        }

        usort($data, static function (array $a, array $b): int {
            return $b['total'] <=> $a['total']
                ?: strcmp($a['form_name'], $b['form_name']);
        });

        return [
            'period' => [
                'date_from' => $chartFilters->dateFrom,
                'date_to' => $chartFilters->dateTo,
                'is_default' => $filters->dateFrom === null && $filters->dateTo === null,
            ],
            'data' => $data,
            'total' => array_sum(array_column($data, 'total')),
        ];
    }

    /**
     * Per-form responses page: same submission list scoped to one form with
     * dynamic answer columns (Tally-like Responses tab).
     */
    public function formIndex(FormSubmissionIndexRequest $request, Form $form): Response
    {
        $user = $this->actor($request);

        if ($form->status === FormStatus::Draft && ! $user->hasPermission(PermissionCatalog::FORMS_MANAGE)) {
            abort(404);
        }

        $validated = $request->validated();
        $validated['form_id'] = $form->id;
        $filters = SubmissionFilters::fromValidated($validated);

        /** @var Builder<Submission> $query */
        $query = Submission::query()->with(['formVersion', 'creator', 'lastEditor']);
        $filters->apply($query);

        $paginator = $query
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        /** @var list<Submission> $items */
        $items = array_values($paginator->items());
        $columns = $this->responseTable->columns($form->id);
        $valuesBySubmission = $this->responseTable->values($items, $columns);

        $rows = [];

        foreach ($items as $submission) {
            $rows[] = [
                'id' => $submission->id,
                'created_by' => [
                    'id' => $submission->creator?->id,
                    'name' => $submission->respondentDisplayName(),
                ],
                'submitted_at' => Iso8601::utcRequired($submission->submitted_at),
                'current_revision_no' => $submission->current_revision_no,
                'last_edited_at' => Iso8601::utc($submission->last_edited_at),
                'last_edited_by' => $submission->lastEditor !== null ? [
                    'id' => $submission->lastEditor->id,
                    'name' => $submission->lastEditor->name,
                ] : null,
                'is_deleted' => $submission->trashed(),
                'deleted_at' => Iso8601::utc($submission->deleted_at),
                'is_recorded' => $submission->recorded_at !== null,
                'values' => (object) ($valuesBySubmission[$submission->id] ?? []),
            ];
        }

        $form->loadMissing(['currentVersion', 'category']);

        return Inertia::render('forms/submissions/index', [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'status' => $form->status->value,
                'published_version_no' => $form->currentVersion?->version_no,
                'category' => [
                    'id' => $form->category->id,
                    'name' => $form->category->name,
                ],
            ],
            'filters' => [
                'created_by' => $filters->createdBy,
                'date_from' => $filters->dateFrom,
                'date_to' => $filters->dateTo,
                'trashed' => $filters->trashed,
            ],
            'userOptions' => $this->userOptions(),
            'columns' => $columns,
            'submissions' => [
                'data' => $rows,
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

    public function export(SubmissionExportRequest $request): SymfonyResponse
    {
        $user = $this->actor($request);
        $validated = $request->validated();
        $filters = SubmissionFilters::fromValidated($validated);
        $formatValue = $validated['format'] ?? 'xlsx';
        $format = is_string($formatValue) && $formatValue === 'csv' ? 'csv' : 'xlsx';

        $data = $this->exporter->build($filters);
        $formId = $filters->formId ?? 0;
        $timestamp = Carbon::now('Asia/Jakarta')->format('Ymd-His');
        $filename = "submissions-form-{$formId}-{$timestamp}.{$format}";

        $form = $filters->formId !== null ? Form::query()->find($filters->formId) : null;

        $this->activityLogger->log(
            $user,
            'submission_exported',
            $form,
            [
                'form_id' => $formId,
                'format' => $format,
                'exported_rows' => $data['rows_count'],
                'filters_count' => $filters->count(),
            ],
            $request->ip(),
        );

        if ($format === 'csv') {
            return response()->streamDownload(
                function () use ($data): void {
                    echo $this->exporter->toCsv($data);
                },
                $filename,
                [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Cache-Control' => 'private, no-store',
                ],
            );
        }

        $content = $this->exporter->toXlsx($data);

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function show(
        Request $request,
        Submission $submission,
        ActivityHistoryService $historyService,
    ): Response {
        $user = $this->actor($request);

        if ($submission->trashed() && ! $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE)) {
            abort(404);
        }

        Gate::authorize('view', $submission);

        $submission->load(['form', 'formVersion', 'creator', 'lastEditor', 'recordedBy']);

        $version = $submission->formVersion;
        $schema = $version->schema;

        $revisions = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->with('editor')
            ->orderBy('revision_no')
            ->get();

        $currentRevision = $revisions->firstWhere('revision_no', $submission->current_revision_no)
            ?? $revisions->last();

        $answers = $currentRevision !== null ? $currentRevision->answers : [];
        $fallbackLabels = $this->fallbackLabels($submission->form_id);
        $revisionsByNo = $revisions->keyBy('revision_no');

        $revisionsPayload = [];

        foreach ($revisions->sortByDesc('revision_no')->values() as $revision) {
            $changes = [];

            if ($revision->revision_no > 1) {
                $previous = $revisionsByNo->get($revision->revision_no - 1);
                /** @var array<array-key, mixed> $before */
                $before = $previous !== null ? $previous->answers : [];
                /** @var array<array-key, mixed> $after */
                $after = $revision->answers;

                $changes = $this->diffService->diff($schema, $before, $after, $fallbackLabels);
            }

            $editor = $revision->editor;

            $revisionsPayload[] = [
                'revision_no' => $revision->revision_no,
                'edited_by' => $editor !== null ? [
                    'id' => $editor->id,
                    'name' => $editor->name,
                ] : null,
                'created_at' => Iso8601::utcRequired($revision->created_at ?? $submission->submitted_at),
                'change_reason' => $revision->change_reason,
                'changes' => $changes,
            ];
        }

        $files = $this->filesPayload($answers, $schema);
        $regionNames = $this->regionNamesPayload($answers, $schema);

        $props = [
            'submission' => [
                'id' => $submission->id,
                'form_id' => $submission->form_id,
                'form_name' => $submission->form->name,
                'created_by' => [
                    'id' => $submission->creator?->id,
                    'name' => $submission->respondentDisplayName(),
                ],
                'submitted_at' => Iso8601::utcRequired($submission->submitted_at),
                'current_revision_no' => $submission->current_revision_no,
                'last_edited_by' => $submission->lastEditor !== null ? [
                    'id' => $submission->lastEditor->id,
                    'name' => $submission->lastEditor->name,
                ] : null,
                'last_edited_at' => Iso8601::utc($submission->last_edited_at),
                'deleted_at' => Iso8601::utc($submission->deleted_at),
                'recorded_at' => Iso8601::utc($submission->recorded_at),
                'recorded_by' => $submission->recordedBy !== null ? [
                    'id' => $submission->recordedBy->id,
                    'name' => $submission->recordedBy->name,
                ] : null,
                'submitter_ip' => $submission->submitter_ip,
                'submitter_user_agent' => $submission->submitter_user_agent,
                'submitter_page_url' => $submission->submitter_page_url,
            ],
            'schema' => $schema,
            'answers' => $answers === [] ? (object) [] : $answers,
            'files' => $files === [] ? (object) [] : $files,
            'regionNames' => $regionNames === [] ? (object) [] : $regionNames,
            'revisions' => $revisionsPayload,
        ];

        if ($user->hasPermission(PermissionCatalog::HISTORY_VIEW)) {
            $props['history'] = $historyService->timelineFor($submission, $user);
        }

        return Inertia::render('submissions/show', $props);
    }

    public function edit(Request $request, Submission $submission): Response|RedirectResponse
    {
        if ($submission->trashed()) {
            return redirect()
                ->route('submissions.show', $submission)
                ->with('error', SubmissionRevisionService::TRASHED_MESSAGE);
        }

        Gate::authorize('update', $submission);

        $submission->load(['form', 'formVersion', 'creator']);

        $version = $submission->formVersion;
        $schema = $version->schema;

        $currentRevision = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', $submission->current_revision_no)
            ->first();

        $answers = $currentRevision !== null ? $currentRevision->answers : [];
        $files = $this->filesPayload($answers, $schema);

        return Inertia::render('submissions/edit', [
            'submission' => [
                'id' => $submission->id,
                'form_id' => $submission->form_id,
                'form_name' => $submission->form->name,
                'form_version_id' => $submission->form_version_id,
                'form_version_no' => $version->revision_no ?? $version->version_no,
                'current_revision_no' => $submission->current_revision_no,
                'created_by' => [
                    'id' => $submission->creator?->id,
                    'name' => $submission->respondentDisplayName(),
                ],
                'submitted_at' => Iso8601::utcRequired($submission->submitted_at),
            ],
            'schema' => $schema,
            'answers' => $answers === [] ? (object) [] : $answers,
            'files' => $files === [] ? (object) [] : $files,
            'paymentInfo' => PaymentSetting::current()->publicPayload(),
            'base_revision_no' => $submission->current_revision_no,
        ]);
    }

    public function update(UpdateSubmissionRequest $request, Submission $submission): RedirectResponse
    {
        $user = $this->actor($request);
        $validated = $request->validated();
        $answers = is_array($validated['answers'] ?? null) ? $validated['answers'] : [];
        $baseRevisionNo = (int) $validated['base_revision_no'];
        $changeReasonValue = $validated['change_reason'] ?? null;
        $changeReason = is_string($changeReasonValue) ? $changeReasonValue : null;

        $this->revisionService->update(
            $submission,
            $user,
            $answers,
            $baseRevisionNo,
            $changeReason,
            $request->ip(),
        );

        return redirect()
            ->route('submissions.show', $submission)
            ->with('success', 'Perubahan tersimpan sebagai revisi baru.');
    }

    public function updateRecording(
        UpdateSubmissionRecordingRequest $request,
        Submission $submission,
        SubmissionRecordingService $recordingService,
    ): RedirectResponse {
        $user = $this->actor($request);

        if ($submission->trashed() && ! $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE)) {
            abort(404);
        }

        Gate::authorize('view', $submission);

        $recorded = (bool) $request->validated()['recorded'];
        $recordingService->setRecorded($submission, $recorded, $user, $request->ip());

        return redirect()->back()->with(
            'success',
            $recorded
                ? 'Submission ditandai Sudah Dicatat.'
                : 'Submission ditandai Belum Dicatat.',
        );
    }

    public function destroy(Request $request, Submission $submission): RedirectResponse
    {
        $user = $this->actor($request);

        Gate::authorize('delete', $submission);

        $deleted = DB::transaction(function () use ($submission, $user, $request): bool {
            /** @var Submission|null $locked */
            $locked = Submission::withTrashed()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                abort(404);
            }

            if ($locked->trashed()) {
                return false;
            }

            $locked->delete();

            $this->activityLogger->log(
                $user,
                'submission_deleted',
                $locked,
                [
                    'form_id' => $locked->form_id,
                    'submission_id' => $locked->id,
                ],
                $request->ip(),
            );

            return true;
        });

        if (! $deleted) {
            return redirect()->back()->with('info', 'Submission sudah berada di sampah.');
        }

        $this->sheetSyncDispatcher->dispatchSubmission($submission->form_id, $submission->id);

        return redirect()
            ->route('submissions.index')
            ->with('success', 'Submission dipindahkan ke sampah.');
    }

    public function restore(Request $request, Submission $submission): RedirectResponse
    {
        $user = $this->actor($request);

        Gate::authorize('restore', $submission);

        $restored = DB::transaction(function () use ($submission, $user, $request): bool {
            /** @var Submission|null $locked */
            $locked = Submission::withTrashed()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                abort(404);
            }

            if (! $locked->trashed()) {
                return false;
            }

            $locked->restore();

            $this->activityLogger->log(
                $user,
                'submission_restored',
                $locked,
                [
                    'form_id' => $locked->form_id,
                    'submission_id' => $locked->id,
                ],
                $request->ip(),
            );

            return true;
        });

        if (! $restored) {
            return redirect()->back()->with('info', 'Submission tidak berada di sampah.');
        }

        $this->sheetSyncDispatcher->dispatchSubmission($submission->form_id, $submission->id);

        return redirect()->back()->with('success', 'Submission dipulihkan.');
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function formOptions(): array
    {
        $forms = Form::query()
            ->where(function (Builder $query): void {
                $query
                    ->where('status', FormStatus::Published->value)
                    ->orWhereHas('submissions', function (Builder $submissions): void {
                        $submissions->withTrashed();
                    });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $options = [];

        foreach ($forms as $form) {
            $options[] = ['id' => $form->id, 'name' => $form->name];
        }

        return $options;
    }

    /**
     * Active users plus any user who has ever created a submission (so
     * historical/inactive creators remain filterable), ordered by name.
     *
     * @return list<array{id: int, name: string}>
     */
    private function userOptions(): array
    {
        $users = User::query()
            ->where(function (Builder $query): void {
                $query
                    ->where('is_active', true)
                    ->orWhereIn('id', Submission::withTrashed()->select('created_by'));
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $options = [];

        foreach ($users as $user) {
            $options[] = ['id' => $user->id, 'name' => $user->name];
        }

        return $options;
    }

    /**
     * Map level => [code => name] for region_select answers in the active
     * revision so the detail page can display region names (fallback code).
     *
     * @param  array<string, mixed>  $answers
     * @param  array<array-key, mixed>  $schema
     * @return array<string, array<string, string>>
     */
    private function regionNamesPayload(array $answers, array $schema): array
    {
        /** @var array<string, list<string>> $codesByLevel */
        $codesByLevel = [];

        foreach ($this->reader->answerableFields($schema) as $fieldId => $field) {
            if ($this->reader->typeOf($field) !== FieldType::RegionSelect) {
                continue;
            }

            $levelValue = $field['level'] ?? null;

            if (! is_string($levelValue) || RegionLevel::tryFrom($levelValue) === null) {
                continue;
            }

            $value = $answers[$fieldId] ?? null;

            if (! is_string($value)) {
                continue;
            }

            $code = trim($value);

            if ($code !== '') {
                $codesByLevel[$levelValue][] = $code;
            }
        }

        $result = [];

        foreach ($codesByLevel as $levelValue => $codes) {
            $level = RegionLevel::tryFrom($levelValue);

            if ($level === null) {
                continue;
            }

            $names = $this->regions->namesFor($level, $codes);

            if ($names !== []) {
                $result[$levelValue] = $names;
            }
        }

        return $result;
    }

    /**
     * Map of referenced active-answer file IDs => FileMeta.
     *
     * @param  array<string, mixed>  $answers
     * @param  array<array-key, mixed>  $schema
     * @return array<int, array{id: int, original_name: string, mime_type: string, size_bytes: int, preview_url: string, download_url: string}>
     */
    private function filesPayload(array $answers, array $schema): array
    {
        $ids = [];

        foreach ($this->reader->answerableFields($schema) as $fieldId => $field) {
            if ($this->reader->typeOf($field) !== FieldType::FileUpload) {
                continue;
            }

            $value = $answers[$fieldId] ?? null;

            if (! is_array($value)) {
                continue;
            }

            foreach ($value as $item) {
                if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                    $ids[] = (int) $item;
                }
            }
        }

        if ($ids === []) {
            return [];
        }

        $files = File::query()->whereIn('id', array_values(array_unique($ids)))->get();
        $payload = [];

        foreach ($files as $file) {
            $payload[(string) $file->id] = $this->fileStorage->meta($file);
        }

        return $payload;
    }

    /**
     * Best-effort labels for fields removed from the submission's schema,
     * collected from other versions of the same form.
     *
     * @return array<string, string>
     */
    private function fallbackLabels(int $formId): array
    {
        $labels = [];

        $versions = FormVersion::query()
            ->where('form_id', $formId)
            ->orderByDesc('version_no')
            ->orderByDesc('id')
            ->get();

        foreach ($versions as $version) {
            foreach ($this->reader->fields($version->schema) as $field) {
                $id = $field['id'] ?? null;
                $label = $field['label'] ?? null;

                if (is_string($id) && is_string($label) && $label !== '' && ! isset($labels[$id])) {
                    $labels[$id] = $label;
                }
            }
        }

        return $labels;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
