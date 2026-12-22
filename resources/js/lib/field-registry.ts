import {
    AlignLeft,
    Banknote,
    Building2,
    CalendarDays,
    ChevronDown,
    CircleDot,
    FileUp,
    Hash,
    Heading,
    Image as ImageIcon,
    Mail,
    Map,
    MapPin,
    Phone,
    Plus,
    Text,
    Trees,
    Type,
    Upload,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    ALLOWED_ACCEPT_MIMES,
    REGION_LEVELS,
    findNearestRegionFieldAbovePosition,
    uniqueFieldId,
    uniqueKey,
} from '@/lib/schema-utils';
import type { FieldType, FormField, FormSchema, RegionLevel } from '@/types';

export { fieldZodSchema, validateFieldAnswer } from '@/lib/field-zod';

export type PaletteGroupId =
    | 'input'
    | 'choice'
    | 'region'
    | 'file'
    | 'presentation';

export type PaletteItem = {
    id: string;
    type: FieldType;
    label: string;
    description: string;
    icon: LucideIcon;
    group: PaletteGroupId;
    defaultLabel?: string;
    baseKey?: string;
    level?: RegionLevel;
    accept?: string[];
    defaultText?: string;
};

export const PALETTE_GROUPS: Array<{ id: PaletteGroupId; label: string }> = [
    { id: 'input', label: 'Input' },
    { id: 'choice', label: 'Pilihan' },
    { id: 'region', label: 'Wilayah' },
    { id: 'file', label: 'File' },
    { id: 'presentation', label: 'Presentasi' },
];

export const PALETTE_ITEMS: PaletteItem[] = [
    {
        id: 'text',
        type: 'text',
        label: 'Teks',
        description: 'Satu baris teks',
        icon: Type,
        group: 'input',
        baseKey: 'teks',
    },
    {
        id: 'textarea',
        type: 'textarea',
        label: 'Teks Panjang',
        description: 'Paragraf teks',
        icon: AlignLeft,
        group: 'input',
        baseKey: 'teks_panjang',
    },
    {
        id: 'email',
        type: 'email',
        label: 'Email',
        description: 'Alamat email',
        icon: Mail,
        group: 'input',
        baseKey: 'email',
    },
    {
        id: 'phone',
        type: 'phone',
        label: 'Telepon',
        description: 'Nomor telepon',
        icon: Phone,
        group: 'input',
        baseKey: 'telepon',
    },
    {
        id: 'number',
        type: 'number',
        label: 'Angka',
        description: 'Bilangan bulat',
        icon: Hash,
        group: 'input',
        baseKey: 'angka',
    },
    {
        id: 'currency',
        type: 'currency',
        label: 'Currency (Rp)',
        description: 'Nominal rupiah',
        icon: Banknote,
        group: 'input',
        baseKey: 'nominal',
    },
    {
        id: 'stepper',
        type: 'stepper',
        label: 'Counter',
        description: 'Angka dengan tombol − / +',
        icon: Plus,
        group: 'input',
        baseKey: 'jumlah',
    },
    {
        id: 'date_parts',
        type: 'date_parts',
        label: 'Tanggal',
        description: 'Hari / bulan / tahun',
        icon: CalendarDays,
        group: 'input',
        baseKey: 'tanggal',
    },
    {
        id: 'select',
        type: 'select',
        label: 'Dropdown',
        description: 'Pilihan satu opsi',
        icon: ChevronDown,
        group: 'choice',
        baseKey: 'pilihan',
    },
    {
        id: 'radio',
        type: 'radio',
        label: 'Radio',
        description: 'Pilihan radio (grid 1–3 kolom)',
        icon: CircleDot,
        group: 'choice',
        baseKey: 'opsi_radio',
    },
    {
        id: 'region_province',
        type: 'region_select',
        label: 'Provinsi',
        description: 'Pilih provinsi',
        icon: Map,
        group: 'region',
        defaultLabel: 'Provinsi',
        baseKey: 'provinsi',
        level: 'province',
    },
    {
        id: 'region_regency',
        type: 'region_select',
        label: 'Kabupaten/Kota',
        description: 'Bergantung pada provinsi',
        icon: Building2,
        group: 'region',
        defaultLabel: 'Kabupaten/Kota',
        baseKey: 'kabupaten_kota',
        level: 'regency',
    },
    {
        id: 'region_district',
        type: 'region_select',
        label: 'Kecamatan',
        description: 'Bergantung pada kabupaten/kota',
        icon: MapPin,
        group: 'region',
        defaultLabel: 'Kecamatan',
        baseKey: 'kecamatan',
        level: 'district',
    },
    {
        id: 'region_village',
        type: 'region_select',
        label: 'Desa',
        description: 'Bergantung pada kecamatan',
        icon: Trees,
        group: 'region',
        defaultLabel: 'Desa/Kelurahan',
        baseKey: 'desa',
        level: 'village',
    },
    {
        id: 'file_upload',
        type: 'file_upload',
        label: 'Upload File',
        description: 'JPG, PNG, WebP, atau PDF (maks 4 MB)',
        icon: Upload,
        group: 'file',
        defaultLabel: 'Upload File',
        baseKey: 'file',
    },
    {
        id: 'file_upload_image',
        type: 'file_upload',
        label: 'Upload Gambar',
        description: 'Khusus gambar JPG, PNG, WebP',
        icon: FileUp,
        group: 'file',
        defaultLabel: 'Upload Gambar',
        baseKey: 'gambar',
        accept: ['image/jpeg', 'image/png', 'image/webp'],
    },
    {
        id: 'heading',
        type: 'heading',
        label: 'Judul',
        description: 'Judul blok',
        icon: Heading,
        group: 'presentation',
        defaultText: 'Judul Bagian',
    },
    {
        id: 'paragraph',
        type: 'paragraph',
        label: 'Paragraf',
        description: 'Teks penjelasan',
        icon: Text,
        group: 'presentation',
        defaultText: 'Tulis penjelasan di sini.',
    },
    {
        id: 'image',
        type: 'image',
        label: 'Gambar',
        description: 'Gambar dari aset form',
        icon: ImageIcon,
        group: 'presentation',
    },
];

