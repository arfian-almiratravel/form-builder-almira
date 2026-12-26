import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    Clock,
    Info,
    Loader2,
    RefreshCw,
    SlidersHorizontal,
    Users,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { PageHeader } from '@/components/app/page-header';
import { ImportStatusBadge } from '@/components/submissions/import-status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { formatDateTime, formatFileSize, formatNumber } from '@/lib/format';
import {
    IMPORT_TARGET_IGNORE,
    sourceKindLabel,
    sourceModeLabel,
} from '@/lib/import-mapping';
import type { SubmissionImportsShowProps } from '@/types';

function kindBadgeVariant(kind: string): 'secondary' | 'outline' | 'default' {
    if (kind === 'metadata') {
        return 'secondary';
    }

    if (kind === 'pair') {
        return 'outline';
    }

    return 'outline';
}

function StatCard({
    label,
    value,
    tone = 'default',
}: {
    label: string;
    value: string;
    tone?: 'default' | 'success' | 'danger';
}) {
    return (
        <div className="rounded-lg border border-border bg-muted/20 p-4">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd
                className={
                    tone === 'success'
                        ? 'mt-1 text-2xl font-semibold text-success'
                        : tone === 'danger'
                          ? 'mt-1 text-2xl font-semibold text-destructive'
                          : 'mt-1 text-2xl font-semibold text-foreground'
                }
            >
                {value}
            </dd>
        </div>
    );
}

