import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, History, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { DataTable } from '@/components/app/data-table';
import type { DataTableColumn } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { FilterBar } from '@/components/app/filter-bar';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    NETWORK_ERROR_MESSAGE,
    friendlyHttpStatusMessage,
    normalizeInertiaErrors,
} from '@/lib/inertia-errors';
import { formatDateTime } from '@/lib/format';
import type {
    ActivityHistoryFilters,
    ActivityHistoryItem,
    AdminHistoryIndexProps,
    PaginationLinks,
    PaginationMeta,
} from '@/types';

const DEFAULT_FILTERS: ActivityHistoryFilters = {
    user_id: null,
    action: null,
    subject_type: null,
    date_from: null,
    date_to: null,
};

const DEFAULT_ACTIVITIES = {
    data: [] as ActivityHistoryItem[],
    meta: {
        current_page: 1,
        last_page: 1,
        per_page: 20,
        total: 0,
    } satisfies PaginationMeta,
    links: { prev: null, next: null } satisfies PaginationLinks,
};

const FILTER_SELECT_CLASS =
    'flex h-10 w-full rounded-md border border-input bg-card px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-60 md:h-9 aria-invalid:border-destructive';

const KNOWN_FILTER_ERROR_KEYS = new Set([
    'user_id',
    'action',
    'subject_type',
    'date_from',
    'date_to',
]);

type FilterTarget = string | Record<string, string | number>;

