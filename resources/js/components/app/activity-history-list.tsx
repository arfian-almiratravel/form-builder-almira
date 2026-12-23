import { Link } from '@inertiajs/react';
import { History } from 'lucide-react';
import type { ReactNode } from 'react';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ActivityHistoryItem } from '@/types';

type Props = {
    items: ActivityHistoryItem[];
    showSubject?: boolean;
    emptyMessage?: string;
    className?: string;
    loading?: boolean;
    error?: string | null;
    onRetry?: () => void;
};

function ActionIcon(): ReactNode {
    return (
        <span
            aria-hidden="true"
            className="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
        >
            <History className="size-3.5" />
        </span>
    );
}

export function ActivityHistoryList({
    items,
    showSubject = false,
    emptyMessage = 'Belum ada riwayat aktivitas.',
    className,
    loading = false,
    error = null,
    onRetry,
}: Props) {
    if (error) {
        return (
            <div
                role="alert"
                className="space-y-2 rounded-lg border border-destructive/40 bg-destructive/5 px-4 py-5 text-center text-sm"
            >
                <p className="font-medium text-destructive">
                    Gagal memuat riwayat aktivitas.
                </p>
                <p className="text-muted-foreground">{error}</p>
                {onRetry && (
                    <button
                        type="button"
                        onClick={onRetry}
                        className="text-xs font-medium text-primary underline underline-offset-4"
                    >
                        Coba lagi
                    </button>
                )}
            </div>
        );
    }

    if (loading) {
        return (
            <div
                role="status"
                aria-label="Memuat riwayat aktivitas"
                className="space-y-3"
            >
                {Array.from({ length: 4 }).map((_, index) => (
                    <div
                        key={index}
                        className="flex animate-pulse gap-3 rounded-lg border border-border p-3"
                    >
                        <div className="size-7 shrink-0 rounded-full bg-muted" />
                        <div className="min-w-0 flex-1 space-y-2">
                            <div className="h-3 w-2/3 rounded bg-muted" />
                            <div className="h-3 w-1/2 rounded bg-muted" />
                        </div>
                    </div>
                ))}
            </div>
        );
    }

    if (items.length === 0) {
        return (
            <p className="rounded-lg border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">
                {emptyMessage}
            </p>
        );
    }

    return (
        <ol className={cn('space-y-0', className)}>
            {items.map((item, index) => {
                const isLast = index === items.length - 1;

                return (
                    <li
                        key={item.id}
                        className="relative flex gap-3 pb-4 last:pb-0"
                    >
                        <div
                            className="flex flex-col items-center"
                            aria-hidden="true"
                        >
                            <ActionIcon />
                            {!isLast && (
                                <span className="mt-1 w-px flex-1 bg-border" />
                            )}
                        </div>
                        <div className="min-w-0 flex-1 space-y-1">
                            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                                <p className="text-sm leading-snug text-foreground">
                                    <span className="font-medium">
                                        {item.actor.name}
                                    </span>{' '}
                                    <span className="text-muted-foreground">
                                        {item.action_label.toLowerCase()}
                                    </span>
                                </p>
                                <time
                                    dateTime={item.created_at}
                                    className="text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {formatDateTime(item.created_at)}
                                </time>
                            </div>
                            <p className="text-xs break-words text-muted-foreground">
                                {item.summary}
                            </p>
                            {showSubject &&
                                (item.subject_label ||
                                    item.subject_type_label) && (
                                    <p className="text-xs text-muted-foreground">
                                        {item.subject_url ? (
                                            <Link
                                                href={item.subject_url}
                                                className="font-medium text-primary underline underline-offset-2"
                                            >
                                                {item.subject_label ??
                                                    item.subject_type_label}
                                            </Link>
                                        ) : (
                                            <span className="font-medium text-foreground">
                                                {item.subject_label ??
                                                    item.subject_type_label}
                                            </span>
                                        )}
                                        {item.subject_type_label &&
                                            item.subject_label && (
                                                <span className="ml-1">
                                                    · {item.subject_type_label}
                                                </span>
                                            )}
                                    </p>
                                )}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}
