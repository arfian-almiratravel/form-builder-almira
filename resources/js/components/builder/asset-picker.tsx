import { useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import { ImageOff, Upload } from 'lucide-react';
import { Progress } from '@/components/ui/progress';
import { flattenApiErrors } from '@/lib/http';
import { formatFileSize } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { FormAsset } from '@/types';

const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_BYTES = 4_194_304;

type Props = {
    value: number | null;
    onChange: (assetId: number | null) => void;
    assets: FormAsset[];
    onUpload: (
        file: File,
        onProgress: (percent: number) => void,
    ) => Promise<FormAsset>;
    disabled?: boolean;
    allowNone?: boolean;
    noneLabel?: string;
    legend?: string;
    idPrefix: string;
};

export function AssetPicker({
    value,
    onChange,
    assets,
    onUpload,
    disabled = false,
    allowNone = false,
    noneLabel = 'Tanpa gambar',
    legend = 'Aset gambar',
    idPrefix,
}: Props) {
    const inputRef = useRef<HTMLInputElement | null>(null);
    const [uploading, setUploading] = useState(false);
    const [progress, setProgress] = useState<number | null>(null);
    const [uploadErrors, setUploadErrors] = useState<string[]>([]);

    const handleFile = async (
        event: ChangeEvent<HTMLInputElement>,
    ): Promise<void> => {
        const file = event.target.files?.[0];

        if (!file) {
            return;
        }

        setUploadErrors([]);

        if (!ALLOWED_MIME.includes(file.type)) {
            setUploadErrors(['Tipe file harus JPG, PNG, atau WebP.']);
            event.target.value = '';

            return;
        }

        if (file.size > MAX_BYTES) {
            setUploadErrors(['Ukuran file maksimal 4 MB.']);
            event.target.value = '';

            return;
        }

        setUploading(true);
        setProgress(0);

        try {
            const asset = await onUpload(file, (percent) =>
                setProgress(percent),
            );
            onChange(asset.id);
            setProgress(100);
        } catch (error) {
            setUploadErrors(flattenApiErrors(error));
        } finally {
            setUploading(false);
            setProgress(null);

            if (inputRef.current) {
                inputRef.current.value = '';
            }
        }
    };

    return (
        <fieldset className="space-y-2" disabled={disabled}>
            <legend className="text-xs font-medium text-foreground">
                {legend}
            </legend>

            <div className="grid grid-cols-2 gap-2">
                {allowNone && (
                    <label
                        className={cn(
                            'flex cursor-pointer items-center gap-2 rounded-lg border p-2 text-xs',
                            value === null
                                ? 'border-primary bg-primary/5'
                                : 'border-border bg-card',
                            disabled && 'cursor-not-allowed opacity-60',
                        )}
                    >
                        <input
                            type="radio"
                            name={`${idPrefix}-asset`}
                            checked={value === null}
                            disabled={disabled}
                            onChange={() => onChange(null)}
                            className="size-3.5 accent-primary"
                        />
                        <span className="flex items-center gap-1.5">
                            <ImageOff
                                className="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            {noneLabel}
                        </span>
                    </label>
                )}

                {assets.map((asset) => (
                    <label
                        key={asset.id}
                        className={cn(
                            'flex cursor-pointer flex-col gap-1 rounded-lg border p-2 text-xs',
                            value === asset.id
                                ? 'border-primary bg-primary/5'
                                : 'border-border bg-card',
                            disabled && 'cursor-not-allowed opacity-60',
                        )}
                    >
                        <span className="flex items-center gap-2">
                            <input
                                type="radio"
                                name={`${idPrefix}-asset`}
                                checked={value === asset.id}
                                disabled={disabled}
                                onChange={() => onChange(asset.id)}
                                className="size-3.5 accent-primary"
                            />
                            <img
                                src={asset.url}
                                alt=""
                                className="h-10 w-10 rounded border border-border object-cover"
                            />
                        </span>
                        <span
                            className="truncate font-medium"
                            title={asset.name}
                        >
                            {asset.name}
                        </span>
                        <span className="text-[11px] text-muted-foreground">
                            {formatFileSize(asset.size_bytes)}
                        </span>
                    </label>
                ))}
            </div>

            {assets.length === 0 && !allowNone && (
                <p className="text-xs text-muted-foreground">
                    Belum ada aset gambar. Unggah gambar terlebih dahulu.
                </p>
            )}

            {!disabled && (
                <div className="space-y-1.5">
                    <input
                        ref={inputRef}
                        id={`${idPrefix}-upload`}
                        type="file"
                        accept={ALLOWED_MIME.join(',')}
                        onChange={(event) => void handleFile(event)}
                        disabled={uploading || disabled}
                        aria-label="Unggah gambar baru (JPG, PNG, WebP, maksimal 4 MB)"
                        className="block w-full cursor-pointer text-xs text-muted-foreground file:mr-2 file:cursor-pointer file:rounded-md file:border-0 file:bg-secondary file:px-2.5 file:py-1.5 file:text-xs file:font-medium file:text-secondary-foreground disabled:cursor-not-allowed disabled:opacity-60"
                    />
                    <p className="text-[11px] text-muted-foreground">
                        JPG, PNG, atau WebP; maksimal 4 MB.
                    </p>
                </div>
            )}

            {uploading && (
                <div className="space-y-1">
                    <Progress
                        value={progress ?? 0}
                        label="Progres unggah gambar"
                    />
                    <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <Upload className="size-3.5" aria-hidden="true" />
                        Mengunggah… {progress ?? 0}%
                    </p>
                </div>
            )}

            {uploadErrors.length > 0 && (
                <div
                    role="alert"
                    className="rounded-md border border-destructive/40 bg-destructive/5 px-2.5 py-2 text-xs text-destructive"
                >
                    <ul className="list-disc space-y-0.5 pl-4">
                        {uploadErrors.map((message) => (
                            <li key={message}>{message}</li>
                        ))}
                    </ul>
                </div>
            )}

            {disabled && (
                <p className="text-[11px] text-muted-foreground">
                    Form diarsipkan: aset tidak dapat diubah.
                </p>
            )}
        </fieldset>
    );
}
