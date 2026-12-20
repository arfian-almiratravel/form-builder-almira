import type { ReactNode } from 'react';
import { AlertCircle, RefreshCw } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

export type DataTableColumn<T> = {
    key: string;
    header: ReactNode;
    render?: (row: T) => ReactNode;
    className?: string;
    headerClassName?: string;
};

type Props<T> = {
    columns: DataTableColumn<T>[];
    rows: T[];
    getRowKey: (row: T) => string | number;
    loading?: boolean;
    error?: string | null;
    onRetry?: () => void;
    empty?: ReactNode;
    caption?: string;
    skeletonRows?: number;
    className?: string;
};

function renderCell<T>(row: T, column: DataTableColumn<T>): ReactNode {
    if (column.render) {
        return column.render(row);
    }

    const value = (row as unknown as Record<string, unknown>)[column.key];

    if (typeof value === 'string' || typeof value === 'number') {
        return value;
    }

    return null;
}

export function DataTable<T>({
    columns,
    rows,
    getRowKey,
    loading = false,
    error = null,
    onRetry,
    empty,
    caption,
    skeletonRows = 5,
    className,
}: Props<T>) {
    if (error) {
        return (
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
                        Gagal memuat data.
                    </p>
                    <p className="text-sm text-muted-foreground">{error}</p>
                </div>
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
        );
    }

    const isEmpty = !loading && rows.length === 0;

    return (
        <div
            className={cn(
                'overflow-hidden rounded-xl border border-border bg-card shadow-xs',
                className,
            )}
        >
            <div className="overflow-x-auto">
                <table
                    className="w-full min-w-[640px] border-collapse text-left text-sm"
                    aria-busy={loading}
                >
                    {caption && (
                        <caption className="sr-only">{caption}</caption>
                    )}
                    <thead className="bg-muted/60 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.key}
                                    scope="col"
                                    className={cn(
                                        'px-4 py-3 whitespace-nowrap',
                                        column.headerClassName,
                                    )}
                                >
                                    {column.header}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {loading &&
                            Array.from({ length: skeletonRows }).map(
                                (_, rowIndex) => (
                                    <tr key={`skeleton-${rowIndex}`}>
                                        {columns.map((column) => (
                                            <td
                                                key={column.key}
                                                className="px-4 py-3"
                                            >
                                                <Skeleton className="h-4 w-full max-w-[10rem]" />
                                            </td>
                                        ))}
                                    </tr>
                                ),
                            )}

                        {isEmpty && (
                            <tr>
                                <td
                                    colSpan={columns.length}
                                    className="px-4 py-10 text-center text-muted-foreground"
                                >
                                    {empty ?? 'Belum ada data.'}
                                </td>
                            </tr>
                        )}

                        {!loading &&
                            !isEmpty &&
                            rows.map((row) => (
                                <tr
                                    key={getRowKey(row)}
                                    className="hover:bg-muted/40"
                                >
                                    {columns.map((column) => (
                                        <td
                                            key={column.key}
                                            className={cn(
                                                'px-4 py-3 align-middle text-foreground',
                                                column.className,
                                            )}
                                        >
                                            {renderCell(row, column)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
