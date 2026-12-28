import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Code,
    Copy,
    FilePlus2,
    FileSpreadsheet,
    FileText,
    FileUp,
    Globe,
    Info,
    Loader2,
    Send,
    Settings2,
    Target,
    Trash2,
    Webhook,
} from 'lucide-react';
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
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { copyTextToClipboard, formPublicUrl } from '@/lib/clipboard';
import { buildFormEmbedSnippet } from '@/lib/embed-snippet';
import { apiJson, flattenApiErrors } from '@/lib/http';
import { formatDateTime } from '@/lib/format';
import {
    NETWORK_ERROR_MESSAGE,
    flattenInertiaErrors,
    friendlyHttpStatusMessage,
} from '@/lib/inertia-errors';
import type {
    AdminFormListItem,
    AdminFormsIndexProps,
    FormCategoryOption,
} from '@/types';

type ArchiveFormResponse = {
    data: { form: { id: number; status: string } };
};

const FILTER_SELECT_CLASS =
    'flex h-10 w-full rounded-md border border-input bg-card px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-60 md:h-9 aria-invalid:border-destructive';

function defaultActiveCategoryId(categories: FormCategoryOption[]): string {
    const active = categories.filter((category) => category.is_active);
    const umum = active.find(
        (category) => category.name.toLowerCase() === 'umum',
    );
    const selected = umum ?? active[0];

    return selected ? String(selected.id) : '';
}