export const FIELD_TYPE_LABELS: Record<FieldType, string> = {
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
    heading: 'Judul',
    paragraph: 'Paragraf',
    image: 'Gambar',
};

export function paletteItemForType(type: FieldType): PaletteItem {
    return (
        PALETTE_ITEMS.find((item) => item.id === type) ??
        PALETTE_ITEMS.find((item) => item.type === type) ??
        PALETTE_ITEMS[0]
    );
}

export function paletteIconForField(field: FormField): LucideIcon {
    if (field.type === 'region_select') {
        if (field.level === 'province') return Map;
        if (field.level === 'regency') return Building2;
        if (field.level === 'district') return MapPin;
        if (field.level === 'village') return Trees;
    }

    if (
        field.type === 'file_upload' &&
        Array.isArray(field.accept) &&
        !field.accept.includes('application/pdf')
    ) {
        return FileUp;
    }

    return FIELD_TYPE_LABELS[field.type]
        ? paletteItemForType(field.type).icon
        : Type;
}

export function supportsDefaultValue(field: FormField): boolean {
    return [
        'text',
        'textarea',
        'email',
        'phone',
        'number',
        'currency',
        'stepper',
        'date_parts',
        'select',
        'radio',
        'region_select',
    ].includes(field.type);
}

/** Buat field baru dengan ID & key unik sesuai registry. */
export function createFieldFromPaletteItem(
    schema: FormSchema,
    item: PaletteItem,
): FormField {
    const id = uniqueFieldId(schema);
    const base = item.baseKey ?? item.type;
    const key = uniqueKey(schema, base);
    const label = item.defaultLabel ?? item.label;

    if (item.type === 'heading') {
        return {
            id,
            type: 'heading',
            width: 12,
            text: item.defaultText ?? 'Judul Bagian',
        };
    }

    if (item.type === 'paragraph') {
        return {
            id,
            type: 'paragraph',
            width: 12,
            text: item.defaultText ?? 'Tulis penjelasan di sini.',
        };
    }

    if (item.type === 'image') {
        return {
            id,
            type: 'image',
            width: 12,
            assetId: null,
            alt: null,
            caption: null,
        };
    }

    const field: FormField = {
        id,
        type: item.type,
        width: 12,
        key,
        label,
        placeholder: null,
        helpText: null,
        required: false,
        visibleWhen: null,
    };

    switch (item.type) {
        case 'text':
            field.validation = { minLength: 0, maxLength: 255 };
            break;
        case 'textarea':
            field.validation = { minLength: 0, maxLength: 5000 };
            break;
        case 'number':
            break;
        case 'currency':
            field.validation = { min: 0, max: 999999999999 };
            break;
        case 'stepper':
            field.validation = { min: 0, max: 9999 };
            break;
        case 'date_parts':
            break;
        case 'select':
            field.options = [];
            break;
        case 'radio':
            field.options = [];
            field.layout = { optionColumns: 1 };
            break;
        case 'region_select': {
            const level = item.level ?? 'province';
            field.level = level;
            field.dependsOn = level === 'province' ? null : '';
            break;
        }
        case 'file_upload':
            field.multiple = false;
            field.maxFiles = 1;
            field.accept = item.accept
                ? [...item.accept]
                : [...ALLOWED_ACCEPT_MIMES];
            break;
        default:
            break;
    }

    return field;
}

