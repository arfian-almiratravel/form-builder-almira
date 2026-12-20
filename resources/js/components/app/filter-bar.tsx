import type { FormEventHandler, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Props = {
    children: ReactNode;
    onApply?: () => void;
    onReset?: () => void;
    applyLabel?: string;
    resetLabel?: string;
    processing?: boolean;
    actions?: ReactNode;
    className?: string;
};

export function FilterBar({
    children,
    onApply,
    onReset,
    applyLabel = 'Terapkan',
    resetLabel = 'Reset',
    processing = false,
    actions,
    className,
}: Props) {
    const handleSubmit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();
        onApply?.();
    };

    return (
        <form
            onSubmit={handleSubmit}
            className={cn(
                'space-y-4 rounded-xl border border-border bg-card p-4 shadow-xs',
                className,
            )}
        >
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {children}
            </div>
            {(onApply || onReset || actions) && (
                <div className="flex flex-wrap items-center justify-end gap-2">
                    {actions}
                    {onReset && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing}
                            onClick={onReset}
                        >
                            {resetLabel}
                        </Button>
                    )}
                    {onApply && (
                        <Button type="submit" disabled={processing}>
                            {applyLabel}
                        </Button>
                    )}
                </div>
            )}
        </form>
    );
}
