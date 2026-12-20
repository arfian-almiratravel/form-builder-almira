import { cn } from '@/lib/utils';

function Progress({
    value,
    className,
    label,
}: {
    value: number;
    className?: string;
    label?: string;
}) {
    const clamped = Math.max(0, Math.min(100, Math.round(value)));

    return (
        <div
            role="progressbar"
            aria-label={label}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={clamped}
            className={cn('h-2 w-full overflow-hidden rounded-full bg-muted', className)}
        >
            <div
                className="h-full rounded-full bg-primary transition-[width] duration-150"
                style={{ width: `${clamped}%` }}
            />
        </div>
    );
}

export { Progress };
