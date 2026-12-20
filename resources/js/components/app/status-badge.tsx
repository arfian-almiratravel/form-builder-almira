import { Archive, CheckCircle2, CircleDashed, FileEdit } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { Role } from '@/types';

type FormStatus = 'draft' | 'published' | 'archived';

export function FormStatusBadge({
    status,
    className,
}: {
    status: FormStatus;
    className?: string;
}) {
    if (status === 'published') {
        return (
            <Badge variant="success" className={className}>
                <CheckCircle2 aria-hidden="true" />
                Published
            </Badge>
        );
    }

    if (status === 'archived') {
        return (
            <Badge variant="secondary" className={className}>
                <Archive aria-hidden="true" />
                Archived
            </Badge>
        );
    }

    return (
        <Badge variant="outline" className={className}>
            <FileEdit aria-hidden="true" />
            Draft
        </Badge>
    );
}

export function ActiveStatusBadge({
    active,
    className,
}: {
    active: boolean;
    className?: string;
}) {
    return active ? (
        <Badge variant="success" className={className}>
            <CheckCircle2 aria-hidden="true" />
            Aktif
        </Badge>
    ) : (
        <Badge variant="outline" className={className}>
            <CircleDashed aria-hidden="true" />
            Nonaktif
        </Badge>
    );
}

export function RoleBadge({
    role,
    className,
}: {
    role: Role;
    className?: string;
}) {
    return (
        <Badge
            variant={role === 'admin' ? 'default' : 'secondary'}
            className={cn(className)}
        >
            {role === 'admin' ? 'Admin' : 'CS'}
        </Badge>
    );
}

export function VersionBadge({
    versionNo,
    className,
}: {
    versionNo: number | null;
    className?: string;
}) {
    if (versionNo === null) {
        return null;
    }

    return (
        <Badge variant="outline" className={className}>
            v{versionNo}
        </Badge>
    );
}
