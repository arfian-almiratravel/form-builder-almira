import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    AlertTriangle,
    CheckCircle2,
    Download,
    Eye,
    Loader2,
    Pencil,
    RotateCcw,
    Trash2,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { ActivityHistoryCard } from '@/components/app/activity-history-card';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { PageHeader } from '@/components/app/page-header';
import { SubmissionRecordingBadge } from '@/components/app/status-badge';
import { RevisionTimeline } from '@/components/submissions/revision-timeline';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime, formatFileSize } from '@/lib/format';
import {
    NETWORK_ERROR_MESSAGE,
    flattenInertiaErrors,
    friendlyHttpStatusMessage,
} from '@/lib/inertia-errors';
import {
    answerFieldLabel,
    answerSectionsForDisplay,
    fileIdsFromAnswer,
    findFileMeta,
    formatFieldAnswer,
    isEmptyAnswerValue,
} from '@/lib/submission-format';
import type {
    FileMeta,
    FormField,
    FormSchema,
    SubmissionShowProps,
} from '@/types';

function SubmissionStatusBadge({ deleted }: { deleted: boolean }) {
    return deleted ? (
        <Badge variant="destructive">
            <Trash2 aria-hidden="true" />
            Terhapus
        </Badge>
    ) : (
        <Badge variant="success">
            <CheckCircle2 aria-hidden="true" />
            Aktif
        </Badge>
    );
}

function EmptyAnswer() {
    return (
        <span className="text-muted-foreground">
            <span aria-hidden="true">—</span>
            <span className="sr-only">Tidak diisi</span>
        </span>
    );
}

