import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Loader2,
    Mail,
    RefreshCw,
    ShieldCheck,
    Smartphone,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    method: 'totp' | 'email';
    method_label: string | null;
    masked_email: string;
    resend_after_seconds: number;
    code_ttl_minutes: number;
};

export default function TwoFactorChallenge({
    method,
    method_label,
    masked_email,
    resend_after_seconds,
    code_ttl_minutes,
}: Props) {
    const page = usePage();
    const { flash } = page.props;
    const pageErrors = page.props.errors as unknown as Record<
        string,
        string | undefined
    >;
    const form = useForm<{ code: string }>({ code: '' });
    const codeError = form.errors.code ?? pageErrors.code;
    const [cooldown, setCooldown] = useState(resend_after_seconds);
    const [resending, setResending] = useState(false);

    useEffect(() => {
        setCooldown(resend_after_seconds);
    }, [resend_after_seconds]);

    useEffect(() => {
        if (cooldown <= 0) {
            return;
        }

        const timer = window.setInterval(() => {
            setCooldown((previous) => Math.max(0, previous - 1));
        }, 1000);

        return () => window.clearInterval(timer);
    }, [cooldown]);

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        form.post('/two-factor/challenge', {
            onFinish: () => {
                form.reset('code');
            },
        });
    };

    const resend = (): void => {
        if (resending || cooldown > 0 || method !== 'email') {
            return;
        }

        setResending(true);

        router.post(
            '/two-factor/challenge/resend',
            {},
            {
                preserveScroll: true,
                onFinish: () => setResending(false),
            },
        );
    };

    return (
        <>
            <Head title="Verifikasi Dua Langkah" />

            {flash?.error && (
                <Alert variant="destructive" className="mb-4">
                    <AlertCircle aria-hidden="true" />
                    <AlertTitle>Verifikasi gagal</AlertTitle>
                    <AlertDescription>{flash.error}</AlertDescription>
                </Alert>
            )}

            {flash?.success && (
                <Alert className="mb-4 border-success/30 bg-success/10 text-success [&>svg]:text-success">
                    <CheckCircle2 aria-hidden="true" />
                    <AlertTitle>Kode dikirim</AlertTitle>
                    <AlertDescription className="text-success">
                        {flash.success}
                    </AlertDescription>
                </Alert>
            )}

            <div className="space-y-5">
                <div className="rounded-xl border border-border bg-card p-4">
                    <div className="flex items-start gap-3">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                            {method === 'totp' ? (
                                <Smartphone
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Mail className="size-4" aria-hidden="true" />
                            )}
                        </span>
                        <div className="min-w-0 space-y-1">
                            <p className="text-sm font-medium text-foreground">
                                {method_label ?? 'Verifikasi dua langkah'}
                            </p>
                            {method === 'totp' ? (
                                <p className="text-sm text-muted-foreground">
                                    Buka aplikasi Google Authenticator (atau
                                    aplikasi authenticator lain) lalu masukkan
                                    kode 6 digit untuk Form Builder Almira.
                                </p>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Kode 6 digit telah dikirim ke{' '}
                                    <span className="font-medium text-foreground">
                                        {masked_email}
                                    </span>
                                    . Berlaku {code_ttl_minutes} menit.
                                </p>
                            )}
                        </div>
                    </div>
                </div>

                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <div className="grid gap-2">
                        <Label htmlFor="code">Kode Verifikasi</Label>
                        <Input
                            id="code"
                            name="code"
                            type="text"
                            inputMode="numeric"
                            value={form.data.code}
                            onChange={(event) => {
                                form.setData('code', event.target.value);
                                form.clearErrors('code');
                            }}
                            autoComplete="one-time-code"
                            autoFocus
                            placeholder="Kode 6 digit atau recovery code"
                            maxLength={64}
                            required
                            disabled={form.processing}
                            aria-invalid={codeError ? true : undefined}
                            aria-describedby={
                                codeError ? 'code-error' : 'code-hint'
                            }
                        />
                        {codeError && (
                            <p
                                id="code-error"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {codeError}
                            </p>
                        )}
                        <p
                            id="code-hint"
                            className="text-xs text-muted-foreground"
                        >
                            Jika perangkat atau email tidak dapat diakses,
                            masukkan salah satu kode pemulihan (format
                            XXXXX-XXXXX).
                        </p>
                    </div>

                    {method === 'email' && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={resend}
                            disabled={resending || cooldown > 0}
                            aria-busy={resending || undefined}
                        >
                            {resending ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <RefreshCw aria-hidden="true" />
                            )}
                            {resending
                                ? 'Mengirim...'
                                : cooldown > 0
                                  ? `Kirim ulang kode (${cooldown} detik)`
                                  : 'Kirim ulang kode ke email'}
                        </Button>
                    )}

                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                        data-test="two-factor-challenge-button"
                    >
                        {form.processing && <Spinner />}
                        Verifikasi & Masuk
                    </Button>
                </form>

                <div className="text-center text-sm text-muted-foreground">
                    <ShieldCheck
                        className="mr-1 inline size-4 align-text-bottom"
                        aria-hidden="true"
                    />
                    Sesi belum aktif sebelum kode terverifikasi.{' '}
                    <Link
                        href="/login"
                        className="font-medium text-foreground underline underline-offset-4"
                    >
                        Kembali ke halaman masuk
                    </Link>
                </div>
            </div>
        </>
    );
}

TwoFactorChallenge.layout = {
    title: 'Verifikasi Dua Langkah',
    description: 'Masukkan kode verifikasi untuk melanjutkan masuk',
};
