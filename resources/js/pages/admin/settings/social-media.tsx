import { Head, useForm } from '@inertiajs/react';
import { Info, Loader2, Save } from 'lucide-react';
import { PageHeader } from '@/components/app/page-header';
import { SocialLinks, SocialPlatformIcon } from '@/components/social-links';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { contrastTextColor } from '@/lib/color';
import { formatDateTime } from '@/lib/format';
import type {
    AdminSocialMediaSettingsProps,
    SocialLink,
    SocialPlatform,
} from '@/types';

type SocialMediaField =
    | 'instagram_url'
    | 'tiktok_url'
    | 'facebook_url'
    | 'youtube_url'
    | 'linkedin_url';

type SocialMediaFormData = Record<SocialMediaField, string>;

type FieldConfig = {
    field: SocialMediaField;
    platform: SocialPlatform;
    label: string;
    placeholder: string;
};

const FIELDS: FieldConfig[] = [
    {
        field: 'instagram_url',
        platform: 'instagram',
        label: 'Instagram',
        placeholder: 'https://www.instagram.com/almiratravelofficial/',
    },
    {
        field: 'tiktok_url',
        platform: 'tiktok',
        label: 'TikTok',
        placeholder: 'https://www.tiktok.com/@almiratravel_official',
    },
    {
        field: 'facebook_url',
        platform: 'facebook',
        label: 'Facebook',
        placeholder: 'https://www.facebook.com/travelalmira',
    },
    {
        field: 'youtube_url',
        platform: 'youtube',
        label: 'YouTube',
        placeholder: 'https://www.youtube.com/channel/UCm3q8zWjouBe4nuD-oRw3eQ',
    },
    {
        field: 'linkedin_url',
        platform: 'linkedin',
        label: 'LinkedIn',
        placeholder: 'https://www.linkedin.com/company/almira-travel/about/',
    },
];

