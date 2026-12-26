import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    Loader2,
    Upload,
    XCircle,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { SubmissionImportStatus } from '@/types';

export function ImportStatusBadge({
    status,
    className,
}: {
    status: SubmissionImportStatus;
    className?: string;
}) {
    if (status === 'uploaded') {
        return (
            <Badge variant="outline" className={cn(className)}>
                <Upload aria-hidden="true" />
                Menunggu Mapping
            </Badge>
        );
    }

    if (status === 'queued') {
        return (
            <Badge variant="secondary" className={cn(className)}>
                <Clock aria-hidden="true" />
                Dijadwalkan
            </Badge>
        );
    }

    if (status === 'processing') {
        return (
            <Badge variant="secondary" className={cn(className)}>
                <Loader2 className="animate-spin" aria-hidden="true" />
                Diproses
            </Badge>
        );
    }

    if (status === 'completed') {
        return (
            <Badge variant="success" className={cn(className)}>
                <CheckCircle2 aria-hidden="true" />
                Selesai
            </Badge>
        );
    }

    if (status === 'completed_with_errors') {
        return (
            <Badge variant="warning" className={cn(className)}>
                <AlertTriangle aria-hidden="true" />
                Selesai dengan Error
            </Badge>
        );
    }

    return (
        <Badge variant="destructive" className={cn(className)}>
            <XCircle aria-hidden="true" />
            Gagal
        </Badge>
    );
}
