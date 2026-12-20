import { computeVisibility, isValueEmpty } from '@/lib/conditional-logic';
import { validateFieldAnswer } from '@/lib/field-zod';
import { findField, isAnswerableField } from '@/lib/schema-utils';
import type { AnswerValue, Answers, FormField, FormSchema } from '@/types';

/**
 * Helper jawaban form untuk renderer fill/edit (docs/03-form-schema.md §5–§6, §8).
 * Semua nilai jawaban yang dipegang di state halaman berbentuk AnswerValue.
 */

export function createUuidV4(): string {
    const cryptoObj =
        typeof globalThis !== 'undefined' ? globalThis.crypto : undefined;

    if (cryptoObj && typeof cryptoObj.randomUUID === 'function') {
        return cryptoObj.randomUUID();
    }

    const bytes = new Uint8Array(16);

    if (cryptoObj && typeof cryptoObj.getRandomValues === 'function') {
        cryptoObj.getRandomValues(bytes);
    } else {
        for (let index = 0; index < bytes.length; index += 1) {
            bytes[index] = Math.floor(Math.random() * 256);
        }
    }

    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    const hex = Array.from(bytes, (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function answerableFields(schema: FormSchema): FormField[] {
    const fields: FormField[] = [];

    for (const section of schema.sections ?? []) {
        for (const field of section.fields ?? []) {
            if (isAnswerableField(field)) {
                fields.push(field);
            }
        }
    }

    return fields;
}

function isNumericType(field: FormField): boolean {
    return (
        field.type === 'number' ||
        field.type === 'currency' ||
        field.type === 'stepper'
    );
}

function coerceDraftValue(field: FormField, raw: unknown): AnswerValue {
    if (field.type === 'file_upload') {
        if (!Array.isArray(raw)) {
            return [];
        }

        const ids: string[] = [];

        for (const item of raw) {
            if (typeof item === 'string' || typeof item === 'number') {
                const id = String(item);

                if (id !== '' && !ids.includes(id)) {
                    ids.push(id);
                }
            }
        }

        return ids;
    }

    if (isNumericType(field)) {
        return typeof raw === 'number' && Number.isFinite(raw)
            ? Math.trunc(raw)
            : null;
    }

    return typeof raw === 'string' ? raw : null;
}

function defaultForField(field: FormField): AnswerValue {
    if (field.type === 'file_upload') {
        return [];
    }

    if (field.defaultValue !== undefined && field.defaultValue !== null) {
        if (isNumericType(field)) {
            return typeof field.defaultValue === 'number' &&
                Number.isFinite(field.defaultValue)
                ? Math.trunc(field.defaultValue)
                : null;
        }

        return typeof field.defaultValue === 'string'
            ? field.defaultValue
            : String(field.defaultValue);
    }

    return null;
}

/**
 * Inisialisasi jawaban dari draft + `defaultValue` untuk field yang belum
 * punya key di draft. Nilai draft (termasuk null) tidak ditimpa default.
 */
export function answersFromDraft(
    schema: FormSchema,
    rawDraft: Record<string, unknown> | null | undefined,
): Answers {
    const answers: Answers = {};
    const draft = rawDraft && typeof rawDraft === 'object' ? rawDraft : {};

    for (const field of answerableFields(schema)) {
        if (Object.prototype.hasOwnProperty.call(draft, field.id)) {
            answers[field.id] = coerceDraftValue(field, draft[field.id]);
        } else {
            answers[field.id] = defaultForField(field);
        }
    }

    return answers;
}

/** Lengkapi jawaban parsial dengan default tanpa menimpa key yang sudah ada. */
export function answersWithDefaults(
    schema: FormSchema,
    answers: Answers | undefined,
): Answers {
    const result: Answers = {};
    const source = answers ?? {};

    for (const field of answerableFields(schema)) {
        if (Object.prototype.hasOwnProperty.call(source, field.id)) {
            result[field.id] = source[field.id] ?? null;
        } else {
            result[field.id] = defaultForField(field);
        }
    }

    return result;
}

/** Bentuk jawaban draft yang aman dikirim ke `PUT /forms/{form}/draft`. */
export function draftPayloadFromAnswers(
    schema: FormSchema,
    answers: Answers,
): Answers {
    const payload: Answers = {};

    for (const field of answerableFields(schema)) {
        const value = answers[field.id];

        if (field.type === 'file_upload') {
            const ids = Array.isArray(value)
                ? Array.from(
                      new Set(
                          value.filter(
                              (item): item is string =>
                                  typeof item === 'string' && item !== '',
                          ),
                      ),
                  )
                : [];
            payload[field.id] = ids;
        } else if (isNumericType(field)) {
            payload[field.id] =
                typeof value === 'number' && Number.isFinite(value)
                    ? Math.trunc(value)
                    : null;
        } else {
            payload[field.id] = typeof value === 'string' ? value : null;
        }
    }

    return payload;
}

function resolveEffectiveValue(
    schema: FormSchema,
    field: FormField,
    answers: Answers,
    visibility: Record<string, boolean>,
    cache: Map<string, AnswerValue>,
    stack: Set<string>,
): AnswerValue {
    if (cache.has(field.id)) {
        return cache.get(field.id) ?? null;
    }

    if (visibility[field.id] === false) {
        cache.set(field.id, null);

        return null;
    }

    const raw = answers[field.id] ?? null;

    if (field.type !== 'region_select') {
        cache.set(field.id, raw);

        return raw;
    }

    if (typeof raw !== 'string' || raw.trim() === '') {
        cache.set(field.id, null);

        return null;
    }

    if (field.level !== 'province' && field.dependsOn) {
        if (stack.has(field.id)) {
            cache.set(field.id, null);

            return null;
        }

        const parent = findField(schema, field.dependsOn);

        if (!parent) {
            cache.set(field.id, null);

            return null;
        }

        stack.add(field.id);
        const parentValue = resolveEffectiveValue(
            schema,
            parent,
            answers,
            visibility,
            cache,
            stack,
        );
        stack.delete(field.id);

        if (typeof parentValue !== 'string' || parentValue.trim() === '') {
            cache.set(field.id, null);

            return null;
        }
    }

    cache.set(field.id, raw);

    return raw;
}

function effectiveValueFor(
    schema: FormSchema,
    field: FormField,
    answers: Answers,
    visibility: Record<string, boolean>,
    cache: Map<string, AnswerValue>,
): AnswerValue {
    return resolveEffectiveValue(
        schema,
        field,
        answers,
        visibility,
        cache,
        new Set(),
    );
}

function canonicalValue(
    field: FormField,
    value: AnswerValue | undefined,
): AnswerValue {
    if (field.type === 'file_upload') {
        if (!Array.isArray(value)) {
            return [];
        }

        return Array.from(
            new Set(
                value.filter((item) => typeof item === 'string' && item !== ''),
            ),
        );
    }

    if (isNumericType(field)) {
        return typeof value === 'number' && Number.isInteger(value)
            ? value
            : null;
    }

    if (typeof value !== 'string') {
        return null;
    }

    const trimmed =
        field.type === 'select' || field.type === 'radio'
            ? value
            : value.trim();

    return trimmed.trim() === '' ? null : trimmed;
}

export type AnswerValidationResult = {
    visibility: Record<string, boolean>;
    fieldErrors: Record<string, string>;
};

/**
 * Validasi client semua field terlihat (+ conditional logic §5).
 * Field tersembunyi tidak divalidasi; region anak efektif kosong bila
 * induk kosong/tersembunyi.
 */
export function validateAnswers(
    schema: FormSchema,
    answers: Answers,
): AnswerValidationResult {
    const visibility = computeVisibility(schema, answers);
    const cache = new Map<string, AnswerValue>();
    const fieldErrors: Record<string, string> = {};

    for (const field of answerableFields(schema)) {
        if (visibility[field.id] === false) {
            continue;
        }

        const value = effectiveValueFor(
            schema,
            field,
            answers,
            visibility,
            cache,
        );
        const message = validateFieldAnswer(
            field,
            value,
            field.required === true,
        );

        if (message) {
            fieldErrors[field.id] = message;
        }
    }

    return { visibility, fieldErrors };
}

export function fieldErrorsToErrorMap(
    fieldErrors: Record<string, string>,
): Record<string, string[]> {
    const map: Record<string, string[]> = {};

    for (const [fieldId, message] of Object.entries(fieldErrors)) {
        map[`answers.${fieldId}`] = [message];
    }

    return map;
}

/**
 * Bentuk jawaban final: hanya field terlihat, sudah dikanonikalisasi,
 * field tersembunyi tidak disertakan (docs/03-form-schema.md §6.1).
 */
export function buildFinalAnswers(
    schema: FormSchema,
    answers: Answers,
): { answers: Answers; visibility: Record<string, boolean> } {
    const visibility = computeVisibility(schema, answers);
    const cache = new Map<string, AnswerValue>();
    const finalAnswers: Answers = {};

    for (const field of answerableFields(schema)) {
        if (visibility[field.id] === false) {
            continue;
        }

        const effective = effectiveValueFor(
            schema,
            field,
            answers,
            visibility,
            cache,
        );
        finalAnswers[field.id] = canonicalValue(field, effective);
    }

    return { answers: finalAnswers, visibility };
}

/** Serialisasi stabil untuk membandingkan status dirty tanpa tergantung urutan key. */
export function serializeAnswers(answers: Answers): string {
    const sorted: Answers = {};
    const keys = Object.keys(answers).sort();

    for (const key of keys) {
        sorted[key] = answers[key] ?? null;
    }

    return JSON.stringify(sorted);
}

/** Ringkasan daftar field answerable terurut sesuai schema. */
export function answerableFieldList(schema: FormSchema): FormField[] {
    return answerableFields(schema);
}

export function fieldIsEmpty(value: AnswerValue | undefined): boolean {
    return isValueEmpty(value);
}
