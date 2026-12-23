import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    CheckCircle2,
    ExternalLink,
    FilePlus2,
    FileSpreadsheet,
    FolderOpen,
    History,
    Info,
    Loader2,
    Pencil,
    Plus,
    RefreshCw,
    RotateCcw,
    Save,
    Trash2,
    Unplug,
    UserRound,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime } from '@/lib/format';
import { openSpreadsheetPicker } from '@/lib/google-picker';
import { ApiError, apiJson, flattenApiErrors } from '@/lib/http';
import type {
    AdminFormGoogleAccount,
    AdminFormGoogleSheetIntegration,
    AdminFormGoogleSheetProps,
    AdminFormGoogleSheetSyncLog,
} from '@/types';

type TestConnectionResponse = {
    data: {
        ok: boolean;
        spreadsheet_id: string;
        sheet_name: string;
        message: string;
    };
};

type PickerTokenResponse = {
    data: {
        access_token: string;
        api_key: string;
        app_id: string;
    };
};

type SheetsResponse = {
    data: {
        sheets: Array<{ sheet_id: number; title: string }>;
    };
};

type CreateSpreadsheetResponse = {
    data: {
        spreadsheet_id: string;
        spreadsheet_url: string;
        sheets: Array<{ sheet_id: number; title: string }>;
    };
};

type ConfigFormData = {
    name: string;
    auth_type: 'oauth' | 'service_account';
    google_account_id: number | null;
    spreadsheet_id: string;
    sheet_name: string;
    is_active: boolean;
    export_existing: boolean;
};

function emptyForm(firstAccountId: number | null): ConfigFormData {
    return {
        name: '',
        auth_type: 'oauth',
        google_account_id: firstAccountId,
        spreadsheet_id: '',
        sheet_name: 'Submission',
        is_active: true,
        export_existing: true,
    };
}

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

function logStatusLabel(status: AdminFormGoogleSheetSyncLog['status']): string {
    switch (status) {
        case 'delivered':
            return 'Delivered';
        case 'failed':
            return 'Gagal';
        case 'deleted':
            return 'Dihapus dari sheet';
        default:
            return 'Menunggu';
    }
}

function logStatusVariant(
    status: AdminFormGoogleSheetSyncLog['status'],
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'delivered') {
        return 'default';
    }

    if (status === 'failed') {
        return 'destructive';
    }

    if (status === 'pending') {
        return 'secondary';
    }

    return 'outline';
}

