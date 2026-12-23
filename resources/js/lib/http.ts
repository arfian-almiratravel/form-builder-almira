/** Helper request JSON/multipart dengan header XSRF untuk endpoint JSON builder (docs/04-contracts.md §1). */

export class ApiError extends Error {
    status: number;
    errors: Record<string, string[]>;

    constructor(
        message: string,
        status = 0,
        errors: Record<string, string[]> = {},
    ) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
    }
}

export function getCookie(name: string): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie.match(
        new RegExp(
            `(?:^|; )${name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}=([^;]*)`,
        ),
    );

    return match ? decodeURIComponent(match[1]) : null;
}

function baseHeaders(): Record<string, string> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    const xsrf = getCookie('XSRF-TOKEN');

    if (xsrf) {
        headers['X-XSRF-TOKEN'] = xsrf;
    }

    return headers;
}

type LaravelErrorPayload = {
    message?: unknown;
    errors?: unknown;
};

function normalizeErrors(raw: unknown): Record<string, string[]> {
    if (!raw || typeof raw !== 'object') {
        return {};
    }

    const result: Record<string, string[]> = {};

    for (const [key, value] of Object.entries(raw as Record<string, unknown>)) {
        if (Array.isArray(value)) {
            result[key] = value.filter(
                (item): item is string => typeof item === 'string',
            );
        } else if (typeof value === 'string') {
            result[key] = [value];
        }
    }

    return result;
}

function messageForStatus(status: number): string {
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

    if (status >= 500) {
        return 'Terjadi kesalahan pada server. Silakan coba lagi.';
    }

    return 'Permintaan tidak dapat diproses.';
}

function toApiError(status: number, payload: unknown): ApiError {
    const body =
        payload && typeof payload === 'object'
            ? (payload as LaravelErrorPayload)
            : null;

    const errors = normalizeErrors(body?.errors);
    const hasFieldErrors = Object.keys(errors).length > 0;

    let message =
        typeof body?.message === 'string' && body.message.trim() !== ''
            ? body.message
            : messageForStatus(status);

    if (
        status === 422 &&
        hasFieldErrors &&
        Object.keys(errors).every((k) => k === 'schema' || k === 'version_id')
    ) {
        // Pesan umum Laravel untuk 422 bisa generik; daftar detail ditampilkan dari errors.
        message =
            body?.message &&
            typeof body.message === 'string' &&
            body.message !== 'The given data was invalid.'
                ? body.message
                : 'Periksa kembali data yang dikirim.';
    }

    if (status >= 500) {
        message = messageForStatus(status);
    }

    return new ApiError(message, status, errors);
}

export async function apiJson<T>(
    url: string,
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    body?: unknown,
): Promise<T> {
    const headers: Record<string, string> = baseHeaders();

    if (method !== 'GET') {
        headers['Content-Type'] = 'application/json';
    }

    const requestInit: RequestInit = {
        method,
        headers,
        credentials: 'same-origin',
    };

    if (method !== 'GET' && body !== undefined) {
        requestInit.body = JSON.stringify(body);
    }

    let response: Response;

    try {
        response = await fetch(url, requestInit);
    } catch {
        throw new ApiError(
            'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
            0,
        );
    }

    const text = await response.text();
    let payload: unknown = null;

    if (text !== '') {
        try {
            payload = JSON.parse(text) as unknown;
        } catch {
            payload = null;
        }
    }

    if (!response.ok) {
        throw toApiError(response.status, payload);
    }

    return payload as T;
}

export async function apiGet<T>(url: string, signal?: AbortSignal): Promise<T> {
    let response: Response;

    try {
        response = await fetch(url, {
            method: 'GET',
            headers: baseHeaders(),
            credentials: 'same-origin',
            signal,
        });
    } catch (error) {
        if (
            error &&
            typeof error === 'object' &&
            'name' in error &&
            (error as { name?: string }).name === 'AbortError'
        ) {
            throw error;
        }

        throw new ApiError(
            'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
            0,
        );
    }

    const text = await response.text();
    let payload: unknown = null;

    if (text !== '') {
        try {
            payload = JSON.parse(text) as unknown;
        } catch {
            payload = null;
        }
    }

    if (!response.ok) {
        throw toApiError(response.status, payload);
    }

    return payload as T;
}

export function apiUpload<T>(
    url: string,
    formData: FormData,
    onProgress?: (percent: number) => void,
): Promise<T> {
    return new Promise<T>((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url, true);
        xhr.withCredentials = true;

        const headers = baseHeaders();

        for (const [key, value] of Object.entries(headers)) {
            xhr.setRequestHeader(key, value);
        }

        xhr.upload.onprogress = (event) => {
            if (event.lengthComputable && onProgress) {
                onProgress(Math.round((event.loaded / event.total) * 100));
            }
        };

        xhr.onerror = () => {
            reject(
                new ApiError(
                    'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
                    0,
                ),
            );
        };

        xhr.onload = () => {
            let payload: unknown = null;

            try {
                payload = xhr.responseText
                    ? (JSON.parse(xhr.responseText) as unknown)
                    : null;
            } catch {
                payload = null;
            }

            if (xhr.status >= 200 && xhr.status < 300) {
                onProgress?.(100);
                resolve(payload as T);

                return;
            }

            reject(toApiError(xhr.status, payload));
        };

        xhr.send(formData);
    });
}

export function firstError(
    error: unknown,
    key: string,
    fallback: string,
): string {
    if (error instanceof ApiError) {
        const messages = error.errors[key];

        if (messages && messages.length > 0) {
            return messages[0];
        }

        return error.message || fallback;
    }

    return fallback;
}

export function flattenApiErrors(error: unknown): string[] {
    if (error instanceof ApiError) {
        const messages = Object.values(error.errors).flat();

        if (messages.length > 0) {
            return messages;
        }

        return [error.message];
    }

    if (error instanceof Error && error.message) {
        return [error.message];
    }

    return ['Terjadi kesalahan. Silakan coba lagi.'];
}
