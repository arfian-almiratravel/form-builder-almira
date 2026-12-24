import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRight,
    Copy,
    FileText,
    LayoutGrid,
    RefreshCw,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { copyTextToClipboard, formPublicUrl } from '@/lib/clipboard';
import { formatDateTime } from '@/lib/format';
import { index } from '@/routes/forms';
import type { FormsIndexProps } from '@/types';

function friendlyStatusMessage(status: number): string {
    if (status === 401) {
        return 'Sesi Anda telah berakhir. Silakan masuk kembali.';
    }

    if (status === 403) {
        return 'Anda tidak memiliki akses untuk tindakan ini.';
    }

    if (status >= 500) {
        return 'Terjadi kesalahan pada server. Silakan coba lagi.';
    }

    return 'Daftar form gagal dimuat. Silakan coba lagi.';
}

export default function FormsIndex({ forms = [] }: FormsIndexProps) {
    const { auth } = usePage().props;
    const canViewSubmissions = auth.can.viewSubmissions === true;

    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [activeCategoryId, setActiveCategoryId] = useState<number | null>(
        null,
    );

    const categories = useMemo(() => {
        const map = new Map<number, string>();

        for (const form of forms) {
            if (form.category) {
                map.set(form.category.id, form.category.name);
            }
        }

        return Array.from(map.entries()).map(([id, name]) => ({ id, name }));
    }, [forms]);

    useEffect(() => {
        if (
            activeCategoryId !== null &&
            !categories.some((category) => category.id === activeCategoryId)
        ) {
            setActiveCategoryId(null);
        }
    }, [activeCategoryId, categories]);

    const visibleForms =
        activeCategoryId === null
            ? forms
            : forms.filter((form) => form.category?.id === activeCategoryId);

    const handleCopyLink = async (slug: string): Promise<void> => {
        const copied = await copyTextToClipboard(formPublicUrl(slug));

        if (copied) {
            toast.success('Link form publik disalin.');
        } else {
            toast.error(
                'Gagal menyalin link. Buka form lalu salin URL dari browser.',
            );
        }
    };

    useEffect(() => {
        const offStart = router.on('start', () => {
            setLoading(true);
            setLoadError(null);
        });
        const offFinish = router.on('finish', () => {
            setLoading(false);
        });
        const offHttpException = router.on('httpException', (event) => {
            event.preventDefault();
            setLoading(false);
            setLoadError(friendlyStatusMessage(event.detail.response.status));
        });
        const offNetworkError = router.on('networkError', (event) => {
            event.preventDefault();
            setLoading(false);
            setLoadError(
                'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
            );
        });

        return () => {
            offStart();
            offFinish();
            offHttpException();
            offNetworkError();
        };
    }, []);

    return (
        <>
            <Head title="Form" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Form"
                    description="Pilih form yang sudah dipublikasikan untuk diisi."
                />

                {loadError ? (
                    <div
                        role="alert"
                        className="flex flex-col items-center gap-3 rounded-xl border border-destructive/40 bg-destructive/5 px-6 py-8 text-center"
                    >
                        <AlertCircle
                            className="size-6 text-destructive"
                            aria-hidden="true"
                        />
                        <div className="space-y-1">
                            <p className="text-sm font-medium text-destructive">
                                Gagal memuat daftar form.
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {loadError}
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => router.reload({ only: ['forms'] })}
                        >
                            <RefreshCw aria-hidden="true" />
                            Coba lagi
                        </Button>
                    </div>
                ) : loading ? (
                    <div
                        role="status"
                        aria-live="polite"
                        aria-label="Memuat daftar form"
                        className="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
                    >
                        {Array.from({ length: 3 }).map((_, cardIndex) => (
                            <Card key={cardIndex} className="gap-4">
                                <CardHeader className="space-y-3">
                                    <div className="flex items-center justify-between gap-2">
                                        <Skeleton className="h-5 w-2/3" />
                                        <Skeleton className="h-5 w-10" />
                                    </div>
                                    <Skeleton className="h-4 w-full" />
                                    <Skeleton className="h-4 w-4/5" />
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    <Skeleton className="h-5 w-32" />
                                    <Skeleton className="h-9 w-full sm:w-32" />
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                ) : forms.length === 0 ? (
                    <EmptyState
                        icon={LayoutGrid}
                        title="Belum ada form yang dipublikasikan."
                        description="Form yang diterbitkan Admin akan muncul di sini."
                    />
                ) : (
                    <>
                        {categories.length > 0 && (
                            <div
                                className="flex flex-wrap items-center gap-2"
                                role="group"
                                aria-label="Filter kategori form"
                            >
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={
                                        activeCategoryId === null
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={activeCategoryId === null}
                                    onClick={() => setActiveCategoryId(null)}
                                >
                                    Semua
                                </Button>
                                {categories.map((category) => (
                                    <Button
                                        key={category.id}
                                        type="button"
                                        size="sm"
                                        variant={
                                            activeCategoryId === category.id
                                                ? 'default'
                                                : 'outline'
                                        }
                                        aria-pressed={
                                            activeCategoryId === category.id
                                        }
                                        onClick={() =>
                                            setActiveCategoryId(category.id)
                                        }
                                    >
                                        {category.name}
                                    </Button>
                                ))}
                            </div>
                        )}

                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {visibleForms.map((form) => (
                                <Card key={form.id} className="gap-4">
                                    <CardHeader className="space-y-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <CardTitle className="text-base">
                                                {form.name}
                                            </CardTitle>
                                            <div className="flex shrink-0 flex-col items-end gap-1">
                                                <Badge variant="secondary">
                                                    {form.category?.name ?? '—'}
                                                </Badge>
                                                <Badge
                                                    variant="outline"
                                                    title="Nomor revisi form"
                                                >
                                                    v
                                                    {form.published_revision_no ??
                                                        form.published_version_no}
                                                </Badge>
                                            </div>
                                        </div>
                                        {form.description && (
                                            <CardDescription>
                                                {form.description}
                                            </CardDescription>
                                        )}
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        {form.draft && (
                                            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                <Badge variant="secondary">
                                                    Draft tersimpan
                                                </Badge>
                                                <span>
                                                    {formatDateTime(
                                                        form.draft.updated_at,
                                                    )}
                                                </span>
                                            </div>
                                        )}
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Button
                                                asChild
                                                className="w-full sm:w-auto"
                                            >
                                                <Link
                                                    href={`/forms/${form.slug}`}
                                                >
                                                    {form.draft
                                                        ? 'Lanjutkan Draft'
                                                        : 'Isi Form'}
                                                    <ArrowRight
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </Link>
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="w-full sm:w-auto"
                                                onClick={() =>
                                                    void handleCopyLink(
                                                        form.slug,
                                                    )
                                                }
                                            >
                                                <Copy
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                Salin Link
                                            </Button>
                                            {canViewSubmissions && (
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    className="w-full sm:w-auto"
                                                >
                                                    <Link
                                                        href={`/forms/${form.slug}/submissions`}
                                                    >
                                                        <FileText
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                        Respons (
                                                        {form.submissions_count ??
                                                            0}
                                                        )
                                                    </Link>
                                                </Button>
                                            )}
                                        </div>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

FormsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Form',
            href: index(),
        },
    ],
};
