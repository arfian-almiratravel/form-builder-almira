import { useDroppable } from '@dnd-kit/core';
import {
    SortableContext,
    rectSortingStrategy,
    useSortable,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { GripVertical, MoreVertical, Plus, Trash2 } from 'lucide-react';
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
import { FieldCard } from '@/components/builder/field-card';
import { cn } from '@/lib/utils';
import type { FormField, FormSection } from '@/types';

type Props = {
    section: FormSection;
    sections: FormSection[];
    selectedSectionId: string | null;
    selectedFieldId: string | null;
    disabled: boolean;
    fieldIssueCounts: Record<string, number>;
    sectionIssueCount: number;
    isActive: boolean;
    sectionIndex: number;
    onSelectSection: () => void;
    onSelectField: (fieldId: string) => void;
    onRequestAddField: () => void;
    onDuplicateField: (fieldId: string) => void;
    onRequestDeleteField: (field: FormField) => void;
    onMoveFieldByOffset: (fieldId: string, offset: number) => void;
    onMoveFieldToSection: (fieldId: string, sectionId: string) => void;
    onMoveSectionByOffset: (offset: number) => void;
    onRequestDeleteSection: () => void;
};

export function SectionCard({
    section,
    sections,
    selectedSectionId,
    selectedFieldId,
    disabled,
    fieldIssueCounts,
    sectionIssueCount,
    isActive,
    sectionIndex,
    onSelectSection,
    onSelectField,
    onRequestAddField,
    onDuplicateField,
    onRequestDeleteField,
    onMoveFieldByOffset,
    onMoveFieldToSection,
    onMoveSectionByOffset,
    onRequestDeleteSection,
}: Props) {
    const {
        attributes,
        listeners,
        setNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({
        id: section.id,
        data: { type: 'section', sectionId: section.id },
        disabled,
    });

    const { setNodeRef: setDropRef, isOver } = useDroppable({
        id: `section-drop:${section.id}`,
        data: { type: 'section-drop', sectionId: section.id },
        disabled,
    });

    const style: CSSProperties = {
        transform: CSS.Transform.toString(transform),
        transition,
        zIndex: isDragging ? 20 : undefined,
        opacity: isDragging ? 0.6 : undefined,
    };

    const sectionSelected =
        selectedFieldId === null && selectedSectionId === section.id;
    const fieldIds = section.fields.map((field) => field.id);

    return (
        <div
            ref={setNodeRef}
            style={style}
            className={cn(
                'rounded-xl border bg-card shadow-xs',
                sectionSelected
                    ? 'border-primary ring-2 ring-primary/25'
                    : 'border-border',
                isDragging && 'shadow-lg',
            )}
            data-section-id={section.id}
        >
            <div className="flex items-start gap-1.5 border-b border-border px-2.5 py-2">
                <button
                    type="button"
                    {...attributes}
                    {...listeners}
                    disabled={disabled}
                    aria-label={`Seret untuk memindahkan section ${section.title || 'tanpa judul'}`}
                    className="mt-0.5 flex size-7 shrink-0 cursor-grab items-center justify-center rounded text-muted-foreground hover:bg-accent hover:text-foreground active:cursor-grabbing disabled:cursor-not-allowed disabled:opacity-40"
                >
                    <GripVertical className="size-4" aria-hidden="true" />
                </button>

                <button
                    type="button"
                    onClick={onSelectSection}
                    aria-pressed={sectionSelected}
                    className="min-w-0 flex-1 rounded px-1 py-0.5 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1"
                >
                    <span className="flex flex-wrap items-center gap-1.5">
                        <span className="truncate text-sm font-semibold text-foreground">
                            {section.title || 'Section tanpa judul'}
                        </span>
                        <Badge variant="outline" className="text-[10px]">
                            {section.fields.length} field
                        </Badge>
                        {isActive && (
                            <Badge variant="secondary" className="text-[10px]">
                                Aktif
                            </Badge>
                        )}
                        {sectionIssueCount > 0 && (
                            <Badge
                                variant="destructive"
                                className="text-[10px]"
                            >
                                {sectionIssueCount} masalah
                            </Badge>
                        )}
                    </span>
                    {section.description && (
                        <span className="mt-0.5 block truncate text-xs text-muted-foreground">
                            {section.description}
                        </span>
                    )}
                </button>

                <div className="flex shrink-0 items-center gap-0.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-7 px-2 text-xs"
                        disabled={disabled}
                        onClick={onRequestAddField}
                    >
                        <Plus aria-hidden="true" />
                        Tambah field
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-7 text-muted-foreground"
                                aria-label={`Menu aksi section ${section.title || 'tanpa judul'}`}
                                disabled={disabled}
                            >
                                <MoreVertical aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-48">
                            <DropdownMenuLabel>Aksi section</DropdownMenuLabel>
                            <DropdownMenuItem
                                disabled={disabled || sectionIndex === 0}
                                onSelect={() => onMoveSectionByOffset(-1)}
                            >
                                Pindah ke atas
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                disabled={
                                    disabled ||
                                    sectionIndex >= sections.length - 1
                                }
                                onSelect={() => onMoveSectionByOffset(1)}
                            >
                                Pindah ke bawah
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                variant="destructive"
                                disabled={disabled}
                                onSelect={onRequestDeleteSection}
                            >
                                <Trash2 aria-hidden="true" />
                                Hapus section
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>

            <div
                ref={setDropRef}
                className={cn(
                    'grid grid-cols-12 gap-2 rounded-b-xl p-2.5 transition-colors',
                    isOver && 'bg-primary/5',
                )}
            >
                <SortableContext
                    items={fieldIds}
                    strategy={rectSortingStrategy}
                >
                    {section.fields.map((field, fieldIndex) => (
                        <FieldCard
                            key={field.id}
                            field={field}
                            section={section}
                            sections={sections}
                            fieldIndex={fieldIndex}
                            fieldCount={section.fields.length}
                            selected={selectedFieldId === field.id}
                            disabled={disabled}
                            issueCount={fieldIssueCounts[field.id] ?? 0}
                            onSelect={() => onSelectField(field.id)}
                            onDuplicate={() => onDuplicateField(field.id)}
                            onRequestDelete={() => onRequestDeleteField(field)}
                            onMoveByOffset={(offset) =>
                                onMoveFieldByOffset(field.id, offset)
                            }
                            onMoveToSection={(sectionId) =>
                                onMoveFieldToSection(field.id, sectionId)
                            }
                        />
                    ))}
                </SortableContext>

                {section.fields.length === 0 && (
                    <div className="col-span-12 flex min-h-16 items-center justify-center rounded-lg border border-dashed border-border px-3 py-4 text-center text-xs text-muted-foreground">
                        Seret field ke sini atau klik Tambah field.
                    </div>
                )}
            </div>
        </div>
    );
}