function AnswerValue({
    field,
    value,
    files,
    regionNames,
}: {
    field: FormField;
    value: unknown;
    files: Record<string, FileMeta>;
    regionNames: Record<string, Record<string, string>>;
}) {
    if (field.type === 'file_upload') {
        const ids = fileIdsFromAnswer(value);

        if (ids.length === 0) {
            return <EmptyAnswer />;
        }

        return (
            <ul className="space-y-2">
                {ids.map((id) => {
                    const meta = findFileMeta(files, id);

                    return (
                        <li
                            key={id}
                            className="flex flex-col gap-2 rounded-lg border border-border bg-muted/30 p-3 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div className="min-w-0 space-y-0.5">
                                <p className="font-medium break-words">
                                    {meta ? meta.original_name : `File #${id}`}
                                </p>
                                {meta && (
                                    <p className="text-xs text-muted-foreground">
                                        {formatFileSize(meta.size_bytes)} ·{' '}
                                        {meta.mime_type}
                                    </p>
                                )}
                            </div>
                            {meta && (
                                <div className="flex shrink-0 flex-wrap items-center gap-2">
                                    <Button asChild variant="outline" size="sm">
                                        <a
                                            href={meta.preview_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label={`Lihat ${meta.original_name}`}
                                        >
                                            <Eye aria-hidden="true" />
                                            Lihat
                                        </a>
                                    </Button>
                                    <Button asChild variant="outline" size="sm">
                                        <a
                                            href={meta.download_url}
                                            aria-label={`Unduh ${meta.original_name}`}
                                        >
                                            <Download aria-hidden="true" />
                                            Unduh
                                        </a>
                                    </Button>
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
        );
    }

    if (isEmptyAnswerValue(value)) {
        return <EmptyAnswer />;
    }

    const formatted = formatFieldAnswer(field, value);

    if (formatted.trim() === '') {
        return <EmptyAnswer />;
    }

    if (field.type === 'region_select') {
        const regionName = field.level
            ? regionNames[field.level]?.[formatted]
            : undefined;

        if (regionName) {
            return (
                <span className="inline-flex flex-wrap items-baseline gap-1.5">
                    <span className="break-words">{regionName}</span>
                    <span className="font-mono text-xs text-muted-foreground">
                        {formatted}
                    </span>
                </span>
            );
        }

        return (
            <span className="inline-flex flex-wrap items-center gap-1.5">
                <span className="font-mono text-[13px]">{formatted}</span>
                <span className="text-xs text-muted-foreground">
                    (kode wilayah)
                </span>
            </span>
        );
    }

    if (
        field.type === 'text' ||
        field.type === 'textarea' ||
        field.type === 'email' ||
        field.type === 'phone'
    ) {
        return (
            <span className="break-words whitespace-pre-line">{formatted}</span>
        );
    }

    return <span className="break-words">{formatted}</span>;
}

function AnswersCard({
    schema,
    answers,
    files,
    regionNames,
}: {
    schema: FormSchema;
    answers: Record<string, unknown>;
    files: Record<string, FileMeta>;
    regionNames: Record<string, Record<string, string>>;
}) {
    const groups = answerSectionsForDisplay(schema, answers ?? {});

    return (
        <Card className="min-w-0">
            <CardHeader>
                <CardTitle className="text-base sm:text-lg">Jawaban</CardTitle>
                <CardDescription>
                    Jawaban ditampilkan sesuai schema versi form saat submission
                    dibuat.
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-6">
                {groups.length === 0 ? (
                    <p className="rounded-lg border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">
                        Belum ada jawaban yang dapat ditampilkan.
                    </p>
                ) : (
                    groups.map(({ section, fields }) => (
                        <section
                            key={section.id}
                            aria-labelledby={`answer-section-${section.id}`}
                            className="space-y-2"
                        >
                            <div className="space-y-0.5">
                                <h3
                                    id={`answer-section-${section.id}`}
                                    className="text-base font-semibold text-foreground"
                                >
                                    {section.title || 'Tanpa judul'}
                                </h3>
                                {section.description && (
                                    <p className="text-sm text-muted-foreground">
                                        {section.description}
                                    </p>
                                )}
                            </div>
                            <dl className="divide-y divide-border">
                                {fields.map((field) => (
                                    <div
                                        key={field.id}
                                        className="grid gap-1 py-3 sm:grid-cols-[minmax(0,180px)_minmax(0,1fr)] sm:gap-4"
                                    >
                                        <dt className="text-sm font-medium break-words text-muted-foreground">
                                            {answerFieldLabel(field)}
                                        </dt>
                                        <dd className="min-w-0 text-sm text-foreground">
                                            <AnswerValue
                                                field={field}
                                                value={answers[field.id]}
                                                files={files}
                                                regionNames={regionNames}
                                            />
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </section>
                    ))
                )}
            </CardContent>
        </Card>
    );
}

function MetaItem({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0 space-y-1">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="text-sm font-medium break-words text-foreground">
                {children}
            </dd>
        </div>
    );
}

export default function SubmissionShow({
    submission,
    schema,
    answers,
    files,
    regionNames = {},
    revisions,
    history: historyProp,
}: SubmissionShowProps) {
    const { auth } = usePage().props;
    const canDelete = auth.can.deleteSubmissions === true;
    const canEdit = auth.can.editSubmissions === true;
    const canViewHistory = auth.can.viewHistory === true;
    const history = historyProp ?? [];
    const isRecorded = submission.recorded_at !== null;

    const isDeleted =
        submission.deleted_at !== null && submission.deleted_at !== undefined;

    const [recording, setRecording] = useState(false);
    const recordingRef = useRef(false);

    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [deleteErrors, setDeleteErrors] = useState<string[]>([]);
    const deletingRef = useRef(false);

    const [restoring, setRestoring] = useState(false);
    const restoringRef = useRef(false);
    const [actionErrors, setActionErrors] = useState<string[]>([]);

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

    const handleRecordingChange = (value: string): void => {
        if (recordingRef.current) {
            return;
        }

        const nextRecorded = value === 'recorded';

        if (nextRecorded === isRecorded) {
            return;
        }

        recordingRef.current = true;
        setRecording(true);

        router.patch(
            `/submissions/${submission.id}/recording`,
            { recorded: nextRecorded },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (raw) => {
                    const messages = flattenInertiaErrors(
                        raw as unknown as Record<string, unknown>,
                    );
                    toast.error(
                        messages[0] ?? 'Gagal memperbarui status pencatatan.',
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
                    recordingRef.current = false;
                    setRecording(false);
                },
            },
        );
    };

    const handleDelete = (): void => {
        if (deletingRef.current) {
            return;
        }

        deletingRef.current = true;
        setDeleting(true);
        setDeleteErrors([]);

        router.delete(`/submissions/${submission.id}`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setDeleteOpen(false);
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

    const handleRestore = (): void => {
        if (restoringRef.current) {
            return;
        }

        restoringRef.current = true;
        setRestoring(true);
        setActionErrors([]);

        router.post(
            `/submissions/${submission.id}/restore`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setActionErrors([]);
                },
                onError: (raw) => {
                    const messages = flattenInertiaErrors(
                        raw as unknown as Record<string, unknown>,
                    );
                    setActionErrors(
                        messages.length > 0
                            ? messages
                            : [
                                  'Gagal memulihkan submission. Silakan coba lagi.',
                              ],
                    );
                },
                onHttpException: (response) => {
                    setActionErrors([
                        friendlyHttpStatusMessage(response.status),
                    ]);

                    return false;
                },
                onNetworkError: () => {
                    setActionErrors([NETWORK_ERROR_MESSAGE]);

                    return false;
                },
                onFinish: () => {
                    restoringRef.current = false;
                    setRestoring(false);
                },
            },
        );
    };

    return (
        <>
            <Head title={`Submission #${submission.id}`} />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title={
                        <span className="flex flex-wrap items-center gap-2">
                            <span>Submission #{submission.id}</span>
                            <Select
                                value={isRecorded ? 'recorded' : 'unrecorded'}
                                onValueChange={handleRecordingChange}
                                disabled={recording}
                            >
                                <SelectTrigger
                                    size="sm"
                                    aria-label="Status pencatatan submission"
                                    aria-busy={recording || undefined}
                                    className={
                                        isRecorded
                                            ? 'border-success/40 bg-success/10 font-medium text-success'
                                            : 'border-brand-accent/60 bg-brand-accent/10 font-medium text-foreground'
                                    }
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="unrecorded">
                                        Belum Dicatat
                                    </SelectItem>
                                    <SelectItem value="recorded">
                                        Sudah Dicatat
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </span>
                    }
                    description={
                        <span className="flex flex-wrap items-center gap-2">
                            <span className="font-medium text-foreground">
                                {submission.form_name}
                            </span>
                            <SubmissionStatusBadge deleted={isDeleted} />
                        </span>
                    }
                    actions={
                        <>
                            {!isDeleted && canEdit && (
                                <Button asChild>
                                    <Link
                                        href={`/submissions/${submission.id}/edit`}
                                    >
                                        <Pencil aria-hidden="true" />
                                        Edit
                                    </Link>
                                </Button>
                            )}
                            {canDelete && !isDeleted && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    onClick={() => {
                                        setDeleteErrors([]);
                                        setDeleteOpen(true);
                                    }}
                                >
                                    <Trash2 aria-hidden="true" />
                                    Hapus
                                </Button>
                            )}
                            {canDelete && isDeleted && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={restoring}
                                    aria-busy={restoring || undefined}
                                    onClick={handleRestore}
                                >
                                    {restoring ? (
                                        <Loader2
                                            className="animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : (
                                        <RotateCcw aria-hidden="true" />
                                    )}
                                    {restoring ? 'Memulihkan...' : 'Pulihkan'}
                                </Button>
                            )}
                        </>
                    }
                />

                {isDeleted && canDelete && (
                    <Alert variant="destructive">
                        <AlertTriangle aria-hidden="true" />
                        <AlertTitle>Submission ini ada di sampah</AlertTitle>
                        <AlertDescription className="space-y-3">
                            <p>
                                Submission #{submission.id} berada di sampah
                                {submission.deleted_at
                                    ? ` sejak ${formatDateTime(submission.deleted_at)}`
                                    : ''}{' '}
                                dan tidak dapat diedit. Pulihkan untuk
                                mengembalikannya ke daftar aktif dan mengizinkan
                                akses CS.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={restoring}
                                aria-busy={restoring || undefined}
                                onClick={handleRestore}
                                className="border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                            >
                                {restoring ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <RotateCcw aria-hidden="true" />
                                )}
                                {restoring ? 'Memulihkan...' : 'Pulihkan'}
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}

                {actionErrors.length > 0 && (
                    <Alert variant="destructive">
                        <AlertCircle aria-hidden="true" />
                        <AlertTitle>Gagal memproses permintaan</AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc space-y-1 pl-4 text-xs">
                                {actionErrors.map((message, index) => (
                                    <li key={`${index}-${message}`}>
                                        {message}
                                    </li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base sm:text-lg">
                            Informasi Submission
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                            <MetaItem label="ID Submission">
                                #{submission.id}
                            </MetaItem>
                            <MetaItem label="Form">
                                {submission.form_name}
                            </MetaItem>
                            <MetaItem label="Status">
                                <SubmissionStatusBadge deleted={isDeleted} />
                            </MetaItem>
                            <MetaItem label="Status Pencatatan">
                                <span className="space-y-0.5">
                                    <span className="block">
                                        <SubmissionRecordingBadge
                                            recorded={isRecorded}
                                        />
                                    </span>
                                    {isRecorded && (
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            {submission.recorded_by
                                                ? `oleh ${submission.recorded_by.name} • `
                                                : 'Data awal • '}
                                            {submission.recorded_at
                                                ? formatDateTime(
                                                      submission.recorded_at,
                                                  )
                                                : ''}
                                        </span>
                                    )}
                                </span>
                            </MetaItem>
                            <MetaItem label="Pengisi">
                                {submission.created_by.name}
                            </MetaItem>
                            <MetaItem label="Waktu Submit (WIB)">
                                <time dateTime={submission.submitted_at}>
                                    {formatDateTime(submission.submitted_at)}
                                </time>
                            </MetaItem>
                            <MetaItem label="Revisi Aktif">
                                Rev {submission.current_revision_no}
                            </MetaItem>
                            <MetaItem label="Terakhir Diedit">
                                {submission.last_edited_at ? (
                                    <span className="space-y-0.5">
                                        <span className="block">
                                            {submission.last_edited_by?.name ??
                                                '—'}
                                        </span>
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            <time
                                                dateTime={
                                                    submission.last_edited_at
                                                }
                                            >
                                                {formatDateTime(
                                                    submission.last_edited_at,
                                                )}
                                            </time>
                                        </span>
                                    </span>
                                ) : (
                                    '—'
                                )}
                            </MetaItem>
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base sm:text-lg">
                            Info Pengiriman
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                            <MetaItem label="Tanggal">
                                <time dateTime={submission.submitted_at}>
                                    {formatDateTime(submission.submitted_at)}
                                </time>
                            </MetaItem>
                            <MetaItem label="IP">
                                <span className="font-mono text-xs break-all">
                                    {submission.submitter_ip ??
                                        'Tidak tersedia'}
                                </span>
                            </MetaItem>
                            <div className="min-w-0 space-y-1 sm:col-span-2">
                                <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    page_url
                                </dt>
                                <dd className="font-mono text-xs font-medium break-all text-foreground">
                                    {submission.submitter_page_url ??
                                        'Tidak tersedia'}
                                </dd>
                            </div>
                            <div className="min-w-0 space-y-1 sm:col-span-2">
                                <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    user agent
                                </dt>
                                <dd className="text-sm font-medium break-words whitespace-pre-wrap text-foreground">
                                    {submission.submitter_user_agent ??
                                        'Tidak tersedia'}
                                </dd>
                            </div>
                        </dl>
                        {submission.submitter_ip === null &&
                            submission.submitter_user_agent === null &&
                            submission.submitter_page_url === null && (
                                <p className="mt-3 text-xs text-muted-foreground">
                                    Data pengiriman tidak tersedia untuk
                                    submission lama atau data sebelum fitur ini
                                    aktif.
                                </p>
                            )}
                    </CardContent>
                </Card>

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px] xl:grid-cols-[minmax(0,1fr)_400px]">
                    <div className="min-w-0">
                        <AnswersCard
                            schema={schema}
                            answers={answers ?? {}}
                            files={files ?? {}}
                            regionNames={regionNames}
                        />
                    </div>
                    <div className="min-w-0 space-y-6">
                        <RevisionTimeline revisions={revisions ?? []} />
                        {canViewHistory && (
                            <ActivityHistoryCard
                                items={history}
                                description="Catatan internal aktivitas submission ini."
                            />
                        )}
                    </div>
                </div>
            </div>

            <ConfirmDialog
                open={deleteOpen}
                onOpenChange={(open) => {
                    if (!deleting && !open) {
                        setDeleteOpen(false);
                        setDeleteErrors([]);
                    }
                }}
                title="Pindahkan submission ke sampah?"
                description={`Submission #${submission.id} (${submission.form_name}) akan dipindahkan ke sampah (soft delete). Submission tidak tampil di daftar aktif dan dapat dipulihkan oleh Admin.`}
                confirmLabel={deleting ? 'Menghapus...' : 'Ya, hapus'}
                cancelLabel="Batal"
                destructive
                processing={deleting}
                onConfirm={handleDelete}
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

SubmissionShow.layout = {
    breadcrumbs: [
        {
            title: 'Submission',
            href: '/submissions',
        },
        {
            title: 'Detail',
            href: '/submissions',
        },
    ],
};
