import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    CheckCircle2,
    ExternalLink,
    FileSpreadsheet,
    Info,
    Loader2,
    RefreshCw,
    Save,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import { formatDateTime } from '@/lib/format';
import { ApiError, apiJson, flattenApiErrors } from '@/lib/http';
import type {
    AdminFormGoogleSheetIntegration,
    AdminFormGoogleSheetProps,
} from '@/types';

type TestConnectionResponse = {
    data: {
        ok: boolean;
        spreadsheet_id: string;
        sheet_name: string;
        message: string;
    };
};

type ConfigFormData = {
    spreadsheet_id: string;
    sheet_name: string;
    is_active: boolean;
};

function syncStatusLabel(
    status: AdminFormGoogleSheetIntegration['sync_status'],
): string {
    switch (status) {
        case 'queued':
            return 'Menunggu antrean';
        case 'running':
            return 'Sedang berjalan';
        case 'completed':
            return 'Selesai';
        case 'failed':
            return 'Gagal';
        default:
            return 'Belum ada sinkronisasi';
    }
}

function syncStatusVariant(
    status: AdminFormGoogleSheetIntegration['sync_status'],
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'failed') {
        return 'destructive';
    }

    if (status === 'completed') {
        return 'default';
    }

    if (status === 'queued' || status === 'running') {
        return 'secondary';
    }

    return 'outline';
}

