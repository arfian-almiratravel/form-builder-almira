import {
    DndContext,
    DragOverlay,
    KeyboardSensor,
    PointerSensor,
    closestCorners,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type {
    DragEndEvent,
    DragOverEvent,
    DragStartEvent,
} from '@dnd-kit/core';
import { arrayMove, sortableKeyboardCoordinates } from '@dnd-kit/sortable';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    Archive,
    ArrowLeft,
    Check,
    Eye,
    GripVertical,
    History,
    Info,
    Loader2,
    PanelLeft,
    PanelRight,
    Save,
    Send,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import { ActivityHistoryList } from '@/components/app/activity-history-list';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { FormStatusBadge } from '@/components/app/status-badge';
import { CanvasPanel } from '@/components/builder/canvas-panel';
import { InspectorPanel } from '@/components/builder/inspector-panel';
import type { InspectorTab } from '@/components/builder/inspector-panel';
import { IssuesAlert } from '@/components/builder/inspector-ui';
import { PalettePanel } from '@/components/builder/palette-panel';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useMediaQuery } from '@/hooks/use-media-query';
import { fieldDisplayLabel } from '@/lib/schema-utils';
import { ApiError, apiJson, apiUpload, flattenApiErrors } from '@/lib/http';
import { formatDateTime } from '@/lib/format';
import {
    createPaletteFieldsForInsertion,
    type PaletteItem,
} from '@/lib/field-registry';
import {
    collectSchemaIssues,
    createEmptySection,
    duplicateFieldInSchema,
    findField,
    findFieldLocation,
    findSection,
    isAnswerableField,
    moveFieldByOffset,
    moveFieldToSection,
    moveSectionByOffset,
    normalizeSchema,
    relinkInvalidRegionFields,
    removeFields,
    removeSections,
    replaceField,
    updateSection,
} from '@/lib/schema-utils';
import type {
    ActivityHistoryItem,
    AdminFormBuilderProps,
    FormAsset,
    FormField,
    FormSchema,
    FormSection,
    PublishFormResponse,
    SaveBuilderResponse,
    UpdateFormCategoryResponse,
    UploadFormAssetResponse,
} from '@/types';

type VersionState = {
    id: number;
    version_no: number;
    status: 'draft';
    updated_at: string;
};

type Selection =
    | { kind: 'field'; id: string }
    | { kind: 'section'; id: string }
    | null;

type ActiveDrag =
    | { kind: 'palette'; item: PaletteItem }
    | { kind: 'field'; fieldId: string }
    | { kind: 'section'; sectionId: string };

type DropTarget = { sectionId: string; index: number };

function resolveDropTarget(
    overId: string | number | undefined,
    schema: FormSchema,
): DropTarget | null {
    if (overId === undefined || overId === null) {
        return null;
    }

    const id = String(overId);

    if (id.startsWith('palette:')) {
        return null;
    }

    if (id.startsWith('section-drop:')) {
        const sectionId = id.slice('section-drop:'.length);
        const section = schema.sections.find((item) => item.id === sectionId);

        return section
            ? { sectionId: section.id, index: section.fields.length }
            : null;
    }

    const asSection = schema.sections.find((item) => item.id === id);

    if (asSection) {
        return { sectionId: asSection.id, index: asSection.fields.length };
    }

    for (const section of schema.sections) {
        const fieldIndex = section.fields.findIndex((field) => field.id === id);

        if (fieldIndex >= 0) {
            return { sectionId: section.id, index: fieldIndex };
        }
    }

    return null;
}

function resolveOverSectionId(
    overId: string | number | undefined,
    schema: FormSchema,
): string | null {
    if (overId === undefined || overId === null) {
        return null;
    }

    const id = String(overId);

    if (id.startsWith('section-drop:')) {
        const sectionId = id.slice('section-drop:'.length);

        return schema.sections.some((section) => section.id === sectionId)
            ? sectionId
            : null;
    }

    if (schema.sections.some((section) => section.id === id)) {
        return id;
    }

    for (const section of schema.sections) {
        if (section.fields.some((field) => field.id === id)) {
            return section.id;
        }
    }

    return null;
}

const EMPTY_HISTORY: ActivityHistoryItem[] = [];

