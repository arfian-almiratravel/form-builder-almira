import { useDraggable } from '@dnd-kit/core';
import { GripVertical } from 'lucide-react';
import {
    PALETTE_GROUPS,
    PALETTE_ITEMS,
    type PaletteItem,
} from '@/lib/field-registry';
import { cn } from '@/lib/utils';

type Props = {
    disabled: boolean;
    onAdd: (item: PaletteItem) => void;
    className?: string;
};

function PaletteEntry({
    item,
    disabled,
    onAdd,
}: {
    item: PaletteItem;
    disabled: boolean;
    onAdd: (item: PaletteItem) => void;
}) {
    const { attributes, listeners, setNodeRef, isDragging } = useDraggable({
        id: `palette:${item.id}`,
        data: { source: 'palette', item },
        disabled,
    });

    const Icon = item.icon;

    return (
        <div
            ref={setNodeRef}
            className={cn(
                'group flex items-stretch gap-1 rounded-lg border border-border bg-card shadow-xs transition-colors',
                isDragging && 'opacity-50',
                disabled && 'opacity-60',
            )}
        >
            <button
                type="button"
                disabled={disabled}
                onClick={() => onAdd(item)}
                className="flex min-w-0 flex-1 items-center gap-2 rounded-l-lg px-2.5 py-2 text-left text-sm hover:bg-accent focus-visible:outline-none disabled:cursor-not-allowed"
                title={`Tambah ${item.label} ke section aktif`}
            >
                <Icon
                    className="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <span className="min-w-0">
                    <span className="block truncate font-medium text-foreground">
                        {item.label}
                    </span>
                    <span className="block truncate text-[11px] text-muted-foreground">
                        {item.description}
                    </span>
                </span>
            </button>
            <button
                type="button"
                {...attributes}
                {...listeners}
                disabled={disabled}
                aria-label={`Seret ${item.label} ke canvas`}
                className="flex w-7 shrink-0 cursor-grab items-center justify-center rounded-r-lg text-muted-foreground hover:bg-accent hover:text-foreground active:cursor-grabbing disabled:cursor-not-allowed"
            >
                <GripVertical className="size-4" aria-hidden="true" />
            </button>
        </div>
    );
}

export function PalettePanel({ disabled, onAdd, className }: Props) {
    return (
        <div className={cn('flex h-full flex-col', className)}>
            <div className="border-b border-border px-3 py-2.5">
                <h2 className="text-sm font-semibold text-foreground">
                    Komponen Field
                </h2>
                <p className="text-[11px] text-muted-foreground">
                    Klik untuk menambah ke section aktif, atau seret ke canvas.
                </p>
            </div>

            <div className="flex-1 space-y-4 overflow-y-auto px-3 py-3">
                {PALETTE_GROUPS.map((group) => {
                    const items = PALETTE_ITEMS.filter(
                        (item) => item.group === group.id,
                    );

                    return (
                        <section key={group.id} aria-label={group.label}>
                            <h3 className="mb-1.5 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                                {group.label}
                            </h3>
                            <div className="space-y-1.5">
                                {items.map((item) => (
                                    <PaletteEntry
                                        key={item.id}
                                        item={item}
                                        disabled={disabled}
                                        onAdd={onAdd}
                                    />
                                ))}
                            </div>
                        </section>
                    );
                })}
            </div>
        </div>
    );
}
