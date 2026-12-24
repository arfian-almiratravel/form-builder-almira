<?php

namespace App\Services;

use App\Models\Form;
use Illuminate\Support\Str;

final class GoogleTagManagerService
{
    public const CONTAINER_PATTERN = '/^GTM-[A-Z0-9]{7}$/';

    public const EVENT_PAGE_VIEW = 'Almira.FormPageView';

    public const EVENT_SUBMITTED = 'Almira.FormSubmitted';

    public function isConfigured(Form $form): bool
    {
        return (bool) $form->gtm_enabled
            && is_string($form->gtm_container_id)
            && preg_match(self::CONTAINER_PATTERN, $form->gtm_container_id) === 1;
    }

    /**
     * @return array{
     *     enabled: bool,
     *     container_id: string,
     *     page_view: array{event: string, event_id: string, form_id: int, form_slug: string, form_name: string, page_url: string}|null,
     *     submitted_event: array{event: string, event_id: string, form_id: int, form_slug: string, form_name: string, page_url: string}|null
     * }|null
     */
    public function fillProps(Form $form, bool $submitted, mixed $submittedEvent = null): ?array
    {
        if (! $this->isConfigured($form) || ! is_string($form->gtm_container_id)) {
            return null;
        }

        return [
            'enabled' => true,
            'container_id' => $form->gtm_container_id,
            'page_view' => $submitted ? null : $this->pageViewEvent($form),
            'submitted_event' => $submitted ? $this->normalizeSubmittedEvent($form, $submittedEvent) : null,
        ];
    }

    /**
     * @return array{event: string, event_id: string, form_id: int, form_slug: string, form_name: string, page_url: string}
     */
    public function pageViewEvent(Form $form): array
    {
        return $this->payload($form, self::EVENT_PAGE_VIEW);
    }

    /**
     * @return array{event: string, event_id: string, form_id: int, form_slug: string, form_name: string, page_url: string}
     */
    public function submittedEvent(Form $form): array
    {
        return $this->payload($form, self::EVENT_SUBMITTED);
    }

    /**
     * @return array{event: string, event_id: string, form_id: int, form_slug: string, form_name: string, page_url: string}|null
     */
    public function normalizeSubmittedEvent(Form $form, mixed $value): ?array
    {
        if (! is_array($value) || ! $this->isConfigured($form)) {
            return null;
        }

        if (($value['event'] ?? null) !== self::EVENT_SUBMITTED || ($value['form_id'] ?? null) !== $form->id) {
            return null;
        }

        $eventId = $value['event_id'] ?? null;

        if (! is_string($eventId) || Str::isUuid($eventId) === false) {
            return null;
        }

        return [
            'event' => self::EVENT_SUBMITTED,
            'event_id' => $eventId,
            'form_id' => $form->id,
            'form_slug' => $form->slug,
            'form_name' => $form->name,
            'page_url' => $this->pageUrl($form),
        ];
    }

    /**
     * @return array{event: string, event_id: string, form_id: int, form_slug: string, form_name: string, page_url: string}
     */
    private function payload(Form $form, string $event): array
    {
        return [
            'event' => $event,
            'event_id' => (string) Str::uuid(),
            'form_id' => $form->id,
            'form_slug' => $form->slug,
            'form_name' => $form->name,
            'page_url' => $this->pageUrl($form),
        ];
    }

    private function pageUrl(Form $form): string
    {
        return route('forms.fill', ['form' => $form->slug]);
    }
}
