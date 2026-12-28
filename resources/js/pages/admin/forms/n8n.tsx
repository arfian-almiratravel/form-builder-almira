import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Copy,
    Eye,
    EyeOff,
    Info,
    KeyRound,
    Loader2,
    RefreshCw,
    Save,
    Send,
    Webhook,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { copyTextToClipboard } from '@/lib/clipboard';
import { formatDateTime } from '@/lib/format';
import { ApiError, apiJson, flattenApiErrors } from '@/lib/http';
import type { AdminFormN8nProps, N8nDeliveryItem } from '@/types';

type N8nFormData = {
    enabled: boolean;
    webhook_url: string;
};

type TestWebhookResponse = {
    data: {
        ok: boolean;
        status: number | null;
        error: string | null;
    };
};

type RegenerateSecretResponse = {
    data: {
        secret: string;
        secret_hint: string;
    };
};

function deliveryStatusMeta(status: N8nDeliveryItem['status']): {
    label: string;
    variant: 'warning' | 'success' | 'destructive' | 'secondary';
} {
    switch (status) {
        case 'sent':
            return { label: 'Terkirim', variant: 'success' };
        case 'failed':
            return { label: 'Gagal', variant: 'destructive' };
        case 'cancelled':
            return { label: 'Dibatalkan', variant: 'secondary' };
        case 'pending':
        default:
            return { label: 'Menunggu', variant: 'warning' };
    }
}

