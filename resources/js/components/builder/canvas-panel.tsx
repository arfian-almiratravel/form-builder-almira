import {
    SortableContext,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { LayoutGrid, Plus } from 'lucide-react';
import { EmptyState } from '@/components/app/empty-state';
import { SectionCard } from '@/components/builder/section-card';
import { Button } from '@/components/ui/button';
import type { SchemaIssues } from '@/lib/schema-utils';
import type { FormField, FormSchema } from '@/types';

type Props = {
    schema: FormSchema;
    selectedFieldId: string | null;
    selectedSectionId: string | null;
    activeSectionId: string | null;
    disabled: boolean;
    issues: SchemaIssues;
    onSelectField: (fieldId: string) => void;
    onSelectSection: (sectionId: string) => void;
    onAddSection: () => void;
    onRequestAddField: (sectionId: string) => void;
    onDuplicateField: (fieldId: string) => void;
    onRequestDeleteField: (field: FormField) => void;
    onMoveFieldByOffset: (fieldId: string, offset: number) => void;
    onMoveFieldToSection: (fieldId: string, sectionId: string) => void;
    onMoveSectionByOffset: (sectionId: string, offset: number) => void;
    onRequestDeleteSection: (sectionId: string) => void;
};

export function CanvasPanel({
    schema,
    selectedFieldId,
    selectedSectionId,
    activeSectionId,
    disabled,
    issues,
    onSelectField,
    onSelectSection,
    onAddSection,
    onRequestAddField,
    onDuplicateField,
    onRequestDeleteField,
    onMoveFieldByOffset,
    onMoveFieldToSection,
    onMoveSectionByOffset,
    onRequestDeleteSection,
}: Props) {
    const sectionIds = schema.sections.map((section) => section.id);
    const fieldCount = schema.sections.reduce(
        (total, section) => total + section.fields.length,
        0,
    );

    return (
        <div className="flex h-full min-h-0 flex-1 flex-col">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-card px-3 py-2">
                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-foreground">
                        Canvas
                    </h2>
                    <p className="text-[11px] text-muted-foreground">
                        {schema.sections.length} section · {fieldCount} field
                        {issues.total > 0
                            ? ` · ${issues.total} masalah sebelum publish`
                            : ' · siap dipublish'}
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={disabled}
                    onClick={onAddSection}
                >
                    <Plus aria-hidden="true" />
                    Tambah Section
                </Button>
            </div>

            <div className="min-h-0 flex-1 overflow-y-auto bg-muted/40 p-3">
                {schema.sections.length === 0 ? (
                    <EmptyState
                        icon={LayoutGrid}
                        title="Belum ada section"
                        description="Tambahkan section terlebih dahulu, lalu pilih field dari palette untuk mulai menyusun form."
                        action={
                            <Button
                                type="button"
                                size="sm"
                                disabled={disabled}
                                onClick={onAddSection}
                            >
                                <Plus aria-hidden="true" />
                                Tambah Section
                            </Button>
                        }
                    />
                ) : (
                    <SortableContext
                        items={sectionIds}
                        strategy={verticalListSortingStrategy}
                    >
                        <div className="space-y-3">
                            {schema.sections.map((section, sectionIndex) => (
                                <SectionCard
                                    key={section.id}
                                    section={section}
                                    sections={schema.sections}
                                    selectedSectionId={selectedSectionId}
                                    selectedFieldId={selectedFieldId}
                                    disabled={disabled}
                                    fieldIssueCounts={Object.fromEntries(
                                        section.fields.map((field) => [
                                            field.id,
                                            (issues.fields[field.id] ?? [])
                                                .length,
                                        ]),
                                    )}
                                    sectionIssueCount={
                                        (issues.sections[section.id] ?? [])
                                            .length
                                    }
                                    isActive={activeSectionId === section.id}
                                    sectionIndex={sectionIndex}
                                    onSelectSection={() =>
                                        onSelectSection(section.id)
                                    }
                                    onSelectField={onSelectField}
                                    onRequestAddField={() =>
                                        onRequestAddField(section.id)
                                    }
                                    onDuplicateField={onDuplicateField}
                                    onRequestDeleteField={onRequestDeleteField}
                                    onMoveFieldByOffset={onMoveFieldByOffset}
                                    onMoveFieldToSection={onMoveFieldToSection}
                                    onMoveSectionByOffset={(offset) =>
                                        onMoveSectionByOffset(
                                            section.id,
                                            offset,
                                        )
                                    }
                                    onRequestDeleteSection={() =>
                                        onRequestDeleteSection(section.id)
                                    }
                                />
                            ))}
                        </div>
                    </SortableContext>
                )}
            </div>
        </div>
    );
}
