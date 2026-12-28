import { AssetPicker } from '@/components/builder/asset-picker';
import {
    InspectorItem,
    InspectorSection,
    IssuesAlert,
} from '@/components/builder/inspector-ui';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import {
    isValidHexColor,
    isValidHttpsUrl,
    settingsFromSchema,
} from '@/lib/schema-utils';
import type { FormAsset, FormSchema, FormSettings, FormTheme } from '@/types';

type Props = {
    schema: FormSchema;
    disabled: boolean;
    issues: string[];
    assets: FormAsset[];
    onUploadAsset: (
        file: File,
        onProgress: (percent: number) => void,
    ) => Promise<FormAsset>;
    onChange: (nextSchema: FormSchema) => void;
};

const THEME_FIELDS: Array<{
    key: keyof FormTheme;
    label: string;
    hint: string;
}> = [
    {
        key: 'primaryColor',
        label: 'Warna utama',
        hint: 'Tombol kirim & aksen form.',
    },
    {
        key: 'buttonTextColor',
        label: 'Warna teks tombol',
        hint: 'Teks di atas tombol kirim.',
    },
    {
        key: 'backgroundColor',
        label: 'Latar halaman',
        hint: 'Latar area form.',
    },
    {
        key: 'surfaceColor',
        label: 'Latar kartu section',
        hint: 'Permukaan kartu pertanyaan.',
    },
    {
        key: 'textColor',
        label: 'Warna teks utama',
        hint: 'Judul, label, dan isi form.',
    },
];

