import { MousePointerClick, Settings2 } from 'lucide-react';
import { FieldInspector } from '@/components/builder/field-inspector';
import { FormSettingsInspector } from '@/components/builder/form-settings-inspector';
import { IssuesAlert } from '@/components/builder/inspector-ui';
import { SectionInspector } from '@/components/builder/section-inspector';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { SchemaIssues } from '@/lib/schema-utils';
import type { FormAsset, FormField, FormSchema, FormSection } from '@/types';

export type InspectorTab = 'field' | 'form';

type Props = {
    tab: InspectorTab;
    onTabChange: (tab: InspectorTab) => void;
    schema: FormSchema;
    selectedField: FormField | null;
    selectedSection: FormSection | null;
    activeSectionId: string | null;
    disabled: boolean;
    issues: SchemaIssues;
    assets: FormAsset[];
    onUploadAsset: (
        file: File,
        onProgress: (percent: number) => void,
    ) => Promise<FormAsset>;
    onChangeField: (nextField: FormField) => void;
    onChangeSection: (nextSection: FormSection) => void;
    onChangeSchema: (nextSchema: FormSchema) => void;
    onSetActiveSection: (sectionId: string) => void;
    onRequestDeleteSection: () => void;
};

export function InspectorPanel({
    tab,
    onTabChange,
    schema,
    selectedField,
    selectedSection,
    activeSectionId,
    disabled,
    issues,
    assets,
    onUploadAsset,
    onChangeField,
    onChangeSection,
    onChangeSchema,
    onSetActiveSection,
    onRequestDeleteSection,
}: Props) {
    return (
        <div className="flex h-full flex-col">
            <div className="border-b border-border px-3 py-2.5">
                <h2 className="text-sm font-semibold text-foreground">
                    Inspector
                </h2>
            </div>

            <div className="flex min-h-0 flex-1 flex-col p-3">
                <Tabs
                    value={tab}
                    onValueChange={(value) =>
                        onTabChange(value === 'form' ? 'form' : 'field')
                    }
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <TabsList label="Tab inspector">
                        <TabsTrigger value="field">
                            <MousePointerClick
                                className="size-3.5"
                                aria-hidden="true"
                            />
                            Field
                        </TabsTrigger>
                        <TabsTrigger value="form">
                            <Settings2
                                className="size-3.5"
                                aria-hidden="true"
                            />
                            Form
                        </TabsTrigger>
                    </TabsList>

                    <div className="mt-3 min-h-0 flex-1 overflow-y-auto pr-1">
                        <TabsContent value="field">
                            {selectedField ? (
                                <FieldInspector
                                    field={selectedField}
                                    schema={schema}
                                    disabled={disabled}
                                    issues={
                                        issues.fields[selectedField.id] ?? []
                                    }
                                    assets={assets}
                                    onUploadAsset={onUploadAsset}
                                    onChange={onChangeField}
                                />
                            ) : selectedSection ? (
                                <SectionInspector
                                    section={selectedSection}
                                    disabled={disabled}
                                    issues={
                                        issues.sections[selectedSection.id] ??
                                        []
                                    }
                                    isActive={
                                        activeSectionId === selectedSection.id
                                    }
                                    onSetActive={() =>
                                        onSetActiveSection(selectedSection.id)
                                    }
                                    onChange={onChangeSection}
                                    onRequestDelete={onRequestDeleteSection}
                                />
                            ) : (
                                <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed border-border px-4 py-10 text-center">
                                    <MousePointerClick
                                        className="size-5 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <p className="text-sm font-medium text-foreground">
                                        Pilih field atau section
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Klik field atau section di canvas untuk
                                        mengatur propertinya di sini.
                                    </p>
                                </div>
                            )}
                        </TabsContent>

                        <TabsContent value="form">
                            <div className="space-y-4">
                                <FormSettingsInspector
                                    schema={schema}
                                    disabled={disabled}
                                    issues={issues.general}
                                    assets={assets}
                                    onUploadAsset={onUploadAsset}
                                    onChange={onChangeSchema}
                                />
                                {issues.total > 0 && (
                                    <div className="border-t border-border pt-4">
                                        <IssuesAlert
                                            title={`Ringkasan masalah schema (${issues.total})`}
                                            issues={[
                                                ...issues.general,
                                                ...Object.entries(
                                                    issues.sections,
                                                ).flatMap(([sectionId, list]) =>
                                                    list.map(
                                                        (message) =>
                                                            `Section ${sectionId}: ${message}`,
                                                    ),
                                                ),
                                                ...Object.entries(
                                                    issues.fields,
                                                ).flatMap(([fieldId, list]) =>
                                                    list.map(
                                                        (message) =>
                                                            `Field ${fieldId}: ${message}`,
                                                    ),
                                                ),
                                            ]}
                                        />
                                    </div>
                                )}
                            </div>
                        </TabsContent>
                    </div>
                </Tabs>
            </div>
        </div>
    );
}
