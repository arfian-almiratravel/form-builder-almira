<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AnalyzeFormImportRequest;
use App\Http\Requests\Admin\StoreFormImportRequest;
use App\Models\FormCategory;
use App\Models\SubmissionImport;
use App\Models\User;
use App\Services\SubmissionImport\FormImportService;
use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FormImportController extends Controller
{
    public function __construct(private readonly FormImportService $formImportService) {}

    public function index(Request $request): Response
    {
        return Inertia::render('admin/forms/import', $this->pageProps(null));
    }

    public function analyze(AnalyzeFormImportRequest $request): RedirectResponse
    {
        $actor = $this->actor($request);
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'file' => ['File import tidak valid.'],
            ]);
        }

        $token = $this->formImportService->analyzeUpload($file, $actor);

        return redirect()
            ->route('admin.forms.import.review', ['token' => $token])
            ->with('success', 'File berhasil dianalisis. Periksa field form yang akan dibuat.');
    }

    public function review(Request $request, string $token): Response|RedirectResponse
    {
        $wizard = $this->formImportService->resolveWizard($token);

        if ($wizard === null) {
            return redirect()
                ->route('admin.forms.import.index')
                ->with('error', 'File import sementara tidak ditemukan atau sudah kedaluwarsa. Unggah ulang file.');
        }

        return Inertia::render('admin/forms/import', $this->pageProps($this->formImportService->presentWizard($wizard)));
    }

    public function store(StoreFormImportRequest $request, string $token): RedirectResponse
    {
        $actor = $this->actor($request);
        $validated = $request->validated();
        $action = $validated['action'];

        if (
            $action === 'publish_import'
            && (
                ! $actor->hasPermission(PermissionCatalog::FORMS_PUBLISH)
                || ! $actor->hasPermission(PermissionCatalog::SUBMISSIONS_IMPORT)
            )
        ) {
            abort(403);
        }

        $result = $this->formImportService->createFromWizard($token, $validated, $actor);

        if ($result['action'] === 'publish_import') {
            $import = $result['import'];

            if (! $import instanceof SubmissionImport) {
                throw new \RuntimeException('Submission import tidak terbentuk.');
            }

            return redirect()
                ->route('submissions.import.mapping', $import)
                ->with('success', 'Form berhasil dibuat dan dipublikasikan. Periksa mapping kolom lalu mulai import.');
        }

        return redirect()
            ->route('admin.forms.builder', $result['form'])
            ->with('success', 'Form draft berhasil dibuat dari import data. Lengkapi lalu publish sebelum menjalankan import data.');
    }

    /**
     * @param  array<string, mixed>|null  $wizard
     * @return array<string, mixed>
     */
    private function pageProps(?array $wizard): array
    {
        $categories = [];
        $defaultCategoryId = null;

        foreach (
            FormCategory::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name', 'is_active']) as $category
        ) {
            $categories[] = [
                'id' => $category->id,
                'name' => $category->name,
                'is_active' => $category->is_active,
            ];

            if ($defaultCategoryId === null && $category->name === FormCategory::DEFAULT_NAME) {
                $defaultCategoryId = $category->id;
            }
        }

        if ($defaultCategoryId === null && $categories !== []) {
            $defaultCategoryId = $categories[0]['id'];
        }

        return [
            'wizard' => $wizard,
            'categories' => $categories,
            'default_category_id' => $defaultCategoryId,
            'allowed_field_types' => FormImportService::ALLOWED_FIELD_TYPES,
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
