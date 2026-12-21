<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFormCategoryRequest;
use App\Http\Requests\Admin\UpdateFormCategoryRequest;
use App\Models\FormCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FormCategoryController extends Controller
{
    public function index(): Response
    {
        $categories = FormCategory::query()
            ->withCount('forms')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $payload = [];

        foreach ($categories as $category) {
            $payload[] = [
                'id' => $category->id,
                'name' => $category->name,
                'sort_order' => $category->sort_order,
                'is_active' => $category->is_active,
                'forms_count' => (int) ($category->forms_count ?? 0),
            ];
        }

        return Inertia::render('admin/categories/index', [
            'categories' => $payload,
        ]);
    }

    public function store(StoreFormCategoryRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        FormCategory::query()->create([
            'name' => (string) $validated['name'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return redirect()->back()->with('success', 'Kategori dibuat.');
    }

    public function update(UpdateFormCategoryRequest $request, FormCategory $category): RedirectResponse
    {
        $validated = $request->validated();
        $nextActive = (bool) $validated['is_active'];

        if ($category->is_active && ! $nextActive) {
            $activeCount = FormCategory::query()->where('is_active', true)->count();

            if ($activeCount <= 1) {
                throw ValidationException::withMessages([
                    'is_active' => ['Minimal satu kategori aktif harus tersedia.'],
                ]);
            }
        }

        $category->update([
            'name' => (string) $validated['name'],
            'sort_order' => (int) $validated['sort_order'],
            'is_active' => $nextActive,
        ]);

        return redirect()->back()->with('success', 'Kategori diperbarui.');
    }
}
