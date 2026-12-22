import { Head, router, usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Info, Loader2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Input } from '@/components/ui/input';
import { computeVisibility } from '@/lib/conditional-logic';
import {
    answerableFieldList,
    answersFromDraft,
    buildFinalAnswers,
    createUuidV4,
    draftPayloadFromAnswers,
    fieldErrorsToErrorMap,
    serializeAnswers,
    validateAnswers,
} from '@/lib/form-answers';
import { formatDateTime } from '@/lib/format';
import { ApiError, apiJson, getCookie } from '@/lib/http';
import { isAnswerableField, settingsFromSchema } from '@/lib/schema-utils';
import type { AnswerValue, Answers, FileMeta, FormFillProps } from '@/types';

type ScrollRequest = {
    id: number;
    fieldIds: string[];
    hasMetadata: boolean;
    hasGeneral: boolean;
};

function normalizeInertiaErrors(
    raw: Record<string, unknown> | null | undefined,
): Record<string, string[]> {
    const map: Record<string, string[]> = {};

    if (!raw || typeof raw !== 'object') {
        return map;
    }

    for (const [key, value] of Object.entries(raw)) {
        if (Array.isArray(value)) {
            const messages = value.filter(
                (item): item is string =>
                    typeof item === 'string' && item.trim() !== '',
            );

            if (messages.length > 0) {
                map[key] = messages;
            }
        } else if (typeof value === 'string' && value.trim() !== '') {
            map[key] = [value];
        }
    }

    return map;
}

function friendlyStatusMessage(status: number): string {
    if (status === 401) {
        return 'Sesi Anda telah berakhir. Silakan masuk kembali.';
    }

    if (status === 403) {
        return 'Anda tidak memiliki akses untuk tindakan ini.';
    }

    if (status === 404) {
        return 'Form atau data yang diminta tidak ditemukan.';
    }

    if (status === 419) {
        return 'Sesi halaman telah kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    }

    if (status >= 500) {
        return 'Terjadi kesalahan pada server. Silakan coba lagi.';
    }

    return 'Permintaan tidak dapat diproses. Silakan coba lagi.';
}

type DraftSaveResponse = {
    data: {
        draft: {
            answers: Record<string, unknown>;
            updated_at: string;
        };
    };
};

type LocalDraftBackup = {
    versionId: number;
    answers: Record<string, unknown>;
    savedAt: number;
    files: Record<string, FileMeta>;
    respondentName: string;
    respondentContact: string;
};

type SaveErrorState = {
    message: string;
    retryable: boolean;
};

const DRAFT_DEBOUNCE_MS = 1200;
const DRAFT_RETRY_MS = 3000;

function draftBackupStorageKey(
    userId: number | string,
    formId: number,
): string {
    return `form-builder-almira:fill-draft:${userId}:${formId}`;
}

function submitKeyStorage(userId: number | string, formId: number): string {
    return `form-builder-almira:fill-submit:${userId}:${formId}`;
}

function guestTokenStorageKey(formId: number): string {
    return `form-builder-almira:fill-guest-token:${formId}`;
}

function readOrCreateGuestToken(formId: number): string {
    if (typeof window !== 'undefined') {
        try {
            const key = guestTokenStorageKey(formId);
            const existing = window.localStorage.getItem(key);

            if (
                existing !== null &&
                /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(
                    existing,
                )
            ) {
                return existing;
            }

            const created = createUuidV4();
            window.localStorage.setItem(key, created);

            return created;
        } catch {
            // localStorage tidak tersedia: token per halaman.
        }
    }

    return createUuidV4();
}

function asRecord(value: unknown): Record<string, unknown> | null {
    return value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : null;
}

function readDraftBackup(key: string): LocalDraftBackup | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const raw = window.localStorage.getItem(key);

        if (!raw) {
            return null;
        }

        const parsed = asRecord(JSON.parse(raw) as unknown);

        if (!parsed) {
            return null;
        }

        const { versionId, savedAt } = parsed;
        const answers = asRecord(parsed.answers);

        if (
            typeof versionId !== 'number' ||
            !Number.isFinite(versionId) ||
            typeof savedAt !== 'number' ||
            !Number.isFinite(savedAt) ||
            !answers
        ) {
            return null;
        }

        const files: Record<string, FileMeta> = {};
        const rawFiles = asRecord(parsed.files);

        if (rawFiles) {
            for (const [fileId, rawMeta] of Object.entries(rawFiles)) {
                const meta = asRecord(rawMeta);

                if (
                    meta &&
                    typeof meta.id === 'number' &&
                    typeof meta.original_name === 'string' &&
                    typeof meta.mime_type === 'string' &&
                    typeof meta.size_bytes === 'number' &&
                    typeof meta.preview_url === 'string' &&
                    typeof meta.download_url === 'string'
                ) {
                    files[fileId] = {
                        id: meta.id,
                        original_name: meta.original_name,
                        mime_type: meta.mime_type,
                        size_bytes: meta.size_bytes,
                        preview_url: meta.preview_url,
                        download_url: meta.download_url,
                    };
                }
            }
        }

        return {
            versionId,
            answers,
            savedAt,
            files,
            respondentName:
                typeof parsed.respondentName === 'string'
                    ? parsed.respondentName
                    : '',
            respondentContact:
                typeof parsed.respondentContact === 'string'
                    ? parsed.respondentContact
                    : '',
        };
    } catch {
        return null;
    }
}

