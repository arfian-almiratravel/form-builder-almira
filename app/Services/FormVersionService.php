<?php

namespace App\Services;

use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Models\Form;
use App\Models\FormCategory;
use App\Models\FormVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FormVersionService
{
    public function __construct(
        private readonly FormSchemaValidator $schemaValidator,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function createFormWithDefaultDraft(
        User $creator,
        string $name,
        ?int $categoryId = null,
        ?int $templateId = null,
    ): Form {
        return DB::transaction(function () use ($creator, $name, $categoryId, $templateId): Form {
            $category = $this->resolveCategory($categoryId);

            $form = Form::query()->create([
                'category_id' => $category->id,
                'name' => $name,
                'description' => null,
                'status' => FormStatus::Draft,
                'current_version_id' => null,
                'created_by' => $creator->id,
            ]);

            $this->createDefaultDraft($form);

            $this->activityLogger->log($creator, 'form_created', $form, [
                'form_id' => $form->id,
                'category_id' => $category->id,
                'category_name' => $category->name,
                'template_id' => $templateId,
            ]);

            return $form->refresh();
        });
    }

    private function resolveCategory(?int $categoryId): FormCategory
    {
        if ($categoryId !== null) {
            $category = FormCategory::query()->find($categoryId);

            if ($category === null || ! $category->is_active) {
                throw ValidationException::withMessages([
                    'category_id' => ['Kategori tidak tersedia.'],
                ]);
            }

            return $category;
        }

        $default = FormCategory::query()
            ->where('name', FormCategory::DEFAULT_NAME)
            ->first();

        if ($default === null) {
            $default = FormCategory::query()->create([
                'name' => FormCategory::DEFAULT_NAME,
                'sort_order' => 1,
                'is_active' => true,
            ]);
        }

        return $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultSchema(string $formName): array
    {
        return [
            'schemaVersion' => 1,
            'sections' => [
                [
                    'id' => 'sec_bagian_1',
                    'title' => 'Bagian 1',
                    'description' => null,
                    'fields' => [],
                ],
            ],
            'settings' => [
                'submitLabel' => 'Kirim',
                'successMessage' => 'Jawaban berhasil dikirim.',
                'submitRedirectEnabled' => false,
                'submitRedirectUrl' => null,
                'header' => [
                    'assetId' => null,
                    'title' => $formName,
                    'subtitle' => 'Silahkan isi dan lengkapi data dibawah ini',
                ],
                'theme' => [
                    'primaryColor' => '#1d4ed8',
                    'buttonTextColor' => '#ffffff',
                    'backgroundColor' => '#f3f4f6',
                    'surfaceColor' => '#ffffff',
                    'textColor' => '#111827',
                ],
                'footer' => [
                    'text' => 'PT. Almira Berkah Abadi',
                    'backgroundColor' => '#e87722',
                ],
            ],
        ];
    }

    public function createDefaultDraft(Form $form): FormVersion
    {
        return FormVersion::query()->create([
            'form_id' => $form->id,
            'version_no' => 1,
            'status' => FormVersionStatus::Draft,
            'schema' => $this->defaultSchema($form->name),
        ]);
    }

    public function workingDraft(Form $form): FormVersion
    {
        /** @var FormVersion $draft */
        $draft = FormVersion::query()
            ->where('form_id', $form->id)
            ->where('status', FormVersionStatus::Draft->value)
            ->orderByDesc('version_no')
            ->firstOrFail();

        return $draft;
    }

    public function publishedVersion(Form $form): ?FormVersion
    {
        if ($form->current_version_id === null) {
            return null;
        }

        return FormVersion::query()->find($form->current_version_id);
    }

    /**
     * @param  array<array-key, mixed>  $schema
     */
    public function saveDraft(Form $form, int $versionId, array $schema): FormVersion
    {
        return DB::transaction(function () use ($form, $versionId, $schema): FormVersion {
            /** @var Form $lockedForm */
            $lockedForm = Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail();

            if ($lockedForm->status === FormStatus::Archived) {
                throw ValidationException::withMessages([
                    'version_id' => ['Form yang diarsipkan tidak dapat diubah.'],
                ]);
            }

            /** @var FormVersion|null $version */
            $version = FormVersion::query()->whereKey($versionId)->lockForUpdate()->first();

            if (
                $version === null
                || $version->form_id !== $lockedForm->id
                || $version->status !== FormVersionStatus::Draft
            ) {
                throw ValidationException::withMessages([
                    'version_id' => ['Versi yang dipilih bukan versi draft milik form ini.'],
                ]);
            }

            $errors = $this->schemaValidator->validateForSaveDraft($schema, $lockedForm);

            if ($errors !== []) {
                throw ValidationException::withMessages(['schema' => $errors]);
            }

            $version->schema = $this->normalizeDraftSchema($schema);
            $version->save();

            return $version->refresh();
        });
    }

    /**
     * Convert null labels/keys produced by empty-string request normalization
     * back to empty strings so the stored draft matches docs/03 §7.1.
     *
     * @param  array<array-key, mixed>  $schema
     * @return array<array-key, mixed>
     */
    private function normalizeDraftSchema(array $schema): array
    {
        $sections = $schema['sections'] ?? null;

        if (! is_array($sections)) {
            return $schema;
        }

        foreach ($sections as $sectionIndex => $section) {
            if (! is_array($section)) {
                continue;
            }

            $fields = $section['fields'] ?? null;

            if (! is_array($fields)) {
                continue;
            }

            foreach ($fields as $fieldIndex => $field) {
                if (! is_array($field)) {
                    continue;
                }

                if (array_key_exists('label', $field) && $field['label'] === null) {
                    $field['label'] = '';
                }

                if (array_key_exists('key', $field) && $field['key'] === null) {
                    $field['key'] = '';
                }

                $fields[$fieldIndex] = $field;
            }

            $section['fields'] = $fields;
            $sections[$sectionIndex] = $section;
        }

        $schema['sections'] = $sections;

        return $schema;
    }

    public function createWorkingDraftFrom(FormVersion $published): FormVersion
    {
        return FormVersion::query()->create([
            'form_id' => $published->form_id,
            'version_no' => $published->version_no + 1,
            'status' => FormVersionStatus::Draft,
            'schema' => $published->schema,
        ]);
    }
}
