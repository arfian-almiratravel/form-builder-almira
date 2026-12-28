import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Bot,
    CheckCircle2,
    Info,
    Loader2,
    RefreshCw,
    Save,
    Send,
    XCircle,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/format';
import { apiJson, flattenApiErrors } from '@/lib/http';
import type {
    AdminFormTelegramProps,
    TelegramDiscoveredChat,
    TelegramRecipient,
    TelegramTestResult,
} from '@/types';

type TelegramFormData = {
    enabled: boolean;
    recipients: TelegramRecipient[];
};

type DiscoverResponse = {
    data: {
        chats: TelegramDiscoveredChat[];
    };
};

type TestResponse = {
    data: {
        results: TelegramTestResult[];
    };
};

function chatTypeLabel(type: string | null): string {
    switch (type) {
        case 'private':
            return 'Akun pribadi';
        case 'group':
            return 'Grup';
        case 'supergroup':
            return 'Supergrup';
        case 'channel':
            return 'Kanal';
        default:
            return 'Chat';
    }
}

function logStatusMeta(status: string): { label: string; className: string } {
    switch (status) {
        case 'sent':
            return {
                label: 'Terkirim',
                className: 'bg-emerald-100 text-emerald-900',
            };
        case 'failed':
            return {
                label: 'Gagal',
                className: 'bg-red-100 text-red-900',
            };
        case 'cancelled':
            return {
                label: 'Dibatalkan',
                className: 'bg-gray-100 text-gray-700',
            };
        case 'pending':
        default:
            return {
                label: 'Menunggu',
                className: 'bg-amber-100 text-amber-900',
            };
    }
}

