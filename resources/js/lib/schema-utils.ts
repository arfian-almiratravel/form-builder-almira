import {
    findVisibilityCycleFieldIds,
    isNumericTarget,
    operatorsForField,
    isValueEmpty,
} from '@/lib/conditional-logic';
import type {
    FormAsset,
    FormField,
    FormSchema,
    FormSection,
    FormSettings,
    FormTheme,
    LogicOperator,
    RegionLevel,
    VisibleWhen,
} from '@/types';

export const ALLOWED_ACCEPT_MIMES = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'application/pdf',
] as const;

export const REGION_LEVELS: RegionLevel[] = [
    'province',
    'regency',
    'district',
    'village',
];

export const REGION_LEVEL_LABELS: Record<RegionLevel, string> = {
    province: 'Provinsi',
    regency: 'Kabupaten/Kota',
    district: 'Kecamatan',
    village: 'Desa',
};

export const REGION_PARENT_LEVEL: Record<RegionLevel, RegionLevel | null> = {
    province: null,
    regency: 'province',
    district: 'regency',
    village: 'district',
};

export const DEFAULT_THEME: FormTheme = {
    primaryColor: '#1d4ed8',
    buttonTextColor: '#ffffff',
    backgroundColor: '#f3f4f6',
    surfaceColor: '#ffffff',
    textColor: '#111827',
};

export const DEFAULT_SETTINGS: Required<FormSettings> = {
    submitLabel: 'Kirim',
    successMessage: 'Jawaban berhasil dikirim.',
    submitRedirectEnabled: false,
    submitRedirectUrl: null,
    header: {
        assetId: null,
        title: 'Form Baru',
        subtitle: null,
    },
    theme: { ...DEFAULT_THEME },
    footer: {
        text: null,
        backgroundColor: '#e87722',
    },
};

const HEX_COLOR = /^#[0-9a-fA-F]{6}$/;
const FIELD_ID_PATTERN = /^fld_[a-z0-9_]{4,48}$/;
const KEY_PATTERN = /^[a-z][a-z0-9_]{0,63}$/;
const OPTION_VALUE_PATTERN = /^[a-z0-9][a-z0-9_-]{0,63}$/;
const ISO_DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const PHONE_PATTERN = /^\+?[0-9][0-9\s\-()]{5,19}$/;

export function cloneSchema<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

export function charLength(value: string): number {
    return Array.from(value).length;
}

export function isValidHexColor(value: unknown): value is string {
    return typeof value === 'string' && HEX_COLOR.test(value);
}

export function isValidHttpsUrl(value: unknown): boolean {
    if (typeof value !== 'string') {
        return false;
    }

    const trimmed = value.trim();

    if (trimmed === '' || charLength(trimmed) > 2048 || /\s/.test(trimmed)) {
        return false;
    }

    try {
        const url = new URL(trimmed);

        return url.protocol === 'https:' && url.hostname !== '';
    } catch {
        return false;
    }
}

export function isValidIsoDate(value: unknown): value is string {
    if (typeof value !== 'string' || !ISO_DATE_PATTERN.test(value)) {
        return false;
    }

    const [year, month, day] = value.split('-').map((part) => Number(part));
    const date = new Date(Date.UTC(year, month - 1, day));

    return (
        date.getUTCFullYear() === year &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
    );
}

export function isAnswerableField(field: FormField): boolean {
    return (
        field.type !== 'heading' &&
        field.type !== 'paragraph' &&
        field.type !== 'image' &&
        field.type !== 'payment_info'
    );
}

export function isPresentationField(field: FormField): boolean {
    return !isAnswerableField(field);
}

export function normalizeSchema(
    raw: Partial<FormSchema> | null | undefined,
    fallbackTitle = 'Form Baru',
): FormSchema {
    const source = raw && typeof raw === 'object' ? cloneSchema(raw) : {};
    const settingsRaw = (source.settings ?? {}) as FormSettings;

    const theme: FormTheme = {
        primaryColor: isValidHexColor(settingsRaw.theme?.primaryColor)
            ? (settingsRaw.theme?.primaryColor as string)
            : DEFAULT_THEME.primaryColor,
        buttonTextColor: isValidHexColor(settingsRaw.theme?.buttonTextColor)
            ? (settingsRaw.theme?.buttonTextColor as string)
            : DEFAULT_THEME.buttonTextColor,
        backgroundColor: isValidHexColor(settingsRaw.theme?.backgroundColor)
            ? (settingsRaw.theme?.backgroundColor as string)
            : DEFAULT_THEME.backgroundColor,
        surfaceColor: isValidHexColor(settingsRaw.theme?.surfaceColor)
            ? (settingsRaw.theme?.surfaceColor as string)
            : DEFAULT_THEME.surfaceColor,
        textColor: isValidHexColor(settingsRaw.theme?.textColor)
            ? (settingsRaw.theme?.textColor as string)
            : DEFAULT_THEME.textColor,
    };

    const settings: FormSettings = {
        ...settingsRaw,
        submitLabel:
            typeof settingsRaw.submitLabel === 'string' &&
            settingsRaw.submitLabel.trim() !== ''
                ? settingsRaw.submitLabel
                : DEFAULT_SETTINGS.submitLabel,
        successMessage:
            typeof settingsRaw.successMessage === 'string' &&
            settingsRaw.successMessage.trim() !== ''
                ? settingsRaw.successMessage
                : DEFAULT_SETTINGS.successMessage,
        submitRedirectEnabled: settingsRaw.submitRedirectEnabled === true,
        submitRedirectUrl:
            typeof settingsRaw.submitRedirectUrl === 'string'
                ? settingsRaw.submitRedirectUrl
                : null,
        header: {
            ...DEFAULT_SETTINGS.header,
            ...settingsRaw.header,
            title:
                typeof settingsRaw.header?.title === 'string' &&
                settingsRaw.header.title.trim() !== ''
                    ? settingsRaw.header.title
                    : fallbackTitle,
        },
        theme,
        footer: {
            ...DEFAULT_SETTINGS.footer,
            ...settingsRaw.footer,
            backgroundColor: isValidHexColor(
                settingsRaw.footer?.backgroundColor,
            )
                ? (settingsRaw.footer?.backgroundColor as string)
                : DEFAULT_SETTINGS.footer.backgroundColor,
        },
    };

    const sectionsRaw = Array.isArray(source.sections) ? source.sections : [];

    const usedKeys = new Set<string>();
    const sections: FormSection[] = sectionsRaw.map((section) => ({
        ...section,
        id:
            typeof section.id === 'string' && section.id !== ''
                ? section.id
                : 'sec_bagian_1',
        title: typeof section.title === 'string' ? section.title : '',
        description: section.description ?? null,
        fields: Array.isArray(section.fields)
            ? section.fields.map((rawField) => {
                  const field = cloneSchema(rawField);

                  if (!isAnswerableField(field)) {
                      return field;
                  }

                  const key = field.key;

                  if (
                      typeof key === 'string' &&
                      KEY_PATTERN.test(key) &&
                      !usedKeys.has(key)
                  ) {
                      usedKeys.add(key);

                      return field;
                  }

                  const label =
                      typeof field.label === 'string' ? field.label.trim() : '';
                  const fallback =
                      label !== ''
                          ? label
                          : typeof key === 'string' && key !== ''
                            ? key
                            : field.type;
                  const nextKey = uniqueKeyFromSet(usedKeys, fallback);
                  usedKeys.add(nextKey);

                  return { ...field, key: nextKey };
              })
            : [],
    }));

    return {
        ...source,
        schemaVersion: 1,
        sections,
        settings,
    };
}