function writeDraftBackup(key: string, backup: LocalDraftBackup): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(key, JSON.stringify(backup));
    } catch {
        // Penyimpanan browser tidak tersedia/penuh; autosave server tetap berjalan.
    }
}

function removeDraftBackup(key: string): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.removeItem(key);
    } catch {
        // ignore
    }
}

function readOrCreateIdempotencyKey(key: string): string {
    if (typeof window !== 'undefined') {
        try {
            const existing = window.sessionStorage.getItem(key);

            if (existing !== null && existing.trim() !== '') {
                return existing;
            }

            const created = createUuidV4();
            window.sessionStorage.setItem(key, created);

            return created;
        } catch {
            // sessionStorage tidak tersedia: pakai key per halaman.
        }
    }

    return createUuidV4();
}

function clearIdempotencyKey(key: string): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.sessionStorage.removeItem(key);
    } catch {
        // ignore
    }
}

function timestampMs(value: string | null | undefined): number {
    if (!value) {
        return 0;
    }

    const ms = Date.parse(value);

    return Number.isFinite(ms) ? ms : 0;
}

function visibleFieldOrder(
    schema: FormFillProps['version']['schema'],
    answers: Answers,
): string[] {
    const visibility = computeVisibility(schema, answers);
    const ids: string[] = [];

    for (const section of schema.sections ?? []) {
        for (const field of section.fields ?? []) {
            if (isAnswerableField(field) && visibility[field.id] !== false) {
                ids.push(field.id);
            }
        }
    }

    return ids;
}

