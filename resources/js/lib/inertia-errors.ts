/** Helper penanganan error Inertia/HTTP yang ramah pengguna (tanpa stack trace). */

export const NETWORK_ERROR_MESSAGE =
    'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.';

export function normalizeInertiaErrors(
    raw: Record<string, unknown> | null | undefined,
): Record<string, string[]> {
    const map: Record<string, string[]> = {};

    if (!raw || typeof raw !== 'object') {
        return map;
    }

    for (const [key, value] of Object.entries(raw)) {
        if (Array.isArray(value)) {
            const messages = value.filter(
                (item): item is string =>
                    typeof item === 'string' && item.trim() !== '',
            );

            if (messages.length > 0) {
                map[key] = messages;
            }
        } else if (typeof value === 'string' && value.trim() !== '') {
            map[key] = [value];
        }
    }

    return map;
}

export function flattenInertiaErrors(
    raw: Record<string, unknown> | null | undefined,
): string[] {
    const map = normalizeInertiaErrors(raw);

    return Array.from(new Set(Object.values(map).flat()));
}

export function friendlyHttpStatusMessage(status: number): string {
    if (status === 401) {
        return 'Sesi Anda telah berakhir. Silakan masuk kembali.';
    }

    if (status === 403) {
        return 'Anda tidak memiliki akses untuk tindakan ini.';
    }

    if (status === 404) {
        return 'Data yang diminta tidak ditemukan.';
    }

    if (status === 419) {
        return 'Sesi halaman telah kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    }

    if (status === 422) {
        return 'Data yang dikirim tidak valid. Periksa kembali isian Anda.';
    }

    if (status >= 500) {
        return 'Terjadi kesalahan pada server. Silakan coba lagi.';
    }

    return 'Permintaan tidak dapat diproses. Silakan coba lagi.';
}