function randomToken(length = 8): string {
    const alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
    const bytes = new Uint8Array(length);

    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.getRandomValues === 'function'
    ) {
        crypto.getRandomValues(bytes);
    } else {
        for (let i = 0; i < length; i += 1) {
            bytes[i] = Math.floor(Math.random() * 256);
        }
    }

    let result = '';

    for (let i = 0; i < length; i += 1) {
        result += alphabet[bytes[i] % alphabet.length];
    }

    return result;
}

export function allFieldIds(schema: FormSchema): Set<string> {
    const ids = new Set<string>();

    for (const section of schema.sections) {
        for (const field of section.fields) {
            ids.add(field.id);
        }
    }

    return ids;
}

export function allSectionIds(schema: FormSchema): Set<string> {
    return new Set(schema.sections.map((section) => section.id));
}

export function uniqueFieldId(schema: FormSchema): string {
    const existing = allFieldIds(schema);

    for (let attempt = 0; attempt < 20; attempt += 1) {
        const candidate = `fld_${randomToken(8)}`;

        if (!existing.has(candidate) && FIELD_ID_PATTERN.test(candidate)) {
            return candidate;
        }
    }

    return `fld_${Date.now().toString(36)}${randomToken(3)}`;
}

export function createEmptySection(schema: FormSchema): FormSection {
    return {
        id: uniqueSectionId(schema),
        title: `Bagian ${schema.sections.length + 1}`,
        description: null,
        fields: [],
    };
}

export function uniqueSectionId(schema: FormSchema): string {
    const existing = allSectionIds(schema);

    for (let attempt = 0; attempt < 20; attempt += 1) {
        const candidate = `sec_${randomToken(8)}`;

        if (!existing.has(candidate)) {
            return candidate;
        }
    }

    return `sec_${Date.now().toString(36)}${randomToken(3)}`;
}

export function allFieldKeys(
    schema: FormSchema,
    excludeFieldId?: string,
): Set<string> {
    const keys = new Set<string>();

    for (const section of schema.sections) {
        for (const field of section.fields) {
            if (!isAnswerableField(field) || field.id === excludeFieldId) {
                continue;
            }

            if (typeof field.key === 'string' && field.key !== '') {
                keys.add(field.key);
            }
        }
    }

    return keys;
}

