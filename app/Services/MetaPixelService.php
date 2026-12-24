<?php

namespace App\Services;

use App\Models\Form;
use Illuminate\Support\Str;

final class MetaPixelService
{
    public const PIXEL_ID_PATTERN = '/^[0-9]{10,20}$/';

    public const EVENT_SUBMITTED = 'Almira.FormSubmitted';

    /**
     * Opsi B: semua event standar Meta dari daftar LandingPress (kecuali
     * PageView) tersedia sebagai event submit; custom tetap default.
     *
     * @var list<string>
     */
    public const SUBMIT_EVENTS = [
        self::EVENT_SUBMITTED,
        'ViewContent',
        'AddToCart',
        'InitiateCheckout',
        'AddCustomerInfo',
        'AddPaymentInfo',
        'Purchase',
        'AddToWishlist',
        'Lead',
        'CompleteRegistration',
        'Contact',
        'CustomizeProduct',
        'Donate',
        'FindLocation',
        'Schedule',
        'Search',
        'StartTrial',
        'Subscribe',
    ];

    public function isConfigured(Form $form): bool
    {
        return (bool) $form->meta_pixel_enabled
            && is_string($form->meta_pixel_id)
            && preg_match(self::PIXEL_ID_PATTERN, $form->meta_pixel_id) === 1;
    }

    /**
     * Event yang dikirim saat submit berhasil (standar Meta atau custom
     * Almira.FormSubmitted); data lama/null fallback ke custom.
     */
    public function submitEvent(Form $form): string
    {
        return $this->normalizeSubmitEvent($form->meta_pixel_submit_event);
    }

    public function normalizeSubmitEvent(mixed $event): string
    {
        return is_string($event) && in_array($event, self::SUBMIT_EVENTS, true)
            ? $event
            : self::EVENT_SUBMITTED;
    }

    /**
     * @return array{
     *     enabled: bool,
     *     pixel_id: string,
     *     submit_event: string,
     *     page_view: bool,
     *     submitted_event: array{event: string, event_id: string, form_id: int, form_slug: string, form_name: string}|null
     * }|null
     */
    public function fillProps(Form $form, bool $submitted, mixed $submittedEvent = null): ?array
    {
        if (! $this->isConfigured($form) || ! is_string($form->meta_pixel_id)) {
            return null;
        }

        return [
            'enabled' => true,
            'pixel_id' => $form->meta_pixel_id,
            'submit_event' => $this->submitEvent($form),
            'page_view' => ! $submitted,
            'submitted_event' => $submitted ? $this->normalizeSubmittedEvent($form, $submittedEvent) : null,
        ];
    }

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
        ];
    }
}
