<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFormRequest;
use App\Http\Requests\Admin\StoreFormTemplateRequest;
use App\Http\Requests\Admin\UpdateFormTemplateRequest;
use App\Models\Form;
use App\Models\FormCategory;
use App\Models\FormTemplate;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\FormTemplateService;
use App\Support\Iso8601;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class FormTemplateController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(): Response
    {
        $templates = FormTemplate::query()
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $payload = [];

        foreach ($templates as $template) {
            $schema = $template->schema;
            $sections = is_array($schema['sections'] ?? null) ? $schema['sections'] : [];
            $fieldCount = 0;

            foreach ($sections as $section) {
                if (is_array($section) && is_array($section['fields'] ?? null)) {
                    $fieldCount += count($section['fields']);
                }
            }

            $payload[] = [
                'id' => $template->id,
                'name' => $template->name,
                'description' => $template->description,
                'sections_count' => count($sections),
                'fields_count' => $fieldCount,
                'updated_at' => Iso8601::utcRequired($template->updated_at ?? Carbon::now('UTC')),
            ];
        }

        return Inertia::render('admin/templates/index', [
            'templates' => $payload,
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function storeFromForm(
        StoreFormTemplateRequest $request,
        Form $form,
        FormTemplateService $service,
    ): RedirectResponse {
        $validated = $request->validated();

        /** @var string $name */
        $name = $validated['name'];
        $description = $validated['description'] ?? null;
        $actor = $this->actor($request);

        $template = $service->createFromForm(
            $form,
            $actor,
            $name,
            is_string($description) ? $description : null,
        );

        $this->activityLogger->log($actor, 'template_created', $template, [
            'template_id' => $template->id,
            'name' => $template->name,
            'source_form_id' => $form->id,
        ], $request->ip());

        return redirect()
            ->route('admin.templates.index')
            ->with('success', 'Template dibuat.');
    }

    public function useForm(
        StoreFormRequest $request,
        FormTemplate $template,
        FormTemplateService $service,
    ): RedirectResponse {
        $validated = $request->validated();

        /** @var string $name */
        $name = $validated['name'];
        $categoryId = isset($validated['category_id']) ? (int) $validated['category_id'] : null;
        $actor = $this->actor($request);

        $form = $service->createFormFromTemplate(
            $template,
            $actor,
            $name,
            $categoryId,
        );

        $this->activityLogger->log($actor, 'template_used', $template, [
            'template_id' => $template->id,
            'form_id' => $form->id,
        ], $request->ip());

        return redirect()->route('admin.forms.builder', $form);
    }

    public function update(UpdateFormTemplateRequest $request, FormTemplate $template): RedirectResponse
    {
        $validated = $request->validated();

        /** @var string $name */
        $name = $validated['name'];
        $description = $validated['description'] ?? null;
        $newDescription = is_string($description) && $description !== '' ? $description : null;
        $changed = [];

        if ($template->name !== $name) {
            $changed[] = 'name';
        }

        if ($template->description !== $newDescription) {
            $changed[] = 'description';
        }

        $template->update([
            'name' => $name,
            'description' => $newDescription,
        ]);

        $actor = $this->actor($request);

        $this->activityLogger->log($actor, 'template_updated', $template, [
            'template_id' => $template->id,
            'changed_fields' => $changed,
        ], $request->ip());

        return redirect()->back()->with('success', 'Template diperbarui.');
    }

    public function destroy(Request $request, FormTemplate $template): RedirectResponse
    {
        $templateId = $template->id;
        $templateName = $template->name;

        $template->delete();

        $this->activityLogger->log($this->actor($request), 'template_deleted', $template, [
            'template_id' => $templateId,
            'name' => $templateName,
        ], $request->ip());

        return redirect()->back()->with('success', 'Template dihapus.');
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

    private function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
