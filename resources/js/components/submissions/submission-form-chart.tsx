import { Badge } from '@/components/ui/badge';
import { formatDate, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import type {
    SubmissionFormChartData,
    SubmissionFormChartPeriod,
} from '@/types';

type Props = {
    chart: SubmissionFormChartData;
    loading?: boolean;
};

function periodLabel(period: SubmissionFormChartPeriod): string {
    const from = period.date_from ? formatDate(period.date_from) : null;
    const to = period.date_to ? formatDate(period.date_to) : null;

    if (period.is_default && from !== null && to !== null) {
        return `30 hari terakhir (${from} – ${to})`;
    }

    if (from !== null && to !== null) {
        return `${from} – ${to}`;
    }

    if (from !== null) {
        return `Sejak ${from}`;
    }

    if (to !== null) {
        return `Sampai ${to}`;
    }

    return 'Semua periode';
}

/**
 * Bar chart biasa (single series) jumlah submission per form.
 * Tinggi batang proporsional terhadap nilai tertinggi; tanpa dependency chart
 * eksternal agar tetap ringan dan konsisten dengan tema aplikasi.
 */
export function SubmissionFormChart({ chart, loading = false }: Props) {
    const data = chart.data ?? [];
    const total = chart.total ?? 0;
    const maxTotal = Math.max(...data.map((item) => item.total), 1);

    return (
        <section
            aria-labelledby="submission-form-chart-title"
            className="rounded-xl border border-border bg-card p-4 shadow-xs"
        >
            <div className="mb-4 flex flex-wrap items-start justify-between gap-2">
                <div className="space-y-0.5">
                    <h2
                        id="submission-form-chart-title"
                        className="text-sm font-semibold text-foreground"
                    >
                        Submission per Form
                    </h2>
                    <p className="text-xs text-muted-foreground">
                        {periodLabel(chart.period)} · Total{' '}
                        {formatNumber(total)} submission
                    </p>
                </div>
                {chart.period.is_default && (
                    <Badge variant="outline">Default 30 hari</Badge>
                )}
            </div>

            <div
                aria-busy={loading}
                className={cn('transition-opacity', loading && 'opacity-60')}
            >
                {data.length === 0 ? (
                    <p className="py-8 text-center text-sm text-muted-foreground">
                        {loading
                            ? 'Memuat grafik...'
                            : 'Belum ada submission pada periode ini.'}
                    </p>
                ) : (
                    <div className="overflow-x-auto pb-1">
                        <ul
                            className="flex min-h-[210px] min-w-full items-end gap-4 px-1"
                            aria-label="Grafik batang jumlah submission per form"
                        >
                            {data.map((item) => {
                                const barHeight = Math.max(
                                    Math.round((item.total / maxTotal) * 150),
                                    4,
                                );

                                return (
                                    <li
                                        key={item.form_id}
                                        className="flex min-w-[110px] flex-1 flex-col items-center gap-2"
                                    >
                                        <div className="flex h-[180px] w-full flex-col items-center justify-end border-b border-border">
                                            <span className="mb-1 text-xs font-semibold text-foreground tabular-nums">
                                                {formatNumber(item.total)}
                                            </span>
                                            <div
                                                className="w-full max-w-[72px] rounded-t-md bg-primary transition-[height] duration-500"
                                                style={{
                                                    height: `${barHeight}px`,
                                                }}
                                                title={`${item.form_name}: ${formatNumber(item.total)} submission`}
                                            />
                                        </div>
                                        <span
                                            className="line-clamp-2 max-w-[140px] text-center text-xs text-muted-foreground"
                                            title={item.form_name}
                                        >
                                            {item.form_name}
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                )}
            </div>
        </section>
    );
}