function toIdString(value: number | null | undefined): string {
    return typeof value === 'number' && Number.isFinite(value)
        ? String(value)
        : '';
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

export default function AdminHistoryIndex({
    filters: filtersProp,
    userOptions: userOptionsProp,
    actionOptions: actionOptionsProp,
    subjectTypeOptions: subjectTypeOptionsProp,
    activities: activitiesProp,
}: AdminHistoryIndexProps) {
    const filters = filtersProp ?? DEFAULT_FILTERS;
    const userOptions = userOptionsProp ?? [];
    const actionOptions = actionOptionsProp ?? [];
    const subjectTypeOptions = subjectTypeOptionsProp ?? [];
    const activities = activitiesProp ?? DEFAULT_ACTIVITIES;

    const page = usePage();
    const serverErrors = useMemo(
        () =>
            normalizeInertiaErrors(
                page.props.errors as unknown as Record<string, unknown>,
            ),
        [page.props.errors],
    );

    const [userId, setUserId] = useState<string>(() =>
        toIdString(filters.user_id),
    );
    const [action, setAction] = useState<string>(() => filters.action ?? '');
    const [subjectType, setSubjectType] = useState<string>(
        () => filters.subject_type ?? '',
    );
    const [dateFrom, setDateFrom] = useState<string>(
        () => filters.date_from ?? '',
    );
    const [dateTo, setDateTo] = useState<string>(() => filters.date_to ?? '');
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [lastTarget, setLastTarget] = useState<FilterTarget | null>(null);

    useEffect(() => {
        setUserId(toIdString(filters.user_id));
        setAction(filters.action ?? '');
        setSubjectType(filters.subject_type ?? '');
        setDateFrom(filters.date_from ?? '');
        setDateTo(filters.date_to ?? '');
    }, [
        filters.user_id,
        filters.action,
        filters.subject_type,
        filters.date_from,
        filters.date_to,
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

    const navigateTo = useCallback((target: FilterTarget): void => {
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
            router.get('/admin/history', target, options);
        }
    }, []);

    const dateRangeError =
        dateFrom !== '' && dateTo !== '' && dateFrom > dateTo
            ? 'Tanggal "Sampai" tidak boleh lebih awal dari tanggal "Dari".'
            : null;

    const handleApply = useCallback((): void => {
        if (dateRangeError) {
            document.getElementById('history-filter-date-to')?.focus();

            return;
        }

        const params: Record<string, string | number> = {};

        if (userId !== '') {
            params.user_id = Number(userId);
        }

        if (action !== '') {
            params.action = action;
        }

        if (subjectType !== '') {
            params.subject_type = subjectType;
        }

        if (dateFrom !== '') {
            params.date_from = dateFrom;
        }

        if (dateTo !== '') {
            params.date_to = dateTo;
        }

        navigateTo(params);
    }, [
        action,
        dateFrom,
        dateRangeError,
        dateTo,
        navigateTo,
        subjectType,
        userId,
    ]);

    const handleReset = useCallback((): void => {
        setUserId('');
        setAction('');
        setSubjectType('');
        setDateFrom('');
        setDateTo('');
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
            only: [
                'filters',
                'userOptions',
                'actionOptions',
                'subjectTypeOptions',
                'activities',
            ],
            onFinish: () => {
                setLoading(false);
            },
        });
    }, [lastTarget, navigateTo]);

    const rows = activities.data ?? [];
    const meta = activities.meta ?? DEFAULT_ACTIVITIES.meta;
    const links = activities.links ?? DEFAULT_ACTIVITIES.links;

    const hasActiveFilters =
        filters.user_id !== null ||
        filters.action !== null ||
        filters.subject_type !== null ||
        filters.date_from !== null ||
        filters.date_to !== null;

    const generalErrors = Object.entries(serverErrors)
        .filter(([key]) => !KNOWN_FILTER_ERROR_KEYS.has(key))
        .flatMap(([, messages]) => messages);

    const columns: DataTableColumn<ActivityHistoryItem>[] = [
        {
            key: 'created_at',
            header: 'Waktu',
            render: (row) => (
                <time
                    dateTime={row.created_at}
                    className="text-xs whitespace-nowrap text-muted-foreground"
                >
                    {formatDateTime(row.created_at)}
                </time>
            ),
        },
        {
            key: 'actor',
            header: 'Pelaku',
            render: (row) => (
                <span className="font-medium whitespace-nowrap text-foreground">
                    {row.actor.name}
                </span>
            ),
        },
        {
            key: 'action',
            header: 'Aktivitas',
            className: 'max-w-xl',
            render: (row) => (
                <div className="space-y-1">
                    <Badge variant="secondary">{row.action_label}</Badge>
                    <p className="text-xs break-words text-muted-foreground">
                        {row.summary}
                    </p>
                </div>
            ),
        },
        {
            key: 'subject',
            header: 'Objek',
            render: (row) => (
                <div className="space-y-0.5">
                    {row.subject_url ? (
                        <Link
                            href={row.subject_url}
                            className="text-sm font-medium text-primary underline underline-offset-2"
                        >
                            {row.subject_label ?? row.subject_type_label ?? '-'}
                        </Link>
                    ) : (
                        <span className="text-sm text-foreground">
                            {row.subject_label ?? row.subject_type_label ?? '-'}
                        </span>
                    )}
                    {row.subject_type_label && row.subject_label && (
                        <p className="text-xs text-muted-foreground">
                            {row.subject_type_label}
                        </p>
                    )}
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Riwayat Aktivitas" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Riwayat Aktivitas"
                    description="Catatan internal aktivitas pengguna pada form, submission, pengguna, role, dan template."
                />

                <FilterBar
                    onApply={handleApply}
                    onReset={handleReset}
                    processing={loading}
                >
                    <div className="space-y-1.5">
                        <Label htmlFor="history-filter-user">Pengguna</Label>
                        <select
                            id="history-filter-user"
                            value={userId}
                            onChange={(event) => setUserId(event.target.value)}
                            className={FILTER_SELECT_CLASS}
                            aria-invalid={
                                serverErrors.user_id &&
                                serverErrors.user_id.length > 0
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                serverErrors.user_id &&
                                serverErrors.user_id.length > 0
                                    ? 'history-filter-user-error'
                                    : undefined
                            }
                        >
                            <option value="">Semua pengguna</option>
                            {userId !== '' &&
                                !userOptions.some(
                                    (option) => String(option.id) === userId,
                                ) && (
                                    <option value={userId}>
                                        Pengguna #{userId}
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
                            id="history-filter-user-error"
                            messages={serverErrors.user_id}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="history-filter-action">Aksi</Label>
                        <select
                            id="history-filter-action"
                            value={action}
                            onChange={(event) => setAction(event.target.value)}
                            className={FILTER_SELECT_CLASS}
                        >
                            <option value="">Semua aksi</option>
                            {action !== '' &&
                                !actionOptions.some(
                                    (option) => option.value === action,
                                ) && <option value={action}>{action}</option>}
                            {actionOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="history-filter-subject">Objek</Label>
                        <select
                            id="history-filter-subject"
                            value={subjectType}
                            onChange={(event) =>
                                setSubjectType(event.target.value)
                            }
                            className={FILTER_SELECT_CLASS}
                        >
                            <option value="">Semua objek</option>
                            {subjectTypeOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="history-filter-date-from">
                            Dari tanggal
                        </Label>
                        <input
                            id="history-filter-date-from"
                            type="date"
                            value={dateFrom}
                            onChange={(event) =>
                                setDateFrom(event.target.value)
                            }
                            className={FILTER_SELECT_CLASS}
                        />
                        <FieldMessage
                            id="history-filter-date-from-error"
                            messages={serverErrors.date_from}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="history-filter-date-to">
                            Sampai tanggal
                        </Label>
                        <input
                            id="history-filter-date-to"
                            type="date"
                            value={dateTo}
                            onChange={(event) => setDateTo(event.target.value)}
                            className={FILTER_SELECT_CLASS}
                            aria-invalid={
                                dateRangeError ||
                                (serverErrors.date_to &&
                                    serverErrors.date_to.length > 0)
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                dateRangeError ||
                                (serverErrors.date_to &&
                                    serverErrors.date_to.length > 0)
                                    ? 'history-filter-date-to-error'
                                    : undefined
                            }
                        />
                        <FieldMessage
                            id="history-filter-date-to-error"
                            messages={[
                                ...(serverErrors.date_to ?? []),
                                ...(dateRangeError ? [dateRangeError] : []),
                            ]}
                        />
                    </div>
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

                {rows.length === 0 && !loading && loadError === null ? (
                    <EmptyState
                        icon={History}
                        title={
                            hasActiveFilters
                                ? 'Tidak ada aktivitas yang cocok.'
                                : 'Belum ada riwayat aktivitas.'
                        }
                        description={
                            hasActiveFilters
                                ? 'Coba ubah atau reset filter untuk melihat aktivitas lain.'
                                : 'Aktivitas pengguna pada form, submission, dan administrasi akan tampil di sini.'
                        }
                        action={
                            hasActiveFilters ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={handleReset}
                                >
                                    <RefreshCw aria-hidden="true" />
                                    Reset filter
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <DataTable
                        columns={columns}
                        rows={rows}
                        getRowKey={(row) => row.id}
                        caption="Daftar riwayat aktivitas"
                        empty="Belum ada riwayat aktivitas."
                        loading={loading}
                        error={loadError}
                        onRetry={handleRetry}
                    />
                )}

                {meta.total > 0 && !loadError && (
                    <nav
                        aria-label="Paginasi riwayat aktivitas"
                        className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p className="text-sm text-muted-foreground">
                            Halaman {meta.current_page} dari{' '}
                            {Math.max(1, meta.last_page)} · {meta.total}{' '}
                            aktivitas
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

AdminHistoryIndex.layout = {
    breadcrumbs: [
        {
            title: 'Riwayat Aktivitas',
            href: '/admin/history',
        },
    ],
};
