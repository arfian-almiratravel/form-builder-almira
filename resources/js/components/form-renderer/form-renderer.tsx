import { useMemo } from 'react';
import type { CSSProperties, FormEvent, ReactNode } from 'react';
import { Info, Upload } from 'lucide-react';
import { SocialLinks } from '@/components/social-links';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { contrastTextColor } from '@/lib/color';
import { computeVisibility, isValueEmpty } from '@/lib/conditional-logic';
import { answersWithDefaults } from '@/lib/form-answers';
import { formatCurrency, formatNumber } from '@/lib/format';
import { isAnswerableField, settingsFromSchema } from '@/lib/schema-utils';
import { DatePartsField } from './date-picker-field';
import { FileUploadField } from './file-upload-field';
import {
    CurrencyField,
    FORM_SELECT_CLASS,
    IntegerField,
    StepperField,
} from './field-controls';
import { PaymentInfoBlock } from './payment-info-block';
import { RegionSelect } from './region-select';
import type {
    AnswerValue,
    Answers,
    FileMeta,
    FormAsset,
    FormField,
    FormSchema,
    FormSection,
    PaymentInfo,
    SocialLink,
} from '@/types';

export type FormRendererMode = 'fill' | 'edit' | 'preview';

export type FormRendererProps = {
    schema: FormSchema;
    mode: FormRendererMode;
    answers?: Answers;
    assets?: FormAsset[];
    files?: Record<string, FileMeta>;
    errors?: Record<string, string[]>;
    disabled?: boolean;
    formVersionId?: number | null;
    submissionId?: number | null;
    guestToken?: string | null;
    embed?: boolean;
    socialLinks?: SocialLink[];
    paymentInfo?: PaymentInfo;
    beforeSections?: ReactNode;
    actions?: ReactNode;
    onChange?: (fieldId: string, value: AnswerValue) => void;
    onFileUploaded?: (file: FileMeta) => void;
    onSubmit?: () => void;
};

const EMPTY_FILES: Record<string, FileMeta> = {};

const EMPTY_PAYMENT_INFO: PaymentInfo = {
    accounts: [],
    guide: null,
};

const MIME_LABELS: Record<string, string> = {
    'image/jpeg': 'JPG',
    'image/png': 'PNG',
    'image/webp': 'WebP',
    'application/pdf': 'PDF',
};

function asText(value: AnswerValue | undefined): string {
    if (value === null || value === undefined) {
        return '';
    }

    if (Array.isArray(value)) {
        return value.join(', ');
    }

    return String(value);
}

function resolveAssetUrl(
    assetId: number | null | undefined,
    assetUrlById: Map<number, string>,
    allowFallback: boolean,
): string | null {
    if (typeof assetId !== 'number' || assetId <= 0) {
        return null;
    }

    const known = assetUrlById.get(assetId);

    if (known) {
        return known;
    }

    return allowFallback ? `/form-assets/${assetId}` : null;
}

