import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Info,
    Loader2,
    Save,
    Target,
} from 'lucide-react';
import { PageHeader } from '@/components/app/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    META_PIXEL_CUSTOM_SUBMIT_EVENT,
    META_PIXEL_SUBMIT_EVENTS,
} from '@/lib/meta-pixel-events';
import type { AdminFormMetaPixelProps } from '@/types';

type MetaPixelFormData = {
    enabled: boolean;
    pixel_id: string;
    submit_event: string;
};

const SELECT_CLASS =
    'flex h-9 w-full rounded-md border border-input bg-card px-3 py-1 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-destructive/20';

export default function AdminFormMetaPixel({
    form,
    metaPixel,
}: AdminFormMetaPixelProps) {
    const pixelForm = useForm<MetaPixelFormData>({
        enabled: metaPixel.enabled,
        pixel_id: metaPixel.pixel_id ?? '',
        submit_event: metaPixel.submit_event,
    });

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (pixelForm.processing) {
            return;
        }

        pixelForm.put(`/admin/forms/${form.slug}/integrations/meta-pixel`, {
            preserveScroll: true,
        });
    };

    const pixelError = (pixelForm.errors as Record<string, string | undefined>)
        .pixel_id;
    const enabledError = (
        pixelForm.errors as Record<string, string | undefined>
    ).enabled;
    const submitEventError = (
        pixelForm.errors as Record<string, string | undefined>
    ).submit_event;

    return (
        <>
            <Head title="Meta Pixel" />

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
                    title="Integrasi Meta Pixel"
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
                    <AlertTitle>
                        Pertimbangan keamanan, privasi & double-count
                    </AlertTitle>
                    <AlertDescription className="space-y-2">
                        <p>
                            Meta Pixel adalah script pihak ketiga yang dapat
                            membaca elemen halaman (DOM) dan memasang cookie.
                            Hanya aktifkan untuk Pixel yang Anda percaya.
                        </p>
                        <p>
                            Aplikasi tidak mengirim jawaban form atau data
                            pribadi responden ke Meta; event hanya memuat
                            metadata form non-PII. MVP ini tidak menyediakan
                            banner consent bawaan; Admin bertanggung jawab atas
                            script/cookie yang dipasang.
                        </p>
                        <p>
                            Jangan memasang Pixel ID yang sama lewat tag di
                            Google Tag Manager sekaligus lewat integrasi ini
                            agar event PageView dan submission tidak terhitung
                            ganda. GTM dan Meta Pixel tetap boleh aktif
                            bersamaan bila GTM dipakai untuk tag lain.
                        </p>
                        <p>
                            Snippet hanya dimuat di halaman publik{' '}
                            <code className="rounded bg-background/60 px-1 py-0.5 text-xs">
                                /forms/{form.slug}
                            </code>{' '}
                            untuk pengunjung tamu (tanpa login). Pengguna
                            internal yang login tidak dimuat Pixel dan tidak
                            mengirim event. Ad blocker atau Do Not Track dapat
                            membuat angka analitik Meta berbeda dari jumlah
                            submission.
                        </p>
                        <p>
                            Semua event standar Meta (kecuali{' '}
                            <code>PageView</code>) tersedia untuk event submit.
                            Pilih hanya event yang sesuai aksi nyata form; event
                            e-commerce seperti <code>Purchase</code>,{' '}
                            <code>AddPaymentInfo</code>,{' '}
                            <code>AddCustomerInfo</code>, <code>AddToCart</code>
                            , dan lainnya membutuhkan data transaksi/produk yang
                            mungkin tidak tersedia di form sehingga dapat
                            membuat laporan/optimasi iklan tidak akurat.{' '}
                            <code>PageView</code> tetap dikirim terpisah setiap
                            halaman dibuka.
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
                            id="meta-pixel-enabled"
                            checked={pixelForm.data.enabled}
                            onCheckedChange={(checked) => {
                                pixelForm.setData('enabled', checked === true);
                                pixelForm.clearErrors('enabled');
                            }}
                            disabled={pixelForm.processing}
                            aria-invalid={enabledError ? true : undefined}
                            aria-describedby={
                                enabledError
                                    ? 'meta-pixel-enabled-error'
                                    : undefined
                            }
                        />
                        <div className="space-y-1">
                            <Label
                                htmlFor="meta-pixel-enabled"
                                className="font-medium text-foreground"
                            >
                                Aktifkan Meta Pixel untuk form ini
                            </Label>
                            <p className="text-sm text-muted-foreground">
                                Base code resmi Meta Pixel dipasang otomatis
                                oleh aplikasi di bagian head halaman publik.
                            </p>
                            {enabledError && (
                                <p
                                    id="meta-pixel-enabled-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {enabledError}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="meta-pixel-id">Pixel ID</Label>
                        <Input
                            id="meta-pixel-id"
                            name="pixel_id"
                            value={pixelForm.data.pixel_id}
                            onChange={(event) => {
                                pixelForm.setData(
                                    'pixel_id',
                                    event.target.value.replace(/\D/g, ''),
                                );
                                pixelForm.clearErrors('pixel_id');
                            }}
                            placeholder="123456789012345"
                            inputMode="numeric"
                            autoComplete="off"
                            spellCheck={false}
                            maxLength={20}
                            disabled={pixelForm.processing}
                            aria-invalid={pixelError ? true : undefined}
                            aria-describedby={
                                pixelError
                                    ? 'meta-pixel-id-error'
                                    : 'meta-pixel-id-hint'
                            }
                        />
                        {pixelError ? (
                            <p
                                id="meta-pixel-id-error"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {pixelError}
                            </p>
                        ) : (
                            <p
                                id="meta-pixel-id-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Hanya angka (10-20 digit). Pixel ID boleh sama
                                untuk beberapa form. Tidak perlu OAuth, API key,
                                atau script tambahan.
                            </p>
                        )}
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="meta-pixel-submit-event">
                            Event Meta Pixel saat submit berhasil
                        </Label>
                        <select
                            id="meta-pixel-submit-event"
                            name="submit_event"
                            value={pixelForm.data.submit_event}
                            onChange={(event) => {
                                pixelForm.setData(
                                    'submit_event',
                                    event.target.value,
                                );
                                pixelForm.clearErrors('submit_event');
                            }}
                            disabled={pixelForm.processing}
                            className={SELECT_CLASS}
                            aria-invalid={submitEventError ? true : undefined}
                            aria-describedby={
                                submitEventError
                                    ? 'meta-pixel-submit-event-error'
                                    : 'meta-pixel-submit-event-hint'
                            }
                        >
                            <option value={META_PIXEL_CUSTOM_SUBMIT_EVENT}>
                                Custom — {META_PIXEL_CUSTOM_SUBMIT_EVENT}{' '}
                                (default)
                            </option>
                            {META_PIXEL_SUBMIT_EVENTS.filter(
                                (event) =>
                                    event !== META_PIXEL_CUSTOM_SUBMIT_EVENT,
                            ).map((event) => (
                                <option key={event} value={event}>
                                    {event}
                                </option>
                            ))}
                        </select>
                        {submitEventError ? (
                            <p
                                id="meta-pixel-submit-event-error"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {submitEventError}
                            </p>
                        ) : (
                            <p
                                id="meta-pixel-submit-event-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Dikirim sekali saat submit tamu baru berhasil
                                dengan <code>eventID</code>; PageView tetap
                                dikirim terpisah saat halaman dibuka. Custom
                                memakai <code>trackCustom</code>, event standar
                                memakai <code>track</code>. Pilihan ini juga
                                dipakai snippet Embed.
                            </p>
                        )}
                    </div>

                    <div className="flex items-center gap-3">
                        <Button type="submit" disabled={pixelForm.processing}>
                            {pixelForm.processing ? (
                                <Loader2
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Save aria-hidden="true" />
                            )}
                            {pixelForm.processing
                                ? 'Menyimpan...'
                                : 'Simpan Pengaturan'}
                        </Button>
                        <p className="text-xs text-muted-foreground">
                            Status tersimpan:{' '}
                            <span className="font-medium text-foreground">
                                {metaPixel.enabled ? 'Aktif' : 'Nonaktif'}
                            </span>
                            {metaPixel.pixel_id
                                ? ` · ${metaPixel.pixel_id}`
                                : ''}
                            {` · event ${metaPixel.submit_event}`}
                        </p>
                    </div>
                </form>

                <section className="space-y-4 rounded-xl border border-border bg-card p-4 md:p-6">
                    <div className="flex items-start gap-3">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                            <Target className="size-4" aria-hidden="true" />
                        </span>
                        <div className="space-y-1">
                            <h2 className="text-base font-semibold text-foreground">
                                Panduan singkat & event
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Meta Pixel mengirim event ke Meta Events Manager
                                untuk pelacakan konversi iklan Meta.
                            </p>
                        </div>
                    </div>

                    <ol className="list-decimal space-y-2 pl-5 text-sm text-muted-foreground">
                        <li>
                            Buka Meta Events Manager, pilih data source Pixel,
                            lalu salin Pixel ID (hanya angka).
                        </li>
                        <li>
                            Tempel Pixel ID di formulir ini, aktifkan integrasi,
                            pilih event saat submit berhasil, lalu simpan.
                        </li>
                        <li>
                            Uji di jendela incognito (tamu) pada{' '}
                            <code>/forms/{form.slug}</code> memakai Meta Pixel
                            Helper atau Test Events di Events Manager.
                        </li>
                        <li>
                            Pastikan event <code>PageView</code> muncul sekali
                            saat halaman dibuka dan event submit terpilih (
                            <code>{metaPixel.submit_event}</code>) muncul sekali
                            setelah submit tamu baru berhasil.
                        </li>
                    </ol>

                    <div className="grid gap-3 rounded-lg border border-border bg-muted/20 p-4 text-sm">
                        <div className="space-y-1">
                            <p className="font-medium text-foreground">
                                <code>PageView</code> (standar Meta)
                            </p>
                            <p className="text-muted-foreground">
                                Dikirim sekali saat halaman form normal dibuka
                                oleh tamu. Tidak dikirim pada halaman sukses{' '}
                                <code>?submitted=1</code>.
                            </p>
                        </div>
                        <div className="space-y-1">
                            <p className="font-medium text-foreground">
                                <code>{metaPixel.submit_event}</code>{' '}
                                {metaPixel.submit_event ===
                                META_PIXEL_CUSTOM_SUBMIT_EVENT
                                    ? '(custom)'
                                    : '(standar Meta)'}
                            </p>
                            <p className="text-muted-foreground">
                                Dikirim sekali dengan <code>eventID</code>{' '}
                                (UUID) hanya setelah server mengonfirmasi
                                submission tamu baru berhasil. Event mengikuti
                                pilihan pada formulir di atas: custom memakai{' '}
                                <code>trackCustom</code>, event standar memakai{' '}
                                <code>track</code>. Tidak dikirim saat validasi
                                gagal, retry idempotent, reload halaman sukses,
                                edit submission, atau submit user login. Snippet
                                Embed di Kelola Form memakai event yang sama.
                            </p>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Parameter non-PII: <code>form_id</code>,{' '}
                            <code>form_slug</code>, dan <code>form_name</code>.
                            Jawaban, nama, email, nomor HP, dan file tidak
                            pernah dikirim.
                        </p>
                    </div>
                </section>
            </div>
        </>
    );
}

AdminFormMetaPixel.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
        {
            title: 'Integrasi Meta Pixel',
            href: '/admin/forms',
        },
    ],
};
