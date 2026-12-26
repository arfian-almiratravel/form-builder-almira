import { Download, Eye, Loader2, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { formatFileSize } from '@/lib/format';
import { ApiError, apiUpload } from '@/lib/http';
import { ALLOWED_ACCEPT_MIMES } from '@/lib/schema-utils';
import { cn } from '@/lib/utils';
import type { FileMeta, FormField, UploadFileResponse } from '@/types';

export const MAX_UPLOAD_BYTES = 4 * 1024 * 1024;

const MIME_LABELS: Record<string, string> = {
    'image/jpeg': 'JPG',
    'image/png': 'PNG',
    'image/webp': 'WebP',
    'application/pdf': 'PDF',
};

const UPLOAD_ERROR_KEYS = [
    'file',
    'field_id',
    'form_version_id',
    'submission_id',
    'guest_token',
] as const;

type FileUploadFieldProps = {
    fieldId: string;
    formVersionId?: number | null;
    submissionId?: number | null;
    guestToken?: string | null;
    embed?: boolean;
    field: FormField;
    value: string[];
    files: Record<string, FileMeta>;
    onChange: (ids: string[]) => void;
    onFileUploaded?: (file: FileMeta) => void;
    disabled?: boolean;
    error?: string | null;
    describedBy?: string;
    labelId?: string;
    required?: boolean;
};

function uniqueIds(value: string[]): string[] {
    const result: string[] = [];

    for (const id of value) {
        if (typeof id === 'string' && id !== '' && !result.includes(id)) {
            result.push(id);
        }
    }

    return result;
}

export function FileUploadField({
    fieldId,
    formVersionId,
    submissionId,
    guestToken = null,
    embed = false,
    field,
    value,
    files,
    onChange,
    onFileUploaded,
    disabled = false,
    error,
    describedBy,
    labelId,
    required,
}: FileUploadFieldProps) {
    const inputRef = useRef<HTMLInputElement | null>(null);
    const [uploading, setUploading] = useState(false);
    const [progress, setProgress] = useState<number | null>(null);
    const [clientErrors, setClientErrors] = useState<string[]>([]);
    const [serverErrors, setServerErrors] = useState<string[]>([]);

    const multiple = field.multiple === true;
    const rawMaxFiles =
        typeof field.maxFiles === 'number' && field.maxFiles > 0
            ? field.maxFiles
            : 1;
    const maxFiles = Math.min(5, multiple ? rawMaxFiles : 1);
    const acceptMimes =
        Array.isArray(field.accept) && field.accept.length > 0
            ? field.accept
            : [...ALLOWED_ACCEPT_MIMES];
    const acceptAttribute = acceptMimes.join(',');
    const acceptText = acceptMimes
        .map((mime) => MIME_LABELS[mime] ?? mime)
        .join(', ');
    const uploadLabel = acceptMimes.every((mime) => mime.startsWith('image/'))
        ? 'Upload Gambar'
        : 'Upload File';

    const currentIds = uniqueIds(Array.isArray(value) ? value : []);
    const reachedLimit = currentIds.length >= maxFiles;
    const canUpload =
        !disabled &&
        !uploading &&
        formVersionId !== null &&
        formVersionId !== undefined &&
        !reachedLimit;

    const hintId = `${fieldId}-upload-hint`;
    const combinedDescribedBy =
        [describedBy, hintId].filter(Boolean).join(' ') || undefined;

    const findMeta = (id: string): FileMeta | null => {
        const direct = files[id];

        if (direct) {
            return direct;
        }

        const match = Object.values(files).find(
            (meta) => String(meta.id) === id,
        );

        return match ?? null;
    };

    const handleFiles = async (selected: File[]): Promise<void> => {
        setClientErrors([]);
        setServerErrors([]);

        const errors: string[] = [];
        const toUpload: File[] = [];
        let slots = Math.max(0, maxFiles - currentIds.length);
        let limitReported = false;

        for (const file of selected) {
            if (file.size > MAX_UPLOAD_BYTES) {
                errors.push(`Ukuran file "${file.name}" melebihi batas 4 MB.`);
                continue;
            }

            if (!acceptMimes.includes(file.type)) {
                errors.push(
                    `Tipe file "${file.name}" tidak diizinkan. Gunakan: ${acceptText}.`,
                );
                continue;
            }

            if (slots <= 0) {
                if (!limitReported) {
                    errors.push(
                        maxFiles === 1
                            ? 'Hanya satu file yang diizinkan untuk field ini.'
                            : `Maksimal ${maxFiles} file untuk field ini.`,
                    );
                    limitReported = true;
                }

                continue;
            }

            slots -= 1;
            toUpload.push(file);
        }

        setClientErrors(errors);

        if (toUpload.length === 0) {
            return;
        }

        if (formVersionId === null || formVersionId === undefined) {
            setServerErrors([
                'Versi form tidak tersedia. Muat ulang halaman lalu coba lagi.',
            ]);

            return;
        }

        setUploading(true);
        setProgress(0);

        let ids = [...currentIds];

        try {
            for (const file of toUpload) {
                const formData = new FormData();
                formData.append('file', file);
                formData.append('field_id', fieldId);
                formData.append('form_version_id', String(formVersionId));

                if (submissionId !== undefined && submissionId !== null) {
                    formData.append('submission_id', String(submissionId));
                }

                if (guestToken !== null && guestToken !== '') {
                    formData.append('guest_token', guestToken);
                }

                if (embed) {
                    formData.append('embed', '1');
                }

                const uploadUrl = embed ? '/embed/files' : '/files';
                const response = await apiUpload<UploadFileResponse>(
                    uploadUrl,
                    formData,
                    (percent) => setProgress(percent),
                );
                const meta = response?.data?.file;

                if (!meta || typeof meta.id !== 'number') {
                    throw new ApiError('Respons upload tidak valid.', 0);
                }

                onFileUploaded?.(meta);

                const idString = String(meta.id);

                if (!ids.includes(idString)) {
                    ids = [...ids, idString];
                }

                onChange(ids);
                setProgress(0);
            }
        } catch (caught: unknown) {
            if (caught instanceof ApiError) {
                const messages = UPLOAD_ERROR_KEYS.flatMap(
                    (key) => caught.errors[key] ?? [],
                );
                setServerErrors(
                    messages.length > 0
                        ? messages
                        : [
                              caught.message ||
                                  'Upload gagal. Silakan coba lagi.',
                          ],
                );
            } else {
                setServerErrors(['Upload gagal. Silakan coba lagi.']);
            }
        } finally {
            setUploading(false);
            setProgress(null);
        }
    };

    const allErrors = [...clientErrors, ...serverErrors];

    return (
        <div className="space-y-2" role="group" aria-labelledby={labelId}>
            <input
                ref={inputRef}
                type="file"
                className="sr-only"
                tabIndex={-1}
                aria-hidden="true"
                accept={acceptAttribute}
                multiple={multiple}
                disabled={!canUpload}
                onChange={(event) => {
                    const selected = Array.from(event.target.files ?? []);
                    event.target.value = '';

                    if (selected.length > 0) {
                        void handleFiles(selected);
                    }
                }}
            />

            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    disabled={!canUpload}
                    aria-required={required || undefined}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={combinedDescribedBy}
                    onClick={() => inputRef.current?.click()}
                    className="h-10 border-dashed bg-card px-4 text-sm font-medium"
                    style={{
                        borderColor:
                            'color-mix(in srgb, var(--form-text) 30%, transparent)',
                        color: 'var(--form-text)',
                    }}
                >
                    {uploading ? (
                        <Loader2 className="animate-spin" aria-hidden="true" />
                    ) : (
                        <Upload aria-hidden="true" />
                    )}
                    {uploading ? 'Mengunggah...' : uploadLabel}
                </Button>
                {uploading && progress !== null && (
                    <span
                        role="status"
                        aria-live="polite"
                        className="text-xs"
                        style={{
                            color: 'color-mix(in srgb, var(--form-text) 70%, transparent)',
                        }}
                    >
                        {progress}%
                    </span>
                )}
            </div>

            {uploading && progress !== null && (
                <Progress
                    value={progress}
                    label="Progres upload file"
                    className="h-1.5"
                />
            )}

            <p
                id={hintId}
                className="text-xs"
                style={{
                    color: 'color-mix(in srgb, var(--form-text) 65%, transparent)',
                }}
            >
                Maksimal 4 MB per file; tipe: {acceptText}.
                {maxFiles > 1 ? ` Maksimal ${maxFiles} file.` : ' Satu file.'}
                {reachedLimit && !uploading
                    ? ' Batas jumlah file tercapai; hapus file untuk mengganti.'
                    : ''}
            </p>

            {allErrors.length > 0 && (
                <ul
                    role="alert"
                    className="space-y-1 text-[13px] text-destructive"
                >
                    {allErrors.map((message, index) => (
                        <li key={`${index}-${message}`}>{message}</li>
                    ))}
                </ul>
            )}

            {currentIds.length > 0 && (
                <ul className="space-y-2">
                    {currentIds.map((id) => {
                        const meta = findMeta(id);

                        return (
                            <li
                                key={id}
                                className={cn(
                                    'flex flex-col gap-2 rounded-md border px-3 py-2 text-sm sm:flex-row sm:items-center sm:justify-between',
                                )}
                                style={{
                                    borderColor:
                                        'color-mix(in srgb, var(--form-text) 15%, transparent)',
                                    backgroundColor: 'var(--form-surface)',
                                }}
                            >
                                <div className="min-w-0 space-y-0.5">
                                    <p className="truncate font-medium">
                                        {meta
                                            ? meta.original_name
                                            : `File #${id}`}
                                    </p>
                                    {meta && (
                                        <p
                                            className="text-xs"
                                            style={{
                                                color: 'color-mix(in srgb, var(--form-text) 65%, transparent)',
                                            }}
                                        >
                                            {formatFileSize(meta.size_bytes)}
                                        </p>
                                    )}
                                </div>
                                <div className="flex shrink-0 flex-wrap items-center gap-2">
                                    {meta && (
                                        <>
                                            <a
                                                href={meta.preview_url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="inline-flex h-8 items-center gap-1.5 rounded-md px-2 text-xs font-medium underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2"
                                                style={{
                                                    color: 'var(--form-primary)',
                                                }}
                                            >
                                                <Eye
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                Lihat
                                            </a>
                                            <a
                                                href={meta.download_url}
                                                className="inline-flex h-8 items-center gap-1.5 rounded-md px-2 text-xs font-medium underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-2"
                                                style={{
                                                    color: 'var(--form-primary)',
                                                }}
                                            >
                                                <Download
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                Unduh
                                            </a>
                                        </>
                                    )}
                                    <button
                                        type="button"
                                        disabled={disabled || uploading}
                                        aria-label={
                                            meta
                                                ? `Hapus ${meta.original_name} dari jawaban`
                                                : `Hapus file #${id} dari jawaban`
                                        }
                                        onClick={() =>
                                            onChange(
                                                currentIds.filter(
                                                    (item) => item !== id,
                                                ),
                                            )
                                        }
                                        className="inline-flex h-8 items-center gap-1.5 rounded-md px-2 text-xs font-medium text-destructive underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-destructive/40 focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50"
                                    >
                                        <Trash2
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        Hapus
                                    </button>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