export function FormRenderer({
    schema,
    mode,
    answers,
    assets = [],
    files,
    errors,
    disabled = false,
    formVersionId = null,
    submissionId = null,
    guestToken = null,
    embed = false,
    socialLinks = [],
    paymentInfo = EMPTY_PAYMENT_INFO,
    beforeSections,
    actions,
    onChange,
    onFileUploaded,
    onSubmit,
}: FormRendererProps) {
    const settings = settingsFromSchema(schema);
    const editable =
        mode !== 'preview' && !disabled && typeof onChange === 'function';
    const fileMap = files ?? EMPTY_FILES;

    const values = useMemo(
        () => answersWithDefaults(schema, answers),
        [schema, answers],
    );
    const visibility = useMemo(
        () => computeVisibility(schema, values),
        [schema, values],
    );

    const fieldById = useMemo(() => {
        const map = new Map<string, FormField>();

        for (const section of schema.sections ?? []) {
            for (const field of section.fields ?? []) {
                map.set(field.id, field);
            }
        }

        return map;
    }, [schema]);

    const regionChildren = useMemo(() => {
        const map = new Map<string, string[]>();

        for (const field of fieldById.values()) {
            if (
                field.type === 'region_select' &&
                typeof field.dependsOn === 'string' &&
                field.dependsOn !== ''
            ) {
                const list = map.get(field.dependsOn) ?? [];
                list.push(field.id);
                map.set(field.dependsOn, list);
            }
        }

        return map;
    }, [fieldById]);

    const assetUrlById = useMemo(() => {
        const map = new Map<number, string>();

        for (const asset of assets) {
            map.set(asset.id, asset.url);
        }

        return map;
    }, [assets]);

    const themeStyle = {
        '--form-primary': settings.theme.primaryColor,
        '--form-button-text': settings.theme.buttonTextColor,
        '--form-bg': settings.theme.backgroundColor,
        '--form-surface': settings.theme.surfaceColor,
        '--form-text': settings.theme.textColor,
        '--form-footer-bg': settings.footer.backgroundColor,
    } as CSSProperties;

    const headerAssetUrl = resolveAssetUrl(
        settings.header.assetId,
        assetUrlById,
        mode !== 'preview',
    );

    const footerText =
        typeof settings.footer.text === 'string'
            ? settings.footer.text.trim()
            : '';

    const handleSubmit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (mode === 'preview' || disabled) {
            return;
        }

        onSubmit?.();
    };

    const setValue = (fieldId: string, value: AnswerValue): void => {
        if (!editable) {
            return;
        }

        onChange?.(fieldId, value);

        const field = fieldById.get(fieldId);

        if (field?.type !== 'region_select') {
            return;
        }

        // Pilih induk baru → kosongkan seluruh turunan yang sudah terisi.
        const queue = [...(regionChildren.get(fieldId) ?? [])];
        const visited = new Set<string>();

        while (queue.length > 0) {
            const descendantId = queue.shift() as string;

            if (visited.has(descendantId)) {
                continue;
            }

            visited.add(descendantId);

            if (!isValueEmpty(values[descendantId])) {
                onChange?.(descendantId, null);
            }

            queue.push(...(regionChildren.get(descendantId) ?? []));
        }
    };

    return (
        <div
            className="form-renderer flex min-h-full flex-1 flex-col"
            style={themeStyle}
            data-mode={mode}
        >
            <div className="mx-auto flex w-full max-w-[720px] flex-1 flex-col gap-5 px-4 py-6 sm:px-6 sm:py-8">
                <header className="space-y-2 text-center">
                    {headerAssetUrl && (
                        <img
                            src={headerAssetUrl}
                            alt="Logo form"
                            className="mx-auto mb-3 max-h-20 w-auto object-contain"
                        />
                    )}
                    <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                        {settings.header.title}
                    </h1>
                    {settings.header.subtitle && (
                        <p className="text-sm opacity-75 sm:text-base">
                            {settings.header.subtitle}
                        </p>
                    )}
                </header>

                <form
                    className="flex flex-col gap-5"
                    onSubmit={handleSubmit}
                    noValidate
                    aria-label={settings.header.title || 'Form'}
                >
                    {beforeSections}

                    {(schema.sections ?? []).map((section) => (
                        <RendererSection
                            key={section.id}
                            section={section}
                            mode={mode}
                            values={values}
                            visibility={visibility}
                            fieldById={fieldById}
                            assetUrlById={assetUrlById}
                            files={fileMap}
                            errors={errors}
                            editable={editable}
                            formVersionId={formVersionId}
                            submissionId={submissionId}
                            guestToken={guestToken}
                            embed={embed}
                            paymentInfo={paymentInfo}
                            setValue={setValue}
                            onFileUploaded={onFileUploaded}
                        />
                    ))}

                    {actions ? (
                        <div className="pt-1">{actions}</div>
                    ) : (
                        <div className="space-y-2 pt-1">
                            <button
                                type="submit"
                                disabled={mode === 'preview' || disabled}
                                title={
                                    mode === 'preview'
                                        ? 'Mode preview tidak mengirim data'
                                        : undefined
                                }
                                className="flex h-12 w-full items-center justify-center gap-2 rounded-lg px-5 text-sm font-semibold shadow-xs transition-opacity outline-none focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                                style={{
                                    backgroundColor: 'var(--form-primary)',
                                    color: 'var(--form-button-text)',
                                }}
                            >
                                {settings.submitLabel}
                            </button>
                            {mode === 'preview' && (
                                <p className="flex items-center justify-center gap-1.5 text-center text-xs opacity-70">
                                    <Info
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    Mode preview: tombol kirim dinonaktifkan dan
                                    tidak mengirim data.
                                </p>
                            )}
                        </div>
                    )}
                </form>
            </div>

            {(footerText !== '' || socialLinks.length > 0) && (
                <footer
                    className="mt-auto grid w-full grid-cols-1 items-center gap-3 px-4 py-4 text-center text-sm sm:grid-cols-[1fr_auto_1fr] sm:px-6"
                    style={{
                        backgroundColor: 'var(--form-footer-bg)',
                        color: contrastTextColor(
                            settings.footer.backgroundColor,
                        ),
                    }}
                >
                    {footerText !== '' && (
                        <p className="sm:col-start-2">{footerText}</p>
                    )}
                    {socialLinks.length > 0 && (
                        <div className="flex justify-center sm:col-start-3 sm:justify-end">
                            <SocialLinks
                                links={socialLinks}
                                variant="onColor"
                            />
                        </div>
                    )}
                </footer>
            )}
        </div>
    );
}

