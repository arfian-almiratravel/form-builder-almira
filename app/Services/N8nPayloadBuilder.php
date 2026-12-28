<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Models\File;
use App\Models\Form;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Support\Iso8601;
use Illuminate\Support\Carbon;

final class N8nPayloadBuilder
{
    public function __construct(
        private readonly FormSchemaReader $reader,
        private readonly SubmissionDiffService $diff,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function submissionCreated(Submission $submission, string $eventId): array
    {
        $submission->loadMissing(['form', 'formVersion', 'creator']);

        $form = $submission->form;
        $version = $submission->formVersion;
        $schema = $version->schema;

        $revision = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->where('revision_no', $submission->current_revision_no)
            ->first();

        /** @var array<string, mixed> $answers */
        $answers = $revision !== null ? $revision->answers : [];
        $formatted = $this->diff->formatAnswers($schema, $answers);

        $answerItems = [];
        /** @var list<array{field_id: string, file_id: int}> $fileRefs */
        $fileRefs = [];

        foreach ($this->reader->answerableFields($schema) as $fieldId => $field) {
            if (! array_key_exists($fieldId, $answers)) {
                continue;
            }

            $type = $this->reader->typeOf($field);
            $keyValue = $field['key'] ?? $fieldId;
            $key = is_string($keyValue) && $keyValue !== '' ? $keyValue : $fieldId;
            $labelValue = $field['label'] ?? $key;
            $label = is_string($labelValue) && $labelValue !== '' ? $labelValue : $key;
            $value = $answers[$fieldId];

            $typeLabel = $type !== null ? $type->value : (is_string($field['type'] ?? null) ? $field['type'] : '');

            $answerItems[] = [
                'field_id' => $fieldId,
                'key' => $key,
                'label' => $label,
                'type' => $typeLabel,
                'value' => $value,
                'display' => $formatted[$fieldId] ?? '',
            ];

            if ($type === FieldType::FileUpload && is_array($value)) {
                foreach ($value as $item) {
                    if (is_string($item) && preg_match('/^[1-9][0-9]*$/', $item) === 1) {
                        $fileRefs[] = ['field_id' => $fieldId, 'file_id' => (int) $item];
                    }
                }
            }
        }

        $fileItems = [];

        if ($fileRefs !== []) {
            $fileIds = array_values(array_unique(array_map(
                static fn (array $ref): int => $ref['file_id'],
                $fileRefs,
            )));
            $files = File::query()->whereIn('id', $fileIds)->get()->keyBy('id');

            foreach ($fileRefs as $ref) {
                $file = $files->get($ref['file_id']);

                if (! $file instanceof File) {
                    continue;
                }

                $fileItems[] = [
                    'field_id' => $ref['field_id'],
                    'file_id' => $file->id,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size_bytes' => $file->size_bytes,
                ];
            }
        }

        return [
            'event' => 'submission.created',
            'event_id' => $eventId,
            'sent_at' => Iso8601::utcRequired(Carbon::now('UTC')),
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'form_version_no' => $version->revision_no ?? $version->version_no,
            ],
            'submission' => [
                'id' => $submission->id,
                'submitted_at' => Iso8601::utcRequired($submission->submitted_at),
                'current_revision_no' => $submission->current_revision_no,
                'respondent' => $submission->respondentDisplayName(),
                'respondent_user_id' => $submission->created_by,
                'is_guest' => $submission->created_by === null,
                'page_url' => $submission->submitter_page_url,
            ],
            'answers' => $answerItems,
            'files' => $fileItems,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ping(Form $form, string $eventId): array
    {
        return [
            'event' => 'test.ping',
            'event_id' => $eventId,
            'sent_at' => Iso8601::utcRequired(Carbon::now('UTC')),
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
            ],
        ];
    }
}
