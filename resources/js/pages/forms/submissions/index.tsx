import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Eye,
    Pencil,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import { FilterBar } from '@/components/app/filter-bar';
import { PageHeader } from '@/components/app/page-header';
import { SubmissionRecordingBadge } from '@/components/app/status-badge';
import { ExportButtons } from '@/components/submissions/export-buttons';
import type { ExportFilterValues } from '@/components/submissions/export-buttons';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/format';
import {
    NETWORK_ERROR_MESSAGE,
    friendlyHttpStatusMessage,
    normalizeInertiaErrors,
} from '@/lib/inertia-errors';
import type {
    FormResponseFilters,
    FormResponseRow,
    FormSubmissionsIndexProps,
    PaginationLinks,
    PaginationMeta,
} from '@/types';

const DEFAULT_FILTERS: FormResponseFilters = {
    created_by: null,
    date_from: null,
    date_to: null,
    trashed: null,
};

const DEFAULT_META: PaginationMeta = {
    current_page: 1,
    last_page: 1,
    per_page: 20,
    total: 0,
};

const DEFAULT_LINKS: PaginationLinks = {
    prev: null,
    next: null,
};

const KNOWN_FILTER_ERROR_KEYS = new Set([
    'created_by',
    'date_from',
    'date_to',
    'trashed',
]);

const FILTER_SELECT_CLASS =
    'flex h-10 w-full rounded-md border border-input bg-card px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-60 md:h-9 aria-invalid:border-destructive';

type TrashedValue = '' | 'only' | 'with';
type FilterTarget = string | Record<string, string | number>;

function toIdString(value: number | null | undefined): string {
    return typeof value === 'number' && Number.isFinite(value)
        ? String(value)
        : '';
}

function toTrashedValue(
    value: FormResponseFilters['trashed'] | undefined,
): TrashedValue {
    return value === 'only' || value === 'with' ? value : '';
}

function FieldMessage({ id, messages }: { id: string; messages?: string[] }) {
    if (!messages || messages.length === 0) {
        return null;
    }

    return (
        <div
            id={id}
            role="alert"
            className="space-y-0.5 text-xs text-destructive"
        >
            {messages.map((message, index) => (
                <p key={`${index}-${message}`}>{message}</p>
            ))}
        </div>
    );
}