type SectionProps = {
    section: FormSection;
    mode: FormRendererMode;
    values: Answers;
    visibility: Record<string, boolean>;
    fieldById: Map<string, FormField>;
    assetUrlById: Map<number, string>;
    files: Record<string, FileMeta>;
    errors?: Record<string, string[]>;
    editable: boolean;
    formVersionId: number | null;
    submissionId: number | null;
    guestToken: string | null;
    embed: boolean;
    paymentInfo: PaymentInfo;
    setValue: (fieldId: string, value: AnswerValue) => void;
    onFileUploaded?: (file: FileMeta) => void;
};

function RendererSection({
    section,
    mode,
    values,
    visibility,
    fieldById,
    assetUrlById,
    files,
    errors,
    editable,
    formVersionId,
    submissionId,
    guestToken,
    embed,
    paymentInfo,
    setValue,
    onFileUploaded,
}: SectionProps) {
    const titleId = `section-title-${section.id}`;
    const visibleFields = (section.fields ?? []).filter(
        (field) => !isAnswerableField(field) || visibility[field.id] !== false,
    );

    // Section yang seluruh field-nya tersembunyi oleh conditional logic tidak dirender.
    if (visibleFields.length === 0 && (section.fields ?? []).length > 0) {
        return null;
    }

    return (
        <section
            aria-labelledby={section.title ? titleId : undefined}
            className="rounded-[14px] border p-4 shadow-xs sm:p-6"
            style={{
                backgroundColor: 'var(--form-surface)',
                borderColor:
                    'color-mix(in srgb, var(--form-text) 14%, transparent)',
            }}
        >
            {(section.title || section.description) && (
                <div className="mb-4 space-y-1">
                    {section.title && (
                        <h2
                            id={titleId}
                            className="text-lg font-semibold sm:text-xl"
                        >
                            {section.title}
                        </h2>
                    )}
                    {section.description && (
                        <p className="text-sm opacity-70">
                            {section.description}
                        </p>
                    )}
                </div>
            )}

            {visibleFields.length === 0 ? (
                <p className="rounded-lg border border-dashed border-current/20 px-4 py-6 text-center text-sm opacity-60">
                    Belum ada field pada section ini.
                </p>
            ) : (
                <div className="grid grid-cols-12 gap-x-4 gap-y-5">
                    {visibleFields.map((field) => (
                        <div
                            key={field.id}
                            data-field-id={field.id}
                            className="form-field-col"
                            style={
                                {
                                    '--field-span': Math.max(
                                        1,
                                        Math.min(12, field.width || 12),
                                    ),
                                } as CSSProperties
                            }
                        >
                            {isAnswerableField(field) ? (
                                <RendererAnswerableField
                                    field={field}
                                    mode={mode}
                                    value={values[field.id] ?? null}
                                    values={values}
                                    visibility={visibility}
                                    fieldById={fieldById}
                                    files={files}
                                    formVersionId={formVersionId}
                                    submissionId={submissionId}
                                    guestToken={guestToken}
                                    embed={embed}
                                    error={resolveFieldError(errors, field.id)}
                                    editable={editable}
                                    onValueChange={(value) =>
                                        setValue(field.id, value)
                                    }
                                    onFileUploaded={onFileUploaded}
                                />
                            ) : (
                                <RendererPresentationField
                                    field={field}
                                    assetUrlById={assetUrlById}
                                    allowAssetFallback={mode !== 'preview'}
                                    paymentInfo={paymentInfo}
                                    preview={mode === 'preview'}
                                />
                            )}
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}

function resolveFieldError(
    errors: Record<string, string[]> | undefined,
    fieldId: string,
): string | null {
    if (!errors) {
        return null;
    }

    const candidates = [errors[`answers.${fieldId}`], errors[fieldId]];

    for (const candidate of candidates) {
        if (Array.isArray(candidate) && candidate.length > 0) {
            return candidate[0];
        }
    }

    return null;
}

function RendererPresentationField({
    field,
    assetUrlById,
    allowAssetFallback,
    paymentInfo,
    preview,
}: {
    field: FormField;
    assetUrlById: Map<number, string>;
    allowAssetFallback: boolean;
    paymentInfo: PaymentInfo;
    preview: boolean;
}) {
    if (field.type === 'payment_info') {
        return <PaymentInfoBlock paymentInfo={paymentInfo} preview={preview} />;
    }

    if (field.type === 'heading') {
        return (
            <h3 className="text-lg font-semibold tracking-tight sm:text-xl">
                {field.text || 'Judul'}
            </h3>
        );
    }

    if (field.type === 'paragraph') {
        return (
            <p className="text-sm leading-relaxed whitespace-pre-line opacity-85">
                {field.text || ''}
            </p>
        );
    }

    const assetUrl = resolveAssetUrl(
        field.assetId,
        assetUrlById,
        allowAssetFallback,
    );

    return (
        <figure className="space-y-1.5">
            {assetUrl ? (
                <img
                    src={assetUrl}
                    alt={field.alt ?? ''}
                    className="mx-auto max-h-80 w-auto max-w-full rounded-lg object-contain"
                />
            ) : (
                <div className="flex items-center justify-center rounded-lg border border-dashed border-current/25 px-4 py-10 text-sm opacity-60">
                    Gambar belum dipilih.
                </div>
            )}
            {field.caption && (
                <figcaption className="text-center text-xs opacity-70">
                    {field.caption}
                </figcaption>
            )}
        </figure>
    );
}

type AnswerableFieldProps = {
    field: FormField;
    mode: FormRendererMode;
    value: AnswerValue;
    values: Answers;
    visibility: Record<string, boolean>;
    fieldById: Map<string, FormField>;
    files: Record<string, FileMeta>;
    formVersionId: number | null;
    submissionId: number | null;
    guestToken: string | null;
    embed: boolean;
    error: string | null;
    editable: boolean;
    onValueChange: (value: AnswerValue) => void;
    onFileUploaded?: (file: FileMeta) => void;
};

function RendererAnswerableField({
    field,
    mode,
    value,
    values,
    visibility,
    fieldById,
    files,
    formVersionId,
    submissionId,
    guestToken,
    embed,
    error,
    editable,
    onValueChange,
    onFileUploaded,
}: AnswerableFieldProps) {
    const label = field.label?.trim() || field.key || field.id;
    const required = field.required === true;
    const inputId = field.id;
    const labelId = `${field.id}-label`;
    const helpId = field.helpText ? `${field.id}-help` : undefined;
    const errorId = error ? `${field.id}-error` : undefined;
    const describedBy =
        [helpId, errorId].filter(Boolean).join(' ') || undefined;
    const disabled = !editable;
    const invalid = Boolean(error);
    const textValue = asText(value);

    const regionParentId =
        field.type === 'region_select' && field.level !== 'province'
            ? (field.dependsOn ?? null)
            : null;
    const regionParentField = regionParentId
        ? (fieldById.get(regionParentId) ?? null)
        : null;
    const regionParentVisible = regionParentId
        ? visibility[regionParentId] !== false
        : true;
    const regionParentRaw = regionParentId ? values[regionParentId] : null;
    const regionParentCode =
        regionParentId &&
        regionParentVisible &&
        typeof regionParentRaw === 'string' &&
        regionParentRaw.trim() !== ''
            ? regionParentRaw
            : null;
    const regionParentLabel = regionParentField
        ? regionParentField.label?.trim() || regionParentField.key || null
        : null;
    const effectiveRegionValue =
        field.type === 'region_select' &&
        regionParentId !== null &&
        regionParentCode === null
            ? null
            : typeof value === 'string' && value !== ''
              ? value
              : null;

    const control = (() => {
        switch (field.type) {
            case 'text':
            case 'email':
            case 'phone':
                return (
                    <Input
                        id={inputId}
                        type={
                            field.type === 'email'
                                ? 'email'
                                : field.type === 'phone'
                                  ? 'tel'
                                  : 'text'
                        }
                        inputMode={field.type === 'phone' ? 'tel' : undefined}
                        value={textValue}
                        placeholder={field.placeholder ?? undefined}
                        disabled={disabled}
                        required={required}
                        aria-required={required || undefined}
                        aria-invalid={invalid ? true : undefined}
                        aria-describedby={describedBy}
                        onChange={(event) =>
                            onValueChange(
                                event.target.value === ''
                                    ? null
                                    : event.target.value,
                            )
                        }
                    />
                );
            case 'textarea':
                return (
                    <Textarea
                        id={inputId}
                        rows={4}
                        value={textValue}
                        placeholder={field.placeholder ?? undefined}
                        disabled={disabled}
                        required={required}
                        aria-required={required || undefined}
                        aria-invalid={invalid ? true : undefined}
                        aria-describedby={describedBy}
                        onChange={(event) =>
                            onValueChange(
                                event.target.value === ''
                                    ? null
                                    : event.target.value,
                            )
                        }
                    />
                );
            case 'number':
            case 'currency': {
                if (!editable) {
                    return (
                        <Input
                            id={inputId}
                            type="text"
                            inputMode="numeric"
                            value={
                                field.type === 'currency' &&
                                typeof value === 'number'
                                    ? formatCurrency(value)
                                    : typeof value === 'number'
                                      ? formatNumber(value)
                                      : textValue
                            }
                            placeholder={
                                field.placeholder ??
                                (field.type === 'currency' ? 'Rp 0' : undefined)
                            }
                            disabled
                            required={required}
                            aria-required={required || undefined}
                            aria-invalid={invalid ? true : undefined}
                            aria-describedby={describedBy}
                        />
                    );
                }

                if (field.type === 'currency') {
                    return (
                        <CurrencyField
                            id={inputId}
                            value={typeof value === 'number' ? value : null}
                            onChange={onValueChange}
                            disabled={disabled}
                            placeholder={field.placeholder}
                            describedBy={describedBy}
                            invalid={invalid}
                            required={required}
                        />
                    );
                }

                return (
                    <IntegerField
                        id={inputId}
                        value={typeof value === 'number' ? value : null}
                        onChange={onValueChange}
                        disabled={disabled}
                        placeholder={field.placeholder}
                        describedBy={describedBy}
                        invalid={invalid}
                        required={required}
                    />
                );
            }
            case 'stepper': {
                const min =
                    typeof field.validation?.min === 'number'
                        ? field.validation.min
                        : 0;
                const max =
                    typeof field.validation?.max === 'number'
                        ? field.validation.max
                        : 9999;

                return (
                    <StepperField
                        id={inputId}
                        value={typeof value === 'number' ? value : null}
                        onChange={onValueChange}
                        disabled={disabled}
                        placeholder={field.placeholder}
                        describedBy={describedBy}
                        invalid={invalid}
                        required={required}
                        min={min}
                        max={max}
                    />
                );
            }
            case 'date_parts':
                return (
                    <DatePartsField
                        id={inputId}
                        labelId={labelId}
                        value={typeof value === 'string' ? value : null}
                        onChange={onValueChange}
                        disabled={disabled}
                        describedBy={describedBy}
                        invalid={invalid}
                        required={required}
                        minDate={field.validation?.minDate ?? null}
                        maxDate={field.validation?.maxDate ?? null}
                        embedded={embed}
                    />
                );
            case 'select': {
                const options = field.options ?? [];
                const selected = options.some(
                    (option) => option.value === textValue,
                )
                    ? textValue
                    : '';

                return (
                    <select
                        id={inputId}
                        disabled={disabled}
                        value={selected}
                        required={required}
                        aria-required={required || undefined}
                        aria-invalid={invalid ? true : undefined}
                        aria-describedby={describedBy}
                        onChange={(event) =>
                            onValueChange(
                                event.target.value === ''
                                    ? null
                                    : event.target.value,
                            )
                        }
                        className={FORM_SELECT_CLASS}
                    >
                        <option value="">
                            {field.placeholder ?? 'Pilih salah satu'}
                        </option>
                        {options.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label || option.value}
                            </option>
                        ))}
                    </select>
                );
            }
            case 'radio': {
                const options = field.options ?? [];
                const columns = Math.max(
                    1,
                    Math.min(3, field.layout?.optionColumns ?? 1),
                );

                return (
                    <div
                        role="radiogroup"
                        aria-labelledby={labelId}
                        aria-describedby={describedBy}
                        aria-required={required || undefined}
                        aria-invalid={invalid ? true : undefined}
                        className="grid gap-2"
                        style={{
                            gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))`,
                        }}
                    >
                        {options.length === 0 && (
                            <p className="text-sm opacity-60">
                                Belum ada opsi.
                            </p>
                        )}
                        {options.map((option) => (
                            <label
                                key={option.value}
                                className="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2.5 text-sm has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60"
                                style={{
                                    borderColor:
                                        'color-mix(in srgb, var(--form-text) 15%, transparent)',
                                }}
                            >
                                <input
                                    type="radio"
                                    name={field.id}
                                    value={option.value}
                                    checked={textValue === option.value}
                                    disabled={disabled}
                                    onChange={() => onValueChange(option.value)}
                                    className="size-4 accent-[var(--form-primary)]"
                                />
                                <span>{option.label || option.value}</span>
                            </label>
                        ))}
                    </div>
                );
            }
            case 'region_select': {
                if (mode === 'preview') {
                    return (
                        <div className="space-y-1">
                            <select
                                id={inputId}
                                disabled
                                value=""
                                aria-describedby={describedBy}
                                className={FORM_SELECT_CLASS}
                            >
                                <option value="">
                                    {field.placeholder ??
                                        `Pilih ${label.toLowerCase()}`}
                                </option>
                            </select>
                            <p className="text-xs opacity-65">
                                Pilihan wilayah tersedia saat mengisi form.
                            </p>
                        </div>
                    );
                }

                return (
                    <RegionSelect
                        id={inputId}
                        labelId={labelId}
                        level={field.level ?? 'province'}
                        value={effectiveRegionValue}
                        onChange={onValueChange}
                        parentCode={regionParentCode}
                        parentLabel={regionParentLabel}
                        placeholder={field.placeholder}
                        disabled={disabled}
                        error={error}
                        describedBy={describedBy}
                        required={required}
                    />
                );
            }
            case 'file_upload': {
                const fileIds = Array.isArray(value)
                    ? value.filter(
                          (item): item is string =>
                              typeof item === 'string' && item !== '',
                      )
                    : [];

                if (mode === 'preview') {
                    const accept = field.accept ?? [];
                    const acceptText = accept
                        .map((mime) => MIME_LABELS[mime] ?? mime)
                        .join(', ');
                    const maxFiles = field.maxFiles ?? 1;
                    const fileMeta = fileIds
                        .map((id) => files[id])
                        .filter((meta): meta is FileMeta => Boolean(meta));

                    return (
                        <div className="space-y-2">
                            <button
                                type="button"
                                disabled
                                aria-describedby={describedBy}
                                className="flex h-10 items-center justify-center gap-2 rounded-md border border-dashed border-current/30 px-4 text-sm font-medium opacity-70"
                            >
                                <Upload className="size-4" aria-hidden="true" />
                                Upload File
                            </button>
                            <p className="text-xs opacity-70">
                                Upload hanya tersedia saat mengisi form.
                                Maksimal 4 MB per file
                                {acceptText ? `; tipe: ${acceptText}` : ''}.
                                {field.multiple && maxFiles > 1
                                    ? ` Maksimal ${maxFiles} file.`
                                    : ' Satu file.'}
                            </p>
                            {fileMeta.length > 0 && (
                                <ul className="space-y-1 text-sm">
                                    {fileMeta.map((meta) => (
                                        <li
                                            key={meta.id}
                                            className="flex items-center gap-2"
                                        >
                                            <span>{meta.original_name}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    );
                }

                return (
                    <FileUploadField
                        fieldId={field.id}
                        field={field}
                        formVersionId={formVersionId}
                        submissionId={submissionId}
                        guestToken={guestToken}
                        embed={embed}
                        value={fileIds}
                        files={files}
                        onChange={onValueChange}
                        onFileUploaded={onFileUploaded}
                        disabled={disabled}
                        error={error}
                        describedBy={describedBy}
                        labelId={labelId}
                        required={required}
                    />
                );
            }
            default:
                return null;
        }
    })();

    return (
        <div className="space-y-1.5">
            <label
                id={labelId}
                htmlFor={
                    field.type === 'radio' || field.type === 'file_upload'
                        ? undefined
                        : inputId
                }
                className="block text-sm font-medium"
                style={{ color: 'var(--form-text)' }}
            >
                {label}
                {required && (
                    <>
                        <span
                            className="ml-0.5 text-destructive"
                            aria-hidden="true"
                        >
                            *
                        </span>
                        <span className="sr-only"> (wajib)</span>
                    </>
                )}
            </label>
            {control}
            {error && (
                <p
                    id={errorId}
                    role="alert"
                    className="text-[13px] text-destructive"
                >
                    {error}
                </p>
            )}
            {field.helpText && (
                <p id={helpId} className="text-xs opacity-70">
                    {field.helpText}
                </p>
            )}
        </div>
    );
}