export default function AdminFormGoogleSheet({
    form: formSummary,
    integrations,
    selectedConnectionId,
    logs,
    googleAccounts,
    credentialsConfigured,
    oauthConfigured,
    pickerConfigured,
}: AdminFormGoogleSheetProps) {
    const firstAccountId = googleAccounts[0]?.id ?? null;

    const [editingId, setEditingId] = useState<number | null>(null);
    const [testing, setTesting] = useState(false);
    const [testError, setTestError] = useState<string | null>(null);
    const [testSuccess, setTestSuccess] = useState<string | null>(null);
    const [syncingId, setSyncingId] = useState<number | null>(null);
    const [resendingId, setResendingId] = useState<number | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [deleteTarget, setDeleteTarget] =
        useState<AdminFormGoogleSheetIntegration | null>(null);
    const [disconnectTarget, setDisconnectTarget] =
        useState<AdminFormGoogleAccount | null>(null);
    const [disconnecting, setDisconnecting] = useState(false);
    const [pickerLoading, setPickerLoading] = useState(false);
    const [availableSheets, setAvailableSheets] = useState<string[]>([]);
    const [createDialogOpen, setCreateDialogOpen] = useState(false);
    const [createTitle, setCreateTitle] = useState('');
    const [createError, setCreateError] = useState<string | null>(null);
    const [creatingSpreadsheet, setCreatingSpreadsheet] = useState(false);

    const configForm = useForm<ConfigFormData>(emptyForm(firstAccountId));

    const selectedIntegration = useMemo(
        () =>
            integrations.find(
                (integration) => integration.id === selectedConnectionId,
            ) ?? null,
        [integrations, selectedConnectionId],
    );

    const hasSyncingIntegration = integrations.some(
        (integration) =>
            integration.sync_status === 'queued' ||
            integration.sync_status === 'running',
    );
    const hasPendingLog = logs.some((log) => log.status === 'pending');

    useEffect(() => {
        if (!hasSyncingIntegration && !hasPendingLog) {
            return;
        }

        const timer = window.setInterval(() => {
            router.reload({ only: ['integrations', 'logs'] });
        }, 2000);

        return () => window.clearInterval(timer);
    }, [hasSyncingIntegration, hasPendingLog]);

    const resetForm = (): void => {
        setEditingId(null);
        configForm.setData(emptyForm(firstAccountId));
        configForm.clearErrors();
        setTestError(null);
        setTestSuccess(null);
        setAvailableSheets([]);
    };

    const startEdit = (integration: AdminFormGoogleSheetIntegration): void => {
        setEditingId(integration.id);
        configForm.setData({
            name: integration.name,
            auth_type: integration.auth_type,
            google_account_id: integration.google_account_id,
            spreadsheet_id: integration.spreadsheet_id,
            sheet_name: integration.sheet_name,
            is_active: integration.is_active,
            export_existing: integration.export_existing,
        });
        configForm.clearErrors();
        setTestError(null);
        setTestSuccess(null);
        setAvailableSheets([]);
        document
            .getElementById('google-sheet-form')
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const submitConfig = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        setTestError(null);
        setTestSuccess(null);

        const options = {
            preserveScroll: true,
            onSuccess: () => resetForm(),
        };

        if (editingId === null) {
            configForm.post(
                `/admin/forms/${formSummary.slug}/integrations/google-sheets`,
                options,
            );
        } else {
            configForm.put(
                `/admin/forms/${formSummary.slug}/integrations/google-sheets/${editingId}`,
                options,
            );
        }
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
                    auth_type: configForm.data.auth_type,
                    google_account_id:
                        configForm.data.auth_type === 'oauth'
                            ? configForm.data.google_account_id
                            : null,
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

    const loadSheets = async (
        accountId: number,
        spreadsheetId: string,
        baseData: ConfigFormData,
    ): Promise<void> => {
        try {
            const response = await apiJson<SheetsResponse>(
                `/admin/integrations/google/accounts/${accountId}/spreadsheets/${spreadsheetId}/sheets`,
                'GET',
            );
            const titles = response.data.sheets.map((sheet) => sheet.title);
            setAvailableSheets(titles);

            const nextSheetName =
                titles.length > 0 && !titles.includes(baseData.sheet_name)
                    ? titles[0]
                    : baseData.sheet_name;

            configForm.setData({
                ...baseData,
                spreadsheet_id: spreadsheetId,
                sheet_name: nextSheetName,
            });
        } catch (error) {
            setAvailableSheets([]);
            configForm.setData({
                ...baseData,
                spreadsheet_id: spreadsheetId,
            });
            const messages = flattenApiErrors(error);
            toast.error(
                messages[0] ??
                    'Spreadsheet dipilih, tetapi daftar tab gagal dibaca.',
            );
        }
    };

    const handlePickSpreadsheet = async (): Promise<void> => {
        if (pickerLoading || configForm.processing) {
            return;
        }

        const accountId = configForm.data.google_account_id;

        if (accountId === null) {
            toast.error('Pilih akun Google terlebih dahulu.');
            return;
        }

        if (!pickerConfigured) {
            toast.error('Google Picker belum dikonfigurasi di server.');
            return;
        }

        setPickerLoading(true);

        try {
            const tokenResponse = await apiJson<PickerTokenResponse>(
                `/admin/integrations/google/accounts/${accountId}/picker-token`,
                'POST',
            );

            const baseData = { ...configForm.data };

            await openSpreadsheetPicker({
                accessToken: tokenResponse.data.access_token,
                apiKey: tokenResponse.data.api_key,
                appId: tokenResponse.data.app_id,
                onPicked: (document) => {
                    void loadSheets(accountId, document.id, baseData);
                },
            });
        } catch (error) {
            const messages = flattenApiErrors(error);
            toast.error(
                messages[0] ??
                    (error instanceof Error
                        ? error.message
                        : 'Gagal membuka Google Picker.'),
            );
        } finally {
            setPickerLoading(false);
        }
    };

    const handleCreateSpreadsheet = async (): Promise<void> => {
        if (creatingSpreadsheet) {
            return;
        }

        const accountId = configForm.data.google_account_id;

        if (accountId === null) {
            setCreateError('Pilih akun Google terlebih dahulu.');
            return;
        }

        const title = createTitle.trim();

        if (title === '') {
            setCreateError('Nama spreadsheet wajib diisi.');
            return;
        }

        setCreatingSpreadsheet(true);
        setCreateError(null);

        try {
            const response = await apiJson<CreateSpreadsheetResponse>(
                `/admin/integrations/google/accounts/${accountId}/spreadsheets`,
                'POST',
                { title },
            );
            const titles = response.data.sheets.map((sheet) => sheet.title);
            setAvailableSheets(titles);
            configForm.setData({
                ...configForm.data,
                spreadsheet_id: response.data.spreadsheet_id,
                sheet_name: titles[0] ?? 'Sheet1',
            });
            setCreateDialogOpen(false);
            setCreateTitle('');
            toast.success('Spreadsheet baru berhasil dibuat.');
        } catch (error) {
            const messages = flattenApiErrors(error);
            setCreateError(
                messages[0] ??
                    (error instanceof ApiError
                        ? error.message
                        : 'Gagal membuat spreadsheet baru.'),
            );
        } finally {
            setCreatingSpreadsheet(false);
        }
    };

    const handleSyncAll = (integrationId: number): void => {
        if (syncingId !== null) {
            return;
        }

        router.post(
            `/admin/forms/${formSummary.slug}/integrations/google-sheets/${integrationId}/sync`,
            {},
            {
                preserveScroll: true,
                onStart: () => setSyncingId(integrationId),
                onFinish: () => setSyncingId(null),
            },
        );
    };

    const handleShowLogs = (integrationId: number): void => {
        router.get(
            `/admin/forms/${formSummary.slug}/integrations/google-sheets`,
            { connection: integrationId },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['selectedConnectionId', 'logs'],
            },
        );
    };

    const handleResend = (integrationId: number, logId: number): void => {
        if (resendingId !== null) {
            return;
        }

        router.post(
            `/admin/forms/${formSummary.slug}/integrations/google-sheets/${integrationId}/logs/${logId}/resend`,
            {},
            {
                preserveScroll: true,
                onStart: () => setResendingId(logId),
                onFinish: () => setResendingId(null),
            },
        );
    };

    const confirmDelete = (): void => {
        if (deleteTarget === null || deleting) {
            return;
        }

        const targetId = deleteTarget.id;
        setDeleting(true);

        router.delete(
            `/admin/forms/${formSummary.slug}/integrations/google-sheets/${targetId}`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (editingId === targetId) {
                        resetForm();
                    }

                    setDeleteTarget(null);
                },
                onFinish: () => setDeleting(false),
            },
        );
    };

    const confirmDisconnect = (): void => {
        if (disconnectTarget === null || disconnecting) {
            return;
        }

        const targetId = disconnectTarget.id;
        setDisconnecting(true);

        router.delete(`/admin/integrations/google/accounts/${targetId}`, {
            preserveScroll: true,
            onSuccess: () => setDisconnectTarget(null),
            onFinish: () => setDisconnecting(false),
        });
    };

    const connectUrl = `/admin/forms/${formSummary.slug}/integrations/google/connect`;
    const isOAuth = configForm.data.auth_type === 'oauth';
    const selectedGoogleAccount = googleAccounts.find(
        (account) => account.id === configForm.data.google_account_id,
    );

    return (
        <>
            <Head title={`Integrasi Google Sheets — ${formSummary.name}`} />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Integrasi Google Sheets"
                    description={`Sinkronkan submission form "${formSummary.name}" ke satu atau beberapa spreadsheet Google Sheets milik Admin.`}
                    actions={
                        <Button asChild variant="outline">
                            <Link href="/admin/forms">
                                <ArrowLeft aria-hidden="true" />
                                Kembali ke Kelola Form
                            </Link>
                        </Button>
                    }
                />

                {!credentialsConfigured &&
                    (!oauthConfigured ||
                        integrations.some(
                            (integration) =>
                                integration.auth_type === 'service_account',
                        )) && (
                        <Alert className="border-brand-accent/40 bg-brand-accent/10">
                            <AlertCircle aria-hidden="true" />
                            <AlertTitle>
                                Kredensial Google Service Account belum
                                dikonfigurasi
                            </AlertTitle>
                            <AlertDescription>
                                Koneksi lama bertipe Service Account memerlukan
                                file JSON Service Account di server dan env{' '}
                                <code className="rounded bg-muted px-1 py-0.5 text-xs">
                                    GOOGLE_SHEETS_SERVICE_ACCOUNT_PATH
                                </code>
                                . Untuk koneksi baru, gunakan akun Google
                                (OAuth) di bawah.
                            </AlertDescription>
                        </Alert>
                    )}

                <Alert className="border-primary/25 bg-primary/5">
                    <Info aria-hidden="true" />
                    <AlertTitle>Aturan sinkronisasi</AlertTitle>
                    <AlertDescription>
                        <ul className="list-disc space-y-1 pl-4 text-xs">
                            <li>
                                Satu form dapat memiliki beberapa koneksi ke
                                spreadsheet/tab berbeda. Koneksi baru dapat
                                memakai <strong>akun Google (OAuth)</strong> dan
                                Google Picker untuk memilih atau membuat
                                spreadsheet.
                            </li>
                            <li>
                                Kolom aplikasi dikenali dari nama header-nya.
                                Kolom boleh dipindah atau dihapus tanpa memutus
                                sync; kolom manual Admin tidak ditimpa. Kolom{' '}
                                <code>submission_id</code> wajib ada sebagai
                                kunci baris.
                            </li>
                            <li>
                                Field baru dari publish ulang ditambahkan di
                                ujung kanan sheet. Field draft tidak ikut. Nilai
                                ditulis dengan mode <code>RAW</code>.
                            </li>
                            <li>
                                Submission final baru, edit, soft delete, dan
                                restore disinkronkan otomatis lewat antrean ke
                                semua koneksi aktif. Default hanya submission
                                aktif; filter trash tidak berlaku di sheet.
                            </li>
                            <li>
                                Aktivasi dapat langsung mengisi submission lama
                                (backfill) per-chunk. Log per submission
                                menampilkan status dan tombol kirim ulang; email
                                dikirim ke Admin pembuat koneksi saat sync mulai
                                gagal.
                            </li>
                        </ul>
                    </AlertDescription>
                </Alert>

                <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                    <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <h2 className="flex items-center gap-2 text-base font-semibold text-foreground">
                                <UserRound
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                Akun Google Terhubung
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Hubungkan akun Google Admin untuk memilih dan
                                membuat spreadsheet langsung dari Google Drive.
                            </p>
                        </div>
                        <Button asChild variant="outline">
                            <a href={connectUrl}>
                                <ExternalLink aria-hidden="true" />
                                Hubungkan Akun Google
                            </a>
                        </Button>
                    </div>

                    {!oauthConfigured && (
                        <Alert className="mb-4">
                            <AlertCircle aria-hidden="true" />
                            <AlertTitle>
                                OAuth Google belum dikonfigurasi
                            </AlertTitle>
                            <AlertDescription>
                                Isi env `GOOGLE_OAUTH_CLIENT_ID`,
                                `GOOGLE_OAUTH_CLIENT_SECRET`, dan
                                `GOOGLE_OAUTH_REDIRECT_URI` di server, lalu muat
                                ulang halaman ini.
                            </AlertDescription>
                        </Alert>
                    )}

                    {googleAccounts.length === 0 ? (
                        <div className="rounded-lg border border-dashed border-border p-5 text-center">
                            <p className="text-sm font-medium text-foreground">
                                Belum ada akun Google terhubung
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Klik “Hubungkan Akun Google” untuk memberi izin
                                akses Google Sheets dan Google Drive.
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-2">
                            {googleAccounts.map((account) => (
                                <div
                                    key={account.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border p-3"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="text-sm font-medium text-foreground">
                                                {account.email}
                                            </p>
                                            {account.needs_reconnect && (
                                                <Badge variant="destructive">
                                                    Perlu hubungkan ulang
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            {account.name
                                                ? `${account.name} · `
                                                : ''}
                                            Terhubung oleh {account.owner_name}
                                            {account.connected_at
                                                ? ` · ${formatDateTime(account.connected_at)}`
                                                : ''}
                                        </p>
                                    </div>
                                    {account.can_disconnect && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setDisconnectTarget(account)
                                            }
                                        >
                                            <Unplug aria-hidden="true" />
                                            Putuskan
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                    <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <h2 className="text-base font-semibold text-foreground">
                                Koneksi Google Sheets
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Kelola koneksi spreadsheet untuk form ini.
                                Menghapus koneksi tidak menghapus spreadsheet.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                resetForm();
                                document
                                    .getElementById('google-sheet-form')
                                    ?.scrollIntoView({
                                        behavior: 'smooth',
                                        block: 'start',
                                    });
                            }}
                        >
                            <Plus aria-hidden="true" />
                            Tambah Koneksi
                        </Button>
                    </div>

                    {integrations.length === 0 ? (
                        <div className="rounded-lg border border-dashed border-border p-6 text-center">
                            <FileSpreadsheet
                                className="mx-auto mb-2 size-8 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <p className="text-sm font-medium text-foreground">
                                Belum ada koneksi Google Sheets
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Tambahkan koneksi pertama melalui form di bawah.
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-4">
                            {integrations.map((integration) => {
                                const isSyncing =
                                    integration.sync_status === 'queued' ||
                                    integration.sync_status === 'running';
                                const progressPercent =
                                    integration.sync_total > 0
                                        ? Math.min(
                                              100,
                                              Math.round(
                                                  (integration.sync_processed /
                                                      integration.sync_total) *
                                                      100,
                                              ),
                                          )
                                        : integration.sync_status ===
                                            'completed'
                                          ? 100
                                          : 0;
                                const isSelected =
                                    integration.id === selectedConnectionId;

                                return (
                                    <div
                                        key={integration.id}
                                        className={`rounded-xl border p-4 ${
                                            isSelected
                                                ? 'border-primary/50 bg-primary/[0.02]'
                                                : 'border-border'
                                        }`}
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div className="min-w-0 space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h3 className="text-base font-semibold text-foreground">
                                                        {integration.name}
                                                    </h3>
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
                                                    <Badge variant="outline">
                                                        {integration.auth_type ===
                                                        'oauth'
                                                            ? `Akun Google: ${integration.google_account_email ?? 'tidak terhubung'}`
                                                            : 'Service Account'}
                                                    </Badge>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    Tab:{' '}
                                                    {integration.sheet_name} ·{' '}
                                                    {
                                                        integration.app_columns_count
                                                    }{' '}
                                                    kolom aplikasi ·{' '}
                                                    {integration.export_existing
                                                        ? 'Backfill otomatis saat aktivasi'
                                                        : 'Backfill manual'}
                                                </p>
                                                <p className="text-xs break-all text-muted-foreground">
                                                    ID:{' '}
                                                    {integration.spreadsheet_id}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <a
                                                        href={
                                                            integration.spreadsheet_url
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        <ExternalLink aria-hidden="true" />
                                                        Buka
                                                    </a>
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        handleShowLogs(
                                                            integration.id,
                                                        )
                                                    }
                                                >
                                                    <History aria-hidden="true" />
                                                    Log
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        startEdit(integration)
                                                    }
                                                >
                                                    <Pencil aria-hidden="true" />
                                                    Edit
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        handleSyncAll(
                                                            integration.id,
                                                        )
                                                    }
                                                    disabled={
                                                        !integration.is_active ||
                                                        isSyncing ||
                                                        syncingId !== null
                                                    }
                                                >
                                                    {isSyncing ||
                                                    syncingId ===
                                                        integration.id ? (
                                                        <Loader2
                                                            className="animate-spin"
                                                            aria-hidden="true"
                                                        />
                                                    ) : (
                                                        <RefreshCw aria-hidden="true" />
                                                    )}
                                                    Sync semua
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setDeleteTarget(
                                                            integration,
                                                        )
                                                    }
                                                >
                                                    <Trash2 aria-hidden="true" />
                                                    Hapus
                                                </Button>
                                            </div>
                                        </div>

                                        <div className="mt-4 grid gap-3 sm:grid-cols-3">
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
                                                    {integration.sync_processed}{' '}
                                                    / {integration.sync_total}{' '}
                                                    submission
                                                </p>
                                            </div>
                                            <div className="rounded-lg border border-border bg-muted/30 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    Terakhir diperbarui
                                                </p>
                                                <p className="mt-1 text-sm font-medium text-foreground">
                                                    {formatDateTime(
                                                        integration.updated_at,
                                                    )}
                                                </p>
                                            </div>
                                        </div>

                                        {(isSyncing ||
                                            integration.sync_status ===
                                                'completed') &&
                                            integration.sync_total > 0 && (
                                                <div className="mt-4 space-y-1.5">
                                                    <Progress
                                                        value={progressPercent}
                                                        label={`Progres sinkronisasi ${integration.name}`}
                                                    />
                                                    <p className="text-xs text-muted-foreground">
                                                        {
                                                            integration.sync_processed
                                                        }{' '}
                                                        dari{' '}
                                                        {integration.sync_total}{' '}
                                                        submission diproses
                                                        {integration.sync_finished_at
                                                            ? ` · selesai ${formatDateTime(
                                                                  integration.sync_finished_at,
                                                              )}`
                                                            : ''}
                                                    </p>
                                                </div>
                                            )}

                                        {integration.last_error && (
                                            <Alert
                                                variant="destructive"
                                                className="mt-4"
                                            >
                                                <AlertCircle aria-hidden="true" />
                                                <AlertTitle>
                                                    Sinkronisasi Google Sheets
                                                    gagal
                                                </AlertTitle>
                                                <AlertDescription>
                                                    <p>
                                                        {integration.last_error}
                                                    </p>
                                                    {integration.last_error_at && (
                                                        <p className="mt-1 text-xs">
                                                            Terakhir gagal{' '}
                                                            {formatDateTime(
                                                                integration.last_error_at,
                                                            )}
                                                            . Perbaiki
                                                            penyebabnya lalu
                                                            jalankan Test
                                                            Koneksi atau Sync
                                                            semua submission.
                                                        </p>
                                                    )}
                                                </AlertDescription>
                                            </Alert>
                                        )}

                                        {!integration.is_active && (
                                            <p className="mt-4 text-xs text-muted-foreground">
                                                Koneksi sedang nonaktif. Klik
                                                Edit, centang “Aktifkan
                                                integrasi”, lalu simpan untuk
                                                mengaktifkan sinkronisasi
                                                otomatis.
                                            </p>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>

                <section
                    id="google-sheet-form"
                    className="rounded-xl border border-border bg-card p-4 shadow-xs"
                >
                    <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <h2 className="text-base font-semibold text-foreground">
                                {editingId === null
                                    ? 'Tambah Koneksi'
                                    : 'Edit Koneksi'}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {editingId === null
                                    ? 'Hubungkan form ini ke spreadsheet Google Sheets baru atau yang sudah ada.'
                                    : 'Perbarui pengaturan koneksi yang dipilih.'}
                            </p>
                        </div>
                        {editingId !== null && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={resetForm}
                            >
                                <X aria-hidden="true" />
                                Batal Edit
                            </Button>
                        )}
                    </div>

                    <form
                        onSubmit={submitConfig}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="google-sheet-connection-name">
                                Nama koneksi
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="google-sheet-connection-name"
                                value={configForm.data.name}
                                onChange={(event) =>
                                    configForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                                placeholder="Contoh: Spreadsheet Operasional"
                                maxLength={100}
                                autoComplete="off"
                                disabled={configForm.processing || testing}
                                aria-invalid={
                                    configForm.errors.name ? true : undefined
                                }
                                aria-describedby={
                                    configForm.errors.name
                                        ? 'google-sheet-connection-name-error'
                                        : 'google-sheet-connection-name-hint'
                                }
                            />
                            <p
                                id="google-sheet-connection-name-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Nama ini hanya tampil di halaman integrasi.
                            </p>
                            {configForm.errors.name && (
                                <p
                                    id="google-sheet-connection-name-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {configForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="google-sheet-auth-type">
                                    Jenis autentikasi
                                </Label>
                                <Select
                                    value={configForm.data.auth_type}
                                    onValueChange={(value) => {
                                        const authType =
                                            value === 'service_account'
                                                ? 'service_account'
                                                : 'oauth';
                                        configForm.setData({
                                            ...configForm.data,
                                            auth_type: authType,
                                            google_account_id:
                                                authType === 'oauth'
                                                    ? (configForm.data
                                                          .google_account_id ??
                                                      firstAccountId)
                                                    : null,
                                        });
                                    }}
                                    disabled={configForm.processing || testing}
                                >
                                    <SelectTrigger
                                        id="google-sheet-auth-type"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="oauth">
                                            Akun Google (OAuth)
                                        </SelectItem>
                                        <SelectItem value="service_account">
                                            Service Account (legacy)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p className="text-xs text-muted-foreground">
                                    Gunakan OAuth agar Admin dapat memilih
                                    spreadsheet lewat Google Picker.
                                </p>
                                {configForm.errors.auth_type && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {configForm.errors.auth_type}
                                    </p>
                                )}
                            </div>

                            {isOAuth && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="google-sheet-account">
                                        Akun Google
                                        <span
                                            className="ml-0.5 text-destructive"
                                            aria-hidden="true"
                                        >
                                            *
                                        </span>
                                    </Label>
                                    {googleAccounts.length === 0 ? (
                                        <Alert>
                                            <AlertCircle aria-hidden="true" />
                                            <AlertTitle>
                                                Belum ada akun Google
                                            </AlertTitle>
                                            <AlertDescription>
                                                <a
                                                    href={connectUrl}
                                                    className="font-medium underline underline-offset-4"
                                                >
                                                    Hubungkan Akun Google
                                                </a>{' '}
                                                terlebih dahulu untuk memakai
                                                koneksi OAuth.
                                            </AlertDescription>
                                        </Alert>
                                    ) : (
                                        <Select
                                            value={
                                                configForm.data
                                                    .google_account_id !== null
                                                    ? String(
                                                          configForm.data
                                                              .google_account_id,
                                                      )
                                                    : undefined
                                            }
                                            onValueChange={(value) =>
                                                configForm.setData(
                                                    'google_account_id',
                                                    Number(value),
                                                )
                                            }
                                            disabled={
                                                configForm.processing || testing
                                            }
                                        >
                                            <SelectTrigger
                                                id="google-sheet-account"
                                                className="w-full"
                                            >
                                                <SelectValue placeholder="Pilih akun Google" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {googleAccounts.map(
                                                    (account) => (
                                                        <SelectItem
                                                            key={account.id}
                                                            value={String(
                                                                account.id,
                                                            )}
                                                        >
                                                            {account.email}
                                                            {account.needs_reconnect
                                                                ? ' (perlu hubungkan ulang)'
                                                                : ''}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                    )}
                                    {configForm.errors.google_account_id && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {
                                                configForm.errors
                                                    .google_account_id
                                            }
                                        </p>
                                    )}
                                </div>
                            )}
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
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
                                    {isOAuth
                                        ? 'Pilih lewat Google Picker, buat spreadsheet baru, atau tempel link/ID secara manual.'
                                        : 'Bisa berupa link lengkap Google Sheets atau ID spreadsheet. Spreadsheet harus dapat diedit oleh Service Account.'}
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
                                {isOAuth && (
                                    <div className="flex flex-wrap gap-2 pt-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                void handlePickSpreadsheet()
                                            }
                                            disabled={
                                                configForm.processing ||
                                                testing ||
                                                pickerLoading ||
                                                configForm.data
                                                    .google_account_id ===
                                                    null ||
                                                !pickerConfigured
                                            }
                                        >
                                            {pickerLoading ? (
                                                <Loader2
                                                    className="animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : (
                                                <FolderOpen aria-hidden="true" />
                                            )}
                                            {pickerLoading
                                                ? 'Membuka Picker…'
                                                : 'Pilih Spreadsheet'}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                setCreateError(null);
                                                setCreateTitle('');
                                                setCreateDialogOpen(true);
                                            }}
                                            disabled={
                                                configForm.processing ||
                                                testing ||
                                                configForm.data
                                                    .google_account_id === null
                                            }
                                        >
                                            <FilePlus2 aria-hidden="true" />
                                            Buat Spreadsheet Baru
                                        </Button>
                                    </div>
                                )}
                                {isOAuth && !pickerConfigured && (
                                    <p className="text-xs text-muted-foreground">
                                        Google Picker belum dikonfigurasi; Anda
                                        tetap bisa membuat spreadsheet baru atau
                                        menempel link/ID manual.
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
                                    list={
                                        availableSheets.length > 0
                                            ? 'google-sheet-tabs'
                                            : undefined
                                    }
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
                                {availableSheets.length > 0 && (
                                    <datalist id="google-sheet-tabs">
                                        {availableSheets.map((title) => (
                                            <option key={title} value={title} />
                                        ))}
                                    </datalist>
                                )}
                                <p
                                    id="google-sheet-name-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    {availableSheets.length > 0
                                        ? `Tab terdeteksi: ${availableSheets.join(', ')}. Anda juga dapat mengetik nama tab baru.`
                                        : 'Jika tab belum ada, aplikasi dapat membuatnya saat Test Koneksi atau aktivasi.'}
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
                        </div>

                        {isOAuth && selectedGoogleAccount?.needs_reconnect && (
                            <Alert variant="destructive">
                                <AlertCircle aria-hidden="true" />
                                <AlertTitle>
                                    Akun Google perlu dihubungkan ulang
                                </AlertTitle>
                                <AlertDescription>
                                    Klik “Hubungkan Akun Google” di bagian atas
                                    halaman, lalu pilih akun yang sama sebelum
                                    mengaktifkan koneksi ini.
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="grid gap-3 md:grid-cols-2">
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
                                        Jika aktif, submission baru, edit,
                                        hapus, dan restore disinkronkan otomatis
                                        ke koneksi ini. Aktivasi menguji koneksi
                                        dan menyiapkan header kolom aplikasi.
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

                            <div className="flex items-start gap-2.5 rounded-lg border border-border p-3">
                                <Checkbox
                                    id="google-sheet-export-existing"
                                    checked={configForm.data.export_existing}
                                    onCheckedChange={(checked) =>
                                        configForm.setData(
                                            'export_existing',
                                            checked === true,
                                        )
                                    }
                                    disabled={configForm.processing || testing}
                                    aria-invalid={
                                        configForm.errors.export_existing
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby="google-sheet-export-existing-hint"
                                />
                                <div className="space-y-1">
                                    <Label
                                        htmlFor="google-sheet-export-existing"
                                        className="font-medium"
                                    >
                                        Sinkronkan submission lama saat aktivasi
                                    </Label>
                                    <p
                                        id="google-sheet-export-existing-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Saat koneksi baru diaktifkan atau
                                        spreadsheet/tab diubah, semua submission
                                        aktif langsung dijadwalkan masuk ke
                                        sheet.
                                    </p>
                                    {configForm.errors.export_existing && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {configForm.errors.export_existing}
                                        </p>
                                    )}
                                </div>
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
                                    : editingId === null
                                      ? 'Simpan Koneksi'
                                      : 'Simpan Perubahan'}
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
                                    configForm.data.sheet_name.trim() === '' ||
                                    (isOAuth &&
                                        configForm.data.google_account_id ===
                                            null)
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
                        </div>
                    </form>
                </section>

                {selectedIntegration && (
                    <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                        <div className="mb-4 space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <History
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <h2 className="text-base font-semibold text-foreground">
                                    Log Sinkronisasi
                                </h2>
                                <Badge variant="outline">
                                    {selectedIntegration.name}
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {logs.length} log terbaru (maksimal 50) untuk
                                koneksi ini. Klik “Kirim ulang” untuk
                                menyinkronkan ulang submission.
                            </p>
                        </div>

                        {logs.length === 0 ? (
                            <div className="rounded-lg border border-dashed border-border p-6 text-center">
                                <p className="text-sm font-medium text-foreground">
                                    Belum ada log sinkronisasi
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Jalankan Sync semua submission atau kirim
                                    submission baru untuk melihat log di sini.
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[820px] text-left text-sm">
                                    <thead>
                                        <tr className="border-b border-border text-xs text-muted-foreground uppercase">
                                            <th className="py-2 pr-3 font-medium">
                                                Submission
                                            </th>
                                            <th className="py-2 pr-3 font-medium">
                                                Waktu submit
                                            </th>
                                            <th className="py-2 pr-3 font-medium">
                                                Status
                                            </th>
                                            <th className="py-2 pr-3 font-medium">
                                                Percobaan
                                            </th>
                                            <th className="py-2 pr-3 font-medium">
                                                Error terakhir
                                            </th>
                                            <th className="py-2 pr-3 font-medium">
                                                Terakhir dicoba
                                            </th>
                                            <th className="py-2 font-medium">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {logs.map((log) => (
                                            <tr
                                                key={log.id}
                                                className="border-b border-border/60 align-top last:border-b-0"
                                            >
                                                <td className="py-2.5 pr-3">
                                                    <p className="font-medium text-foreground">
                                                        #{log.submission_id} ·{' '}
                                                        {log.respondent}
                                                    </p>
                                                    {log.is_deleted && (
                                                        <Badge
                                                            variant="outline"
                                                            className="mt-1"
                                                        >
                                                            Di sampah
                                                        </Badge>
                                                    )}
                                                </td>
                                                <td className="py-2.5 pr-3 text-xs text-muted-foreground">
                                                    {log.submitted_at
                                                        ? formatDateTime(
                                                              log.submitted_at,
                                                          )
                                                        : '—'}
                                                </td>
                                                <td className="py-2.5 pr-3">
                                                    <Badge
                                                        variant={logStatusVariant(
                                                            log.status,
                                                        )}
                                                    >
                                                        {logStatusLabel(
                                                            log.status,
                                                        )}
                                                    </Badge>
                                                </td>
                                                <td className="py-2.5 pr-3 text-xs text-muted-foreground">
                                                    {log.attempts}
                                                </td>
                                                <td className="max-w-[260px] py-2.5 pr-3 text-xs text-muted-foreground">
                                                    {log.last_error ? (
                                                        <span className="break-words">
                                                            {log.last_error}
                                                        </span>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>
                                                <td className="py-2.5 pr-3 text-xs text-muted-foreground">
                                                    {log.last_attempt_at
                                                        ? formatDateTime(
                                                              log.last_attempt_at,
                                                          )
                                                        : '—'}
                                                </td>
                                                <td className="py-2.5">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            handleResend(
                                                                selectedIntegration.id,
                                                                log.id,
                                                            )
                                                        }
                                                        disabled={
                                                            !selectedIntegration.is_active ||
                                                            resendingId !== null
                                                        }
                                                    >
                                                        {resendingId ===
                                                        log.id ? (
                                                            <Loader2
                                                                className="animate-spin"
                                                                aria-hidden="true"
                                                            />
                                                        ) : (
                                                            <RotateCcw aria-hidden="true" />
                                                        )}
                                                        Kirim ulang
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                )}
            </div>

            <Dialog
                open={createDialogOpen}
                onOpenChange={(open) => {
                    if (creatingSpreadsheet) {
                        return;
                    }

                    setCreateDialogOpen(open);

                    if (!open) {
                        setCreateError(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Buat Spreadsheet Baru</DialogTitle>
                        <DialogDescription>
                            Spreadsheet baru akan dibuat di Google Drive akun
                            Google yang dipilih, lalu otomatis terisi ke form
                            ini.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-1.5">
                        <Label htmlFor="new-spreadsheet-title">
                            Nama spreadsheet
                        </Label>
                        <Input
                            id="new-spreadsheet-title"
                            value={createTitle}
                            onChange={(event) =>
                                setCreateTitle(event.target.value)
                            }
                            placeholder="Contoh: Submission Test Form 1"
                            maxLength={150}
                            disabled={creatingSpreadsheet}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    void handleCreateSpreadsheet();
                                }
                            }}
                        />
                        {createError && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {createError}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setCreateDialogOpen(false)}
                            disabled={creatingSpreadsheet}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            onClick={() => void handleCreateSpreadsheet()}
                            disabled={
                                creatingSpreadsheet || createTitle.trim() === ''
                            }
                        >
                            {creatingSpreadsheet ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <FilePlus2 aria-hidden="true" />
                            )}
                            {creatingSpreadsheet ? 'Membuat…' : 'Buat'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!deleting && !open) {
                        setDeleteTarget(null);
                    }
                }}
                title="Hapus koneksi Google Sheets?"
                description={`Koneksi "${deleteTarget?.name ?? ''}" akan dihapus dari form ini. Spreadsheet Google tidak ikut terhapus, tetapi sinkronisasi ke koneksi ini akan berhenti.`}
                confirmLabel="Ya, hapus"
                destructive
                processing={deleting}
                onConfirm={confirmDelete}
            />

            <ConfirmDialog
                open={disconnectTarget !== null}
                onOpenChange={(open) => {
                    if (!disconnecting && !open) {
                        setDisconnectTarget(null);
                    }
                }}
                title="Putuskan akun Google?"
                description={`Akun Google "${disconnectTarget?.email ?? ''}" akan diputuskan. Semua koneksi Google Sheets yang memakai akun ini akan dinonaktifkan sampai Anda menghubungkan ulang akun Google.`}
                confirmLabel="Ya, putuskan"
                destructive
                processing={disconnecting}
                onConfirm={confirmDisconnect}
            />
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