export default function AdminFormGoogleSheet({
    form: formSummary,
    integration: integrationProp,
    credentialsConfigured,
}: AdminFormGoogleSheetProps) {
    const integration = integrationProp ?? null;
    const [testing, setTesting] = useState(false);
    const [testError, setTestError] = useState<string | null>(null);
    const [testSuccess, setTestSuccess] = useState<string | null>(null);
    const [syncing, setSyncing] = useState(false);

    const configForm = useForm<ConfigFormData>({
        spreadsheet_id: integration?.spreadsheet_id ?? '',
        sheet_name: integration?.sheet_name ?? 'Submission',
        is_active: integration?.is_active ?? false,
    });

    useEffect(() => {
        if (!integration) {
            return;
        }

        if (
            integration.sync_status !== 'queued' &&
            integration.sync_status !== 'running'
        ) {
            return;
        }

        const timer = window.setInterval(() => {
            router.reload({ only: ['integration'] });
        }, 2000);

        return () => window.clearInterval(timer);
    }, [integration]);

    const submitConfig = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        setTestError(null);
        setTestSuccess(null);

        configForm.put(
            `/admin/forms/${formSummary.slug}/integrations/google-sheets`,
            {
                preserveScroll: true,
            },
        );
    };

    const handleTestConnection = async (): Promise<void> => {
        if (testing || configForm.processing) {
            return;
        }

        setTesting(true);
        setTestError(null);
        setTestSuccess(null);

        try {
            const response = await apiJson<TestConnectionResponse>(
                `/admin/forms/${formSummary.slug}/integrations/google-sheets/test`,
                'POST',
                {
                    spreadsheet_id: configForm.data.spreadsheet_id,
                    sheet_name: configForm.data.sheet_name,
                },
            );

            setTestSuccess(response.data.message);
            toast.success('Koneksi Google Sheets berhasil.');
        } catch (error) {
            const messages = flattenApiErrors(error);
            const message =
                messages[0] ??
                (error instanceof ApiError
                    ? error.message
                    : 'Gagal menguji koneksi Google Sheets.');
            setTestError(message);
            toast.error('Test koneksi gagal.');
        } finally {
            setTesting(false);
        }
    };

    const handleSyncAll = (): void => {
        if (syncing || !integration?.is_active) {
            return;
        }

        router.post(
            `/admin/forms/${formSummary.slug}/integrations/google-sheets/sync`,
            {},
            {
                preserveScroll: true,
                onStart: () => setSyncing(true),
                onFinish: () => setSyncing(false),
            },
        );
    };

    const isSyncing =
        integration?.sync_status === 'queued' ||
        integration?.sync_status === 'running';
    const progressPercent =
        integration && integration.sync_total > 0
            ? Math.min(
                  100,
                  Math.round(
                      (integration.sync_processed / integration.sync_total) *
                          100,
                  ),
              )
            : integration?.sync_status === 'completed'
              ? 100
              : 0;

    return (
        <>
            <Head title={`Integrasi Google Sheets — ${formSummary.name}`} />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Integrasi Google Sheets"
                    description={`Sinkronkan submission form "${formSummary.name}" ke spreadsheet Google Sheets milik Admin.`}
                    actions={
                        <Button asChild variant="outline">
                            <Link href="/admin/forms">
                                <ArrowLeft aria-hidden="true" />
                                Kembali ke Kelola Form
                            </Link>
                        </Button>
                    }
                />

                {!credentialsConfigured && (
                    <Alert className="border-brand-accent/40 bg-brand-accent/10">
                        <AlertCircle aria-hidden="true" />
                        <AlertTitle>
                            Kredensial Google Service Account belum
                            dikonfigurasi
                        </AlertTitle>
                        <AlertDescription>
                            Letakkan file JSON Service Account di server (di
                            luar webroot, permission 600), lalu isi environment{' '}
                            <code className="rounded bg-muted px-1 py-0.5 text-xs">
                                GOOGLE_SHEETS_SERVICE_ACCOUNT_PATH
                            </code>{' '}
                            dengan path absolut file tersebut. Setelah itu
                            jalankan Test Koneksi.
                        </AlertDescription>
                    </Alert>
                )}

                <Alert className="border-primary/25 bg-primary/5">
                    <Info aria-hidden="true" />
                    <AlertTitle>Aturan sinkronisasi</AlertTitle>
                    <AlertDescription>
                        <ul className="list-disc space-y-1 pl-4 text-xs">
                            <li>
                                Spreadsheet milik Admin; bagikan ke email
                                Service Account sebagai <strong>Editor</strong>.
                                Aplikasi hanya menulis kolom aplikasi di sebelah
                                kiri dan mempertahankan kolom manual di
                                kanannya.
                            </li>
                            <li>
                                Jangan mengubah atau menghapus sel di kolom
                                aplikasi (termasuk <code>submission_id</code>);
                                perubahan manual di kolom aplikasi dapat
                                tertimpa atau membuat baris ganda saat sync.
                            </li>
                            <li>
                                Submission final baru, edit, soft delete, dan
                                restore disinkronkan otomatis lewat antrean.
                                Default hanya submission aktif; filter trash
                                tidak berlaku di sheet.
                            </li>
                            <li>
                                Kolom field baru dari publish ulang ditambahkan
                                di batas kolom aplikasi (sebelum kolom manual).
                                Field draft tidak ikut.
                            </li>
                            <li>
                                Nilai ditulis dengan mode <code>RAW</code> agar
                                aman dari eksekusi formula.
                            </li>
                        </ul>
                    </AlertDescription>
                </Alert>

                <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                    <div className="mb-4 space-y-1">
                        <h2 className="text-base font-semibold text-foreground">
                            Pengaturan Spreadsheet
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Tempel link spreadsheet atau ID-nya, tentukan nama
                            tab, lalu uji koneksi sebelum mengaktifkan.
                        </p>
                    </div>

                    <form
                        onSubmit={submitConfig}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="google-sheet-spreadsheet">
                                Link atau ID spreadsheet
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="google-sheet-spreadsheet"
                                value={configForm.data.spreadsheet_id}
                                onChange={(event) =>
                                    configForm.setData(
                                        'spreadsheet_id',
                                        event.target.value,
                                    )
                                }
                                placeholder="https://docs.google.com/spreadsheets/d/..."
                                maxLength={500}
                                autoComplete="off"
                                disabled={configForm.processing || testing}
                                aria-invalid={
                                    configForm.errors.spreadsheet_id
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    configForm.errors.spreadsheet_id
                                        ? 'google-sheet-spreadsheet-error'
                                        : 'google-sheet-spreadsheet-hint'
                                }
                            />
                            <p
                                id="google-sheet-spreadsheet-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Bisa berupa link lengkap Google Sheets atau ID
                                spreadsheet. Spreadsheet harus dapat diedit oleh
                                Service Account.
                            </p>
                            {configForm.errors.spreadsheet_id && (
                                <p
                                    id="google-sheet-spreadsheet-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {configForm.errors.spreadsheet_id}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="google-sheet-name">
                                Nama tab
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="google-sheet-name"
                                value={configForm.data.sheet_name}
                                onChange={(event) =>
                                    configForm.setData(
                                        'sheet_name',
                                        event.target.value,
                                    )
                                }
                                placeholder="Submission"
                                maxLength={100}
                                disabled={configForm.processing || testing}
                                aria-invalid={
                                    configForm.errors.sheet_name
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    configForm.errors.sheet_name
                                        ? 'google-sheet-name-error'
                                        : 'google-sheet-name-hint'
                                }
                            />
                            <p
                                id="google-sheet-name-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Jika tab belum ada, aplikasi dapat membuatnya
                                saat Test Koneksi atau aktivasi.
                            </p>
                            {configForm.errors.sheet_name && (
                                <p
                                    id="google-sheet-name-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {configForm.errors.sheet_name}
                                </p>
                            )}
                        </div>

                        <div className="flex items-start gap-2.5 rounded-lg border border-border p-3">
                            <Checkbox
                                id="google-sheet-active"
                                checked={configForm.data.is_active}
                                onCheckedChange={(checked) =>
                                    configForm.setData(
                                        'is_active',
                                        checked === true,
                                    )
                                }
                                disabled={configForm.processing || testing}
                                aria-invalid={
                                    configForm.errors.is_active
                                        ? true
                                        : undefined
                                }
                                aria-describedby="google-sheet-active-hint"
                            />
                            <div className="space-y-1">
                                <Label
                                    htmlFor="google-sheet-active"
                                    className="font-medium"
                                >
                                    Aktifkan integrasi
                                </Label>
                                <p
                                    id="google-sheet-active-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Jika aktif, submission baru, edit, hapus,
                                    dan restore disinkronkan otomatis. Aktivasi
                                    akan menguji koneksi dan menyiapkan header
                                    kolom aplikasi.
                                </p>
                                {configForm.errors.is_active && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {configForm.errors.is_active}
                                    </p>
                                )}
                            </div>
                        </div>

                        {(testError || testSuccess) && (
                            <Alert
                                variant={testError ? 'destructive' : 'default'}
                                className={
                                    testError
                                        ? undefined
                                        : 'border-primary/30 bg-primary/5'
                                }
                            >
                                {testError ? (
                                    <AlertCircle aria-hidden="true" />
                                ) : (
                                    <CheckCircle2 aria-hidden="true" />
                                )}
                                <AlertTitle>
                                    {testError
                                        ? 'Test koneksi gagal'
                                        : 'Test koneksi berhasil'}
                                </AlertTitle>
                                <AlertDescription>
                                    {testError ?? testSuccess}
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="submit"
                                disabled={configForm.processing || testing}
                            >
                                {configForm.processing ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <Save aria-hidden="true" />
                                )}
                                {configForm.processing
                                    ? 'Menyimpan…'
                                    : 'Simpan Pengaturan'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => void handleTestConnection()}
                                disabled={
                                    configForm.processing ||
                                    testing ||
                                    configForm.data.spreadsheet_id.trim() ===
                                        '' ||
                                    configForm.data.sheet_name.trim() === ''
                                }
                            >
                                {testing ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <FileSpreadsheet aria-hidden="true" />
                                )}
                                {testing ? 'Menguji…' : 'Test Koneksi'}
                            </Button>
                            {integration && (
                                <Button asChild variant="outline">
                                    <a
                                        href={integration.spreadsheet_url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <ExternalLink aria-hidden="true" />
                                        Buka Google Sheet
                                    </a>
                                </Button>
                            )}
                        </div>
                    </form>
                </section>

                {integration && (
                    <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                        <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                            <div className="space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-base font-semibold text-foreground">
                                        Status Sinkronisasi
                                    </h2>
                                    <Badge
                                        variant={
                                            integration.is_active
                                                ? 'default'
                                                : 'outline'
                                        }
                                    >
                                        {integration.is_active
                                            ? 'Aktif'
                                            : 'Nonaktif'}
                                    </Badge>
                                    <Badge
                                        variant={syncStatusVariant(
                                            integration.sync_status,
                                        )}
                                    >
                                        {syncStatusLabel(
                                            integration.sync_status,
                                        )}
                                    </Badge>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Tab: {integration.sheet_name} ·{' '}
                                    {integration.app_columns_count} kolom
                                    aplikasi
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={handleSyncAll}
                                disabled={
                                    !integration.is_active ||
                                    isSyncing ||
                                    syncing
                                }
                            >
                                {isSyncing || syncing ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <RefreshCw aria-hidden="true" />
                                )}
                                {isSyncing || syncing
                                    ? 'Sinkronisasi…'
                                    : 'Sync semua submission'}
                            </Button>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="rounded-lg border border-border bg-muted/30 p-3">
                                <p className="text-xs text-muted-foreground">
                                    Terakhir sinkron
                                </p>
                                <p className="mt-1 text-sm font-medium text-foreground">
                                    {integration.last_synced_at
                                        ? formatDateTime(
                                              integration.last_synced_at,
                                          )
                                        : 'Belum pernah'}
                                </p>
                            </div>
                            <div className="rounded-lg border border-border bg-muted/30 p-3">
                                <p className="text-xs text-muted-foreground">
                                    Progres sync semua
                                </p>
                                <p className="mt-1 text-sm font-medium text-foreground">
                                    {integration.sync_processed} /{' '}
                                    {integration.sync_total} submission
                                </p>
                            </div>
                            <div className="rounded-lg border border-border bg-muted/30 p-3">
                                <p className="text-xs text-muted-foreground">
                                    Terakhir diperbarui
                                </p>
                                <p className="mt-1 text-sm font-medium text-foreground">
                                    {formatDateTime(integration.updated_at)}
                                </p>
                            </div>
                        </div>

                        {(isSyncing ||
                            integration.sync_status === 'completed') &&
                            integration.sync_total > 0 && (
                                <div className="mt-4 space-y-1.5">
                                    <Progress
                                        value={progressPercent}
                                        label="Progres sinkronisasi semua submission"
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {integration.sync_processed} dari{' '}
                                        {integration.sync_total} submission
                                        diproses
                                        {integration.sync_finished_at
                                            ? ` · selesai ${formatDateTime(integration.sync_finished_at)}`
                                            : ''}
                                    </p>
                                </div>
                            )}

                        {integration.last_error && (
                            <Alert variant="destructive" className="mt-4">
                                <AlertCircle aria-hidden="true" />
                                <AlertTitle>
                                    Sinkronisasi Google Sheets gagal
                                </AlertTitle>
                                <AlertDescription>
                                    <p>{integration.last_error}</p>
                                    {integration.last_error_at && (
                                        <p className="mt-1 text-xs">
                                            Terakhir gagal{' '}
                                            {formatDateTime(
                                                integration.last_error_at,
                                            )}
                                            . Perbaiki penyebabnya lalu jalankan
                                            Test Koneksi atau Sync semua
                                            submission.
                                        </p>
                                    )}
                                </AlertDescription>
                            </Alert>
                        )}

                        {!integration.is_active && (
                            <p className="mt-4 text-xs text-muted-foreground">
                                Integrasi sedang nonaktif. Centang “Aktifkan
                                integrasi” lalu simpan untuk mengaktifkan
                                sinkronisasi otomatis.
                            </p>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

AdminFormGoogleSheet.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
        {
            title: 'Integrasi Google Sheets',
            href: '/admin/forms',
        },
    ],
};