export default function AdminFormN8n({
    form,
    n8n,
    deliveries,
}: AdminFormN8nProps) {
    const n8nForm = useForm<N8nFormData>({
        enabled: n8n.enabled,
        webhook_url: n8n.webhook_url ?? '',
    });

    const [revealedSecret, setRevealedSecret] = useState<string | null>(null);
    const [showSecret, setShowSecret] = useState(true);
    const [rotating, setRotating] = useState(false);
    const [rotateOpen, setRotateOpen] = useState(false);
    const [rotateError, setRotateError] = useState<string | null>(null);
    const [testing, setTesting] = useState(false);
    const [testResult, setTestResult] = useState<{
        ok: boolean;
        status: number | null;
        error: string | null;
    } | null>(null);
    const [resendingId, setResendingId] = useState<number | null>(null);

    const secretToShow = revealedSecret ?? n8n.secret_once;
    const hasPendingDelivery = deliveries.some(
        (delivery) => delivery.status === 'pending',
    );

    useEffect(() => {
        if (!hasPendingDelivery) {
            return;
        }

        const timer = window.setInterval(() => {
            router.reload({ only: ['deliveries'] });
        }, 2500);

        return () => window.clearInterval(timer);
    }, [hasPendingDelivery]);

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (n8nForm.processing) {
            return;
        }

        setTestResult(null);
        n8nForm.put(`/admin/forms/${form.slug}/integrations/n8n`, {
            preserveScroll: true,
        });
    };

    const copySecret = async (secret: string): Promise<void> => {
        const copied = await copyTextToClipboard(secret);

        if (copied) {
            toast.success('Secret webhook n8n disalin.');
        } else {
            toast.error('Gagal menyalin secret. Salin secara manual.');
        }
    };

    const handleRegenerateSecret = async (): Promise<void> => {
        if (rotating) {
            return;
        }

        setRotating(true);
        setRotateError(null);

        try {
            const response = await apiJson<RegenerateSecretResponse>(
                `/admin/forms/${form.slug}/integrations/n8n/secret`,
                'POST',
                {},
            );
            const secret = response?.data?.secret ?? '';

            if (secret === '') {
                throw new ApiError('Secret baru tidak diterima dari server.');
            }

            setRevealedSecret(secret);
            setShowSecret(true);
            setRotateOpen(false);
            toast.success(
                'Secret webhook n8n dibuat ulang. Salin secret baru sekarang.',
            );
            router.reload({ only: ['n8n'] });
        } catch (error) {
            const messages = flattenApiErrors(error);
            const message =
                messages[0] ?? 'Gagal membuat ulang secret webhook n8n.';
            setRotateError(message);
            toast.error(message);
        } finally {
            setRotating(false);
        }
    };

    const handleTest = async (): Promise<void> => {
        if (testing || !n8n.webhook_configured || !n8n.secret_configured) {
            return;
        }

        setTesting(true);
        setTestResult(null);

        try {
            const response = await apiJson<TestWebhookResponse>(
                `/admin/forms/${form.slug}/integrations/n8n/test`,
                'POST',
                {},
            );
            const result = response?.data;

            if (!result) {
                throw new ApiError('Respons tes webhook tidak valid.');
            }

            setTestResult(result);

            if (result.ok) {
                toast.success('Webhook n8n merespons dengan sukses.');
            } else {
                toast.error(
                    result.error ?? 'Webhook n8n mengembalikan kegagalan.',
                );
            }
        } catch (error) {
            const messages = flattenApiErrors(error);
            const message =
                messages[0] ?? 'Gagal mengirim tes ping ke webhook n8n.';
            setTestResult({ ok: false, status: null, error: message });
            toast.error(message);
        } finally {
            setTesting(false);
        }
    };

    const handleResend = (deliveryId: number): void => {
        if (resendingId !== null) {
            return;
        }

        router.post(
            `/admin/forms/${form.slug}/integrations/n8n/deliveries/${deliveryId}/resend`,
            {},
            {
                preserveScroll: true,
                onStart: () => setResendingId(deliveryId),
                onFinish: () => setResendingId(null),
            },
        );
    };

    const urlError = (n8nForm.errors as Record<string, string | undefined>)
        .webhook_url;
    const enabledError = (n8nForm.errors as Record<string, string | undefined>)
        .enabled;
    const canResend =
        n8n.enabled && n8n.webhook_configured && n8n.secret_configured;

    return (
        <>
            <Head title="Integrasi n8n" />

            <div className="space-y-6 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href="/admin/forms">
                            <ArrowLeft aria-hidden="true" />
                            Kembali ke Kelola Form
                        </Link>
                    </Button>
                </div>

                <PageHeader
                    title="Integrasi n8n"
                    description={`Kirim data submission baru dari form "${form.name}" ke workflow n8n lewat Webhook Trigger.`}
                />

                {form.status !== 'published' && (
                    <Alert>
                        <Info aria-hidden="true" />
                        <AlertTitle>Form belum dipublikasikan</AlertTitle>
                        <AlertDescription>
                            Webhook hanya dikirim ketika form menerima
                            submission publik. Pengaturan tetap dapat disimpan
                            dan diuji sekarang.
                        </AlertDescription>
                    </Alert>
                )}

                <Alert className="border-brand-accent/50 bg-brand-accent/10">
                    <AlertTriangle aria-hidden="true" />
                    <AlertTitle>Pertimbangan keamanan & privasi</AlertTitle>
                    <AlertDescription className="space-y-2">
                        <p>
                            Webhook mengirim jawaban form yang dapat berisi data
                            pribadi responden (nama, nomor HP, alamat, data
                            jamaah, dan metadata file) ke URL n8n yang Anda
                            atur. Pastikan instance n8n dan workflow tujuan aman
                            serta hanya diakses pihak tepercaya.
                        </p>
                        <p>
                            URL wajib <code>https://</code> publik, tanpa
                            redirect, dengan timeout 10 detik. Secret dikirim
                            lewat header <code>X-Almira-Token</code>, disimpan
                            terenkripsi, dan tidak ditulis ke log atau riwayat
                            aktivitas. Aplikasi tidak menyimpan payload jawaban
                            di tabel pengiriman.
                        </p>
                        <p>
                            Pengiriman berjalan lewat queue setelah commit dan
                            di-retry otomatis. Kegagalan n8n tidak pernah
                            membatalkan submission.
                        </p>
                    </AlertDescription>
                </Alert>

                {secretToShow && (
                    <Alert className="border-success/40 bg-success/5">
                        <KeyRound aria-hidden="true" />
                        <AlertTitle>
                            Secret webhook baru — salin sekarang
                        </AlertTitle>
                        <AlertDescription className="space-y-3">
                            <p>
                                Secret ini hanya ditampilkan sekali dan tidak
                                akan ditampilkan lagi setelah halaman ditutup.
                                Gunakan sebagai nilai credential{' '}
                                <strong>Header Auth</strong> dengan nama header{' '}
                                <code>X-Almira-Token</code> di node Webhook n8n.
                            </p>
                            <div className="flex flex-col gap-2 sm:flex-row">
                                <Input
                                    readOnly
                                    type={showSecret ? 'text' : 'password'}
                                    value={secretToShow}
                                    aria-label="Secret webhook n8n"
                                    className="font-mono text-xs"
                                />
                                <div className="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            setShowSecret((value) => !value)
                                        }
                                    >
                                        {showSecret ? (
                                            <EyeOff aria-hidden="true" />
                                        ) : (
                                            <Eye aria-hidden="true" />
                                        )}
                                        {showSecret
                                            ? 'Sembunyikan'
                                            : 'Tampilkan'}
                                    </Button>
                                    <Button
                                        type="button"
                                        onClick={() =>
                                            void copySecret(secretToShow)
                                        }
                                    >
                                        <Copy aria-hidden="true" />
                                        Salin Secret
                                    </Button>
                                </div>
                            </div>
                        </AlertDescription>
                    </Alert>
                )}

                <form
                    onSubmit={submit}
                    className="space-y-5 rounded-xl border border-border bg-card p-4 md:p-6"
                    noValidate
                >
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="n8n-enabled"
                            checked={n8nForm.data.enabled}
                            onCheckedChange={(checked) => {
                                n8nForm.setData('enabled', checked === true);
                                n8nForm.clearErrors('enabled');
                            }}
                            disabled={n8nForm.processing}
                            aria-invalid={enabledError ? true : undefined}
                            aria-describedby={
                                enabledError ? 'n8n-enabled-error' : undefined
                            }
                        />
                        <div className="space-y-1">
                            <Label
                                htmlFor="n8n-enabled"
                                className="font-medium text-foreground"
                            >
                                Aktifkan integrasi n8n untuk form ini
                            </Label>
                            <p className="text-sm text-muted-foreground">
                                Kirim event <code>submission.created</code>{' '}
                                setiap ada submission final baru (tamu maupun
                                staf) ke Webhook URL di bawah.
                            </p>
                            {enabledError && (
                                <p
                                    id="n8n-enabled-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {enabledError}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="n8n-webhook-url">Webhook URL n8n</Label>
                        <Input
                            id="n8n-webhook-url"
                            name="webhook_url"
                            type="url"
                            inputMode="url"
                            value={n8nForm.data.webhook_url}
                            onChange={(event) => {
                                n8nForm.setData(
                                    'webhook_url',
                                    event.target.value,
                                );
                                n8nForm.clearErrors('webhook_url');
                                setTestResult(null);
                            }}
                            placeholder="https://n8n.example.com/webhook/..."
                            autoComplete="off"
                            spellCheck={false}
                            maxLength={2048}
                            disabled={n8nForm.processing}
                            aria-invalid={urlError ? true : undefined}
                            aria-describedby={
                                urlError
                                    ? 'n8n-webhook-url-error'
                                    : 'n8n-webhook-url-hint'
                            }
                        />
                        {urlError ? (
                            <p
                                id="n8n-webhook-url-error"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {urlError}
                            </p>
                        ) : (
                            <p
                                id="n8n-webhook-url-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Salin <strong>Production URL</strong> dari node{' '}
                                <strong>Webhook</strong> n8n (method POST).
                                Hanya URL <code>https://</code> publik yang
                                diizinkan; URL akan diuji tanpa mengikuti
                                redirect.
                            </p>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="submit" disabled={n8nForm.processing}>
                            {n8nForm.processing ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Save aria-hidden="true" />
                            )}
                            {n8nForm.processing
                                ? 'Menyimpan...'
                                : 'Simpan Pengaturan'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => void handleTest()}
                            disabled={
                                testing ||
                                !n8n.webhook_configured ||
                                !n8n.secret_configured
                            }
                        >
                            {testing ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Send aria-hidden="true" />
                            )}
                            {testing ? 'Mengirim...' : 'Test Webhook'}
                        </Button>
                        <p className="text-xs text-muted-foreground">
                            Status tersimpan:{' '}
                            <span className="font-medium text-foreground">
                                {n8n.enabled ? 'Aktif' : 'Nonaktif'}
                            </span>
                            {n8n.webhook_configured ? ' · URL terisi' : ''}
                            {n8n.secret_configured ? ' · Secret tersedia' : ''}
                        </p>
                    </div>

                    {testResult && (
                        <Alert
                            variant={testResult.ok ? 'default' : 'destructive'}
                        >
                            {testResult.ok ? (
                                <CheckCircle2 aria-hidden="true" />
                            ) : (
                                <AlertTriangle aria-hidden="true" />
                            )}
                            <AlertTitle>
                                {testResult.ok
                                    ? `Tes webhook berhasil${testResult.status ? ` (HTTP ${testResult.status})` : ''}`
                                    : 'Tes webhook gagal'}
                            </AlertTitle>
                            <AlertDescription>
                                {testResult.ok
                                    ? 'Workflow n8n menerima event test.ping. Pastikan workflow mengabaikan event selain submission.created.'
                                    : (testResult.error ??
                                      'Webhook n8n tidak merespons dengan sukses.')}
                            </AlertDescription>
                        </Alert>
                    )}
                </form>

                <section className="space-y-4 rounded-xl border border-border bg-card p-4 md:p-6">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div className="flex items-start gap-3">
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                <KeyRound
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="space-y-1">
                                <h2 className="text-base font-semibold text-foreground">
                                    Secret webhook
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {n8n.secret_configured ? (
                                        <>
                                            Secret tersimpan:{' '}
                                            <span className="font-mono font-medium text-foreground">
                                                {n8n.secret_hint}
                                            </span>
                                        </>
                                    ) : (
                                        'Belum ada secret. Secret dibuat otomatis saat Anda menyimpan URL webhook atau mengaktifkan integrasi.'
                                    )}
                                </p>
                                {!n8n.secret_configured &&
                                    n8nForm.data.webhook_url.trim() !== '' && (
                                        <p className="text-xs text-muted-foreground">
                                            Klik{' '}
                                            <strong>Simpan Pengaturan</strong>{' '}
                                            untuk membuat secret otomatis.
                                        </p>
                                    )}
                            </div>
                        </div>
                        {n8n.secret_configured && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setRotateError(null);
                                    setRotateOpen(true);
                                }}
                                disabled={rotating}
                            >
                                <RefreshCw aria-hidden="true" />
                                Buat Ulang Secret
                            </Button>
                        )}
                    </div>
                </section>

                <section className="space-y-4 rounded-xl border border-border bg-card p-4 md:p-6">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div className="flex items-start gap-3">
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                <Webhook
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="space-y-1">
                                <h2 className="text-base font-semibold text-foreground">
                                    Riwayat Pengiriman
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    25 pengiriman terbaru untuk form ini. Tombol{' '}
                                    <strong>Kirim Ulang</strong> membuat event
                                    baru dengan <code>event_id</code> baru dan
                                    merekonstruksi payload dari submission.
                                </p>
                            </div>
                        </div>
                    </div>

                    {deliveries.length === 0 ? (
                        <div className="rounded-lg border border-dashed border-border p-6 text-center">
                            <p className="text-sm font-medium text-foreground">
                                Belum ada pengiriman webhook n8n
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Pengiriman akan muncul di sini setelah ada
                                submission final baru pada form ini.
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[820px] text-left text-sm">
                                <thead>
                                    <tr className="border-b border-border text-xs tracking-wide text-muted-foreground uppercase">
                                        <th className="py-2 pr-3 font-medium">
                                            Waktu
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            Submission
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            Status
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            Percobaan
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            HTTP
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            Error
                                        </th>
                                        <th className="py-2 font-medium">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {deliveries.map((delivery) => {
                                        const meta = deliveryStatusMeta(
                                            delivery.status,
                                        );

                                        return (
                                            <tr
                                                key={delivery.id}
                                                className="border-b border-border/60 align-top last:border-b-0"
                                            >
                                                <td className="py-3 pr-3 text-xs whitespace-nowrap text-muted-foreground">
                                                    {delivery.created_at
                                                        ? formatDateTime(
                                                              delivery.created_at,
                                                          )
                                                        : '—'}
                                                </td>
                                                <td className="py-3 pr-3 whitespace-nowrap">
                                                    {delivery.submission_id !==
                                                    null ? (
                                                        <Link
                                                            href={`/submissions/${delivery.submission_id}`}
                                                            className="font-medium text-primary underline underline-offset-2"
                                                        >
                                                            #
                                                            {
                                                                delivery.submission_id
                                                            }
                                                        </Link>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>
                                                <td className="py-3 pr-3 whitespace-nowrap">
                                                    <Badge
                                                        variant={meta.variant}
                                                    >
                                                        {meta.label}
                                                    </Badge>
                                                </td>
                                                <td className="py-3 pr-3 text-xs whitespace-nowrap">
                                                    {delivery.attempts}x
                                                </td>
                                                <td className="py-3 pr-3 text-xs whitespace-nowrap">
                                                    {delivery.response_status !==
                                                    null
                                                        ? `HTTP ${delivery.response_status}`
                                                        : '—'}
                                                </td>
                                                <td className="max-w-[260px] py-3 pr-3 text-xs break-words text-muted-foreground">
                                                    {delivery.error_message ??
                                                        '—'}
                                                </td>
                                                <td className="py-3 whitespace-nowrap">
                                                    {delivery.submission_id !==
                                                        null && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                handleResend(
                                                                    delivery.id,
                                                                )
                                                            }
                                                            disabled={
                                                                !canResend ||
                                                                resendingId !==
                                                                    null
                                                            }
                                                        >
                                                            {resendingId ===
                                                            delivery.id ? (
                                                                <Loader2
                                                                    className="animate-spin"
                                                                    aria-hidden="true"
                                                                />
                                                            ) : (
                                                                <Send aria-hidden="true" />
                                                            )}
                                                            Kirim Ulang
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                    {!n8n.enabled && (
                        <p className="text-xs text-muted-foreground">
                            Aktifkan integrasi n8n untuk mengirim ulang
                            pengiriman dari riwayat.
                        </p>
                    )}
                </section>

                <section className="space-y-4 rounded-xl border border-border bg-card p-4 md:p-6">
                    <div className="flex items-start gap-3">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                            <Webhook className="size-4" aria-hidden="true" />
                        </span>
                        <div className="space-y-1">
                            <h2 className="text-base font-semibold text-foreground">
                                Panduan singkat & payload
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Integrasi ini memakai Webhook Trigger bawaan
                                n8n; tidak perlu API key polling atau custom
                                node.
                            </p>
                        </div>
                    </div>

                    <ol className="list-decimal space-y-2 pl-5 text-sm text-muted-foreground">
                        <li>
                            Di n8n, buat workflow baru dan tambahkan node{' '}
                            <strong>Webhook</strong> dengan method{' '}
                            <strong>POST</strong>. Salin Production URL.
                        </li>
                        <li>
                            Tempel URL di formulir ini lalu simpan. Buka kembali
                            halaman ini dan salin secret yang ditampilkan (hanya
                            sekali).
                        </li>
                        <li>
                            Di node Webhook n8n, buat credential{' '}
                            <strong>Header Auth</strong> dengan nama header{' '}
                            <code>X-Almira-Token</code> dan nilai secret tadi.
                        </li>
                        <li>
                            Aktifkan integrasi, klik{' '}
                            <strong>Test Webhook</strong> untuk mengirim event{' '}
                            <code>test.ping</code>, lalu sambungkan node
                            berikutnya (Filter/Switch untuk mengabaikan event
                            selain <code>submission.created</code>, AI, CRM,
                            Google Sheets, email, dll.).
                        </li>
                    </ol>

                    <div className="rounded-lg border border-border bg-muted/20 p-4 text-xs text-muted-foreground">
                        <p className="font-medium text-foreground">
                            Ringkasan payload <code>submission.created</code>
                        </p>
                        <ul className="mt-2 list-disc space-y-1 pl-4">
                            <li>
                                <code>event</code>, <code>event_id</code> UUID
                                (dedup), <code>sent_at</code> (ISO UTC)
                            </li>
                            <li>
                                <code>form</code>: <code>id</code>,{' '}
                                <code>slug</code>, <code>name</code>,{' '}
                                <code>form_version_no</code> (nomor revisi
                                bisnis)
                            </li>
                            <li>
                                <code>submission</code>: <code>id</code>,{' '}
                                <code>submitted_at</code>,{' '}
                                <code>current_revision_no</code>,{' '}
                                <code>respondent</code>,{' '}
                                <code>respondent_user_id</code>,{' '}
                                <code>is_guest</code>, <code>page_url</code>
                            </li>
                            <li>
                                <code>answers</code>: daftar jawaban terlihat{' '}
                                <code>
                                    field_id, key, label, type, value, display
                                </code>
                            </li>
                            <li>
                                <code>files</code>: metadata{' '}
                                <code>
                                    field_id, file_id, original_name, mime_type,
                                    size_bytes
                                </code>{' '}
                                (tanpa URL unduhan)
                            </li>
                        </ul>
                    </div>
                </section>
            </div>

            <ConfirmDialog
                open={rotateOpen}
                onOpenChange={(open) => {
                    if (rotating) {
                        return;
                    }

                    setRotateOpen(open);

                    if (!open) {
                        setRotateError(null);
                    }
                }}
                title="Buat ulang secret webhook n8n?"
                description="Secret lama akan langsung tidak berlaku. Perbarui credential Header Auth di node Webhook n8n setelah secret baru dibuat, karena secret baru hanya ditampilkan sekali."
                confirmLabel={rotating ? 'Membuat ulang...' : 'Ya, buat ulang'}
                cancelLabel="Batal"
                destructive
                processing={rotating}
                onConfirm={() => void handleRegenerateSecret()}
            >
                {rotateError && (
                    <Alert variant="destructive">
                        <AlertTriangle aria-hidden="true" />
                        <AlertTitle>Gagal membuat ulang secret</AlertTitle>
                        <AlertDescription>{rotateError}</AlertDescription>
                    </Alert>
                )}
            </ConfirmDialog>
        </>
    );
}

AdminFormN8n.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
        {
            title: 'Integrasi n8n',
            href: '/admin/forms',
        },
    ],
};
