/** URL publik kanonik form (tanpa query string). */
export function formPublicUrl(slug: string): string {
    if (typeof window === 'undefined') {
        return `/forms/${slug}`;
    }

    return new URL(`/forms/${slug}`, window.location.origin).toString();
}

/**
 * Salin teks ke clipboard. Memakai Clipboard API bila tersedia, dengan
 * fallback textarea + execCommand untuk browser/konteks non-HTTPS.
 */
export async function copyTextToClipboard(text: string): Promise<boolean> {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return false;
    }

    try {
        if (
            navigator.clipboard &&
            typeof navigator.clipboard.writeText === 'function'
        ) {
            await navigator.clipboard.writeText(text);

            return true;
        }
    } catch {
        // Lanjut ke fallback di bawah.
    }

    try {
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.top = '-9999px';
        textarea.style.left = '-9999px';
        document.body.appendChild(textarea);
        textarea.select();
        textarea.setSelectionRange(0, text.length);
        const copied = document.execCommand('copy');
        document.body.removeChild(textarea);

        return copied;
    } catch {
        return false;
    }
}
