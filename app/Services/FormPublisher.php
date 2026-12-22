<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\User;
use App\Support\Iso8601;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FormPublisher
{
    public function __construct(
        private readonly FormSchemaValidator $schemaValidator,
        private readonly FormVersionService $versionService,
        private readonly ActivityLogger $activityLogger,
        private readonly GoogleSheetSyncDispatcher $sheetSyncDispatcher,
    ) {}

    /**
     * @return array{
     *     form: array{id: int, slug: string, name: string, status: string, current_version_id: int, published_version_no: int, published_revision_no: int},
     *     published_version: array{id: int, version_no: int, revision_no: int, published_at: string},
     *     working_draft: array{id: int, version_no: int}
     * }
     */
    public function publish(Form $form, int $versionId, User $actor, ?string $ipAddress = null): array
    {
        $result = DB::transaction(function () use ($form, $versionId, $actor, $ipAddress): array {
            /** @var Form $lockedForm */
            $lockedForm = Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail();

            if ($lockedForm->status === FormStatus::Archived) {
                throw ValidationException::withMessages([
                    'version_id' => ['Form yang diarsipkan tidak dapat dipublikasikan.'],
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

            $errors = $this->schemaValidator->validateForPublish($version->schema, $lockedForm);

            if ($errors !== []) {
                throw ValidationException::withMessages(['schema' => $errors]);
            }

            /** @var FormVersion|null $previousPublished */
            $previousPublished = null;

            if ($lockedForm->current_version_id !== null) {
                $previousPublished = FormVersion::query()
                    ->whereKey($lockedForm->current_version_id)
                    ->lockForUpdate()
                    ->first();
            }

            $revisionNo = $this->resolveRevisionNo($lockedForm, $previousPublished, $version);

            FormVersion::query()
                ->where('form_id', $lockedForm->id)
                ->where('status', FormVersionStatus::Published->value)
                ->update(['status' => FormVersionStatus::Archived->value]);

            $publishedAt = Carbon::now('UTC');

            $version->status = FormVersionStatus::Published;
            $version->revision_no = $revisionNo;
            $version->published_at = $publishedAt;
            $version->published_by = $actor->id;
            $version->save();

            $lockedForm->status = FormStatus::Published;
            $lockedForm->current_version_id = $version->id;
            $lockedForm->save();

            $workingDraft = $this->versionService->createWorkingDraftFrom($version);

            $this->activityLogger->log(
                $actor,
                'form_published',
                $lockedForm,
                [
                    'form_id' => $lockedForm->id,
                    'version_id' => $version->id,
                    'version_no' => $version->version_no,
                    'revision_no' => $version->revision_no,
                    'working_draft_id' => $workingDraft->id,
                ],
                $ipAddress,
            );

            return [
                'form' => [
                    'id' => $lockedForm->id,
                    'slug' => $lockedForm->slug,
                    'name' => $lockedForm->name,
                    'status' => $lockedForm->status->value,
                    'current_version_id' => $version->id,
                    'published_version_no' => $version->version_no,
                    'published_revision_no' => $revisionNo,
                ],
                'published_version' => [
                    'id' => $version->id,
                    'version_no' => $version->version_no,
                    'revision_no' => $revisionNo,
                    'published_at' => Iso8601::utcRequired($publishedAt),
                ],
                'working_draft' => [
                    'id' => $workingDraft->id,
                    'version_no' => $workingDraft->version_no,
                ],
            ];
        });

        $this->sheetSyncDispatcher->dispatchHeader((int) $result['form']['id']);

        return $result;
    }

    /**
     * Business revision rules:
     * - first publish: v1;
     * - zero submissions ever (drafts do not count, trashed submissions do):
     *   repeated publishes keep the same revision (v1);
     * - after at least one submission: revision increments only when
     *   structural/rule fields change; cosmetic changes keep the revision.
     */
    private function resolveRevisionNo(Form $form, ?FormVersion $previousPublished, FormVersion $draft): int
    {
        if ($previousPublished === null) {
            return 1;
        }

        $previousRevision = $previousPublished->revision_no ?? 1;

        $hasSubmissionHistory = Submission::withTrashed()
            ->where('form_id', $form->id)
            ->exists();

        if (! $hasSubmissionHistory) {
            return $previousRevision;
        }

        if ($this->structuralSignature($previousPublished->schema) !== $this->structuralSignature($draft->schema)) {
            return $previousRevision + 1;
        }

        return $previousRevision;
    }

    /**
     * Structural signature ignores cosmetic settings (labels, placeholders,
     * help texts, width, radio column layout, section titles, theme/header/
     * footer) and presentation blocks. Field order, section identity, field
     * identity/type/key/options/rules/validation/logic and defaults count.
     *
     * @param  array<array-key, mixed>  $schema
     * @return list<array{section_id: string|null, fields: list<array<array-key, mixed>>}>
     */
    private function structuralSignature(array $schema): array
    {
        $sections = $schema['sections'] ?? null;

        if (! is_array($sections)) {
            return [];
        }

        $signature = [];

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }

            $sectionId = $section['id'] ?? null;
            $fields = $section['fields'] ?? null;
            $structuralFields = [];

            if (is_array($fields)) {
                foreach ($fields as $field) {
                    if (! is_array($field)) {
                        continue;
                    }

                    $typeValue = $field['type'] ?? null;
                    $type = is_string($typeValue) ? FieldType::tryFrom($typeValue) : null;

                    if ($type === null || ! $type->isAnswerable()) {
                        continue;
                    }

                    unset(
                        $field['label'],
                        $field['placeholder'],
                        $field['helpText'],
                        $field['width'],
                        $field['layout'],
                    );

                    $structuralFields[] = $this->canonicalize($field);
                }
            }

            $signature[] = [
                'section_id' => is_string($sectionId) ? $sectionId : null,
                'fields' => $structuralFields,
            ];
        }

        return $signature;
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value);

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
