import { ChevronDown, Plus, Trash2 } from 'lucide-react';
import { AssetPicker } from '@/components/builder/asset-picker';
import {
    InspectorItem,
    InspectorSection,
    IssuesAlert,
} from '@/components/builder/inspector-ui';
import { VisibleWhenEditor } from '@/components/builder/visible-when-editor';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { FIELD_TYPE_LABELS, supportsDefaultValue } from '@/lib/field-registry';
import {
    ALLOWED_ACCEPT_MIMES,
    REGION_LEVELS,
    REGION_LEVEL_LABELS,
    REGION_PARENT_LEVEL,
    fieldDisplayLabel,
    findNearestRegionFieldAbove,
    isAnswerableField,
} from '@/lib/schema-utils';
import type {
    FieldOption,
    FieldValidation,
    FormAsset,
    FormField,
    FormSchema,
    RegionLevel,
} from '@/types';

const NONE_VALUE = '__none__';

const MIME_OPTION_LABELS: Record<string, string> = {
    'image/jpeg': 'JPEG',
    'image/png': 'PNG',
    'image/webp': 'WebP',
    'application/pdf': 'PDF',
};

type Props = {
    field: FormField;
    schema: FormSchema;
    disabled: boolean;
    issues: string[];
    assets: FormAsset[];
    onUploadAsset: (
        file: File,
        onProgress: (percent: number) => void,
    ) => Promise<FormAsset>;
    onChange: (nextField: FormField) => void;
};

