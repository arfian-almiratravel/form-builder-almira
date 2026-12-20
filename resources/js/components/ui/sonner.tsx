import { Toaster as Sonner, type ToasterProps } from 'sonner';

function Toaster({ ...props }: ToasterProps) {
    return (
        <Sonner
            theme="light"
            richColors
            className="toaster group"
            position="bottom-right"
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                    '--success-bg': 'var(--success)',
                    '--success-text': 'var(--success-foreground)',
                    '--success-border': 'var(--success)',
                    '--error-bg': 'var(--destructive)',
                    '--error-text': 'var(--on-destructive)',
                    '--error-border': 'var(--destructive)',
                    '--info-bg': 'var(--primary)',
                    '--info-text': 'var(--primary-foreground)',
                    '--info-border': 'var(--primary)',
                    '--warning-bg': 'var(--brand-accent)',
                    '--warning-text': 'var(--brand-accent-foreground)',
                    '--warning-border': 'var(--brand-accent)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
