import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Code,
    Info,
    Loader2,
    Save,
} from 'lucide-react';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { AdminFormGoogleTagManagerProps } from '@/types';

type GtmFormData = {
    enabled: boolean;
    container_id: string;
};

export default function AdminFormGoogleTagManager({
    form,
    gtm,
}: AdminFormGoogleTagManagerProps) {
    const gtmForm = useForm<GtmFormData>({
        enabled: gtm.enabled,
        container_id: gtm.container_id ?? '',
    });

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (gtmForm.processing) {
            return;
        }

        gtmForm.put(
            `/admin/forms/${form.slug}/integrations/google-tag-manager`,
            {
                preserveScroll: true,
            },
        );
    };

    const containerError = (
        gtmForm.errors as Record<string, string | undefined>
    ).container_id;
    const enabledError = (gtmForm.errors as Record<string, string | undefined>)
        .enabled;

    return (
        <>
            <Head title="Google Tag Manager" />

            <div className="space-y-6 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href="/admin/forms">
                            <ArrowLeft aria-hidden="true" />
                            Kembali ke Kelola Form
                        </Link>
                    </Button>
                </div>

                <PageHeader
                    title="Integrasi Google Tag Manager"
                    description={`Atur pelacakan event halaman publik untuk form "${form.name}".`}
                />

                {form.status !== 'published' && (
                    <Alert>
                        <Info aria-hidden="true" />
                        <AlertTitle>Form belum dipublikasikan</AlertTitle>
                        <AlertDescription>
                            Integrasi hanya dimuat di halaman publik ketika form
                            berstatus published. Pengaturan tetap dapat disimpan
                            sekarang dan berlaku setelah form dipublikasikan.
                        </AlertDescription>
                    </Alert>
                )}

                <Alert className="border-brand-accent/50 bg-brand-accent/10">
                    <AlertTriangle aria-hidden="true" />
                    <AlertTitle>Pertimbangan keamanan & privasi</AlertTitle>
                    <AlertDescription className="space-y-2">
                        <p>
                            Google Tag Manager mengeksekusi script pihak ketiga
                            yang dikonfigurasi di luar aplikasi dan secara
                            teknis dapat membaca elemen halaman (DOM). Hanya
                            aktifkan untuk container yang Anda percaya.
                        </p>
                        <p>
                            Aplikasi tidak mengirim jawaban form atau data
                            pribadi responden ke dataLayer. Pastikan tag di
                            dalam container juga tidak mengambil data sensitif
                            dari halaman. MVP ini tidak menyediakan banner
                            consent bawaan; Admin bertanggung jawab atas
                            tag/cookie yang dipasang.
                        </p>
                        <p>
                            Snippet GTM hanya dimuat di halaman publik{' '}
                            <code className="rounded bg-background/60 px-1 py-0.5 text-xs">
                                /forms/{form.slug}
                            </code>{' '}
                            untuk pengunjung tamu (tanpa login). Pengguna
                            internal yang login tidak dimuat GTM dan tidak
                            mengirim event.
                        </p>
                    </AlertDescription>
                </Alert>

                <form
                    onSubmit={submit}
                    className="space-y-5 rounded-xl border border-border bg-card p-4 md:p-6"
                    noValidate
                >
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="gtm-enabled"
                            checked={gtmForm.data.enabled}
                            onCheckedChange={(checked) => {
                                gtmForm.setData('enabled', checked === true);
                                gtmForm.clearErrors('enabled');
                            }}
                            disabled={gtmForm.processing}
                            aria-invalid={enabledError ? true : undefined}
                            aria-describedby={
                                enabledError ? 'gtm-enabled-error' : undefined
                            }
                        />
                        <div className="space-y-1">
                            <Label
                                htmlFor="gtm-enabled"
                                className="font-medium text-foreground"
                            >
                                Aktifkan Google Tag Manager untuk form ini
                            </Label>
                            <p className="text-sm text-muted-foreground">
                                Snippet resmi GTM dipasang otomatis oleh
                                aplikasi di bagian head dan awal body halaman
                                publik.
                            </p>
                            {enabledError && (
                                <p
                                    id="gtm-enabled-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {enabledError}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="gtm-container-id">
                            GTM Container ID
                        </Label>
                        <Input
                            id="gtm-container-id"
                            name="container_id"
                            value={gtmForm.data.container_id}
                            onChange={(event) => {
                                gtmForm.setData(
                                    'container_id',
                                    event.target.value.toUpperCase(),
                                );
                                gtmForm.clearErrors('container_id');
                            }}
                            placeholder="GTM-XXXXXXX"
                            autoComplete="off"
                            spellCheck={false}
                            maxLength={20}
                            disabled={gtmForm.processing}
                            aria-invalid={containerError ? true : undefined}
                            aria-describedby={
                                containerError
                                    ? 'gtm-container-id-error'
                                    : 'gtm-container-id-hint'
                            }
                        />
                        {containerError ? (
                            <p
                                id="gtm-container-id-error"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {containerError}
                            </p>
                        ) : (
                            <p
                                id="gtm-container-id-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Format <code>GTM-XXXXXXX</code> (tujuh huruf
                                kapital/angka setelah tanda hubung). Container
                                ID boleh sama untuk beberapa form. Tidak perlu
                                OAuth, API key, atau script tambahan.
                            </p>
                        )}
                    </div>

                    <div className="flex items-center gap-3">
                        <Button type="submit" disabled={gtmForm.processing}>
                            {gtmForm.processing ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Save aria-hidden="true" />
                            )}
                            {gtmForm.processing
                                ? 'Menyimpan...'
                                : 'Simpan Pengaturan'}
                        </Button>
                        <p className="text-xs text-muted-foreground">
                            Status tersimpan:{' '}
                            <span className="font-medium text-foreground">
                                {gtm.enabled ? 'Aktif' : 'Nonaktif'}
                            </span>
                            {gtm.container_id ? ` · ${gtm.container_id}` : ''}
                        </p>
                    </div>
                </form>

                <section className="space-y-4 rounded-xl border border-border bg-card p-4 md:p-6">
                    <div className="flex items-start gap-3">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                            <Code className="size-4" aria-hidden="true" />
                        </span>
                        <div className="space-y-1">
                            <h2 className="text-base font-semibold text-foreground">
                                Panduan singkat & event
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Buat trigger Custom Event di Google Tag Manager,
                                lalu pasang tag Google Ads Conversion, GA4, atau
                                Meta Pixel sesuai kebutuhan.
                            </p>
                        </div>
                    </div>

                    <ol className="list-decimal space-y-2 pl-5 text-sm text-muted-foreground">
                        <li>
                            Buka Google Tag Manager, pilih container, lalu salin
                            Container ID (<code>GTM-XXXXXXX</code>).
                        </li>
                        <li>
                            Tempel Container ID di formulir ini, aktifkan
                            integrasi, lalu simpan.
                        </li>
                        <li>
                            Di GTM, buat trigger Custom Event untuk{' '}
                            <code>Almira.FormPageView</code> dan{' '}
                            <code>Almira.FormSubmitted</code>, lalu pasang tag
                            tujuan pada trigger tersebut.
                        </li>
                        <li>
                            Uji dengan mode Pratinjau (Preview) GTM dan Tag
                            Assistant di jendela incognito (sebagai tamu) pada
                            URL form publik <code>/forms/{form.slug}</code>.
                        </li>
                    </ol>

                    <div className="grid gap-3 rounded-lg border border-border bg-muted/20 p-4 text-sm">
                        <div className="space-y-1">
                            <p className="font-medium text-foreground">
                                <code>Almira.FormPageView</code>
                            </p>
                            <p className="text-muted-foreground">
                                Dikirim sekali saat halaman form publik dibuka
                                oleh tamu. Tidak dikirim pada halaman sukses{' '}
                                <code>?submitted=1</code>.
                            </p>
                        </div>
                        <div className="space-y-1">
                            <p className="font-medium text-foreground">
                                <code>Almira.FormSubmitted</code>
                            </p>
                            <p className="text-muted-foreground">
                                Dikirim sekali hanya setelah server
                                mengonfirmasi submission baru berhasil. Tidak
                                dikirim saat validasi gagal, retry idempotent,
                                reload halaman sukses, atau edit submission.
                            </p>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Payload tanpa PII/jawaban: <code>event</code>,{' '}
                            <code>event_id</code> (dedup), <code>form_id</code>,{' '}
                            <code>form_slug</code>, <code>form_name</code>, dan{' '}
                            <code>page_url</code> (tanpa query).
                        </p>
                    </div>
                </section>
            </div>
        </>
    );
}

AdminFormGoogleTagManager.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
        {
            title: 'Integrasi Google Tag Manager',
            href: '/admin/forms',
        },
    ],
};
