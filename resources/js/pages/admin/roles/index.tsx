import { Head, router, useForm } from '@inertiajs/react';
import { Lock, Loader2, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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
import { Textarea } from '@/components/ui/textarea';
import { flattenInertiaErrors } from '@/lib/inertia-errors';
import type {
    AdminRoleItem,
    AdminRolesIndexProps,
    PermissionDefinition,
} from '@/types';

type RoleFormData = {
    name: string;
    description: string;
    permissions: string[];
};

type PermissionGroup = {
    name: string;
    permissions: PermissionDefinition[];
};

export default function AdminRolesIndex({
    roles: rolesProp,
    permissions: permissionsProp,
}: AdminRolesIndexProps) {
    const roles = rolesProp ?? [];
    const permissions = permissionsProp ?? [];

    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<AdminRoleItem | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<AdminRoleItem | null>(
        null,
    );
    const [deleting, setDeleting] = useState(false);
    const [deleteErrors, setDeleteErrors] = useState<string[]>([]);

    const form = useForm<RoleFormData>({
        name: '',
        description: '',
        permissions: [],
    });

    const permissionLabels = useMemo(() => {
        const map = new Map<string, string>();

        for (const permission of permissions) {
            map.set(permission.key, permission.label);
        }

        return map;
    }, [permissions]);

    const permissionGroups = useMemo<PermissionGroup[]>(() => {
        const groups = new Map<string, PermissionDefinition[]>();

        for (const permission of permissions) {
            const existing = groups.get(permission.group) ?? [];
            existing.push(permission);
            groups.set(permission.group, existing);
        }

        return Array.from(groups.entries()).map(([name, items]) => ({
            name,
            permissions: items,
        }));
    }, [permissions]);

    const openCreate = (): void => {
        form.clearErrors();
        form.setData({
            name: '',
            description: '',
            permissions: [],
        });
        setEditing(null);
        setDialogOpen(true);
    };

    const openEdit = (role: AdminRoleItem): void => {
        form.clearErrors();
        form.setData({
            name: role.name,
            description: role.description ?? '',
            permissions: [...role.permissions],
        });
        setEditing(role);
        setDialogOpen(true);
    };

    const closeDialog = (): void => {
        if (form.processing) {
            return;
        }

        setDialogOpen(false);
        setEditing(null);
        form.clearErrors();
    };

    const togglePermission = (key: string, checked: boolean): void => {
        const current = form.data.permissions;
        const next = checked
            ? current.includes(key)
                ? current
                : [...current, key]
            : current.filter((permission) => permission !== key);

        form.setData('permissions', next);
        form.clearErrors('permissions');
    };

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        if (form.data.name.trim() === '') {
            form.setError('name', 'Nama role wajib diisi.');

            return;
        }

        form.clearErrors();
        form.transform((data) => ({
            name: data.name.trim(),
            description: data.description.trim(),
            permissions: data.permissions,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setDialogOpen(false);
                setEditing(null);
                form.reset();
            },
        };

        if (editing) {
            form.put(`/admin/roles/${editing.id}`, options);

            return;
        }

        form.post('/admin/roles', options);
    };

    const confirmDelete = (): void => {
        if (!deleteTarget || deleting) {
            return;
        }

        setDeleting(true);
        setDeleteErrors([]);

        router.delete(`/admin/roles/${deleteTarget.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteTarget(null);
                setDeleteErrors([]);
            },
            onError: (raw) => {
                const messages = flattenInertiaErrors(
                    raw as unknown as Record<string, unknown>,
                );
                setDeleteErrors(
                    messages.length > 0
                        ? messages
                        : ['Gagal menghapus role. Silakan coba lagi.'],
                );
            },
            onFinish: () => {
                setDeleting(false);
            },
        });
    };

    const columns: DataTableColumn<AdminRoleItem>[] = [
        {
            key: 'name',
            header: 'Role',
            render: (row) => (
                <div className="min-w-0 space-y-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="font-medium text-foreground">
                            {row.name}
                        </span>
                        {row.is_system && (
                            <Badge variant="secondary">
                                <Lock aria-hidden="true" />
                                Sistem
                            </Badge>
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">{row.slug}</p>
                    {row.description && (
                        <p className="max-w-sm text-sm text-muted-foreground">
                            {row.description}
                        </p>
                    )}
                </div>
            ),
        },
        {
            key: 'users_count',
            header: 'Pengguna',
            render: (row) => (
                <span className="whitespace-nowrap">{row.users_count}</span>
            ),
        },
        {
            key: 'permissions',
            header: 'Permission',
            render: (row) => (
                <div className="flex max-w-xl flex-wrap gap-1.5">
                    {row.is_system ? (
                        <Badge variant="secondary">
                            Semua permission ({row.permissions.length})
                        </Badge>
                    ) : row.permissions.length === 0 ? (
                        <span className="text-xs text-muted-foreground">
                            Belum ada permission
                        </span>
                    ) : (
                        row.permissions.map((key) => (
                            <Badge key={key} variant="outline">
                                {permissionLabels.get(key) ?? key}
                            </Badge>
                        ))
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'Aksi',
            render: (row) =>
                row.is_system ? (
                    <span className="text-xs text-muted-foreground">
                        Terkunci
                    </span>
                ) : (
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => openEdit(row)}
                        >
                            <Pencil aria-hidden="true" />
                            Edit
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                            onClick={() => {
                                setDeleteErrors([]);
                                setDeleteTarget(row);
                            }}
                        >
                            <Trash2 aria-hidden="true" />
                            Hapus
                        </Button>
                    </div>
                ),
        },
    ];

    return (
        <>
            <Head title="Role & Akses" />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Role & Akses"
                    description="Atur role dan permission yang menentukan menu serta tindakan yang dapat dilakukan setiap pengguna."
                    actions={
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={form.processing}
                        >
                            <Plus aria-hidden="true" />
                            Tambah Role
                        </Button>
                    }
                />

                <Alert className="border-primary/25 bg-primary/5">
                    <ShieldCheck aria-hidden="true" />
                    <AlertTitle>Aturan role</AlertTitle>
                    <AlertDescription>
                        Role <strong>Admin</strong> adalah role sistem dengan
                        semua permission dan tidak dapat diubah atau dihapus.
                        Perubahan permission pada role lain langsung berlaku
                        untuk pengguna dengan role tersebut. Role yang masih
                        dipakai pengguna tidak dapat dihapus.
                    </AlertDescription>
                </Alert>

                {roles.length === 0 ? (
                    <EmptyState
                        icon={ShieldCheck}
                        title="Belum ada role."
                        description="Tambahkan role pertama untuk mengatur hak akses staf."
                        action={
                            <Button type="button" onClick={openCreate}>
                                <Plus aria-hidden="true" />
                                Tambah Role
                            </Button>
                        }
                    />
                ) : (
                    <DataTable
                        columns={columns}
                        rows={roles}
                        getRowKey={(row) => row.id}
                        caption="Daftar role dan permission"
                        empty="Belum ada role."
                    />
                )}
            </div>

            <Dialog
                open={dialogOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        closeDialog();
                    } else if (!form.processing) {
                        setDialogOpen(true);
                    }
                }}
            >
                <DialogContent
                    showCloseButton={!form.processing}
                    className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-2xl"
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
                >
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Edit Role' : 'Tambah Role Baru'}
                        </DialogTitle>
                        <DialogDescription>
                            {editing
                                ? `Perbarui nama, deskripsi, dan permission role ${editing.name}.`
                                : 'Buat role kustom dan pilih permission yang dimilikinya.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        id="role-form"
                        onSubmit={submit}
                        className="space-y-5"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="role-name">
                                Nama role
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="role-name"
                                value={form.data.name}
                                onChange={(event) => {
                                    form.setData('name', event.target.value);
                                    form.clearErrors('name');
                                }}
                                placeholder="Mis. Supervisor"
                                maxLength={100}
                                autoFocus
                                required
                                disabled={form.processing}
                                aria-invalid={
                                    form.errors.name ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.name
                                        ? 'role-name-error'
                                        : undefined
                                }
                            />
                            {form.errors.name && (
                                <p
                                    id="role-name-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="role-description">
                                Deskripsi{' '}
                                <span className="text-xs font-normal text-muted-foreground">
                                    (opsional)
                                </span>
                            </Label>
                            <Textarea
                                id="role-description"
                                value={form.data.description}
                                onChange={(event) => {
                                    form.setData(
                                        'description',
                                        event.target.value,
                                    );
                                    form.clearErrors('description');
                                }}
                                placeholder="Ringkasan tanggung jawab role ini."
                                maxLength={255}
                                disabled={form.processing}
                                aria-invalid={
                                    form.errors.description ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.description
                                        ? 'role-description-error'
                                        : undefined
                                }
                            />
                            {form.errors.description && (
                                <p
                                    id="role-description-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.description}
                                </p>
                            )}
                        </div>

                        <div className="space-y-3">
                            <div className="space-y-0.5">
                                <p className="text-sm font-medium">
                                    Permission
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Pilih tindakan yang diizinkan untuk role
                                    ini. Role tanpa permission tetap dapat masuk
                                    dan mengisi form publik.
                                </p>
                            </div>

                            {form.errors.permissions && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.permissions}
                                </p>
                            )}

                            {permissionGroups.map((group) => (
                                <fieldset
                                    key={group.name}
                                    className="space-y-2 rounded-lg border border-border p-3"
                                >
                                    <legend className="px-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        {group.name}
                                    </legend>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {group.permissions.map((permission) => {
                                            const checked =
                                                form.data.permissions.includes(
                                                    permission.key,
                                                );

                                            return (
                                                <label
                                                    key={permission.key}
                                                    htmlFor={`permission-${permission.key}`}
                                                    className="flex cursor-pointer items-start gap-2.5 rounded-md p-1.5 transition-colors hover:bg-muted/50"
                                                >
                                                    <Checkbox
                                                        id={`permission-${permission.key}`}
                                                        checked={checked}
                                                        onCheckedChange={(
                                                            value,
                                                        ) =>
                                                            togglePermission(
                                                                permission.key,
                                                                value === true,
                                                            )
                                                        }
                                                        disabled={
                                                            form.processing
                                                        }
                                                        className="mt-0.5"
                                                    />
                                                    <span className="min-w-0 space-y-0.5">
                                                        <span className="block text-sm font-medium text-foreground">
                                                            {permission.label}
                                                        </span>
                                                        <span className="block text-xs text-muted-foreground">
                                                            {
                                                                permission.description
                                                            }
                                                        </span>
                                                    </span>
                                                </label>
                                            );
                                        })}
                                    </div>
                                </fieldset>
                            ))}
                        </div>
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
                            form="role-form"
                            disabled={form.processing}
                        >
                            {form.processing && (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {form.processing ? 'Menyimpan...' : 'Simpan Role'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!deleting && !open) {
                        setDeleteTarget(null);
                        setDeleteErrors([]);
                    }
                }}
                title="Hapus role?"
                description={
                    deleteTarget
                        ? `Role "${deleteTarget.name}" akan dihapus permanen. Role yang masih dipakai pengguna tidak dapat dihapus.`
                        : undefined
                }
                confirmLabel={deleting ? 'Menghapus...' : 'Ya, hapus'}
                cancelLabel="Batal"
                destructive
                processing={deleting}
                onConfirm={confirmDelete}
            >
                {deleteErrors.length > 0 && (
                    <Alert variant="destructive">
                        <AlertTitle>Gagal menghapus role</AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc space-y-1 pl-4 text-xs">
                                {deleteErrors.map((message, index) => (
                                    <li key={`${index}-${message}`}>
                                        {message}
                                    </li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}
            </ConfirmDialog>
        </>
    );
}

AdminRolesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Role & Akses',
            href: '/admin/roles',
        },
    ],
};