export default function FormFill({
    form,
    version,
    draft,
    files,
    upgradeNotice,
    submitted,
}: FormFillProps) {
    const schema = version.schema;
    const settings = useMemo(() => settingsFromSchema(schema), [schema]);
    const page = usePage();
    const authUser = page.props.auth?.user ?? null;
    const isGuest = authUser === null;
    const authUserId = authUser?.id ?? 'guest';
    const guestToken = useMemo(
        () => (isGuest ? readOrCreateGuestToken(form.id) : null),
        [isGuest, form.id],
    );
    const draftStorageKey = useMemo(
        () => draftBackupStorageKey(authUserId, form.id),
        [authUserId, form.id],
    );
    const submitStorageKey = useMemo(
        () => submitKeyStorage(authUserId, form.id),
        [authUserId, form.id],
    );

    const initialBackupRef = useRef<LocalDraftBackup | null | undefined>(
        undefined,
    );

    if (initialBackupRef.current === undefined) {
        initialBackupRef.current = readDraftBackup(draftStorageKey);
    }

    const [respondentName, setRespondentName] = useState<string>(() => {
        const backup = initialBackupRef.current;

        if (
            backup !== null &&
            backup !== undefined &&
            backup.versionId === version.id &&
            backup.respondentName.trim() !== ''
        ) {
            return backup.respondentName;
        }

        return authUser?.name ?? '';
    });
    const [respondentContact, setRespondentContact] = useState<string>(() => {
        const backup = initialBackupRef.current;

        return backup !== null &&
            backup !== undefined &&
            backup.versionId === version.id
            ? backup.respondentContact
            : '';
    });
    const [honeypot, setHoneypot] = useState('');

    const [answers, setAnswers] = useState<Answers>(() => {
        const backup = initialBackupRef.current;

        if (
            backup !== null &&
            backup !== undefined &&
            backup.versionId === version.id &&
            backup.savedAt > timestampMs(draft?.updated_at)
        ) {
            return answersFromDraft(schema, backup.answers);
        }

        return answersFromDraft(schema, draft?.answers ?? null);
    });
    const [savedSnapshot, setSavedSnapshot] = useState<string>(() =>
        serializeAnswers(answersFromDraft(schema, draft?.answers ?? null)),
    );
    const [savedAt, setSavedAt] = useState<string | null>(
        draft?.updated_at ?? null,
    );
    const [fileMeta, setFileMeta] = useState<Record<string, FileMeta>>(() => {
        const backup = initialBackupRef.current;
        const backupFiles =
            backup !== null &&
            backup !== undefined &&
            backup.versionId === version.id
                ? backup.files
                : {};

        return { ...backupFiles, ...files };
    });
    const [errors, setErrors] = useState<Record<string, string[]>>({});
    const [scrollRequest, setScrollRequest] = useState<ScrollRequest | null>(
        null,
    );
    const [savingDraft, setSavingDraft] = useState(false);
    const [saveError, setSaveError] = useState<SaveErrorState | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [idempotencyKey] = useState<string>(() =>
        readOrCreateIdempotencyKey(submitStorageKey),
    );

    const answersRef = useRef(answers);
    const fileMetaRef = useRef(fileMeta);
    const respondentNameRef = useRef(respondentName);
    const respondentContactRef = useRef(respondentContact);
    const savedSnapshotRef = useRef(savedSnapshot);
    const dirtyRef = useRef(false);
    const alertRef = useRef<HTMLDivElement | null>(null);
    const metadataRef = useRef<HTMLElement | null>(null);
    const savingDraftRef = useRef(false);
    const savePromiseRef = useRef<Promise<boolean> | null>(null);
    const submittingRef = useRef(false);
    const submittedRef = useRef(submitted);
    const scrollIdRef = useRef(0);

    const currentSnapshot = useMemo(
        () => serializeAnswers(draftPayloadFromAnswers(schema, answers)),
        [answers, schema],
    );
    const dirty = currentSnapshot !== savedSnapshot;

    useEffect(() => {
        answersRef.current = answers;
        fileMetaRef.current = fileMeta;
        respondentNameRef.current = respondentName;
        respondentContactRef.current = respondentContact;
        savedSnapshotRef.current = savedSnapshot;
        dirtyRef.current = dirty;
    }, [
        answers,
        fileMeta,
        respondentName,
        respondentContact,
        savedSnapshot,
        dirty,
    ]);

    const fieldIdsInSchema = useMemo(
        () => new Set(answerableFieldList(schema).map((field) => field.id)),
        [schema],
    );

    const generalMessages = useMemo(() => {
        const messages: string[] = [];

        for (const [key, list] of Object.entries(errors)) {
            if (key === 'respondent_name' || key === 'respondent_contact') {
                continue;
            }

            if (key.startsWith('answers.')) {
                const fieldId = key.slice('answers.'.length);

                if (fieldIdsInSchema.has(fieldId)) {
                    // Error field ditampilkan di field terkait (field tersembunyi diabaikan).
                    continue;
                }
            }

            for (const message of list) {
                if (message.trim() !== '') {
                    messages.push(message);
                }
            }
        }

        return Array.from(new Set(messages));
    }, [errors, fieldIdsInSchema]);

    const hasVisibleFieldErrors = useMemo(() => {
        const visibility = computeVisibility(schema, answers);

        return answerableFieldList(schema).some(
            (field) =>
                visibility[field.id] !== false &&
                (errors[`answers.${field.id}`]?.length ?? 0) > 0,
        );
    }, [errors, schema, answers]);

    // Error field yang tersembunyi oleh conditional logic diabaikan/dibersihkan.
    useEffect(() => {
        const visibility = computeVisibility(schema, answers);

        setErrors((previous) => {
            let changed = false;
            const next = { ...previous };

            for (const key of Object.keys(next)) {
                if (!key.startsWith('answers.')) {
                    continue;
                }

                const fieldId = key.slice('answers.'.length);

                if (
                    fieldIdsInSchema.has(fieldId) &&
                    visibility[fieldId] === false
                ) {
                    delete next[key];
                    changed = true;
                }
            }

            return changed ? next : previous;
        });
    }, [answers, schema, fieldIdsInSchema]);

    const themeStyle = useMemo(
        () =>
            ({
                '--form-primary': settings.theme.primaryColor,
                '--form-button-text': settings.theme.buttonTextColor,
                '--form-bg': settings.theme.backgroundColor,
                '--form-surface': settings.theme.surfaceColor,
                '--form-text': settings.theme.textColor,
                '--form-footer-bg': settings.footer.backgroundColor,
            }) as CSSProperties,
        [settings],
    );

    const requestScroll = useCallback(
        (map: Record<string, string[]>, nextAnswers: Answers) => {
            scrollIdRef.current += 1;
            const order = visibleFieldOrder(schema, nextAnswers);
            const fieldIds = order.filter(
                (fieldId) => (map[`answers.${fieldId}`]?.length ?? 0) > 0,
            );
            const allIds = new Set(
                answerableFieldList(schema).map((field) => field.id),
            );
            const hasMetadata =
                (map.respondent_name?.length ?? 0) > 0 ||
                (map.respondent_contact?.length ?? 0) > 0;
            const hasGeneral = Object.entries(map).some(
                ([key, list]) =>
                    list.length > 0 &&
                    key !== 'respondent_name' &&
                    key !== 'respondent_contact' &&
                    (!key.startsWith('answers.') ||
                        !allIds.has(key.slice('answers.'.length))),
            );

            setScrollRequest({
                id: scrollIdRef.current,
                fieldIds,
                hasMetadata,
                hasGeneral,
            });
        },
        [schema],
    );

    useEffect(() => {
        if (!scrollRequest) {
            return;
        }

        const frame = window.requestAnimationFrame(() => {
            let target: HTMLElement | null = null;

            for (const fieldId of scrollRequest.fieldIds) {
                target = document.querySelector<HTMLElement>(
                    `[data-field-id="${fieldId}"]`,
                );

                if (target) {
                    break;
                }
            }

            if (!target && scrollRequest.hasMetadata) {
                target = metadataRef.current;
            }

            if (!target && scrollRequest.hasGeneral) {
                target = alertRef.current;
            }

            if (!target) {
                return;
            }

            const reduceMotion = window.matchMedia(
                '(prefers-reduced-motion: reduce)',
            ).matches;
            const root = target;

            root.scrollIntoView({
                behavior: reduceMotion ? 'auto' : 'smooth',
                block: 'center',
            });

            if (root === alertRef.current) {
                root.focus({ preventScroll: true });

                return;
            }

            const focusable = root.querySelector<HTMLElement>(
                'input:not([type="hidden"]):not([type="file"]):not([disabled]):not([aria-hidden="true"]), textarea:not([disabled]), select:not([disabled]), button:not([disabled]), [role="combobox"]:not([disabled])',
            );

            (focusable ?? root).focus({ preventScroll: true });
        });

        return () => window.cancelAnimationFrame(frame);
    }, [scrollRequest]);

    const persistDraft = useCallback(
        async (mode: 'auto' | 'manual'): Promise<boolean> => {
            if (
                savingDraftRef.current ||
                submittingRef.current ||
                submittedRef.current
            ) {
                return false;
            }

            const payload = draftPayloadFromAnswers(schema, answersRef.current);
            const snapshot = serializeAnswers(payload);

            setSaveError(null);
            writeDraftBackup(draftStorageKey, {
                versionId: version.id,
                answers: payload,
                savedAt: Date.now(),
                files: fileMetaRef.current,
                respondentName: respondentNameRef.current,
                respondentContact: respondentContactRef.current,
            });

            if (isGuest) {
                setSavedSnapshot(snapshot);
                setSavedAt(new Date().toISOString());

                if (mode === 'manual') {
                    toast.success('Draft tersimpan di perangkat ini.');
                }

                return true;
            }

            savingDraftRef.current = true;
            setSavingDraft(true);

            const task = (async (): Promise<boolean> => {
                try {
                    const response = await apiJson<DraftSaveResponse>(
                        `/forms/${form.slug}/draft`,
                        'PUT',
                        { answers: payload },
                    );
                    const updatedAt =
                        response?.data?.draft?.updated_at ??
                        new Date().toISOString();

                    setSavedSnapshot(snapshot);
                    setSavedAt(updatedAt);

                    const latestPayload = draftPayloadFromAnswers(
                        schema,
                        answersRef.current,
                    );

                    if (serializeAnswers(latestPayload) === snapshot) {
                        writeDraftBackup(draftStorageKey, {
                            versionId: version.id,
                            answers: payload,
                            savedAt: timestampMs(updatedAt) || Date.now(),
                            files: fileMetaRef.current,
                            respondentName: respondentNameRef.current,
                            respondentContact: respondentContactRef.current,
                        });
                    }

                    if (mode === 'manual') {
                        toast.success('Draft tersimpan.');
                    }

                    return true;
                } catch (caught: unknown) {
                    const message =
                        caught instanceof ApiError
                            ? caught.message
                            : 'Gagal menyimpan draft. Silakan coba lagi.';
                    const retryable =
                        !(caught instanceof ApiError) ||
                        caught.status === 0 ||
                        caught.status === 419 ||
                        caught.status >= 500;

                    setSaveError({ message, retryable });

                    if (
                        caught instanceof ApiError &&
                        Object.keys(caught.errors).length > 0
                    ) {
                        setErrors(caught.errors);
                    }

                    if (mode === 'manual') {
                        toast.error(message);
                    }

                    return false;
                } finally {
                    savingDraftRef.current = false;
                    savePromiseRef.current = null;
                    setSavingDraft(false);
                }
            })();

            savePromiseRef.current = task;

            return task;
        },
        [draftStorageKey, form.slug, isGuest, schema, version.id],
    );

    // Backup lokal: melindungi isian saat reload/back sebelum autosave selesai.
    useEffect(() => {
        if (submittedRef.current) {
            return;
        }

        writeDraftBackup(draftStorageKey, {
            versionId: version.id,
            answers: draftPayloadFromAnswers(schema, answers),
            savedAt: Date.now(),
            files: fileMeta,
            respondentName,
            respondentContact,
        });
    }, [
        answers,
        draftStorageKey,
        fileMeta,
        respondentContact,
        respondentName,
        schema,
        version.id,
    ]);

    // Autosave draft berdebounce; retry hanya untuk error yang bisa pulih.
    useEffect(() => {
        if (
            !dirty ||
            submittingRef.current ||
            submittedRef.current ||
            savingDraft
        ) {
            return;
        }

        if (saveError !== null && !saveError.retryable) {
            return;
        }

        const delay = saveError !== null ? DRAFT_RETRY_MS : DRAFT_DEBOUNCE_MS;
        const timer = window.setTimeout(() => {
            void persistDraft('auto');
        }, delay);

        return () => {
            window.clearTimeout(timer);
        };
    }, [
        currentSnapshot,
        dirty,
        persistDraft,
        saveError,
        savingDraft,
        submitting,
    ]);

    const flushDraftOnExit = useCallback((): void => {
        if (
            !dirtyRef.current ||
            submittingRef.current ||
            submittedRef.current ||
            typeof window === 'undefined'
        ) {
            return;
        }

        const payload = draftPayloadFromAnswers(schema, answersRef.current);

        writeDraftBackup(draftStorageKey, {
            versionId: version.id,
            answers: payload,
            savedAt: Date.now(),
            files: fileMetaRef.current,
            respondentName: respondentNameRef.current,
            respondentContact: respondentContactRef.current,
        });

        if (isGuest) {
            return;
        }

        try {
            const headers: Record<string, string> = {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            };
            const xsrf = getCookie('XSRF-TOKEN');

            if (xsrf) {
                headers['X-XSRF-TOKEN'] = xsrf;
            }

            void fetch(`/forms/${form.slug}/draft`, {
                method: 'PUT',
                headers,
                credentials: 'same-origin',
                keepalive: true,
                body: JSON.stringify({ answers: payload }),
            }).catch(() => {
                // Backup lokal sudah menyimpan jawaban terbaru.
            });
        } catch {
            // Backup lokal sudah menyimpan jawaban terbaru.
        }
    }, [draftStorageKey, form.slug, isGuest, schema, version.id]);

    // Simpan segera saat halaman ditinggalkan (reload, close, back, navigasi Inertia).
    useEffect(() => {
        const handlePageHide = (): void => {
            flushDraftOnExit();
        };
        const handleVisibility = (): void => {
            if (document.visibilityState === 'hidden') {
                flushDraftOnExit();
            }
        };

        window.addEventListener('pagehide', handlePageHide);
        document.addEventListener('visibilitychange', handleVisibility);

        return () => {
            window.removeEventListener('pagehide', handlePageHide);
            document.removeEventListener('visibilitychange', handleVisibility);
            flushDraftOnExit();
        };
    }, [flushDraftOnExit]);

    // Error HTTP/network Inertia saat submit ditampilkan ramah sebagai toast.
    useEffect(() => {
        const resetSubmit = (): void => {
            submittingRef.current = false;
            setSubmitting(false);
            setConfirmOpen(false);
        };

        const offHttpException = router.on('httpException', (event) => {
            event.preventDefault();
            resetSubmit();
            toast.error(friendlyStatusMessage(event.detail.response.status));
        });

        const offNetworkError = router.on('networkError', (event) => {
            event.preventDefault();
            resetSubmit();
            toast.error(
                'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
            );
        });

        return () => {
            offHttpException();
            offNetworkError();
        };
    }, []);

    const handleChange = useCallback(
        (fieldId: string, value: AnswerValue): void => {
            setAnswers((previous) => ({ ...previous, [fieldId]: value }));
            setSaveError(null);
            setErrors((previous) => {
                const key = `answers.${fieldId}`;

                if (!(key in previous)) {
                    return previous;
                }

                const next = { ...previous };
                delete next[key];

                return next;
            });
        },
        [],
    );

    const clearErrorKey = (key: string): void => {
        setErrors((previous) => {
            if (!(key in previous)) {
                return previous;
            }

            const next = { ...previous };
            delete next[key];

            return next;
        });
    };

    const handleRespondentNameChange = (value: string): void => {
        setRespondentName(value);
        setSaveError(null);
        clearErrorKey('respondent_name');
    };

    const handleRespondentContactChange = (value: string): void => {
        setRespondentContact(value);
        setSaveError(null);
        clearErrorKey('respondent_contact');
    };

    const handleFileUploaded = useCallback((meta: FileMeta): void => {
        setFileMeta((previous) => ({
            ...previous,
            [String(meta.id)]: meta,
        }));
    }, []);

    const handleSaveDraft = (): void => {
        if (savingDraftRef.current || submittingRef.current) {
            return;
        }

        setErrors({});
        void persistDraft('manual');
    };

    const validateBeforeSubmit = (): boolean => {
        const map: Record<string, string[]> = {};

        if (respondentNameRef.current.trim() === '') {
            map.respondent_name = ['Nama pengisi wajib diisi.'];
        }

        const result = validateAnswers(schema, answersRef.current);
        Object.assign(map, fieldErrorsToErrorMap(result.fieldErrors));

        if (Object.keys(map).length === 0) {
            setErrors({});

            return true;
        }

        setErrors(map);
        requestScroll(map, answersRef.current);

        return false;
    };

    const handleRequestSubmit = (): void => {
        if (savingDraftRef.current || submittingRef.current) {
            return;
        }

        if (!validateBeforeSubmit()) {
            return;
        }

        setConfirmOpen(true);
    };

    const handleConfirmSubmit = (): void => {
        if (submittingRef.current) {
            return;
        }

        submittingRef.current = true;
        setSubmitting(true);
        setErrors({});

        void (async () => {
            // Tunggu autosave yang sedang berjalan agar tidak menulis draft
            // setelah submit menghapus draft.
            const pendingSave = savePromiseRef.current;

            if (pendingSave) {
                await pendingSave;
            }

            const finalAnswers = buildFinalAnswers(
                schema,
                answersRef.current,
            ).answers;

            router.post(
                `/forms/${form.slug}/submit`,
                {
                    answers: finalAnswers,
                    idempotency_key: idempotencyKey,
                    respondent_name: respondentNameRef.current.trim(),
                    respondent_contact: respondentContactRef.current.trim(),
                    ...(isGuest && guestToken !== null
                        ? { guest_token: guestToken }
                        : {}),
                    website: honeypot,
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    onSuccess: () => {
                        submittedRef.current = true;
                        setConfirmOpen(false);
                        removeDraftBackup(draftStorageKey);
                        clearIdempotencyKey(submitStorageKey);
                    },
                    onError: (raw) => {
                        const map = normalizeInertiaErrors(
                            raw as unknown as Record<string, unknown>,
                        );
                        setErrors(map);
                        setConfirmOpen(false);
                        requestScroll(map, answersRef.current);
                    },
                    onFinish: () => {
                        submittingRef.current = false;
                        setSubmitting(false);
                    },
                },
            );
        })();
    };

    const submitLabel = settings.submitLabel || 'Kirim';
    const statusText = submitting
        ? 'Mengirim jawaban...'
        : savingDraft
          ? 'Menyimpan draft...'
          : saveError !== null
            ? `Gagal menyimpan draft: ${saveError.message}`
            : dirty
              ? 'Perubahan menunggu simpan otomatis...'
              : savedAt
                ? `Tersimpan otomatis • ${formatDateTime(savedAt)}`
                : 'Isian akan tersimpan otomatis';

    const showErrorSummary =
        generalMessages.length > 0 || hasVisibleFieldErrors;

    const actionBar = (
        <div
            className="sticky bottom-0 z-20 -mx-4 mt-2 border-t px-4 py-3 backdrop-blur-sm sm:static sm:mx-0 sm:rounded-xl sm:border sm:px-4 sm:py-4"
            style={{
                backgroundColor:
                    'color-mix(in srgb, var(--form-surface) 94%, transparent)',
                borderColor:
                    'color-mix(in srgb, var(--form-text) 14%, transparent)',
            }}
        >
            <div className="flex flex-col gap-2.5">
                <p
                    role="status"
                    aria-live="polite"
                    className="text-xs font-medium"
                    style={{
                        color:
                            dirty ||
                            savingDraft ||
                            submitting ||
                            saveError !== null
                                ? 'var(--form-primary)'
                                : 'color-mix(in srgb, var(--form-text) 70%, transparent)',
                    }}
                >
                    {statusText}
                </p>
                <div className="flex flex-col gap-2">
                    <button
                        type="button"
                        onClick={handleSaveDraft}
                        disabled={savingDraft || submitting}
                        aria-busy={savingDraft || undefined}
                        className="flex h-11 w-full items-center justify-center gap-2 rounded-lg border px-4 text-sm font-semibold shadow-xs transition-opacity outline-none focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                        style={{
                            backgroundColor: 'var(--form-surface)',
                            color: 'var(--form-text)',
                            borderColor:
                                'color-mix(in srgb, var(--form-text) 25%, transparent)',
                        }}
                    >
                        {savingDraft && (
                            <Loader2
                                className="size-4 animate-spin"
                                aria-hidden="true"
                            />
                        )}
                        {savingDraft ? 'Menyimpan...' : 'Simpan Draft'}
                    </button>
                    <button
                        type="submit"
                        disabled={savingDraft || submitting}
                        aria-busy={submitting || undefined}
                        className="flex h-12 w-full items-center justify-center gap-2 rounded-lg px-5 text-sm font-semibold shadow-xs transition-opacity outline-none focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                        style={{
                            backgroundColor: 'var(--form-primary)',
                            color: 'var(--form-button-text)',
                        }}
                    >
                        {submitting && (
                            <Loader2
                                className="size-4 animate-spin"
                                aria-hidden="true"
                            />
                        )}
                        {submitting ? 'Mengirim...' : submitLabel}
                    </button>
                </div>
            </div>
        </div>
    );

    const metadataSection = (
        <section
            ref={metadataRef}
            className="rounded-[14px] border p-4 shadow-xs sm:p-6"
            style={{
                backgroundColor: 'var(--form-surface)',
                borderColor:
                    'color-mix(in srgb, var(--form-text) 14%, transparent)',
            }}
        >
            <div className="mb-4 space-y-1">
                <h2 className="text-lg font-semibold sm:text-xl">
                    Data Pengisi
                </h2>
                <p className="text-sm opacity-70">
                    Lengkapi identitas pengisi sebelum mengisi formulir.
                </p>
            </div>
            <div className="grid grid-cols-12 gap-x-4 gap-y-5">
                <div
                    className="form-field-col space-y-1.5"
                    style={{ '--field-span': 12 } as CSSProperties}
                >
                    <label
                        htmlFor="respondent-name"
                        className="block text-sm font-medium"
                    >
                        Nama Pengisi{' '}
                        <span className="text-destructive" aria-hidden="true">
                            *
                        </span>
                    </label>
                    <Input
                        id="respondent-name"
                        value={respondentName}
                        onChange={(event) =>
                            handleRespondentNameChange(event.target.value)
                        }
                        placeholder="Nama lengkap"
                        maxLength={255}
                        required
                        disabled={submitting}
                        aria-required="true"
                        aria-invalid={errors.respondent_name ? true : undefined}
                        aria-describedby={
                            errors.respondent_name
                                ? 'respondent-name-error'
                                : undefined
                        }
                    />
                    {errors.respondent_name &&
                        errors.respondent_name.length > 0 && (
                            <ul
                                id="respondent-name-error"
                                role="alert"
                                className="space-y-1 text-[13px] text-destructive"
                            >
                                {errors.respondent_name.map(
                                    (message, index) => (
                                        <li key={`${index}-${message}`}>
                                            {message}
                                        </li>
                                    ),
                                )}
                            </ul>
                        )}
                </div>
                <div
                    className="form-field-col space-y-1.5"
                    style={{ '--field-span': 12 } as CSSProperties}
                >
                    <label
                        htmlFor="respondent-contact"
                        className="block text-sm font-medium"
                    >
                        Kontak / No. WhatsApp{' '}
                        <span className="text-xs font-normal opacity-70">
                            (opsional)
                        </span>
                    </label>
                    <Input
                        id="respondent-contact"
                        value={respondentContact}
                        onChange={(event) =>
                            handleRespondentContactChange(event.target.value)
                        }
                        placeholder="Contoh: 0812xxxx atau email"
                        maxLength={255}
                        disabled={submitting}
                        aria-invalid={
                            errors.respondent_contact ? true : undefined
                        }
                        aria-describedby={
                            errors.respondent_contact
                                ? 'respondent-contact-error'
                                : undefined
                        }
                    />
                    {errors.respondent_contact &&
                        errors.respondent_contact.length > 0 && (
                            <ul
                                id="respondent-contact-error"
                                role="alert"
                                className="space-y-1 text-[13px] text-destructive"
                            >
                                {errors.respondent_contact.map(
                                    (message, index) => (
                                        <li key={`${index}-${message}`}>
                                            {message}
                                        </li>
                                    ),
                                )}
                            </ul>
                        )}
                </div>
                <input
                    type="text"
                    name="website"
                    value={honeypot}
                    onChange={(event) => setHoneypot(event.target.value)}
                    tabIndex={-1}
                    autoComplete="off"
                    aria-hidden="true"
                    style={{
                        position: 'absolute',
                        left: '-9999px',
                        width: '1px',
                        height: '1px',
                        overflow: 'hidden',
                    }}
                />
            </div>
        </section>
    );

    const head = (
        <Head title={form.name}>
            <meta name="robots" content="noindex, nofollow" />
        </Head>
    );

    if (submitted) {
        return (
            <>
                {head}
                <div
                    className="flex min-h-0 flex-1 flex-col"
                    style={{
                        ...themeStyle,
                        backgroundColor: 'var(--form-bg)',
                        color: 'var(--form-text)',
                    }}
                >
                    <div className="mx-auto flex w-full max-w-[720px] flex-1 flex-col items-center justify-center px-4 py-10 sm:px-6">
                        <div
                            className="w-full rounded-[14px] border p-6 text-center shadow-xs sm:p-10"
                            style={{
                                backgroundColor: 'var(--form-surface)',
                                borderColor:
                                    'color-mix(in srgb, var(--form-text) 14%, transparent)',
                            }}
                        >
                            <CheckCircle2
                                className="mx-auto size-12"
                                style={{ color: 'var(--form-primary)' }}
                                aria-hidden="true"
                            />
                            <h1 className="mt-4 text-2xl font-semibold tracking-tight">
                                {form.name}
                            </h1>
                            <p className="mt-2 text-base opacity-85">
                                {settings.successMessage ||
                                    'Jawaban berhasil dikirim.'}
                            </p>
                        </div>
                    </div>
                </div>
            </>
        );
    }

    return (
        <>
            {head}
            <div
                className="flex min-h-0 flex-1 flex-col"
                style={{
                    ...themeStyle,
                    backgroundColor: 'var(--form-bg)',
                    color: 'var(--form-text)',
                }}
            >
                {(upgradeNotice || showErrorSummary) && (
                    <div className="mx-auto w-full max-w-[720px] space-y-3 px-4 pt-4 sm:px-6 sm:pt-6">
                        {upgradeNotice && upgradeNotice.trim() !== '' && (
                            <Alert
                                className="border-primary/30"
                                style={{
                                    backgroundColor: 'var(--form-surface)',
                                    color: 'var(--form-text)',
                                }}
                            >
                                <Info aria-hidden="true" />
                                <AlertTitle>Informasi</AlertTitle>
                                <AlertDescription className="text-current opacity-85">
                                    {upgradeNotice}
                                </AlertDescription>
                            </Alert>
                        )}

                        {showErrorSummary && (
                            <div
                                ref={alertRef}
                                tabIndex={-1}
                                className="rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                            >
                                <Alert variant="destructive">
                                    <AlertCircle aria-hidden="true" />
                                    <AlertTitle>
                                        {generalMessages.length > 0
                                            ? 'Terjadi kesalahan'
                                            : 'Periksa kembali jawaban'}
                                    </AlertTitle>
                                    <AlertDescription>
                                        {generalMessages.length > 0 && (
                                            <ul className="list-disc space-y-1 pl-4">
                                                {generalMessages.map(
                                                    (message, index) => (
                                                        <li
                                                            key={`${index}-${message}`}
                                                        >
                                                            {message}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        )}
                                        {hasVisibleFieldErrors && (
                                            <p>
                                                Periksa kembali isian yang
                                                ditandai di bawah.
                                            </p>
                                        )}
                                    </AlertDescription>
                                </Alert>
                            </div>
                        )}
                    </div>
                )}

                <FormRenderer
                    schema={schema}
                    mode="fill"
                    answers={answers}
                    files={fileMeta}
                    errors={errors}
                    formVersionId={version.id}
                    guestToken={guestToken}
                    beforeSections={metadataSection}
                    disabled={submitting}
                    onChange={handleChange}
                    onFileUploaded={handleFileUploaded}
                    onSubmit={handleRequestSubmit}
                    actions={actionBar}
                />
            </div>

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={(open) => {
                    if (!submitting) {
                        setConfirmOpen(open);
                    }
                }}
                title="Kirim jawaban final?"
                description="Setelah dikirim, jawaban tidak dapat diubah oleh pengisi; perubahan hanya dapat dilakukan oleh CS/Admin."
                confirmLabel={submitting ? 'Mengirim...' : submitLabel}
                cancelLabel="Batal"
                onConfirm={handleConfirmSubmit}
                processing={submitting}
            />
        </>
    );
}
