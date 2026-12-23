import { useForm } from '@inertiajs/react';
import { AlertCircle, Info, Loader2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    NETWORK_ERROR_MESSAGE,
    friendlyHttpStatusMessage,
} from '@/lib/inertia-errors';
import type { AdminUserListItem, RoleOption } from '@/types';

export type UserFormMode = 'create' | 'edit';

type UserFormPayload = {
    name: string;
    email: string;
    role_id: string;
    is_active: boolean;
};

type FieldName = keyof UserFormPayload;

type Props = {
    open: boolean;
    mode: UserFormMode;
    user: AdminUserListItem | null;
    roles: RoleOption[];
    currentUserId: number | null;
    onOpenChange: (open: boolean) => void;
};

const FIELD_ORDER: FieldName[] = ['name', 'email', 'role_id', 'is_active'];

const FIELD_IDS: Record<FieldName, string> = {
    name: 'user-name',
    email: 'user-email',
    role_id: 'user-role',
    is_active: 'user-is-active',
};

const KNOWN_FIELDS = new Set<string>(FIELD_ORDER);
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function focusField(field: FieldName): void {
    window.requestAnimationFrame(() => {
        const element = document.getElementById(FIELD_IDS[field]);

        if (element instanceof HTMLElement) {
            element.focus({ preventScroll: true });
            element.scrollIntoView({ block: 'nearest' });
        }
    });
}

function focusFirstError(errors: Record<string, unknown>): void {
    const firstField = FIELD_ORDER.find((field) => {
        const value = errors[field];

        return typeof value === 'string'
            ? value.trim() !== ''
            : Array.isArray(value) && value.length > 0;
    });

    if (firstField) {
        focusField(firstField);

        return;
    }

    window.requestAnimationFrame(() => {
        const alert = document.getElementById('user-form-alert');

        if (alert instanceof HTMLElement) {
            alert.focus();
        }
    });
}

