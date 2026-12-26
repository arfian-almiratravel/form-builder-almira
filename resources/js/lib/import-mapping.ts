export const IMPORT_TARGET_IGNORE = '__ignore';
export const IMPORT_TARGET_OLD_ID = '__old_id';
export const IMPORT_TARGET_SUBMITTED_AT = '__submitted_at';

const FIELD_TYPE_LABELS: Record<string, string> = {
    text: 'Teks',
    textarea: 'Teks Panjang',
    email: 'Email',
    phone: 'Telepon',
    number: 'Angka',
    currency: 'Currency (Rp)',
    stepper: 'Counter',
    date_parts: 'Tanggal',
    select: 'Dropdown',
    radio: 'Radio',
    region_select: 'Wilayah',
    file_upload: 'Upload File',
};

export function fieldTypeLabel(type: string): string {
    return FIELD_TYPE_LABELS[type] ?? type;
}

export function sourceModeLabel(mode: string): string {
    if (mode === 'pairs') {
        return 'Pasangan Nama–Nilai';
    }

    return 'Kolom Standar';
}

export function sourceKindLabel(kind: string): string {
    if (kind === 'metadata') {
        return 'Metadata';
    }

    if (kind === 'pair') {
        return 'Nama–Nilai';
    }

    return 'Kolom';
}
