import { Head, Link, useForm } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Loader2 } from 'lucide-react';
import PasswordInput from '@/components/password-input';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Props = {
    valid: boolean;
    token: string;
    name: string | null;
    email: string | null;
    role_name: string | null;
    message: string | null;
};

type InvitationFormData = {
    password: string;
    password_confirmation: string;
};

export default function AcceptInvitation({
    valid,
    token,
    name,
    email,
    role_name,
    message,
}: Props) {
    const form = useForm<InvitationFormData>({
        password: '',
        password_confirmation: '',
    });

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        form.post(`/invitation/${token}`, {
            onSuccess: () => {
                form.reset('password', 'password_confirmation');
            },
        });
    };

    return (
        <>
            <Head title="Aktivasi Akun" />

            {!valid ? (
                <div className="space-y-6">
                    <Alert variant="destructive">
                        <AlertCircle aria-hidden="true" />
                        <AlertTitle>Undangan tidak valid</AlertTitle>
                        <AlertDescription>
                            {message ??
                                'Tautan undangan tidak valid atau sudah kedaluwarsa. Minta Admin mengirim ulang undangan.'}
                        </AlertDescription>
                    </Alert>

                    <div className="space-y-2 text-center text-sm text-muted-foreground">
                        <p>
                            Sudah punya password?{' '}
                            <Link
                                href="/login"
                                className="font-medium text-foreground underline underline-offset-4"
                            >
                                Masuk di sini
                            </Link>
                        </p>
                    </div>
                </div>
            ) : (
                <div className="space-y-6">
                    <Alert className="border-primary/30 bg-primary/5">
                        <CheckCircle2 aria-hidden="true" />
                        <AlertTitle>Undangan diterima</AlertTitle>
                        <AlertDescription className="space-y-1 text-muted-foreground">
                            <p>
                                Halo{' '}
                                <strong className="text-foreground">
                                    {name}
                                </strong>
                                , Anda diundang bergabung sebagai{' '}
                                <strong className="text-foreground">
                                    {role_name ?? 'Pengguna'}
                                </strong>
                                .
                            </p>
                            {email && (
                                <p>
                                    Email akun:{' '}
                                    <strong className="text-foreground">
                                        {email}
                                    </strong>
                                </p>
                            )}
                        </AlertDescription>
                    </Alert>

                    <form onSubmit={submit} className="grid gap-5" noValidate>
                        <div className="grid gap-2">
                            <Label htmlFor="password">Password Baru</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                value={form.data.password}
                                onChange={(event) => {
                                    form.setData(
                                        'password',
                                        event.target.value,
                                    );
                                    form.clearErrors('password');
                                }}
                                autoComplete="new-password"
                                autoFocus
                                placeholder="Buat password"
                                required
                                disabled={form.processing}
                                aria-invalid={
                                    form.errors.password ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.password
                                        ? 'password-error'
                                        : 'password-hint'
                                }
                            />
                            <p
                                id="password-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Minimal 8 karakter. Gunakan password yang kuat
                                dan tidak dipakai di aplikasi lain.
                            </p>
                            {form.errors.password && (
                                <p
                                    id="password-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.password}
                                </p>
                            )}
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Konfirmasi Password
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                value={form.data.password_confirmation}
                                onChange={(event) => {
                                    form.setData(
                                        'password_confirmation',
                                        event.target.value,
                                    );
                                    form.clearErrors('password_confirmation');
                                }}
                                autoComplete="new-password"
                                placeholder="Ulangi password baru"
                                required
                                disabled={form.processing}
                                aria-invalid={
                                    form.errors.password_confirmation
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    form.errors.password_confirmation
                                        ? 'password-confirmation-error'
                                        : undefined
                                }
                            />
                            {form.errors.password_confirmation && (
                                <p
                                    id="password-confirmation-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.password_confirmation}
                                </p>
                            )}
                        </div>

                        <Button
                            type="submit"
                            className="mt-1 w-full"
                            disabled={form.processing}
                            data-test="accept-invitation-button"
                        >
                            {form.processing && (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {form.processing
                                ? 'Menyimpan...'
                                : 'Buat Password & Aktifkan Akun'}
                        </Button>
                    </form>

                    <div className="text-center text-sm text-muted-foreground">
                        Sudah punya password?{' '}
                        <Link
                            href="/login"
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            Masuk di sini
                        </Link>
                    </div>
                </div>
            )}
        </>
    );
}

AcceptInvitation.layout = {
    title: 'Aktivasi Akun',
    description: 'Buat password untuk mulai menggunakan Form Builder Almira',
};