export type PaletteFieldInsertion = {
    /** Field yang akan disisipkan berurutan (induk otomatis + field target). */
    fields: FormField[];
    /** Field target yang dipilih setelah ditambahkan. */
    field: FormField;
    /** Jumlah field induk wilayah yang dibuat otomatis. */
    autoCreatedCount: number;
};

/**
 * Buat field dari palette. Untuk field wilayah dengan Opsi A, lengkapi rantai
 * induk yang belum ada di atas posisi target dan tautkan semuanya otomatis.
 * Label field hasil pembuatan tetap field biasa yang dapat diubah manual.
 */
export function createPaletteFieldsForInsertion(
    schema: FormSchema,
    item: PaletteItem,
    targetSectionId: string,
    targetIndex: number,
): PaletteFieldInsertion {
    if (item.type !== 'region_select') {
        const field = createFieldFromPaletteItem(schema, item);

        return { fields: [field], field, autoCreatedCount: 0 };
    }

    const targetLevel = item.level ?? 'province';
    const targetLevelIndex = REGION_LEVELS.indexOf(targetLevel);

    if (targetLevelIndex < 0) {
        const field = createFieldFromPaletteItem(schema, item);

        return { fields: [field], field, autoCreatedCount: 0 };
    }

    let workingSchema = schema;
    let parent: FormField | null = null;
    let createdAncestors: FormField[] = [];

    const appendToWorkingSchema = (field: FormField): void => {
        workingSchema = {
            ...workingSchema,
            sections: workingSchema.sections.map((section) =>
                section.id === targetSectionId
                    ? { ...section, fields: [...section.fields, field] }
                    : section,
            ),
        };
    };

    for (const level of REGION_LEVELS.slice(0, targetLevelIndex + 1)) {
        if (level === targetLevel) {
            const target = createFieldFromPaletteItem(workingSchema, item);
            const linkedTarget: FormField =
                targetLevel === 'province'
                    ? { ...target, dependsOn: null }
                    : { ...target, dependsOn: parent?.id ?? '' };

            return {
                fields: [...createdAncestors, linkedTarget],
                field: linkedTarget,
                autoCreatedCount: createdAncestors.length,
            };
        }

        const existing = findNearestRegionFieldAbovePosition(
            schema,
            targetSectionId,
            targetIndex,
            level,
        );

        if (existing) {
            parent = existing;

            if (createdAncestors.length > 0) {
                createdAncestors = [];
                workingSchema = schema;
            }

            continue;
        }

        const paletteItem = PALETTE_ITEMS.find(
            (entry) => entry.type === 'region_select' && entry.level === level,
        );

        if (!paletteItem) {
            continue;
        }

        const created = createFieldFromPaletteItem(workingSchema, paletteItem);
        const linked: FormField =
            level === 'province'
                ? { ...created, dependsOn: null }
                : { ...created, dependsOn: parent?.id ?? '' };

        createdAncestors.push(linked);
        appendToWorkingSchema(linked);
        parent = linked;
    }

    const fallback = createFieldFromPaletteItem(workingSchema, item);

    return { fields: [fallback], field: fallback, autoCreatedCount: 0 };
}
