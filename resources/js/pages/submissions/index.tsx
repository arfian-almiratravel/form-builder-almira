import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, FileUp } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { FilterBar } from '@/components/app/filter-bar';
import { PageHeader } from '@/components/app/page-header';
import { ExportButtons } from '@/components/submissions/export-buttons';
import type { ExportFilterValues } from '@/components/submissions/export-buttons';
import { SubmissionFormChart } from '@/components/submissions/submission-form-chart';
import { SubmissionTable } from '@/components/submissions/submission-table';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    NETWORK_ERROR_MESSAGE,
    friendlyHttpStatusMessage,
    normalizeInertiaErrors,
} from '@/lib/inertia-errors';
import type {
    SubmissionFilters,
    SubmissionFormChartData,
    SubmissionListPayload,
    SubmissionsIndexProps,
} from '@/types';

const DEFAULT_FILTERS: SubmissionFilters = {
    form_id: null,
    created_by: null,
    date_from: null,
    date_to: null,
    trashed: null,
};

const DEFAULT_SUBMISSIONS: SubmissionListPayload = {
    data: [],
    meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
    links: { prev: null, next: null },
};

const DEFAULT_CHART: SubmissionFormChartData = {
    period: { date_from: null, date_to: null, is_default: true },
    data: [],
    total: 0,
};

