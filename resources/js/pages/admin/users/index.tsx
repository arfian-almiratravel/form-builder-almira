import { Head, router, usePage } from '@inertiajs/react';
import { Pencil, UserPlus, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { ActiveStatusBadge, RoleBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { UserFormDialog } from '@/components/users/user-form-dialog';
import { formatDate } from '@/lib/format';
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
}: AdminUsersIndexProps) {
    // Fallback defensif bila props belum tersedia saat backend paralel berjalan.
    const users = usersProp ?? [];
    const { auth } = usePage().props;
    const currentUserId = auth.user?.id ?? null;

    const [dialogState, setDialogState] = useState<DialogState | null>(null);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);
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
            key: 'status',
            header: 'Status',
            render: (row) => <ActiveStatusBadge active={row.is_active} />,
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
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="h-9"
                    aria-label={`Edit pengguna ${row.name}`}
                    onClick={() => setDialogState({ mode: 'edit', user: row })}
                >
                    <Pencil aria-hidden="true" />
                    Edit
                </Button>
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
                    description="Kelola akun staf internal Almira."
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
                        description="Akun staf yang dibuat Admin akan muncul di daftar ini."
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
                    currentUserId={currentUserId}
                    onOpenChange={(open) => {
                        if (!open) {
                            setDialogState(null);
                        }
                    }}
                />
            )}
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
