import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowDown,
    ArrowLeft,
    ArrowUp,
    FileSpreadsheet,
    FileUp,
    Info,
    Loader2,
    Save,
    Upload,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatNumber } from '@/lib/format';
import {
    fieldTypeLabel,
    sourceKindLabel,
    sourceModeLabel,
} from '@/lib/import-mapping';
import { cn } from '@/lib/utils';
import type {
    FormCategoryOption,
    FormImportWizardData,
    FormImportWizardProps,
} from '@/types';

const SELECT_CLASS =
    'flex h-10 w-full rounded-md border border-input bg-card px-3 py-1 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-60 md:h-9 aria-invalid:border-destructive';

type WizardAction = 'draft' | 'publish_import';

type WizardFormField = {
    source_key: string;
    include: boolean;
    label: string;
    type: string;
    required: boolean;
};

function kindBadgeVariant(kind: string): 'secondary' | 'outline' | 'default' {
    if (kind === 'metadata') {
        return 'secondary';
    }

    return 'outline';
}

export default function AdminFormImport({
    wizard,
    categories,
    default_category_id,
    allowed_field_types,
}: FormImportWizardProps) {
    return (
        <>
            <Head title="Buat Form dari Import" />
            <div className="space-y-6 p-4 md:p-6">
                {wizard === null ? (
                    <ImportUploadStep />
                ) : (
                    <ImportReviewStep
                        wizard={wizard}
                        categories={categories}
                        defaultCategoryId={default_category_id}
                        allowedFieldTypes={allowed_field_types}
                    />
                )}
            </div>
        </>
    );
}

