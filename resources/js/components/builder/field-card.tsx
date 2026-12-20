import { useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Copy, GripVertical, MoreVertical, Trash2 } from 'lucide-react';
import type { CSSProperties } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { FIELD_TYPE_LABELS, paletteIconForField } from '@/lib/field-registry';
import { fieldDisplayLabel, isAnswerableField } from '@/lib/schema-utils';
import { cn } from '@/lib/utils';
import type { FormField, FormSection } from '@/types';

type Props = {
    field: FormField;
    section: FormSection;
    sections: FormSection[];
    fieldIndex: number;
    fieldCount: number;
    selected: boolean;
    disabled: boolean;
    issueCount: number;
    onSelect: () => void;
    onDuplicate: () => void;
    onRequestDelete: () => void;
    onMoveByOffset: (offset: number) => void;
    onMoveToSection: (sectionId: string) => void;
};

export function FieldCard({
    field,
    section,
    sections,
    fieldIndex,
    fieldCount,
    selected,
    disabled,
    issueCount,
    onSelect,
    onDuplicate,
    onRequestDelete,
    onMoveByOffset,
    onMoveToSection,
}: Props) {
    const {
        attributes,
        listeners,
        setNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({
        id: field.id,
        data: { type: 'field', fieldId: field.id, sectionId: section.id },
        disabled,
    });

    const Icon = paletteIconForField(field);
    const label = fieldDisplayLabel(field);
    const answerable = isAnswerableField(field);
    const hasLogic = Boolean(field.visibleWhen);
    const otherSections = sections.filter((item) => item.id !== section.id);

    const style: CSSProperties = {
        transform: CSS.Transform.toString(transform),
        transition,
        zIndex: isDragging ? 30 : undefined,
        opacity: isDragging ? 0.5 : undefined,
        '--field-span': Math.max(1, Math.min(12, field.width || 12)),
    } as CSSProperties;

    return (
        <div
            ref={setNodeRef}
            style={style}
            className="builder-field-col"
            data-field-id={field.id}
        >
            <div
                className={cn(
                    'flex items-start gap-1 rounded-lg border bg-card p-1.5 shadow-xs transition-shadow',
                    selected
                        ? 'border-primary ring-2 ring-primary/30'
                        : 'border-border hover:border-primary/40',
                    isDragging && 'shadow-md',
                )}
            >
                <button
                    type="button"
                    {...attributes}
                    {...listeners}
                    disabled={disabled}
                    aria-label={`Seret untuk memindahkan field ${label}`}
                    className="mt-0.5 flex size-6 shrink-0 cursor-grab items-center justify-center rounded text-muted-foreground hover:bg-accent hover:text-foreground active:cursor-grabbing disabled:cursor-not-allowed disabled:opacity-40"
                >
                    <GripVertical className="size-4" aria-hidden="true" />
                </button>

                <button
                    type="button"
                    onClick={onSelect}
                    aria-pressed={selected}
                    className="min-w-0 flex-1 rounded px-0.5 py-0.5 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1"
                >
                    <span className="flex items-center gap-1.5">
                        <Icon
                            className="size-3.5 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span className="truncate text-sm font-medium text-foreground">
                            {label}
                        </span>
                    </span>
                    <span className="mt-1 flex flex-wrap items-center gap-1">
                        <Badge variant="outline" className="text-[10px]">
                            {FIELD_TYPE_LABELS[field.type]}
                        </Badge>
                        {answerable && field.required === true && (
                            <Badge variant="secondary" className="text-[10px]">
                                Wajib
                            </Badge>
                        )}
                        <Badge variant="outline" className="text-[10px]">
                            {field.width}/12
                        </Badge>
                        {hasLogic && (
                            <Badge variant="warning" className="text-[10px]">
                                Logika
                            </Badge>
                        )}
                        {issueCount > 0 && (
                            <Badge
                                variant="destructive"
                                className="text-[10px]"
                            >
                                {issueCount} masalah
                            </Badge>
                        )}
                    </span>
                    {answerable && field.key && (
                        <span className="mt-0.5 block truncate font-mono text-[10px] text-muted-foreground">
                            {field.key}
                        </span>
                    )}
                </button>

                <div className="flex shrink-0 items-center">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-7 text-muted-foreground"
                        aria-label={`Duplikat field ${label}`}
                        disabled={disabled}
                        onClick={onDuplicate}
                    >
                        <Copy aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-7 text-muted-foreground hover:text-destructive"
                        aria-label={`Hapus field ${label}`}
                        disabled={disabled}
                        onClick={onRequestDelete}
                    >
                        <Trash2 aria-hidden="true" />
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-7 text-muted-foreground"
                                aria-label={`Menu aksi field ${label}`}
                                disabled={disabled}
                            >
                                <MoreVertical aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-52">
                            <DropdownMenuLabel>Aksi field</DropdownMenuLabel>
                            <DropdownMenuItem
                                disabled={disabled || fieldIndex === 0}
                                onSelect={() => onMoveByOffset(-1)}
                            >
                                Pindah ke atas
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                disabled={
                                    disabled || fieldIndex >= fieldCount - 1
                                }
                                onSelect={() => onMoveByOffset(1)}
                            >
                                Pindah ke bawah
                            </DropdownMenuItem>
                            {otherSections.length > 0 && (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuLabel>
                                        Pindah ke section
                                    </DropdownMenuLabel>
                                    {otherSections.map((target) => (
                                        <DropdownMenuItem
                                            key={target.id}
                                            disabled={disabled}
                                            onSelect={() =>
                                                onMoveToSection(target.id)
                                            }
                                        >
                                            <span className="truncate">
                                                {target.title ||
                                                    'Section tanpa judul'}
                                            </span>
                                        </DropdownMenuItem>
                                    ))}
                                </>
                            )}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                disabled={disabled}
                                onSelect={onDuplicate}
                            >
                                Duplikat field
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                variant="destructive"
                                disabled={disabled}
                                onSelect={onRequestDelete}
                            >
                                Hapus field
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </div>
    );
}
