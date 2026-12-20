import { z } from 'zod';
import { isValidIsoDate } from '@/lib/schema-utils';
import type { FormField } from '@/types';

/**
 * Schema Zod per field (docs/03-form-schema.md §4) untuk validasi client.
 * Server tetap otoritatif; aturan di sini mencerminkan kontrak.
 */

function optionalString(base: z.ZodType<string>): z.ZodType<string | null> {
    return z
        .union([base, z.literal(''), z.null(), z.undefined()])
        .transform((value) =>
            value === '' || value === null || value === undefined
                ? null
                : value,
        );
}

function boundedString(
    min: number,
    max: number,
    required: boolean,
    format?: {
        regex?: RegExp;
        message?: string;
        refine?: (value: string) => boolean;
    },
): z.ZodType<unknown> {
    const base: z.ZodType<string> = z
        .string()
        .trim()
        .superRefine((value, ctx) => {
            if (value === '') {
                if (required) {
                    ctx.addIssue({ code: 'custom', message: 'Wajib diisi.' });
                }

                return;
            }

            if (format?.regex && !format.regex.test(value)) {
                ctx.addIssue({
                    code: 'custom',
                    message: format.message ?? 'Format tidak valid.',
                });
            }

            if (value.length < min || value.length > max) {
                ctx.addIssue({
                    code: 'custom',
                    message: `Panjang harus ${min}–${max} karakter.`,
                });
            }

            if (format?.refine && !format.refine(value)) {
                ctx.addIssue({
                    code: 'custom',
                    message: format.message ?? 'Format tidak valid.',
                });
            }
        });

    if (required) {
        return base;
    }

    return optionalString(base) as z.ZodType<unknown>;
}

function integerSchema(
    field: FormField,
    required: boolean,
): z.ZodType<unknown> {
    let min = field.validation?.min;
    let max = field.validation?.max;

    // Default rentang sesuai docs/03-form-schema.md §4.2.
    if (field.type === 'currency') {
        min = min ?? 0;
        max = max ?? 999999999999;
    } else if (field.type === 'stepper') {
        min = min ?? 0;
        max = max ?? 9999;
    }

    let numberSchema = z
        .number({ error: 'Harus berupa angka.' })
        .int('Harus bilangan bulat.');

    if (typeof min === 'number') {
        numberSchema = numberSchema.min(min, `Minimal ${min}.`);
    }

    if (typeof max === 'number') {
        numberSchema = numberSchema.max(max, `Maksimal ${max}.`);
    }

    if (required) {
        return numberSchema;
    }

    return z
        .union([numberSchema, z.null(), z.undefined()])
        .transform((value) =>
            value === null || value === undefined ? null : value,
        );
}

function dateSchema(field: FormField, required: boolean): z.ZodType<unknown> {
    const base = z
        .string()
        .regex(/^\d{4}-\d{2}-\d{2}$/, 'Format tanggal YYYY-MM-DD.')
        .refine((value) => isValidIsoDate(value), 'Tanggal tidak valid.')
        .refine(
            (value) =>
                !field.validation?.minDate || value >= field.validation.minDate,
            field.validation?.minDate
                ? `Tanggal minimal ${field.validation.minDate}.`
                : undefined,
        )
        .refine(
            (value) =>
                !field.validation?.maxDate || value <= field.validation.maxDate,
            field.validation?.maxDate
                ? `Tanggal maksimal ${field.validation.maxDate}.`
                : undefined,
        );

    if (required) {
        return base;
    }

    return optionalString(base);
}

function optionSchema(field: FormField, required: boolean): z.ZodType<unknown> {
    const values = (field.options ?? []).map((option) => option.value);
    const base = z
        .string()
        .min(1, 'Wajib diisi.')
        .refine((value) => values.includes(value), 'Pilihan tidak valid.');

    if (required) {
        return base;
    }

    return optionalString(base);
}

function fileArraySchema(
    field: FormField,
    required: boolean,
): z.ZodType<unknown> {
    const maxFiles = field.maxFiles && field.maxFiles > 0 ? field.maxFiles : 1;
    let schema = z
        .array(z.string().min(1))
        .max(maxFiles, `Maksimal ${maxFiles} file.`)
        .refine(
            (items) => new Set(items).size === items.length,
            'File duplikat.',
        );

    if (required) {
        schema = schema.min(1, 'Minimal 1 file wajib diunggah.');
    }

    return z
        .union([schema, z.null(), z.undefined()])
        .transform((value) => (Array.isArray(value) ? value : []))
        .pipe(
            z.array(z.string()).superRefine((value, ctx) => {
                if (required && value.length < 1) {
                    ctx.addIssue({
                        code: 'custom',
                        message: 'Minimal 1 file wajib diunggah.',
                    });
                }

                if (value.length > maxFiles) {
                    ctx.addIssue({
                        code: 'custom',
                        message: `Maksimal ${maxFiles} file.`,
                    });
                }
            }),
        );
}

export function fieldZodSchema(
    field: FormField,
    required: boolean,
): z.ZodType<unknown> {
    const validation = field.validation;

    switch (field.type) {
        case 'text':
            return boundedString(
                validation?.minLength ?? 0,
                validation?.maxLength ?? 255,
                required,
            );
        case 'textarea':
            return boundedString(
                validation?.minLength ?? 0,
                validation?.maxLength ?? 5000,
                required,
            );
        case 'email':
            return boundedString(1, 254, required, {
                regex: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
                message: 'Format email tidak valid.',
            });
        case 'phone':
            return boundedString(6, 20, required, {
                regex: /^\+?[0-9][0-9\s\-()]{5,19}$/,
                message: 'Nomor telepon tidak valid.',
                refine: (value) => {
                    const digits = value.replace(/\D/g, '');

                    return digits.length >= 6 && digits.length <= 15;
                },
            });
        case 'number':
        case 'currency':
        case 'stepper':
            return integerSchema(field, required);
        case 'date_parts':
            return dateSchema(field, required);
        case 'select':
        case 'radio':
            return optionSchema(field, required);
        case 'region_select':
            return boundedString(1, 15, required, {
                regex: /^[a-zA-Z0-9._-]+$/,
                message: 'Kode wilayah tidak valid.',
            });
        case 'file_upload':
            return fileArraySchema(field, required);
        default:
            return z.unknown();
    }
}

export function validateFieldAnswer(
    field: FormField,
    value: unknown,
    required: boolean,
): string | null {
    if (
        required &&
        field.type !== 'file_upload' &&
        (value === null ||
            value === undefined ||
            (typeof value === 'string' && value.trim() === ''))
    ) {
        return 'Wajib diisi.';
    }

    const result = fieldZodSchema(field, required).safeParse(value);

    if (result.success) {
        return null;
    }

    const first = result.error.issues[0];

    return first?.message ?? 'Nilai tidak valid.';
}