function ImportUploadStep() {
    const fileForm = useForm<{ file: File | null }>({
        file: null,
    });
    const fileError = (fileForm.errors as Record<string, string | undefined>)
        .file;

    const handleAnalyze = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (fileForm.processing) {
            return;
        }

        fileForm.post('/admin/forms/import/analyze', {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    return (
        <>
            <div>
                <Button asChild variant="ghost" size="sm" className="-ml-2">
                    <Link href="/admin/forms">
                        <ArrowLeft aria-hidden="true" />
                        Kembali ke Kelola Form
                    </Link>
                </Button>
            </div>

            <PageHeader
                title="Buat Form dari Import Data"
                description="Unggah file CSV/XLSX dari form builder lama. Sistem akan menyusun calon field form baru dari kolom atau label data yang Anda konfirmasi."
            />

            <Alert>
                <Info aria-hidden="true" />
                <AlertTitle>Cara kerja</AlertTitle>
                <AlertDescription className="space-y-1">
                    <ol className="list-decimal space-y-1 pl-4">
                        <li>
                            Unggah file data lama. File disimpan sementara
                            secara privat dan dianalisis otomatis (format kolom
                            standar maupun pasangan Nama–Nilai).
                        </li>
                        <li>
                            Periksa calon field: ubah label, pilih tipe, atur
                            urutan, tandai wajib, atau hapus field yang tidak
                            perlu.
                        </li>
                        <li>
                            Simpan sebagai draft untuk dilanjutkan di builder,
                            atau pilih{' '}
                            <strong>Simpan, Publish &amp; Lanjut Import</strong>{' '}
                            agar form langsung dipublikasikan dan data lama siap
                            dipetakan untuk diimpor.
                        </li>
                    </ol>
                    <p>
                        Kolom metadata seperti <strong>Waktu</strong>,{' '}
                        <strong>Status</strong>, <strong>URL</strong>, dan{' '}
                        <strong>CS - Nama/Telepon</strong> tidak dijadikan
                        field; <strong>Waktu</strong> diarahkan ke Tanggal
                        Submit Lama dan sisanya dilewati.
                    </p>
                </AlertDescription>
            </Alert>

            <section
                aria-labelledby="form-import-upload-heading"
                className="rounded-xl border border-border bg-card p-4 shadow-xs md:p-6"
            >
                <div className="mb-5 space-y-1">
                    <h2
                        id="form-import-upload-heading"
                        className="flex items-center gap-2 text-base font-semibold text-foreground"
                    >
                        <FileSpreadsheet
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        1. Pilih File Data Lama
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Format CSV, TXT, atau XLSX, maksimal 10 MB. File tidak
                        diubah dan tetap privat.
                    </p>
                </div>

                <form onSubmit={handleAnalyze} className="space-y-5" noValidate>
                    <div className="space-y-1.5">
                        <Label htmlFor="form-import-file">File CSV/XLSX</Label>
                        <Input
                            id="form-import-file"
                            name="file"
                            type="file"
                            accept=".csv,.txt,.xlsx,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            onChange={(event) => {
                                fileForm.setData(
                                    'file',
                                    event.target.files?.[0] ?? null,
                                );
                                fileForm.clearErrors('file');
                            }}
                            disabled={fileForm.processing}
                            aria-invalid={fileError ? true : undefined}
                            aria-describedby={
                                fileError
                                    ? 'form-import-file-error'
                                    : 'form-import-file-hint'
                            }
                        />
                        {fileError ? (
                            <p
                                id="form-import-file-error"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {fileError}
                            </p>
                        ) : (
                            <p
                                id="form-import-file-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Mendukung direktif <code>sep=</code>, delimiter
                                koma/titik koma/tab, BOM UTF-8, field kutip
                                multiline, dan pasangan Nama–Nilai dengan
                                pasangan tambahan di luar header.
                            </p>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="submit" disabled={fileForm.processing}>
                            {fileForm.processing ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Upload aria-hidden="true" />
                            )}
                            {fileForm.processing
                                ? 'Menganalisis File…'
                                : 'Analisis File & Lanjut'}
                        </Button>
                        <Button asChild variant="outline">
                            <Link href="/admin/forms">Batal</Link>
                        </Button>
                        <p className="text-xs text-muted-foreground">
                            Anda dapat mengubah konfigurasi field sebelum form
                            disimpan.
                        </p>
                    </div>
                </form>
            </section>
        </>
    );
}

function ImportReviewStep({
    wizard,
    categories,
    defaultCategoryId,
    allowedFieldTypes,
}: {
    wizard: FormImportWizardData;
    categories: FormCategoryOption[];
    defaultCategoryId: number | null;
    allowedFieldTypes: string[];
}) {
    const { auth } = usePage().props;
    const canPublish = auth.can.publishForms === true;
    const canImportData = auth.can.importSubmissions === true;
    const canPublishImport = canPublish && canImportData;
    const hasCategories = categories.length > 0;

    const initialFields: WizardFormField[] = wizard.proposed_fields.map(
        (field) => ({
            source_key: field.source_key,
            include: true,
            label: field.default_label,
            type: allowedFieldTypes.includes(field.suggested_type)
                ? field.suggested_type
                : 'text',
            required: false,
        }),
    );

    const submitForm = useForm<{
        name: string;
        category_id: string;
        action: WizardAction;
        fields: WizardFormField[];
    }>({
        name: wizard.default_name,
        category_id:
            defaultCategoryId !== null ? String(defaultCategoryId) : '',
        action: 'draft',
        fields: initialFields,
    });

    const pendingActionRef = useRef<WizardAction>('draft');
    const [pendingAction, setPendingAction] = useState<WizardAction>('draft');

    const fields = submitForm.data.fields;
    const includedCount = fields.filter((field) => field.include).length;
    const errors = submitForm.errors as Record<string, string | undefined>;
    const nameError = errors.name;
    const categoryError = errors.category_id;
    const generalErrors = Array.from(
        new Set(
            Object.entries(errors)
                .filter(
                    ([key, message]) =>
                        typeof message === 'string' &&
                        message.trim() !== '' &&
                        key !== 'name' &&
                        key !== 'category_id' &&
                        key !== 'action' &&
                        !key.startsWith('fields.'),
                )
                .map(([, message]) => message as string),
        ),
    );
    const proposalByKey = new Map(
        wizard.proposed_fields.map((field) => [field.source_key, field]),
    );
    const previewKeys =
        wizard.preview_rows.length > 0
            ? Object.keys(wizard.preview_rows[0].values)
            : [];
    const labelByKey = new Map<string, string>();

    for (const field of wizard.proposed_fields) {
        labelByKey.set(field.source_key, field.default_label);
    }

    for (const column of wizard.excluded_columns) {
        labelByKey.set(
            column.source_key,
            `${column.source_label} → ${column.target_label}`,
        );
    }

    const updateField = (
        index: number,
        patch: Partial<WizardFormField>,
    ): void => {
        const next = fields.map((field, fieldIndex) =>
            fieldIndex === index ? { ...field, ...patch } : field,
        );
        submitForm.setData('fields', next);
        submitForm.clearErrors();
    };

    const moveField = (index: number, delta: number): void => {
        const targetIndex = index + delta;

        if (targetIndex < 0 || targetIndex >= fields.length) {
            return;
        }

        const next = [...fields];
        const moved = next[index];
        next[index] = next[targetIndex];
        next[targetIndex] = moved;
        submitForm.setData('fields', next);
        submitForm.clearErrors();
    };

    const submitWithAction = (action: WizardAction): void => {
        if (submitForm.processing || includedCount === 0 || !hasCategories) {
            return;
        }

        pendingActionRef.current = action;
        setPendingAction(action);

        submitForm.transform((data) => ({
            name: data.name.trim(),
            category_id: data.category_id,
            action: pendingActionRef.current,
            fields: data.fields.map((field) => ({
                source_key: field.source_key,
                include: field.include,
                label: field.label.trim(),
                type: field.type,
                required: field.required,
            })),
        }));

        submitForm.post(`/admin/forms/import/${wizard.token}`, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    const handleSubmit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        submitWithAction(pendingActionRef.current);
    };

    const actionsDisabled =
        submitForm.processing || includedCount === 0 || !hasCategories;

    return (
        <>
            <div className="flex flex-wrap items-center gap-2">
                <Button asChild variant="ghost" size="sm" className="-ml-2">
                    <Link href="/admin/forms">
                        <ArrowLeft aria-hidden="true" />
                        Kembali ke Kelola Form
                    </Link>
                </Button>
            </div>

            <PageHeader
                title="Konfirmasi Field Form Baru"
                description={
                    <>
                        Sumber:{' '}
                        <span className="font-medium text-foreground">
                            {wizard.original_name}
                        </span>{' '}
                        · {sourceModeLabel(wizard.source_mode)} ·{' '}
                        {formatNumber(wizard.total_rows)} baris data
                    </>
                }
                actions={
                    <Button asChild variant="outline">
                        <Link href="/admin/forms/import">
                            <FileUp aria-hidden="true" />
                            Unggah File Lain
                        </Link>
                    </Button>
                }
            />

            <Alert>
                <Info aria-hidden="true" />
                <AlertTitle>Periksa field sebelum form dibuat</AlertTitle>
                <AlertDescription className="space-y-1">
                    <p>
                        Field disusun otomatis dari kolom/label non-metadata.
                        Anda dapat mengubah label, memilih tipe, mengatur
                        urutan, menandai wajib, atau menghapus field yang tidak
                        perlu. Field wajib default nonaktif agar sesuai data
                        historis; pengaturan lanjutan tetap dapat diubah di
                        builder.
                    </p>
                    <p>
                        Tipe pilihan, wilayah, dan upload file tidak dibuat
                        otomatis karena memerlukan opsi/level/aset tambahan;
                        tambahkan lewat builder bila diperlukan.
                    </p>
                </AlertDescription>
            </Alert>

            <form onSubmit={handleSubmit} className="space-y-6" noValidate>
                {generalErrors.length > 0 && (
                    <Alert variant="destructive" role="alert">
                        <AlertCircle aria-hidden="true" />
                        <AlertTitle>Data belum valid</AlertTitle>
                        <AlertDescription>
                            <ul className="space-y-1">
                                {generalErrors.map((message) => (
                                    <li key={message}>{message}</li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}

                <section
                    aria-labelledby="form-import-details-heading"
                    className="rounded-xl border border-border bg-card p-4 shadow-xs md:p-6"
                >
                    <h2
                        id="form-import-details-heading"
                        className="mb-4 text-base font-semibold text-foreground"
                    >
                        1. Informasi Form Baru
                    </h2>

                    {!hasCategories && (
                        <Alert className="mb-4 border-brand-accent/50 bg-brand-accent/10">
                            <AlertCircle aria-hidden="true" />
                            <AlertTitle>Belum ada kategori aktif</AlertTitle>
                            <AlertDescription>
                                Aktifkan atau buat kategori terlebih dahulu di
                                menu Kategori sebelum membuat form.
                            </AlertDescription>
                        </Alert>
                    )}

                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="form-import-name">
                                Nama form
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="form-import-name"
                                value={submitForm.data.name}
                                onChange={(event) => {
                                    submitForm.setData(
                                        'name',
                                        event.target.value,
                                    );
                                    submitForm.clearErrors('name');
                                }}
                                placeholder="Mis. Form Lamaran Kerja"
                                maxLength={255}
                                disabled={submitForm.processing}
                                aria-invalid={nameError ? true : undefined}
                                aria-describedby={
                                    nameError
                                        ? 'form-import-name-error'
                                        : undefined
                                }
                            />
                            {nameError && (
                                <p
                                    id="form-import-name-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {nameError}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="form-import-category">
                                Kategori
                            </Label>
                            <select
                                id="form-import-category"
                                value={submitForm.data.category_id}
                                onChange={(event) => {
                                    submitForm.setData(
                                        'category_id',
                                        event.target.value,
                                    );
                                    submitForm.clearErrors('category_id');
                                }}
                                disabled={
                                    submitForm.processing || !hasCategories
                                }
                                className={SELECT_CLASS}
                                aria-invalid={categoryError ? true : undefined}
                                aria-describedby={
                                    categoryError
                                        ? 'form-import-category-error'
                                        : undefined
                                }
                            >
                                {categories.map((category) => (
                                    <option
                                        key={category.id}
                                        value={String(category.id)}
                                    >
                                        {category.name}
                                    </option>
                                ))}
                            </select>
                            {categoryError && (
                                <p
                                    id="form-import-category-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {categoryError}
                                </p>
                            )}
                        </div>
                    </div>
                </section>

                {wizard.excluded_columns.length > 0 && (
                    <section
                        aria-labelledby="form-import-excluded-heading"
                        className="space-y-3 rounded-xl border border-border bg-card p-4 shadow-xs md:p-5"
                    >
                        <div className="space-y-1">
                            <h2
                                id="form-import-excluded-heading"
                                className="text-base font-semibold text-foreground"
                            >
                                Kolom Metadata Dikecualikan
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Kolom berikut tidak dijadikan field form. Jika
                                Anda memilih publish + lanjut import, kolom ini
                                otomatis dipetakan ke kolom khusus atau
                                diabaikan.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {wizard.excluded_columns.map((column) => (
                                <Badge
                                    key={column.source_key}
                                    variant="outline"
                                    className="h-auto max-w-full py-1 text-left text-xs font-normal whitespace-normal"
                                >
                                    <span className="font-medium">
                                        {column.source_label}
                                    </span>
                                    <span aria-hidden="true">→</span>
                                    <span>{column.target_label}</span>
                                </Badge>
                            ))}
                        </div>
                    </section>
                )}

                <section
                    aria-labelledby="form-import-fields-heading"
                    className="rounded-xl border border-border bg-card shadow-xs"
                >
                    <div className="flex flex-col gap-2 border-b border-border p-4 sm:flex-row sm:items-start sm:justify-between md:p-5">
                        <div className="space-y-1">
                            <h2
                                id="form-import-fields-heading"
                                className="text-base font-semibold text-foreground"
                            >
                                2. Field Form ({includedCount} dari{' '}
                                {fields.length} dipilih)
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Urutan di sini menjadi urutan field di bagian
                                pertama form. Field yang tidak dicentang tidak
                                dibuat dan nilainya tidak diimpor.
                            </p>
                        </div>
                    </div>

                    {fields.length === 0 ? (
                        <p className="px-4 py-8 text-center text-sm text-muted-foreground md:px-5">
                            Tidak ada calon field dari file ini.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {fields.map((field, index) => {
                                const proposal = proposalByKey.get(
                                    field.source_key,
                                );
                                const labelError =
                                    errors[`fields.${index}.label`];
                                const typeError =
                                    errors[`fields.${index}.type`];
                                const sourceError =
                                    errors[`fields.${index}.source_key`];
                                const labelId = `form-import-field-label-${index}`;
                                const typeId = `form-import-field-type-${index}`;
                                const includeId = `form-import-field-include-${index}`;
                                const requiredId = `form-import-field-required-${index}`;

                                return (
                                    <li
                                        key={field.source_key}
                                        className={cn(
                                            'space-y-4 p-4 md:p-5',
                                            !field.include && 'bg-muted/25',
                                        )}
                                    >
                                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                            <div className="flex min-w-0 items-start gap-3">
                                                <Checkbox
                                                    id={includeId}
                                                    checked={field.include}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        updateField(index, {
                                                            include:
                                                                checked ===
                                                                true,
                                                        })
                                                    }
                                                    disabled={
                                                        submitForm.processing
                                                    }
                                                    className="mt-0.5"
                                                    aria-label={`Sertakan field ${index + 1} (${field.label || proposal?.default_label || 'Field'})`}
                                                />
                                                <div className="min-w-0 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Label
                                                            htmlFor={includeId}
                                                            className="text-sm font-medium"
                                                        >
                                                            Field {index + 1}
                                                        </Label>
                                                        <Badge
                                                            variant={kindBadgeVariant(
                                                                proposal?.source_kind ??
                                                                    'column',
                                                            )}
                                                        >
                                                            {sourceKindLabel(
                                                                proposal?.source_kind ??
                                                                    'column',
                                                            )}
                                                        </Badge>
                                                        {!field.include && (
                                                            <Badge variant="outline">
                                                                Tidak dibuat
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <p className="text-xs break-words text-muted-foreground">
                                                        Sumber:{' '}
                                                        {proposal?.source_label ??
                                                            field.source_key}
                                                    </p>
                                                    {proposal?.preview_value ? (
                                                        <p className="line-clamp-2 text-xs break-words whitespace-pre-line text-muted-foreground">
                                                            Contoh:{' '}
                                                            {
                                                                proposal.preview_value
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>
                                            </div>

                                            <div className="flex shrink-0 items-center gap-1 self-end sm:self-start">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    className="size-8"
                                                    onClick={() =>
                                                        moveField(index, -1)
                                                    }
                                                    disabled={
                                                        index === 0 ||
                                                        submitForm.processing
                                                    }
                                                    aria-label={`Pindahkan field ${index + 1} ke atas`}
                                                >
                                                    <ArrowUp aria-hidden="true" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    className="size-8"
                                                    onClick={() =>
                                                        moveField(index, 1)
                                                    }
                                                    disabled={
                                                        index ===
                                                            fields.length - 1 ||
                                                        submitForm.processing
                                                    }
                                                    aria-label={`Pindahkan field ${index + 1} ke bawah`}
                                                >
                                                    <ArrowDown aria-hidden="true" />
                                                </Button>
                                            </div>
                                        </div>

                                        <div className="grid gap-3 md:grid-cols-[minmax(0,1.4fr)_minmax(0,0.85fr)_auto] md:items-start">
                                            <div className="space-y-1.5">
                                                <Label htmlFor={labelId}>
                                                    Label field
                                                </Label>
                                                <Input
                                                    id={labelId}
                                                    value={field.label}
                                                    onChange={(event) =>
                                                        updateField(index, {
                                                            label: event.target
                                                                .value,
                                                        })
                                                    }
                                                    maxLength={200}
                                                    disabled={
                                                        submitForm.processing
                                                    }
                                                    aria-invalid={
                                                        labelError
                                                            ? true
                                                            : undefined
                                                    }
                                                    aria-describedby={
                                                        labelError
                                                            ? `${labelId}-error`
                                                            : undefined
                                                    }
                                                />
                                                {labelError && (
                                                    <p
                                                        id={`${labelId}-error`}
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {labelError}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor={typeId}>
                                                    Tipe field
                                                </Label>
                                                <select
                                                    id={typeId}
                                                    value={field.type}
                                                    onChange={(event) =>
                                                        updateField(index, {
                                                            type: event.target
                                                                .value,
                                                        })
                                                    }
                                                    disabled={
                                                        submitForm.processing
                                                    }
                                                    className={SELECT_CLASS}
                                                    aria-invalid={
                                                        typeError
                                                            ? true
                                                            : undefined
                                                    }
                                                    aria-describedby={
                                                        typeError
                                                            ? `${typeId}-error`
                                                            : undefined
                                                    }
                                                >
                                                    {allowedFieldTypes.map(
                                                        (type) => (
                                                            <option
                                                                key={type}
                                                                value={type}
                                                            >
                                                                {fieldTypeLabel(
                                                                    type,
                                                                )}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                                {typeError && (
                                                    <p
                                                        id={`${typeId}-error`}
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {typeError}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex items-center gap-2 md:pt-7">
                                                <Checkbox
                                                    id={requiredId}
                                                    checked={field.required}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        updateField(index, {
                                                            required:
                                                                checked ===
                                                                true,
                                                        })
                                                    }
                                                    disabled={
                                                        submitForm.processing
                                                    }
                                                />
                                                <Label
                                                    htmlFor={requiredId}
                                                    className="text-sm font-normal"
                                                >
                                                    Wajib diisi
                                                </Label>
                                            </div>
                                        </div>

                                        {!field.include && (
                                            <p className="text-xs text-muted-foreground">
                                                Field ini tidak akan dibuat.
                                                Ubah centang bila ingin
                                                menyertakannya kembali.
                                            </p>
                                        )}

                                        {sourceError && (
                                            <p
                                                role="alert"
                                                className="text-sm text-destructive"
                                            >
                                                {sourceError}
                                            </p>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </section>

                {wizard.preview_rows.length > 0 && previewKeys.length > 0 && (
                    <details className="rounded-xl border border-border bg-card p-4 shadow-xs md:p-5">
                        <summary className="cursor-pointer text-sm font-medium text-foreground">
                            Lihat pratinjau data ({wizard.preview_rows.length}{' '}
                            baris pertama)
                        </summary>
                        <div className="mt-4 overflow-x-auto">
                            <table className="w-full min-w-max border-collapse text-left text-xs">
                                <caption className="sr-only">
                                    Pratinjau data file import
                                </caption>
                                <thead className="bg-muted/50 text-muted-foreground">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-3 py-2 font-medium whitespace-nowrap"
                                        >
                                            Baris
                                        </th>
                                        {previewKeys.map((key) => (
                                            <th
                                                key={key}
                                                scope="col"
                                                className="max-w-[220px] px-3 py-2 align-bottom font-medium"
                                            >
                                                <span className="line-clamp-2 whitespace-normal">
                                                    {labelByKey.get(key) ?? key}
                                                </span>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {wizard.preview_rows.map((row) => (
                                        <tr key={row.row_number}>
                                            <td className="px-3 py-2 align-top whitespace-nowrap text-muted-foreground">
                                                {row.row_number}
                                            </td>
                                            {previewKeys.map((key) => {
                                                const value =
                                                    row.values[key] ?? '';

                                                return (
                                                    <td
                                                        key={key}
                                                        className="max-w-[220px] px-3 py-2 align-top text-foreground"
                                                    >
                                                        {value !== '' ? (
                                                            <p className="line-clamp-2 break-words whitespace-pre-line">
                                                                {value}
                                                            </p>
                                                        ) : (
                                                            <span className="text-muted-foreground">
                                                                —
                                                            </span>
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </details>
                )}

                {!canPublishImport && (
                    <Alert>
                        <Info aria-hidden="true" />
                        <AlertTitle>
                            Publikasi &amp; lanjut import tidak tersedia
                        </AlertTitle>
                        <AlertDescription>
                            Anda dapat menyimpan form sebagai draft. Untuk
                            sekaligus mempublikasikan dan melanjutkan ke mapping
                            import diperlukan permission{' '}
                            <strong>Publish form</strong>
                            {!canPublish ? ' (belum dimiliki)' : ''} dan{' '}
                            <strong>Import data</strong>
                            {!canImportData ? ' (belum dimiliki)' : ''}. Jika
                            form sudah dipublikasikan manual, unggah ulang file
                            di menu <strong>Import Data</strong> untuk mengimpor
                            datanya.
                        </AlertDescription>
                    </Alert>
                )}

                <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between md:p-5">
                    <div className="space-y-1 text-sm">
                        <p className="font-medium text-foreground">
                            {includedCount === 0
                                ? 'Pilih minimal satu field untuk dibuat.'
                                : `${includedCount} field akan dibuat.`}
                        </p>
                        {canPublishImport ? (
                            <p className="text-xs text-muted-foreground">
                                Publish &amp; lanjut import akan membuka halaman
                                mapping dengan kolom sudah terpetakan; import
                                dijalankan setelah Anda menekan Mulai Import.
                            </p>
                        ) : (
                            <p className="text-xs text-muted-foreground">
                                Form akan dibuat sebagai draft dan diarahkan ke
                                builder.
                            </p>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button asChild variant="outline">
                            <Link href="/admin/forms">Batal</Link>
                        </Button>
                        <Button
                            type="button"
                            variant={canPublishImport ? 'outline' : 'default'}
                            onClick={() => submitWithAction('draft')}
                            disabled={actionsDisabled}
                        >
                            {submitForm.processing &&
                            pendingAction === 'draft' ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Save aria-hidden="true" />
                            )}
                            {submitForm.processing && pendingAction === 'draft'
                                ? 'Menyimpan Draft…'
                                : 'Simpan sebagai Draft'}
                        </Button>
                        {canPublishImport && (
                            <Button
                                type="button"
                                onClick={() =>
                                    submitWithAction('publish_import')
                                }
                                disabled={actionsDisabled}
                            >
                                {submitForm.processing &&
                                pendingAction === 'publish_import' ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <Upload aria-hidden="true" />
                                )}
                                {submitForm.processing &&
                                pendingAction === 'publish_import'
                                    ? 'Menyimpan & Mempublikasikan…'
                                    : 'Simpan, Publish & Lanjut Import'}
                            </Button>
                        )}
                    </div>
                </div>
            </form>
        </>
    );
}

AdminFormImport.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
        {
            title: 'Buat Form dari Import',
            href: '/admin/forms/import',
        },
    ],
};