export default function AdminSocialMediaSettings({
    socialMedia,
}: AdminSocialMediaSettingsProps) {
    const form = useForm<SocialMediaFormData>({
        instagram_url: socialMedia.instagram_url ?? '',
        tiktok_url: socialMedia.tiktok_url ?? '',
        facebook_url: socialMedia.facebook_url ?? '',
        youtube_url: socialMedia.youtube_url ?? '',
        linkedin_url: socialMedia.linkedin_url ?? '',
    });

    const previewLinks: SocialLink[] = FIELDS.flatMap((item) => {
        const url = form.data[item.field].trim();

        return url === ''
            ? []
            : [
                  {
                      platform: item.platform,
                      label: item.label,
                      url,
                  },
              ];
    });

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        form.put('/admin/settings/social-media', {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Sosial Media" />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Sosial Media"
                    description="Atur tautan akun sosial media resmi Almira Travel yang tampil di halaman form publik."
                />

                <Alert>
                    <Info aria-hidden="true" />
                    <AlertTitle>Informasi</AlertTitle>
                    <AlertDescription className="space-y-1">
                        <p>
                            Tautan tampil di sisi kanan footer form (bar warna
                            footer) pada halaman form mandiri{' '}
                            <code>/{'{slug}'}</code> dan bar footer di layar
                            sukses setelah pengiriman. Tautan tidak ditampilkan
                            pada form yang di-embed ke halaman lain.
                        </p>
                        <p>
                            Perubahan langsung berlaku untuk semua form tanpa
                            perlu publish ulang. Kosongkan URL untuk
                            menyembunyikan ikon platform tersebut.
                        </p>
                    </AlertDescription>
                </Alert>

                <form
                    onSubmit={submit}
                    className="space-y-5 rounded-xl border border-border bg-card p-4 md:p-6"
                    noValidate
                >
                    <div className="space-y-1">
                        <h2 className="text-base font-semibold text-foreground">
                            Tautan akun resmi
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Gunakan alamat lengkap yang diawali{' '}
                            <code>https://</code>. Hanya platform yang diisi
                            yang ditampilkan di halaman publik.
                        </p>
                    </div>

                    <div className="grid gap-4 lg:grid-cols-2">
                        {FIELDS.map((item) => {
                            const error = (
                                form.errors as Record<
                                    string,
                                    string | undefined
                                >
                            )[item.field];
                            const inputId = `social-media-${item.field}`;
                            const errorId = `${inputId}-error`;

                            return (
                                <div
                                    key={item.field}
                                    className="space-y-2 rounded-lg border border-border p-3"
                                >
                                    <Label
                                        htmlFor={inputId}
                                        className="flex items-center gap-2"
                                    >
                                        <span className="flex size-7 items-center justify-center rounded-full bg-primary/10 text-primary">
                                            <SocialPlatformIcon
                                                platform={item.platform}
                                                className="size-4"
                                            />
                                        </span>
                                        {item.label}
                                    </Label>
                                    <Input
                                        id={inputId}
                                        name={item.field}
                                        type="url"
                                        inputMode="url"
                                        value={form.data[item.field]}
                                        onChange={(event) => {
                                            form.setData(
                                                item.field,
                                                event.target.value,
                                            );
                                            form.clearErrors(item.field);
                                        }}
                                        placeholder={item.placeholder}
                                        autoComplete="off"
                                        spellCheck={false}
                                        maxLength={2048}
                                        disabled={form.processing}
                                        aria-invalid={error ? true : undefined}
                                        aria-describedby={
                                            error ? errorId : undefined
                                        }
                                        className="font-mono text-xs"
                                    />
                                    {error && (
                                        <p
                                            id={errorId}
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {error}
                                        </p>
                                    )}
                                </div>
                            );
                        })}
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Save aria-hidden="true" />
                            )}
                            {form.processing
                                ? 'Menyimpan...'
                                : 'Simpan Tautan Sosial Media'}
                        </Button>
                        {socialMedia.updated_at && (
                            <p className="text-xs text-muted-foreground">
                                Terakhir diperbarui:{' '}
                                {formatDateTime(socialMedia.updated_at)}
                            </p>
                        )}
                    </div>
                </form>

                <section className="space-y-4 rounded-xl border border-border bg-card p-4 md:p-6">
                    <div className="space-y-1">
                        <h2 className="text-base font-semibold text-foreground">
                            Pratinjau footer
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Ikon tampil di sisi kanan footer form (mengikuti
                            teks dan warna footer masing-masing form) sesuai URL
                            yang sedang diisi.
                        </p>
                    </div>
                    <div className="overflow-hidden rounded-lg border border-border">
                        <div className="bg-muted/40 px-4 py-3 text-xs text-muted-foreground">
                            Area isi form
                        </div>
                        <div
                            className="grid grid-cols-1 items-center gap-3 px-4 py-4 text-center text-sm sm:grid-cols-[1fr_auto_1fr]"
                            style={{
                                backgroundColor: '#e87722',
                                color: contrastTextColor('#e87722'),
                            }}
                        >
                            <p className="font-medium sm:col-start-2">
                                PT. Almira Berkah Abadi
                            </p>
                            {previewLinks.length > 0 && (
                                <div className="flex justify-center sm:col-start-3 sm:justify-end">
                                    <SocialLinks
                                        links={previewLinks}
                                        variant="onColor"
                                    />
                                </div>
                            )}
                        </div>
                    </div>
                    {previewLinks.length === 0 && (
                        <p className="rounded-lg border border-dashed border-border px-4 py-4 text-center text-sm text-muted-foreground">
                            Belum ada URL yang diisi. Footer form tetap tampil
                            tanpa ikon sosial media.
                        </p>
                    )}
                </section>
            </div>
        </>
    );
}

AdminSocialMediaSettings.layout = {
    breadcrumbs: [
        {
            title: 'Sosial Media',
            href: '/admin/settings/social-media',
        },
    ],
};
