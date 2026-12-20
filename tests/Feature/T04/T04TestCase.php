<?php

namespace Tests\Feature\T04;

use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Feature\T03\T03TestCase;

abstract class T04TestCase extends T03TestCase
{
    /**
     * Create a submission with revision 1 directly for index/show/export tests.
     *
     * @param  array<string, mixed>  $answers
     */
    protected function createSubmission(
        User $creator,
        Form $form,
        array $answers = [],
        ?FormVersion $version = null,
        ?Carbon $submittedAt = null,
    ): Submission {
        $version ??= FormVersion::query()->findOrFail($form->current_version_id);
        $createdAt = ($submittedAt ?? Carbon::now('UTC'))->copy();

        $submission = Submission::query()->create([
            'form_id' => $form->id,
            'form_version_id' => $version->id,
            'created_by' => $creator->id,
            'submitted_at' => $createdAt,
            'current_revision_no' => 1,
            'last_edited_by' => null,
            'last_edited_at' => null,
            'idempotency_key' => (string) Str::uuid(),
        ]);

        SubmissionRevision::query()->create([
            'submission_id' => $submission->id,
            'revision_no' => 1,
            'answers' => $answers,
            'change_reason' => null,
            'edited_by' => $creator->id,
            'created_at' => $createdAt,
        ]);

        return $submission;
    }

    /**
     * Append a new immutable revision and update pointer metadata directly.
     *
     * @param  array<string, mixed>  $answers
     */
    protected function addRevision(
        Submission $submission,
        User $editor,
        array $answers,
        ?string $changeReason = null,
        ?Carbon $createdAt = null,
    ): SubmissionRevision {
        $now = ($createdAt ?? Carbon::now('UTC'))->copy();
        $next = $submission->current_revision_no + 1;

        $revision = SubmissionRevision::query()->create([
            'submission_id' => $submission->id,
            'revision_no' => $next,
            'answers' => $answers,
            'change_reason' => $changeReason,
            'edited_by' => $editor->id,
            'created_at' => $now,
        ]);

        $submission->forceFill([
            'current_revision_no' => $next,
            'last_edited_by' => $editor->id,
            'last_edited_at' => $now,
        ])->save();

        return $revision;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function selectField(string $id, string $key, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'select',
            'key' => $key,
            'label' => 'Label '.$key,
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'options' => [
                ['value' => 'reguler', 'label' => 'Reguler'],
                ['value' => 'premium', 'label' => 'Premium'],
            ],
            'visibleWhen' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function numberField(string $id, string $key, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'number',
            'key' => $key,
            'label' => 'Label '.$key,
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'visibleWhen' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function currencyField(string $id, string $key, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'currency',
            'key' => $key,
            'label' => 'Label '.$key,
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'visibleWhen' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function dateField(string $id, string $key, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'date_parts',
            'key' => $key,
            'label' => 'Label '.$key,
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'visibleWhen' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function regionField(string $id, string $key, string $level, ?string $dependsOn = null, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'region_select',
            'key' => $key,
            'label' => 'Label '.$key,
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'level' => $level,
            'dependsOn' => $dependsOn,
            'visibleWhen' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function fileField(string $id, string $key, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'file_upload',
            'key' => $key,
            'label' => 'Label '.$key,
            'placeholder' => null,
            'helpText' => null,
            'required' => false,
            'width' => 12,
            'multiple' => true,
            'maxFiles' => 3,
            'accept' => ['image/jpeg', 'image/png', 'application/pdf'],
            'visibleWhen' => null,
        ], $overrides);
    }
}
