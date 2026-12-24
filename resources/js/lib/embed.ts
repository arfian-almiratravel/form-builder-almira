import { useEffect } from 'react';
import type { RefObject } from 'react';
import { META_PIXEL_CUSTOM_SUBMIT_EVENT } from '@/lib/meta-pixel-events';
import type { EmbedSubmittedEvent } from '@/types';

export const EMBED_MESSAGE_SOURCE = 'almira-form';

const sentSubmittedEventIds = new Set<string>();
let embedParentPageUrl: string | null = null;

/**
 * URL halaman yang dikirim saat submit: halaman landing WordPress untuk
 * embed (dari postMessage parent) atau URL halaman form standalone.
 */
export function getSubmitPageUrl(isEmbed: boolean): string {
    if (typeof window === 'undefined') {
        return '';
    }

    if (
        isEmbed &&
        embedParentPageUrl !== null &&
        /^https?:\/\//i.test(embedParentPageUrl)
    ) {
        return embedParentPageUrl.slice(0, 2048);
    }

    return window.location.href.split('#')[0].slice(0, 2048);
}

function postToParent(message: Record<string, unknown>): void {
    if (typeof window === 'undefined' || window.parent === window) {
        return;
    }

    window.parent.postMessage(
        { source: EMBED_MESSAGE_SOURCE, ...message },
        '*',
    );
}

/**
 * Kirim event submit tamu baru ke halaman induk (landing page WordPress)
 * tepat sekali per event_id. Payload hanya metadata form non-PII.
 */
export function notifyEmbedSubmitted(
    event: EmbedSubmittedEvent,
    metaSubmitEvent: string,
): void {
    if (sentSubmittedEventIds.has(event.event_id)) {
        return;
    }

    sentSubmittedEventIds.add(event.event_id);
    postToParent({
        type: 'submitted',
        event: event.event,
        event_id: event.event_id,
        form_id: event.form_id,
        form_slug: event.form_slug,
        form_name: event.form_name,
        meta_event: metaSubmitEvent,
        meta_custom: metaSubmitEvent === META_PIXEL_CUSTOM_SUBMIT_EVENT,
    });
}

/**
 * Laporkan tinggi konten iframe ke halaman induk setiap kali berubah agar
 * iframe dapat menyesuaikan tinggi tanpa scrollbar internal.
 */
export function useEmbedAutoHeight(
    rootRef: RefObject<HTMLElement | null>,
): void {
    useEffect(() => {
        const node = rootRef.current;

        if (
            !node ||
            typeof window === 'undefined' ||
            window.parent === window
        ) {
            return;
        }

        let frame = 0;
        let lastHeight = -1;

        const send = (): void => {
            frame = 0;
            const height = Math.max(
                1,
                Math.ceil(node.getBoundingClientRect().height),
            );

            if (height === lastHeight) {
                return;
            }

            lastHeight = height;
            postToParent({ type: 'resize', height });
        };

        const schedule = (): void => {
            if (frame !== 0) {
                return;
            }

            frame = window.requestAnimationFrame(send);
        };

        const observer =
            typeof ResizeObserver !== 'undefined'
                ? new ResizeObserver(schedule)
                : null;

        const handleParentMessage = (event: MessageEvent): void => {
            if (event.source !== window.parent) {
                return;
            }

            const data = event.data as {
                source?: unknown;
                type?: unknown;
                url?: unknown;
            } | null;

            if (!data || data.source !== 'almira-form-parent') {
                return;
            }

            if (data.type === 'page-url' && typeof data.url === 'string') {
                embedParentPageUrl = data.url.trim().slice(0, 2048);

                return;
            }

            if (data.type !== 'request-height') {
                return;
            }

            lastHeight = -1;
            schedule();
        };

        embedParentPageUrl = null;
        observer?.observe(node);
        schedule();
        postToParent({ type: 'request-parent-url' });
        window.addEventListener('load', schedule);
        window.addEventListener('resize', schedule);
        window.addEventListener('message', handleParentMessage);

        return () => {
            observer?.disconnect();
            window.removeEventListener('load', schedule);
            window.removeEventListener('resize', schedule);
            window.removeEventListener('message', handleParentMessage);

            if (frame !== 0) {
                window.cancelAnimationFrame(frame);
            }
        };
    }, [rootRef]);
}
