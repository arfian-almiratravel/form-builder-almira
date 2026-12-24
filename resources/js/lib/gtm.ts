import type { GtmEventPayload } from '@/types';

const pushedEventIds = new Set<string>();

/**
 * Kirim event GTM ke dataLayer satu kali per event_id.
 * Snippet GTM resmi sudah dimuat server-side di halaman publik form.
 */
export function pushGtmEvent(payload: GtmEventPayload): void {
    if (typeof window === 'undefined' || pushedEventIds.has(payload.event_id)) {
        return;
    }

    pushedEventIds.add(payload.event_id);
    window.dataLayer = window.dataLayer ?? [];
    window.dataLayer.push({ ...payload });
}
