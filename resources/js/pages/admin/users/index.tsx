import { Head, router, usePage } from '@inertiajs/react';
import {
    Pencil,
    RotateCcw,
    Send,
    ShieldCheck,
    UserPlus,
    Users,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import {
    ActiveStatusBadge,
    InvitationStatusBadge,
    RoleBadge,
} from '@/components/app/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { UserFormDialog } from '@/components/users/user-form-dialog';
import { formatDate, formatDateTime } from '@/lib/format';
import {
    NETWORK_ERROR_MESSAGE,
    friendlyHttpStatusMessage,
} from '@/lib/inertia-errors';
import { index } from '@/routes/admin/users';
import type { AdminUserListItem, AdminUsersIndexProps } from '@/types';

type DialogState =
    | { mode: 'create' }
    | { mode: 'edit'; user: AdminUserListItem };

export default function AdminUsersIndex({
    users: usersProp,
    roles: rolesProp,
}: AdminUsersIndexProps) {
    // Fallback defensif bila props belum tersedia saat backend paralel berjalan.
    const users = usersProp ?? [];
    const roles = rolesProp ?? [];
    const { auth } = usePage().props;
    const currentUserId = auth.user?.id ?? null;

    const [dialogState, setDialogState] = useState<DialogState | null>(null);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [resendingId, setResendingId] = useState<number | null>(null);
    const [resetTarget, setResetTarget] = useState<AdminUserListItem | null>(
        null,
    );
    const [resetting, setResetting] = useState(false);
    const lastRequestMethod = useRef<string>('get');

    useEffect(() => {
        const offStart = router.on('start', (event) => {
            const method = String(
                event.detail.visit.method ?? 'get',
            ).toLowerCase();
            lastRequestMethod.current = method;

            if (method === 'get') {
                setLoading(true);
                setLoadError(null);
            }
        });
        const offFinish = router.on('finish', () => {
            if (lastRequestMethod.current === 'get') {
                setLoading(false);
            }
        });
        const offHttpException = router.on('httpException', (event) => {
            if (lastRequestMethod.current !== 'get') {
                return;
            }

            event.preventDefault();
            setLoading(false);
            setLoadError(
                friendlyHttpStatusMessage(event.detail.response.status),
            );
        });
        const offNetworkError = router.on('networkError', (event) => {
            if (lastRequestMethod.current !== 'get') {
                return;
            }

            event.preventDefault();
            setLoading(false);
            setLoadError(NETWORK_ERROR_MESSAGE);
        });

        return () => {
            offStart();
            offFinish();
            offHttpException();
            offNetworkError();
        };
    }, []);

    const resendInvitation = (row: AdminUserListItem): void => {
        if (resendingId !== null) {
            return;
        }

        setResendingId(row.id);

        router.post(
            `/admin/users/${row.id}/invitation`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    setResendingId(null);
                },
                onHttpException: (response) => {
                    toast.error(friendlyHttpStatusMessage(response.status));

                    return false;
                },
                onNetworkError: () => {
                    toast.error(NETWORK_ERROR_MESSAGE);

                    return false;
                },
            },
        );
    };

    const confirmResetTwoFactor = (): void => {
        if (resetTarget === null || resetting) {
            return;
        }

        setResetting(true);

        router.post(
            `/admin/users/${resetTarget.id}/two-factor/reset`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setResetTarget(null);
                },
                onFinish: () => {
                    setResetting(false);
                },
                onHttpException: (response) => {
                    toast.error(friendlyHttpStatusMessage(response.status));

                    return false;
                },
                onNetworkError: () => {
                    toast.error(NETWORK_ERROR_MESSAGE);

                    return false;
                },
            },
        );
    };

    const columns: DataTableColumn<AdminUserListItem>[] = [
        {
            key: 'name',
            header: 'Nama',
            render: (row) => (
                <span className="flex flex-wrap items-center gap-1.5 font-medium">
                    <span>{row.name}</span>
                    {row.id === currentUserId && (
                        <span className="rounded border border-border px-1.5 py-0.5 text-[11px] font-normal text-muted-foreground">
                            Anda
                        </span>
                    )}
                </span>
            ),
        },
        {
            key: 'email',
            header: 'Email',
            render: (row) => row.email,
        },
        {
            key: 'role',
            header: 'Role',
            render: (row) => <RoleBadge role={row.role} />,
        },
        {
            key: 'two_factor',
            header: '2FA',
            render: (row) =>
                row.two_factor_enabled ? (
                    <Badge variant="success">
                        <ShieldCheck aria-hidden="true" />
                        {row.two_factor_method === 'totp'
                            ? 'Authenticator'
                            : 'OTP Email'}
                    </Badge>
                ) : (
                    <Badge
                        variant={
                            row.two_factor_required ? 'destructive' : 'outline'
                        }
                    >
                        {row.two_factor_required
                            ? 'Wajib diatur'
                            : 'Belum aktif'}
                    </Badge>
                ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (row) => (
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <ActiveStatusBadge active={row.is_active} />
                        <InvitationStatusBadge status={row.invitation_status} />
                    </div>
                    {row.invitation_status === 'invited' &&
                        row.invitation_expires_at && (
                            <p className="text-xs whitespace-nowrap text-muted-foreground">
                                Berlaku s/d{' '}
                                {formatDateTime(row.invitation_expires_at)}
                            </p>
                        )}
                </div>
            ),
        },
        {
            key: 'created_at',
            header: 'Dibuat',
            render: (row) => formatDate(row.created_at),
        },
        {
            key: 'actions',
            header: 'Aksi',
            render: (row) => (
                <div className="flex flex-wrap items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-9"
                        aria-label={`Edit pengguna ${row.name}`}
                        onClick={() =>
                            setDialogState({ mode: 'edit', user: row })
                        }
                    >
                        <Pencil aria-hidden="true" />
                        Edit
                    </Button>
                    {row.can_resend_invitation && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-9"
                            disabled={resendingId !== null}
                            aria-busy={resendingId === row.id || undefined}
                            aria-label={`Kirim ulang undangan untuk ${row.name}`}
                            onClick={() => resendInvitation(row)}
                        >
                            <Send aria-hidden="true" />
                            {resendingId === row.id
                                ? 'Mengirim...'
                                : 'Kirim ulang undangan'}
                        </Button>
                    )}
                    {row.two_factor_enabled && row.id !== currentUserId && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-9 border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                            disabled={resetting}
                            aria-label={`Reset 2FA pengguna ${row.name}`}
                            onClick={() => setResetTarget(row)}
                        >
                            <RotateCcw aria-hidden="true" />
                            Reset 2FA
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    const openCreate = (): void => {
        setDialogState({ mode: 'create' });
    };

    const showEmpty = !loading && loadError === null && users.length === 0;

    return (
        <>
            <Head title="Pengguna" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Pengguna"
                    description="Kelola akun staf internal Almira. Pengguna baru menerima undangan lewat email untuk membuat password sendiri."
                    actions={
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={loading}
                        >
                            <UserPlus aria-hidden="true" />
                            Tambah Pengguna
                        </Button>
                    }
                />

                {showEmpty ? (
                    <EmptyState
                        icon={Users}
                        title="Belum ada pengguna."
                        description="Akun staf yang diundang Admin akan muncul di daftar ini."
                        action={
                            <Button type="button" onClick={openCreate}>
                                <UserPlus aria-hidden="true" />
                                Tambah Pengguna
                            </Button>
                        }
                    />
                ) : (
                    <DataTable
                        columns={columns}
                        rows={users}
                        getRowKey={(row) => row.id}
                        caption="Daftar pengguna"
                        empty="Belum ada pengguna."
                        loading={loading}
                        error={loadError}
                        onRetry={() => router.reload({ only: ['users'] })}
                    />
                )}
            </div>

            {dialogState && (
                <UserFormDialog
                    key={
                        dialogState.mode === 'edit'
                            ? `edit-${dialogState.user.id}`
                            : 'create'
                    }
                    open
                    mode={dialogState.mode}
                    user={dialogState.mode === 'edit' ? dialogState.user : null}
                    roles={roles}
                    currentUserId={currentUserId}
                    onOpenChange={(open) => {
                        if (!open) {
                            setDialogState(null);
                        }
                    }}
                />
            )}

            <ConfirmDialog
                open={resetTarget !== null}
                onOpenChange={(open) => {
                    if (!resetting && !open) {
                        setResetTarget(null);
                    }
                }}
                title="Reset autentikasi dua langkah?"
                description={
                    resetTarget
                        ? `2FA pengguna ${resetTarget.name} akan dihapus. Pengguna perlu mengaktifkan ulang 2FA saat login berikutnya (wajib untuk Admin/Manager).`
                        : undefined
                }
                confirmLabel={resetting ? 'Mereset...' : 'Ya, reset 2FA'}
                cancelLabel="Batal"
                destructive
                processing={resetting}
                onConfirm={confirmResetTwoFactor}
            />
        </>
    );
}

AdminUsersIndex.layout = {
    breadcrumbs: [
        {
            title: 'Pengguna',
            href: index(),
        },
    ],
};
