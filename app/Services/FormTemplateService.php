<?php

namespace App\Services;

use App\Models\Form;
use App\Models\FormAsset;
use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class FormTemplateService
{
    public function __construct(
        private readonly FormVersionService $versionService,
        private readonly FormAssetService $assetService,
    ) {}

    public function createFromForm(
        Form $form,
        User $creator,
        string $name,
        ?string $description = null,
    ): FormTemplate {
        $draft = $this->versionService->workingDraft($form);

        /** @var array<string, mixed> $schema */
        $schema = $draft->schema;

        return FormTemplate::query()->create([
            'name' => $name,
            'description' => $description !== null && trim($description) !== '' ? trim($description) : null,
            'schema' => $schema,
            'created_by' => $creator->id,
        ]);
    }

    public function createFormFromTemplate(
        FormTemplate $template,
        User $creator,
        string $name,
        ?int $categoryId = null,
    ): Form {
        return DB::transaction(function () use ($template, $creator, $name, $categoryId): Form {
            $form = $this->versionService->createFormWithDefaultDraft($creator, $name, $categoryId, $template->id);
            $draft = $this->versionService->workingDraft($form);

            /** @var array<string, mixed> $schema */
            $schema = $template->schema;

            $schema = $this->copyTemplateAssets($form, $creator, $schema);

            if (! isset($schema['settings']) || ! is_array($schema['settings'])) {
                $schema['settings'] = [];
            }

            if (! isset($schema['settings']['header']) || ! is_array($schema['settings']['header'])) {
                $schema['settings']['header'] = [];
            }

            $schema['settings']['header']['title'] = $name;

            $draft->schema = $schema;
            $draft->save();

            return $form->refresh();
        });
    }

    /**
     * Salin aset yang direferensikan schema template ke form baru dan
     * ganti semua assetId di schema ke ID aset baru.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function copyTemplateAssets(
        Form $targetForm,
        User $uploader,
        array $schema,
    ): array {
        /** @var array<int, true> $assetIds */
        $assetIds = [];
        $this->collectAssetIds($schema, $assetIds);

        if ($assetIds === []) {
            return $schema;
        }

        $sourceAssets = FormAsset::query()
            ->whereIn('id', array_keys($assetIds))
            ->get()
            ->keyBy('id');

        /** @var array<int, int|null> $assetMap */
        $assetMap = [];

        foreach (array_keys($assetIds) as $oldId) {
            $source = $sourceAssets->get($oldId);

            if (! $source instanceof FormAsset) {
                $assetMap[$oldId] = null;

                continue;
            }

            $copy = $this->assetService->copyToForm($source, $targetForm, $uploader);
            $assetMap[$oldId] = $copy?->id;
        }

        return $this->remapAssetIds($schema, $assetMap);
    }

    /**
     * @param  array<int, true>  $ids
     */
    private function collectAssetIds(mixed $value, array &$ids): void
    {
        if (! is_array($value)) {
            return;
        }

        foreach ($value as $key => $item) {
            if ($key === 'assetId' && is_int($item) && $item > 0) {
                $ids[$item] = true;

                continue;
            }

            if (is_array($item)) {
                $this->collectAssetIds($item, $ids);
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @param  array<int, int|null>  $assetMap
     * @return array<array-key, mixed>
     */
    private function remapAssetIds(array $value, array $assetMap): array
    {
        foreach ($value as $key => $item) {
            if ($key === 'assetId' && is_int($item)) {
                $value[$key] = $assetMap[$item] ?? null;

                continue;
            }

            if (is_array($item)) {
                $value[$key] = $this->remapAssetIds($item, $assetMap);
            }
        }

        return $value;
    }
}