export default function FormSubmissionsIndex({
    form,
    filters: filtersProp,
    userOptions: userOptionsProp,
    columns: columnsProp,
    submissions: submissionsProp,
}: FormSubmissionsIndexProps) {
    const filters = filtersProp ?? DEFAULT_FILTERS;
    const userOptions = userOptionsProp ?? [];
    const answerColumns = columnsProp ?? [];
    const submissions = submissionsProp ?? {
        data: [],
        meta: DEFAULT_META,
        links: DEFAULT_LINKS,
    };

    const page = usePage();
    const { auth } = page.props;
    const canDelete = auth.can.deleteSubmissions === true;
    const canExport = auth.can.exportSubmissions === true;
    const canEdit = auth.can.editSubmissions === true;

    const serverErrors = useMemo(
        () =>
            normalizeInertiaErrors(
                page.props.errors as unknown as Record<string, unknown>,
            ),
        [page.props.errors],
    );

    const [createdBy, setCreatedBy] = useState<string>(() =>
        toIdString(filters.created_by),
    );
    const [dateFrom, setDateFrom] = useState<string>(
        () => filters.date_from ?? '',
    );
    const [dateTo, setDateTo] = useState<string>(() => filters.date_to ?? '');
    const [trashed, setTrashed] = useState<TrashedValue>(() =>
        toTrashedValue(filters.trashed),
    );

    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [lastTarget, setLastTarget] = useState<FilterTarget | null>(null);

    useEffect(() => {
        setCreatedBy(toIdString(filters.created_by));
        setDateFrom(filters.date_from ?? '');
        setDateTo(filters.date_to ?? '');
        setTrashed(toTrashedValue(filters.trashed));
    }, [
        filters.created_by,
        filters.date_from,
        filters.date_to,
        filters.trashed,
    ]);

    useEffect(() => {
        const offHttpException = router.on('httpException', (event) => {
            event.preventDefault();
            toast.error(
                friendlyHttpStatusMessage(event.detail.response.status),
            );
        });
        const offNetworkError = router.on('networkError', (event) => {
            event.preventDefault();
            toast.error(NETWORK_ERROR_MESSAGE);
        });

        return () => {
            offHttpException();
            offNetworkError();
        };
    }, []);

    const navigateTo = useCallback(
        (target: FilterTarget): void => {
            setLoading(true);
            setLoadError(null);
            setLastTarget(target);

            const options = {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => {
                    setLoading(false);
                },
                onHttpException: (response: { status: number }): false => {
                    setLoading(false);
                    setLoadError(friendlyHttpStatusMessage(response.status));

                    return false;
                },
                onNetworkError: (): false => {
                    setLoading(false);
                    setLoadError(NETWORK_ERROR_MESSAGE);

                    return false;
                },
            };

            if (typeof target === 'string') {
                router.get(target, {}, options);
            } else {
                router.get(`/forms/${form.slug}/submissions`, target, options);
            }
        },
        [form.slug],
    );

    const dateRangeError =
        dateFrom !== '' && dateTo !== '' && dateFrom > dateTo
            ? 'Tanggal "Dari" tidak boleh lebih besar dari tanggal "Sampai".'
            : null;

    const buildLocalParams = useCallback((): Record<
        string,
        string | number
    > => {
        const params: Record<string, string | number> = {};

        if (createdBy !== '' && Number.isFinite(Number(createdBy))) {
            params.created_by = Number(createdBy);
        }

        if (dateFrom !== '') {
            params.date_from = dateFrom;
        }

        if (dateTo !== '') {
            params.date_to = dateTo;
        }

        if (canDelete && trashed !== '') {
            params.trashed = trashed;
        }

        return params;
    }, [createdBy, dateFrom, dateTo, canDelete, trashed]);

    const handleApply = useCallback((): void => {
        if (dateRangeError) {
            document.getElementById('filter-date-to')?.focus();

            return;
        }

        navigateTo(buildLocalParams());
    }, [dateRangeError, buildLocalParams, navigateTo]);

    const handleReset = useCallback((): void => {
        setCreatedBy('');
        setDateFrom('');
        setDateTo('');
        setTrashed('');
        navigateTo({});
    }, [navigateTo]);

    const handleRetry = useCallback((): void => {
        if (lastTarget !== null) {
            navigateTo(lastTarget);

            return;
        }

        setLoadError(null);
        setLoading(true);
        router.reload({
            only: ['filters', 'userOptions', 'columns', 'submissions'],
            onFinish: () => {
                setLoading(false);
            },
        });
    }, [lastTarget, navigateTo]);

    const exportFilters = useMemo<ExportFilterValues>(
        () => ({
            created_by:
                createdBy !== '' && Number.isFinite(Number(createdBy))
                    ? Number(createdBy)
                    : null,
            date_from: dateFrom !== '' ? dateFrom : null,
            date_to: dateTo !== '' ? dateTo : null,
            trashed:
                canDelete && (trashed === 'only' || trashed === 'with')
                    ? trashed
                    : null,
        }),
        [createdBy, dateFrom, dateTo, canDelete, trashed],
    );

    const fieldErrors = {
        created_by: serverErrors.created_by,
        date_from: serverErrors.date_from,
        date_to: [
            ...(serverErrors.date_to ?? []),
            ...(dateRangeError ? [dateRangeError] : []),
        ],
    };

    const generalErrors = Object.entries(serverErrors)
        .filter(([key]) => !KNOWN_FILTER_ERROR_KEYS.has(key))
        .flatMap(([, messages]) => messages);

    const rows = submissions.data ?? [];
    const meta = submissions.meta ?? DEFAULT_META;
    const links = submissions.links ?? DEFAULT_LINKS;

    const hasActiveFilters =
        filters.created_by !== null ||
        filters.date_from !== null ||
        filters.date_to !== null ||
        filters.trashed !== null;
    const trashedOnly = filters.trashed === 'only';

    const emptyTitle = trashedOnly
        ? 'Sampah kosong.'
        : hasActiveFilters
          ? 'Tidak ada submission yang cocok.'
          : 'Belum ada submission untuk form ini.';
    const emptyDescription = trashedOnly
        ? 'Submission yang dihapus Admin akan tampil di sini dan dapat dipulihkan.'
        : hasActiveFilters
          ? 'Coba ubah atau reset filter untuk melihat submission lain.'
          : 'Submission yang dikirim lewat form ini akan tampil di sini.';

    const hasSelectedUserOption = userOptions.some(
        (option) => String(option.id) === createdBy,
    );

    const tableColumns: DataTableColumn<FormResponseRow>[] = [
        {
            key: 'submitted_at',
            header: 'Waktu Submit',
            render: (row) => (
                <div className="space-y-1">
                    <time
                        dateTime={row.submitted_at}
                        className="whitespace-nowrap"
                    >
                        {formatDateTime(row.submitted_at)}
                    </time>
                    <div className="flex flex-wrap items-center gap-1">
                        <SubmissionRecordingBadge recorded={row.is_recorded} />
                        <Badge variant="outline">
                            Rev {row.current_revision_no}
                        </Badge>
                        {row.is_deleted && (
                            <Badge
                                variant="outline"
                                className="border-destructive/40 text-destructive"
                            >
                                Terhapus
                            </Badge>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'created_by',
            header: 'Pengisi',
            render: (row) => (
                <span className="whitespace-nowrap">{row.created_by.name}</span>
            ),
        },
        ...answerColumns.map((column, index) => ({
            key: `answer-${column.key || index}`,
            header: column.label,
            className: 'max-w-[260px]',
            headerClassName: 'max-w-[260px] truncate',
            render: (row: FormResponseRow) => {
                const value = row.values?.[column.key] ?? '';

                if (value === '') {
                    return (
                        <span
                            className="text-muted-foreground"
                            aria-label="Kosong"
                        >
                            —
                        </span>
                    );
                }

                return (
                    <span
                        className="block max-w-[260px] truncate"
                        title={value}
                    >
                        {value}
                    </span>
                );
            },
        })),
        {
            key: 'actions',
            header: 'Aksi',
            render: (row) => (
                <div className="flex flex-wrap items-center gap-1.5">
                    <Button asChild variant="outline" size="sm">
                        <Link href={`/submissions/${row.id}`}>
                            <Eye aria-hidden="true" />
                            Lihat
                        </Link>
                    </Button>
                    {canEdit && !row.is_deleted && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={`/submissions/${row.id}/edit`}>
                                <Pencil aria-hidden="true" />
                                Edit
                            </Link>
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title={`Respons ${form.name}`} />
            <div className="space-y-6 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href="/forms">
                            <ArrowLeft aria-hidden="true" />
                            Kembali ke daftar form
                        </Link>
                    </Button>
                </div>

                <PageHeader
                    title={`Respons: ${form.name}`}
                    description={`Kategori: ${form.category?.name ?? '—'} · Submission yang dikirim melalui form ini.`}
                    actions={
                        canExport ? (
                            <ExportButtons
                                formId={form.id}
                                filters={exportFilters}
                                canDelete={canDelete}
                                disabledReason={dateRangeError}
                            />
                        ) : undefined
                    }
                />

                <FilterBar
                    onApply={handleApply}
                    onReset={handleReset}
                    processing={loading}
                >
                    <div className="space-y-1.5">
                        <Label htmlFor="response-filter-created-by">CS</Label>
                        <select
                            id="response-filter-created-by"
                            value={createdBy}
                            onChange={(event) =>
                                setCreatedBy(event.target.value)
                            }
                            className={FILTER_SELECT_CLASS}
                            aria-invalid={
                                fieldErrors.created_by &&
                                fieldErrors.created_by.length > 0
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                fieldErrors.created_by &&
                                fieldErrors.created_by.length > 0
                                    ? 'response-filter-created-by-error'
                                    : undefined
                            }
                        >
                            <option value="">Semua CS</option>
                            {createdBy !== '' && !hasSelectedUserOption && (
                                <option value={createdBy}>
                                    Pengguna #{createdBy}
                                </option>
                            )}
                            {userOptions.map((option) => (
                                <option
                                    key={option.id}
                                    value={String(option.id)}
                                >
                                    {option.name}
                                </option>
                            ))}
                        </select>
                        <FieldMessage
                            id="response-filter-created-by-error"
                            messages={fieldErrors.created_by}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="response-filter-date-from">
                            Dari tanggal
                        </Label>
                        <input
                            id="response-filter-date-from"
                            type="date"
                            value={dateFrom}
                            onChange={(event) =>
                                setDateFrom(event.target.value)
                            }
                            className={FILTER_SELECT_CLASS}
                            aria-invalid={
                                fieldErrors.date_from &&
                                fieldErrors.date_from.length > 0
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                fieldErrors.date_from &&
                                fieldErrors.date_from.length > 0
                                    ? 'response-filter-date-from-error'
                                    : undefined
                            }
                        />
                        <FieldMessage
                            id="response-filter-date-from-error"
                            messages={fieldErrors.date_from}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="response-filter-date-to">
                            Sampai tanggal
                        </Label>
                        <input
                            id="response-filter-date-to"
                            type="date"
                            value={dateTo}
                            onChange={(event) => setDateTo(event.target.value)}
                            className={FILTER_SELECT_CLASS}
                            aria-invalid={
                                fieldErrors.date_to &&
                                fieldErrors.date_to.length > 0
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                fieldErrors.date_to &&
                                fieldErrors.date_to.length > 0
                                    ? 'response-filter-date-to-error'
                                    : undefined
                            }
                        />
                        <FieldMessage
                            id="response-filter-date-to-error"
                            messages={fieldErrors.date_to}
                        />
                    </div>

                    {canDelete && (
                        <div className="space-y-1.5">
                            <Label htmlFor="response-filter-trashed">
                                Status
                            </Label>
                            <select
                                id="response-filter-trashed"
                                value={trashed}
                                onChange={(event) =>
                                    setTrashed(
                                        event.target.value as TrashedValue,
                                    )
                                }
                                className={FILTER_SELECT_CLASS}
                                aria-invalid={
                                    serverErrors.trashed &&
                                    serverErrors.trashed.length > 0
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    serverErrors.trashed &&
                                    serverErrors.trashed.length > 0
                                        ? 'response-filter-trashed-error'
                                        : undefined
                                }
                            >
                                <option value="">Aktif</option>
                                <option value="only">Terhapus</option>
                                <option value="with">Semua</option>
                            </select>
                            <FieldMessage
                                id="response-filter-trashed-error"
                                messages={serverErrors.trashed}
                            />
                        </div>
                    )}
                </FilterBar>

                {generalErrors.length > 0 && (
                    <Alert variant="destructive">
                        <AlertTitle>Filter tidak valid</AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc space-y-1 pl-4 text-xs">
                                {generalErrors.map((message, index) => (
                                    <li key={`${index}-${message}`}>
                                        {message}
                                    </li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}

                <DataTable
                    columns={tableColumns}
                    rows={rows}
                    getRowKey={(row) => row.id}
                    loading={loading}
                    error={loadError}
                    onRetry={handleRetry}
                    caption={`Respons ${form.name}`}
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

                {meta.total > 0 && !loadError && (
                    <nav
                        aria-label="Paginasi respons form"
                        className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p className="text-sm text-muted-foreground">
                            Halaman {meta.current_page} dari{' '}
                            {Math.max(1, meta.last_page)} · {meta.total}{' '}
                            submission
                        </p>
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={!links.prev || loading}
                                onClick={() => {
                                    if (links.prev) {
                                        navigateTo(links.prev);
                                    }
                                }}
                            >
                                <ChevronLeft aria-hidden="true" />
                                Sebelumnya
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={!links.next || loading}
                                onClick={() => {
                                    if (links.next) {
                                        navigateTo(links.next);
                                    }
                                }}
                            >
                                Berikutnya
                                <ChevronRight aria-hidden="true" />
                            </Button>
                        </div>
                    </nav>
                )}
            </div>
        </>
    );
}

FormSubmissionsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Form',
            href: '/forms',
        },
        {
            title: 'Respons',
            href: '/forms',
        },
    ],
};
