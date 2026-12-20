import { formatCurrency, formatNumber } from '@/lib/format';
import { isAnswerableField } from '@/lib/schema-utils';
import type { FileMeta, FormField, FormSchema, FormSection } from '@/types';

/**
 * Helper format tampilan jawaban submission sesuai docs/03-form-schema.md §9.
 * Nilai yang diterima adalah jawaban kanonik dari server.
 */

export function isEmptyAnswerValue(value: unknown): boolean {
    if (value === null || value === undefined) {
        return true;
    }

    if (typeof value === 'string') {
        return value.trim() === '';
    }

    if (Array.isArray(value)) {
        return value.length === 0;
    }

    return false;
}

export function fileIdsFromAnswer(value: unknown): string[] {
    if (!Array.isArray(value)) {
        return [];
    }

    const ids: string[] = [];

    for (const item of value) {
        if (typeof item === 'string' || typeof item === 'number') {
            const id = String(item);

            if (id !== '' && !ids.includes(id)) {
                ids.push(id);
            }
        }
    }

    return ids;
}

export function findFileMeta(
    files: Record<string, FileMeta>,
    id: string,
): FileMeta | null {
    const direct = files[id];

    if (direct) {
        return direct;
    }

    const match = Object.values(files).find((meta) => String(meta.id) === id);

    return match ?? null;
}

/**
 * Format nilai skalar field answerable menjadi teks tampilan.
 * `file_upload` ditangani terpisah oleh komponen karena butuh tautan file.
 */
export function formatFieldAnswer(field: FormField, value: unknown): string {
    if (isEmptyAnswerValue(value)) {
        return '';
    }

    switch (field.type) {
        case 'select':
        case 'radio': {
            const raw =
                typeof value === 'string' ? value : String(value as number);
            const option = (field.options ?? []).find(
                (item) => item.value === raw,
            );

            return option ? option.label || option.value : raw;
        }
        case 'currency': {
            if (typeof value === 'number' && Number.isFinite(value)) {
                return formatCurrency(Math.trunc(value));
            }

            if (typeof value === 'string' && value.trim() !== '') {
                const parsed = Number(value);

                return Number.isFinite(parsed)
                    ? formatCurrency(Math.trunc(parsed))
                    : value;
            }

            return String(value);
        }
        case 'number':
        case 'stepper': {
            if (typeof value === 'number' && Number.isFinite(value)) {
                return formatNumber(Math.trunc(value));
            }

            return String(value);
        }
        case 'date_parts':
        case 'region_select':
            return typeof value === 'string' ? value : String(value);
        case 'file_upload':
            return fileIdsFromAnswer(value).join(', ');
        default:
            if (Array.isArray(value)) {
                return value.map((item) => String(item)).join(', ');
            }

            return typeof value === 'string' ? value : String(value);
    }
}

export type AnswerSectionGroup = {
    section: FormSection;
    fields: FormField[];
};

/**
 * Kelompokkan field answerable yang punya jawaban sesuai urutan schema.
 * Field tersembunyi (tidak ada di `answers`) tidak ditampilkan.
 */
export function answerSectionsForDisplay(
    schema: FormSchema,
    answers: Record<string, unknown>,
): AnswerSectionGroup[] {
    const groups: AnswerSectionGroup[] = [];
    const answerMap = answers ?? {};

    for (const section of schema?.sections ?? []) {
        const fields = (section.fields ?? []).filter(
            (field) =>
                isAnswerableField(field) &&
                Object.prototype.hasOwnProperty.call(answerMap, field.id),
        );

        if (fields.length > 0) {
            groups.push({ section, fields });
        }
    }

    return groups;
}

export function answerFieldLabel(field: FormField): string {
    const label = typeof field.label === 'string' ? field.label.trim() : '';

    return label !== '' ? label : field.key || field.id;
}
