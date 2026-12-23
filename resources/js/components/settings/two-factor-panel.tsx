import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    Copy,
    KeyRound,
    Loader2,
    Mail,
    RefreshCw,
    ShieldCheck,
    Smartphone,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import PasswordInput from '@/components/password-input';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ApiError, apiJson } from '@/lib/http';
import type { TwoFactorMethod, TwoFactorState } from '@/types';

type FieldErrors = Record<string, string[]>;

type SetupFlow =
    | { stage: 'choose'; method: TwoFactorMethod }
    | {
          stage: 'totp';
          method: 'totp';
          secret: string;
          qrSvg: string;
          otpauthUrl: string;
      }
    | { stage: 'email'; method: 'email'; maskedEmail: string };

type VerifyAction = 'disable' | 'regen';

type Props = {
    twoFactor: TwoFactorState;
};

function firstError(errors: FieldErrors, key: string): string | undefined {
    return errors[key]?.[0];
}

export function TwoFactorPanel({ twoFactor }: Props) {
    const [flow, setFlow] = useState<SetupFlow | null>(null);
    const [verifyAction, setVerifyAction] = useState<VerifyAction | null>(null);
    const [recoveryCodes, setRecoveryCodes] = useState<string[] | null>(null);
    const [copiedCodes, setCopiedCodes] = useState(false);

    const [selectedMethod, setSelectedMethod] =
        useState<TwoFactorMethod>('totp');
    const [code, setCode] = useState('');
    const [password, setPassword] = useState('');
    const [currentCode, setCurrentCode] = useState('');
    const [verifyPassword, setVerifyPassword] = useState('');
    const [verifyCode, setVerifyCode] = useState('');

    const [errors, setErrors] = useState<FieldErrors>({});
    const [generalError, setGeneralError] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [sendingCode, setSendingCode] = useState(false);
    const [cooldown, setCooldown] = useState(0);

    useEffect(() => {
        if (cooldown <= 0) {
            return;
        }

        const timer = window.setInterval(() => {
            setCooldown((previous) => Math.max(0, previous - 1));
        }, 1000);

        return () => window.clearInterval(timer);
    }, [cooldown]);

    const enabled = twoFactor.enabled;
    const required = twoFactor.required;
    const activeMethod = twoFactor.method;
    const canSendEmailCode =
        (flow?.stage === 'choose' && enabled && activeMethod === 'email') ||
        flow?.stage === 'email' ||
        (verifyAction !== null && activeMethod === 'email');

    const clearMessages = (): void => {
        setErrors({});
        setGeneralError(null);
    };

    const handleApiError = (error: unknown): void => {
        if (error instanceof ApiError) {
            setErrors(error.errors);
            setGeneralError(
                Object.keys(error.errors).length === 0 ? error.message : null,
            );

            return;
        }

        setGeneralError(
            'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
        );
    };

    const reloadTwoFactor = (): void => {
        router.reload({ only: ['twoFactor'] });
    };

    const openSetup = (): void => {
        clearMessages();
        setCode('');
        setPassword('');
        setCurrentCode('');
        setCooldown(twoFactor.resend_after_seconds ?? 0);

        if (
            twoFactor.pending_method === 'totp' &&
            twoFactor.pending_totp !== null
        ) {
            setSelectedMethod('totp');
            setFlow({
                stage: 'totp',
                method: 'totp',
                secret: twoFactor.pending_totp.secret,
                qrSvg: twoFactor.pending_totp.qr_svg,
                otpauthUrl: twoFactor.pending_totp.otpauth_url,
            });

            return;
        }

        if (twoFactor.pending_method === 'email') {
            setSelectedMethod('email');
            setFlow({
                stage: 'email',
                method: 'email',
                maskedEmail: twoFactor.masked_email,
            });

            return;
        }

        const defaultMethod: TwoFactorMethod = enabled
            ? activeMethod === 'totp'
                ? 'email'
                : 'totp'
            : 'totp';

        setSelectedMethod(defaultMethod);
        setFlow({ stage: 'choose', method: defaultMethod });
    };

    const closeSetup = (): void => {
        if (submitting || sendingCode) {
            return;
        }

        const shouldReload = flow !== null && flow.stage !== 'choose';
        setFlow(null);
        clearMessages();
        setCode('');
        setPassword('');
        setCurrentCode('');

        if (shouldReload) {
            reloadTwoFactor();
        }
    };

    const sendEmailCode = async (): Promise<void> => {
        if (sendingCode || cooldown > 0 || !canSendEmailCode) {
            return;
        }

        clearMessages();
        setSendingCode(true);

        try {
            const response = await apiJson<{
                data: { resend_after_seconds: number; message: string };
            }>('/settings/two-factor/email-code', 'POST');

            setCooldown(response.data.resend_after_seconds ?? 60);
            toast.success('Kode verifikasi dikirim ke email.');
        } catch (error) {
            handleApiError(error);
        } finally {
            setSendingCode(false);
        }
    };

    const startSetup = async (
        event: React.FormEvent<HTMLFormElement>,
    ): Promise<void> => {
        event.preventDefault();

        if (submitting) {
            return;
        }

        clearMessages();
        setSubmitting(true);

        try {
            const payload: {
                method: TwoFactorMethod;
                current_password?: string;
                current_code?: string;
            } = { method: selectedMethod };

            if (enabled) {
                payload.current_password = password;
                payload.current_code = currentCode;
            }

            const response = await apiJson<{
                data:
                    | {
                          method: 'totp';
                          secret: string;
                          otpauth_url: string;
                          qr_svg: string;
                      }
                    | {
                          method: 'email';
                          masked_email: string;
                          resend_after_seconds: number;
                      };
            }>('/settings/two-factor/setup', 'POST', payload);

            if (response.data.method === 'totp') {
                setFlow({
                    stage: 'totp',
                    method: 'totp',
                    secret: response.data.secret,
                    qrSvg: response.data.qr_svg,
                    otpauthUrl: response.data.otpauth_url,
                });
            } else {
                setFlow({
                    stage: 'email',
                    method: 'email',
                    maskedEmail: response.data.masked_email,
                });
                setCooldown(response.data.resend_after_seconds ?? 60);
                toast.success('Kode verifikasi dikirim ke email Anda.');
            }

            setPassword('');
            setCurrentCode('');
        } catch (error) {
            handleApiError(error);
        } finally {
            setSubmitting(false);
        }
    };

    const confirmSetup = async (
        event: React.FormEvent<HTMLFormElement>,
    ): Promise<void> => {
        event.preventDefault();

        if (submitting) {
            return;
        }

        clearMessages();
        setSubmitting(true);

        try {
            const response = await apiJson<{
                data: { recovery_codes: string[] };
            }>('/settings/two-factor/confirm', 'POST', { code });

            setFlow(null);
            setCode('');
            setCopiedCodes(false);
            setRecoveryCodes(response.data.recovery_codes);
        } catch (error) {
            handleApiError(error);
        } finally {
            setSubmitting(false);
        }
    };

    const cancelPending = async (): Promise<void> => {
        if (submitting) {
            return;
        }

        clearMessages();
        setSubmitting(true);

        try {
            await apiJson('/settings/two-factor/pending', 'DELETE');
            setFlow(null);
            setCode('');
            setPassword('');
            setCurrentCode('');
            reloadTwoFactor();
        } catch (error) {
            handleApiError(error);
        } finally {
            setSubmitting(false);
        }
    };

    const openVerify = (action: VerifyAction): void => {
        clearMessages();
        setVerifyPassword('');
        setVerifyCode('');
        setCooldown(twoFactor.resend_after_seconds ?? 0);
        setVerifyAction(action);
    };

    const closeVerify = (): void => {
        if (submitting || sendingCode) {
            return;
        }

        setVerifyAction(null);
        clearMessages();
        setVerifyPassword('');
        setVerifyCode('');
    };

    const submitVerify = async (
        event: React.FormEvent<HTMLFormElement>,
    ): Promise<void> => {
        event.preventDefault();

        if (verifyAction === null || submitting) {
            return;
        }

        clearMessages();
        setSubmitting(true);

        try {
            if (verifyAction === 'disable') {
                await apiJson('/settings/two-factor/disable', 'POST', {
                    current_password: verifyPassword,
                    code: verifyCode,
                });

                setVerifyAction(null);
                setVerifyPassword('');
                setVerifyCode('');
                toast.success('Autentikasi dua langkah dinonaktifkan.');
                reloadTwoFactor();

                return;
            }

            const response = await apiJson<{
                data: { recovery_codes: string[] };
            }>('/settings/two-factor/recovery-codes', 'POST', {
                current_password: verifyPassword,
                code: verifyCode,
            });

            setVerifyAction(null);
            setVerifyPassword('');
            setVerifyCode('');
            setCopiedCodes(false);
            setRecoveryCodes(response.data.recovery_codes);
        } catch (error) {
            handleApiError(error);
        } finally {
            setSubmitting(false);
        }
    };

    const closeRecoveryCodes = (): void => {
        setRecoveryCodes(null);
        setCopiedCodes(false);
        reloadTwoFactor();
    };

    const copyRecoveryCodes = async (): Promise<void> => {
        if (recoveryCodes === null) {
            return;
        }

        try {
            await navigator.clipboard.writeText(recoveryCodes.join('\n'));
            setCopiedCodes(true);
            toast.success('Kode pemulihan disalin.');
        } catch {
            toast.error('Gagal menyalin. Salin kode secara manual.');
        }
    };

    const verificationCodeLabel = enabled
        ? activeMethod === 'email'
            ? 'Kode dari email atau recovery code'
            : 'Kode dari authenticator atau recovery code'
        : 'Kode verifikasi';

    return (
        <section className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <h2 className="flex items-center gap-2 text-base font-semibold text-foreground">
                        <ShieldCheck
                            className="size-4 text-primary"
                            aria-hidden="true"
                        />
                        Autentikasi Dua Langkah (2FA)
                    </h2>
                    <p className="max-w-xl text-sm text-muted-foreground">
                        Amankan akun dengan kode verifikasi tambahan saat masuk.
                        Pilih Google Authenticator atau OTP Email saat aktivasi.
                    </p>
                </div>
                {enabled ? (
                    <Badge variant="success">
                        <Check aria-hidden="true" />
                        Aktif
                    </Badge>
                ) : (
                    <Badge variant="outline">Belum aktif</Badge>
                )}
            </div>

            {required && !enabled && (
                <Alert className="border-brand-accent/50 bg-brand-accent/10">
                    <AlertTriangle aria-hidden="true" />
                    <AlertTitle>2FA wajib untuk role Anda</AlertTitle>
                    <AlertDescription>
                        Role Admin dan Manager wajib mengaktifkan autentikasi
                        dua langkah. Aktifkan sekarang untuk mengakses area
                        aplikasi.
                    </AlertDescription>
                </Alert>
            )}

            {enabled ? (
                <div className="space-y-3 rounded-xl border border-border bg-card p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="space-y-0.5">
                            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                Metode aktif
                            </p>
                            <p className="text-sm font-medium text-foreground">
                                {twoFactor.method_label ?? '2FA'}
                            </p>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {twoFactor.recovery_codes_remaining} kode pemulihan
                            tersisa
                        </p>
                    </div>

                    <p className="text-sm text-muted-foreground">
                        Setiap login meminta kode 6 digit dari metode ini.
                        Gunakan kode pemulihan jika perangkat atau email tidak
                        dapat diakses.
                    </p>

                    {required && (
                        <p className="text-xs text-muted-foreground">
                            Role Anda wajib mempertahankan 2FA; metode boleh
                            diganti tetapi tidak dapat dinonaktifkan.
                        </p>
                    )}

                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={openSetup}
                        >
                            <RefreshCw aria-hidden="true" />
                            Ganti Metode
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => openVerify('regen')}
                        >
                            <KeyRound aria-hidden="true" />
                            Buat Ulang Kode Pemulihan
                        </Button>
                        {!required && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                onClick={() => openVerify('disable')}
                            >
                                Nonaktifkan 2FA
                            </Button>
                        )}
                    </div>
                </div>
            ) : (
                <div className="space-y-3 rounded-xl border border-border bg-card p-4">
                    <p className="text-sm text-muted-foreground">
                        Setelah aktif, login meminta kode 6 digit dari metode
                        yang dipilih. Anda juga akan mendapat 8 kode pemulihan
                        sekali pakai.
                    </p>

                    {twoFactor.pending_method !== null && (
                        <Alert className="border-primary/30 bg-primary/5">
                            <ShieldCheck aria-hidden="true" />
                            <AlertTitle>Aktivasi 2FA belum selesai</AlertTitle>
                            <AlertDescription className="space-y-2">
                                <p>
                                    Metode {twoFactor.pending_label ?? ''} sudah
                                    dipilih. Lanjutkan verifikasi untuk
                                    mengaktifkan 2FA.
                                </p>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={openSetup}
                                >
                                    Lanjutkan Aktivasi
                                </Button>
                            </AlertDescription>
                        </Alert>
                    )}

                    {twoFactor.pending_method === null && (
                        <Button type="button" onClick={openSetup}>
                            <ShieldCheck aria-hidden="true" />
                            Aktifkan 2FA
                        </Button>
                    )}
                </div>
            )}

            {/* Dialog aktivasi / ganti metode */}
            <Dialog
                open={flow !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closeSetup();
                    }
                }}
            >
                <DialogContent
                    showCloseButton={!submitting && !sendingCode}
                    className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-lg"
                    onEscapeKeyDown={(event) => {
                        if (submitting || sendingCode) {
                            event.preventDefault();
                        }
                    }}
                    onPointerDownOutside={(event) => {
                        if (submitting || sendingCode) {
                            event.preventDefault();
                        }
                    }}
                >
                    {flow?.stage === 'choose' && (
                        <>
                            <DialogHeader>
                                <DialogTitle>
                                    {enabled
                                        ? 'Ganti Metode 2FA'
                                        : 'Aktifkan 2FA'}
                                </DialogTitle>
                                <DialogDescription>
                                    {enabled
                                        ? `Metode aktif saat ini: ${twoFactor.method_label ?? '2FA'}. Verifikasi metode aktif untuk mengganti.`
                                        : 'Pilih metode verifikasi yang ingin digunakan setiap login.'}
                                </DialogDescription>
                            </DialogHeader>

                            <form
                                onSubmit={(event) => void startSetup(event)}
                                className="space-y-4"
                                noValidate
                            >
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {(
                                        [
                                            {
                                                value: 'totp',
                                                title: 'Google Authenticator',
                                                description:
                                                    'Scan QR code, lalu masukkan kode 6 digit dari aplikasi authenticator.',
                                                icon: Smartphone,
                                            },
                                            {
                                                value: 'email',
                                                title: 'OTP Email',
                                                description: `Kode dikirim ke ${twoFactor.masked_email} setiap login.`,
                                                icon: Mail,
                                            },
                                        ] as const
                                    ).map((option) => {
                                        const isActive =
                                            enabled &&
                                            activeMethod === option.value;
                                        const selected =
                                            selectedMethod === option.value;
                                        const Icon = option.icon;

                                        return (
                                            <button
                                                key={option.value}
                                                type="button"
                                                aria-pressed={selected}
                                                disabled={
                                                    isActive || submitting
                                                }
                                                onClick={() => {
                                                    setSelectedMethod(
                                                        option.value,
                                                    );
                                                    clearMessages();
                                                }}
                                                className={`flex flex-col gap-1 rounded-xl border p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-60 ${
                                                    selected
                                                        ? 'border-primary bg-primary/5 ring-2 ring-primary/20'
                                                        : 'border-border hover:bg-muted/40'
                                                }`}
                                            >
                                                <span className="flex items-center gap-2 text-sm font-medium text-foreground">
                                                    <Icon
                                                        className="size-4 text-primary"
                                                        aria-hidden="true"
                                                    />
                                                    {option.title}
                                                    {isActive && (
                                                        <Badge variant="secondary">
                                                            Aktif
                                                        </Badge>
                                                    )}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {option.description}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                                {firstError(errors, 'method') && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {firstError(errors, 'method')}
                                    </p>
                                )}

                                {enabled && (
                                    <div className="space-y-3 rounded-lg border border-border bg-muted/20 p-3">
                                        <p className="text-xs font-medium text-muted-foreground">
                                            Verifikasi metode aktif (
                                            {twoFactor.method_label ?? '2FA'})
                                        </p>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="two-factor-switch-password">
                                                Password saat ini
                                            </Label>
                                            <PasswordInput
                                                id="two-factor-switch-password"
                                                name="current_password"
                                                value={password}
                                                onChange={(event) => {
                                                    setPassword(
                                                        event.target.value,
                                                    );
                                                    setErrors((previous) => {
                                                        const next = {
                                                            ...previous,
                                                        };
                                                        delete next.current_password;
                                                        return next;
                                                    });
                                                }}
                                                autoComplete="current-password"
                                                placeholder="Password saat ini"
                                                disabled={submitting}
                                                aria-invalid={
                                                    firstError(
                                                        errors,
                                                        'current_password',
                                                    )
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                            {firstError(
                                                errors,
                                                'current_password',
                                            ) && (
                                                <p
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {firstError(
                                                        errors,
                                                        'current_password',
                                                    )}
                                                </p>
                                            )}
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="two-factor-switch-code">
                                                {activeMethod === 'email'
                                                    ? 'Kode dari email atau recovery code'
                                                    : 'Kode dari authenticator atau recovery code'}
                                            </Label>
                                            <Input
                                                id="two-factor-switch-code"
                                                name="current_code"
                                                value={currentCode}
                                                onChange={(event) => {
                                                    setCurrentCode(
                                                        event.target.value,
                                                    );
                                                    setErrors((previous) => {
                                                        const next = {
                                                            ...previous,
                                                        };
                                                        delete next.current_code;
                                                        return next;
                                                    });
                                                }}
                                                autoComplete="one-time-code"
                                                placeholder="6 digit atau recovery code"
                                                maxLength={64}
                                                disabled={submitting}
                                                aria-invalid={
                                                    firstError(
                                                        errors,
                                                        'current_code',
                                                    )
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                            {firstError(
                                                errors,
                                                'current_code',
                                            ) && (
                                                <p
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {firstError(
                                                        errors,
                                                        'current_code',
                                                    )}
                                                </p>
                                            )}
                                        </div>

                                        {activeMethod === 'email' && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    void sendEmailCode()
                                                }
                                                disabled={
                                                    sendingCode || cooldown > 0
                                                }
                                            >
                                                {sendingCode ? (
                                                    <Loader2
                                                        className="animate-spin"
                                                        aria-hidden="true"
                                                    />
                                                ) : (
                                                    <Mail aria-hidden="true" />
                                                )}
                                                {cooldown > 0
                                                    ? `Kirim kode ke email (${cooldown} detik)`
                                                    : 'Kirim kode ke email'}
                                            </Button>
                                        )}
                                    </div>
                                )}

                                {generalError && (
                                    <p
                                        role="alert"
                                        className="rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                                    >
                                        {generalError}
                                    </p>
                                )}

                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={closeSetup}
                                        disabled={submitting || sendingCode}
                                    >
                                        Batal
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={submitting || sendingCode}
                                    >
                                        {submitting && (
                                            <Loader2
                                                className="animate-spin"
                                                aria-hidden="true"
                                            />
                                        )}
                                        {submitting
                                            ? 'Memproses...'
                                            : 'Lanjutkan'}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </>
                    )}

                    {flow?.stage === 'totp' && (
                        <>
                            <DialogHeader>
                                <DialogTitle>
                                    Atur Google Authenticator
                                </DialogTitle>
                                <DialogDescription>
                                    Scan QR code di bawah dengan Google
                                    Authenticator, lalu masukkan kode 6 digit
                                    yang muncul.
                                </DialogDescription>
                            </DialogHeader>

                            <form
                                onSubmit={(event) => void confirmSetup(event)}
                                className="space-y-4"
                                noValidate
                            >
                                <div className="flex flex-col items-center gap-2 rounded-xl border border-border bg-card p-4">
                                    <div
                                        className="w-full max-w-[240px] overflow-hidden rounded-lg border border-border bg-white p-2 [&_svg]:h-auto [&_svg]:w-full"
                                        dangerouslySetInnerHTML={{
                                            __html: flow.qrSvg,
                                        }}
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        Tidak dapat scan? Masukkan kode manual:
                                    </p>
                                    <code className="max-w-full rounded-md bg-muted px-2 py-1 text-xs break-all text-foreground select-all">
                                        {flow.secret}
                                    </code>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="two-factor-totp-code">
                                        Kode 6 digit
                                    </Label>
                                    <Input
                                        id="two-factor-totp-code"
                                        name="code"
                                        value={code}
                                        onChange={(event) => {
                                            setCode(event.target.value);
                                            setErrors((previous) => {
                                                const next = { ...previous };
                                                delete next.code;
                                                return next;
                                            });
                                        }}
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        placeholder="123456"
                                        maxLength={6}
                                        autoFocus
                                        disabled={submitting}
                                        aria-invalid={
                                            firstError(errors, 'code')
                                                ? true
                                                : undefined
                                        }
                                    />
                                    {firstError(errors, 'code') && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {firstError(errors, 'code')}
                                        </p>
                                    )}
                                </div>

                                {generalError && (
                                    <p
                                        role="alert"
                                        className="rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                                    >
                                        {generalError}
                                    </p>
                                )}

                                <DialogFooter className="gap-2 sm:justify-between">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => void cancelPending()}
                                        disabled={submitting}
                                    >
                                        Batalkan Aktivasi
                                    </Button>
                                    <div className="flex items-center gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={submitting}
                                            >
                                                Tutup
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            type="submit"
                                            disabled={submitting}
                                        >
                                            {submitting && (
                                                <Loader2
                                                    className="animate-spin"
                                                    aria-hidden="true"
                                                />
                                            )}
                                            {submitting
                                                ? 'Memverifikasi...'
                                                : 'Aktifkan 2FA'}
                                        </Button>
                                    </div>
                                </DialogFooter>
                            </form>
                        </>
                    )}

                    {flow?.stage === 'email' && (
                        <>
                            <DialogHeader>
                                <DialogTitle>Verifikasi OTP Email</DialogTitle>
                                <DialogDescription>
                                    Kode 6 digit telah dikirim ke{' '}
                                    {flow.maskedEmail}. Kode berlaku 5 menit.
                                </DialogDescription>
                            </DialogHeader>

                            <form
                                onSubmit={(event) => void confirmSetup(event)}
                                className="space-y-4"
                                noValidate
                            >
                                <div className="space-y-1.5">
                                    <Label htmlFor="two-factor-email-code">
                                        Kode dari email
                                    </Label>
                                    <Input
                                        id="two-factor-email-code"
                                        name="code"
                                        value={code}
                                        onChange={(event) => {
                                            setCode(event.target.value);
                                            setErrors((previous) => {
                                                const next = { ...previous };
                                                delete next.code;
                                                return next;
                                            });
                                        }}
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        placeholder="123456"
                                        maxLength={6}
                                        autoFocus
                                        disabled={submitting}
                                        aria-invalid={
                                            firstError(errors, 'code')
                                                ? true
                                                : undefined
                                        }
                                    />
                                    {firstError(errors, 'code') && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {firstError(errors, 'code')}
                                        </p>
                                    )}
                                </div>

                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => void sendEmailCode()}
                                    disabled={sendingCode || cooldown > 0}
                                >
                                    {sendingCode ? (
                                        <Loader2
                                            className="animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : (
                                        <RefreshCw aria-hidden="true" />
                                    )}
                                    {cooldown > 0
                                        ? `Kirim ulang kode (${cooldown} detik)`
                                        : 'Kirim ulang kode ke email'}
                                </Button>

                                {generalError && (
                                    <p
                                        role="alert"
                                        className="rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                                    >
                                        {generalError}
                                    </p>
                                )}

                                <DialogFooter className="gap-2 sm:justify-between">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => void cancelPending()}
                                        disabled={submitting}
                                    >
                                        Batalkan Aktivasi
                                    </Button>
                                    <div className="flex items-center gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={submitting}
                                            >
                                                Tutup
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            type="submit"
                                            disabled={submitting}
                                        >
                                            {submitting && (
                                                <Loader2
                                                    className="animate-spin"
                                                    aria-hidden="true"
                                                />
                                            )}
                                            {submitting
                                                ? 'Memverifikasi...'
                                                : 'Aktifkan 2FA'}
                                        </Button>
                                    </div>
                                </DialogFooter>
                            </form>
                        </>
                    )}
                </DialogContent>
            </Dialog>

            {/* Dialog nonaktifkan / buat ulang recovery codes */}
            <Dialog
                open={verifyAction !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closeVerify();
                    }
                }}
            >
                <DialogContent
                    showCloseButton={!submitting && !sendingCode}
                    onEscapeKeyDown={(event) => {
                        if (submitting || sendingCode) {
                            event.preventDefault();
                        }
                    }}
                    onPointerDownOutside={(event) => {
                        if (submitting || sendingCode) {
                            event.preventDefault();
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>
                            {verifyAction === 'disable'
                                ? 'Nonaktifkan 2FA?'
                                : 'Buat Ulang Kode Pemulihan'}
                        </DialogTitle>
                        <DialogDescription>
                            {verifyAction === 'disable'
                                ? 'Setelah dinonaktifkan, login hanya memakai email dan password. Verifikasi password dan kode 2FA aktif.'
                                : 'Kode pemulihan lama akan diganti dengan 8 kode baru. Verifikasi password dan kode 2FA aktif.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={(event) => void submitVerify(event)}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="two-factor-verify-password">
                                Password saat ini
                            </Label>
                            <PasswordInput
                                id="two-factor-verify-password"
                                name="current_password"
                                value={verifyPassword}
                                onChange={(event) => {
                                    setVerifyPassword(event.target.value);
                                    setErrors((previous) => {
                                        const next = { ...previous };
                                        delete next.current_password;
                                        return next;
                                    });
                                }}
                                autoComplete="current-password"
                                placeholder="Password saat ini"
                                disabled={submitting}
                                aria-invalid={
                                    firstError(errors, 'current_password')
                                        ? true
                                        : undefined
                                }
                            />
                            {firstError(errors, 'current_password') && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {firstError(errors, 'current_password')}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="two-factor-verify-code">
                                {verificationCodeLabel}
                            </Label>
                            <Input
                                id="two-factor-verify-code"
                                name="code"
                                value={verifyCode}
                                onChange={(event) => {
                                    setVerifyCode(event.target.value);
                                    setErrors((previous) => {
                                        const next = { ...previous };
                                        delete next.code;
                                        return next;
                                    });
                                }}
                                autoComplete="one-time-code"
                                placeholder="6 digit atau recovery code"
                                maxLength={64}
                                disabled={submitting}
                                aria-invalid={
                                    firstError(errors, 'code')
                                        ? true
                                        : undefined
                                }
                            />
                            {firstError(errors, 'code') && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {firstError(errors, 'code')}
                                </p>
                            )}
                        </div>

                        {activeMethod === 'email' && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => void sendEmailCode()}
                                disabled={sendingCode || cooldown > 0}
                            >
                                {sendingCode ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <Mail aria-hidden="true" />
                                )}
                                {cooldown > 0
                                    ? `Kirim kode ke email (${cooldown} detik)`
                                    : 'Kirim kode ke email'}
                            </Button>
                        )}

                        {generalError && (
                            <p
                                role="alert"
                                className="rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                            >
                                {generalError}
                            </p>
                        )}
                        {firstError(errors, 'two_factor') && (
                            <p
                                role="alert"
                                className="rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                            >
                                {firstError(errors, 'two_factor')}
                            </p>
                        )}

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={closeVerify}
                                disabled={submitting || sendingCode}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                variant={
                                    verifyAction === 'disable'
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={submitting || sendingCode}
                            >
                                {submitting && (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                )}
                                {submitting
                                    ? 'Memproses...'
                                    : verifyAction === 'disable'
                                      ? 'Nonaktifkan 2FA'
                                      : 'Buat Ulang Kode'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Tampilkan recovery codes sekali saja */}
            <Dialog
                open={recoveryCodes !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closeRecoveryCodes();
                    }
                }}
            >
                <DialogContent
                    showCloseButton={false}
                    onEscapeKeyDown={(event) => event.preventDefault()}
                    onPointerDownOutside={(event) => event.preventDefault()}
                    onInteractOutside={(event) => event.preventDefault()}
                >
                    <DialogHeader>
                        <DialogTitle>Simpan Kode Pemulihan 2FA</DialogTitle>
                        <DialogDescription>
                            Kode ini hanya ditampilkan sekali. Simpan di tempat
                            aman. Setiap kode hanya dapat digunakan satu kali
                            untuk masuk jika perangkat atau email tidak dapat
                            diakses.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid grid-cols-2 gap-2 rounded-lg border border-border bg-muted/30 p-3 font-mono text-sm">
                        {recoveryCodes?.map((recoveryCode) => (
                            <span
                                key={recoveryCode}
                                className="rounded-md bg-card px-2 py-1 text-center text-foreground select-all"
                            >
                                {recoveryCode}
                            </span>
                        ))}
                    </div>

                    <DialogFooter className="gap-2 sm:justify-between">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => void copyRecoveryCodes()}
                        >
                            {copiedCodes ? (
                                <Check aria-hidden="true" />
                            ) : (
                                <Copy aria-hidden="true" />
                            )}
                            {copiedCodes ? 'Tersalin' : 'Salin Semua'}
                        </Button>
                        <Button type="button" onClick={closeRecoveryCodes}>
                            Saya Sudah Menyimpan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
