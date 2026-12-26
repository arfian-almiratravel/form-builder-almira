import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Bot, Eye, EyeOff, Info, Loader2, Save } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/format';
import type { AdminTelegramBotProps } from '@/types';

export default function AdminTelegramBot({
    telegramBot,
}: AdminTelegramBotProps) {
    const [showToken, setShowToken] = useState(false);
    const tokenForm = useForm<{ bot_token: string }>({
        bot_token: '',
    });

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (tokenForm.processing || tokenForm.data.bot_token.trim() === '') {
            return;
        }

        tokenForm.put('/admin/integrations/telegram', {
            preserveScroll: true,
            onSuccess: () => {
                tokenForm.reset('bot_token');
                setShowToken(false);
            },
        });
    };

    const tokenError = (tokenForm.errors as Record<string, string | undefined>)
        .bot_token;

    return (
        <>
            <Head title="Bot Telegram" />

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
                    title="Bot Telegram"
                    description="Konfigurasi satu bot Telegram global untuk mengirim notifikasi submission dari form yang Anda pilih."
                />

                <Alert>
                    <Info aria-hidden="true" />
                    <AlertTitle>Panduan singkat</AlertTitle>
                    <AlertDescription className="space-y-2">
                        <ol className="list-decimal space-y-1 pl-4">
                            <li>
                                Buka <strong>@BotFather</strong> di Telegram,
                                kirim <code>/newBot</code>, ikuti instruksi,
                                lalu salin token bot yang diberikan.
                            </li>
                            <li>
                                Tempel token di formulir ini lalu simpan. Token
                                diverifikasi ke Telegram dan disimpan
                                terenkripsi; token tidak akan ditampilkan lagi
                                secara utuh.
                            </li>
                            <li>
                                Tambahkan bot ke grup tim lalu kirim pesan (mis.
                                &quot;halo&quot;), atau minta tiap anggota
                                membuka bot dan menekan <strong>Start</strong>.
                                Jika bot tidak membaca pesan grup, nonaktifkan
                                privacy mode melalui @BotFather.
                            </li>
                            <li>
                                Buka halaman <strong>Telegram</strong> pada
                                masing-masing form di Kelola Form untuk memilih
                                chat tujuan, mengirim tes, dan melihat riwayat
                                pengiriman.
                            </li>
                        </ol>
                    </AlertDescription>
                </Alert>

                <section className="rounded-xl border border-border bg-card p-4 md:p-6">
                    <div className="flex items-start gap-3">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                            <Bot className="size-4" aria-hidden="true" />
                        </span>
                        <div className="min-w-0 space-y-1">
                            <h2 className="text-base font-semibold text-foreground">
                                Status bot
                            </h2>
                            {telegramBot.token_configured ? (
                                <div className="space-y-1 text-sm text-muted-foreground">
                                    <p>
                                        Token tersimpan:{' '}
                                        <span className="font-mono font-medium text-foreground">
                                            {telegramBot.token_hint}
                                        </span>
                                    </p>
                                    {telegramBot.bot_username && (
                                        <p>
                                            Bot:{' '}
                                            <span className="font-medium text-foreground">
                                                {telegramBot.bot_name ??
                                                    telegramBot.bot_username}{' '}
                                                (@{telegramBot.bot_username})
                                            </span>{' '}
                                            ·{' '}
                                            <a
                                                href={`https://t.me/${telegramBot.bot_username}`}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="font-medium text-primary underline underline-offset-2"
                                            >
                                                t.me/{telegramBot.bot_username}
                                            </a>
                                        </p>
                                    )}
                                    {telegramBot.updated_at && (
                                        <p className="text-xs">
                                            Terakhir diperbarui:{' '}
                                            {formatDateTime(
                                                telegramBot.updated_at,
                                            )}
                                        </p>
                                    )}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada token bot yang disimpan.
                                    Notifikasi Telegram tidak dapat dikirim
                                    sebelum token diisi.
                                </p>
                            )}
                        </div>
                    </div>
                </section>

                <form
                    onSubmit={submit}
                    className="space-y-5 rounded-xl border border-border bg-card p-4 md:p-6"
                    noValidate
                >
                    <div className="space-y-1.5">
                        <Label htmlFor="telegram-bot-token">
                            Token Bot Telegram
                        </Label>
                        <div className="relative">
                            <Input
                                id="telegram-bot-token"
                                name="bot_token"
                                type={showToken ? 'text' : 'password'}
                                value={tokenForm.data.bot_token}
                                onChange={(event) => {
                                    tokenForm.setData(
                                        'bot_token',
                                        event.target.value,
                                    );
                                    tokenForm.clearErrors('bot_token');
                                }}
                                placeholder={
                                    telegramBot.token_configured
                                        ? `Token tersimpan (${telegramBot.token_hint}) — isi untuk mengganti`
                                        : '123456789:AA...'
                                }
                                autoComplete="off"
                                spellCheck={false}
                                maxLength={255}
                                disabled={tokenForm.processing}
                                aria-invalid={tokenError ? true : undefined}
                                aria-describedby={
                                    tokenError
                                        ? 'telegram-bot-token-error'
                                        : 'telegram-bot-token-hint'
                                }
                                className="pr-10 font-mono text-xs"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="absolute top-1/2 right-1 h-7 w-8 -translate-y-1/2 px-0"
                                onClick={() => setShowToken((value) => !value)}
                                aria-label={
                                    showToken
                                        ? 'Sembunyikan token'
                                        : 'Tampilkan token'
                                }
                                disabled={tokenForm.processing}
                            >
                                {showToken ? (
                                    <EyeOff aria-hidden="true" />
                                ) : (
                                    <Eye aria-hidden="true" />
                                )}
                            </Button>
                        </div>
                        {tokenError ? (
                            <p
                                id="telegram-bot-token-error"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {tokenError}
                            </p>
                        ) : (
                            <p
                                id="telegram-bot-token-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Token disimpan terenkripsi dan tidak pernah
                                dikirim kembali ke browser. Isi token baru hanya
                                jika ingin mengganti bot.
                            </p>
                        )}
                    </div>

                    <Button
                        type="submit"
                        disabled={
                            tokenForm.processing ||
                            tokenForm.data.bot_token.trim() === ''
                        }
                    >
                        {tokenForm.processing ? (
                            <Loader2
                                className="animate-spin"
                                aria-hidden="true"
                            />
                        ) : (
                            <Save aria-hidden="true" />
                        )}
                        {tokenForm.processing
                            ? 'Menyimpan...'
                            : 'Simpan Token Bot'}
                    </Button>
                </form>
            </div>
        </>
    );
}

AdminTelegramBot.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
        {
            title: 'Bot Telegram',
            href: '/admin/integrations/telegram',
        },
    ],
};