export default function SubmissionImportShow({
    import: importRecord,
    mappingRows,
    failedRows,
}: SubmissionImportsShowProps) {
    const { auth } = usePage().props;
    const canViewSubmissions = auth.can.viewSubmissions === true;
    const [refreshing, setRefreshing] = useState(false);

    const isActive =
        importRecord.status === 'queued' ||
        importRecord.status === 'processing';
    const isUploaded = importRecord.status === 'uploaded';

    useEffect(() => {
        if (!isActive) {
            return;
        }

        const timer = window.setInterval(() => {
            router.reload({
                only: ['import', 'failedRows'],
            });
        }, 2000);

        return () => window.clearInterval(timer);
    }, [isActive]);

    const total = importRecord.total_rows;
    const processed = importRecord.processed_rows;
    const percent =
        total > 0
            ? Math.max(0, Math.min(100, (processed / total) * 100))
            : importRecord.status === 'completed' ||
                importRecord.status === 'completed_with_errors'
              ? 100
              : 0;
    const maxProcessed = Math.max(total, processed);
    const failedTotal = failedRows.meta.total;
    const errorMeta = failedRows.meta;
    const errorLinks = failedRows.links;

    const refreshNow = (): void => {
        if (refreshing) {
            return;
        }

        setRefreshing(true);
        router.reload({
            only: ['import', 'failedRows'],
            onFinish: () => setRefreshing(false),
        });
    };

    const goToErrorsPage = (url: string): void => {
        router.get(url, {}, { preserveScroll: true, preserveState: true });
    };

    return (
        <>
            <Head title="Detail Import" />
            <div className="space-y-6 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href="/submissions/import">
                            <ArrowLeft aria-hidden="true" />
                            Kembali ke Import Data
                        </Link>
                    </Button>
                </div>

                <PageHeader
                    title="Detail Import"
                    description={
                        <>
                            {importRecord.original_name} →{' '}
                            {importRecord.form.name}
                            {importRecord.form_version &&
                                ` (v${importRecord.form_version.version_no} · revisi ${importRecord.form_version.revision_no})`}
                        </>
                    }
                    actions={
                        <>
                            {isUploaded && (
                                <Button asChild>
                                    <Link
                                        href={`/submissions/import/${importRecord.id}/mapping`}
                                    >
                                        <SlidersHorizontal aria-hidden="true" />
                                        Petakan Kolom
                                    </Link>
                                </Button>
                            )}
                            {canViewSubmissions && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={`/submissions?form_id=${importRecord.form.id}`}
                                    >
                                        <Users aria-hidden="true" />
                                        Lihat Submission
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                <section
                    aria-labelledby="import-summary-heading"
                    className="space-y-5 rounded-xl border border-border bg-card p-4 shadow-xs md:p-6"
                >
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div className="space-y-1">
                            <h2
                                id="import-summary-heading"
                                className="text-base font-semibold text-foreground"
                            >
                                Ringkasan Import
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {sourceModeLabel(importRecord.source_mode)}
                                {mappingRows.length > 0
                                    ? ` · ${formatNumber(mappingRows.length)} kolom sumber`
                                    : ''}
                            </p>
                        </div>
                        <ImportStatusBadge status={importRecord.status} />
                    </div>

                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="min-w-0 space-y-1">
                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                Form Tujuan
                            </dt>
                            <dd className="text-sm font-medium break-words text-foreground">
                                {importRecord.form.name}
                            </dd>
                            <dd className="text-xs text-muted-foreground">
                                {importRecord.form_version
                                    ? `v${importRecord.form_version.version_no} · revisi ${importRecord.form_version.revision_no}`
                                    : 'Versi tidak tersedia'}
                            </dd>
                        </div>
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
                                Diunggah
                            </dt>
                            <dd className="text-sm font-medium text-foreground">
                                {formatDateTime(importRecord.created_at)}
                            </dd>
                            <dd className="text-xs text-muted-foreground">
                                {importRecord.created_by
                                    ? `oleh ${importRecord.created_by.name}`
                                    : 'Pengguna dihapus'}
                            </dd>
                        </div>
                        <div className="min-w-0 space-y-1">
                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                Waktu Proses
                            </dt>
                            <dd className="text-sm text-foreground">
                                Mulai:{' '}
                                <span className="font-medium">
                                    {formatDateTime(importRecord.started_at)}
                                </span>
                            </dd>
                            <dd className="text-xs text-muted-foreground">
                                Selesai:{' '}
                                {formatDateTime(importRecord.finished_at)}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section
                    aria-labelledby="import-progress-heading"
                    className="space-y-5 rounded-xl border border-border bg-card p-4 shadow-xs md:p-6"
                >
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div className="space-y-1">
                            <h2
                                id="import-progress-heading"
                                className="text-base font-semibold text-foreground"
                            >
                                Progres & Hasil
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {formatNumber(processed)} dari{' '}
                                {formatNumber(maxProcessed)} baris diproses (
                                {Math.round(percent)}%)
                            </p>
                        </div>
                        {isActive && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={refreshNow}
                                disabled={refreshing}
                            >
                                {refreshing ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <RefreshCw aria-hidden="true" />
                                )}
                                Muat Ulang Progres
                            </Button>
                        )}
                    </div>

                    <Progress value={percent} label="Progres proses import" />

                    {isUploaded && (
                        <Alert>
                            <Info aria-hidden="true" />
                            <AlertTitle>Menunggu mapping kolom</AlertTitle>
                            <AlertDescription className="space-y-2">
                                <p>
                                    File sudah diunggah dan dianalisis, tetapi
                                    import belum dijadwalkan. Buka halaman
                                    mapping untuk memeriksa pemetaan kolom lalu
                                    mulai import.
                                </p>
                                <Button asChild size="sm">
                                    <Link
                                        href={`/submissions/import/${importRecord.id}/mapping`}
                                    >
                                        <SlidersHorizontal aria-hidden="true" />
                                        Petakan Kolom
                                    </Link>
                                </Button>
                            </AlertDescription>
                        </Alert>
                    )}

                    {isActive && (
                        <Alert>
                            {importRecord.status === 'queued' ? (
                                <Clock aria-hidden="true" />
                            ) : (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            <AlertTitle>
                                {importRecord.status === 'queued'
                                    ? 'Import dijadwalkan di antrean'
                                    : 'Import sedang diproses'}
                            </AlertTitle>
                            <AlertDescription>
                                <p>
                                    Proses berjalan di latar belakang dan
                                    halaman ini memperbarui progres otomatis
                                    setiap 2 detik. Anda boleh berpindah halaman
                                    lain; import tetap berjalan.
                                </p>
                            </AlertDescription>
                        </Alert>
                    )}

                    {importRecord.status === 'completed' && (
                        <Alert>
                            <CheckCircle2
                                className="text-success"
                                aria-hidden="true"
                            />
                            <AlertTitle>Import selesai</AlertTitle>
                            <AlertDescription>
                                <p>
                                    {formatNumber(importRecord.imported_rows)}{' '}
                                    baris berhasil diimpor
                                    {importRecord.skipped_rows > 0
                                        ? ` dan ${formatNumber(importRecord.skipped_rows)} baris duplikat dilewati`
                                        : ''}
                                    . Tidak ada baris gagal.
                                </p>
                            </AlertDescription>
                        </Alert>
                    )}

                    {importRecord.status === 'completed_with_errors' && (
                        <Alert className="border-brand-accent/60 bg-brand-accent/5">
                            <AlertTriangle
                                className="text-brand-accent"
                                aria-hidden="true"
                            />
                            <AlertTitle>
                                Import selesai dengan beberapa baris gagal
                            </AlertTitle>
                            <AlertDescription>
                                <p>
                                    {formatNumber(importRecord.imported_rows)}{' '}
                                    baris berhasil diimpor,{' '}
                                    {formatNumber(importRecord.skipped_rows)}{' '}
                                    baris duplikat dilewati, dan{' '}
                                    <strong className="text-foreground">
                                        {formatNumber(importRecord.failed_rows)}{' '}
                                        baris gagal
                                    </strong>
                                    . Baris lain tetap diproses; lihat daftar
                                    baris gagal di bawah untuk rincian.
                                </p>
                            </AlertDescription>
                        </Alert>
                    )}

                    {importRecord.status === 'failed' && (
                        <Alert variant="destructive">
                            <AlertCircle aria-hidden="true" />
                            <AlertTitle>Import gagal</AlertTitle>
                            <AlertDescription>
                                <p>
                                    {importRecord.error_message ??
                                        'Proses import gagal diproses. Unggah ulang file untuk mencoba lagi.'}
                                </p>
                                {importRecord.imported_rows > 0 && (
                                    <p>
                                        {formatNumber(
                                            importRecord.imported_rows,
                                        )}{' '}
                                        baris yang sempat diproses sebelum
                                        kegagalan tetap tersimpan dan tidak
                                        diulang saat file yang sama diimpor
                                        kembali.
                                    </p>
                                )}
                            </AlertDescription>
                        </Alert>
                    )}

                    <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <StatCard
                            label="Berhasil diimpor"
                            value={formatNumber(importRecord.imported_rows)}
                            tone="success"
                        />
                        <StatCard
                            label="Duplikat dilewati"
                            value={formatNumber(importRecord.skipped_rows)}
                        />
                        <StatCard
                            label="Baris gagal"
                            value={formatNumber(importRecord.failed_rows)}
                            tone={
                                importRecord.failed_rows > 0
                                    ? 'danger'
                                    : 'default'
                            }
                        />
                        <StatCard
                            label="Total baris"
                            value={formatNumber(importRecord.total_rows)}
                        />
                    </dl>
                </section>

                <section
                    aria-labelledby="import-mapping-result-heading"
                    className="rounded-xl border border-border bg-card shadow-xs"
                >
                    <div className="flex flex-col gap-2 border-b border-border p-4 sm:flex-row sm:items-start sm:justify-between md:p-5">
                        <div className="space-y-1">
                            <h2
                                id="import-mapping-result-heading"
                                className="text-base font-semibold text-foreground"
                            >
                                Mapping Kolom Tersimpan
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Pemetaan yang dipakai saat import dijalankan.
                            </p>
                        </div>
                        {mappingRows.length === 0 && isUploaded && (
                            <Button asChild size="sm">
                                <Link
                                    href={`/submissions/import/${importRecord.id}/mapping`}
                                >
                                    <SlidersHorizontal aria-hidden="true" />
                                    Petakan Kolom
                                </Link>
                            </Button>
                        )}
                    </div>

                    {mappingRows.length === 0 ? (
                        <p className="px-4 py-8 text-center text-sm text-muted-foreground md:px-5">
                            Belum ada mapping kolom yang disimpan.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {mappingRows.map((row) => {
                                const ignored =
                                    row.target === IMPORT_TARGET_IGNORE;

                                return (
                                    <li
                                        key={row.source_key}
                                        className="grid gap-2 p-4 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] sm:items-center sm:gap-4 md:px-5"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <p className="text-sm font-medium break-words text-foreground">
                                                {row.source_label}
                                            </p>
                                            <Badge
                                                variant={kindBadgeVariant(
                                                    row.source_kind,
                                                )}
                                            >
                                                {sourceKindLabel(
                                                    row.source_kind,
                                                )}
                                            </Badge>
                                        </div>
                                        <ArrowRight
                                            className="hidden size-4 text-muted-foreground sm:block"
                                            aria-hidden="true"
                                        />
                                        <div className="min-w-0 space-y-0.5">
                                            <p className="text-xs text-muted-foreground sm:hidden">
                                                Target
                                            </p>
                                            <p
                                                className={
                                                    ignored
                                                        ? 'text-sm break-words text-muted-foreground'
                                                        : 'text-sm font-medium break-words text-foreground'
                                                }
                                            >
                                                {row.target_label}
                                            </p>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </section>

                {failedTotal > 0 && (
                    <section
                        aria-labelledby="import-failed-heading"
                        className="rounded-xl border border-border bg-card shadow-xs"
                    >
                        <div className="space-y-1 border-b border-border p-4 md:p-5">
                            <h2
                                id="import-failed-heading"
                                className="text-base font-semibold text-foreground"
                            >
                                Baris Gagal ({formatNumber(failedTotal)})
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Baris berikut tidak diimpor karena nilainya
                                tidak dapat dinormalisasi atau disimpan. Tidak
                                ada data mentah sensitif yang ditampilkan di
                                laporan.
                            </p>
                        </div>

                        <ul className="divide-y divide-border">
                            {failedRows.data.map((row) => (
                                <li
                                    key={row.id}
                                    className="space-y-2 p-4 md:px-5"
                                >
                                    <div className="flex items-center gap-2">
                                        <Badge variant="destructive">
                                            Baris {row.row_number}
                                        </Badge>
                                    </div>
                                    <ul className="space-y-1 text-sm">
                                        {row.errors.map((error, index) => (
                                            <li
                                                key={`${row.id}-${index}`}
                                                className="flex flex-wrap gap-x-1.5 break-words"
                                            >
                                                <span className="font-medium text-foreground">
                                                    {error.field}:
                                                </span>
                                                <span className="text-muted-foreground">
                                                    {error.message}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </li>
                            ))}
                        </ul>

                        {errorMeta.last_page > 1 && (
                            <div className="flex flex-col gap-3 border-t border-border p-4 sm:flex-row sm:items-center sm:justify-between md:px-5">
                                <p className="text-sm text-muted-foreground">
                                    Halaman {errorMeta.current_page} dari{' '}
                                    {Math.max(1, errorMeta.last_page)} ·{' '}
                                    {formatNumber(errorMeta.total)} baris gagal
                                </p>
                                <nav
                                    aria-label="Navigasi halaman baris gagal"
                                    className="flex items-center gap-2"
                                >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={!errorLinks.prev}
                                        onClick={() => {
                                            if (errorLinks.prev) {
                                                goToErrorsPage(errorLinks.prev);
                                            }
                                        }}
                                    >
                                        <ArrowLeft aria-hidden="true" />
                                        Sebelumnya
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={!errorLinks.next}
                                        onClick={() => {
                                            if (errorLinks.next) {
                                                goToErrorsPage(errorLinks.next);
                                            }
                                        }}
                                    >
                                        Berikutnya
                                        <ArrowRight aria-hidden="true" />
                                    </Button>
                                </nav>
                            </div>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

SubmissionImportShow.layout = {
    breadcrumbs: [
        {
            title: 'Import Data',
            href: '/submissions/import',
        },
        {
            title: 'Detail Import',
            href: '/submissions/import',
        },
    ],
};
