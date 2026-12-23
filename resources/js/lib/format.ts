import type { RoleSummary } from '@/types/auth';

const JAKARTA_TIME_ZONE = 'Asia/Jakarta';
const EMPTY_VALUE = '—';

const dateTimeFormatter = new Intl.DateTimeFormat('id-ID', {
    timeZone: JAKARTA_TIME_ZONE,
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

const dateFormatter = new Intl.DateTimeFormat('id-ID', {
    timeZone: JAKARTA_TIME_ZONE,
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});

const currencyFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

const numberFormatter = new Intl.NumberFormat('id-ID');

function parseDate(value: string | null | undefined): Date | null {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

/** Tampilkan ISO UTC dari server sebagai tanggal + waktu Asia/Jakarta. */
export function formatDateTime(value: string | null | undefined): string {
    const date = parseDate(value);

    return date ? dateTimeFormatter.format(date) : EMPTY_VALUE;
}

/** Tampilkan ISO UTC dari server sebagai tanggal Asia/Jakarta. */
export function formatDate(value: string | null | undefined): string {
    const date = parseDate(value);

    return date ? dateFormatter.format(date) : EMPTY_VALUE;
}

/** Format integer rupiah menjadi `Rp 1.234.567`. */
export function formatCurrency(value: number): string {
    return currencyFormatter.format(value);
}

export function formatNumber(value: number): string {
    return numberFormatter.format(value);
}

export function formatFileSize(bytes: number): string {
    if (!Number.isFinite(bytes) || bytes < 0) {
        return EMPTY_VALUE;
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB'];
    let size = bytes / 1024;
    let unitIndex = 0;

    while (size >= 1024 && unitIndex < units.length - 1) {
        size /= 1024;
        unitIndex += 1;
    }

    return `${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }).format(size)} ${units[unitIndex]}`;
}

export function formatRole(role: RoleSummary | null | undefined): string {
    return role?.name ?? '-';
}
