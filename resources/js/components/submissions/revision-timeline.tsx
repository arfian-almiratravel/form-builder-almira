import { AlertCircle, History, RefreshCw } from 'lucide-react';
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
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { SubmissionRevision } from '@/types';

type RevisionTimelineProps = {
    revisions: SubmissionRevision[];
    loading?: boolean;
    error?: string | null;
    onRetry?: () => void;
    className?: string;
};

function displayChangeValue(value: string | null | undefined): string {
    if (typeof value !== 'string' || value.trim() === '') {
        return '(kosong)';
    }

    return value;
}

function isChangeValueEmpty(value: string | null | undefined): boolean {
    return typeof value !== 'string' || value.trim() === '';
}

export function RevisionTimeline({
    revisions,
    loading = false,
    error = null,
    onRetry,
    className,
}: RevisionTimelineProps) {
    const ordered = [...(revisions ?? [])].sort(
        (left, right) => right.revision_no - left.revision_no,
    );

    return (
        <Card className={cn('min-w-0', className)}>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <History
                        className="size-4 text-primary"
                        aria-hidden="true"
                    />
                    Riwayat Revisi
                </CardTitle>
                <CardDescription>
                    Perubahan tersimpan sebagai revisi baru; revisi terbaru
                    ditampilkan di atas.
                </CardDescription>
            </CardHeader>
            <CardContent>
                {error ? (
                    <div
                        role="alert"
                        className="space-y-3 rounded-lg border border-destructive/40 bg-destructive/5 p-4 text-center"
                    >
                        <AlertCircle
                            className="mx-auto size-5 text-destructive"
                            aria-hidden="true"
                        />
                        <p className="text-sm font-medium text-destructive">
                            Gagal memuat riwayat revisi.
                        </p>
                        <p className="text-sm text-muted-foreground">{error}</p>
                        {onRetry && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={onRetry}
                            >
                                <RefreshCw aria-hidden="true" />
                                Coba lagi
                            </Button>
                        )}
                    </div>
                ) : loading ? (
                    <div
                        role="status"
                        aria-live="polite"
                        aria-label="Memuat riwayat revisi"
                        className="space-y-4"
                    >
                        {Array.from({ length: 2 }).map((_, index) => (
                            <div key={index} className="space-y-2">
                                <Skeleton className="h-4 w-32" />
                                <Skeleton className="h-3 w-48" />
                                <Skeleton className="h-3 w-full" />
                            </div>
                        ))}
                    </div>
                ) : ordered.length === 0 ? (
                    <p className="rounded-lg border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">
                        Belum ada riwayat revisi.
                    </p>
                ) : (
                    <ol className="space-y-0">
                        {ordered.map((revision, index) => {
                            const isInitial = revision.revision_no === 1;
                            const isLast = index === ordered.length - 1;
                            const reason =
                                typeof revision.change_reason === 'string'
                                    ? revision.change_reason.trim()
                                    : '';

                            return (
                                <li
                                    key={revision.revision_no}
                                    className="relative flex gap-3 pb-5 last:pb-0"
                                >
                                    <div
                                        className="flex flex-col items-center"
                                        aria-hidden="true"
                                    >
                                        <span className="mt-1 flex size-2.5 shrink-0 rounded-full bg-primary" />
                                        {!isLast && (
                                            <span className="mt-1 w-px flex-1 bg-border" />
                                        )}
                                    </div>
                                    <div className="min-w-0 flex-1 space-y-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h3 className="text-sm font-semibold text-foreground">
                                                Revisi {revision.revision_no}
                                            </h3>
                                            {isInitial && (
                                                <Badge variant="secondary">
                                                    Pengiriman awal
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            <span className="font-medium text-foreground">
                                                {revision.edited_by?.name ??
                                                    '—'}
                                            </span>
                                            {' · '}
                                            <time
                                                dateTime={revision.created_at}
                                            >
                                                {formatDateTime(
                                                    revision.created_at,
                                                )}
                                            </time>
                                        </p>

                                        {reason !== '' && (
                                            <p className="rounded-md bg-muted/60 px-3 py-2 text-xs text-foreground">
                                                <span className="font-medium">
                                                    Alasan:
                                                </span>{' '}
                                                <span className="break-words whitespace-pre-line">
                                                    {reason}
                                                </span>
                                            </p>
                                        )}

                                        {revision.changes &&
                                        revision.changes.length > 0 ? (
                                            <ul className="space-y-1.5 text-xs">
                                                {revision.changes.map(
                                                    (change, changeIndex) => (
                                                        <li
                                                            key={`${revision.revision_no}-${change.field_id}-${changeIndex}`}
                                                            className="break-words text-muted-foreground"
                                                        >
                                                            <span className="font-medium text-foreground">
                                                                {change.label ||
                                                                    change.field_id}
                                                            </span>
                                                            {': '}
                                                            <span
                                                                className={cn(
                                                                    isChangeValueEmpty(
                                                                        change.before,
                                                                    ) &&
                                                                        'italic',
                                                                )}
                                                            >
                                                                {displayChangeValue(
                                                                    change.before,
                                                                )}
                                                            </span>{' '}
                                                            <span aria-hidden="true">
                                                                →
                                                            </span>
                                                            <span className="sr-only">
                                                                {' '}
                                                                menjadi{' '}
                                                            </span>{' '}
                                                            <span
                                                                className={cn(
                                                                    isChangeValueEmpty(
                                                                        change.after,
                                                                    ) &&
                                                                        'italic',
                                                                )}
                                                            >
                                                                {displayChangeValue(
                                                                    change.after,
                                                                )}
                                                            </span>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        ) : (
                                            <p className="text-xs text-muted-foreground">
                                                {isInitial
                                                    ? 'Pengiriman awal'
                                                    : 'Tidak ada perubahan nilai'}
                                            </p>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ol>
                )}
            </CardContent>
        </Card>
    );
}
