import { Head, router } from '@inertiajs/react';
import { AlertCircle, Info, Loader2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { isAnswerableField, settingsFromSchema } from '@/lib/schema-utils';
import type { AnswerValue, Answers, FileMeta, FormFillProps } from '@/types';

type ScrollRequest = {
    id: number;
    fieldIds: string[];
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

function draftUpdatedAtFromPage(page: unknown): string | null {
    if (!page || typeof page !== 'object') {
        return null;
    }

    const props = (page as { props?: unknown }).props;

    if (!props || typeof props !== 'object') {
        return null;
    }

    const draft = (props as { draft?: unknown }).draft;

    if (!draft || typeof draft !== 'object') {
        return null;
    }

    const updatedAt = (draft as { updated_at?: unknown }).updated_at;

    return typeof updatedAt === 'string' ? updatedAt : null;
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
}: FormFillProps) {
    const schema = version.schema;
    const settings = useMemo(() => settingsFromSchema(schema), [schema]);

    const [answers, setAnswers] = useState<Answers>(() =>
        answersFromDraft(schema, draft?.answers ?? null),
    );
    const [savedSnapshot, setSavedSnapshot] = useState<string>(() =>
        serializeAnswers(answers),
    );
    const [savedAt, setSavedAt] = useState<string | null>(
        draft?.updated_at ?? null,
    );
    const [fileMeta, setFileMeta] = useState<Record<string, FileMeta>>(() => ({
        ...files,
    }));
    const [errors, setErrors] = useState<Record<string, string[]>>({});
    const [scrollRequest, setScrollRequest] = useState<ScrollRequest | null>(
        null,
    );
    const [savingDraft, setSavingDraft] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [idempotencyKey] = useState<string>(() => createUuidV4());

    const answersRef = useRef(answers);
    const alertRef = useRef<HTMLDivElement | null>(null);
    const savingDraftRef = useRef(false);
    const submittingRef = useRef(false);
    const bypassGuardRef = useRef(false);
    const submittedRef = useRef(false);
    const scrollIdRef = useRef(0);

    useEffect(() => {
        answersRef.current = answers;
    }, [answers]);

    useEffect(() => {
        if (draft?.updated_at) {
            setSavedAt(draft.updated_at);
        }
    }, [draft?.updated_at]);

    useEffect(() => {
        setFileMeta((previous) => ({ ...files, ...previous }));
    }, [files]);

    const currentSnapshot = useMemo(() => serializeAnswers(answers), [answers]);
    const dirty = currentSnapshot !== savedSnapshot;

    const fieldIdsInSchema = useMemo(
        () => new Set(answerableFieldList(schema).map((field) => field.id)),
        [schema],
    );

    const generalMessages = useMemo(() => {
        const messages: string[] = [];

        for (const [key, list] of Object.entries(errors)) {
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
            const hasGeneral = Object.entries(map).some(
                ([key, list]) =>
                    list.length > 0 &&
                    (!key.startsWith('answers.') ||
                        !allIds.has(key.slice('answers.'.length))),
            );

            setScrollRequest({
                id: scrollIdRef.current,
                fieldIds,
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

    // Error HTTP/network Inertia ditampilkan ramah sebagai toast, tanpa stack trace.
    useEffect(() => {
        const resetProcessing = (): void => {
            savingDraftRef.current = false;
            submittingRef.current = false;
            bypassGuardRef.current = false;
            setSavingDraft(false);
            setSubmitting(false);
            setConfirmOpen(false);
        };

        const offHttpException = router.on('httpException', (event) => {
            event.preventDefault();
            resetProcessing();
            toast.error(friendlyStatusMessage(event.detail.response.status));
        });

        const offNetworkError = router.on('networkError', (event) => {
            event.preventDefault();
            resetProcessing();
            toast.error(
                'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
            );
        });

        return () => {
            offHttpException();
            offNetworkError();
        };
    }, []);

    // Guard perubahan belum disimpan: beforeunload (reload/close) + navigasi Inertia.
    useEffect(() => {
        if (!dirty || submittedRef.current) {
            return;
        }

        const handleBeforeUnload = (event: BeforeUnloadEvent): void => {
            event.preventDefault();
            event.returnValue = '';
        };

        window.addEventListener('beforeunload', handleBeforeUnload);

        return () => {
            window.removeEventListener('beforeunload', handleBeforeUnload);
        };
    }, [dirty]);

    useEffect(() => {
        if (!dirty) {
            return;
        }

        return router.on('before', (event) => {
            if (bypassGuardRef.current || submittedRef.current) {
                return;
            }

            if (
                !window.confirm(
                    'Perubahan belum disimpan. Yakin meninggalkan halaman?',
                )
            ) {
                event.preventDefault();
            }
        });
    }, [dirty]);

    const handleChange = useCallback(
        (fieldId: string, value: AnswerValue): void => {
            setAnswers((previous) => ({ ...previous, [fieldId]: value }));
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

        savingDraftRef.current = true;
        setSavingDraft(true);
        bypassGuardRef.current = true;
        setErrors({});

        const payload = draftPayloadFromAnswers(schema, answersRef.current);
        const snapshot = serializeAnswers(payload);

        router.put(
            `/forms/${form.id}/draft`,
            { answers: payload },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    setSavedSnapshot(snapshot);

                    const nextUpdatedAt = draftUpdatedAtFromPage(page);

                    if (nextUpdatedAt) {
                        setSavedAt(nextUpdatedAt);
                    }
                },
                onError: (raw) => {
                    const map = normalizeInertiaErrors(
                        raw as unknown as Record<string, unknown>,
                    );
                    setErrors(map);
                    requestScroll(map, answersRef.current);
                },
                onFinish: () => {
                    savingDraftRef.current = false;
                    setSavingDraft(false);
                    bypassGuardRef.current = false;
                },
            },
        );
    };

    const validateBeforeSubmit = (): boolean => {
        const result = validateAnswers(schema, answersRef.current);

        if (Object.keys(result.fieldErrors).length === 0) {
            setErrors({});

            return true;
        }

        const map = fieldErrorsToErrorMap(result.fieldErrors);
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
        bypassGuardRef.current = true;
        setErrors({});

        const finalAnswers = buildFinalAnswers(
            schema,
            answersRef.current,
        ).answers;
        const snapshot = serializeAnswers(finalAnswers);

        router.post(
            `/forms/${form.id}/submit`,
            {
                answers: finalAnswers,
                idempotency_key: idempotencyKey,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: () => {
                    submittedRef.current = true;
                    setSavedSnapshot(snapshot);
                    setConfirmOpen(false);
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
                    bypassGuardRef.current = false;
                },
            },
        );
    };

    const submitLabel = settings.submitLabel || 'Kirim';
    const statusText = dirty
        ? 'Perubahan belum disimpan'
        : savedAt
          ? `Draft terakhir disimpan ${formatDateTime(savedAt)}`
          : 'Belum ada draft tersimpan';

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
                        color: dirty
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

    return (
        <>
            <Head title={form.name} />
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
                description="Setelah dikirim, perubahan berikutnya akan tercatat sebagai revisi."
                confirmLabel={submitting ? 'Mengirim...' : submitLabel}
                cancelLabel="Batal"
                onConfirm={handleConfirmSubmit}
                processing={submitting}
            />
        </>
    );
}
