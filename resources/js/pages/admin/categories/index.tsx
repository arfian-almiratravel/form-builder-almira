import { Head, useForm } from '@inertiajs/react';
import { Loader2, Pencil, Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { ActiveStatusBadge } from '@/components/app/status-badge';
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
import type { AdminCategoriesIndexProps, FormCategoryListItem } from '@/types';

type CategoryFormData = {
    name: string;
    sort_order: number;
    is_active: boolean;
};

export default function AdminCategoriesIndex({
    categories: categoriesProp,
}: AdminCategoriesIndexProps) {
    const categories = categoriesProp ?? [];

    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<FormCategoryListItem | null>(null);
    const form = useForm<CategoryFormData>({
        name: '',
        sort_order: 0,
        is_active: true,
    });

    const openCreate = (): void => {
        setEditing(null);
        form.clearErrors();
        const nextSort =
            categories.reduce(
                (highest, category) => Math.max(highest, category.sort_order),
                0,
            ) + 1;

        form.setData({
            name: '',
            sort_order: nextSort,
            is_active: true,
        });
        setDialogOpen(true);
    };

    const openEdit = (category: FormCategoryListItem): void => {
        setEditing(category);
        form.clearErrors();
        form.setData({
            name: category.name,
            sort_order: category.sort_order,
            is_active: category.is_active,
        });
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

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setDialogOpen(false);
                setEditing(null);
                form.reset();
            },
        };

        if (editing) {
            form.put(`/admin/categories/${editing.id}`, options);
        } else {
            form.post('/admin/categories', options);
        }
    };

    const columns: DataTableColumn<FormCategoryListItem>[] = [
        {
            key: 'name',
            header: 'Nama Kategori',
            render: (row) => (
                <span className="font-medium text-foreground">{row.name}</span>
            ),
        },
        {
            key: 'sort_order',
            header: 'Urutan',
            render: (row) => row.sort_order,
        },
        {
            key: 'is_active',
            header: 'Status',
            render: (row) => <ActiveStatusBadge active={row.is_active} />,
        },
        {
            key: 'forms_count',
            header: 'Dipakai Form',
            render: (row) => row.forms_count,
        },
        {
            key: 'actions',
            header: 'Aksi',
            render: (row) => (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => openEdit(row)}
                >
                    <Pencil aria-hidden="true" />
                    Edit
                </Button>
            ),
        },
    ];

    return (
        <>
            <Head title="Kategori Form" />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Kategori Form"
                    description="Kelompokkan form ke dalam kategori. Kategori hanya untuk pengelompokan dan filter; semua CS tetap dapat melihat semua form yang dipublikasikan."
                    actions={
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={form.processing}
                        >
                            <Plus aria-hidden="true" />
                            Tambah Kategori
                        </Button>
                    }
                />

                <Alert className="border-primary/25 bg-primary/5">
                    <Tags aria-hidden="true" />
                    <AlertTitle>Aturan kategori</AlertTitle>
                    <AlertDescription>
                        Satu form memiliki satu kategori. Kategori tidak dapat
                        dihapus agar riwayat form aman—nonaktifkan kategori yang
                        tidak dipakai. Minimal satu kategori aktif harus
                        tersedia. Mengubah kategori form tidak menaikkan nomor
                        revisi.
                    </AlertDescription>
                </Alert>

                {categories.length === 0 ? (
                    <EmptyState
                        icon={Tags}
                        title="Belum ada kategori."
                        description="Tambahkan kategori pertama sebelum membuat form."
                        action={
                            <Button type="button" onClick={openCreate}>
                                <Plus aria-hidden="true" />
                                Tambah Kategori
                            </Button>
                        }
                    />
                ) : (
                    <DataTable
                        columns={columns}
                        rows={categories}
                        getRowKey={(row) => row.id}
                        caption="Daftar kategori form"
                        empty="Belum ada kategori."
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
                            {editing ? 'Edit Kategori' : 'Tambah Kategori Baru'}
                        </DialogTitle>
                        <DialogDescription>
                            {editing
                                ? 'Perbarui nama, urutan tampilan, atau status kategori.'
                                : 'Kategori baru langsung tersedia untuk membuat form.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        id="category-form"
                        onSubmit={submit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="category-name">
                                Nama kategori
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="category-name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                placeholder="Mis. Umroh"
                                maxLength={100}
                                autoFocus
                                required
                                disabled={form.processing}
                                aria-invalid={
                                    form.errors.name ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.name
                                        ? 'category-name-error'
                                        : undefined
                                }
                            />
                            {form.errors.name && (
                                <p
                                    id="category-name-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="category-sort-order">
                                Urutan tampilan
                            </Label>
                            <Input
                                id="category-sort-order"
                                type="number"
                                min={0}
                                max={9999}
                                value={form.data.sort_order}
                                onChange={(event) =>
                                    form.setData(
                                        'sort_order',
                                        Number(event.target.value) || 0,
                                    )
                                }
                                disabled={form.processing}
                                aria-invalid={
                                    form.errors.sort_order ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.sort_order
                                        ? 'category-sort-order-error'
                                        : 'category-sort-order-hint'
                                }
                            />
                            <p
                                id="category-sort-order-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Angka kecil tampil lebih dulu.
                            </p>
                            {form.errors.sort_order && (
                                <p
                                    id="category-sort-order-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.sort_order}
                                </p>
                            )}
                        </div>

                        <div className="flex items-start gap-2.5 rounded-lg border border-border p-3">
                            <input
                                id="category-is-active"
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(event) =>
                                    form.setData(
                                        'is_active',
                                        event.target.checked,
                                    )
                                }
                                disabled={form.processing}
                                className="mt-0.5 size-4 accent-primary"
                                aria-invalid={
                                    form.errors.is_active ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.is_active
                                        ? 'category-is-active-error'
                                        : 'category-is-active-hint'
                                }
                            />
                            <div className="space-y-1">
                                <Label
                                    htmlFor="category-is-active"
                                    className="font-medium"
                                >
                                    Kategori aktif
                                </Label>
                                <p
                                    id="category-is-active-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Kategori nonaktif tidak dapat dipilih untuk
                                    form baru, tetapi form lama tetap
                                    menampilkannya.
                                </p>
                                {form.errors.is_active && (
                                    <p
                                        id="category-is-active-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.is_active}
                                    </p>
                                )}
                            </div>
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
                            form="category-form"
                            disabled={form.processing}
                        >
                            {form.processing && (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {form.processing
                                ? 'Menyimpan…'
                                : editing
                                  ? 'Simpan Perubahan'
                                  : 'Tambah Kategori'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

AdminCategoriesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Kategori Form',
            href: '/admin/categories',
        },
    ],
};