export default function AdminFormBuilder({
    form: initialForm,
    version: initialVersion,
    assets: initialAssets,
    categories: initialCategories,
    history: initialHistory = EMPTY_HISTORY,
}: AdminFormBuilderProps) {
    const { auth } = usePage().props;
    const canPublishForms = auth.can.publishForms === true;
    const canViewHistory = auth.can.viewHistory === true;

    const [historyOpen, setHistoryOpen] = useState(false);
    const [historyItems, setHistoryItems] =
        useState<ActivityHistoryItem[]>(initialHistory);

    useEffect(() => {
        setHistoryItems(initialHistory);
    }, [initialHistory]);

    const openHistory = (): void => {
        setHistoryOpen(true);
        router.reload({
            only: ['history'],
        });
    };

    const categories = initialCategories ?? [];
    const [form, setForm] = useState(initialForm);
    const [categorySaving, setCategorySaving] = useState(false);
    const [version, setVersion] = useState<VersionState>(() => ({
        id: initialVersion.id,
        version_no: initialVersion.version_no,
        status: initialVersion.status,
        updated_at: initialVersion.updated_at,
    }));
    const [schema, setSchema] = useState<FormSchema>(() =>
        normalizeSchema(initialVersion.schema, initialForm.name),
    );
    const latestSchemaRef = useRef<FormSchema>(schema);
    const [assets, setAssets] = useState<FormAsset[]>(initialAssets ?? []);
    const [dirty, setDirty] = useState(false);
    const [selection, setSelection] = useState<Selection>(null);
    const [activeSectionId, setActiveSectionId] = useState<string | null>(
        () => schema.sections[0]?.id ?? null,
    );
    const [inspectorTab, setInspectorTab] = useState<InspectorTab>('field');
    const [saving, setSaving] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const [saveErrors, setSaveErrors] = useState<string[]>([]);
    const [saveErrorTitle, setSaveErrorTitle] = useState(
        'Gagal menyimpan draft',
    );
    const [publishErrors, setPublishErrors] = useState<string[]>([]);
    const [publishOpen, setPublishOpen] = useState(false);
    const [previewDialogOpen, setPreviewDialogOpen] = useState(false);
    const [pendingDeleteField, setPendingDeleteField] =
        useState<FormField | null>(null);
    const [pendingDeleteSection, setPendingDeleteSection] =
        useState<FormSection | null>(null);
    const [paletteOpen, setPaletteOpen] = useState(false);
    const [inspectorOpen, setInspectorOpen] = useState(false);
    const [activeDrag, setActiveDrag] = useState<ActiveDrag | null>(null);

    const isDesktop = useMediaQuery('(min-width: 1100px)');
    const archived = form.status === 'archived';
    const disabled = archived;

    const issues = useMemo(
        () => collectSchemaIssues(schema, assets),
        [schema, assets],
    );

    const selectedField = useMemo(
        () =>
            findField(
                schema,
                selection?.kind === 'field' ? selection.id : null,
            ),
        [schema, selection],
    );
    const selectedSection = useMemo(
        () =>
            findSection(
                schema,
                selection?.kind === 'section' ? selection.id : null,
            ),
        [schema, selection],
    );

    const resolvedActiveSectionId = useMemo(() => {
        if (
            activeSectionId &&
            schema.sections.some((section) => section.id === activeSectionId)
        ) {
            return activeSectionId;
        }

        return schema.sections[schema.sections.length - 1]?.id ?? null;
    }, [activeSectionId, schema.sections]);

    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );

    const commitSchema = (
        updater: FormSchema | ((previous: FormSchema) => FormSchema),
    ): FormSchema => {
        const previous = latestSchemaRef.current;

        if (disabled) {
            return previous;
        }

        const next =
            typeof updater === 'function' ? updater(previous) : updater;

        if (next === previous) {
            return previous;
        }

        latestSchemaRef.current = next;
        setSchema(next);
        setDirty(true);

        return next;
    };

    const openInspectorOnMobile = (): void => {
        if (!isDesktop) {
            setInspectorOpen(true);
        }
    };

    const handleSelectField = (fieldId: string): void => {
        const location = findFieldLocation(latestSchemaRef.current, fieldId);

        if (!location) {
            return;
        }

        setSelection({ kind: 'field', id: fieldId });
        setActiveSectionId(location.section.id);
        setInspectorTab('field');
        openInspectorOnMobile();
    };

    const handleSelectSection = (sectionId: string): void => {
        setSelection({ kind: 'section', id: sectionId });
        setActiveSectionId(sectionId);
        setInspectorTab('field');
        openInspectorOnMobile();
    };

    const handleAddSection = (): void => {
        if (disabled) {
            return;
        }

        const current = latestSchemaRef.current;
        const section = createEmptySection(current);
        commitSchema({ ...current, sections: [...current.sections, section] });
        setActiveSectionId(section.id);
        setSelection({ kind: 'section', id: section.id });
        setInspectorTab('field');
        openInspectorOnMobile();
    };

    const handleAddPaletteItem = (
        item: PaletteItem,
        targetSectionId?: string,
        index?: number,
    ): void => {
        if (disabled) {
            return;
        }

        const current = latestSchemaRef.current;
        let working = current;
        let targetId =
            targetSectionId ??
            resolvedActiveSectionId ??
            current.sections[current.sections.length - 1]?.id ??
            null;
        let createdSection = false;

        if (
            !targetId ||
            !current.sections.some((section) => section.id === targetId)
        ) {
            const newSection = createEmptySection(current);
            working = {
                ...current,
                sections: [...current.sections, newSection],
            };
            targetId = newSection.id;
            createdSection = true;
        }

        const targetSection = working.sections.find(
            (section) => section.id === targetId,
        );

        if (!targetSection) {
            return;
        }

        const insertIndex = createdSection
            ? 0
            : index === undefined
              ? targetSection.fields.length
              : Math.max(0, Math.min(index, targetSection.fields.length));

        const {
            fields: fieldsToInsert,
            field,
            autoCreatedCount,
        } = createPaletteFieldsForInsertion(working, item, targetId);

        let next: FormSchema = {
            ...working,
            sections: working.sections.map((section) =>
                section.id === targetId
                    ? {
                          ...section,
                          fields: [
                              ...section.fields.slice(0, insertIndex),
                              ...fieldsToInsert,
                              ...section.fields.slice(insertIndex),
                          ],
                      }
                    : section,
            ),
        };

        if (item.type === 'region_select') {
            next = relinkInvalidRegionFields(next);
        }

        commitSchema(next);
        setActiveSectionId(targetId);
        setSelection({ kind: 'field', id: field.id });
        setInspectorTab('field');

        if (autoCreatedCount > 0) {
            toast.info(
                'Rantai wilayah lengkap (Provinsi → Desa) dibuat otomatis.',
            );
        }

        if (!isDesktop) {
            setPaletteOpen(false);
            openInspectorOnMobile();
        }
    };

    const handleDuplicateField = (fieldId: string): void => {
        if (disabled) {
            return;
        }

        const current = latestSchemaRef.current;
        const { schema: next, newField } = duplicateFieldInSchema(
            current,
            fieldId,
        );

        if (!newField) {
            return;
        }

        commitSchema(next);
        const location = findFieldLocation(next, newField.id);

        if (location) {
            setActiveSectionId(location.section.id);
        }

        setSelection({ kind: 'field', id: newField.id });
        setInspectorTab('field');
        toast.success('Field diduplikasi.');
    };

    const handleConfirmDeleteField = (): void => {
        if (!pendingDeleteField || disabled) {
            return;
        }

        const fieldId = pendingDeleteField.id;
        const next = removeFields(latestSchemaRef.current, new Set([fieldId]));
        commitSchema(next);

        if (selection?.kind === 'field' && selection.id === fieldId) {
            setSelection(null);
        }

        setPendingDeleteField(null);
        toast.success('Field dihapus.');
    };

    const handleConfirmDeleteSection = (): void => {
        if (!pendingDeleteSection || disabled) {
            return;
        }

        const target = pendingDeleteSection;
        const removedFieldIds = new Set(target.fields.map((field) => field.id));
        const next = removeSections(
            latestSchemaRef.current,
            new Set([target.id]),
        );
        commitSchema(next);

        if (selection?.kind === 'section' && selection.id === target.id) {
            setSelection(null);
        }

        if (selection?.kind === 'field' && removedFieldIds.has(selection.id)) {
            setSelection(null);
        }

        if (resolvedActiveSectionId === target.id) {
            setActiveSectionId(
                next.sections[next.sections.length - 1]?.id ?? null,
            );
        }

        setPendingDeleteSection(null);
        toast.success('Section dihapus.');
    };

    const handleMoveFieldByOffset = (fieldId: string, offset: number): void => {
        if (disabled) {
            return;
        }

        commitSchema((previous) =>
            moveFieldByOffset(previous, fieldId, offset),
        );
    };

    const handleMoveFieldToSection = (
        fieldId: string,
        sectionId: string,
    ): void => {
        if (disabled) {
            return;
        }

        commitSchema((previous) => {
            const location = findFieldLocation(previous, fieldId);

            if (!location || location.section.id === sectionId) {
                return previous;
            }

            return moveFieldToSection(previous, fieldId, sectionId, 9999);
        });
        setActiveSectionId(sectionId);
        setSelection({ kind: 'field', id: fieldId });
        setInspectorTab('field');
    };

    const handleMoveSectionByOffset = (
        sectionId: string,
        offset: number,
    ): void => {
        if (disabled) {
            return;
        }

        commitSchema((previous) =>
            moveSectionByOffset(previous, sectionId, offset),
        );
    };

    const handleChangeField = (nextField: FormField): void => {
        commitSchema((previous) => {
            const previousField = findField(previous, nextField.id);
            let next = replaceField(previous, nextField);

            if (
                previousField?.type === 'region_select' &&
                nextField.type === 'region_select' &&
                previousField.level !== nextField.level
            ) {
                const affected = new Set<string>([nextField.id]);

                for (const section of next.sections) {
                    for (const field of section.fields) {
                        if (
                            field.type === 'region_select' &&
                            field.dependsOn === nextField.id
                        ) {
                            affected.add(field.id);
                        }
                    }
                }

                next = relinkInvalidRegionFields(next, affected);
            }

            return next;
        });
    };

    const handleChangeSection = (nextSection: FormSection): void => {
        commitSchema((previous) =>
            updateSection(previous, nextSection.id, nextSection),
        );
    };

    const handleChangeSchema = (nextSchema: FormSchema): void => {
        commitSchema(nextSchema);
    };

    const handleRequestAddField = (sectionId: string): void => {
        if (disabled) {
            return;
        }

        setActiveSectionId(sectionId);

        if (!isDesktop) {
            setPaletteOpen(true);
        }
    };

    const uploadAsset = async (
        file: File,
        onProgress: (percent: number) => void,
    ): Promise<FormAsset> => {
        if (disabled) {
            throw new ApiError(
                'Form diarsipkan: aset tidak dapat diunggah.',
                403,
            );
        }

        const data = new FormData();
        data.append('file', file);

        const response = await apiUpload<UploadFormAssetResponse>(
            `/admin/forms/${form.slug}/assets`,
            data,
            onProgress,
        );
        const asset = response.data.asset;
        setAssets((previous) =>
            previous.some((item) => item.id === asset.id)
                ? previous
                : [...previous, asset],
        );

        return asset;
    };

    const handleSave = async (notify = true): Promise<boolean> => {
        if (disabled || saving) {
            return false;
        }

        setSaving(true);
        setSaveErrors([]);
        const snapshot = latestSchemaRef.current;

        try {
            const response = await apiJson<SaveBuilderResponse>(
                `/admin/forms/${form.slug}/builder`,
                'PUT',
                { version_id: version.id, schema: snapshot },
            );

            const saved = response.data.version;
            setVersion({
                id: saved.id,
                version_no: saved.version_no,
                status: saved.status,
                updated_at: saved.updated_at,
            });

            if (latestSchemaRef.current === snapshot) {
                setDirty(false);
            }

            setSaveErrorTitle('Gagal menyimpan draft');

            if (notify) {
                toast.success('Draft tersimpan.');
            }

            return true;
        } catch (error) {
            const fieldErrors = error instanceof ApiError ? error.errors : {};
            const list = [
                ...(fieldErrors.schema ?? []),
                ...(fieldErrors.version_id ?? []),
            ];

            if (list.length === 0) {
                list.push(...flattenApiErrors(error));
            }

            setSaveErrorTitle(
                error instanceof ApiError && error.status === 403
                    ? 'Tidak dapat menyimpan draft'
                    : 'Gagal menyimpan draft',
            );
            setSaveErrors(list);
            toast.error('Gagal menyimpan draft.');

            return false;
        } finally {
            setSaving(false);
        }
    };

    const navigateToPreview = (): void => {
        router.visit(`/admin/forms/${form.slug}/preview`);
    };

    const handlePreviewClick = (): void => {
        if (saving || publishing) {
            return;
        }

        if (dirty) {
            setPreviewDialogOpen(true);

            return;
        }

        navigateToPreview();
    };

    const handleCategoryChange = async (categoryId: number): Promise<void> => {
        if (
            disabled ||
            categorySaving ||
            publishing ||
            saving ||
            form.category.id === categoryId
        ) {
            return;
        }

        setCategorySaving(true);

        try {
            const response = await apiJson<UpdateFormCategoryResponse>(
                `/admin/forms/${form.slug}/category`,
                'PUT',
                { category_id: categoryId },
            );

            setForm((previous) => ({
                ...previous,
                category: response.data.form.category,
            }));
            toast.success('Kategori form diperbarui.');
        } catch (error) {
            toast.error(
                error instanceof ApiError
                    ? error.message
                    : 'Gagal mengubah kategori form.',
            );
        } finally {
            setCategorySaving(false);
        }
    };

    const handleSaveAndPreview = async (): Promise<void> => {
        const ok = await handleSave();

        if (ok) {
            setPreviewDialogOpen(false);
            navigateToPreview();
        }
    };

    const handlePublish = async (): Promise<void> => {
        if (disabled || publishing) {
            return;
        }

        setPublishing(true);
        setPublishErrors([]);

        try {
            // Publish = simpan perubahan builder saat ini lalu publikasikan.
            if (dirty) {
                const saved = await handleSave(false);

                if (!saved) {
                    setPublishOpen(false);

                    return;
                }
            }

            const previousRevision = form.published_revision_no;
            const response = await apiJson<PublishFormResponse>(
                `/admin/forms/${form.slug}/publish`,
                'POST',
                { version_id: version.id },
            );
            const data = response.data;
            const newRevision =
                data.form.published_revision_no ??
                data.published_version.revision_no;

            setForm((previous) => ({
                ...previous,
                name: data.form.name || previous.name,
                status: data.form.status,
                current_version_id: data.form.current_version_id,
                published_version_no: data.form.published_version_no,
                published_revision_no: newRevision,
            }));
            setVersion({
                id: data.working_draft.id,
                version_no: data.working_draft.version_no,
                status: 'draft',
                updated_at: new Date().toISOString(),
            });
            setDirty(false);
            setPublishOpen(false);
            setSaveErrors([]);

            if (previousRevision === null) {
                toast.success(
                    `Form berhasil dipublikasikan (v${newRevision}).`,
                );
            } else if (newRevision > previousRevision) {
                toast.success(
                    `Form berhasil dipublikasikan sebagai revisi v${newRevision}.`,
                );
            } else {
                toast.success(
                    `Perubahan dipublikasikan; nomor revisi tetap v${newRevision}.`,
                );
            }
        } catch (error) {
            const fieldErrors = error instanceof ApiError ? error.errors : {};
            const list = [
                ...(fieldErrors.schema ?? []),
                ...(fieldErrors.version_id ?? []),
            ];

            if (list.length === 0) {
                list.push(...flattenApiErrors(error));
            }

            setPublishErrors(list);
            toast.error('Publish gagal. Periksa daftar masalah.');
        } finally {
            setPublishing(false);
        }
    };

    const handleDragStart = (event: DragStartEvent): void => {
        if (disabled) {
            return;
        }

        const data = event.active.data.current;

        if (data?.source === 'palette' && data.item) {
            setActiveDrag({
                kind: 'palette',
                item: data.item as PaletteItem,
            });

            return;
        }

        if (data?.type === 'field') {
            setActiveDrag({
                kind: 'field',
                fieldId: String(data.fieldId),
            });

            return;
        }

        if (data?.type === 'section') {
            setActiveDrag({
                kind: 'section',
                sectionId: String(data.sectionId),
            });
        }
    };

    const handleDragOver = (event: DragOverEvent): void => {
        if (disabled || !activeDrag || activeDrag.kind !== 'field') {
            return;
        }

        const overId = event.over?.id;

        if (overId === undefined || String(overId) === activeDrag.fieldId) {
            return;
        }

        const current = latestSchemaRef.current;
        const location = findFieldLocation(current, activeDrag.fieldId);
        const target = resolveDropTarget(overId, current);

        if (!location || !target) {
            return;
        }

        if (target.sectionId === location.section.id) {
            return;
        }

        commitSchema(
            moveFieldToSection(
                current,
                activeDrag.fieldId,
                target.sectionId,
                target.index,
            ),
        );
    };

    const handleDragEnd = (event: DragEndEvent): void => {
        const drag = activeDrag;
        setActiveDrag(null);

        if (!drag || disabled) {
            return;
        }

        const current = latestSchemaRef.current;
        const overId = event.over?.id;

        if (drag.kind === 'palette') {
            if (overId === undefined) {
                return;
            }

            const target = resolveDropTarget(overId, current);

            if (!target) {
                return;
            }

            handleAddPaletteItem(drag.item, target.sectionId, target.index);

            return;
        }

        if (drag.kind === 'section') {
            const overSectionId = resolveOverSectionId(overId, current);

            if (!overSectionId) {
                return;
            }

            const oldIndex = current.sections.findIndex(
                (section) => section.id === drag.sectionId,
            );
            const newIndex = current.sections.findIndex(
                (section) => section.id === overSectionId,
            );

            if (oldIndex < 0 || newIndex < 0 || oldIndex === newIndex) {
                return;
            }

            commitSchema({
                ...current,
                sections: arrayMove(current.sections, oldIndex, newIndex),
            });

            return;
        }

        if (overId === undefined) {
            return;
        }

        const rawOver = String(overId);
        const location = findFieldLocation(current, drag.fieldId);
        const target = resolveDropTarget(overId, current);

        if (!location || !target) {
            return;
        }

        if (target.sectionId !== location.section.id) {
            commitSchema(
                moveFieldToSection(
                    current,
                    drag.fieldId,
                    target.sectionId,
                    target.index,
                ),
            );
            setActiveSectionId(target.sectionId);

            return;
        }

        if (
            rawOver.startsWith('section-drop:') ||
            rawOver === location.section.id
        ) {
            commitSchema(
                moveFieldToSection(
                    current,
                    drag.fieldId,
                    location.section.id,
                    location.section.fields.length,
                ),
            );

            return;
        }

        const overFieldIndex = location.section.fields.findIndex(
            (field) => field.id === rawOver,
        );

        if (overFieldIndex < 0 || overFieldIndex === location.fieldIndex) {
            return;
        }

        const fields = arrayMove(
            location.section.fields,
            location.fieldIndex,
            overFieldIndex,
        );

        commitSchema({
            ...current,
            sections: current.sections.map((section) =>
                section.id === location.section.id
                    ? { ...section, fields }
                    : section,
            ),
        });
    };

    const dependentFieldCount = useMemo(() => {
        if (!pendingDeleteField) {
            return 0;
        }

        const targetId = pendingDeleteField.id;
        let count = 0;

        for (const section of schema.sections) {
            for (const field of section.fields) {
                if (field.id === targetId || !isAnswerableField(field)) {
                    continue;
                }

                const referencesLogic = (
                    field.visibleWhen?.conditions ?? []
                ).some((condition) => condition.fieldId === targetId);
                const referencesRegion =
                    field.type === 'region_select' &&
                    field.dependsOn === targetId;

                if (referencesLogic || referencesRegion) {
                    count += 1;
                }
            }
        }

        return count;
    }, [pendingDeleteField, schema]);

    const dependentSectionRefCount = useMemo(() => {
        if (!pendingDeleteSection) {
            return 0;
        }

        const removedIds = new Set(
            pendingDeleteSection.fields.map((field) => field.id),
        );
        let count = 0;

        for (const section of schema.sections) {
            if (section.id === pendingDeleteSection.id) {
                continue;
            }

            for (const field of section.fields) {
                if (!isAnswerableField(field)) {
                    continue;
                }

                const referencesLogic = (
                    field.visibleWhen?.conditions ?? []
                ).some((condition) => removedIds.has(condition.fieldId));
                const referencesRegion =
                    field.type === 'region_select' &&
                    typeof field.dependsOn === 'string' &&
                    removedIds.has(field.dependsOn);

                if (referencesLogic || referencesRegion) {
                    count += 1;
                }
            }
        }

        return count;
    }, [pendingDeleteSection, schema]);

    const previewDragLabel = (() => {
        if (!activeDrag) {
            return null;
        }

        if (activeDrag.kind === 'palette') {
            return activeDrag.item.label;
        }

        if (activeDrag.kind === 'section') {
            const section = findSection(schema, activeDrag.sectionId);

            return section ? section.title || 'Section tanpa judul' : 'Section';
        }

        const field = findField(schema, activeDrag.fieldId);

        return field ? fieldDisplayLabel(field) : 'Field';
    })();

    return (
        <>
            <Head title={`Builder — ${form.name}`} />

            <div className="flex h-[calc(100dvh-4rem)] min-h-[600px] flex-col bg-background">
                <header className="flex flex-wrap items-center gap-2 border-b border-border bg-card px-3 py-2">
                    <Button asChild variant="ghost" size="sm">
                        <Link href="/admin/forms">
                            <ArrowLeft aria-hidden="true" />
                            Kembali
                        </Link>
                    </Button>

                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="truncate text-base font-semibold text-foreground">
                                {form.name}
                            </h1>
                            <Badge variant="outline">Draft</Badge>
                            <label
                                htmlFor="builder-form-category"
                                className="sr-only"
                            >
                                Kategori form
                            </label>
                            <select
                                id="builder-form-category"
                                value={form.category.id}
                                onChange={(event) =>
                                    void handleCategoryChange(
                                        Number(event.target.value),
                                    )
                                }
                                disabled={
                                    disabled ||
                                    categorySaving ||
                                    publishing ||
                                    saving
                                }
                                title="Kategori form (tidak mengubah nomor revisi)"
                                className="h-7 rounded-md border border-input bg-card px-2 text-xs font-medium text-foreground shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                {!categories.some(
                                    (category) =>
                                        category.id === form.category.id,
                                ) && (
                                    <option value={form.category.id}>
                                        {form.category.name}
                                    </option>
                                )}
                                {categories.map((category) => (
                                    <option
                                        key={category.id}
                                        value={category.id}
                                        disabled={
                                            !category.is_active &&
                                            category.id !== form.category.id
                                        }
                                    >
                                        {category.name}
                                        {!category.is_active
                                            ? ' (nonaktif)'
                                            : ''}
                                    </option>
                                ))}
                            </select>
                            <FormStatusBadge status={form.status} />
                            <span aria-live="polite">
                                {dirty ? (
                                    <Badge variant="warning">
                                        Belum disimpan
                                    </Badge>
                                ) : (
                                    <Badge variant="success">
                                        <Check aria-hidden="true" />
                                        Tersimpan
                                    </Badge>
                                )}
                            </span>
                        </div>
                        <p className="text-[11px] text-muted-foreground">
                            Terakhir disimpan{' '}
                            {formatDateTime(version.updated_at)}
                            {form.published_revision_no !== null
                                ? ` · Published v${form.published_revision_no}`
                                : ''}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {canViewHistory && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={openHistory}
                                title="Lihat riwayat aktivitas form"
                            >
                                <History aria-hidden="true" />
                                Riwayat
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            onClick={() => void handleSave()}
                            disabled={saving || disabled}
                            title={
                                archived
                                    ? 'Form diarsipkan (read-only)'
                                    : 'Simpan draft ke server'
                            }
                        >
                            {saving ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Save aria-hidden="true" />
                            )}
                            {saving ? 'Menyimpan…' : 'Simpan Draft'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={handlePreviewClick}
                            disabled={saving || publishing}
                            title="Buka halaman preview draft tersimpan"
                        >
                            <Eye aria-hidden="true" />
                            Preview
                        </Button>
                        {canPublishForms && (
                            <Button
                                type="button"
                                size="sm"
                                onClick={() => {
                                    setPublishErrors([]);
                                    setPublishOpen(true);
                                }}
                                disabled={saving || publishing || disabled}
                                title={
                                    archived
                                        ? 'Form diarsipkan (read-only)'
                                        : 'Simpan perubahan lalu publikasikan form'
                                }
                            >
                                {publishing ? (
                                    <Loader2
                                        className="animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <Send aria-hidden="true" />
                                )}
                                Publish
                            </Button>
                        )}
                    </div>
                </header>

                {archived && (
                    <div className="border-b border-border bg-card px-3 py-2">
                        <Alert className="border-brand-accent/50 bg-brand-accent/10">
                            <Archive aria-hidden="true" />
                            <AlertTitle>Form diarsipkan (read-only)</AlertTitle>
                            <AlertDescription>
                                Form ini telah diarsipkan. Semua perubahan,
                                unggah aset, simpan draft, dan publish
                                dinonaktifkan.
                            </AlertDescription>
                        </Alert>
                    </div>
                )}

                {!isDesktop && (
                    <div className="flex flex-wrap items-center gap-2 border-b border-border bg-card px-3 py-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setPaletteOpen(true)}
                        >
                            <PanelLeft aria-hidden="true" />
                            Komponen Field
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setInspectorOpen(true)}
                        >
                            <PanelRight aria-hidden="true" />
                            Inspector
                        </Button>
                        <span className="text-xs text-muted-foreground">
                            Panel samping dibuka sebagai drawer.
                        </span>
                    </div>
                )}

                <div className="flex items-center gap-1.5 border-b border-border bg-muted/50 px-3 py-1.5 text-[11px] text-muted-foreground md:hidden">
                    <Info className="size-3.5 shrink-0" aria-hidden="true" />
                    Builder lebih nyaman digunakan di desktop; di layar kecil
                    gunakan tombol Komponen Field dan Inspector.
                </div>

                {saveErrors.length > 0 && (
                    <div className="border-b border-border bg-card px-3 py-2">
                        <Alert variant="destructive" className="pr-10">
                            <AlertCircle aria-hidden="true" />
                            <AlertTitle>{saveErrorTitle}</AlertTitle>
                            <AlertDescription>
                                <ul className="list-disc space-y-1 pl-4 text-xs">
                                    {saveErrors.map((message, index) => (
                                        <li key={`${index}-${message}`}>
                                            {message}
                                        </li>
                                    ))}
                                </ul>
                            </AlertDescription>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="absolute top-1.5 right-1.5 size-7 text-destructive"
                                aria-label="Tutup pesan kesalahan simpan"
                                onClick={() => setSaveErrors([])}
                            >
                                <X aria-hidden="true" />
                            </Button>
                        </Alert>
                    </div>
                )}

                <DndContext
                    sensors={sensors}
                    collisionDetection={closestCorners}
                    onDragStart={handleDragStart}
                    onDragOver={handleDragOver}
                    onDragEnd={handleDragEnd}
                    onDragCancel={() => setActiveDrag(null)}
                >
                    <div className="flex min-h-0 flex-1 flex-col">
                        {isDesktop ? (
                            <div className="grid min-h-0 flex-1 grid-cols-[260px_minmax(0,1fr)_340px]">
                                <aside className="min-h-0 border-r border-border bg-card">
                                    <PalettePanel
                                        disabled={disabled}
                                        onAdd={handleAddPaletteItem}
                                    />
                                </aside>
                                <main className="flex min-h-0 min-w-0 flex-col">
                                    <CanvasPanel
                                        schema={schema}
                                        selectedFieldId={
                                            selection?.kind === 'field'
                                                ? selection.id
                                                : null
                                        }
                                        selectedSectionId={
                                            selection?.kind === 'section'
                                                ? selection.id
                                                : null
                                        }
                                        activeSectionId={
                                            resolvedActiveSectionId
                                        }
                                        disabled={disabled}
                                        issues={issues}
                                        onSelectField={handleSelectField}
                                        onSelectSection={handleSelectSection}
                                        onAddSection={handleAddSection}
                                        onRequestAddField={
                                            handleRequestAddField
                                        }
                                        onDuplicateField={handleDuplicateField}
                                        onRequestDeleteField={(field) =>
                                            setPendingDeleteField(field)
                                        }
                                        onMoveFieldByOffset={
                                            handleMoveFieldByOffset
                                        }
                                        onMoveFieldToSection={
                                            handleMoveFieldToSection
                                        }
                                        onMoveSectionByOffset={
                                            handleMoveSectionByOffset
                                        }
                                        onRequestDeleteSection={(sectionId) => {
                                            const section = findSection(
                                                latestSchemaRef.current,
                                                sectionId,
                                            );

                                            if (section) {
                                                setPendingDeleteSection(
                                                    section,
                                                );
                                            }
                                        }}
                                    />
                                </main>
                                <aside className="min-h-0 border-l border-border bg-card">
                                    <InspectorPanel
                                        tab={inspectorTab}
                                        onTabChange={setInspectorTab}
                                        schema={schema}
                                        selectedField={selectedField}
                                        selectedSection={selectedSection}
                                        activeSectionId={
                                            resolvedActiveSectionId
                                        }
                                        disabled={disabled}
                                        issues={issues}
                                        assets={assets}
                                        onUploadAsset={uploadAsset}
                                        onChangeField={handleChangeField}
                                        onChangeSection={handleChangeSection}
                                        onChangeSchema={handleChangeSchema}
                                        onSetActiveSection={(sectionId) =>
                                            setActiveSectionId(sectionId)
                                        }
                                        onRequestDeleteSection={() => {
                                            if (selectedSection) {
                                                setPendingDeleteSection(
                                                    selectedSection,
                                                );
                                            }
                                        }}
                                    />
                                </aside>
                            </div>
                        ) : (
                            <>
                                <div className="flex min-h-0 flex-1 flex-col">
                                    <CanvasPanel
                                        schema={schema}
                                        selectedFieldId={
                                            selection?.kind === 'field'
                                                ? selection.id
                                                : null
                                        }
                                        selectedSectionId={
                                            selection?.kind === 'section'
                                                ? selection.id
                                                : null
                                        }
                                        activeSectionId={
                                            resolvedActiveSectionId
                                        }
                                        disabled={disabled}
                                        issues={issues}
                                        onSelectField={handleSelectField}
                                        onSelectSection={handleSelectSection}
                                        onAddSection={handleAddSection}
                                        onRequestAddField={
                                            handleRequestAddField
                                        }
                                        onDuplicateField={handleDuplicateField}
                                        onRequestDeleteField={(field) =>
                                            setPendingDeleteField(field)
                                        }
                                        onMoveFieldByOffset={
                                            handleMoveFieldByOffset
                                        }
                                        onMoveFieldToSection={
                                            handleMoveFieldToSection
                                        }
                                        onMoveSectionByOffset={
                                            handleMoveSectionByOffset
                                        }
                                        onRequestDeleteSection={(sectionId) => {
                                            const section = findSection(
                                                latestSchemaRef.current,
                                                sectionId,
                                            );

                                            if (section) {
                                                setPendingDeleteSection(
                                                    section,
                                                );
                                            }
                                        }}
                                    />
                                </div>

                                <Sheet
                                    open={paletteOpen}
                                    onOpenChange={setPaletteOpen}
                                >
                                    <SheetContent
                                        side="left"
                                        className="w-[310px] p-0 sm:max-w-[330px]"
                                    >
                                        <SheetHeader className="sr-only">
                                            <SheetTitle>
                                                Komponen Field
                                            </SheetTitle>
                                            <SheetDescription>
                                                Pilih field untuk ditambahkan ke
                                                section aktif.
                                            </SheetDescription>
                                        </SheetHeader>
                                        <PalettePanel
                                            disabled={disabled}
                                            onAdd={handleAddPaletteItem}
                                        />
                                    </SheetContent>
                                </Sheet>

                                <Sheet
                                    open={inspectorOpen}
                                    onOpenChange={setInspectorOpen}
                                >
                                    <SheetContent
                                        side="right"
                                        className="w-[360px] max-w-[94vw] p-0"
                                    >
                                        <SheetHeader className="sr-only">
                                            <SheetTitle>Inspector</SheetTitle>
                                            <SheetDescription>
                                                Atur properti field, section,
                                                dan pengaturan form.
                                            </SheetDescription>
                                        </SheetHeader>
                                        <InspectorPanel
                                            tab={inspectorTab}
                                            onTabChange={setInspectorTab}
                                            schema={schema}
                                            selectedField={selectedField}
                                            selectedSection={selectedSection}
                                            activeSectionId={
                                                resolvedActiveSectionId
                                            }
                                            disabled={disabled}
                                            issues={issues}
                                            assets={assets}
                                            onUploadAsset={uploadAsset}
                                            onChangeField={handleChangeField}
                                            onChangeSection={
                                                handleChangeSection
                                            }
                                            onChangeSchema={handleChangeSchema}
                                            onSetActiveSection={(sectionId) =>
                                                setActiveSectionId(sectionId)
                                            }
                                            onRequestDeleteSection={() => {
                                                if (selectedSection) {
                                                    setPendingDeleteSection(
                                                        selectedSection,
                                                    );
                                                }
                                            }}
                                        />
                                    </SheetContent>
                                </Sheet>
                            </>
                        )}
                    </div>

                    <DragOverlay dropAnimation={null}>
                        {activeDrag && previewDragLabel ? (
                            <div className="flex items-center gap-2 rounded-lg border border-primary bg-card px-3 py-2 text-sm font-medium text-foreground shadow-lg">
                                <GripVertical
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span>{previewDragLabel}</span>
                            </div>
                        ) : null}
                    </DragOverlay>
                </DndContext>
            </div>

            <Sheet open={historyOpen} onOpenChange={setHistoryOpen}>
                <SheetContent
                    side="right"
                    className="w-full overflow-y-auto p-0 sm:max-w-md"
                >
                    <SheetHeader className="border-b border-border">
                        <SheetTitle className="flex items-center gap-2">
                            <History
                                className="size-4 text-primary"
                                aria-hidden="true"
                            />
                            Riwayat Aktivitas Form
                        </SheetTitle>
                        <SheetDescription>
                            Catatan internal siapa yang membuat dan mengubah
                            form ini.
                        </SheetDescription>
                    </SheetHeader>
                    <div className="p-4">
                        <ActivityHistoryList
                            items={historyItems}
                            emptyMessage="Belum ada riwayat aktivitas untuk form ini."
                        />
                    </div>
                </SheetContent>
            </Sheet>

            <ConfirmDialog
                open={publishOpen}
                onOpenChange={(open) => {
                    if (!publishing) {
                        setPublishOpen(open);
                    }
                }}
                title="Simpan & publish form?"
                description="Perubahan builder saat ini disimpan terlebih dahulu, lalu langsung dipublikasikan. Setelah dipublikasikan, form tersedia untuk CS di halaman Form."
                confirmLabel="Simpan & Publish"
                processing={publishing}
                onConfirm={() => {
                    void handlePublish();
                }}
            >
                {publishErrors.length > 0 && (
                    <IssuesAlert title="Publish gagal" issues={publishErrors} />
                )}
            </ConfirmDialog>

            <ConfirmDialog
                open={previewDialogOpen}
                onOpenChange={(open) => {
                    if (!saving) {
                        setPreviewDialogOpen(open);
                    }
                }}
                title="Simpan perubahan sebelum preview?"
                description="Preview memakai draft yang tersimpan di server. Perubahan yang belum disimpan belum tampil di preview."
                confirmLabel="Simpan & Preview"
                processing={saving}
                onConfirm={() => {
                    void handleSaveAndPreview();
                }}
            >
                {saveErrors.length > 0 && (
                    <IssuesAlert title={saveErrorTitle} issues={saveErrors} />
                )}
            </ConfirmDialog>

            <ConfirmDialog
                open={pendingDeleteField !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingDeleteField(null);
                    }
                }}
                title="Hapus field?"
                description={
                    pendingDeleteField
                        ? `Field "${fieldDisplayLabel(pendingDeleteField)}" akan dihapus dari canvas.`
                        : undefined
                }
                confirmLabel="Hapus field"
                destructive
                onConfirm={handleConfirmDeleteField}
            >
                {dependentFieldCount > 0 && (
                    <Alert variant="destructive">
                        <AlertCircle aria-hidden="true" />
                        <AlertTitle>
                            {dependentFieldCount} field lain merujuk field ini
                        </AlertTitle>
                        <AlertDescription>
                            Referensi logika tampil (visibleWhen) akan
                            dibersihkan otomatis. Field anak wilayah akan
                            diarahkan ke field induk lain yang sesuai di
                            atasnya, atau dikosongkan bila tidak ada.
                        </AlertDescription>
                    </Alert>
                )}
            </ConfirmDialog>

            <ConfirmDialog
                open={pendingDeleteSection !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingDeleteSection(null);
                    }
                }}
                title="Hapus section?"
                description={
                    pendingDeleteSection
                        ? `Section "${pendingDeleteSection.title || 'tanpa judul'}" beserta ${pendingDeleteSection.fields.length} field di dalamnya akan dihapus.`
                        : undefined
                }
                confirmLabel="Hapus section"
                destructive
                onConfirm={handleConfirmDeleteSection}
            >
                {dependentSectionRefCount > 0 && (
                    <Alert variant="destructive">
                        <AlertCircle aria-hidden="true" />
                        <AlertTitle>
                            {dependentSectionRefCount} field lain merujuk field
                            di section ini
                        </AlertTitle>
                        <AlertDescription>
                            Referensi logika tampil (visibleWhen) atau field
                            induk wilayah yang menggantung akan dibersihkan
                            otomatis.
                        </AlertDescription>
                    </Alert>
                )}
            </ConfirmDialog>
        </>
    );
}

AdminFormBuilder.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
        {
            title: 'Builder',
            href: '/admin/forms',
        },
    ],
};