export function FieldInspector({
    field,
    schema,
    disabled,
    issues,
    assets,
    onUploadAsset,
    onChange,
}: Props) {
    const patch = (changes: Partial<FormField>): void => {
        const next = { ...field, ...changes } as FormField;
        const record = next as unknown as Record<string, unknown>;

        for (const key of Object.keys(changes)) {
            if (changes[key as keyof FormField] === undefined) {
                delete record[key];
            }
        }

        onChange(next);
    };

    const patchValidation = (changes: Partial<FieldValidation>): void => {
        const current = { ...field.validation } as Record<string, unknown>;

        for (const [key, value] of Object.entries(changes)) {
            if (value === undefined || value === null) {
                delete current[key];
            } else {
                current[key] = value;
            }
        }

        if (Object.keys(current).length === 0) {
            patch({ validation: undefined });

            return;
        }

        patch({ validation: current as FieldValidation });
    };

    const setDefaultValue = (
        value: string | number | null | undefined,
    ): void => {
        if (value === undefined || value === null || value === '') {
            patch({ defaultValue: undefined });

            return;
        }

        patch({ defaultValue: value });
    };

    const handleNumberInput = (
        raw: string,
        apply: (value: number | undefined) => void,
    ): void => {
        if (raw.trim() === '') {
            apply(undefined);

            return;
        }

        const parsed = Number(raw);

        if (Number.isFinite(parsed)) {
            apply(parsed);
        }
    };

    if (!isAnswerableField(field)) {
        return (
            <div className="space-y-4">
                {issues.length > 0 && <IssuesAlert issues={issues} />}
                <div className="flex items-center gap-2">
                    <span className="text-sm font-semibold">
                        {fieldDisplayLabel(field)}
                    </span>
                    <Badge variant="outline">
                        {FIELD_TYPE_LABELS[field.type]}
                    </Badge>
                </div>

                <PresentationInspector
                    field={field}
                    disabled={disabled}
                    assets={assets}
                    onUploadAsset={onUploadAsset}
                    patch={patch}
                />
            </div>
        );
    }

    const validation = field.validation ?? {};
    const options = field.options ?? [];
    const regionFields: Array<{ field: FormField; order: number }> = [];
    let fieldOrderIndex = 0;
    let currentFieldOrder = -1;

    for (const section of schema.sections ?? []) {
        for (const item of section.fields ?? []) {
            if (item.id === field.id) {
                currentFieldOrder = fieldOrderIndex;
            } else if (
                isAnswerableField(item) &&
                item.type === 'region_select'
            ) {
                regionFields.push({ field: item, order: fieldOrderIndex });
            }

            fieldOrderIndex += 1;
        }
    }

    const parentLevel = field.level ? REGION_PARENT_LEVEL[field.level] : null;
    const parentCandidates =
        parentLevel === null
            ? []
            : regionFields.filter((entry) => entry.field.level === parentLevel);
    const currentDependsOn = field.dependsOn ?? '';
    const currentParentField =
        currentDependsOn !== ''
            ? (regionFields.find((entry) => entry.field.id === currentDependsOn)
                  ?.field ?? null)
            : null;
    const missingParentOption =
        currentDependsOn !== '' &&
        !parentCandidates.some((entry) => entry.field.id === currentDependsOn);

    const accept = field.accept ?? [...ALLOWED_ACCEPT_MIMES];

    return (
        <div className="space-y-4">
            {issues.length > 0 && <IssuesAlert issues={issues} />}

            <div className="flex flex-wrap items-center gap-2">
                <span className="text-sm font-semibold">
                    {fieldDisplayLabel(field)}
                </span>
                <Badge variant="outline">{FIELD_TYPE_LABELS[field.type]}</Badge>
            </div>

            <InspectorSection title="Umum">
                <InspectorItem
                    label="Label"
                    htmlFor="inspector-field-label"
                    required
                >
                    <Input
                        id="inspector-field-label"
                        value={field.label ?? ''}
                        disabled={disabled}
                        maxLength={200}
                        onChange={(event) =>
                            patch({ label: event.target.value })
                        }
                    />
                </InspectorItem>

                <InspectorItem
                    label="Placeholder"
                    htmlFor="inspector-field-placeholder"
                >
                    <Input
                        id="inspector-field-placeholder"
                        value={field.placeholder ?? ''}
                        disabled={disabled}
                        maxLength={200}
                        onChange={(event) =>
                            patch({
                                placeholder:
                                    event.target.value === ''
                                        ? null
                                        : event.target.value,
                            })
                        }
                    />
                </InspectorItem>

                <InspectorItem
                    label="Teks bantuan"
                    htmlFor="inspector-field-help"
                    hint="Maksimal 500 karakter."
                >
                    <Textarea
                        id="inspector-field-help"
                        rows={2}
                        value={field.helpText ?? ''}
                        disabled={disabled}
                        maxLength={500}
                        onChange={(event) =>
                            patch({
                                helpText:
                                    event.target.value === ''
                                        ? null
                                        : event.target.value,
                            })
                        }
                    />
                </InspectorItem>

                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={field.required === true}
                        disabled={disabled}
                        onCheckedChange={(checked) =>
                            patch({ required: checked === true })
                        }
                        aria-label="Wajib diisi"
                    />
                    <span>Wajib diisi (required)</span>
                </label>

                <InspectorItem
                    label="Lebar (1–12 kolom)"
                    htmlFor="inspector-field-width"
                    hint={`${field.width}/12 kolom pada grid.`}
                >
                    <Input
                        id="inspector-field-width"
                        type="number"
                        min={1}
                        max={12}
                        step={1}
                        value={field.width}
                        disabled={disabled}
                        onChange={(event) => {
                            const parsed = Number(event.target.value);

                            if (Number.isFinite(parsed)) {
                                patch({
                                    width: Math.max(
                                        1,
                                        Math.min(12, Math.round(parsed)),
                                    ),
                                });
                            }
                        }}
                    />
                </InspectorItem>

                {supportsDefaultValue(field) && (
                    <DefaultValueEditor
                        field={field}
                        disabled={disabled}
                        onChange={setDefaultValue}
                    />
                )}
            </InspectorSection>

            {field.type === 'text' || field.type === 'textarea' ? (
                <InspectorSection title="Validasi panjang teks">
                    <div className="grid grid-cols-2 gap-2">
                        <InspectorItem
                            label="Min. karakter"
                            htmlFor="inspector-min-length"
                        >
                            <Input
                                id="inspector-min-length"
                                type="number"
                                min={0}
                                step={1}
                                value={validation.minLength ?? ''}
                                placeholder="0"
                                disabled={disabled}
                                onChange={(event) =>
                                    handleNumberInput(
                                        event.target.value,
                                        (value) =>
                                            patchValidation({
                                                minLength: value,
                                            }),
                                    )
                                }
                            />
                        </InspectorItem>
                        <InspectorItem
                            label="Maks. karakter"
                            htmlFor="inspector-max-length"
                        >
                            <Input
                                id="inspector-max-length"
                                type="number"
                                min={1}
                                max={field.type === 'text' ? 255 : 10000}
                                step={1}
                                value={validation.maxLength ?? ''}
                                placeholder={
                                    field.type === 'text' ? '255' : '5000'
                                }
                                disabled={disabled}
                                onChange={(event) =>
                                    handleNumberInput(
                                        event.target.value,
                                        (value) =>
                                            patchValidation({
                                                maxLength: value,
                                            }),
                                    )
                                }
                            />
                        </InspectorItem>
                    </div>
                </InspectorSection>
            ) : null}

            {field.type === 'number' ||
            field.type === 'currency' ||
            field.type === 'stepper' ? (
                <InspectorSection title="Validasi angka">
                    <div className="grid grid-cols-2 gap-2">
                        <InspectorItem
                            label="Nilai minimal"
                            htmlFor="inspector-min"
                        >
                            <Input
                                id="inspector-min"
                                type="number"
                                step={1}
                                value={validation.min ?? ''}
                                placeholder={
                                    field.type === 'number' ? '—' : '0'
                                }
                                disabled={disabled}
                                onChange={(event) =>
                                    handleNumberInput(
                                        event.target.value,
                                        (value) =>
                                            patchValidation({ min: value }),
                                    )
                                }
                            />
                        </InspectorItem>
                        <InspectorItem
                            label="Nilai maksimal"
                            htmlFor="inspector-max"
                        >
                            <Input
                                id="inspector-max"
                                type="number"
                                step={1}
                                value={validation.max ?? ''}
                                placeholder={
                                    field.type === 'currency'
                                        ? '999999999999'
                                        : field.type === 'stepper'
                                          ? '9999'
                                          : '—'
                                }
                                disabled={disabled}
                                onChange={(event) =>
                                    handleNumberInput(
                                        event.target.value,
                                        (value) =>
                                            patchValidation({ max: value }),
                                    )
                                }
                            />
                        </InspectorItem>
                    </div>
                </InspectorSection>
            ) : null}

            {field.type === 'date_parts' ? (
                <InspectorSection title="Validasi tanggal">
                    <div className="grid grid-cols-2 gap-2">
                        <InspectorItem
                            label="Tanggal minimal"
                            htmlFor="inspector-min-date"
                        >
                            <Input
                                id="inspector-min-date"
                                type="date"
                                value={validation.minDate ?? ''}
                                disabled={disabled}
                                onChange={(event) =>
                                    patchValidation({
                                        minDate:
                                            event.target.value === ''
                                                ? null
                                                : event.target.value,
                                    })
                                }
                            />
                        </InspectorItem>
                        <InspectorItem
                            label="Tanggal maksimal"
                            htmlFor="inspector-max-date"
                        >
                            <Input
                                id="inspector-max-date"
                                type="date"
                                value={validation.maxDate ?? ''}
                                disabled={disabled}
                                onChange={(event) =>
                                    patchValidation({
                                        maxDate:
                                            event.target.value === ''
                                                ? null
                                                : event.target.value,
                                    })
                                }
                            />
                        </InspectorItem>
                    </div>
                </InspectorSection>
            ) : null}

            {field.type === 'select' || field.type === 'radio' ? (
                <InspectorSection
                    title="Opsi pilihan"
                    description="1–100 opsi; value unik (huruf kecil, angka, - atau _)."
                >
                    <div className="space-y-2">
                        {options.length === 0 && (
                            <p
                                className="text-xs text-destructive"
                                role="alert"
                            >
                                Options kosong: tambahkan minimal satu opsi.
                            </p>
                        )}
                        {options.map((option, index) => (
                            <div
                                key={`option-${index}`}
                                className="space-y-1.5 rounded-lg border border-border bg-muted/30 p-2"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-medium text-muted-foreground">
                                        Opsi #{index + 1}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-7 text-muted-foreground hover:text-destructive"
                                        aria-label={`Hapus opsi #${index + 1}`}
                                        disabled={disabled}
                                        onClick={() =>
                                            patch({
                                                options: options.filter(
                                                    (_, i) => i !== index,
                                                ),
                                            })
                                        }
                                    >
                                        <Trash2 aria-hidden="true" />
                                    </Button>
                                </div>
                                <Input
                                    aria-label={`Value opsi #${index + 1}`}
                                    value={option.value}
                                    disabled={disabled}
                                    placeholder="value"
                                    className="font-mono text-xs"
                                    maxLength={64}
                                    onChange={(event) => {
                                        const next: FieldOption[] = options.map(
                                            (item, i) =>
                                                i === index
                                                    ? {
                                                          ...item,
                                                          value: event.target
                                                              .value,
                                                      }
                                                    : item,
                                        );
                                        patch({ options: next });
                                    }}
                                />
                                <Input
                                    aria-label={`Label opsi #${index + 1}`}
                                    value={option.label}
                                    disabled={disabled}
                                    placeholder="Label tampil"
                                    maxLength={150}
                                    onChange={(event) => {
                                        const next: FieldOption[] = options.map(
                                            (item, i) =>
                                                i === index
                                                    ? {
                                                          ...item,
                                                          label: event.target
                                                              .value,
                                                      }
                                                    : item,
                                        );
                                        patch({ options: next });
                                    }}
                                />
                            </div>
                        ))}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="w-full"
                            disabled={disabled || options.length >= 100}
                            onClick={() => {
                                const existing = new Set(
                                    options.map((option) => option.value),
                                );
                                let counter = options.length + 1;

                                while (existing.has(`opsi_${counter}`)) {
                                    counter += 1;
                                }

                                patch({
                                    options: [
                                        ...options,
                                        {
                                            value: `opsi_${counter}`,
                                            label: `Opsi ${counter}`,
                                        },
                                    ],
                                });
                            }}
                        >
                            <Plus aria-hidden="true" />
                            Tambah opsi
                        </Button>
                    </div>

                    {field.type === 'radio' && (
                        <InspectorItem
                            label="Jumlah kolom radio"
                            htmlFor="inspector-radio-columns"
                            hint="Grid 1–3 kolom."
                        >
                            <Select
                                value={String(field.layout?.optionColumns ?? 1)}
                                onValueChange={(value) =>
                                    patch({
                                        layout: {
                                            optionColumns: Number(value) as
                                                | 1
                                                | 2
                                                | 3,
                                        },
                                    })
                                }
                                disabled={disabled}
                            >
                                <SelectTrigger
                                    id="inspector-radio-columns"
                                    className="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="1">1 kolom</SelectItem>
                                    <SelectItem value="2">2 kolom</SelectItem>
                                    <SelectItem value="3">3 kolom</SelectItem>
                                </SelectContent>
                            </Select>
                        </InspectorItem>
                    )}
                </InspectorSection>
            ) : null}

            {field.type === 'region_select' ? (
                <InspectorSection
                    title="Wilayah"
                    description="Level dan field induk terisi otomatis saat field ditambahkan."
                >
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 rounded-lg border border-border bg-muted/30 px-3 py-2 text-xs">
                        <dt className="text-muted-foreground">Level</dt>
                        <dd className="font-medium text-foreground">
                            {field.level
                                ? REGION_LEVEL_LABELS[field.level]
                                : '—'}
                        </dd>
                        <dt className="text-muted-foreground">Induk</dt>
                        <dd className="font-medium text-foreground">
                            {parentLevel === null
                                ? 'Tidak diperlukan'
                                : currentParentField
                                  ? fieldDisplayLabel(currentParentField)
                                  : 'Belum ditautkan'}
                        </dd>
                    </dl>

                    <details className="group rounded-lg border border-border bg-card">
                        <summary className="flex cursor-pointer list-none items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs font-medium text-foreground select-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none [&::-webkit-details-marker]:hidden">
                            Pengaturan lanjutan
                            <ChevronDown
                                className="size-3.5 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                                aria-hidden="true"
                            />
                        </summary>
                        <div className="space-y-3 border-t border-border p-3">
                            <InspectorItem
                                label="Level wilayah"
                                htmlFor="inspector-region-level"
                            >
                                <Select
                                    value={field.level ?? 'province'}
                                    onValueChange={(value) => {
                                        const nextLevel = value as RegionLevel;
                                        const nextParentLevel =
                                            REGION_PARENT_LEVEL[nextLevel];
                                        let nextDependsOn: string | null = null;

                                        if (nextParentLevel !== null) {
                                            const nextParent =
                                                findNearestRegionFieldAbove(
                                                    schema,
                                                    field.id,
                                                    nextParentLevel,
                                                );

                                            nextDependsOn =
                                                nextParent?.id ?? '';
                                        }

                                        patch({
                                            level: nextLevel,
                                            dependsOn: nextDependsOn,
                                        });
                                    }}
                                    disabled={disabled}
                                >
                                    <SelectTrigger
                                        id="inspector-region-level"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {REGION_LEVELS.map((level) => (
                                            <SelectItem
                                                key={level}
                                                value={level}
                                            >
                                                {REGION_LEVEL_LABELS[level]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </InspectorItem>

                            {parentLevel === null ? (
                                <p className="text-xs text-muted-foreground">
                                    Level provinsi tidak memerlukan field induk.
                                </p>
                            ) : (
                                <InspectorItem
                                    label={`Field induk (${REGION_LEVEL_LABELS[parentLevel]})`}
                                    htmlFor="inspector-region-depends"
                                    hint="Field induk harus bertipe Wilayah dengan level sesuai dan berada di atas field ini."
                                    required
                                >
                                    <Select
                                        value={
                                            currentDependsOn === ''
                                                ? NONE_VALUE
                                                : currentDependsOn
                                        }
                                        onValueChange={(value) =>
                                            patch({
                                                dependsOn:
                                                    value === NONE_VALUE
                                                        ? ''
                                                        : value,
                                            })
                                        }
                                        disabled={disabled}
                                    >
                                        <SelectTrigger
                                            id="inspector-region-depends"
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Pilih field induk" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NONE_VALUE}>
                                                Pilih field induk…
                                            </SelectItem>
                                            {missingParentOption && (
                                                <SelectItem
                                                    value={currentDependsOn}
                                                    disabled
                                                >
                                                    {currentDependsOn} (tidak
                                                    valid)
                                                </SelectItem>
                                            )}
                                            {parentCandidates.map((entry) => (
                                                <SelectItem
                                                    key={entry.field.id}
                                                    value={entry.field.id}
                                                >
                                                    {fieldDisplayLabel(
                                                        entry.field,
                                                    )}
                                                    {currentFieldOrder >= 0 &&
                                                    entry.order >
                                                        currentFieldOrder
                                                        ? ' (di bawah field ini)'
                                                        : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </InspectorItem>
                            )}
                        </div>
                    </details>
                </InspectorSection>
            ) : null}

            {field.type === 'file_upload' ? (
                <InspectorSection
                    title="Upload file"
                    description="Maksimal 4 MB per file; maksimal 5 file per field."
                >
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={field.multiple === true}
                            disabled={disabled}
                            onCheckedChange={(checked) => {
                                const isMultiple = checked === true;
                                const currentMax = field.maxFiles ?? 1;

                                patch({
                                    multiple: isMultiple,
                                    maxFiles: isMultiple
                                        ? Math.max(1, Math.min(5, currentMax))
                                        : 1,
                                });
                            }}
                            aria-label="Izinkan banyak file"
                        />
                        <span>Izinkan banyak file (multiple)</span>
                    </label>

                    <InspectorItem
                        label="Maksimal file (1–5)"
                        htmlFor="inspector-max-files"
                        hint={
                            field.multiple
                                ? '1–5 file.'
                                : 'Nonaktif bila multiple=false (harus 1).'
                        }
                    >
                        <Input
                            id="inspector-max-files"
                            type="number"
                            min={1}
                            max={5}
                            step={1}
                            value={field.maxFiles ?? 1}
                            disabled={disabled || field.multiple !== true}
                            onChange={(event) =>
                                handleNumberInput(event.target.value, (value) =>
                                    patch({ maxFiles: value ?? 1 }),
                                )
                            }
                        />
                    </InspectorItem>

                    <fieldset className="space-y-1.5">
                        <legend className="text-xs font-medium text-foreground">
                            Tipe file yang diizinkan (accept)
                        </legend>
                        <div className="grid grid-cols-2 gap-1.5">
                            {ALLOWED_ACCEPT_MIMES.map((mime) => (
                                <label
                                    key={mime}
                                    className="flex items-center gap-2 text-xs"
                                >
                                    <Checkbox
                                        checked={accept.includes(mime)}
                                        disabled={disabled}
                                        onCheckedChange={(checked) => {
                                            const next =
                                                ALLOWED_ACCEPT_MIMES.filter(
                                                    (candidate) =>
                                                        candidate === mime
                                                            ? checked === true
                                                            : accept.includes(
                                                                  candidate,
                                                              ),
                                                );
                                            patch({ accept: [...next] });
                                        }}
                                        aria-label={`Izinkan ${MIME_OPTION_LABELS[mime]}`}
                                    />
                                    <span>
                                        {MIME_OPTION_LABELS[mime]}{' '}
                                        <span className="text-muted-foreground">
                                            ({mime})
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </div>
                    </fieldset>
                </InspectorSection>
            ) : null}

            <VisibleWhenEditor
                field={field}
                schema={schema}
                disabled={disabled}
                onChange={patch}
            />
        </div>
    );
}

function DefaultValueEditor({
    field,
    disabled,
    onChange,
}: {
    field: FormField;
    disabled: boolean;
    onChange: (value: string | number | null | undefined) => void;
}) {
    if (field.type === 'select' || field.type === 'radio') {
        const options = field.options ?? [];
        const current =
            typeof field.defaultValue === 'string' &&
            options.some((option) => option.value === field.defaultValue)
                ? field.defaultValue
                : NONE_VALUE;

        return (
            <InspectorItem
                label="Nilai default (opsional)"
                htmlFor="inspector-default-select"
            >
                <Select
                    value={current}
                    onValueChange={(value) =>
                        onChange(value === NONE_VALUE ? undefined : value)
                    }
                    disabled={disabled}
                >
                    <SelectTrigger
                        id="inspector-default-select"
                        className="w-full"
                    >
                        <SelectValue placeholder="Tanpa default" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={NONE_VALUE}>
                            Tanpa default
                        </SelectItem>
                        {options
                            .filter((option) => option.value !== '')
                            .map((option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label || option.value}
                                </SelectItem>
                            ))}
                    </SelectContent>
                </Select>
            </InspectorItem>
        );
    }

    if (field.type === 'date_parts') {
        return (
            <InspectorItem
                label="Nilai default (opsional)"
                htmlFor="inspector-default-date"
            >
                <Input
                    id="inspector-default-date"
                    type="date"
                    value={
                        typeof field.defaultValue === 'string'
                            ? field.defaultValue
                            : ''
                    }
                    disabled={disabled}
                    onChange={(event) => onChange(event.target.value)}
                />
            </InspectorItem>
        );
    }

    if (
        field.type === 'number' ||
        field.type === 'currency' ||
        field.type === 'stepper'
    ) {
        return (
            <InspectorItem
                label="Nilai default (opsional)"
                htmlFor="inspector-default-number"
                hint="Bilangan bulat; kosongkan bila tidak ada default."
            >
                <Input
                    id="inspector-default-number"
                    type="number"
                    step={1}
                    value={
                        typeof field.defaultValue === 'number'
                            ? String(field.defaultValue)
                            : ''
                    }
                    disabled={disabled}
                    onChange={(event) => {
                        const raw = event.target.value;

                        if (raw.trim() === '') {
                            onChange(undefined);

                            return;
                        }

                        const parsed = Number(raw);

                        if (Number.isFinite(parsed)) {
                            onChange(parsed);
                        }
                    }}
                />
            </InspectorItem>
        );
    }

    return (
        <InspectorItem
            label="Nilai default (opsional)"
            htmlFor="inspector-default-text"
            hint={
                field.type === 'region_select'
                    ? 'Kode wilayah level terpilih (opsional).'
                    : undefined
            }
        >
            <Input
                id="inspector-default-text"
                type={field.type === 'email' ? 'email' : 'text'}
                inputMode={field.type === 'phone' ? 'tel' : undefined}
                maxLength={field.type === 'region_select' ? 15 : 255}
                value={
                    typeof field.defaultValue === 'string'
                        ? field.defaultValue
                        : ''
                }
                disabled={disabled}
                onChange={(event) => onChange(event.target.value)}
            />
        </InspectorItem>
    );
}

function PresentationInspector({
    field,
    disabled,
    assets,
    onUploadAsset,
    patch,
}: {
    field: FormField;
    disabled: boolean;
    assets: FormAsset[];
    onUploadAsset: (
        file: File,
        onProgress: (percent: number) => void,
    ) => Promise<FormAsset>;
    patch: (changes: Partial<FormField>) => void;
}) {
    return (
        <>
            <InspectorSection title="Konten">
                {field.type === 'heading' && (
                    <InspectorItem
                        label="Teks judul"
                        htmlFor="inspector-heading-text"
                        hint="1–200 karakter."
                        required
                    >
                        <Input
                            id="inspector-heading-text"
                            value={field.text ?? ''}
                            maxLength={200}
                            disabled={disabled}
                            onChange={(event) =>
                                patch({ text: event.target.value })
                            }
                        />
                    </InspectorItem>
                )}

                {field.type === 'paragraph' && (
                    <InspectorItem
                        label="Teks paragraf"
                        htmlFor="inspector-paragraph-text"
                        hint="1–5000 karakter."
                        required
                    >
                        <Textarea
                            id="inspector-paragraph-text"
                            rows={5}
                            value={field.text ?? ''}
                            maxLength={5000}
                            disabled={disabled}
                            onChange={(event) =>
                                patch({ text: event.target.value })
                            }
                        />
                    </InspectorItem>
                )}

                {field.type === 'image' && (
                    <>
                        <AssetPicker
                            value={
                                typeof field.assetId === 'number'
                                    ? field.assetId
                                    : null
                            }
                            onChange={(assetId) => patch({ assetId })}
                            assets={assets}
                            onUpload={onUploadAsset}
                            disabled={disabled}
                            legend="Gambar"
                            idPrefix="image-block"
                        />

                        <InspectorItem
                            label="Teks alternatif"
                            htmlFor="inspector-image-alt"
                        >
                            <Input
                                id="inspector-image-alt"
                                value={field.alt ?? ''}
                                maxLength={200}
                                disabled={disabled}
                                onChange={(event) =>
                                    patch({
                                        alt:
                                            event.target.value === ''
                                                ? null
                                                : event.target.value,
                                    })
                                }
                            />
                        </InspectorItem>

                        <InspectorItem
                            label="Keterangan gambar"
                            htmlFor="inspector-image-caption"
                        >
                            <Input
                                id="inspector-image-caption"
                                value={field.caption ?? ''}
                                maxLength={300}
                                disabled={disabled}
                                onChange={(event) =>
                                    patch({
                                        caption:
                                            event.target.value === ''
                                                ? null
                                                : event.target.value,
                                    })
                                }
                            />
                        </InspectorItem>
                    </>
                )}

                {field.type === 'payment_info' && (
                    <p className="rounded-lg border border-dashed border-border px-3 py-3 text-sm text-muted-foreground">
                        Blok ini menampilkan daftar rekening bank dan panduan
                        pembayaran dari menu <strong>Pembayaran</strong> di area
                        Administrasi. Konten bersifat informasi, bukan
                        pertanyaan, dan tidak ikut tersimpan dalam jawaban.
                        Perubahan pengaturan rekening langsung berlaku tanpa
                        publish ulang.
                    </p>
                )}
            </InspectorSection>

            <InspectorSection title="Tata letak">
                <InspectorItem
                    label="Lebar (1–12 kolom)"
                    htmlFor="inspector-presentation-width"
                    hint={`${field.width}/12 kolom pada grid.`}
                >
                    <Input
                        id="inspector-presentation-width"
                        type="number"
                        min={1}
                        max={12}
                        step={1}
                        value={field.width}
                        disabled={disabled}
                        onChange={(event) => {
                            const parsed = Number(event.target.value);

                            if (Number.isFinite(parsed)) {
                                patch({
                                    width: Math.max(
                                        1,
                                        Math.min(12, Math.round(parsed)),
                                    ),
                                });
                            }
                        }}
                    />
                </InspectorItem>
            </InspectorSection>
        </>
    );
}
