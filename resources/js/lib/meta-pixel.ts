import { META_PIXEL_CUSTOM_SUBMIT_EVENT } from '@/lib/meta-pixel-events';
import type { FormFillMetaPixel, MetaPixelSubmittedEvent } from '@/types';

const trackedPageViews = new Set<string>();
const trackedSubmittedEvents = new Set<string>();

function fbq(...args: unknown[]): void {
    if (typeof window === 'undefined' || typeof window.fbq !== 'function') {
        return;
    }

    window.fbq(...args);
}

/**
 * Kirim PageView sekali saat halaman form normal dibuka dan event submit
 * terpilih sekali berdasarkan event_id dari flash sesi.
 */
export function trackMetaPixel(
    metaPixel: FormFillMetaPixel,
    pageKey: string,
): void {
    if (!metaPixel.enabled || typeof window === 'undefined') {
        return;
    }

    if (metaPixel.page_view) {
        const key = `${metaPixel.pixel_id}:${pageKey}`;

        if (!trackedPageViews.has(key)) {
            trackedPageViews.add(key);
            fbq('track', 'PageView');
        }
    }

    if (metaPixel.submitted_event !== null) {
        trackSubmittedEvent(metaPixel.submitted_event, metaPixel.submit_event);
    }
}

function trackSubmittedEvent(
    event: MetaPixelSubmittedEvent,
    submitEvent: string,
): void {
    if (trackedSubmittedEvents.has(event.event_id)) {
        return;
    }

    trackedSubmittedEvents.add(event.event_id);
    const payload = {
        form_id: event.form_id,
        form_slug: event.form_slug,
        form_name: event.form_name,
    };
    const options = { eventID: event.event_id };

    if (submitEvent === META_PIXEL_CUSTOM_SUBMIT_EVENT) {
        fbq('trackCustom', submitEvent, payload, options);

        return;
    }

    fbq('track', submitEvent, payload, options);
}