export function UserFormDialog({
    open,
    mode,
    user,
    roles,
    currentUserId,
    onOpenChange,
}: Props) {
    const isEdit = mode === 'edit' && user !== null;
    const isSelf =
        isEdit &&
        user !== null &&
        currentUserId !== null &&
        user.id === currentUserId;

    const defaultRoleId =
        roles.find((role) => role.slug === 'cs')?.id ?? roles[0]?.id ?? null;

    const form = useForm<UserFormPayload>(() => ({
        name: user?.name ?? '',
        email: user?.email ?? '',
        role_id:
            user?.role?.id !== undefined
                ? String(user.role.id)
                : defaultRoleId !== null
                  ? String(defaultRoleId)
                  : '',
        is_active: user?.is_active ?? true,
    }));

    const clearFieldError = (field: FieldName): void => {
        if (form.errors[field]) {
            form.clearErrors(field);
        }
    };

    const validateClient = (): Partial<Record<FieldName, string>> => {
        const errors: Partial<Record<FieldName, string>> = {};
        const name = form.data.name.trim();
        const email = form.data.email.trim();

        if (name === '') {
            errors.name = 'Nama wajib diisi.';
        } else if (name.length > 255) {
            errors.name = 'Nama maksimal 255 karakter.';
        }

        if (email === '') {
            errors.email = 'Email wajib diisi.';
        } else if (!EMAIL_PATTERN.test(email)) {
            errors.email = 'Format email tidak valid.';
        }

        if (
            form.data.role_id === '' ||
            !roles.some((role) => String(role.id) === form.data.role_id)
        ) {
            errors.role_id = 'Role wajib dipilih.';
        }

        return errors;
    };

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        const clientErrors = validateClient();

        if (Object.keys(clientErrors).length > 0) {
            form.clearErrors();

            for (const field of FIELD_ORDER) {
                const message = clientErrors[field];

                if (message) {
                    form.setError(field, message);
                }
            }

            const firstField = FIELD_ORDER.find((field) =>
                Boolean(clientErrors[field]),
            );

            if (firstField) {
                focusField(firstField);
            }

            return;
        }

        form.clearErrors();

        const options = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
            onError: (errors: Record<string, unknown>) => {
                focusFirstError(errors);
            },
            onNetworkError: () => {
                toast.error(NETWORK_ERROR_MESSAGE);

                return false;
            },
            onHttpException: (response: { status: number }) => {
                toast.error(friendlyHttpStatusMessage(response.status));

                return false;
            },
        };

        form.transform((data) => ({
            name: data.name.trim(),
            email: data.email.trim(),
            role_id: Number(data.role_id),
            is_active: data.is_active,
        }));

        if (isEdit && user) {
            form.put(`/admin/users/${user.id}`, options);

            return;
        }

        form.post('/admin/users', options);
    };

    const handleOpenChange = (nextOpen: boolean): void => {
        if (form.processing) {
            return;
        }

        onOpenChange(nextOpen);
    };

    const guardMessages = [form.errors.role_id, form.errors.is_active].filter(
        (message): message is string =>
            typeof message === 'string' && message.trim() !== '',
    );
    const extraErrors = Object.entries(form.errors).reduce<string[]>(
        (messages, [key, value]) => {
            if (KNOWN_FIELDS.has(key)) {
                return messages;
            }

            if (typeof value === 'string' && value.trim() !== '') {
                messages.push(value);
            }

            return messages;
        },
        [],
    );
    const alertMessages = [...guardMessages, ...extraErrors];

    const pendingInvitation =
        isEdit && user !== null && user.invitation_status !== 'active';

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent
                showCloseButton={!form.processing}
                className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-lg"
                onEscapeKeyDown={(event) => {
                    if (form.processing) {
                        event.preventDefault();
                    }
                }}
                onPointerDownOutside={(event) => {
                    if (form.processing) {
                        event.preventDefault();
                    }
                }}
                onInteractOutside={(event) => {
                    if (form.processing) {
                        event.preventDefault();
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle>
                        {isEdit ? 'Edit Pengguna' : 'Tambah Pengguna'}
                    </DialogTitle>
                    <DialogDescription>
                        {isEdit && user
                            ? `Perbarui data akun ${user.name}.`
                            : 'Buat akun staf internal baru. Pengguna akan membuat password sendiri melalui email undangan.'}
                    </DialogDescription>
                </DialogHeader>

                {isEdit && (
                    <Alert className="border-primary/30 bg-primary/5 text-foreground [&>svg]:text-primary">
                        <Info aria-hidden="true" />
                        <AlertTitle>
                            {isSelf
                                ? 'Proteksi akun sendiri'
                                : 'Proteksi Admin'}
                        </AlertTitle>
                        <AlertDescription className="text-muted-foreground">
                            {isSelf
                                ? 'Anda tidak dapat menonaktifkan atau mengubah role akun sendiri. Minimal satu Admin aktif harus tersisa.'
                                : 'Minimal satu Admin aktif harus tersisa. Admin tidak dapat menonaktifkan atau menurunkan role akun sendiri.'}
                        </AlertDescription>
                    </Alert>
                )}

                {alertMessages.length > 0 && (
                    <Alert
                        id="user-form-alert"
                        tabIndex={-1}
                        variant="destructive"
                        className="outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    >
                        <AlertCircle aria-hidden="true" />
                        <AlertTitle>
                            {isEdit
                                ? 'Perubahan pengguna ditolak'
                                : 'Pengguna gagal dibuat'}
                        </AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc space-y-1 pl-4 text-xs">
                                {alertMessages.map((message, index) => (
                                    <li key={`${index}-${message}`}>
                                        {message}
                                    </li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}

                <form
                    id="user-form"
                    onSubmit={submit}
                    className="space-y-4"
                    noValidate
                >
                    <div className="space-y-1.5">
                        <Label htmlFor={FIELD_IDS.name}>
                            Nama
                            <span
                                className="ml-0.5 text-destructive"
                                aria-hidden="true"
                            >
                                *
                            </span>
                        </Label>
                        <Input
                            id={FIELD_IDS.name}
                            name="name"
                            value={form.data.name}
                            onChange={(event) => {
                                form.setData('name', event.target.value);
                                clearFieldError('name');
                            }}
                            placeholder="Nama lengkap staf"
                            autoComplete="name"
                            autoFocus
                            maxLength={255}
                            required
                            disabled={form.processing}
                            aria-invalid={form.errors.name ? true : undefined}
                            aria-describedby={
                                form.errors.name
                                    ? `${FIELD_IDS.name}-error`
                                    : undefined
                            }
                        />
                        <InputError
                            id={`${FIELD_IDS.name}-error`}
                            message={form.errors.name}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor={FIELD_IDS.email}>
                            Email
                            <span
                                className="ml-0.5 text-destructive"
                                aria-hidden="true"
                            >
                                *
                            </span>
                        </Label>
                        <Input
                            id={FIELD_IDS.email}
                            name="email"
                            type="email"
                            value={form.data.email}
                            onChange={(event) => {
                                form.setData('email', event.target.value);
                                clearFieldError('email');
                            }}
                            placeholder="nama@almira.co.id"
                            autoComplete="email"
                            maxLength={255}
                            required
                            disabled={form.processing}
                            aria-invalid={form.errors.email ? true : undefined}
                            aria-describedby={
                                form.errors.email
                                    ? `${FIELD_IDS.email}-error`
                                    : undefined
                            }
                        />
                        <InputError
                            id={`${FIELD_IDS.email}-error`}
                            message={form.errors.email}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor={FIELD_IDS.role_id}>
                            Role
                            <span
                                className="ml-0.5 text-destructive"
                                aria-hidden="true"
                            >
                                *
                            </span>
                        </Label>
                        <Select
                            value={form.data.role_id}
                            onValueChange={(value) => {
                                form.setData('role_id', value);
                                clearFieldError('role_id');
                            }}
                            disabled={form.processing || roles.length === 0}
                        >
                            <SelectTrigger
                                id={FIELD_IDS.role_id}
                                className="w-full"
                                aria-invalid={
                                    form.errors.role_id ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.role_id
                                        ? `${FIELD_IDS.role_id}-error`
                                        : undefined
                                }
                            >
                                <SelectValue placeholder="Pilih role" />
                            </SelectTrigger>
                            <SelectContent>
                                {roles.map((role) => (
                                    <SelectItem
                                        key={role.id}
                                        value={String(role.id)}
                                    >
                                        {role.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-xs text-muted-foreground">
                            Hak akses pengguna mengikuti permission role yang
                            dipilih.
                        </p>
                        <InputError
                            id={`${FIELD_IDS.role_id}-error`}
                            message={form.errors.role_id}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <div className="flex items-start gap-3 rounded-lg border border-border bg-card p-3">
                            <Checkbox
                                id={FIELD_IDS.is_active}
                                checked={form.data.is_active}
                                onCheckedChange={(checked) => {
                                    form.setData('is_active', checked === true);
                                    clearFieldError('is_active');
                                }}
                                disabled={form.processing}
                                aria-invalid={
                                    form.errors.is_active ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.is_active
                                        ? `${FIELD_IDS.is_active}-error ${FIELD_IDS.is_active}-hint`
                                        : `${FIELD_IDS.is_active}-hint`
                                }
                                className="mt-0.5"
                            />
                            <div className="space-y-0.5">
                                <Label
                                    htmlFor={FIELD_IDS.is_active}
                                    className="font-medium"
                                >
                                    Status Aktif
                                </Label>
                                <p
                                    id={`${FIELD_IDS.is_active}-hint`}
                                    className="text-xs text-muted-foreground"
                                >
                                    {form.data.is_active
                                        ? 'Pengguna aktif dapat masuk setelah membuat password.'
                                        : 'Pengguna nonaktif tidak dapat masuk dan tidak dikirimi undangan.'}
                                </p>
                            </div>
                        </div>
                        <InputError
                            id={`${FIELD_IDS.is_active}-error`}
                            message={form.errors.is_active}
                        />
                    </div>

                    {!isEdit && (
                        <Alert className="border-primary/25 bg-primary/5">
                            <Info aria-hidden="true" />
                            <AlertTitle>Undangan lewat email</AlertTitle>
                            <AlertDescription className="text-muted-foreground">
                                {form.data.is_active
                                    ? 'Simpan untuk mengirim email undangan berisi tautan membuat password. Tautan berlaku 72 jam dan hanya dapat digunakan sekali.'
                                    : 'Akun dibuat nonaktif tanpa email undangan. Aktifkan akun nanti untuk mengirim undangan.'}
                            </AlertDescription>
                        </Alert>
                    )}

                    {pendingInvitation && (
                        <Alert className="border-primary/25 bg-primary/5">
                            <Info aria-hidden="true" />
                            <AlertTitle>
                                Pengguna belum membuat password
                            </AlertTitle>
                            <AlertDescription className="text-muted-foreground">
                                Mengubah email atau role, atau mengaktifkan
                                kembali akun, akan mengirim undangan baru.
                                Menonaktifkan akun membatalkan undangan yang
                                masih berlaku.
                            </AlertDescription>
                        </Alert>
                    )}
                </form>

                <DialogFooter>
                    <DialogClose asChild>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                        >
                            Batal
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        form="user-form"
                        disabled={form.processing || roles.length === 0}
                    >
                        {form.processing && (
                            <Loader2
                                className="animate-spin"
                                aria-hidden="true"
                            />
                        )}
                        {form.processing ? 'Menyimpan...' : 'Simpan'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
