<?php

namespace App\Services;

use App\Enums\FormStatus;
use App\Enums\FormVersionStatus;
use App\Models\Form;
use App\Models\FormVersion;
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
    ) {}

    /**
     * @return array{
     *     form: array{id: int, name: string, status: string, current_version_id: int, published_version_no: int},
     *     published_version: array{id: int, version_no: int, published_at: string},
     *     working_draft: array{id: int, version_no: int}
     * }
     */
    public function publish(Form $form, int $versionId, User $actor, ?string $ipAddress = null): array
    {
        return DB::transaction(function () use ($form, $versionId, $actor, $ipAddress): array {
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

            FormVersion::query()
                ->where('form_id', $lockedForm->id)
                ->where('status', FormVersionStatus::Published->value)
                ->update(['status' => FormVersionStatus::Archived->value]);

            $publishedAt = Carbon::now('UTC');

            $version->status = FormVersionStatus::Published;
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
                    'working_draft_id' => $workingDraft->id,
                ],
                $ipAddress,
            );

            return [
                'form' => [
                    'id' => $lockedForm->id,
                    'name' => $lockedForm->name,
                    'status' => $lockedForm->status->value,
                    'current_version_id' => $version->id,
                    'published_version_no' => $version->version_no,
                ],
                'published_version' => [
                    'id' => $version->id,
                    'version_no' => $version->version_no,
                    'published_at' => Iso8601::utcRequired($publishedAt),
                ],
                'working_draft' => [
                    'id' => $workingDraft->id,
                    'version_no' => $workingDraft->version_no,
                ],
            ];
        });
    }
}
