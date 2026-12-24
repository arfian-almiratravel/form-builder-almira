<?php

namespace App\Services;

use App\Models\Form;
use Illuminate\Support\Str;

final class FormEmbedService
{
    public const EVENT_SUBMITTED = 'Almira.FormSubmitted';

    /**
     * @return array{event: string, event_id: string, form_id: int, form_slug: string, form_name: string}
     */
    public function submittedEvent(Form $form): array
    {
        return [
            'event' => self::EVENT_SUBMITTED,
            'event_id' => (string) Str::uuid(),
            'form_id' => $form->id,
            'form_slug' => $form->slug,
            'form_name' => $form->name,
        ];
    }

    /**
     * @return array{event: string, event_id: string, form_id: int, form_slug: string, form_name: string}|null
     */
    public function normalizeSubmittedEvent(Form $form, mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        if (($value['event'] ?? null) !== self::EVENT_SUBMITTED || ($value['form_id'] ?? null) !== $form->id) {
            return null;
        }

        $eventId = $value['event_id'] ?? null;

        if (! is_string($eventId) || ! Str::isUuid($eventId)) {
            return null;
        }

        return [
            'event' => self::EVENT_SUBMITTED,
            'event_id' => $eventId,
            'form_id' => $form->id,
            'form_slug' => $form->slug,
            'form_name' => $form->name,
        ];
    }
}
