import { Archive, CheckCircle2, CircleDashed, FileEdit } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { RoleSummary } from '@/types';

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
    role: RoleSummary;
    className?: string;
}) {
    return (
        <Badge
            variant={
                role.slug === 'admin'
                    ? 'default'
                    : role.slug === 'cs'
                      ? 'secondary'
                      : 'outline'
            }
            className={cn(className)}
        >
            {role.name}
        </Badge>
    );
}

export function InvitationStatusBadge({
    status,
    className,
}: {
    status: 'active' | 'invited' | 'expired' | 'not_invited';
    className?: string;
}) {
    if (status === 'active') {
        return null;
    }

    const label =
        status === 'invited'
            ? 'Diundang'
            : status === 'expired'
              ? 'Undangan kedaluwarsa'
              : 'Belum diundang';
    const variant =
        status === 'invited'
            ? 'secondary'
            : status === 'expired'
              ? 'destructive'
              : 'outline';

    return (
        <Badge variant={variant} className={cn(className)}>
            {label}
        </Badge>
    );
}

export function SubmissionRecordingBadge({
    recorded,
    className,
}: {
    recorded: boolean;
    className?: string;
}) {
    return recorded ? (
        <Badge variant="success" className={cn(className)}>
            <CheckCircle2 aria-hidden="true" />
            Sudah Dicatat
        </Badge>
    ) : (
        <Badge variant="warning" className={cn('font-semibold', className)}>
            Belum Dicatat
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
