import * as React from 'react';
import { cn } from '@/lib/utils';

type TabsContextValue = {
    value: string;
    onValueChange: (value: string) => void;
};

const TabsContext = React.createContext<TabsContextValue | null>(null);

function useTabsContext(): TabsContextValue {
    const context = React.useContext(TabsContext);

    if (!context) {
        throw new Error('Komponen Tabs harus berada di dalam <Tabs>.');
    }

    return context;
}

function Tabs({
    value,
    onValueChange,
    className,
    children,
}: {
    value: string;
    onValueChange: (value: string) => void;
    className?: string;
    children: React.ReactNode;
}) {
    return (
        <TabsContext.Provider value={{ value, onValueChange }}>
            <div data-slot="tabs" className={cn('flex flex-col gap-3', className)}>
                {children}
            </div>
        </TabsContext.Provider>
    );
}

function TabsList({
    className,
    children,
    label,
}: {
    className?: string;
    children: React.ReactNode;
    label?: string;
}) {
    return (
        <div
            role="tablist"
            aria-label={label}
            data-slot="tabs-list"
            className={cn(
                'inline-flex h-9 w-full items-center justify-start gap-1 rounded-lg bg-muted p-1 text-muted-foreground',
                className,
            )}
        >
            {children}
        </div>
    );
}

function TabsTrigger({
    value,
    className,
    children,
}: {
    value: string;
    className?: string;
    children: React.ReactNode;
}) {
    const context = useTabsContext();
    const active = context.value === value;
    const triggerId = `tab-${value}`;
    const panelId = `tabpanel-${value}`;

    return (
        <button
            type="button"
            role="tab"
            id={triggerId}
            aria-selected={active}
            aria-controls={panelId}
            tabIndex={0}
            data-state={active ? 'active' : 'inactive'}
            data-slot="tabs-trigger"
            onClick={() => context.onValueChange(value)}
            className={cn(
                'inline-flex flex-1 items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium whitespace-nowrap transition-[color,box-shadow] outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:pointer-events-none disabled:opacity-50',
                active
                    ? 'bg-card text-foreground shadow-xs'
                    : 'text-muted-foreground hover:text-foreground',
                className,
            )}
        >
            {children}
        </button>
    );
}

function TabsContent({
    value,
    className,
    children,
}: {
    value: string;
    className?: string;
    children: React.ReactNode;
}) {
    const context = useTabsContext();

    if (context.value !== value) {
        return null;
    }

    return (
        <div
            role="tabpanel"
            id={`tabpanel-${value}`}
            aria-labelledby={`tab-${value}`}
            data-slot="tabs-content"
            className={cn('outline-none', className)}
        >
            {children}
        </div>
    );
}

export { Tabs, TabsList, TabsTrigger, TabsContent };