export function slugKey(text: string, fallback = 'field'): string {
    let base = text
        .toLowerCase()
        .replace(/[^a-z0-9_]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .replace(/_+/g, '_');

    if (base === '' || !/^[a-z]/.test(base)) {
        base = `${fallback}_${base}`
            .replace(/_+/g, '_')
            .replace(/^_+|_+$/g, '');
    }

    if (!/^[a-z]/.test(base)) {
        base = fallback;
    }

    if (base.length > 60) {
        base = base.slice(0, 60).replace(/_+$/g, '');
    }

    return base === '' ? fallback : base;
}

function uniqueKeyFromSet(existing: Set<string>, base: string): string {
    const clean = slugKey(base, 'field');

    if (!existing.has(clean)) {
        return clean;
    }

    for (let counter = 2; counter < 1000; counter += 1) {
        const suffix = `_${counter}`;
        const candidate = `${clean.slice(0, 64 - suffix.length)}${suffix}`;

        if (!existing.has(candidate) && KEY_PATTERN.test(candidate)) {
            return candidate;
        }
    }

    return `field_${Date.now().toString(36)}`.slice(0, 64);
}

export function uniqueKey(
    schema: FormSchema,
    base: string,
    excludeFieldId?: string,
): string {
    return uniqueKeyFromSet(allFieldKeys(schema, excludeFieldId), base);
}

export type FieldLocation = {
    sectionIndex: number;
    fieldIndex: number;
    section: FormSection;
    field: FormField;
};

export function findFieldLocation(
    schema: FormSchema,
    fieldId: string,
): FieldLocation | null {
    for (
        let sectionIndex = 0;
        sectionIndex < schema.sections.length;
        sectionIndex += 1
    ) {
        const section = schema.sections[sectionIndex];
        const fieldIndex = section.fields.findIndex(
            (field) => field.id === fieldId,
        );

        if (fieldIndex >= 0) {
            return {
                sectionIndex,
                fieldIndex,
                section,
                field: section.fields[fieldIndex],
            };
        }
    }

    return null;
}

export function findField(
    schema: FormSchema,
    fieldId: string | null,
): FormField | null {
    if (!fieldId) {
        return null;
    }

    return findFieldLocation(schema, fieldId)?.field ?? null;
}

function isRegionFieldWithLevel(field: FormField, level: RegionLevel): boolean {
    return field.type === 'region_select' && field.level === level;
}

/**
 * Cari field wilayah dengan level tertentu yang paling dekat di atas field
 * lain (berdasarkan urutan section lalu field di canvas).
 */
export function findNearestRegionFieldAbove(
    schema: FormSchema,
    fieldId: string,
    level: RegionLevel,
): FormField | null {
    let nearest: FormField | null = null;

    for (const section of schema.sections) {
        for (const field of section.fields) {
            if (field.id === fieldId) {
                return nearest;
            }

            if (isRegionFieldWithLevel(field, level)) {
                nearest = field;
            }
        }
    }

    return null;
}

/**
 * Perbaiki tautan field wilayah yang kosong/tidak valid (level induk salah,
 * field induk hilang) ke kandidat terdekat di atasnya. Tautan yang levelnya
 * benar tetapi urutannya terbalik tidak diubah agar tetap memunculkan
 * peringatan validasi.
 */
export function relinkInvalidRegionFields(
    schema: FormSchema,
    onlyFieldIds?: Set<string>,
): FormSchema {
    const fieldMap = new Map<string, FormField>();

    for (const section of schema.sections) {
        for (const field of section.fields) {
            fieldMap.set(field.id, field);
        }
    }

    let changed = false;
    const sections = schema.sections.map((section) => {
        let sectionChanged = false;
        const fields = section.fields.map((field) => {
            if (field.type !== 'region_select') {
                return field;
            }

            if (onlyFieldIds && !onlyFieldIds.has(field.id)) {
                return field;
            }

            const level = field.level;

            if (!level || !REGION_LEVELS.includes(level)) {
                return field;
            }

            const parentLevel = REGION_PARENT_LEVEL[level];

            if (parentLevel === null) {
                if (field.dependsOn === null) {
                    return field;
                }

                changed = true;
                sectionChanged = true;

                return { ...field, dependsOn: null };
            }

            const currentParent =
                typeof field.dependsOn === 'string' && field.dependsOn !== ''
                    ? fieldMap.get(field.dependsOn)
                    : undefined;

            if (
                currentParent &&
                currentParent.type === 'region_select' &&
                currentParent.level === parentLevel
            ) {
                return field;
            }

            const nextParent = findNearestRegionFieldAbove(
                schema,
                field.id,
                parentLevel,
            );
            const nextDependsOn = nextParent?.id ?? '';

            if ((field.dependsOn ?? '') === nextDependsOn) {
                return field;
            }

            changed = true;
            sectionChanged = true;

            return { ...field, dependsOn: nextDependsOn };
        });

        return sectionChanged ? { ...section, fields } : section;
    });

    return changed ? { ...schema, sections } : schema;
}

export function findSection(
    schema: FormSchema,
    sectionId: string | null,
): FormSection | null {
    if (!sectionId) {
        return null;
    }

    return schema.sections.find((section) => section.id === sectionId) ?? null;
}

export function replaceField(
    schema: FormSchema,
    nextField: FormField,
): FormSchema {
    return {
        ...schema,
        sections: schema.sections.map((section) => {
            const index = section.fields.findIndex(
                (field) => field.id === nextField.id,
            );

            if (index < 0) {
                return section;
            }

            const fields = [...section.fields];
            fields[index] = nextField;

            return { ...section, fields };
        }),
    };
}

function cleanConditionalReferences(
    field: FormField,
    removedIds: Set<string>,
): FormField {
    if (!isAnswerableField(field)) {
        return field;
    }

    let next = field;

    if (next.visibleWhen && Array.isArray(next.visibleWhen.conditions)) {
        const conditions = next.visibleWhen.conditions.filter(
            (condition) =>
                condition.fieldId !== next.id &&
                !removedIds.has(condition.fieldId),
        );

        if (conditions.length === 0) {
            next = { ...next, visibleWhen: null };
        } else if (conditions.length !== next.visibleWhen.conditions.length) {
            next = {
                ...next,
                visibleWhen: { ...next.visibleWhen, conditions },
            };
        }
    }

    if (
        next.type === 'region_select' &&
        typeof next.dependsOn === 'string' &&
        removedIds.has(next.dependsOn)
    ) {
        next = {
            ...next,
            dependsOn: next.level === 'province' ? null : '',
        };
    }

    return next;
}

/**
 * Hapus field/section beserta pembersihan referensi visibleWhen & dependsOn
 * yang menggantung (docs §5, UI spec builder).
 */
export function removeSections(
    schema: FormSchema,
    sectionIds: Set<string>,
): FormSchema {
    const removedFieldIds = new Set<string>();

    for (const section of schema.sections) {
        if (sectionIds.has(section.id)) {
            for (const field of section.fields) {
                removedFieldIds.add(field.id);
            }
        }
    }

    const sections = schema.sections
        .filter((section) => !sectionIds.has(section.id))
        .map((section) => ({
            ...section,
            fields: section.fields.map((field) =>
                cleanConditionalReferences(field, removedFieldIds),
            ),
        }));

    const next = { ...schema, sections };

    return relinkInvalidRegionFields(next);
}

export function removeFields(
    schema: FormSchema,
    fieldIds: Set<string>,
): FormSchema {
    const next: FormSchema = {
        ...schema,
        sections: schema.sections.map((section) => ({
            ...section,
            fields: section.fields
                .filter((field) => !fieldIds.has(field.id))
                .map((field) => cleanConditionalReferences(field, fieldIds)),
        })),
    };

    return relinkInvalidRegionFields(next);
}

export function updateSection(
    schema: FormSchema,
    sectionId: string,
    patch: Partial<FormSection>,
): FormSchema {
    return {
        ...schema,
        sections: schema.sections.map((section) =>
            section.id === sectionId ? { ...section, ...patch } : section,
        ),
    };
}

export function duplicateFieldInSchema(
    schema: FormSchema,
    fieldId: string,
): { schema: FormSchema; newField: FormField | null } {
    const location = findFieldLocation(schema, fieldId);

    if (!location) {
        return { schema, newField: null };
    }

    const original = location.field;
    const newId = uniqueFieldId(schema);
    const copy: FormField = cloneSchema(original);
    copy.id = newId;

    if (isAnswerableField(copy)) {
        const baseKey =
            typeof original.key === 'string' && original.key !== ''
                ? `${original.key}_copy`
                : 'field_copy';
        copy.key = uniqueKey(schema, baseKey);
        copy.label =
            typeof original.label === 'string' && original.label.trim() !== ''
                ? `${original.label} (salinan)`
                : original.label;

        if (copy.visibleWhen && Array.isArray(copy.visibleWhen.conditions)) {
            const conditions = copy.visibleWhen.conditions.filter(
                (condition) => condition.fieldId !== newId,
            );

            copy.visibleWhen =
                conditions.length > 0
                    ? { ...copy.visibleWhen, conditions }
                    : null;
        }

        if (copy.type === 'region_select' && copy.dependsOn === newId) {
            copy.dependsOn = copy.level === 'province' ? null : '';
        }
    }

    const sections = schema.sections.map((section, sectionIndex) => {
        if (sectionIndex !== location.sectionIndex) {
            return section;
        }

        const fields = [...section.fields];
        fields.splice(location.fieldIndex + 1, 0, copy);

        return { ...section, fields };
    });

    return { schema: { ...schema, sections }, newField: copy };
}

export function moveFieldToSection(
    schema: FormSchema,
    fieldId: string,
    targetSectionId: string,
    targetIndex: number,
): FormSchema {
    const location = findFieldLocation(schema, fieldId);

    if (!location) {
        return schema;
    }

    const field = location.field;

    if (location.section.id === targetSectionId) {
        const fields = [...location.section.fields];
        const [moved] = fields.splice(location.fieldIndex, 1);
        const boundedIndex = Math.max(0, Math.min(targetIndex, fields.length));
        fields.splice(boundedIndex, 0, moved);

        return {
            ...schema,
            sections: schema.sections.map((section) =>
                section.id === targetSectionId
                    ? { ...section, fields }
                    : section,
            ),
        };
    }

    return {
        ...schema,
        sections: schema.sections.map((section) => {
            if (section.id === location.section.id) {
                return {
                    ...section,
                    fields: section.fields.filter(
                        (item) => item.id !== fieldId,
                    ),
                };
            }

            if (section.id === targetSectionId) {
                const fields = [...section.fields];
                const boundedIndex = Math.max(
                    0,
                    Math.min(targetIndex, fields.length),
                );
                fields.splice(boundedIndex, 0, field);

                return { ...section, fields };
            }

            return section;
        }),
    };
}

export function moveFieldByOffset(
    schema: FormSchema,
    fieldId: string,
    offset: number,
): FormSchema {
    const location = findFieldLocation(schema, fieldId);

    if (!location) {
        return schema;
    }

    const nextIndex = location.fieldIndex + offset;

    if (nextIndex < 0 || nextIndex >= location.section.fields.length) {
        return schema;
    }

    const fields = [...location.section.fields];
    const [moved] = fields.splice(location.fieldIndex, 1);
    fields.splice(nextIndex, 0, moved);

    return {
        ...schema,
        sections: schema.sections.map((section, index) =>
            index === location.sectionIndex ? { ...section, fields } : section,
        ),
    };
}

export function moveSectionByOffset(
    schema: FormSchema,
    sectionId: string,
    offset: number,
): FormSchema {
    const index = schema.sections.findIndex(
        (section) => section.id === sectionId,
    );

    if (index < 0) {
        return schema;
    }

    const nextIndex = index + offset;

    if (nextIndex < 0 || nextIndex >= schema.sections.length) {
        return schema;
    }

    const sections = [...schema.sections];
    const [moved] = sections.splice(index, 1);
    sections.splice(nextIndex, 0, moved);

    return { ...schema, sections };
}

export type SchemaIssues = {
    general: string[];
    sections: Record<string, string[]>;
    fields: Record<string, string[]>;
    total: number;
};

/**
 * Validasi client yang mencerminkan aturan publish backend (docs/03 §7.2)
 * untuk menandai konfigurasi invalid di inspector. Server tetap otoritatif.
 */
export function collectSchemaIssues(
    schema: FormSchema,
    assets?: FormAsset[],
): SchemaIssues {
    const general: string[] = [];
    const sectionsIssues: Record<string, string[]> = {};
    const fieldsIssues: Record<string, string[]> = {};

    const addFieldIssue = (fieldId: string, message: string): void => {
        const list = fieldsIssues[fieldId] ?? [];
        list.push(message);
        fieldsIssues[fieldId] = list;
    };

    const addSectionIssue = (sectionId: string, message: string): void => {
        const list = sectionsIssues[sectionId] ?? [];
        list.push(message);
        sectionsIssues[sectionId] = list;
    };

    if (schema.schemaVersion !== 1) {
        general.push('schemaVersion harus bernilai 1.');
    }

    if (!Array.isArray(schema.sections) || schema.sections.length === 0) {
        general.push('Minimal satu section diperlukan.');
    }

    const seenSectionIds = new Set<string>();
    const seenFieldIds = new Set<string>();
    const seenKeys = new Map<string, string>();
    const fieldMap = new Map<string, FormField>();
    const fieldOrder = new Map<string, number>();
    const answerableFields: FormField[] = [];
    const assetIds = assets ? new Set(assets.map((asset) => asset.id)) : null;
    let fieldOrderIndex = 0;

    // Daftarkan semua field lebih dulu agar validasi relasi wilayah (field
    // induk bisa berada setelah field anak) dan urutannya akurat.
    for (const section of schema.sections ?? []) {
        if (!Array.isArray(section.fields)) {
            continue;
        }

        for (const field of section.fields) {
            if (typeof field.id === 'string' && field.id !== '') {
                fieldMap.set(field.id, field);
                fieldOrder.set(field.id, fieldOrderIndex);
            }

            fieldOrderIndex += 1;
        }
    }

    for (const section of schema.sections ?? []) {
        if (typeof section.id !== 'string' || !section.id.startsWith('sec_')) {
            addSectionIssue(
                section.id || 'unknown',
                'ID section harus string berawalan sec_.',
            );
        } else if (seenSectionIds.has(section.id)) {
            addSectionIssue(section.id, `ID section duplikat (${section.id}).`);
        } else {
            seenSectionIds.add(section.id);
        }

        if (typeof section.title !== 'string' || section.title.trim() === '') {
            addSectionIssue(
                section.id,
                'Judul section wajib diisi sebelum publish.',
            );
        }

        if (
            section.description !== undefined &&
            section.description !== null &&
            typeof section.description !== 'string'
        ) {
            addSectionIssue(
                section.id,
                'Deskripsi section harus berupa teks atau null.',
            );
        }

        if (!Array.isArray(section.fields)) {
            addSectionIssue(section.id, 'Fields section harus berupa array.');
            continue;
        }

        for (const field of section.fields) {
            if (typeof field.id !== 'string' || !field.id.startsWith('fld_')) {
                addFieldIssue(
                    field.id || 'unknown',
                    'ID field harus string berawalan fld_.',
                );
            } else if (seenFieldIds.has(field.id)) {
                addFieldIssue(field.id, `ID field duplikat (${field.id}).`);
            } else {
                seenFieldIds.add(field.id);
            }

            if (typeof field.id === 'string' && field.id !== '') {
                fieldMap.set(field.id, field);
            }

            if (
                !Number.isInteger(field.width) ||
                field.width < 1 ||
                field.width > 12
            ) {
                addFieldIssue(field.id, 'Lebar field harus integer 1–12.');
            }

            if (!isAnswerableField(field)) {
                validatePresentationField(field, addFieldIssue, assetIds);
                continue;
            }

            answerableFields.push(field);
            validateAnswerableField(
                field,
                fieldsIssues,
                addFieldIssue,
                seenKeys,
                fieldMap,
                fieldOrder,
                assetIds,
            );
        }
    }

    if (answerableFields.length === 0) {
        general.push('Minimal satu field answerable diperlukan.');
    }

    // Validasi referensi & siklus visibleWhen (setelah semua field terdaftar).
    for (const field of answerableFields) {
        validateVisibleWhenField(field, fieldMap, addFieldIssue);
    }

    const cyclic = findVisibilityCycleFieldIds(schema);

    for (const fieldId of cyclic) {
        addFieldIssue(
            fieldId,
            'Logika tampil (visibleWhen) membentuk siklus referensi.',
        );
    }

    validateSettings(schema.settings, general, assetIds);

    const total =
        general.length +
        Object.values(sectionsIssues).reduce(
            (sum, list) => sum + list.length,
            0,
        ) +
        Object.values(fieldsIssues).reduce((sum, list) => sum + list.length, 0);

    return { general, sections: sectionsIssues, fields: fieldsIssues, total };
}

function validatePresentationField(
    field: FormField,
    addIssue: (fieldId: string, message: string) => void,
    assetIds: Set<number> | null,
): void {
    if (
        typeof field.id === 'string' &&
        field.id !== '' &&
        !field.id.startsWith('fld_')
    ) {
        addIssue(field.id, 'ID field harus berawalan fld_.');
    }

    if (field.type === 'heading') {
        const text = field.text;

        if (
            typeof text !== 'string' ||
            text.trim() === '' ||
            charLength(text.trim()) > 200
        ) {
            addIssue(field.id, 'Judul wajib memiliki teks 1–200 karakter.');
        }
    }

    if (field.type === 'paragraph') {
        const text = field.text;

        if (
            typeof text !== 'string' ||
            text.trim() === '' ||
            charLength(text.trim()) > 5000
        ) {
            addIssue(field.id, 'Paragraf wajib memiliki teks 1–5000 karakter.');
        }
    }

    if (field.type === 'image') {
        if (
            !Number.isInteger(field.assetId) ||
            (field.assetId as number) <= 0
        ) {
            addIssue(field.id, 'Gambar wajib memilih aset.');
        } else if (assetIds && !assetIds.has(field.assetId as number)) {
            addIssue(field.id, 'Aset gambar tidak ditemukan pada form ini.');
        }

        if (
            field.alt !== undefined &&
            field.alt !== null &&
            (typeof field.alt !== 'string' ||
                charLength(field.alt.trim()) > 200)
        ) {
            addIssue(field.id, 'Teks alternatif gambar maksimal 200 karakter.');
        }

        if (
            field.caption !== undefined &&
            field.caption !== null &&
            (typeof field.caption !== 'string' ||
                charLength(field.caption.trim()) > 300)
        ) {
            addIssue(field.id, 'Keterangan gambar maksimal 300 karakter.');
        }
    }
}

function validateAnswerableField(
    field: FormField,
    fieldsIssues: Record<string, string[]>,
    addIssue: (fieldId: string, message: string) => void,
    seenKeys: Map<string, string>,
    fieldMap: Map<string, FormField>,
    fieldOrder: Map<string, number>,
    assetIds: Set<number> | null,
): void {
    void fieldsIssues;
    void assetIds;

    if (typeof field.id !== 'string' || !FIELD_ID_PATTERN.test(field.id)) {
        addIssue(field.id, 'Format ID field harus ^fld_[a-z0-9_]{4,48}$.');
    }

    if (typeof field.label !== 'string' || field.label.trim() === '') {
        addIssue(field.id, 'Label wajib diisi sebelum publish.');
    } else if (charLength(field.label.trim()) > 200) {
        addIssue(field.id, 'Label maksimal 200 karakter.');
    }

    const key = field.key;

    if (typeof key !== 'string' || key === '') {
        addIssue(field.id, 'Nama internal field belum terisi.');
    } else {
        if (!KEY_PATTERN.test(key)) {
            addIssue(field.id, 'Nama internal field tidak valid.');
        }

        const existing = seenKeys.get(key);

        if (existing && existing !== field.id) {
            addIssue(field.id, 'Nama internal field ganda dengan field lain.');
        } else {
            seenKeys.set(key, field.id);
        }
    }

    if (field.placeholder !== undefined && field.placeholder !== null) {
        if (
            typeof field.placeholder !== 'string' ||
            charLength(field.placeholder.trim()) > 200
        ) {
            addIssue(field.id, 'Placeholder maksimal 200 karakter.');
        }
    }

    if (field.helpText !== undefined && field.helpText !== null) {
        if (
            typeof field.helpText !== 'string' ||
            charLength(field.helpText.trim()) > 500
        ) {
            addIssue(field.id, 'Teks bantuan maksimal 500 karakter.');
        }
    }

    if (typeof field.required !== 'boolean') {
        addIssue(field.id, 'Status wajib (required) harus boolean.');
    }

    const validation = field.validation;

    if (
        validation !== undefined &&
        validation !== null &&
        typeof validation !== 'object'
    ) {
        addIssue(field.id, 'Konfigurasi validasi tidak valid.');
    }

    const hasDefault =
        field.defaultValue !== undefined && field.defaultValue !== null;

    switch (field.type) {
        case 'text':
            validateTextType(field, 255, 255, addIssue, hasDefault);
            break;
        case 'textarea':
            validateTextType(field, 10000, 5000, addIssue, hasDefault);
            break;
        case 'email':
            if (hasDefault) {
                if (typeof field.defaultValue !== 'string') {
                    addIssue(field.id, 'Nilai default harus berupa email.');
                } else {
                    const trimmed = field.defaultValue.trim();

                    if (
                        charLength(trimmed) > 254 ||
                        !EMAIL_PATTERN.test(trimmed)
                    ) {
                        addIssue(
                            field.id,
                            'Nilai default harus email valid maksimal 254 karakter.',
                        );
                    }
                }
            }
            break;
        case 'phone':
            if (hasDefault) {
                if (typeof field.defaultValue !== 'string') {
                    addIssue(
                        field.id,
                        'Nilai default harus berupa nomor telepon.',
                    );
                } else {
                    const trimmed = field.defaultValue.trim();
                    const digits = trimmed.replace(/\D/g, '');
                    const length = charLength(trimmed);

                    if (
                        length < 6 ||
                        length > 20 ||
                        !PHONE_PATTERN.test(trimmed) ||
                        digits.length < 6 ||
                        digits.length > 15
                    ) {
                        addIssue(
                            field.id,
                            'Nilai default harus nomor telepon valid 6–20 karakter dan 6–15 digit.',
                        );
                    }
                }
            }
            break;
        case 'number':
        case 'currency':
        case 'stepper':
            validateIntegerType(field, addIssue, hasDefault);
            break;
        case 'date_parts':
            validateDateType(field, addIssue, hasDefault);
            break;
        case 'select':
        case 'radio':
            validateOptionsType(field, addIssue, hasDefault);
            break;
        case 'region_select':
            validateRegionType(
                field,
                fieldMap,
                fieldOrder,
                addIssue,
                hasDefault,
            );
            break;
        case 'file_upload':
            validateFileUploadType(field, addIssue, hasDefault);
            break;
    }
}

function readValidation(field: FormField): Record<string, unknown> {
    return field.validation && typeof field.validation === 'object'
        ? (field.validation as unknown as Record<string, unknown>)
        : {};
}

function validateTextType(
    field: FormField,
    maxAllowed: number,
    defaultMax: number,
    addIssue: (fieldId: string, message: string) => void,
    hasDefault: boolean,
): void {
    const validation = readValidation(field);
    let min = 0;
    let max = defaultMax;

    if ('minLength' in validation && validation.minLength !== undefined) {
        const value = validation.minLength;

        if (!Number.isInteger(value) || (value as number) < 0) {
            addIssue(field.id, 'validation.minLength harus integer ≥ 0.');
        } else {
            min = value as number;
        }
    }

    if ('maxLength' in validation && validation.maxLength !== undefined) {
        const value = validation.maxLength;

        if (
            !Number.isInteger(value) ||
            (value as number) < 1 ||
            (value as number) > maxAllowed
        ) {
            addIssue(
                field.id,
                `validation.maxLength harus integer 1–${maxAllowed}.`,
            );
        } else {
            max = value as number;
        }
    }

    if (min > max) {
        addIssue(
            field.id,
            'validation.minLength tidak boleh lebih besar dari maxLength.',
        );
    }

    if (!hasDefault) {
        return;
    }

    if (typeof field.defaultValue !== 'string') {
        addIssue(field.id, 'Nilai default harus berupa teks.');

        return;
    }

    const length = charLength(field.defaultValue.trim());

    if (length < min || length > max) {
        addIssue(
            field.id,
            `Nilai default di luar batas panjang ${min}–${max}.`,
        );
    }
}

function validateIntegerType(
    field: FormField,
    addIssue: (fieldId: string, message: string) => void,
    hasDefault: boolean,
): void {
    const validation = readValidation(field);
    let min: number | null = field.type === 'number' ? null : 0;
    let max: number | null =
        field.type === 'currency'
            ? 999999999999
            : field.type === 'stepper'
              ? 9999
              : null;

    if ('min' in validation && validation.min !== undefined) {
        if (!Number.isInteger(validation.min)) {
            addIssue(field.id, 'validation.min harus integer.');
        } else {
            min = validation.min as number;
        }
    }

    if ('max' in validation && validation.max !== undefined) {
        if (!Number.isInteger(validation.max)) {
            addIssue(field.id, 'validation.max harus integer.');
        } else {
            max = validation.max as number;
        }
    }

    if (min !== null && max !== null && min > max) {
        addIssue(field.id, 'validation.min tidak boleh lebih besar dari max.');
    }

    if (!hasDefault) {
        return;
    }

    if (!Number.isInteger(field.defaultValue)) {
        addIssue(field.id, 'Nilai default harus bilangan bulat.');

        return;
    }

    const value = field.defaultValue as number;

    if ((min !== null && value < min) || (max !== null && value > max)) {
        addIssue(field.id, 'Nilai default di luar rentang yang diizinkan.');
    }
}

function validateDateType(
    field: FormField,
    addIssue: (fieldId: string, message: string) => void,
    hasDefault: boolean,
): void {
    const validation = readValidation(field);
    let minDate: string | null = null;
    let maxDate: string | null = null;

    if (
        'minDate' in validation &&
        validation.minDate !== undefined &&
        validation.minDate !== null
    ) {
        if (!isValidIsoDate(validation.minDate)) {
            addIssue(
                field.id,
                'validation.minDate harus tanggal YYYY-MM-DD valid.',
            );
        } else {
            minDate = validation.minDate;
        }
    }

    if (
        'maxDate' in validation &&
        validation.maxDate !== undefined &&
        validation.maxDate !== null
    ) {
        if (!isValidIsoDate(validation.maxDate)) {
            addIssue(
                field.id,
                'validation.maxDate harus tanggal YYYY-MM-DD valid.',
            );
        } else {
            maxDate = validation.maxDate;
        }
    }

    if (minDate !== null && maxDate !== null && minDate > maxDate) {
        addIssue(
            field.id,
            'validation.minDate tidak boleh lebih besar dari maxDate.',
        );
    }

    if (!hasDefault) {
        return;
    }

    if (!isValidIsoDate(field.defaultValue)) {
        addIssue(field.id, 'Nilai default harus tanggal YYYY-MM-DD valid.');

        return;
    }

    if (
        (minDate !== null && field.defaultValue < minDate) ||
        (maxDate !== null && field.defaultValue > maxDate)
    ) {
        addIssue(field.id, 'Nilai default di luar rentang tanggal.');
    }
}

function validateOptionsType(
    field: FormField,
    addIssue: (fieldId: string, message: string) => void,
    hasDefault: boolean,
): void {
    const options = field.options;
    const validValues: string[] = [];

    if (!Array.isArray(options) || options.length < 1 || options.length > 100) {
        addIssue(field.id, 'Options wajib berisi 1–100 opsi.');
    } else {
        const seen = new Set<string>();

        for (const option of options) {
            if (!option || typeof option !== 'object') {
                addIssue(field.id, 'Setiap opsi harus berupa objek.');
                continue;
            }

            const value = option.value;
            const label = option.label;

            if (
                typeof value !== 'string' ||
                !OPTION_VALUE_PATTERN.test(value)
            ) {
                addIssue(
                    field.id,
                    `Value opsi "${String(value ?? '')}" tidak valid (huruf kecil, angka, - atau _).`,
                );
            } else if (seen.has(value)) {
                addIssue(field.id, `Value opsi duplikat (${value}).`);
            } else {
                seen.add(value);
                validValues.push(value);
            }

            if (
                typeof label !== 'string' ||
                label.trim() === '' ||
                charLength(label.trim()) > 150
            ) {
                addIssue(
                    field.id,
                    'Label opsi wajib diisi maksimal 150 karakter.',
                );
            }
        }
    }

    if (hasDefault) {
        if (typeof field.defaultValue !== 'string') {
            addIssue(field.id, 'Nilai default harus berupa teks.');
        } else if (
            validValues.length > 0 &&
            !validValues.includes(field.defaultValue)
        ) {
            addIssue(field.id, 'Nilai default harus salah satu option.value.');
        }
    }

    if (
        field.type === 'radio' &&
        field.layout !== undefined &&
        field.layout !== null
    ) {
        if (typeof field.layout !== 'object') {
            addIssue(field.id, 'Layout radio harus berupa objek.');
        } else if (
            field.layout.optionColumns !== undefined &&
            ![1, 2, 3].includes(field.layout.optionColumns)
        ) {
            addIssue(field.id, 'Jumlah kolom radio harus 1, 2, atau 3.');
        }
    }
}

function validateRegionType(
    field: FormField,
    fieldMap: Map<string, FormField>,
    fieldOrder: Map<string, number>,
    addIssue: (fieldId: string, message: string) => void,
    hasDefault: boolean,
): void {
    const level = field.level;

    if (!level || !REGION_LEVELS.includes(level)) {
        addIssue(field.id, 'Level region tidak valid.');
    } else {
        const parentLevel = REGION_PARENT_LEVEL[level];
        const dependsOn = field.dependsOn;

        if (parentLevel === null) {
            if (
                dependsOn !== null &&
                dependsOn !== undefined &&
                dependsOn !== ''
            ) {
                addIssue(
                    field.id,
                    'Field provinsi tidak boleh memiliki dependsOn.',
                );
            }
        } else if (typeof dependsOn !== 'string' || dependsOn === '') {
            addIssue(
                field.id,
                `dependsOn wajib menunjuk field ${REGION_LEVEL_LABELS[parentLevel]}.`,
            );
        } else if (dependsOn === field.id) {
            addIssue(
                field.id,
                'dependsOn tidak boleh merujuk dirinya sendiri.',
            );
        } else {
            const parent = fieldMap.get(dependsOn);

            if (!parent) {
                addIssue(
                    field.id,
                    `dependsOn ${dependsOn} tidak ditemukan di schema.`,
                );
            } else if (parent.type !== 'region_select') {
                addIssue(
                    field.id,
                    'dependsOn harus berupa field region_select.',
                );
            } else if (parent.level !== parentLevel) {
                addIssue(
                    field.id,
                    `dependsOn harus level ${REGION_LEVEL_LABELS[parentLevel]}, bukan ${parent.level ? REGION_LEVEL_LABELS[parent.level] : 'tidak valid'}.`,
                );
            } else {
                const parentOrder = fieldOrder.get(dependsOn);
                const childOrder = fieldOrder.get(field.id);

                if (
                    parentOrder !== undefined &&
                    childOrder !== undefined &&
                    parentOrder > childOrder
                ) {
                    addIssue(
                        field.id,
                        'Field induk wilayah harus berada di atas field ini (urutan terbalik).',
                    );
                }
            }
        }
    }

    if (hasDefault) {
        if (
            typeof field.defaultValue !== 'string' ||
            field.defaultValue.trim() === '' ||
            charLength(field.defaultValue.trim()) > 15
        ) {
            addIssue(field.id, 'Nilai default harus kode wilayah yang valid.');
        }
    }
}

function validateFileUploadType(
    field: FormField,
    addIssue: (fieldId: string, message: string) => void,
    hasDefault: boolean,
): void {
    let multiple = false;

    if (field.multiple !== undefined) {
        if (typeof field.multiple !== 'boolean') {
            addIssue(field.id, 'multiple harus boolean.');
        } else {
            multiple = field.multiple;
        }
    }

    let maxFiles = 1;

    if (field.maxFiles !== undefined) {
        if (
            !Number.isInteger(field.maxFiles) ||
            field.maxFiles < 1 ||
            field.maxFiles > 5
        ) {
            addIssue(field.id, 'maxFiles harus integer 1–5.');
        } else {
            maxFiles = field.maxFiles;
        }
    }

    if (!multiple && maxFiles !== 1) {
        addIssue(field.id, 'Jika multiple=false maka maxFiles harus 1.');
    }

    if (field.accept !== undefined) {
        if (!Array.isArray(field.accept) || field.accept.length === 0) {
            addIssue(field.id, 'accept harus berisi minimal satu tipe MIME.');
        } else {
            for (const mime of field.accept) {
                if (
                    !(ALLOWED_ACCEPT_MIMES as readonly string[]).includes(mime)
                ) {
                    addIssue(
                        field.id,
                        'accept berisi tipe MIME yang tidak diizinkan.',
                    );
                    break;
                }
            }
        }
    }

    if (hasDefault) {
        addIssue(field.id, 'file_upload tidak mendukung nilai default.');
    }
}

function matchesConditionValueType(value: unknown, target: FormField): boolean {
    if (
        target.type === 'number' ||
        target.type === 'currency' ||
        target.type === 'stepper'
    ) {
        return typeof value === 'number' && Number.isFinite(value);
    }

    if (target.type === 'date_parts') {
        return isValidIsoDate(value);
    }

    if (target.type === 'file_upload') {
        return false;
    }

    return typeof value === 'string';
}

function validateVisibleWhenField(
    field: FormField,
    fieldMap: Map<string, FormField>,
    addIssue: (fieldId: string, message: string) => void,
): void {
    const rule = field.visibleWhen;

    if (rule === null || rule === undefined) {
        return;
    }

    if (typeof rule !== 'object' || Array.isArray(rule)) {
        addIssue(field.id, 'visibleWhen harus berupa objek atau null.');

        return;
    }

    if (rule.logic !== 'all' && rule.logic !== 'any') {
        addIssue(field.id, 'visibleWhen.logic harus all atau any.');
    }

    if (
        !Array.isArray(rule.conditions) ||
        rule.conditions.length < 1 ||
        rule.conditions.length > 10
    ) {
        addIssue(field.id, 'visibleWhen.conditions wajib berisi 1–10 kondisi.');

        return;
    }

    for (const condition of rule.conditions) {
        const targetId = condition.fieldId;

        if (typeof targetId !== 'string' || targetId === '') {
            addIssue(field.id, 'Kondisi tampil belum memilih field target.');
            continue;
        }

        if (targetId === field.id) {
            addIssue(
                field.id,
                'Kondisi tampil tidak boleh merujuk field itu sendiri.',
            );
            continue;
        }

        const target = fieldMap.get(targetId);

        if (!target) {
            addIssue(
                field.id,
                `Kondisi tampil merujuk field ${targetId} yang tidak ditemukan.`,
            );
            continue;
        }

        if (!isAnswerableField(target)) {
            addIssue(
                field.id,
                'Kondisi tampil tidak boleh merujuk blok presentasi.',
            );
            continue;
        }

        const allowed = operatorsForField(target);

        if (!allowed.includes(condition.operator as LogicOperator)) {
            addIssue(
                field.id,
                `Operator ${String(condition.operator)} tidak diizinkan untuk tipe field ${target.type}.`,
            );
            continue;
        }

        const operator = condition.operator;

        if (operator === 'empty' || operator === 'not_empty') {
            if (condition.value !== undefined && condition.value !== null) {
                addIssue(
                    field.id,
                    `Operator ${operator} tidak memerlukan value.`,
                );
            }

            continue;
        }

        if (target.type === 'file_upload') {
            addIssue(
                field.id,
                'Operator selain empty/not_empty tidak diizinkan untuk file_upload.',
            );
            continue;
        }

        if (operator === 'eq' || operator === 'neq') {
            if (!matchesConditionValueType(condition.value, target)) {
                addIssue(
                    field.id,
                    'Tipe value kondisi tidak cocok dengan tipe field target.',
                );
            }

            continue;
        }

        if (operator === 'in' || operator === 'not_in') {
            const value = condition.value;

            if (
                !Array.isArray(value) ||
                value.length < 1 ||
                value.length > 20
            ) {
                addIssue(
                    field.id,
                    `Value untuk operator ${operator} harus array 1–20 nilai.`,
                );
                continue;
            }

            if (
                !value.every((item) => matchesConditionValueType(item, target))
            ) {
                addIssue(
                    field.id,
                    'Salah satu nilai kondisi tidak cocok dengan tipe field target.',
                );
            }

            continue;
        }

        // gt/gte/lt/lte
        if (target.type === 'date_parts') {
            if (!isValidIsoDate(condition.value)) {
                addIssue(
                    field.id,
                    `Value untuk operator ${operator} harus tanggal ISO valid.`,
                );
            }
        } else if (isNumericTarget(target)) {
            if (
                typeof condition.value !== 'number' ||
                !Number.isFinite(condition.value)
            ) {
                addIssue(
                    field.id,
                    `Value untuk operator ${operator} harus berupa angka.`,
                );
            }
        } else {
            addIssue(
                field.id,
                `Operator ${operator} tidak didukung untuk tipe field target.`,
            );
        }
    }
}

function validateSettings(
    settings: FormSettings | undefined,
    general: string[],
    assetIds: Set<number> | null,
): void {
    if (!settings || typeof settings !== 'object') {
        general.push('settings wajib berupa objek.');

        return;
    }

    if (settings.submitLabel !== undefined) {
        if (
            typeof settings.submitLabel !== 'string' ||
            settings.submitLabel.trim() === '' ||
            charLength(settings.submitLabel.trim()) > 80
        ) {
            general.push('Label tombol kirim harus 1–80 karakter.');
        }
    }

    if (settings.successMessage !== undefined) {
        if (
            typeof settings.successMessage !== 'string' ||
            settings.successMessage.trim() === '' ||
            charLength(settings.successMessage.trim()) > 255
        ) {
            general.push('Pesan sukses harus 1–255 karakter.');
        }
    }

    if (
        settings.submitRedirectEnabled !== undefined &&
        typeof settings.submitRedirectEnabled !== 'boolean'
    ) {
        general.push('Pengalihan tombol kirim harus berupa boolean.');
    }

    const redirectEnabled = settings.submitRedirectEnabled === true;
    const redirectUrl = settings.submitRedirectUrl;

    if (redirectUrl !== undefined && redirectUrl !== null) {
        if (typeof redirectUrl !== 'string') {
            general.push('URL pengalihan tombol kirim harus berupa teks.');
        } else if (charLength(redirectUrl.trim()) > 2048) {
            general.push('URL pengalihan tombol kirim maksimal 2048 karakter.');
        } else if (redirectEnabled && redirectUrl.trim() === '') {
            general.push(
                'URL pengalihan tombol kirim wajib diisi saat pengalihan aktif.',
            );
        } else if (redirectEnabled && !isValidHttpsUrl(redirectUrl)) {
            general.push(
                'URL pengalihan tombol kirim harus URL https:// yang valid (contoh https://wa.me/628123456789).',
            );
        }
    } else if (redirectEnabled) {
        general.push(
            'URL pengalihan tombol kirim wajib diisi saat pengalihan aktif.',
        );
    }

    const header = settings.header;

    if (!header || typeof header !== 'object') {
        general.push('Header form wajib diatur.');
    } else {
        if (
            typeof header.title !== 'string' ||
            header.title.trim() === '' ||
            charLength(header.title.trim()) > 200
        ) {
            general.push('Judul header harus 1–200 karakter.');
        }

        if (header.subtitle !== undefined && header.subtitle !== null) {
            if (
                typeof header.subtitle !== 'string' ||
                charLength(header.subtitle.trim()) > 300
            ) {
                general.push('Subjudul header maksimal 300 karakter.');
            }
        }

        if (header.assetId !== undefined && header.assetId !== null) {
            if (!Number.isInteger(header.assetId) || header.assetId <= 0) {
                general.push('Aset logo header tidak valid.');
            } else if (assetIds && !assetIds.has(header.assetId)) {
                general.push('Aset logo header tidak ditemukan pada form ini.');
            }
        }
    }

    const theme = settings.theme;

    if (!theme || typeof theme !== 'object') {
        general.push('Tema form wajib diatur.');
    } else {
        const colorEntries: Array<[string, string | undefined]> = [
            ['primaryColor', theme.primaryColor],
            ['buttonTextColor', theme.buttonTextColor],
            ['backgroundColor', theme.backgroundColor],
            ['surfaceColor', theme.surfaceColor],
            ['textColor', theme.textColor],
        ];

        for (const [key, value] of colorEntries) {
            if (!isValidHexColor(value)) {
                general.push(`Warna tema ${key} harus format hex #RRGGBB.`);
            }
        }
    }

    const footer = settings.footer;

    if (!footer || typeof footer !== 'object') {
        general.push('Footer form wajib diatur.');
    } else {
        if (!isValidHexColor(footer.backgroundColor)) {
            general.push('Warna latar footer harus format hex #RRGGBB.');
        }

        if (footer.text !== undefined && footer.text !== null) {
            if (
                typeof footer.text !== 'string' ||
                charLength(footer.text.trim()) > 300
            ) {
                general.push('Teks footer maksimal 300 karakter.');
            }
        }
    }
}

export function settingsFromSchema(schema: FormSchema): Required<FormSettings> {
    const settings = schema.settings ?? {};

    return {
        submitLabel: settings.submitLabel ?? DEFAULT_SETTINGS.submitLabel,
        successMessage:
            settings.successMessage ?? DEFAULT_SETTINGS.successMessage,
        submitRedirectEnabled: settings.submitRedirectEnabled === true,
        submitRedirectUrl:
            typeof settings.submitRedirectUrl === 'string'
                ? settings.submitRedirectUrl
                : null,
        header: {
            assetId: settings.header?.assetId ?? null,
            title: settings.header?.title ?? '',
            subtitle: settings.header?.subtitle ?? null,
        },
        theme: {
            primaryColor:
                settings.theme?.primaryColor ?? DEFAULT_THEME.primaryColor,
            buttonTextColor:
                settings.theme?.buttonTextColor ??
                DEFAULT_THEME.buttonTextColor,
            backgroundColor:
                settings.theme?.backgroundColor ??
                DEFAULT_THEME.backgroundColor,
            surfaceColor:
                settings.theme?.surfaceColor ?? DEFAULT_THEME.surfaceColor,
            textColor: settings.theme?.textColor ?? DEFAULT_THEME.textColor,
        },
        footer: {
            text: settings.footer?.text ?? null,
            backgroundColor:
                settings.footer?.backgroundColor ??
                DEFAULT_SETTINGS.footer.backgroundColor,
        },
    };
}

/** Ringkasan label field untuk kartu canvas. */
export function fieldDisplayLabel(field: FormField): string {
    if (isAnswerableField(field)) {
        const label = typeof field.label === 'string' ? field.label.trim() : '';

        return label !== '' ? label : '(Tanpa label)';
    }

    if (field.type === 'heading') {
        return typeof field.text === 'string' && field.text.trim() !== ''
            ? field.text.trim()
            : '(Judul kosong)';
    }

    if (field.type === 'paragraph') {
        const text = typeof field.text === 'string' ? field.text.trim() : '';

        return text !== '' ? text : '(Paragraf kosong)';
    }

    if (field.type === 'payment_info') {
        return 'Informasi Pembayaran';
    }

    return field.assetId ? 'Gambar' : '(Gambar belum dipilih)';
}

function scalarToInputString(value: unknown): string {
    if (typeof value === 'string' || typeof value === 'number') {
        return String(value);
    }

    return '';
}

export function conditionValueForInput(
    operator: LogicOperator,
    value: unknown,
): string {
    if (operator === 'in' || operator === 'not_in') {
        if (Array.isArray(value)) {
            return value.map((item) => scalarToInputString(item)).join(', ');
        }

        return '';
    }

    if (operator === 'empty' || operator === 'not_empty') {
        return '';
    }

    return scalarToInputString(value);
}

export function visibleWhenHasValue(value: VisibleWhen): boolean {
    return value.conditions.some((condition) => !isValueEmpty(condition.value));
}
