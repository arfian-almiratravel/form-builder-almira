import { FileSpreadsheet, FileText, Loader2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

export type ExportFormat = 'xlsx' | 'csv';

export type ExportFilterValues = {
    created_by: number | null;
    date_from: string | null;
    date_to: string | null;
    trashed: 'only' | 'with' | null;
};

type ExportButtonsProps = {
    formId: number | null;
    filters: ExportFilterValues;
    canDelete: boolean;
    disabledReason?: string | null;
    className?: string;
};

export function buildExportUrl(
    format: ExportFormat,
    formId: number,
    filters: ExportFilterValues,
    canDelete: boolean,
): string {
    const params = new URLSearchParams();
    params.set('form_id', String(formId));
    params.set('format', format);

    if (filters.created_by !== null) {
        params.set('created_by', String(filters.created_by));
    }

    if (filters.date_from) {
        params.set('date_from', filters.date_from);
    }

    if (filters.date_to) {
        params.set('date_to', filters.date_to);
    }

    if (
        canDelete &&
        (filters.trashed === 'only' || filters.trashed === 'with')
    ) {
        params.set('trashed', filters.trashed);
    }

    return `/submissions/export?${params.toString()}`;
}

export function ExportButtons({
    formId,
    filters,
    canDelete,
    disabledReason = null,
    className,
}: ExportButtonsProps) {
    const [exporting, setExporting] = useState<ExportFormat | null>(null);
    const timersRef = useRef<number[]>([]);

    useEffect(() => {
        const timers = timersRef.current;

        return () => {
            for (const timer of timers) {
                window.clearTimeout(timer);
            }
        };
    }, []);

    const reason =
        formId === null ? 'Pilih form terlebih dahulu' : disabledReason;
    const blocked = reason !== null && reason !== '';

    const handleExport = (format: ExportFormat): void => {
        if (formId === null || blocked || exporting !== null) {
            return;
        }

        const url = buildExportUrl(format, formId, filters, canDelete);
        setExporting(format);

        // Unduhan dipicu langsung oleh browser (bukan navigasi Inertia).
        // Jika server mengembalikan error web, redirect + flash error ditampilkan halaman.
        window.location.assign(url);

        // Halaman tetap hidup saat respons berupa attachment; pulihkan state tombol.
        const timer = window.setTimeout(() => {
            setExporting((current) => (current === format ? null : current));
        }, 1500);
        timersRef.current.push(timer);
    };

    const renderButton = (
        format: ExportFormat,
        label: string,
        icon: ReactNode,
    ) => {
        const busy = exporting === format;
        const disabled = blocked || exporting !== null;

        const button = (
            <Button
                type="button"
                variant="outline"
                disabled={disabled}
                aria-busy={busy || undefined}
                aria-describedby={
                    blocked ? 'export-disabled-reason' : undefined
                }
                onClick={() => handleExport(format)}
                title={blocked ? (reason ?? undefined) : undefined}
                className="h-10"
            >
                {busy ? (
                    <Loader2 className="animate-spin" aria-hidden="true" />
                ) : (
                    icon
                )}
                {busy ? `Menyiapkan ${label.replace('Export ', '')}...` : label}
            </Button>
        );

        if (!blocked) {
            return button;
        }

        return (
            <Tooltip>
                <TooltipTrigger asChild>
                    <span
                        tabIndex={0}
                        className="inline-flex rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        {button}
                    </span>
                </TooltipTrigger>
                <TooltipContent>{reason}</TooltipContent>
            </Tooltip>
        );
    };

    return (
        <div
            className={cn('flex flex-wrap items-center gap-2', className)}
            role="group"
            aria-label="Export submission"
        >
            {renderButton(
                'xlsx',
                'Export Excel',
                <FileSpreadsheet aria-hidden="true" />,
            )}
            {renderButton('csv', 'Export CSV', <FileText aria-hidden="true" />)}
            {blocked && (
                <span id="export-disabled-reason" className="sr-only">
                    {reason}
                </span>
            )}
        </div>
    );
}