export default function AdminFormTelegram({
    form,
    telegram,
    logs,
}: AdminFormTelegramProps) {
    const telegramForm = useForm<TelegramFormData>({
        enabled: telegram.enabled,
        recipients: telegram.recipients,
    });

    const [discovering, setDiscovering] = useState(false);
    const [discoveredChats, setDiscoveredChats] = useState<
        TelegramDiscoveredChat[]
    >([]);
    const [discoverError, setDiscoverError] = useState<string | null>(null);
    const [discoverNotice, setDiscoverNotice] = useState<string | null>(null);
    const [testing, setTesting] = useState(false);
    const [testError, setTestError] = useState<string | null>(null);
    const [testResults, setTestResults] = useState<TelegramTestResult[] | null>(
        null,
    );

    const enabledError = (
        telegramForm.errors as Record<string, string | undefined>
    ).enabled;
    const generalErrors = Object.values(
        telegramForm.errors as Record<string, string | undefined>,
    ).filter(
        (message): message is string =>
            typeof message === 'string' && message.trim() !== '',
    );

    const mergedChats = useMemo(() => {
        const map = new Map<string, TelegramDiscoveredChat>();

        for (const recipient of telegramForm.data.recipients) {
            map.set(recipient.chat_id, recipient);
        }

        for (const chat of discoveredChats) {
            if (!map.has(chat.chat_id)) {
                map.set(chat.chat_id, chat);
            }
        }

        return Array.from(map.values());
    }, [telegramForm.data.recipients, discoveredChats]);

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (telegramForm.processing) {
            return;
        }

        setTestResults(null);
        telegramForm.put(`/admin/forms/${form.slug}/integrations/telegram`, {
            preserveScroll: true,
        });
    };

    const toggleRecipient = (
        chat: TelegramDiscoveredChat,
        checked: boolean,
    ): void => {
        const current = telegramForm.data.recipients;

        if (checked) {
            if (current.some((item) => item.chat_id === chat.chat_id)) {
                return;
            }

            telegramForm.setData('recipients', [
                ...current,
                {
                    chat_id: chat.chat_id,
                    title: chat.title,
                    type: chat.type,
                },
            ]);
        } else {
            telegramForm.setData(
                'recipients',
                current.filter((item) => item.chat_id !== chat.chat_id),
            );
        }

        telegramForm.clearErrors('recipients');
        setTestResults(null);
    };

    const handleDiscover = async (): Promise<void> => {
        if (discovering || !telegram.bot.active) {
            return;
        }

        setDiscovering(true);
        setDiscoverError(null);
        setDiscoverNotice(null);

        try {
            const response = await apiJson<DiscoverResponse>(
                `/admin/forms/${form.slug}/integrations/telegram/discover`,
                'POST',
            );
            const chats = response?.data?.chats ?? [];

            setDiscoveredChats(chats);

            if (chats.length === 0) {
                setDiscoverNotice(
                    'Belum ada chat ditemukan. Tambahkan bot ke grup lalu kirim pesan "halo", atau buka bot dan tekan Start pada akun pribadi, lalu klik Cari lagi.',
                );
            }
        } catch (error) {
            const messages = flattenApiErrors(error);
            setDiscoverError(
                messages.length > 0
                    ? messages.join(' ')
                    : 'Gagal mencari chat ID. Coba lagi.',
            );
            toast.error('Gagal mencari chat ID Telegram.');
        } finally {
            setDiscovering(false);
        }
    };

    const handleTest = async (): Promise<void> => {
        if (
            testing ||
            !telegram.bot.active ||
            telegramForm.data.recipients.length === 0
        ) {
            return;
        }

        setTesting(true);
        setTestError(null);
        setTestResults(null);

        try {
            const response = await apiJson<TestResponse>(
                `/admin/forms/${form.slug}/integrations/telegram/test`,
                'POST',
                {
                    recipients: telegramForm.data.recipients.map(
                        (recipient) => ({
                            chat_id: recipient.chat_id,
                            title: recipient.title,
                        }),
                    ),
                },
            );
            const results = response?.data?.results ?? [];

            setTestResults(results);

            if (results.length > 0 && results.every((result) => result.ok)) {
                toast.success('Pesan tes Telegram terkirim.');
            } else {
                toast.error('Sebagian atau semua pesan tes gagal dikirim.');
            }
        } catch (error) {
            const messages = flattenApiErrors(error);
            setTestError(
                messages.length > 0
                    ? messages.join(' ')
                    : 'Gagal mengirim pesan tes Telegram.',
            );
            toast.error('Gagal mengirim pesan tes Telegram.');
        } finally {
            setTesting(false);
        }
    };

    return (
        <>
            <Head title="Integrasi Telegram" />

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
                    title="Integrasi Telegram"
                    description={`Atur notifikasi Telegram untuk submission baru form "${form.name}".`}
                />

                {form.status !== 'published' && (
                    <Alert>
                        <Info aria-hidden="true" />
                        <AlertTitle>Form belum dipublikasikan</AlertTitle>
                        <AlertDescription>
                            Notifikasi hanya dikirim ketika form menerima
                            submission publik. Pengaturan tetap dapat disimpan
                            sekarang dan berlaku setelah form dipublikasikan.
                        </AlertDescription>
                    </Alert>
                )}

                {telegram.bot.active ? (
                    <Alert>
                        <Bot aria-hidden="true" />
                        <AlertTitle>Bot Telegram siap</AlertTitle>
                        <AlertDescription className="flex flex-wrap items-center gap-2">
                            <span>
                                {telegram.bot.name ?? 'Bot Telegram'}
                                {telegram.bot.username
                                    ? ` (@${telegram.bot.username})`
                                    : ''}{' '}
                                digunakan untuk semua form.
                            </span>
                            {telegram.bot.username && (
                                <a
                                    href={`https://t.me/${telegram.bot.username}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="font-medium text-primary underline underline-offset-2"
                                >
                                    t.me/{telegram.bot.username}
                                </a>
                            )}
                            <Button asChild variant="outline" size="sm">
                                <Link href="/admin/integrations/telegram">
                                    Pengaturan Bot
                                </Link>
                            </Button>
                        </AlertDescription>
                    </Alert>
                ) : telegram.bot.configured ? (
                    <Alert className="border-brand-accent/50 bg-brand-accent/10">
                        <AlertTriangle aria-hidden="true" />
                        <AlertTitle>Bot Telegram sedang nonaktif</AlertTitle>
                        <AlertDescription className="space-y-2">
                            <p>
                                Token bot tersimpan, tetapi notifikasi Telegram
                                dihentikan sementara. Notifikasi submission baru
                                tidak akan dikirim dan form tidak dapat
                                diaktifkan sampai bot global diaktifkan kembali.
                            </p>
                            <Button asChild size="sm">
                                <Link href="/admin/integrations/telegram">
                                    Atur Bot Telegram
                                </Link>
                            </Button>
                        </AlertDescription>
                    </Alert>
                ) : (
                    <Alert className="border-brand-accent/50 bg-brand-accent/10">
                        <AlertTriangle aria-hidden="true" />
                        <AlertTitle>
                            Bot Telegram belum dikonfigurasi
                        </AlertTitle>
                        <AlertDescription className="space-y-2">
                            <p>
                                Simpan token bot Telegram global terlebih dahulu
                                sebelum mengaktifkan notifikasi form ini.
                            </p>
                            <Button asChild size="sm">
                                <Link href="/admin/integrations/telegram">
                                    Atur Bot Telegram
                                </Link>
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}

                <Alert className="border-brand-accent/50 bg-brand-accent/10">
                    <AlertTriangle aria-hidden="true" />
                    <AlertTitle>Pertimbangan privasi & pengiriman</AlertTitle>
                    <AlertDescription className="space-y-2">
                        <p>
                            Notifikasi berisi ringkasan submission dan{' '}
                            <strong>semua jawaban form</strong> (termasuk data
                            pribadi responden) yang dikirim ke chat Telegram
                            tujuan. Pastikan hanya anggota tim tepercaya yang
                            berada di grup/chat tersebut. Aplikasi tidak
                            menyediakan banner consent bawaan untuk Telegram.
                        </p>
                        <p>
                            Notifikasi hanya dikirim untuk submission baru
                            (bukan edit), diproses lewat queue, dan kegagalan
                            Telegram tidak membatalkan submission. Token bot
                            disimpan terenkripsi dan tidak pernah dikirim ke
                            browser.
                        </p>
                    </AlertDescription>
                </Alert>

                <form
                    onSubmit={submit}
                    className="space-y-6 rounded-xl border border-border bg-card p-4 md:p-6"
                    noValidate
                >
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="telegram-enabled"
                            checked={telegramForm.data.enabled}
                            onCheckedChange={(checked) => {
                                telegramForm.setData(
                                    'enabled',
                                    checked === true,
                                );
                                telegramForm.clearErrors('enabled');
                            }}
                            disabled={telegramForm.processing}
                            aria-invalid={enabledError ? true : undefined}
                            aria-describedby={
                                enabledError
                                    ? 'telegram-enabled-error'
                                    : undefined
                            }
                        />
                        <div className="space-y-1">
                            <Label
                                htmlFor="telegram-enabled"
                                className="font-medium text-foreground"
                            >
                                Aktifkan notifikasi Telegram untuk form ini
                            </Label>
                            <p className="text-sm text-muted-foreground">
                                Kirim notifikasi ke chat tujuan setiap ada
                                submission baru yang berhasil disimpan.
                            </p>
                            {enabledError && (
                                <p
                                    id="telegram-enabled-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {enabledError}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="space-y-3 rounded-lg border border-border bg-muted/20 p-4">
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div className="space-y-1">
                                <h3 className="text-sm font-semibold text-foreground">
                                    Chat tujuan notifikasi
                                </h3>
                                <p className="text-xs text-muted-foreground">
                                    Tambahkan bot ke grup lalu kirim pesan (mis.
                                    &quot;halo&quot;), atau buka bot dan tekan{' '}
                                    <strong>Start</strong> pada akun pribadi.
                                    Setelah itu klik Cari Chat ID Otomatis dan
                                    pilih satu atau beberapa chat.
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => void handleDiscover()}
                                    disabled={
                                        discovering || !telegram.bot.active
                                    }
                                >
                                    {discovering ? (
                                        <Loader2
                                            className="animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : (
                                        <RefreshCw aria-hidden="true" />
                                    )}
                                    {discovering
                                        ? 'Mencari...'
                                        : 'Cari Chat ID Otomatis'}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => void handleTest()}
                                    disabled={
                                        testing ||
                                        !telegram.bot.active ||
                                        telegramForm.data.recipients.length ===
                                            0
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
                                    {testing
                                        ? 'Mengirim tes...'
                                        : 'Tes Notifikasi'}
                                </Button>
                            </div>
                        </div>

                        {discoverError && (
                            <Alert variant="destructive">
                                <AlertTriangle aria-hidden="true" />
                                <AlertTitle>Gagal mencari chat</AlertTitle>
                                <AlertDescription>
                                    {discoverError}
                                </AlertDescription>
                            </Alert>
                        )}

                        {discoverNotice && (
                            <Alert>
                                <Info aria-hidden="true" />
                                <AlertDescription>
                                    {discoverNotice}
                                </AlertDescription>
                            </Alert>
                        )}

                        {mergedChats.length > 0 ? (
                            <div className="space-y-2">
                                <p className="text-xs font-medium text-muted-foreground">
                                    {telegramForm.data.recipients.length} chat
                                    dipilih
                                </p>
                                <ul className="space-y-2">
                                    {mergedChats.map((chat) => {
                                        const checked =
                                            telegramForm.data.recipients.some(
                                                (item) =>
                                                    item.chat_id ===
                                                    chat.chat_id,
                                            );
                                        const checkboxId = `telegram-chat-${chat.chat_id}`;

                                        return (
                                            <li
                                                key={chat.chat_id}
                                                className="flex items-start gap-3 rounded-lg border border-border bg-card p-3"
                                            >
                                                <Checkbox
                                                    id={checkboxId}
                                                    checked={checked}
                                                    onCheckedChange={(value) =>
                                                        toggleRecipient(
                                                            chat,
                                                            value === true,
                                                        )
                                                    }
                                                    disabled={
                                                        telegramForm.processing
                                                    }
                                                />
                                                <label
                                                    htmlFor={checkboxId}
                                                    className="min-w-0 flex-1 cursor-pointer space-y-0.5"
                                                >
                                                    <span className="block text-sm font-medium text-foreground">
                                                        {chat.title ||
                                                            `Chat ${chat.chat_id}`}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {chatTypeLabel(
                                                            chat.type,
                                                        )}
                                                        {' · '}
                                                        <span className="font-mono">
                                                            {chat.chat_id}
                                                        </span>
                                                        {chat.username
                                                            ? ` · @${chat.username}`
                                                            : ''}
                                                    </span>
                                                </label>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        ) : (
                            <p className="rounded-lg border border-dashed border-border px-4 py-5 text-center text-sm text-muted-foreground">
                                Belum ada chat tujuan. Klik{' '}
                                <strong>Cari Chat ID Otomatis</strong> untuk
                                menemukan grup/akun yang sudah terhubung dengan
                                bot.
                            </p>
                        )}

                        {testError && (
                            <Alert variant="destructive">
                                <AlertTriangle aria-hidden="true" />
                                <AlertTitle>Gagal mengirim tes</AlertTitle>
                                <AlertDescription>{testError}</AlertDescription>
                            </Alert>
                        )}

                        {testResults !== null && (
                            <div className="space-y-2">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Hasil tes pengiriman
                                </p>
                                <ul className="space-y-1.5">
                                    {testResults.map((result) => (
                                        <li
                                            key={result.chat_id}
                                            className="flex items-start gap-2 text-sm"
                                        >
                                            {result.ok ? (
                                                <CheckCircle2
                                                    className="mt-0.5 size-4 shrink-0 text-emerald-600"
                                                    aria-hidden="true"
                                                />
                                            ) : (
                                                <XCircle
                                                    className="mt-0.5 size-4 shrink-0 text-destructive"
                                                    aria-hidden="true"
                                                />
                                            )}
                                            <span className="min-w-0">
                                                <span className="font-medium text-foreground">
                                                    {result.title ||
                                                        result.chat_id}
                                                </span>
                                                {result.ok ? (
                                                    <span className="text-muted-foreground">
                                                        {' '}
                                                        — terkirim
                                                    </span>
                                                ) : (
                                                    <span className="text-destructive">
                                                        {' '}
                                                        —{' '}
                                                        {result.error ??
                                                            'gagal'}
                                                    </span>
                                                )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>

                    {generalErrors.length > 0 && (
                        <Alert variant="destructive">
                            <AlertTriangle aria-hidden="true" />
                            <AlertTitle>Periksa pengaturan</AlertTitle>
                            <AlertDescription>
                                <ul className="list-disc space-y-1 pl-4 text-xs">
                                    {Array.from(new Set(generalErrors)).map(
                                        (message, index) => (
                                            <li key={`${index}-${message}`}>
                                                {message}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    )}

                    <div className="flex flex-wrap items-center gap-3">
                        <Button
                            type="submit"
                            disabled={telegramForm.processing}
                        >
                            {telegramForm.processing ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Save aria-hidden="true" />
                            )}
                            {telegramForm.processing
                                ? 'Menyimpan...'
                                : 'Simpan Pengaturan'}
                        </Button>
                        <p className="text-xs text-muted-foreground">
                            Status tersimpan:{' '}
                            <span className="font-medium text-foreground">
                                {telegram.enabled ? 'Aktif' : 'Nonaktif'}
                            </span>
                            {` · ${telegram.recipients.length} chat tujuan`}
                        </p>
                    </div>
                </form>

                <section className="space-y-4 rounded-xl border border-border bg-card p-4 md:p-6">
                    <div className="space-y-1">
                        <h2 className="text-base font-semibold text-foreground">
                            Riwayat Pengiriman
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            25 percobaan pengiriman notifikasi terbaru untuk
                            form ini. Notifikasi hanya dibuat untuk submission
                            baru.
                        </p>
                    </div>

                    {logs.length === 0 ? (
                        <p className="rounded-lg border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">
                            Belum ada riwayat pengiriman notifikasi Telegram.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[760px] text-left text-sm">
                                <thead>
                                    <tr className="border-b border-border text-xs text-muted-foreground uppercase">
                                        <th className="px-2 py-2 font-medium">
                                            Waktu
                                        </th>
                                        <th className="px-2 py-2 font-medium">
                                            Submission
                                        </th>
                                        <th className="px-2 py-2 font-medium">
                                            Tujuan
                                        </th>
                                        <th className="px-2 py-2 font-medium">
                                            Status
                                        </th>
                                        <th className="px-2 py-2 font-medium">
                                            Percobaan
                                        </th>
                                        <th className="px-2 py-2 font-medium">
                                            Error terakhir
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {logs.map((log) => {
                                        const status = logStatusMeta(
                                            log.status,
                                        );

                                        return (
                                            <tr
                                                key={log.id}
                                                className="border-b border-border/60 align-top last:border-b-0"
                                            >
                                                <td className="px-2 py-2 text-xs whitespace-nowrap text-muted-foreground">
                                                    {log.created_at
                                                        ? formatDateTime(
                                                              log.created_at,
                                                          )
                                                        : '-'}
                                                </td>
                                                <td className="px-2 py-2 text-xs whitespace-nowrap">
                                                    <Link
                                                        href={`/submissions/${log.submission_id}`}
                                                        className="font-medium text-primary underline underline-offset-2"
                                                    >
                                                        #{log.submission_id}
                                                    </Link>
                                                </td>
                                                <td className="px-2 py-2 text-xs">
                                                    <span className="block font-medium text-foreground">
                                                        {log.chat_title ||
                                                            log.chat_id}
                                                    </span>
                                                    <span className="block font-mono text-[11px] text-muted-foreground">
                                                        {log.chat_id}
                                                    </span>
                                                </td>
                                                <td className="px-2 py-2 text-xs whitespace-nowrap">
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ${status.className}`}
                                                    >
                                                        {status.label}
                                                    </span>
                                                    {log.sent_at && (
                                                        <span className="mt-1 block text-[11px] text-muted-foreground">
                                                            {formatDateTime(
                                                                log.sent_at,
                                                            )}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-2 py-2 text-xs text-muted-foreground">
                                                    {log.attempts}x
                                                </td>
                                                <td className="max-w-[220px] px-2 py-2 text-xs break-words text-muted-foreground">
                                                    {log.error_message ?? '-'}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

AdminFormTelegram.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
        {
            title: 'Integrasi Telegram',
            href: '/admin/forms',
        },
    ],
};