function ColorField({
    id,
    label,
    hint,
    value,
    disabled,
    onChange,
}: {
    id: string;
    label: string;
    hint?: string;
    value: string;
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    const valid = isValidHexColor(value);

    return (
        <InspectorItem
            label={label}
            htmlFor={id}
            hint={hint}
            error={valid ? null : 'Format warna harus hex #RRGGBB.'}
        >
            <div className="flex items-center gap-2">
                <input
                    type="color"
                    value={valid ? value : '#000000'}
                    disabled={disabled}
                    aria-label={`Pilih ${label.toLowerCase()}`}
                    onChange={(event) => onChange(event.target.value)}
                    className="h-9 w-11 shrink-0 cursor-pointer rounded-md border border-input bg-card p-1 disabled:cursor-not-allowed disabled:opacity-50"
                />
                <Input
                    id={id}
                    value={value}
                    maxLength={7}
                    disabled={disabled}
                    aria-invalid={valid ? undefined : true}
                    className="font-mono text-xs"
                    onChange={(event) => onChange(event.target.value)}
                />
            </div>
        </InspectorItem>
    );
}

export function FormSettingsInspector({
    schema,
    disabled,
    issues,
    assets,
    onUploadAsset,
    onChange,
}: Props) {
    const settings = settingsFromSchema(schema);
    const redirectEnabled = settings.submitRedirectEnabled === true;
    const redirectUrlValue = settings.submitRedirectUrl ?? '';
    const redirectUrlError =
        redirectEnabled && !isValidHttpsUrl(redirectUrlValue)
            ? redirectUrlValue.trim() === ''
                ? 'URL pengalihan wajib diisi saat pengalihan aktif.'
                : 'URL harus diawali https:// dan valid (contoh https://wa.me/628123456789).'
            : null;

    const patchSettings = (patch: Partial<FormSettings>): void => {
        onChange({
            ...schema,
            settings: {
                ...schema.settings,
                ...patch,
            },
        });
    };

    const patchHeader = (
        patch: Partial<NonNullable<FormSettings['header']>>,
    ): void => {
        patchSettings({
            header: {
                ...settings.header,
                ...patch,
            },
        });
    };

    const patchFooter = (
        patch: Partial<NonNullable<FormSettings['footer']>>,
    ): void => {
        patchSettings({
            footer: {
                ...settings.footer,
                ...patch,
            },
        });
    };

    const patchTheme = (key: keyof FormTheme, value: string): void => {
        patchSettings({
            theme: {
                ...settings.theme,
                [key]: value,
            },
        });
    };

    return (
        <div className="space-y-4">
            {issues.length > 0 && (
                <IssuesAlert
                    title="Pengaturan form perlu diperbaiki"
                    issues={issues}
                />
            )}

            <InspectorSection
                title="Header"
                description="Logo, judul, dan subjudul yang tampil di atas form."
            >
                <AssetPicker
                    value={settings.header.assetId ?? null}
                    onChange={(assetId) => patchHeader({ assetId })}
                    assets={assets}
                    onUpload={onUploadAsset}
                    disabled={disabled}
                    allowNone
                    noneLabel="Tanpa logo"
                    legend="Logo header (opsional)"
                    idPrefix="header-logo"
                />

                <InspectorItem
                    label="Judul header"
                    htmlFor="settings-header-title"
                    hint="1–200 karakter."
                    required
                >
                    <Input
                        id="settings-header-title"
                        value={settings.header.title ?? ''}
                        maxLength={200}
                        disabled={disabled}
                        onChange={(event) =>
                            patchHeader({ title: event.target.value })
                        }
                    />
                </InspectorItem>

                <InspectorItem
                    label="Subjudul header"
                    htmlFor="settings-header-subtitle"
                    hint="Opsional, maksimal 300 karakter."
                >
                    <Textarea
                        id="settings-header-subtitle"
                        rows={2}
                        maxLength={300}
                        value={settings.header.subtitle ?? ''}
                        disabled={disabled}
                        onChange={(event) =>
                            patchHeader({
                                subtitle:
                                    event.target.value === ''
                                        ? null
                                        : event.target.value,
                            })
                        }
                    />
                </InspectorItem>
            </InspectorSection>

            <InspectorSection
                title="Tema"
                description="Warna hex #RRGGBB; tidak ada CSS/HTML/JS bebas."
            >
                {THEME_FIELDS.map((item) => (
                    <ColorField
                        key={item.key}
                        id={`settings-theme-${item.key}`}
                        label={item.label}
                        hint={item.hint}
                        value={settings.theme[item.key]}
                        disabled={disabled}
                        onChange={(value) => patchTheme(item.key, value)}
                    />
                ))}
            </InspectorSection>

            <InspectorSection
                title="Footer"
                description="Footer tampil di bawah form bila teks diisi."
            >
                <InspectorItem
                    label="Teks footer"
                    htmlFor="settings-footer-text"
                    hint="Opsional, maksimal 300 karakter."
                >
                    <Textarea
                        id="settings-footer-text"
                        rows={2}
                        maxLength={300}
                        value={settings.footer.text ?? ''}
                        disabled={disabled}
                        onChange={(event) =>
                            patchFooter({
                                text:
                                    event.target.value === ''
                                        ? null
                                        : event.target.value,
                            })
                        }
                    />
                </InspectorItem>

                <ColorField
                    id="settings-footer-background"
                    label="Warna latar footer"
                    value={settings.footer.backgroundColor ?? '#e87722'}
                    disabled={disabled}
                    onChange={(value) =>
                        patchFooter({ backgroundColor: value })
                    }
                />
            </InspectorSection>

            <InspectorSection title="Tombol & pesan">
                <InspectorItem
                    label="Label tombol kirim"
                    htmlFor="settings-submit-label"
                    hint="1–80 karakter."
                    required
                >
                    <Input
                        id="settings-submit-label"
                        value={settings.submitLabel}
                        maxLength={80}
                        disabled={disabled}
                        onChange={(event) =>
                            patchSettings({ submitLabel: event.target.value })
                        }
                    />
                </InspectorItem>

                <InspectorItem
                    label="Pesan sukses"
                    htmlFor="settings-success-message"
                    hint="1–255 karakter."
                    required
                >
                    <Textarea
                        id="settings-success-message"
                        rows={2}
                        maxLength={255}
                        value={settings.successMessage}
                        disabled={disabled}
                        onChange={(event) =>
                            patchSettings({
                                successMessage: event.target.value,
                            })
                        }
                    />
                </InspectorItem>

                <div className="space-y-3 rounded-lg border border-border p-3">
                    <label className="flex items-start gap-2 text-sm">
                        <Checkbox
                            checked={redirectEnabled}
                            disabled={disabled}
                            onCheckedChange={(checked) =>
                                patchSettings({
                                    submitRedirectEnabled: checked === true,
                                })
                            }
                            aria-label="Arahkan tombol kirim ke link"
                        />
                        <span className="space-y-0.5">
                            <span className="block font-medium">
                                Arahkan tombol Kirim ke link
                            </span>
                            <span className="block text-xs text-muted-foreground">
                                Setelah jawaban tersimpan, link dibuka di tab
                                baru. Cocok untuk WhatsApp (wa.me) atau link
                                lain.
                            </span>
                        </span>
                    </label>

                    {redirectEnabled && (
                        <InspectorItem
                            label="URL pengalihan"
                            htmlFor="settings-submit-redirect-url"
                            hint="Hanya https://, maksimal 2048 karakter. Encode spasi sebagai %20. Contoh: https://wa.me/628123456789?text=Halo%20saya"
                            error={redirectUrlError}
                            required
                        >
                            <Input
                                id="settings-submit-redirect-url"
                                type="url"
                                inputMode="url"
                                autoComplete="off"
                                spellCheck={false}
                                placeholder="https://wa.me/628123456789"
                                maxLength={2048}
                                value={redirectUrlValue}
                                disabled={disabled}
                                aria-invalid={
                                    redirectUrlError ? true : undefined
                                }
                                onChange={(event) =>
                                    patchSettings({
                                        submitRedirectUrl:
                                            event.target.value === ''
                                                ? null
                                                : event.target.value,
                                    })
                                }
                            />
                        </InspectorItem>
                    )}
                </div>
            </InspectorSection>
        </div>
    );
}
