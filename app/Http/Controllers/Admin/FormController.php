<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FormStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeleteFormRequest;
use App\Http\Requests\Admin\PublishFormRequest;
use App\Http\Requests\Admin\SaveBuilderRequest;
use App\Http\Requests\Admin\StoreFormRequest;
use App\Http\Requests\Admin\UpdateFormCategoryAssignmentRequest;
use App\Models\Form;
use App\Models\FormCategory;
use App\Models\FormTemplate;
use App\Models\FormVersion;
use App\Models\User;
use App\Services\ActivityHistoryService;
use App\Services\ActivityLogger;
use App\Services\FormArchiver;
use App\Services\FormAssetService;
use App\Services\FormDeleter;
use App\Services\FormPublisher;
use App\Services\FormTemplateService;
use App\Services\FormVersionService;
use App\Support\Iso8601;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class FormController extends Controller
{
    public function __construct(
        private readonly FormAssetService $assetService,
        private readonly FormTemplateService $templateService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $forms = Form::query()
            ->with(['currentVersion', 'category'])
            ->withCount([
                'submissions',
                'submissions as all_submissions_count' => static function ($query): void {
                    $query->withTrashed();
                },
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $payload = $forms->map(fn (Form $form): array => [
            'id' => $form->id,
            'slug' => $form->slug,
            'name' => $form->name,
            'category' => [
                'id' => $form->category->id,
                'name' => $form->category->name,
            ],
            'status' => $form->status->value,
            'published_version_no' => $form->currentVersion?->version_no,
            'published_revision_no' => $form->currentVersion?->revision_no,
            'submissions_count' => (int) ($form->submissions_count ?? 0),
            'can_delete' => in_array($form->status, [FormStatus::Draft, FormStatus::Archived], true)
                && (int) ($form->all_submissions_count ?? 0) === 0,
            'updated_at' => Iso8601::utcRequired($form->updated_at ?? Carbon::now('UTC')),
        ])->all();

        return Inertia::render('admin/forms/index', [
            'forms' => $payload,
            'categories' => $this->categoryOptions(),
            'templates' => $user instanceof User && $user->hasPermission(PermissionCatalog::FORMS_TEMPLATES_MANAGE)
                ? $this->templateOptions()
                : [],
        ]);
    }

    public function store(StoreFormRequest $request, FormVersionService $versionService): RedirectResponse
    {
        $validated = $request->validated();

        /** @var string $name */
        $name = $validated['name'];
        $categoryId = isset($validated['category_id']) ? (int) $validated['category_id'] : null;
        $templateId = isset($validated['template_id']) && $validated['template_id'] !== ''
            ? (int) $validated['template_id']
            : null;
        $actor = $this->actor($request);

        if ($templateId !== null && ! $actor->hasPermission(PermissionCatalog::FORMS_TEMPLATES_MANAGE)) {
            abort(403);
        }

        if ($templateId !== null) {
            $template = FormTemplate::query()->findOrFail($templateId);
            $form = $this->templateService->createFormFromTemplate($template, $actor, $name, $categoryId);
        } else {
            $form = $versionService->createFormWithDefaultDraft($actor, $name, $categoryId);
        }

        return redirect()->route('admin.forms.builder', $form);
    }

    public function builder(
        Form $form,
        FormVersionService $versionService,
        Request $request,
        ActivityHistoryService $historyService,
    ): Response {
        $draft = $versionService->workingDraft($form);
        $published = $versionService->publishedVersion($form);
        $form->loadMissing('category');

        $props = [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'description' => $form->description,
                'category' => [
                    'id' => $form->category->id,
                    'name' => $form->category->name,
                ],
                'status' => $form->status->value,
                'current_version_id' => $form->current_version_id,
                'published_version_no' => $published?->version_no,
                'published_revision_no' => $published?->revision_no,
            ],
            'version' => $this->versionPayload($draft),
            'assets' => $this->assetsPayload($form),
            'categories' => $this->categoryOptions(),
        ];

        $viewer = $request->user();

        if ($viewer instanceof User && $viewer->hasPermission(PermissionCatalog::HISTORY_VIEW)) {
            $props['history'] = $historyService->timelineFor($form, $viewer);
        }

        return Inertia::render('admin/forms/builder', $props);
    }

    public function save(SaveBuilderRequest $request, Form $form, FormVersionService $versionService): JsonResponse
    {
        $validated = $request->validated();

        /** @var array<array-key, mixed> $schema */
        $schema = is_array($validated['schema'] ?? null) ? $validated['schema'] : [];

        $version = $versionService->saveDraft(
            $form,
            (int) $validated['version_id'],
            $schema,
        );

        $actor = $this->actor($request);
        $stats = $this->schemaStats($schema);

        $this->activityLogger->log($actor, 'form_draft_saved', $form, [
            'form_id' => $form->id,
            'version_id' => $version->id,
            'version_no' => $version->version_no,
            'sections_count' => $stats['sections_count'],
            'fields_count' => $stats['fields_count'],
        ], $request->ip());

        return response()->json([
            'data' => [
                'version' => $this->versionPayload($version),
            ],
        ]);
    }

    public function publish(PublishFormRequest $request, Form $form, FormPublisher $publisher): JsonResponse
    {
        $validated = $request->validated();

        $result = $publisher->publish(
            $form,
            (int) $validated['version_id'],
            $this->actor($request),
            $request->ip(),
        );

        return response()->json(['data' => $result]);
    }

    public function updateCategory(UpdateFormCategoryAssignmentRequest $request, Form $form): JsonResponse
    {
        $validated = $request->validated();

        /** @var FormCategory $category */
        $category = FormCategory::query()->findOrFail((int) $validated['category_id']);

        $previousCategoryId = $form->category_id;

        if ($previousCategoryId !== $category->id) {
            $previousCategory = FormCategory::query()->find($previousCategoryId);

            $form->category_id = $category->id;
            $form->save();

            $this->activityLogger->log($this->actor($request), 'form_category_changed', $form, [
                'form_id' => $form->id,
                'from_category_id' => $previousCategoryId,
                'from_category_name' => $previousCategory?->name,
                'to_category_id' => $category->id,
                'to_category_name' => $category->name,
            ], $request->ip());
        }

        return response()->json([
            'data' => [
                'form' => [
                    'id' => $form->id,
                    'category' => [
                        'id' => $category->id,
                        'name' => $category->name,
                    ],
                ],
            ],
        ]);
    }

    public function destroy(DeleteFormRequest $request, Form $form, FormDeleter $deleter): RedirectResponse
    {
        $deleter->deleteDraft($form, $this->actor($request), $request->ip());

        return redirect()
            ->route('admin.forms.index')
            ->with('success', 'Form dihapus permanen.');
    }

    public function archive(Request $request, Form $form, FormArchiver $archiver): JsonResponse
    {
        $archived = $archiver->archive($form, $this->actor($request), $request->ip());

        return response()->json([
            'data' => [
                'form' => [
                    'id' => $archived->id,
                    'status' => $archived->status->value,
                ],
            ],
        ]);
    }

    public function preview(Form $form, FormVersionService $versionService): Response
    {
        $draft = $versionService->workingDraft($form);

        return Inertia::render('admin/forms/preview', [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
            ],
            'version' => [
                'id' => $draft->id,
                'version_no' => $draft->version_no,
                'status' => 'draft',
                'schema' => $draft->schema,
            ],
            'assets' => $this->assetsPayload($form),
            'preview' => true,
        ]);
    }

    /**
     * @return array{id: int, version_no: int, status: string, schema: array<string, mixed>, updated_at: string}
     */
    private function versionPayload(FormVersion $version): array
    {
        return [
            'id' => $version->id,
            'version_no' => $version->version_no,
            'status' => 'draft',
            'schema' => $version->schema,
            'updated_at' => Iso8601::utcRequired($version->updated_at ?? Carbon::now('UTC')),
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function templateOptions(): array
    {
        $options = [];

        foreach (
            FormTemplate::query()
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name']) as $template
        ) {
            $options[] = [
                'id' => $template->id,
                'name' => $template->name,
            ];
        }

        return $options;
    }

    /**
     * @return list<array{id: int, name: string, is_active: bool}>
     */
    private function categoryOptions(): array
    {
        $options = [];

        foreach (
            FormCategory::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name', 'is_active']) as $category
        ) {
            $options[] = [
                'id' => $category->id,
                'name' => $category->name,
                'is_active' => $category->is_active,
            ];
        }

        return $options;
    }

    /**
     * @return list<array{id: int, url: string, name: string, mime_type: string, size_bytes: int}>
     */
    private function assetsPayload(Form $form): array
    {
        $payload = [];

        foreach ($form->assets()->get() as $asset) {
            $payload[] = $this->assetService->payload($asset);
        }

        return $payload;
    }

    /**
     * @param  array<array-key, mixed>  $schema
     * @return array{sections_count: int, fields_count: int}
     */
    private function schemaStats(array $schema): array
    {
        $sections = is_array($schema['sections'] ?? null) ? $schema['sections'] : [];
        $fieldsCount = 0;

        foreach ($sections as $section) {
            if (is_array($section) && is_array($section['fields'] ?? null)) {
                $fieldsCount += count($section['fields']);
            }
        }

        return [
            'sections_count' => count($sections),
            'fields_count' => $fieldsCount,
        ];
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
