import { Head, Link, router, useForm } from '@inertiajs/react';
import { FilePlus2, FileText, Loader2, Settings2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { FormStatusBadge, VersionBadge } from '@/components/app/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { apiJson, flattenApiErrors } from '@/lib/http';
import { formatDateTime } from '@/lib/format';
import type { AdminFormListItem, AdminFormsIndexProps } from '@/types';

type ArchiveFormResponse = {
    data: { form: { id: number; status: string } };
};

export default function AdminFormsIndex({ forms = [] }: AdminFormsIndexProps) {
    const [createOpen, setCreateOpen] = useState(false);
    const [archiveTarget, setArchiveTarget] =
        useState<AdminFormListItem | null>(null);
    const [archiving, setArchiving] = useState(false);
    const [archiveErrors, setArchiveErrors] = useState<string[]>([]);
    const [refreshing, setRefreshing] = useState(false);

    const createForm = useForm<{ name: string }>({ name: '' });

    const openCreate = (): void => {
        createForm.clearErrors();
        createForm.setData('name', '');
        setCreateOpen(true);
    };

    const submitCreate = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        createForm.post('/admin/forms', {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const openArchive = (form: AdminFormListItem): void => {
        setArchiveErrors([]);
        setArchiveTarget(form);
    };

    const confirmArchive = async (): Promise<void> => {
        if (!archiveTarget || archiving) {
            return;
        }

        setArchiving(true);
        setArchiveErrors([]);

        try {
            await apiJson<ArchiveFormResponse>(
                `/admin/forms/${archiveTarget.id}/archive`,
                'POST',
            );
            setArchiveTarget(null);
            toast.success('Form diarsipkan.');
            setRefreshing(true);
            router.reload({
                only: ['forms'],
                onFinish: () => setRefreshing(false),
            });
        } catch (error) {
            const messages = flattenApiErrors(error);
            setArchiveErrors(messages);
            toast.error('Gagal mengarsipkan form.');
        } finally {
            setArchiving(false);
        }
    };

    const columns: DataTableColumn<AdminFormListItem>[] = [
        {
            key: 'name',
            header: 'Nama',
            render: (row) => (
                <span className="font-medium text-foreground">{row.name}</span>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (row) => <FormStatusBadge status={row.status} />,
        },
        {
            key: 'version',
            header: 'Versi Published',
            render: (row) =>
                row.published_revision_no === null ? (
                    <span className="text-xs text-muted-foreground">
                        Belum dipublikasikan
                    </span>
                ) : (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <span
                                tabIndex={0}
                                className="inline-flex rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            >
                                <VersionBadge
                                    versionNo={row.published_revision_no}
                                />
                            </span>
                        </TooltipTrigger>
                        <TooltipContent className="max-w-xs">
                            Nomor revisi tetap v1 selama form belum memiliki
                            submission. Setelah ada submission, revisi naik
                            hanya saat publish dengan perubahan struktur atau
                            aturan field; perubahan tampilan tidak menaikkan
                            revisi.
                        </TooltipContent>
                    </Tooltip>
                ),
        },
        {
            key: 'submissions_count',
            header: 'Submission',
            render: (row) => row.submissions_count,
        },
        {
            key: 'updated_at',
            header: 'Terakhir Diperbarui',
            render: (row) => formatDateTime(row.updated_at),
        },
        {
            key: 'actions',
            header: 'Aksi',
            render: (row) => (
                <div className="flex flex-wrap items-center gap-1.5">
                    <Button asChild variant="outline" size="sm">
                        <Link href={`/forms/${row.id}/submissions`}>
                            <FileText aria-hidden="true" />
                            Respons ({row.submissions_count})
                        </Link>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <Link href={`/admin/forms/${row.id}/builder`}>
                            {row.status === 'archived'
                                ? 'Lihat'
                                : 'Buka Builder'}
                        </Link>
                    </Button>
                    {row.status !== 'archived' && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            disabled={refreshing || archiving}
                            onClick={() => openArchive(row)}
                        >
                            Arsipkan
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Kelola Form" />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Kelola Form"
                    description="Buat, sunting, dan publikasikan form internal untuk tim CS."
                    actions={
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={createForm.processing}
                        >
                            <FilePlus2 aria-hidden="true" />
                            Buat Form
                        </Button>
                    }
                />

                {forms.length === 0 && !refreshing ? (
                    <EmptyState
                        icon={Settings2}
                        title="Belum ada form."
                        description="Buat form pertama untuk mulai menyusun field, logika, dan tampilan form internal."
                        action={
                            <Button type="button" onClick={openCreate}>
                                <FilePlus2 aria-hidden="true" />
                                Buat Form
                            </Button>
                        }
                    />
                ) : (
                    <DataTable
                        columns={columns}
                        rows={forms}
                        getRowKey={(row) => row.id}
                        caption="Daftar form"
                        empty="Belum ada form."
                        loading={refreshing}
                    />
                )}
            </div>

            <Dialog
                open={createOpen}
                onOpenChange={(open) => {
                    if (!createForm.processing) {
                        setCreateOpen(open);
                    }
                }}
            >
                <DialogContent
                    showCloseButton={!createForm.processing}
                    onEscapeKeyDown={(event) => {
                        if (createForm.processing) {
                            event.preventDefault();
                        }
                    }}
                    onPointerDownOutside={(event) => {
                        if (createForm.processing) {
                            event.preventDefault();
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Buat Form Baru</DialogTitle>
                        <DialogDescription>
                            Form dibuat sebagai draft dengan versi draf v1; Anda
                            akan diarahkan ke builder setelah form dibuat.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        id="create-form"
                        onSubmit={submitCreate}
                        className="space-y-3"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="create-form-name">
                                Nama form
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="create-form-name"
                                value={createForm.data.name}
                                onChange={(event) =>
                                    createForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                                placeholder="Mis. Form Pendaftaran Umroh"
                                maxLength={255}
                                autoFocus
                                required
                                disabled={createForm.processing}
                                aria-invalid={
                                    createForm.errors.name ? true : undefined
                                }
                                aria-describedby={
                                    createForm.errors.name
                                        ? 'create-form-name-error'
                                        : undefined
                                }
                            />
                            {createForm.errors.name && (
                                <p
                                    id="create-form-name-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {createForm.errors.name}
                                </p>
                            )}
                        </div>
                    </form>

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={createForm.processing}
                            >
                                Batal
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            form="create-form"
                            disabled={createForm.processing}
                        >
                            {createForm.processing && (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {createForm.processing ? 'Membuat…' : 'Buat Form'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={archiveTarget !== null}
                onOpenChange={(open) => {
                    if (!archiving && !open) {
                        setArchiveTarget(null);
                    }
                }}
                title="Arsipkan form?"
                description={
                    archiveTarget
                        ? `Form "${archiveTarget.name}" akan diarsipkan dan hilang dari daftar form CS. Data submission dan versi tetap tersimpan, dan builder menjadi read-only.`
                        : undefined
                }
                confirmLabel="Ya, arsipkan"
                destructive
                processing={archiving}
                onConfirm={() => {
                    void confirmArchive();
                }}
            >
                {archiveErrors.length > 0 && (
                    <Alert variant="destructive">
                        <AlertTitle>Gagal mengarsipkan form</AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc space-y-1 pl-4 text-xs">
                                {archiveErrors.map((message, index) => (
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

AdminFormsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
    ],
};
