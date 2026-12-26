import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    ArrowRight,
    FileSpreadsheet,
    Info,
    Loader2,
    Play,
} from 'lucide-react';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    fieldTypeLabel,
    IMPORT_TARGET_IGNORE,
    IMPORT_TARGET_OLD_ID,
    IMPORT_TARGET_SUBMITTED_AT,
    sourceKindLabel,
    sourceModeLabel,
} from '@/lib/import-mapping';
import { formatFileSize, formatNumber } from '@/lib/format';
import type {
    SubmissionImportMappingProps,
    SubmissionImportSourceColumn,
    SubmissionImportTargetField,
} from '@/types';

const SELECT_CLASS =
    'flex h-10 w-full rounded-md border border-input bg-card px-3 py-1 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-60 md:h-9 aria-invalid:border-destructive';

const SPECIAL_TARGETS = new Set([
    IMPORT_TARGET_IGNORE,
    IMPORT_TARGET_OLD_ID,
    IMPORT_TARGET_SUBMITTED_AT,
]);

function kindBadgeVariant(kind: string): 'secondary' | 'outline' | 'default' {
    if (kind === 'metadata') {
        return 'secondary';
    }

    if (kind === 'pair') {
        return 'outline';
    }

    return 'outline';
}

export default function SubmissionImportMapping({
    import: importRecord,
    targetVersion,
    sourceKeys,
    targetFields,
    mapping: initialMapping,
    previewRows,
}: SubmissionImportMappingProps) {
    const mappingForm = useForm<{ mapping: Record<string, string> }>({
        mapping: initialMapping,
    });

    const currentMapping = mappingForm.data.mapping;
    const targetFieldIds = new Set(targetFields.map((field) => field.id));
    const mappedFieldCount = Object.values(currentMapping).filter((target) =>
        targetFieldIds.has(target),
    ).length;
    const ignoredCount = sourceKeys.filter(
        (source) =>
            (currentMapping[source.key] ?? IMPORT_TARGET_IGNORE) ===
            IMPORT_TARGET_IGNORE,
    ).length;
    const mappingErrors = Array.from(
        new Set(
            Object.entries(
                mappingForm.errors as Record<string, string | undefined>,
            )
                .filter(
                    ([key, message]) =>
                        message !== undefined &&
                        (key === 'mapping' || key.startsWith('mapping.')),
                )
                .map(([, message]) => message as string),
        ),
    );

    const updateMapping = (sourceKey: string, target: string): void => {
        const next = { ...currentMapping };

        if (target !== IMPORT_TARGET_IGNORE) {
            for (const key of Object.keys(next)) {
                if (key !== sourceKey && next[key] === target) {
                    next[key] = IMPORT_TARGET_IGNORE;
                }
            }
        }

        next[sourceKey] = target;
        mappingForm.setData('mapping', next);
        mappingForm.clearErrors('mapping');
    };

    const handleSubmit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (mappingForm.processing || mappedFieldCount === 0) {
            return;
        }

        mappingForm.post(`/submissions/import/${importRecord.id}/mapping`, {
            preserveScroll: true,
        });
    };

    const sampleForSource = (source: SubmissionImportSourceColumn): string => {
        for (const row of previewRows) {
            const value = row.values[source.key] ?? '';

            if (value.trim() !== '') {
                return value;
            }
        }

        return '';
    };

    const helperForTarget = (
        target: string,
        field: SubmissionImportTargetField | undefined,
    ): string => {
        if (target === IMPORT_TARGET_OLD_ID) {
            return 'Dipakai sebagai kunci duplikat saat import diulang.';
        }

        if (target === IMPORT_TARGET_SUBMITTED_AT) {
            return 'Tanggal/waktu dikonversi dari Asia/Jakarta ke UTC. Jika kosong, memakai waktu import.';
        }

        if (field) {
            return `Tipe ${fieldTypeLabel(field.type)} · nilai dinormalisasi sesuai tipe field.`;
        }

        return 'Kolom ini tidak akan diimpor.';
    };

    return (
        <>
            <Head title="Mapping Kolom Import" />
            <form
                id="import-mapping-form"
                onSubmit={handleSubmit}
                className="space-y-6 p-4 md:p-6"
                noValidate
            >
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href="/submissions/import">
                            <ArrowLeft aria-hidden="true" />
                            Kembali ke Import Data
                        </Link>
                    </Button>
                </div>

                <PageHeader
                    title="Mapping Kolom Import"
                    description={
                        <>
                            Petakan kolom sumber dari{' '}
                            <span className="font-medium text-foreground">
                                {importRecord.original_name}
                            </span>{' '}
                            ke field form{' '}
                            <span className="font-medium text-foreground">
                                {importRecord.form.name}
                            </span>{' '}
                            (v{targetVersion.version_no} · revisi{' '}
                            {targetVersion.revision_no}).
                        </>
                    }
                    actions={
                        <Button
                            type="submit"
                            disabled={
                                mappingForm.processing || mappedFieldCount === 0
                            }
                        >
                            {mappingForm.processing ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Play aria-hidden="true" />
                            )}
                            {mappingForm.processing
                                ? 'Menjadwalkan Import…'
                                : 'Mulai Import'}
                        </Button>
                    }
                />

                <dl className="grid gap-4 rounded-xl border border-border bg-card p-4 shadow-xs sm:grid-cols-2 md:p-5 lg:grid-cols-4">
                    <div className="min-w-0 space-y-1">
                        <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            File Sumber
                        </dt>
                        <dd className="text-sm font-medium break-words text-foreground">
                            {importRecord.original_name}
                        </dd>
                        <dd className="text-xs text-muted-foreground">
                            {formatFileSize(importRecord.file_size)} ·{' '}
                            {importRecord.file_extension.toUpperCase()}
                        </dd>
                    </div>
                    <div className="min-w-0 space-y-1">
                        <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Form Tujuan
                        </dt>
                        <dd className="text-sm font-medium break-words text-foreground">
                            {importRecord.form.name}
                        </dd>
                        <dd className="text-xs text-muted-foreground">
                            v{targetVersion.version_no} · revisi{' '}
                            {targetVersion.revision_no} (published)
                        </dd>
                    </div>
                    <div className="min-w-0 space-y-1">
                        <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Format Terdeteksi
                        </dt>
                        <dd className="text-sm font-medium text-foreground">
                            {sourceModeLabel(importRecord.source_mode)}
                        </dd>
                        <dd className="text-xs text-muted-foreground">
                            {sourceKeys.length} kolom sumber ditemukan
                        </dd>
                    </div>
                    <div className="min-w-0 space-y-1">
                        <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Jumlah Baris Data
                        </dt>
                        <dd className="text-sm font-medium text-foreground">
                            {formatNumber(importRecord.total_rows)} baris
                        </dd>
                        <dd className="text-xs text-muted-foreground">
                            Diproses lewat queue setelah mapping disimpan
                        </dd>
                    </div>
                </dl>

                <Alert>
                    <Info aria-hidden="true" />
                    <AlertTitle>Petunjuk mapping</AlertTitle>
                    <AlertDescription className="space-y-1">
                        <p>
                            Saran mapping dibuat otomatis berdasarkan kemiripan
                            label; periksa dan ubah manual bila perlu. Satu
                            field tujuan hanya dapat menerima satu kolom sumber.
                        </p>
                        <p>
                            Kolom <strong>Status</strong>, <strong>URL</strong>,{' '}
                            <strong>CS - Nama</strong>, dan{' '}
                            <strong>CS - Telepon</strong> disarankan dilewati.
                            Field bertipe upload file tidak tersedia sebagai
                            target karena attachment lama tidak diunduh. Pilih{' '}
                            <strong>Tanggal Submit Lama</strong> untuk kolom
                            waktu submit lama, dan{' '}
                            <strong>ID Submission Lama</strong> bila file
                            memiliki ID submission dari form builder lama.
                        </p>
                    </AlertDescription>
                </Alert>

                {mappingErrors.length > 0 && (
                    <Alert variant="destructive" role="alert">
                        <AlertCircle aria-hidden="true" />
                        <AlertTitle>Mapping belum valid</AlertTitle>
                        <AlertDescription>
                            <ul className="space-y-1">
                                {mappingErrors.map((message) => (
                                    <li key={message}>{message}</li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}

                <section
                    aria-labelledby="mapping-list-heading"
                    className="rounded-xl border border-border bg-card shadow-xs"
                >
                    <div className="flex flex-col gap-2 border-b border-border p-4 sm:flex-row sm:items-start sm:justify-between md:p-5">
                        <div className="space-y-1">
                            <h2
                                id="mapping-list-heading"
                                className="text-base font-semibold text-foreground"
                            >
                                Pemetaan Kolom
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {mappedFieldCount} kolom dipetakan ke field ·{' '}
                                {ignoredCount} kolom dilewati
                            </p>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Pratinjau nilai diambil dari baris pertama yang
                            terisi.
                        </p>
                    </div>

                    <div className="hidden border-b border-border bg-muted/40 px-4 py-2 text-xs font-medium tracking-wide text-muted-foreground uppercase md:grid md:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)_minmax(0,1.15fr)] md:gap-4 md:px-5">
                        <span>Kolom Sumber</span>
                        <span>Contoh Nilai</span>
                        <span>Target Field Form</span>
                    </div>

                    <ul className="divide-y divide-border">
                        {sourceKeys.map((source, index) => {
                            const target =
                                currentMapping[source.key] ??
                                IMPORT_TARGET_IGNORE;
                            const isKnownTarget =
                                SPECIAL_TARGETS.has(target) ||
                                targetFieldIds.has(target);
                            const selectedField = targetFields.find(
                                (field) => field.id === target,
                            );
                            const sample = sampleForSource(source);
                            const selectId = `mapping-target-${index}`;

                            return (
                                <li
                                    key={source.key}
                                    className="grid gap-3 p-4 md:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)_minmax(0,1.15fr)] md:items-start md:gap-4 md:p-5"
                                >
                                    <div className="min-w-0 space-y-1.5">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="text-sm font-medium break-words text-foreground">
                                                {source.label}
                                            </p>
                                            <Badge
                                                variant={kindBadgeVariant(
                                                    source.kind,
                                                )}
                                            >
                                                {sourceKindLabel(source.kind)}
                                            </Badge>
                                        </div>
                                        {source.kind === 'pair' && (
                                            <p className="text-xs text-muted-foreground">
                                                Label diambil dari pasangan
                                                Nama–Nilai pada baris data.
                                            </p>
                                        )}
                                    </div>

                                    <div className="min-w-0">
                                        <p className="text-xs text-muted-foreground md:hidden">
                                            Contoh nilai
                                        </p>
                                        {sample ? (
                                            <p
                                                className="line-clamp-2 text-sm break-words whitespace-pre-line text-muted-foreground"
                                                title={sample}
                                            >
                                                {sample}
                                            </p>
                                        ) : (
                                            <p className="text-sm text-muted-foreground">
                                                —
                                            </p>
                                        )}
                                    </div>

                                    <div className="min-w-0 space-y-1.5">
                                        <label
                                            htmlFor={selectId}
                                            className="sr-only"
                                        >
                                            Target field untuk {source.label}
                                        </label>
                                        <select
                                            id={selectId}
                                            value={target}
                                            onChange={(event) =>
                                                updateMapping(
                                                    source.key,
                                                    event.target.value,
                                                )
                                            }
                                            disabled={mappingForm.processing}
                                            className={SELECT_CLASS}
                                        >
                                            <option
                                                value={IMPORT_TARGET_IGNORE}
                                            >
                                                — Lewati kolom —
                                            </option>
                                            {!isKnownTarget && (
                                                <option value={target}>
                                                    {target} (tidak tersedia)
                                                </option>
                                            )}
                                            <optgroup label="Kolom khusus">
                                                <option
                                                    value={IMPORT_TARGET_OLD_ID}
                                                >
                                                    ID Submission Lama
                                                </option>
                                                <option
                                                    value={
                                                        IMPORT_TARGET_SUBMITTED_AT
                                                    }
                                                >
                                                    Tanggal Submit Lama
                                                </option>
                                            </optgroup>
                                            <optgroup label="Field form">
                                                {targetFields.map((field) => (
                                                    <option
                                                        key={field.id}
                                                        value={field.id}
                                                    >
                                                        {field.label} ·{' '}
                                                        {fieldTypeLabel(
                                                            field.type,
                                                        )}
                                                    </option>
                                                ))}
                                            </optgroup>
                                        </select>
                                        <p className="text-xs text-muted-foreground">
                                            {helperForTarget(
                                                target,
                                                selectedField,
                                            )}
                                        </p>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </section>

                {sourceKeys.length > 0 && previewRows.length > 0 && (
                    <section
                        aria-labelledby="preview-heading"
                        className="rounded-xl border border-border bg-card shadow-xs"
                    >
                        <div className="space-y-1 border-b border-border p-4 md:p-5">
                            <h2
                                id="preview-heading"
                                className="flex items-center gap-2 text-base font-semibold text-foreground"
                            >
                                <FileSpreadsheet
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                Pratinjau Data
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {Math.min(5, previewRows.length)} baris pertama
                                dari {importRecord.total_rows} baris data. Geser
                                tabel ke samping untuk melihat semua kolom.
                            </p>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-max border-collapse text-left text-xs">
                                <caption className="sr-only">
                                    Pratinjau baris data file import
                                </caption>
                                <thead className="bg-muted/50 text-muted-foreground">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-3 py-2 font-medium whitespace-nowrap"
                                        >
                                            Baris
                                        </th>
                                        {sourceKeys.map((source) => (
                                            <th
                                                key={source.key}
                                                scope="col"
                                                className="max-w-[220px] px-3 py-2 align-bottom font-medium"
                                                title={source.label}
                                            >
                                                <span className="line-clamp-2 whitespace-normal">
                                                    {source.label}
                                                </span>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {previewRows.map((row) => (
                                        <tr key={row.row_number}>
                                            <td className="px-3 py-2 align-top whitespace-nowrap text-muted-foreground">
                                                {row.row_number}
                                            </td>
                                            {sourceKeys.map((source) => {
                                                const value =
                                                    row.values[source.key] ??
                                                    '';

                                                return (
                                                    <td
                                                        key={source.key}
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
                    </section>
                )}

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button asChild variant="outline">
                        <Link href="/submissions/import">
                            <ArrowLeft aria-hidden="true" />
                            Batal
                        </Link>
                    </Button>
                    <div className="flex flex-wrap items-center gap-3">
                        {mappedFieldCount === 0 && (
                            <p className="text-sm text-destructive">
                                Petakan minimal satu kolom ke field form.
                            </p>
                        )}
                        <Button
                            type="submit"
                            disabled={
                                mappingForm.processing || mappedFieldCount === 0
                            }
                        >
                            {mappingForm.processing ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Play aria-hidden="true" />
                            )}
                            {mappingForm.processing
                                ? 'Menjadwalkan Import…'
                                : 'Mulai Import'}
                            {!mappingForm.processing && (
                                <ArrowRight aria-hidden="true" />
                            )}
                        </Button>
                    </div>
                </div>
            </form>
        </>
    );
}

SubmissionImportMapping.layout = {
    breadcrumbs: [
        {
            title: 'Import Data',
            href: '/submissions/import',
        },
        {
            title: 'Mapping Kolom',
            href: '/submissions/import',
        },
    ],
};