export default function AdminFormsIndex({
    forms = [],
    categories = [],
    templates = [],
}: AdminFormsIndexProps) {
    const { auth } = usePage().props;
    const canManageForms = auth.can.manageForms === true;
    const canPublishForms = auth.can.publishForms === true;
    const canManageCategories = auth.can.manageCategories === true;
    const canManageTemplates = auth.can.manageTemplates === true;
    const canManageGoogleSheets = auth.can.manageGoogleSheets === true;
    const canManageGoogleTagManager = auth.can.manageGoogleTagManager === true;
    const canManageMetaPixel = auth.can.manageMetaPixel === true;
    const canManageTelegram = auth.can.manageTelegram === true;
    const canManageN8n = auth.can.manageN8n === true;
    const canViewSubmissions = auth.can.viewSubmissions === true;

    const [createOpen, setCreateOpen] = useState(false);
    const [templateTarget, setTemplateTarget] =
        useState<AdminFormListItem | null>(null);
    const [archiveTarget, setArchiveTarget] =
        useState<AdminFormListItem | null>(null);
    const [archiving, setArchiving] = useState(false);
    const [archiveErrors, setArchiveErrors] = useState<string[]>([]);
    const [deleteTarget, setDeleteTarget] = useState<AdminFormListItem | null>(
        null,
    );
    const [deleting, setDeleting] = useState(false);
    const [deleteConfirmation, setDeleteConfirmation] = useState('');
    const [deleteErrors, setDeleteErrors] = useState<string[]>([]);
    const [embedTarget, setEmbedTarget] = useState<AdminFormListItem | null>(
        null,
    );
    const [refreshing, setRefreshing] = useState(false);
    const [selectedCategory, setSelectedCategory] = useState<string>('');

    const activeCategories = categories.filter(
        (category) => category.is_active,
    );
    const fallbackCategoryId = defaultActiveCategoryId(categories);

    const createForm = useForm<{
        name: string;
        category_id: string;
        template_id: string;
    }>({
        name: '',
        category_id: fallbackCategoryId,
        template_id: '',
    });

    const templateForm = useForm<{ name: string; description: string }>({
        name: '',
        description: '',
    });

    const openCreate = (): void => {
        createForm.clearErrors();
        createForm.setData({
            name: '',
            category_id: defaultActiveCategoryId(categories),
            template_id: '',
        });
        setCreateOpen(true);
    };

    const openTemplate = (form: AdminFormListItem): void => {
        templateForm.clearErrors();
        templateForm.setData({
            name: form.name,
            description: '',
        });
        setTemplateTarget(form);
    };

    const submitTemplate = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (!templateTarget) {
            return;
        }

        templateForm.post(`/admin/forms/${templateTarget.slug}/template`, {
            preserveScroll: true,
            onSuccess: () => {
                setTemplateTarget(null);
                templateForm.reset();
            },
        });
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
                `/admin/forms/${archiveTarget.slug}/archive`,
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

    const copyPublicLink = async (slug: string): Promise<void> => {
        const copied = await copyTextToClipboard(formPublicUrl(slug));

        if (copied) {
            toast.success('Link form publik disalin.');
        } else {
            toast.error(
                'Gagal menyalin link. Buka form lalu salin URL dari browser.',
            );
        }
    };

    const embedSnippet =
        embedTarget !== null
            ? buildFormEmbedSnippet(embedTarget.slug, embedTarget.name)
            : '';

    const copyEmbedSnippet = async (): Promise<void> => {
        if (embedSnippet === '') {
            return;
        }

        const copied = await copyTextToClipboard(embedSnippet);

        if (copied) {
            toast.success('Kode embed disalin.');
        } else {
            toast.error(
                'Gagal menyalin kode embed. Pilih teks kode lalu salin secara manual.',
            );
        }
    };

    const openDelete = (form: AdminFormListItem): void => {
        setDeleteConfirmation('');
        setDeleteErrors([]);
        setDeleteTarget(form);
    };

    const closeDelete = (): void => {
        if (deleting) {
            return;
        }

        setDeleteTarget(null);
        setDeleteConfirmation('');
        setDeleteErrors([]);
    };

    const confirmDelete = (): void => {
        if (deleteTarget === null || deleting) {
            return;
        }

        setDeleting(true);
        setDeleteErrors([]);

        router.delete(`/admin/forms/${deleteTarget.slug}`, {
            preserveScroll: true,
            data: { confirmation_name: deleteConfirmation },
            onSuccess: () => {
                setDeleteTarget(null);
                setDeleteConfirmation('');
                setDeleteErrors([]);
            },
            onError: (raw) => {
                const messages = flattenInertiaErrors(
                    raw as unknown as Record<string, unknown>,
                );
                setDeleteErrors(
                    messages.length > 0
                        ? messages
                        : ['Gagal menghapus form. Silakan coba lagi.'],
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
                setDeleting(false);
            },
        });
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
            key: 'category',
            header: 'Kategori',
            render: (row) => (
                <span className="inline-flex rounded-md border border-border bg-muted/50 px-2 py-0.5 text-xs font-medium text-foreground">
                    {row.category.name}
                </span>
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
                    {canViewSubmissions && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={`/forms/${row.slug}/submissions`}>
                                <FileText aria-hidden="true" />
                                Respons ({row.submissions_count})
                            </Link>
                        </Button>
                    )}
                    {row.status === 'published' && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => void copyPublicLink(row.slug)}
                        >
                            <Copy aria-hidden="true" />
                            Salin Link
                        </Button>
                    )}
                    {row.status === 'published' && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setEmbedTarget(row)}
                        >
                            <Globe aria-hidden="true" />
                            Embed
                        </Button>
                    )}
                    <Button asChild variant="outline" size="sm">
                        <Link href={`/admin/forms/${row.slug}/builder`}>
                            {row.status === 'archived'
                                ? 'Lihat'
                                : 'Buka Builder'}
                        </Link>
                    </Button>
                    {canManageTemplates && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={refreshing || archiving}
                            onClick={() => openTemplate(row)}
                        >
                            <BookOpen aria-hidden="true" />
                            Jadikan Template
                        </Button>
                    )}
                    {canManageGoogleSheets && (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={`/admin/forms/${row.slug}/integrations/google-sheets`}
                            >
                                <FileSpreadsheet aria-hidden="true" />
                                Spreadsheet
                            </Link>
                        </Button>
                    )}
                    {canManageGoogleTagManager && (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={`/admin/forms/${row.slug}/integrations/google-tag-manager`}
                            >
                                <Code aria-hidden="true" />
                                Google Tag Manager
                            </Link>
                        </Button>
                    )}
                    {canManageMetaPixel && (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={`/admin/forms/${row.slug}/integrations/meta-pixel`}
                            >
                                <Target aria-hidden="true" />
                                Meta Pixel
                            </Link>
                        </Button>
                    )}
                    {canManageTelegram && (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={`/admin/forms/${row.slug}/integrations/telegram`}
                            >
                                <Send aria-hidden="true" />
                                Telegram
                            </Link>
                        </Button>
                    )}
                    {canManageN8n && (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={`/admin/forms/${row.slug}/integrations/n8n`}
                            >
                                <Webhook aria-hidden="true" />
                                n8n
                            </Link>
                        </Button>
                    )}
                    {canPublishForms && row.status !== 'archived' && (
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
                    {canManageForms && row.can_delete && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                            disabled={refreshing || archiving || deleting}
                            onClick={() => openDelete(row)}
                        >
                            <Trash2 aria-hidden="true" />
                            Hapus Permanen
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    const filteredForms =
        selectedCategory === ''
            ? forms
            : forms.filter(
                  (row) => String(row.category.id) === selectedCategory,
              );

    return (
        <>
            <Head title="Kelola Form" />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Kelola Form"
                    description="Buat, sunting, dan publikasikan form internal untuk tim CS."
                    actions={
                        <>
                            {canManageTelegram && (
                                <Button asChild variant="outline">
                                    <Link href="/admin/integrations/telegram">
                                        <Send aria-hidden="true" />
                                        Bot Telegram
                                    </Link>
                                </Button>
                            )}
                            <Button
                                type="button"
                                onClick={openCreate}
                                disabled={createForm.processing}
                            >
                                <FilePlus2 aria-hidden="true" />
                                Buat Form
                            </Button>
                        </>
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
                    <>
                        <div
                            className="flex flex-wrap items-center gap-2"
                            role="group"
                            aria-label="Filter kategori form"
                        >
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    selectedCategory === ''
                                        ? 'default'
                                        : 'outline'
                                }
                                aria-pressed={selectedCategory === ''}
                                onClick={() => setSelectedCategory('')}
                            >
                                Semua
                            </Button>
                            {categories.map((category) => (
                                <Button
                                    key={category.id}
                                    type="button"
                                    size="sm"
                                    variant={
                                        selectedCategory === String(category.id)
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={
                                        selectedCategory === String(category.id)
                                    }
                                    onClick={() =>
                                        setSelectedCategory(String(category.id))
                                    }
                                >
                                    {category.name}
                                    {!category.is_active ? ' (nonaktif)' : ''}
                                </Button>
                            ))}
                        </div>

                        <DataTable
                            columns={columns}
                            rows={filteredForms}
                            getRowKey={(row) => row.id}
                            caption="Daftar form"
                            empty={
                                selectedCategory === ''
                                    ? 'Belum ada form.'
                                    : 'Tidak ada form pada kategori ini.'
                            }
                            loading={refreshing}
                        />
                    </>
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

                    <div className="rounded-lg border border-dashed border-border bg-muted/30 p-3">
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div className="space-y-0.5">
                                <p className="text-sm font-medium text-foreground">
                                    Punya data export form lama?
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Buat form baru dari file CSV/XLSX; field dan
                                    tipe disusun otomatis lalu bisa dikonfirmasi
                                    sebelum disimpan.
                                </p>
                            </div>
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                className="shrink-0"
                            >
                                <Link
                                    href="/admin/forms/import"
                                    onClick={() => setCreateOpen(false)}
                                >
                                    <FileUp aria-hidden="true" />
                                    Buat Form dari Import
                                </Link>
                            </Button>
                        </div>
                    </div>

                    <form
                        id="create-form"
                        onSubmit={submitCreate}
                        className="space-y-3"
                        noValidate
                    >
                        {activeCategories.length === 0 && (
                            <Alert className="border-brand-accent/40 bg-brand-accent/10">
                                <AlertTitle>
                                    Belum ada kategori aktif
                                </AlertTitle>
                                <AlertDescription>
                                    {canManageCategories ? (
                                        <>
                                            Tambahkan atau aktifkan kategori
                                            terlebih dahulu di{' '}
                                            <Link
                                                href="/admin/categories"
                                                className="font-medium underline underline-offset-2"
                                            >
                                                Kategori Form
                                            </Link>
                                            .
                                        </>
                                    ) : (
                                        'Minta pengguna dengan akses Kelola kategori untuk menambahkan atau mengaktifkan kategori terlebih dahulu.'
                                    )}
                                </AlertDescription>
                            </Alert>
                        )}

                        {canManageTemplates && (
                            <div className="space-y-1.5">
                                <Label htmlFor="create-form-template">
                                    Template
                                </Label>
                                <select
                                    id="create-form-template"
                                    value={createForm.data.template_id}
                                    onChange={(event) =>
                                        createForm.setData(
                                            'template_id',
                                            event.target.value,
                                        )
                                    }
                                    disabled={createForm.processing}
                                    className={FILTER_SELECT_CLASS}
                                    aria-invalid={
                                        createForm.errors.template_id
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        createForm.errors.template_id
                                            ? 'create-form-template-error'
                                            : 'create-form-template-hint'
                                    }
                                >
                                    <option value="">Form Kosong</option>
                                    {templates.map((template) => (
                                        <option
                                            key={template.id}
                                            value={String(template.id)}
                                        >
                                            {template.name}
                                        </option>
                                    ))}
                                </select>
                                <p
                                    id="create-form-template-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    {createForm.data.template_id !== ''
                                        ? 'Bagian, field, pengaturan, dan aset dari template akan disalin; judul header diganti dengan nama form baru.'
                                        : 'Mulai dari form kosong atau gunakan template yang sudah tersimpan.'}
                                </p>
                                {createForm.errors.template_id && (
                                    <p
                                        id="create-form-template-error"
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {createForm.errors.template_id}
                                    </p>
                                )}
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="create-form-category">
                                Kategori
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <select
                                id="create-form-category"
                                value={createForm.data.category_id}
                                onChange={(event) =>
                                    createForm.setData(
                                        'category_id',
                                        event.target.value,
                                    )
                                }
                                required
                                disabled={createForm.processing}
                                className={FILTER_SELECT_CLASS}
                                aria-invalid={
                                    createForm.errors.category_id
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    createForm.errors.category_id
                                        ? 'create-form-category-error'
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
                            {createForm.errors.category_id && (
                                <p
                                    id="create-form-category-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {createForm.errors.category_id}
                                </p>
                            )}
                        </div>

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
                            disabled={
                                createForm.processing ||
                                activeCategories.length === 0 ||
                                createForm.data.category_id === ''
                            }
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

            <Dialog
                open={templateTarget !== null}
                onOpenChange={(open) => {
                    if (!templateForm.processing && !open) {
                        setTemplateTarget(null);
                        templateForm.clearErrors();
                    }
                }}
            >
                <DialogContent
                    showCloseButton={!templateForm.processing}
                    onEscapeKeyDown={(event) => {
                        if (templateForm.processing) {
                            event.preventDefault();
                        }
                    }}
                    onPointerDownOutside={(event) => {
                        if (templateForm.processing) {
                            event.preventDefault();
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Jadikan Template</DialogTitle>
                        <DialogDescription>
                            {templateTarget
                                ? `Draft kerja terbaru form "${templateTarget.name}" akan disimpan sebagai template yang dapat digunakan ulang saat membuat form baru.`
                                : undefined}
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        id="template-form"
                        onSubmit={submitTemplate}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="template-name">
                                Nama template
                                <span
                                    className="ml-0.5 text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="template-name"
                                value={templateForm.data.name}
                                onChange={(event) =>
                                    templateForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                                placeholder="Mis. Template Closingan Haji Plus"
                                maxLength={150}
                                autoFocus
                                required
                                disabled={templateForm.processing}
                                aria-invalid={
                                    templateForm.errors.name ? true : undefined
                                }
                                aria-describedby={
                                    templateForm.errors.name
                                        ? 'template-name-error'
                                        : undefined
                                }
                            />
                            {templateForm.errors.name && (
                                <p
                                    id="template-name-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {templateForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="template-description">
                                Deskripsi{' '}
                                <span className="text-xs font-normal text-muted-foreground">
                                    (opsional)
                                </span>
                            </Label>
                            <Textarea
                                id="template-description"
                                value={templateForm.data.description}
                                onChange={(event) =>
                                    templateForm.setData(
                                        'description',
                                        event.target.value,
                                    )
                                }
                                placeholder="Ringkasan isi atau kegunaan template."
                                maxLength={500}
                                disabled={templateForm.processing}
                                aria-invalid={
                                    templateForm.errors.description
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    templateForm.errors.description
                                        ? 'template-description-error'
                                        : undefined
                                }
                            />
                            {templateForm.errors.description && (
                                <p
                                    id="template-description-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {templateForm.errors.description}
                                </p>
                            )}
                        </div>

                        <p className="text-xs text-muted-foreground">
                            Template menyimpan bagian, field, opsi, validasi,
                            logika, dan pengaturan tampilan. Perubahan pada form
                            ini setelahnya tidak mengubah template yang sudah
                            dibuat.
                        </p>
                    </form>

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={templateForm.processing}
                            >
                                Batal
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            form="template-form"
                            disabled={templateForm.processing}
                        >
                            {templateForm.processing && (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {templateForm.processing
                                ? 'Menyimpan…'
                                : 'Simpan Template'}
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

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closeDelete();
                    }
                }}
                title="Hapus permanen form?"
                description={
                    deleteTarget
                        ? `Form "${deleteTarget.name}" akan dihapus permanen beserta seluruh versi, draft, aset, file draft, seluruh submission/responden (termasuk revisi dan file unggahannya), integrasi, dan file importnya. Tindakan ini tidak dapat dibatalkan.`
                        : undefined
                }
                confirmLabel={deleting ? 'Menghapus...' : 'Ya, hapus permanen'}
                cancelLabel="Batal"
                destructive
                processing={deleting}
                confirmDisabled={
                    deleteTarget === null ||
                    deleteConfirmation.trim() !== deleteTarget.name
                }
                onConfirm={confirmDelete}
            >
                <div className="space-y-2">
                    {deleteTarget && deleteTarget.submissions_count > 0 && (
                        <Alert variant="destructive">
                            <AlertTitle>
                                Form memiliki {deleteTarget.submissions_count}{' '}
                                submission aktif
                            </AlertTitle>
                            <AlertDescription>
                                Seluruh submission/responden, revisi, dan file
                                terkait juga akan dihapus permanen.
                            </AlertDescription>
                        </Alert>
                    )}
                    <div className="space-y-1.5">
                        <Label htmlFor="delete-form-confirmation">
                            Ketik nama form untuk konfirmasi
                        </Label>
                        <p className="text-sm text-muted-foreground">
                            Ketik{' '}
                            <span className="font-semibold text-foreground">
                                {deleteTarget?.name}
                            </span>{' '}
                            untuk mengaktifkan tombol hapus.
                        </p>
                        <Input
                            id="delete-form-confirmation"
                            value={deleteConfirmation}
                            onChange={(event) => {
                                setDeleteConfirmation(event.target.value);
                                setDeleteErrors([]);
                            }}
                            autoComplete="off"
                            spellCheck={false}
                            disabled={deleting}
                            aria-invalid={
                                deleteErrors.length > 0 ? true : undefined
                            }
                        />
                    </div>

                    {deleteErrors.length > 0 && (
                        <Alert variant="destructive">
                            <AlertTitle>Gagal menghapus form</AlertTitle>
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
                </div>
            </ConfirmDialog>

            <Dialog
                open={embedTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setEmbedTarget(null);
                    }
                }}
            >
                <DialogContent className="flex max-h-[calc(100dvh-2rem)] flex-col gap-4 overflow-hidden sm:max-w-2xl">
                    <DialogHeader className="shrink-0 pr-8">
                        <DialogTitle>Embed Form ke Landing Page</DialogTitle>
                        <DialogDescription>
                            Tempel kode berikut di halaman WordPress (Custom
                            HTML block) untuk menampilkan form
                            {embedTarget ? ` "${embedTarget.name}"` : ''}{' '}
                            sebagai iframe. Mode embed hanya untuk tamu.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="min-h-0 flex-1 space-y-4 overflow-y-auto pr-1">
                        <Alert>
                            <Info aria-hidden="true" />
                            <AlertTitle>Tracking di landing page</AlertTitle>
                            <AlertDescription className="space-y-1.5">
                                <p>
                                    Di mode embed, iframe tidak memuat GTM
                                    maupun Meta Pixel milik form. Snippet ini
                                    meneruskan event{' '}
                                    <code>Almira.FormSubmitted</code> ke{' '}
                                    <code>dataLayer</code> WordPress (GTM) dan
                                    memanggil{' '}
                                    <code>fbq('trackCustom', ...)</code> dengan{' '}
                                    <code>eventID</code> bila Meta Pixel
                                    tersedia di halaman landing.
                                </p>
                                <p>
                                    Hanya dapat di-embed dari{' '}
                                    <code>https://almiratravel.co.id</code> dan
                                    subdomainnya (
                                    <code>https://*.almiratravel.co.id</code>
                                    ).
                                </p>
                            </AlertDescription>
                        </Alert>

                        <div className="space-y-1.5">
                            <Label htmlFor="embed-snippet">Kode Embed</Label>
                            <Textarea
                                id="embed-snippet"
                                value={embedSnippet}
                                readOnly
                                rows={10}
                                spellCheck={false}
                                className="min-h-40 font-mono text-xs"
                                onFocus={(event) =>
                                    event.currentTarget.select()
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Kode lengkap dapat disalin dengan tombol{' '}
                                <span className="font-medium text-foreground">
                                    Salin Kode Embed
                                </span>
                                ; scroll di dalam kotak kode untuk melihat
                                sisanya.
                            </p>
                        </div>
                    </div>

                    <DialogFooter className="shrink-0">
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Tutup
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            onClick={() => void copyEmbedSnippet()}
                        >
                            <Copy aria-hidden="true" />
                            Salin Kode Embed
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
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
