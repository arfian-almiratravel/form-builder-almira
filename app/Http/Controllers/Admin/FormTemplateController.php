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
use App\Services\FormTemplateService;
use App\Support\Iso8601;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class FormTemplateController extends Controller
{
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

        $service->createFromForm(
            $form,
            $this->actor($request),
            $name,
            is_string($description) ? $description : null,
        );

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

        $form = $service->createFormFromTemplate(
            $template,
            $this->actor($request),
            $name,
            $categoryId,
        );

        return redirect()->route('admin.forms.builder', $form);
    }

    public function update(UpdateFormTemplateRequest $request, FormTemplate $template): RedirectResponse
    {
        $validated = $request->validated();

        /** @var string $name */
        $name = $validated['name'];
        $description = $validated['description'] ?? null;

        $template->update([
            'name' => $name,
            'description' => is_string($description) && $description !== '' ? $description : null,
        ]);

        return redirect()->back()->with('success', 'Template diperbarui.');
    }

    public function destroy(FormTemplate $template): RedirectResponse
    {
        $template->delete();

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
