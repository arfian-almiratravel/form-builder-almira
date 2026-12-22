import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    BookOpen,
    FilePlus2,
    Loader2,
    Pencil,
    Settings2,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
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
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/format';
import type {
    AdminTemplatesIndexProps,
    FormCategoryOption,
    FormTemplateListItem,
} from '@/types';

const SELECT_CLASS =
    'flex h-10 w-full rounded-md border border-input bg-card px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-60 md:h-9 aria-invalid:border-destructive';

function defaultActiveCategoryId(categories: FormCategoryOption[]): string {
    const active = categories.filter((category) => category.is_active);
    const umum = active.find(
        (category) => category.name.toLowerCase() === 'umum',
    );
    const selected = umum ?? active[0];

    return selected ? String(selected.id) : '';
}

export default function AdminTemplatesIndex({
    templates = [],
    categories = [],
}: AdminTemplatesIndexProps) {
    const [useTarget, setUseTarget] = useState<FormTemplateListItem | null>(
        null,
    );
    const [editTarget, setEditTarget] = useState<FormTemplateListItem | null>(
        null,
    );
    const [deleteTarget, setDeleteTarget] =
        useState<FormTemplateListItem | null>(null);
    const [deleting, setDeleting] = useState(false);

    const activeCategories = categories.filter(
        (category) => category.is_active,
    );

    const useTemplateForm = useForm<{ name: string; category_id: string }>({
        name: '',
        category_id: '',
    });

    const editTemplateForm = useForm<{ name: string; description: string }>({
        name: '',
        description: '',
    });

    const openUse = (template: FormTemplateListItem): void => {
        useTemplateForm.clearErrors();
        useTemplateForm.setData({
            name: template.name,
            category_id: defaultActiveCategoryId(categories),
        });
        setUseTarget(template);
    };

    const submitUse = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (!useTarget) {
            return;
        }

        useTemplateForm.post(`/admin/templates/${useTarget.id}/use`, {
            preserveScroll: true,
            onSuccess: () => {
                setUseTarget(null);
                useTemplateForm.reset();
            },
        });
    };

    const openEdit = (template: FormTemplateListItem): void => {
        editTemplateForm.clearErrors();
        editTemplateForm.setData({
            name: template.name,
            description: template.description ?? '',
        });
        setEditTarget(template);
    };

    const submitEdit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (!editTarget) {
            return;
        }

        editTemplateForm.put(`/admin/templates/${editTarget.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setEditTarget(null);
                editTemplateForm.reset();
            },
        });
    };

    const confirmDelete = (): void => {
        if (!deleteTarget || deleting) {
            return;
        }

        setDeleting(true);

        router.delete(`/admin/templates/${deleteTarget.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteTarget(null);
            },
            onError: () => {
                toast.error('Gagal menghapus template.');
            },
            onFinish: () => {
                setDeleting(false);
            },
        });
    };

    const columns: DataTableColumn<FormTemplateListItem>[] = [
        {
            key: 'name',
            header: 'Nama Template',
            render: (row) => (
                <span className="font-medium text-foreground">{row.name}</span>
            ),
        },
        {
            key: 'description',
            header: 'Deskripsi',
            render: (row) =>
                row.description ? (
                    <span className="text-sm text-muted-foreground">
                        {row.description}
                    </span>
                ) : (
                    <span className="text-xs text-muted-foreground">—</span>
                ),
        },
        {
            key: 'structure',
            header: 'Struktur',
            render: (row) => (
                <span className="text-sm whitespace-nowrap">
                    {row.sections_count} bagian · {row.fields_count} field
                </span>
            ),
        },
        {
            key: 'updated_at',
            header: 'Terakhir Diperbarui',
            render: (row) => (
                <span className="whitespace-nowrap">
                    {formatDateTime(row.updated_at)}
                </span>
            ),
        },
        {
            key: 'actions',
            header: 'Aksi',
            render: (row) => (
                <div className="flex flex-wrap items-center gap-1.5">
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => openUse(row)}
                    >
                        <FilePlus2 aria-hidden="true" />
                        Gunakan Template
                    </Button>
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
                        className="text-destructive hover:text-destructive"
                        onClick={() => setDeleteTarget(row)}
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
            <Head title="Template Form" />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Template Form"
                    description="Simpan susunan form yang sudah ada sebagai template agar pembuatan form baru tidak perlu menyusun field dari awal."
                    actions={
                        <Button asChild variant="outline">
                            <Link href="/admin/forms">
                                <Settings2 aria-hidden="true" />
                                Kelola Form
                            </Link>
                        </Button>
                    }
                />

                <Alert className="border-primary/25 bg-primary/5">
                    <BookOpen aria-hidden="true" />
                    <AlertTitle>Cara kerja template</AlertTitle>
                    <AlertDescription>
                        Template menyimpan salinan draft kerja terbaru form
                        (bagian, field, opsi, validasi, logika, dan pengaturan
                        tampilan). Saat digunakan, aset gambar disalin ke form
                        baru dan judul header diganti dengan nama form baru.
                        Untuk mengubah isi template: gunakan template, edit di
                        builder, lalu jadikan template baru dari form tersebut.
                    </AlertDescription>
                </Alert>

                {templates.length === 0 ? (
                    <EmptyState
                        icon={BookOpen}
                        title="Belum ada template."
                        description="Buka Kelola Form lalu pilih aksi Jadikan Template pada form yang sudah selesai disusun."
                        action={
                            <Button asChild>
                                <Link href="/admin/forms">
                                    <Settings2 aria-hidden="true" />
                                    Kelola Form
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <DataTable
                        columns={columns}
                        rows={templates}
                        getRowKey={(row) => row.id}
                        caption="Daftar template form"
                        empty="Belum ada template."
                    />
                )}
            </div>

            <Dialog
                open={useTarget !== null}
                onOpenChange={(open) => {
                    if (!useTemplateForm.processing && !open) {
                        setUseTarget(null);
                        useTemplateForm.clearErrors();
                    }
                }}
            >
                <DialogContent
                    showCloseButton={!useTemplateForm.processing}
                    onEscapeKeyDown={(event) => {
                        if (useTemplateForm.processing) {
                            event.preventDefault();
                        }
                    }}
                    onPointerDownOutside={(event) => {
                        if (useTemplateForm.processing) {
                            event.preventDefault();
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Gunakan Template</DialogTitle>
                        <DialogDescription>
                            {useTarget
                                ? `Form baru akan dibuat sebagai draft dari template "${useTarget.name}", lalu Anda diarahkan ke builder.`
                                : undefined}
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        id="use-template-form"
                        onSubmit={submitUse}
                        className="space-y-4"
                        noValidate
                    >
                        {activeCategories.length === 0 && (
                            <Alert className="border-brand-accent/40 bg-brand-accent/10">
                                <AlertTitle>
                                    Belum ada kategori aktif
                                </AlertTitle>
                                <AlertDescription>
                                    Tambahkan atau aktifkan kategori terlebih
                                    dahulu di{' '}
                                    <Link
                                        href="/admin/categories"
                                        className="font-medium underline underline-offset-2"
                                    >
                                        Kategori Form
                                    </Link>
                                    .
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="use-template-name">
                                Nama form
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="use-template-name"
                                value={useTemplateForm.data.name}
                                onChange={(event) =>
                                    useTemplateForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                                placeholder="Mis. Form Closingan Haji Plus 2028"
                                maxLength={255}
                                autoFocus
                                required
                                disabled={useTemplateForm.processing}
                                aria-invalid={
                                    useTemplateForm.errors.name
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    useTemplateForm.errors.name
                                        ? 'use-template-name-error'
                                        : 'use-template-name-hint'
                                }
                            />
                            <p
                                id="use-template-name-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Judul header form baru otomatis memakai nama
                                ini; pengaturan tampilan lain mengikuti
                                template.
                            </p>
                            {useTemplateForm.errors.name && (
                                <p
                                    id="use-template-name-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {useTemplateForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="use-template-category">
                                Kategori
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <select
                                id="use-template-category"
                                value={useTemplateForm.data.category_id}
                                onChange={(event) =>
                                    useTemplateForm.setData(
                                        'category_id',
                                        event.target.value,
                                    )
                                }
                                required
                                disabled={useTemplateForm.processing}
                                className={SELECT_CLASS}
                                aria-invalid={
                                    useTemplateForm.errors.category_id
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    useTemplateForm.errors.category_id
                                        ? 'use-template-category-error'
                                        : undefined
                                }
                            >
                                <option value="" disabled>
                                    Pilih kategori
                                </option>
                                {activeCategories.map((category) => (
                                    <option
                                        key={category.id}
                                        value={String(category.id)}
                                    >
                                        {category.name}
                                    </option>
                                ))}
                            </select>
                            {useTemplateForm.errors.category_id && (
                                <p
                                    id="use-template-category-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {useTemplateForm.errors.category_id}
                                </p>
                            )}
                        </div>
                    </form>

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={useTemplateForm.processing}
                            >
                                Batal
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            form="use-template-form"
                            disabled={
                                useTemplateForm.processing ||
                                activeCategories.length === 0 ||
                                useTemplateForm.data.category_id === ''
                            }
                        >
                            {useTemplateForm.processing && (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {useTemplateForm.processing
                                ? 'Membuat…'
                                : 'Buat Form dari Template'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={editTarget !== null}
                onOpenChange={(open) => {
                    if (!editTemplateForm.processing && !open) {
                        setEditTarget(null);
                        editTemplateForm.clearErrors();
                    }
                }}
            >
                <DialogContent
                    showCloseButton={!editTemplateForm.processing}
                    onEscapeKeyDown={(event) => {
                        if (editTemplateForm.processing) {
                            event.preventDefault();
                        }
                    }}
                    onPointerDownOutside={(event) => {
                        if (editTemplateForm.processing) {
                            event.preventDefault();
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Edit Template</DialogTitle>
                        <DialogDescription>
                            Perbarui nama atau deskripsi template. Isi template
                            diubah lewat form yang dibuat dari template ini.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        id="edit-template-form"
                        onSubmit={submitEdit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="edit-template-name">
                                Nama template
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="edit-template-name"
                                value={editTemplateForm.data.name}
                                onChange={(event) =>
                                    editTemplateForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                                maxLength={150}
                                autoFocus
                                required
                                disabled={editTemplateForm.processing}
                                aria-invalid={
                                    editTemplateForm.errors.name
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    editTemplateForm.errors.name
                                        ? 'edit-template-name-error'
                                        : undefined
                                }
                            />
                            {editTemplateForm.errors.name && (
                                <p
                                    id="edit-template-name-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {editTemplateForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="edit-template-description">
                                Deskripsi{' '}
                                <span className="text-xs font-normal text-muted-foreground">
                                    (opsional)
                                </span>
                            </Label>
                            <Textarea
                                id="edit-template-description"
                                value={editTemplateForm.data.description}
                                onChange={(event) =>
                                    editTemplateForm.setData(
                                        'description',
                                        event.target.value,
                                    )
                                }
                                maxLength={500}
                                disabled={editTemplateForm.processing}
                                aria-invalid={
                                    editTemplateForm.errors.description
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    editTemplateForm.errors.description
                                        ? 'edit-template-description-error'
                                        : undefined
                                }
                            />
                            {editTemplateForm.errors.description && (
                                <p
                                    id="edit-template-description-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {editTemplateForm.errors.description}
                                </p>
                            )}
                        </div>
                    </form>

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={editTemplateForm.processing}
                            >
                                Batal
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            form="edit-template-form"
                            disabled={editTemplateForm.processing}
                        >
                            {editTemplateForm.processing && (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {editTemplateForm.processing
                                ? 'Menyimpan…'
                                : 'Simpan Perubahan'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!deleting && !open) {
                        setDeleteTarget(null);
                    }
                }}
                title="Hapus template?"
                description={
                    deleteTarget
                        ? `Template "${deleteTarget.name}" akan dihapus permanen. Form yang pernah dibuat dari template ini tidak terpengaruh.`
                        : undefined
                }
                confirmLabel="Ya, hapus"
                destructive
                processing={deleting}
                onConfirm={confirmDelete}
            />
        </>
    );
}

AdminTemplatesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Template Form',
            href: '/admin/templates',
        },
    ],
};
