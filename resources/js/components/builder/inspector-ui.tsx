import type { ReactNode } from 'react';
import { AlertCircle } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

export function InspectorSection({
    title,
    description,
    children,
    className,
}: {
    title: string;
    description?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'space-y-3 border-b border-border pb-4 last:border-b-0 last:pb-0',
                className,
            )}
        >
            <div className="space-y-0.5">
                <h3 className="text-sm font-semibold text-foreground">
                    {title}
                </h3>
                {description && (
                    <p className="text-xs text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            <div className="space-y-3">{children}</div>
        </section>
    );
}

export function InspectorItem({
    label,
    htmlFor,
    hint,
    error,
    required,
    children,
}: {
    label: string;
    htmlFor?: string;
    hint?: string;
    error?: string | null;
    required?: boolean;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label
                htmlFor={htmlFor}
                className="text-xs font-medium text-foreground"
            >
                {label}
                {required && (
                    <span
                        className="ml-0.5 text-destructive"
                        aria-hidden="true"
                    >
                        *
                    </span>
                )}
            </Label>
            {children}
            {error && (
                <p className="text-xs text-destructive" role="alert">
                    {error}
                </p>
            )}
            {hint && !error && (
                <p className="text-xs text-muted-foreground">{hint}</p>
            )}
        </div>
    );
}

export function IssuesAlert({
    title = 'Perbaiki konfigurasi sebelum publish',
    issues,
}: {
    title?: string;
    issues: string[];
}) {
    if (issues.length === 0) {
        return null;
    }

    return (
        <Alert variant="destructive">
            <AlertCircle aria-hidden="true" />
            <AlertTitle>{title}</AlertTitle>
            <AlertDescription>
                <ul className="list-disc space-y-1 pl-4 text-xs">
                    {issues.map((issue, index) => (
                        <li key={`${index}-${issue}`}>{issue}</li>
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}

export function parseIntegerOrUndefined(value: string): number | undefined {
    if (value.trim() === '') {
        return undefined;
    }

    const parsed = Number(value);

    return Number.isInteger(parsed) ? parsed : Number.NaN;
}
