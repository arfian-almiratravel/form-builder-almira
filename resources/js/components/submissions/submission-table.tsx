import { Link, router } from '@inertiajs/react';
import { Eye, Loader2, Pencil, RotateCcw, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import {
    SubmissionRecordingBadge,
    VersionBadge,
} from '@/components/app/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import {
    NETWORK_ERROR_MESSAGE,
    flattenInertiaErrors,
    friendlyHttpStatusMessage,
} from '@/lib/inertia-errors';
import type { SubmissionRow } from '@/types';

type SubmissionTableProps = {
    rows: SubmissionRow[];
    loading?: boolean;
    error?: string | null;
    onRetry?: () => void;
    canDelete: boolean;
    emptyTitle?: string;
    emptyDescription?: string;
};

export function SubmissionTable({
    rows,
    loading = false,
    error = null,
    onRetry,
    canDelete,
    emptyTitle = 'Belum ada submission.',
    emptyDescription = 'Submission yang dikirim lewat form akan tampil di sini.',
}: SubmissionTableProps) {
    const [deleteTarget, setDeleteTarget] = useState<SubmissionRow | null>(
        null,
    );
    const [deleting, setDeleting] = useState(false);
    const [deleteErrors, setDeleteErrors] = useState<string[]>([]);
    const deletingRef = useRef(false);

    const [restoringId, setRestoringId] = useState<number | null>(null);
    const restoringRef = useRef(false);

    const openDelete = (row: SubmissionRow): void => {
        setDeleteErrors([]);
        setDeleteTarget(row);
    };

    const confirmDelete = (): void => {
        if (!deleteTarget || deletingRef.current) {
            return;
        }

        const target = deleteTarget;
        deletingRef.current = true;
        setDeleting(true);
        setDeleteErrors([]);

        router.delete(`/submissions/${target.id}`, {
            preserveScroll: true,
            preserveState: true,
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
                        : ['Gagal menghapus submission. Silakan coba lagi.'],
                );
            },
            onHttpException: (response) => {
                setDeleteErrors([friendlyHttpStatusMessage(response.status)]);

                return false;
            },
            onNetworkError: () => {
                setDeleteErrors([NETWORK_ERROR_MESSAGE]);

                return false;
            },
            onFinish: () => {
                deletingRef.current = false;
                setDeleting(false);
            },
        });
    };

    const handleRestore = (row: SubmissionRow): void => {
        if (restoringRef.current) {
            return;
        }

        restoringRef.current = true;
        setRestoringId(row.id);

        router.post(
            `/submissions/${row.id}/restore`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onError: (raw) => {
                    const messages = flattenInertiaErrors(
                        raw as unknown as Record<string, unknown>,
                    );
                    toast.error(
                        messages[0] ??
                            'Gagal memulihkan submission. Silakan coba lagi.',
                    );
                },
                onHttpException: (response) => {
                    toast.error(friendlyHttpStatusMessage(response.status));

                    return false;
                },
                onNetworkError: () => {
                    toast.error(NETWORK_ERROR_MESSAGE);

                    return false;
                },
                onFinish: () => {
                    restoringRef.current = false;
                    setRestoringId(null);
                },
            },
        );
    };

    const columns: DataTableColumn<SubmissionRow>[] = [
        {
            key: 'id',
            header: 'ID',
            render: (row) => (
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-1">
                        <span className="font-medium">#{row.id}</span>
                        <SubmissionRecordingBadge recorded={row.is_recorded} />
                    </div>
                    {row.is_deleted && (
                        <div className="flex flex-wrap items-center gap-1">
                            <Badge
                                variant="outline"
                                className="border-destructive/40 text-destructive"
                            >
                                Terhapus
                            </Badge>
                            {row.deleted_at && (
                                <span className="text-xs text-muted-foreground">
                                    {formatDateTime(row.deleted_at)}
                                </span>
                            )}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'form',
            header: 'Form',
            render: (row) => (
                <div className="space-y-1">
                    <Link
                        href={`/forms/${row.form_slug}/submissions`}
                        className="font-medium hover:underline focus-visible:underline focus-visible:outline-none"
                    >
                        {row.form_name}
                    </Link>
                    <VersionBadge versionNo={row.form_version_no} />
                </div>
            ),
        },
        {
            key: 'created_by',
            header: 'Pengisi',
            render: (row) => row.created_by.name,
        },
        {
            key: 'submitted_at',
            header: 'Waktu Submit',
            render: (row) => (
                <time dateTime={row.submitted_at}>
                    {formatDateTime(row.submitted_at)}
                </time>
            ),
        },
        {
            key: 'revision',
            header: 'Revisi',
            render: (row) => `Rev ${row.current_revision_no}`,
        },
        {
            key: 'last_edited',
            header: 'Terakhir Diedit',
            render: (row) =>
                row.last_edited_at ? (
                    <div className="space-y-0.5">
                        <div>{row.last_edited_by?.name ?? '—'}</div>
                        <div className="text-xs text-muted-foreground">
                            <time dateTime={row.last_edited_at}>
                                {formatDateTime(row.last_edited_at)}
                            </time>
                        </div>
                    </div>
                ) : (
                    '—'
                ),
        },
        {
            key: 'actions',
            header: 'Aksi',
            render: (row) => {
                const isRestoring = restoringId === row.id;

                return (
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Button asChild variant="outline" size="sm">
                            <Link href={`/submissions/${row.id}`}>
                                <Eye aria-hidden="true" />
                                Lihat
                            </Link>
                        </Button>

                        {!row.is_deleted && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={`/submissions/${row.id}/edit`}>
                                    <Pencil aria-hidden="true" />
                                    Edit
                                </Link>
                            </Button>
                        )}

                        {canDelete && row.is_deleted && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={isRestoring}
                                aria-busy={isRestoring || undefined}
                                onClick={() => handleRestore(row)}
                            >
                                {isRestoring ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <RotateCcw aria-hidden="true" />
                                )}
                                {isRestoring ? 'Memulihkan...' : 'Pulihkan'}
                            </Button>
                        )}

                        {canDelete && !row.is_deleted && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                onClick={() => openDelete(row)}
                            >
                                <Trash2 aria-hidden="true" />
                                Hapus
                            </Button>
                        )}
                    </div>
                );
            },
        },
    ];

    return (
        <>
            <DataTable
                columns={columns}
                rows={rows}
                getRowKey={(row) => row.id}
                loading={loading}
                error={error}
                onRetry={onRetry}
                caption="Daftar submission"
                empty={
                    <div className="space-y-1 py-2">
                        <p className="font-medium text-foreground">
                            {emptyTitle}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {emptyDescription}
                        </p>
                    </div>
                }
            />

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!deleting && !open) {
                        setDeleteTarget(null);
                        setDeleteErrors([]);
                    }
                }}
                title="Pindahkan submission ke sampah?"
                description={
                    deleteTarget
                        ? `Submission #${deleteTarget.id} (${deleteTarget.form_name}) akan dipindahkan ke sampah (soft delete). Submission tidak tampil di daftar aktif dan dapat dipulihkan oleh Admin.`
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
                        <AlertTitle>Gagal menghapus submission</AlertTitle>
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
