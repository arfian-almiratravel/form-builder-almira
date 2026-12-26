import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    FileText,
    Info,
    Loader2,
    Upload,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import { PageHeader } from '@/components/app/page-header';
import { ImportStatusBadge } from '@/components/submissions/import-status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime, formatFileSize, formatNumber } from '@/lib/format';
import { sourceModeLabel } from '@/lib/import-mapping';
import type { SubmissionImportRow, SubmissionImportsIndexProps } from '@/types';

const SELECT_CLASS =
    'flex h-10 w-full rounded-md border border-input bg-card px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-60 md:h-9 aria-invalid:border-destructive';

export default function SubmissionImportsIndex({
    formOptions,
    imports,
}: SubmissionImportsIndexProps) {
    const { auth } = usePage().props;
    const canViewSubmissions = auth.can.viewSubmissions === true;
    const [fileInputKey, setFileInputKey] = useState(0);
    const uploadForm = useForm<{
        form_id: string;
        file: File | null;
    }>({
        form_id: '',
        file: null,
    });

    const formIdError = (
        uploadForm.errors as Record<string, string | undefined>
    ).form_id;
    const fileError = (uploadForm.errors as Record<string, string | undefined>)
        .file;
    const noPublishedForms = formOptions.length === 0;

    const handleUpload = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (uploadForm.processing) {
            return;
        }

        uploadForm.post('/submissions/import', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                uploadForm.reset();
                setFileInputKey((value) => value + 1);
            },
        });
    };

    const rows = useMemo(() => imports.data ?? [], [imports.data]);
    const meta = imports.meta;
    const links = imports.links;

    const columns = useMemo<DataTableColumn<SubmissionImportRow>[]>(
        () => [
            {
                key: 'file',
                header: 'File',
                render: (row) => (
                    <div className="min-w-0 space-y-0.5">
                        <p className="font-medium break-all text-foreground">
                            {row.original_name}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {formatFileSize(row.file_size)} ·{' '}
                            {row.file_extension.toUpperCase()}
                        </p>
                    </div>
                ),
            },
            {
                key: 'form',
                header: 'Form Tujuan',
                render: (row) => (
                    <div className="min-w-0 space-y-1">
                        <p className="font-medium break-words text-foreground">
                            {row.form.name}
                        </p>
                        {row.form_version && (
                            <Badge variant="outline">
                                v{row.form_version.version_no} · revisi{' '}
                                {row.form_version.revision_no}
                            </Badge>
                        )}
                    </div>
                ),
            },
            {
                key: 'source_mode',
                header: 'Format Sumber',
                render: (row) => (
                    <span className="text-sm text-muted-foreground">
                        {sourceModeLabel(row.source_mode)}
                    </span>
                ),
            },
            {
                key: 'status',
                header: 'Status',
                render: (row) => <ImportStatusBadge status={row.status} />,
            },
            {
                key: 'summary',
                header: 'Ringkasan Baris',
                render: (row) => (
                    <div className="space-y-1 text-xs text-muted-foreground">
                        <p className="font-medium text-foreground">
                            {formatNumber(row.processed_rows)} /{' '}
                            {formatNumber(row.total_rows)} baris diproses
                        </p>
                        <p className="flex flex-wrap gap-x-2 gap-y-0.5 whitespace-nowrap">
                            <span className="text-success">
                                {formatNumber(row.imported_rows)} berhasil
                            </span>
                            <span>
                                {formatNumber(row.skipped_rows)} dilewati
                            </span>
                            <span
                                className={
                                    row.failed_rows > 0
                                        ? 'text-destructive'
                                        : undefined
                                }
                            >
                                {formatNumber(row.failed_rows)} gagal
                            </span>
                        </p>
                    </div>
                ),
            },
            {
                key: 'created_at',
                header: 'Diunggah',
                render: (row) => (
                    <div className="space-y-0.5 text-sm">
                        <p className="whitespace-nowrap text-foreground">
                            {formatDateTime(row.created_at)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {row.created_by
                                ? `oleh ${row.created_by.name}`
                                : 'Pengguna dihapus'}
                        </p>
                    </div>
                ),
            },
            {
                key: 'action',
                header: 'Aksi',
                render: (row) => {
                    const mapping = row.status === 'uploaded';

                    return (
                        <Button
                            asChild
                            size="sm"
                            variant={mapping ? 'default' : 'outline'}
                        >
                            <Link
                                href={
                                    mapping
                                        ? `/submissions/import/${row.id}/mapping`
                                        : `/submissions/import/${row.id}`
                                }
                            >
                                {mapping ? 'Petakan Kolom' : 'Lihat Detail'}
                            </Link>
                        </Button>
                    );
                },
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Import Data" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Import Data"
                    description="Impor submission historis dari file ekspor form builder lama ke form published yang sudah ada."
                    actions={
                        canViewSubmissions ? (
                            <Button asChild variant="outline">
                                <Link href="/submissions">
                                    <FileText aria-hidden="true" />
                                    Semua Submission
                                </Link>
                            </Button>
                        ) : undefined
                    }
                />

                <Alert>
                    <Info aria-hidden="true" />
                    <AlertTitle>Ketentuan import data lama</AlertTitle>
                    <AlertDescription className="space-y-1">
                        <p>
                            Data disimpan sebagai submission berstatus{' '}
                            <strong>Sudah Dicatat</strong> atas nama{' '}
                            <strong>Publik</strong> pada versi published form
                            saat import dimulai. Info Pengiriman dikosongkan dan
                            attachment lama tidak diunduh.
                        </p>
                        <p>
                            Validasi historis bersifat longgar: aturan wajib,
                            min/max, dan conditional logic form saat ini tidak
                            dipaksakan, tetapi nilai tetap dinormalisasi sesuai
                            tipe field. Baris yang tidak dapat dinormalisasi
                            dilaporkan gagal tanpa membatalkan baris lain.
                        </p>
                        <p>
                            Duplikat dicegah memakai ID submission lama bila
                            dipetakan, atau hash baris (Waktu + pasangan
                            label/nilai) bila tidak ada ID.
                        </p>
                    </AlertDescription>
                </Alert>

                <section
                    aria-labelledby="import-upload-heading"
                    className="rounded-xl border border-border bg-card p-4 shadow-xs md:p-6"
                >
                    <div className="mb-5 space-y-1">
                        <h2
                            id="import-upload-heading"
                            className="text-base font-semibold text-foreground"
                        >
                            Unggah File Import
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Format CSV atau XLSX, maksimal 10 MB. Format kolom
                            standar maupun pasangan Nama–Nilai (termasuk
                            pasangan di luar header) dideteksi otomatis.
                        </p>
                    </div>

                    <form
                        onSubmit={handleUpload}
                        className="space-y-5"
                        noValidate
                    >
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="import-form-id">
                                    Form tujuan
                                </Label>
                                <select
                                    id="import-form-id"
                                    name="form_id"
                                    value={uploadForm.data.form_id}
                                    onChange={(event) => {
                                        uploadForm.setData(
                                            'form_id',
                                            event.target.value,
                                        );
                                        uploadForm.clearErrors('form_id');
                                    }}
                                    disabled={
                                        uploadForm.processing ||
                                        noPublishedForms
                                    }
                                    className={SELECT_CLASS}
                                    aria-invalid={
                                        formIdError ? true : undefined
                                    }
                                    aria-describedby={
                                        formIdError
                                            ? 'import-form-id-error'
                                            : 'import-form-id-hint'
                                    }
                                >
                                    <option value="">
                                        Pilih form published…
                                    </option>
                                    {formOptions.map((option) => (
                                        <option
                                            key={option.id}
                                            value={String(option.id)}
                                        >
                                            {option.name} (v
                                            {option.published_version_no} ·
                                            revisi{' '}
                                            {option.published_revision_no})
                                        </option>
                                    ))}
                                </select>
                                {formIdError ? (
                                    <p
                                        id="import-form-id-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {formIdError}
                                    </p>
                                ) : (
                                    <p
                                        id="import-form-id-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        {noPublishedForms
                                            ? 'Belum ada form published. Publikasikan form terlebih dahulu.'
                                            : 'Hanya form berstatus published yang dapat menjadi tujuan import.'}
                                    </p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="import-file">
                                    File CSV/XLSX
                                </Label>
                                <Input
                                    key={fileInputKey}
                                    id="import-file"
                                    name="file"
                                    type="file"
                                    accept=".csv,.txt,.xlsx,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                    onChange={(event) => {
                                        uploadForm.setData(
                                            'file',
                                            event.target.files?.[0] ?? null,
                                        );
                                        uploadForm.clearErrors('file');
                                    }}
                                    disabled={
                                        uploadForm.processing ||
                                        noPublishedForms
                                    }
                                    aria-invalid={fileError ? true : undefined}
                                    aria-describedby={
                                        fileError
                                            ? 'import-file-error'
                                            : 'import-file-hint'
                                    }
                                />
                                {fileError ? (
                                    <p
                                        id="import-file-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {fileError}
                                    </p>
                                ) : (
                                    <p
                                        id="import-file-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        CSV UTF-8 (pemisah koma, titik koma,
                                        atau tab) atau XLSX. File disimpan
                                        privat dan hanya dipakai untuk import
                                        ini.
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="submit"
                                disabled={
                                    uploadForm.processing || noPublishedForms
                                }
                            >
                                {uploadForm.processing ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <Upload aria-hidden="true" />
                                )}
                                {uploadForm.processing
                                    ? 'Mengunggah & Menganalisis…'
                                    : 'Unggah & Lanjutkan Mapping'}
                            </Button>
                            <p className="text-xs text-muted-foreground">
                                Setelah unggah, Anda dapat meninjau kolom dan
                                mengubah mapping sebelum import dijalankan.
                            </p>
                        </div>
                    </form>
                </section>

                <section
                    aria-labelledby="import-history-heading"
                    className="space-y-3"
                >
                    <div className="space-y-1">
                        <h2
                            id="import-history-heading"
                            className="text-base font-semibold text-foreground"
                        >
                            Riwayat Import
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Pantau status, ringkasan baris, dan buka kembali
                            laporan error tiap import.
                        </p>
                    </div>

                    <DataTable
                        columns={columns}
                        rows={rows}
                        getRowKey={(row) => row.id}
                        caption="Riwayat import data submission"
                        empty="Belum ada riwayat import. Unggah file CSV/XLSX untuk memulai."
                    />

                    {meta.total > 0 && (
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-sm text-muted-foreground">
                                Halaman {meta.current_page} dari{' '}
                                {Math.max(1, meta.last_page)} · {meta.total}{' '}
                                import
                            </p>
                            <nav
                                aria-label="Navigasi halaman riwayat import"
                                className="flex items-center gap-2"
                            >
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={!links.prev}
                                    onClick={() => {
                                        if (links.prev) {
                                            router.get(
                                                links.prev,
                                                {},
                                                { preserveScroll: true },
                                            );
                                        }
                                    }}
                                >
                                    <ChevronLeft aria-hidden="true" />
                                    Sebelumnya
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={!links.next}
                                    onClick={() => {
                                        if (links.next) {
                                            router.get(
                                                links.next,
                                                {},
                                                { preserveScroll: true },
                                            );
                                        }
                                    }}
                                >
                                    Berikutnya
                                    <ChevronRight aria-hidden="true" />
                                </Button>
                            </nav>
                        </div>
                    )}
                </section>

                {!canViewSubmissions && (
                    <Button asChild variant="ghost" size="sm">
                        <Link href="/forms">
                            <ArrowLeft aria-hidden="true" />
                            Kembali ke Daftar Form
                        </Link>
                    </Button>
                )}
            </div>
        </>
    );
}

SubmissionImportsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Import Data',
            href: '/submissions/import',
        },
    ],
};
