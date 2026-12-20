import { Trash2 } from 'lucide-react';
import {
    InspectorItem,
    InspectorSection,
    IssuesAlert,
} from '@/components/builder/inspector-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { FormSection } from '@/types';

type Props = {
    section: FormSection;
    disabled: boolean;
    issues: string[];
    isActive: boolean;
    onSetActive: () => void;
    onChange: (nextSection: FormSection) => void;
    onRequestDelete: () => void;
};

export function SectionInspector({
    section,
    disabled,
    issues,
    isActive,
    onSetActive,
    onChange,
    onRequestDelete,
}: Props) {
    return (
        <div className="space-y-4">
            {issues.length > 0 && <IssuesAlert issues={issues} />}

            <div className="flex items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <span className="text-sm font-semibold">Section</span>
                    <Badge variant="outline">
                        {section.fields.length} field
                    </Badge>
                    {isActive && (
                        <Badge variant="secondary">Section aktif</Badge>
                    )}
                </div>
                <span className="font-mono text-[11px] text-muted-foreground">
                    {section.id}
                </span>
            </div>

            <InspectorSection title="Properti section">
                <InspectorItem
                    label="Judul section"
                    htmlFor="inspector-section-title"
                    required
                >
                    <Input
                        id="inspector-section-title"
                        value={section.title}
                        disabled={disabled}
                        onChange={(event) =>
                            onChange({ ...section, title: event.target.value })
                        }
                    />
                </InspectorItem>

                <InspectorItem
                    label="Deskripsi section"
                    htmlFor="inspector-section-description"
                    hint="Opsional; tampil di bawah judul section."
                >
                    <Textarea
                        id="inspector-section-description"
                        rows={3}
                        value={section.description ?? ''}
                        disabled={disabled}
                        onChange={(event) =>
                            onChange({
                                ...section,
                                description:
                                    event.target.value === ''
                                        ? null
                                        : event.target.value,
                            })
                        }
                    />
                </InspectorItem>

                {!isActive && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="w-full"
                        disabled={disabled}
                        onClick={onSetActive}
                    >
                        Jadikan tujuan tambah field
                    </Button>
                )}
            </InspectorSection>

            <InspectorSection title="Hapus section">
                <p className="text-xs text-muted-foreground">
                    Menghapus section akan menghapus semua field di dalamnya dan
                    membersihkan referensi logika yang menggantung.
                </p>
                <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    className="w-full"
                    disabled={disabled}
                    onClick={onRequestDelete}
                >
                    <Trash2 aria-hidden="true" />
                    Hapus section
                </Button>
            </InspectorSection>
        </div>
    );
}
