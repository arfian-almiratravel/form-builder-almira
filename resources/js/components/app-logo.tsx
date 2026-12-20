import { ClipboardList } from 'lucide-react';

export default function AppLogo() {
    return (
        <>
            <div className="flex size-8 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground">
                <ClipboardList className="size-4" aria-hidden="true" />
            </div>
            <div className="ml-1 grid min-w-0 flex-1 text-left text-sm">
                <span className="truncate leading-tight font-semibold text-sidebar-foreground">
                    Form Builder Almira
                </span>
                <span className="truncate text-xs font-normal text-muted-foreground">
                    Aplikasi internal
                </span>
            </div>
        </>
    );
}