const KNOWN_FILTER_ERROR_KEYS = new Set([
    'form_id',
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
    value: SubmissionFilters['trashed'] | undefined,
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

export default function SubmissionsIndex({
    filters: filtersProp,
    formOptions: formOptionsProp,
    userOptions: userOptionsProp,
    chart: chartProp,
    submissions: submissionsProp,
}: SubmissionsIndexProps) {
    // Fallback defensif bila props belum lengkap (mis. backend lama saat paralel).
    const filters = filtersProp ?? DEFAULT_FILTERS;
    const formOptions = formOptionsProp ?? [];
    const userOptions = userOptionsProp ?? [];
    const chart = chartProp ?? DEFAULT_CHART;
    const submissions = submissionsProp ?? DEFAULT_SUBMISSIONS;

    const page = usePage();
    const { auth } = page.props;
    const canDelete = auth.can.deleteSubmissions === true;
    const canExport = auth.can.exportSubmissions === true;
    const canImport = auth.can.importSubmissions === true;

    const serverErrors = useMemo(
        () =>
            normalizeInertiaErrors(
                page.props.errors as unknown as Record<string, unknown>,
            ),
        [page.props.errors],
    );

    const [formId, setFormId] = useState<string>(() =>
        toIdString(filters.form_id),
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

    // Sinkronkan input filter dengan filter yang diterapkan server.
    useEffect(() => {
        setFormId(toIdString(filters.form_id));
        setCreatedBy(toIdString(filters.created_by));
        setDateFrom(filters.date_from ?? '');
        setDateTo(filters.date_to ?? '');
        setTrashed(toTrashedValue(filters.trashed));
    }, [
        filters.form_id,
        filters.created_by,
        filters.date_from,
        filters.date_to,
        filters.trashed,
    ]);

    // Error HTTP/network di luar visit yang ditangani lokal tetap tampil ramah.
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
            router.get('/submissions', target, options);
        }
    }, []);

    const dateRangeError =
        dateFrom !== '' && dateTo !== '' && dateFrom > dateTo
            ? 'Tanggal "Dari" tidak boleh lebih besar dari tanggal "Sampai".'
            : null;

    const buildLocalParams = useCallback((): Record<
        string,
        string | number
    > => {
        const params: Record<string, string | number> = {};

        if (formId !== '') {
            params.form_id = Number(formId);
        }

        if (createdBy !== '') {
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
    }, [formId, createdBy, dateFrom, dateTo, canDelete, trashed]);

    const handleApply = useCallback((): void => {
        if (dateRangeError) {
            document.getElementById('filter-date-to')?.focus();

            return;
        }

        navigateTo(buildLocalParams());
    }, [dateRangeError, buildLocalParams, navigateTo]);

    const handleReset = useCallback((): void => {
        setFormId('');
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
            only: [
                'filters',
                'formOptions',
                'userOptions',
                'chart',
                'submissions',
            ],
            onFinish: () => {
                setLoading(false);
            },
        });
    }, [lastTarget, navigateTo]);

    const selectedFormId =
        formId !== '' && Number.isFinite(Number(formId))
            ? Number(formId)
            : null;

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

    const formErrors = {
        form_id: serverErrors.form_id,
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
    const meta = submissions.meta ?? DEFAULT_SUBMISSIONS.meta;
    const links = submissions.links ?? DEFAULT_SUBMISSIONS.links;

    const hasActiveFilters =
        filters.form_id !== null ||
        filters.created_by !== null ||
        filters.date_from !== null ||
        filters.date_to !== null ||
        filters.trashed !== null;
    const trashedOnly = filters.trashed === 'only';

    const emptyTitle = trashedOnly
        ? 'Sampah kosong.'
        : hasActiveFilters
          ? 'Tidak ada submission yang cocok.'
          : 'Belum ada submission.';
    const emptyDescription = trashedOnly
        ? 'Submission yang dihapus Admin akan tampil di sini dan dapat dipulihkan.'
        : hasActiveFilters
          ? 'Coba ubah atau reset filter untuk melihat submission lain.'
          : 'Submission yang dikirim lewat form akan tampil di sini.';

    const hasSelectedFormOption = formOptions.some(
        (option) => String(option.id) === formId,
    );
    const hasSelectedUserOption = userOptions.some(
        (option) => String(option.id) === createdBy,
    );

    return (
        <>
            <Head title="Semua Submission" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Semua Submission"
                    description="Lihat, filter, dan ekspor submission dari seluruh form. Untuk tampilan per form, buka menu Respons pada form terkait."
                    actions={
                        canExport || canImport ? (
                            <>
                                {canImport && (
                                    <Button asChild variant="outline">
                                        <Link href="/submissions/import">
                                            <FileUp aria-hidden="true" />
                                            Import Data
                                        </Link>
                                    </Button>
                                )}
                                {canExport && (
                                    <ExportButtons
                                        formId={selectedFormId}
                                        filters={exportFilters}
                                        canDelete={canDelete}
                                        disabledReason={dateRangeError}
                                    />
                                )}
                            </>
                        ) : undefined
                    }
                />

                <FilterBar
                    onApply={handleApply}
                    onReset={handleReset}
                    processing={loading}
                >
                    <div className="space-y-1.5">
                        <Label htmlFor="filter-form">Form</Label>
                        <select
                            id="filter-form"
                            value={formId}
                            onChange={(event) => setFormId(event.target.value)}
                            className={FILTER_SELECT_CLASS}
                            aria-invalid={
                                formErrors.form_id &&
                                formErrors.form_id.length > 0
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                formErrors.form_id &&
                                formErrors.form_id.length > 0
                                    ? 'filter-form-error'
                                    : undefined
                            }
                        >
                            <option value="">Semua form</option>
                            {formId !== '' && !hasSelectedFormOption && (
                                <option value={formId}>Form #{formId}</option>
                            )}
                            {formOptions.map((option) => (
                                <option
                                    key={option.id}
                                    value={String(option.id)}
                                >
                                    {option.name}
                                </option>
                            ))}
                        </select>
                        <FieldMessage
                            id="filter-form-error"
                            messages={formErrors.form_id}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="filter-created-by">CS</Label>
                        <select
                            id="filter-created-by"
                            value={createdBy}
                            onChange={(event) =>
                                setCreatedBy(event.target.value)
                            }
                            className={FILTER_SELECT_CLASS}
                            aria-invalid={
                                formErrors.created_by &&
                                formErrors.created_by.length > 0
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                formErrors.created_by &&
                                formErrors.created_by.length > 0
                                    ? 'filter-created-by-error'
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
                            id="filter-created-by-error"
                            messages={formErrors.created_by}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="filter-date-from">Dari tanggal</Label>
                        <input
                            id="filter-date-from"
                            type="date"
                            value={dateFrom}
                            onChange={(event) =>
                                setDateFrom(event.target.value)
                            }
                            className={FILTER_SELECT_CLASS}
                            aria-invalid={
                                formErrors.date_from &&
                                formErrors.date_from.length > 0
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                formErrors.date_from &&
                                formErrors.date_from.length > 0
                                    ? 'filter-date-from-error'
                                    : undefined
                            }
                        />
                        <FieldMessage
                            id="filter-date-from-error"
                            messages={formErrors.date_from}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="filter-date-to">Sampai tanggal</Label>
                        <input
                            id="filter-date-to"
                            type="date"
                            value={dateTo}
                            onChange={(event) => setDateTo(event.target.value)}
                            className={FILTER_SELECT_CLASS}
                            aria-invalid={
                                formErrors.date_to &&
                                formErrors.date_to.length > 0
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                formErrors.date_to &&
                                formErrors.date_to.length > 0
                                    ? 'filter-date-to-error'
                                    : undefined
                            }
                        />
                        <FieldMessage
                            id="filter-date-to-error"
                            messages={formErrors.date_to}
                        />
                    </div>

                    {canDelete && (
                        <div className="space-y-1.5">
                            <Label htmlFor="filter-trashed">Status</Label>
                            <select
                                id="filter-trashed"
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
                                        ? 'filter-trashed-error'
                                        : undefined
                                }
                            >
                                <option value="">Aktif</option>
                                <option value="only">Terhapus</option>
                                <option value="with">Semua</option>
                            </select>
                            <FieldMessage
                                id="filter-trashed-error"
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

                <SubmissionFormChart chart={chart} loading={loading} />

                <SubmissionTable
                    rows={rows}
                    loading={loading}
                    error={loadError}
                    onRetry={handleRetry}
                    canDelete={canDelete}
                    emptyTitle={emptyTitle}
                    emptyDescription={emptyDescription}
                />

                {meta.total > 0 && !loadError && (
                    <nav
                        aria-label="Paginasi daftar submission"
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

SubmissionsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Semua Submission',
            href: '/submissions',
        },
    ],
};
