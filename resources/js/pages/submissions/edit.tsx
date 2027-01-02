import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    AlertTriangle,
    Info,
    Loader2,
    RefreshCw,
    Save,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import { PageHeader } from '@/components/app/page-header';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { computeVisibility } from '@/lib/conditional-logic';
import {
    answerableFieldList,
    answersFromDraft,
    buildFinalAnswers,
    fieldErrorsToErrorMap,
    serializeAnswers,
    validateAnswers,
} from '@/lib/form-answers';
import {
    NETWORK_ERROR_MESSAGE,
    friendlyHttpStatusMessage,
    normalizeInertiaErrors,
} from '@/lib/inertia-errors';
import { charLength, isAnswerableField } from '@/lib/schema-utils';
import type {
    AnswerValue,
    Answers,
    FileMeta,
    FormSchema,
    SubmissionEditProps,
} from '@/types';

type ScrollTarget = 'field' | 'top' | 'reason';

type ScrollRequest = {
    id: number;
    target: ScrollTarget;
    fieldIds: string[];
};

function snapshotState(answers: Answers, changeReason: string): string {
    return JSON.stringify({
        answers: serializeAnswers(answers),
        change_reason: changeReason,
    });
}

function visibleFieldOrder(schema: FormSchema, answers: Answers): string[] {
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

export default function SubmissionEdit({
    submission,
    schema,
    answers: initialAnswersProp,
    files: initialFiles,
    paymentInfo,
    base_revision_no: baseRevisionNo,
}: SubmissionEditProps) {
    const [answers, setAnswers] = useState<Answers>(() =>
        answersFromDraft(schema, initialAnswersProp),
    );
    const [changeReason, setChangeReason] = useState('');
    const [savedSnapshot, setSavedSnapshot] = useState<string>(() =>
        snapshotState(answers, ''),
    );
    const [fileMeta, setFileMeta] = useState<Record<string, FileMeta>>(() => ({
        ...initialFiles,
    }));
    const [errors, setErrors] = useState<Record<string, string[]>>({});
    const [saving, setSaving] = useState(false);
    const [scrollRequest, setScrollRequest] = useState<ScrollRequest | null>(
        null,
    );

    const answersRef = useRef(answers);
    const savingRef = useRef(false);
    const bypassGuardRef = useRef(false);
    const savedRef = useRef(false);
    const scrollIdRef = useRef(0);
    const topAlertRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        answersRef.current = answers;
    }, [answers]);

    const currentSnapshot = useMemo(
        () => snapshotState(answers, changeReason),
        [answers, changeReason],
    );
    const dirty = currentSnapshot !== savedSnapshot;

    const fieldIdsInSchema = useMemo(
        () => new Set(answerableFieldList(schema).map((field) => field.id)),
        [schema],
    );

    const conflictMessages = errors.base_revision_no ?? [];
    const reasonErrors = errors.change_reason ?? [];
    const reasonError = reasonErrors[0] ?? null;

    const generalMessages = useMemo(() => {
        const messages: string[] = [];

        for (const [key, list] of Object.entries(errors)) {
            if (key === 'base_revision_no' || key === 'change_reason') {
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

    const clearErrorKey = useCallback((key: string): void => {
        setErrors((previous) => {
            if (!(key in previous)) {
                return previous;
            }

            const next = { ...previous };
            delete next[key];

            return next;
        });
    }, []);

    const requestScroll = useCallback(
        (map: Record<string, string[]>, nextAnswers: Answers): void => {
            const order = visibleFieldOrder(schema, nextAnswers);
            const fieldIds = order.filter(
                (fieldId) => (map[`answers.${fieldId}`]?.length ?? 0) > 0,
            );
            let target: ScrollTarget | null = null;

            if (fieldIds.length > 0) {
                target = 'field';
            } else {
                const hasGeneral = Object.entries(map).some(([key, list]) => {
                    if (list.length === 0 || key === 'change_reason') {
                        return false;
                    }

                    if (key.startsWith('answers.')) {
                        const fieldId = key.slice('answers.'.length);

                        if (fieldIdsInSchema.has(fieldId)) {
                            return false;
                        }
                    }

                    return true;
                });

                if (hasGeneral) {
                    target = 'top';
                } else if ((map.change_reason?.length ?? 0) > 0) {
                    target = 'reason';
                }
            }

            if (!target) {
                return;
            }

            scrollIdRef.current += 1;
            setScrollRequest({
                id: scrollIdRef.current,
                target,
                fieldIds,
            });
        },
        [schema, fieldIdsInSchema],
    );

    useEffect(() => {
        if (!scrollRequest) {
            return;
        }

        const frame = window.requestAnimationFrame(() => {
            const reduceMotion = window.matchMedia(
                '(prefers-reduced-motion: reduce)',
            ).matches;
            const behavior: ScrollBehavior = reduceMotion ? 'auto' : 'smooth';

            if (scrollRequest.target === 'reason') {
                const control = document.getElementById('change-reason');

                if (!control) {
                    return;
                }

                control.scrollIntoView({ behavior, block: 'center' });
                control.focus({ preventScroll: true });

                return;
            }

            if (scrollRequest.target === 'top') {
                const alertEl = topAlertRef.current;

                if (!alertEl) {
                    return;
                }

                alertEl.scrollIntoView({ behavior, block: 'center' });
                alertEl.focus({ preventScroll: true });

                return;
            }

            let targetEl: HTMLElement | null = null;

            for (const fieldId of scrollRequest.fieldIds) {
                targetEl = document.querySelector<HTMLElement>(
                    `[data-field-id="${fieldId}"]`,
                );

                if (targetEl) {
                    break;
                }
            }

            if (!targetEl) {
                return;
            }

            targetEl.scrollIntoView({ behavior, block: 'center' });

            const focusable = targetEl.querySelector<HTMLElement>(
                'input:not([type="hidden"]):not([type="file"]):not([disabled]):not([aria-hidden="true"]), textarea:not([disabled]), select:not([disabled]), button:not([disabled]), [role="combobox"]:not([disabled])',
            );

            (focusable ?? targetEl).focus({ preventScroll: true });
        });

        return () => window.cancelAnimationFrame(frame);
    }, [scrollRequest]);

    // Toast ramah untuk error HTTP/network yang tidak ditangani handler lokal.
    useEffect(() => {
        const offHttpException = router.on('httpException', (event) => {
            event.preventDefault();
            toast.error(
                friendlyHttpStatusMessage(event.detail.response.status),
            );
        });
        const offNetworkError = router.on('networkError', (event) => {
            event.preventDefault();
            toast.error(NETWORK_ERROR_MESSAGE);
        });

        return () => {
            offHttpException();
            offNetworkError();
        };
    }, []);

    // Guard perubahan belum disimpan: beforeunload (reload/close) + navigasi Inertia.
    useEffect(() => {
        if (!dirty || savedRef.current) {
            return;
        }

        const handleBeforeUnload = (event: BeforeUnloadEvent): void => {
            if (bypassGuardRef.current) {
                return;
            }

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
            if (bypassGuardRef.current || savedRef.current) {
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
            clearErrorKey(`answers.${fieldId}`);
        },
        [clearErrorKey],
    );

    const handleFileUploaded = useCallback((meta: FileMeta): void => {
        setFileMeta((previous) => ({
            ...previous,
            [String(meta.id)]: meta,
        }));
    }, []);

    const handleReasonChange = useCallback(
        (value: string): void => {
            setChangeReason(value);
            clearErrorKey('change_reason');
        },
        [clearErrorKey],
    );

    const resetSaving = useCallback((): void => {
        savingRef.current = false;
        setSaving(false);
        bypassGuardRef.current = false;
    }, []);

    const handleSubmit = (): void => {
        if (savingRef.current) {
            return;
        }

        const validationMap: Record<string, string[]> = {};

        if (charLength(changeReason) > 500) {
            validationMap.change_reason = [
                'Alasan perubahan maksimal 500 karakter.',
            ];
        }

        const result = validateAnswers(schema, answersRef.current);

        for (const [key, messages] of Object.entries(
            fieldErrorsToErrorMap(result.fieldErrors),
        )) {
            validationMap[key] = messages;
        }

        if (Object.keys(validationMap).length > 0) {
            setErrors(validationMap);
            requestScroll(validationMap, answersRef.current);

            return;
        }

        setErrors({});

        const { answers: finalAnswers } = buildFinalAnswers(
            schema,
            answersRef.current,
        );
        const trimmedReason = changeReason.trim();
        const reasonPayload = trimmedReason === '' ? null : trimmedReason;
        const snapshot = snapshotState(answersRef.current, changeReason);

        savingRef.current = true;
        setSaving(true);
        bypassGuardRef.current = true;

        router.put(
            `/submissions/${submission.id}`,
            {
                answers: finalAnswers,
                base_revision_no: baseRevisionNo,
                change_reason: reasonPayload,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: () => {
                    savedRef.current = true;
                    setSavedSnapshot(snapshot);
                },
                onError: (raw) => {
                    const map = normalizeInertiaErrors(
                        raw as unknown as Record<string, unknown>,
                    );
                    setErrors(map);
                    requestScroll(map, answersRef.current);
                },
                onHttpException: (response) => {
                    const map = {
                        general: [friendlyHttpStatusMessage(response.status)],
                    };
                    setErrors(map);
                    requestScroll(map, answersRef.current);
                    resetSaving();

                    return false;
                },
                onNetworkError: () => {
                    const map = { general: [NETWORK_ERROR_MESSAGE] };
                    setErrors(map);
                    requestScroll(map, answersRef.current);
                    resetSaving();

                    return false;
                },
                onFinish: resetSaving,
            },
        );
    };

    const handleReloadLatest = (): void => {
        bypassGuardRef.current = true;
        window.location.reload();
    };

    const reasonLength = charLength(changeReason);
    const remainingReason = Math.max(0, 500 - reasonLength);
    const hasSubmissionError = (errors.submission?.length ?? 0) > 0;
    const describedByReason =
        [reasonError ? 'change-reason-error' : null, 'change-reason-help']
            .filter(Boolean)
            .join(' ') || undefined;

    const actionPanel = (
        <div
            className="space-y-4 rounded-[14px] border p-4 shadow-xs sm:p-6"
            style={{
                backgroundColor: 'var(--form-surface)',
                borderColor:
                    'color-mix(in srgb, var(--form-text) 14%, transparent)',
            }}
        >
            <div className="space-y-1.5">
                <Label
                    htmlFor="change-reason"
                    className="text-sm font-medium"
                    style={{ color: 'var(--form-text)' }}
                >
                    Alasan perubahan (opsional)
                </Label>
                <Textarea
                    id="change-reason"
                    rows={3}
                    value={changeReason}
                    maxLength={500}
                    disabled={saving}
                    placeholder="Mis. Koreksi nama jamaah"
                    onChange={(event) => handleReasonChange(event.target.value)}
                    aria-invalid={reasonError ? true : undefined}
                    aria-describedby={describedByReason}
                    style={{
                        backgroundColor: 'var(--form-surface)',
                        color: 'var(--form-text)',
                        borderColor: reasonError
                            ? undefined
                            : 'color-mix(in srgb, var(--form-text) 22%, transparent)',
                    }}
                />
                <div
                    className="flex flex-wrap items-center justify-between gap-2 text-xs"
                    style={{
                        color: 'color-mix(in srgb, var(--form-text) 65%, transparent)',
                    }}
                >
                    <span id="change-reason-help">
                        Alasan akan tampil di riwayat revisi. Perubahan tidak
                        mengirim email.
                    </span>
                    <span aria-live="polite">
                        Sisa {remainingReason} karakter
                    </span>
                </div>
                {reasonError && (
                    <p
                        id="change-reason-error"
                        role="alert"
                        className="text-[13px] text-destructive"
                    >
                        {reasonError}
                    </p>
                )}
            </div>

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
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
                    {dirty ? 'Perubahan belum disimpan' : 'Belum ada perubahan'}
                </p>
                <div className="flex flex-col gap-2 sm:flex-row">
                    <Button
                        asChild
                        variant="outline"
                        className={
                            saving
                                ? 'pointer-events-none h-10 opacity-50'
                                : 'h-10'
                        }
                        style={{
                            backgroundColor: 'var(--form-surface)',
                            color: 'var(--form-text)',
                            borderColor:
                                'color-mix(in srgb, var(--form-text) 25%, transparent)',
                        }}
                    >
                        <Link
                            href={`/submissions/${submission.id}`}
                            aria-disabled={saving || undefined}
                            onClick={(event) => {
                                if (saving) {
                                    event.preventDefault();
                                }
                            }}
                        >
                            Batal
                        </Link>
                    </Button>
                    <Button
                        type="submit"
                        disabled={saving}
                        aria-busy={saving || undefined}
                        className="h-10 w-full sm:w-auto"
                        style={{
                            backgroundColor: 'var(--form-primary)',
                            color: 'var(--form-button-text)',
                        }}
                    >
                        {saving ? (
                            <Loader2
                                className="animate-spin"
                                aria-hidden="true"
                            />
                        ) : (
                            <Save aria-hidden="true" />
                        )}
                        {saving ? 'Menyimpan...' : 'Simpan Perubahan'}
                    </Button>
                </div>
            </div>
        </div>
    );

    return (
        <>
            <Head title={`Edit Submission #${submission.id}`} />
            <div className="space-y-4 p-4 md:p-6">
                <PageHeader
                    title={`Edit Submission #${submission.id}`}
                    description={`${submission.form_name} · Versi v${submission.form_version_no} · Revisi aktif Rev ${submission.current_revision_no}`}
                />

                <div className="mx-auto w-full max-w-[760px] space-y-4">
                    <Alert className="border-primary/30 bg-primary/5">
                        <Info aria-hidden="true" />
                        <AlertTitle>Informasi</AlertTitle>
                        <AlertDescription>
                            Mengubah Submission #{submission.id}. Perubahan
                            disimpan sebagai revisi baru dan tidak mengirim
                            email.
                        </AlertDescription>
                    </Alert>

                    <div
                        ref={topAlertRef}
                        tabIndex={-1}
                        className="space-y-3 rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                    >
                        {conflictMessages.length > 0 && (
                            <Alert
                                variant="destructive"
                                className="border-2 border-destructive/70"
                            >
                                <AlertTriangle aria-hidden="true" />
                                <AlertTitle>Konflik perubahan</AlertTitle>
                                <AlertDescription className="space-y-3">
                                    <ul className="list-disc space-y-1 pl-4 text-xs sm:text-sm">
                                        {conflictMessages.map(
                                            (message, index) => (
                                                <li key={`${index}-${message}`}>
                                                    {message}
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={saving}
                                        onClick={handleReloadLatest}
                                        className="border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    >
                                        <RefreshCw aria-hidden="true" />
                                        Muat Ulang Data Terbaru
                                    </Button>
                                </AlertDescription>
                            </Alert>
                        )}

                        {generalMessages.length > 0 && (
                            <Alert variant="destructive">
                                <AlertCircle aria-hidden="true" />
                                <AlertTitle>
                                    {hasSubmissionError
                                        ? 'Submission tidak dapat diedit'
                                        : 'Terjadi kesalahan'}
                                </AlertTitle>
                                <AlertDescription>
                                    <ul className="list-disc space-y-1 pl-4 text-xs sm:text-sm">
                                        {generalMessages.map(
                                            (message, index) => (
                                                <li key={`${index}-${message}`}>
                                                    {message}
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                    {hasSubmissionError && (
                                        <p className="text-xs sm:text-sm">
                                            Kembali ke{' '}
                                            <Link
                                                href={`/submissions/${submission.id}`}
                                                className="font-medium underline underline-offset-4"
                                            >
                                                halaman detail submission
                                            </Link>
                                            .
                                        </p>
                                    )}
                                </AlertDescription>
                            </Alert>
                        )}

                        {hasVisibleFieldErrors &&
                            generalMessages.length === 0 &&
                            conflictMessages.length === 0 && (
                                <Alert variant="destructive">
                                    <AlertCircle aria-hidden="true" />
                                    <AlertTitle>
                                        Periksa kembali jawaban
                                    </AlertTitle>
                                    <AlertDescription>
                                        Periksa kembali isian yang ditandai di
                                        bawah.
                                    </AlertDescription>
                                </Alert>
                            )}
                    </div>

                    <div className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                        <FormRenderer
                            schema={schema}
                            mode="edit"
                            answers={answers}
                            files={fileMeta}
                            errors={errors}
                            formVersionId={submission.form_version_id}
                            submissionId={submission.id}
                            paymentInfo={paymentInfo}
                            onChange={handleChange}
                            onFileUploaded={handleFileUploaded}
                            onSubmit={handleSubmit}
                            actions={actionPanel}
                        />
                    </div>
                </div>
            </div>
        </>
    );
}

SubmissionEdit.layout = {
    breadcrumbs: [
        {
            title: 'Submission',
            href: '/submissions',
        },
        {
            title: 'Edit',
            href: '/submissions',
        },
    ],
};
