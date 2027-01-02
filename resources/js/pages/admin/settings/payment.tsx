import { Head, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Info,
    Loader2,
    Plus,
    Save,
    Trash2,
} from 'lucide-react';
import type { CSSProperties } from 'react';
import { PageHeader } from '@/components/app/page-header';
import { PaymentInfoBlock } from '@/components/form-renderer/payment-info-block';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/format';
import type {
    AdminPaymentSettingsProps,
    PaymentAccount,
    PaymentInfo,
} from '@/types';

const MAX_ACCOUNTS = 30;
const NONE_CURRENCY = '__none__';
const ACCOUNT_FIELDS = [
    'bank',
    'branch',
    'currency',
    'account_number',
    'account_holder',
] as const;

type PaymentFormData = {
    accounts: PaymentAccount[];
    guide: string;
};

const PREVIEW_THEME = {
    '--form-primary': '#1d4ed8',
    '--form-button-text': '#ffffff',
    '--form-surface': '#ffffff',
    '--form-text': '#111827',
} as CSSProperties;

function emptyAccount(): PaymentAccount {
    return {
        bank: '',
        branch: null,
        currency: 'IDR',
        account_number: '',
        account_holder: 'PT. Almira Berkah Abadi',
    };
}

export default function AdminPaymentSettings({
    paymentInfo,
}: AdminPaymentSettingsProps) {
    const form = useForm<PaymentFormData>({
        accounts: paymentInfo.accounts,
        guide: paymentInfo.guide ?? '',
    });

    const errors = form.errors as Record<string, string | undefined>;

    const previewInfo: PaymentInfo = {
        accounts: form.data.accounts
            .map((account) => ({
                bank: account.bank.trim(),
                branch: account.branch?.trim() || null,
                currency: account.currency?.trim() || null,
                account_number: account.account_number.trim(),
                account_holder: account.account_holder.trim(),
            }))
            .filter(
                (account) =>
                    account.bank !== '' &&
                    account.account_number !== '' &&
                    account.account_holder !== '',
            ),
        guide: form.data.guide.trim() === '' ? null : form.data.guide.trim(),
    };

    const updateAccount = (
        index: number,
        changes: Partial<PaymentAccount>,
    ): void => {
        form.setData(
            'accounts',
            form.data.accounts.map((account, current) =>
                current === index ? { ...account, ...changes } : account,
            ),
        );

        for (const field of ACCOUNT_FIELDS) {
            if (field in changes) {
                form.clearErrors(`accounts.${index}.${field}`);
            }
        }
    };

    const addAccount = (): void => {
        if (form.data.accounts.length >= MAX_ACCOUNTS) {
            return;
        }

        form.setData('accounts', [...form.data.accounts, emptyAccount()]);
    };

    const removeAccount = (index: number): void => {
        form.setData(
            'accounts',
            form.data.accounts.filter((_, current) => current !== index),
        );
        form.clearErrors('accounts');
    };

    const moveAccount = (index: number, offset: number): void => {
        const target = index + offset;

        if (target < 0 || target >= form.data.accounts.length) {
            return;
        }

        const next = [...form.data.accounts];
        const [moved] = next.splice(index, 1);
        next.splice(target, 0, moved);
        form.setData('accounts', next);
        form.clearErrors('accounts');
    };

    const submit = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        form.put('/admin/settings/payment', {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Pembayaran" />

            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Pembayaran"
                    description="Atur daftar rekening bank resmi dan panduan pembayaran yang tampil pada blok Informasi Pembayaran di form."
                />

                <Alert>
                    <Info aria-hidden="true" />
                    <AlertTitle>Informasi</AlertTitle>
                    <AlertDescription className="space-y-1">
                        <p>
                            Data rekening dan panduan dipakai bersama oleh semua
                            form yang memiliki blok{' '}
                            <strong>Informasi Pembayaran</strong>. Perubahan
                            langsung berlaku tanpa perlu publish ulang.
                        </p>
                        <p>
                            Blok ini hanya informasi, bukan pertanyaan, sehingga
                            tidak masuk ke jawaban, revisi, atau export.
                            Rekening disembunyikan dari halaman publik jika
                            daftar rekening kosong dan panduan juga kosong.
                        </p>
                    </AlertDescription>
                </Alert>

                <form
                    onSubmit={submit}
                    className="space-y-5 rounded-xl border border-border bg-card p-4 md:p-6"
                    noValidate
                >
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <h2 className="text-base font-semibold text-foreground">
                                Daftar rekening
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Maksimal {MAX_ACCOUNTS} rekening. Urutan di sini
                                mengikuti urutan tampil di form.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={addAccount}
                            disabled={
                                form.processing ||
                                form.data.accounts.length >= MAX_ACCOUNTS
                            }
                        >
                            <Plus aria-hidden="true" />
                            Tambah Rekening
                        </Button>
                    </div>

                    {errors.accounts && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.accounts}
                        </p>
                    )}

                    {form.data.accounts.length === 0 ? (
                        <p className="rounded-lg border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">
                            Belum ada rekening. Tambahkan rekening agar blok
                            informasi pembayaran dapat menampilkan daftar
                            transfer.
                        </p>
                    ) : (
                        <ol className="space-y-4">
                            {form.data.accounts.map((account, index) => {
                                const bankError =
                                    errors[`accounts.${index}.bank`];
                                const branchError =
                                    errors[`accounts.${index}.branch`];
                                const currencyError =
                                    errors[`accounts.${index}.currency`];
                                const numberError =
                                    errors[`accounts.${index}.account_number`];
                                const holderError =
                                    errors[`accounts.${index}.account_holder`];

                                return (
                                    <li
                                        key={index}
                                        className="space-y-4 rounded-lg border border-border p-3 sm:p-4"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="text-sm font-semibold text-foreground">
                                                Rekening {index + 1}
                                            </p>
                                            <div className="flex items-center gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Pindah rekening ${index + 1} ke atas`}
                                                    disabled={
                                                        form.processing ||
                                                        index === 0
                                                    }
                                                    onClick={() =>
                                                        moveAccount(index, -1)
                                                    }
                                                >
                                                    <ArrowUp aria-hidden="true" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Pindah rekening ${index + 1} ke bawah`}
                                                    disabled={
                                                        form.processing ||
                                                        index ===
                                                            form.data.accounts
                                                                .length -
                                                                1
                                                    }
                                                    onClick={() =>
                                                        moveAccount(index, 1)
                                                    }
                                                >
                                                    <ArrowDown aria-hidden="true" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="text-muted-foreground hover:text-destructive"
                                                    aria-label={`Hapus rekening ${index + 1}`}
                                                    disabled={form.processing}
                                                    onClick={() =>
                                                        removeAccount(index)
                                                    }
                                                >
                                                    <Trash2 aria-hidden="true" />
                                                </Button>
                                            </div>
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label
                                                    htmlFor={`account-${index}-bank`}
                                                >
                                                    Nama bank{' '}
                                                    <span
                                                        className="text-destructive"
                                                        aria-hidden="true"
                                                    >
                                                        *
                                                    </span>
                                                </Label>
                                                <Input
                                                    id={`account-${index}-bank`}
                                                    value={account.bank}
                                                    maxLength={80}
                                                    disabled={form.processing}
                                                    onChange={(event) =>
                                                        updateAccount(index, {
                                                            bank: event.target
                                                                .value,
                                                        })
                                                    }
                                                    placeholder="Bank Mandiri"
                                                    aria-invalid={
                                                        bankError
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                                {bankError && (
                                                    <p
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {bankError}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-2">
                                                <Label
                                                    htmlFor={`account-${index}-branch`}
                                                >
                                                    Cabang (opsional)
                                                </Label>
                                                <Input
                                                    id={`account-${index}-branch`}
                                                    value={account.branch ?? ''}
                                                    maxLength={80}
                                                    disabled={form.processing}
                                                    onChange={(event) =>
                                                        updateAccount(index, {
                                                            branch:
                                                                event.target
                                                                    .value ===
                                                                ''
                                                                    ? null
                                                                    : event
                                                                          .target
                                                                          .value,
                                                        })
                                                    }
                                                    placeholder="CAB SAHARJO"
                                                    aria-invalid={
                                                        branchError
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                                {branchError && (
                                                    <p
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {branchError}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-2">
                                                <Label
                                                    htmlFor={`account-${index}-currency`}
                                                >
                                                    Mata uang (opsional)
                                                </Label>
                                                <Select
                                                    value={
                                                        account.currency ??
                                                        NONE_CURRENCY
                                                    }
                                                    disabled={form.processing}
                                                    onValueChange={(value) =>
                                                        updateAccount(index, {
                                                            currency:
                                                                value ===
                                                                NONE_CURRENCY
                                                                    ? null
                                                                    : value,
                                                        })
                                                    }
                                                >
                                                    <SelectTrigger
                                                        id={`account-${index}-currency`}
                                                        className="w-full"
                                                        aria-invalid={
                                                            currencyError
                                                                ? true
                                                                : undefined
                                                        }
                                                    >
                                                        <SelectValue placeholder="Tanpa mata uang" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            value={
                                                                NONE_CURRENCY
                                                            }
                                                        >
                                                            Tanpa mata uang
                                                        </SelectItem>
                                                        <SelectItem value="IDR">
                                                            IDR
                                                        </SelectItem>
                                                        <SelectItem value="USD">
                                                            USD
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                                {currencyError && (
                                                    <p
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {currencyError}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-2">
                                                <Label
                                                    htmlFor={`account-${index}-number`}
                                                >
                                                    Nomor rekening{' '}
                                                    <span
                                                        className="text-destructive"
                                                        aria-hidden="true"
                                                    >
                                                        *
                                                    </span>
                                                </Label>
                                                <Input
                                                    id={`account-${index}-number`}
                                                    value={
                                                        account.account_number
                                                    }
                                                    maxLength={40}
                                                    disabled={form.processing}
                                                    inputMode="numeric"
                                                    onChange={(event) =>
                                                        updateAccount(index, {
                                                            account_number:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                    placeholder="1240006318183"
                                                    autoComplete="off"
                                                    spellCheck={false}
                                                    className="font-mono"
                                                    aria-invalid={
                                                        numberError
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                                <p className="text-xs text-muted-foreground">
                                                    4–30 digit angka. Spasi dan
                                                    tanda hubung akan dihapus
                                                    saat disimpan.
                                                </p>
                                                {numberError && (
                                                    <p
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {numberError}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-2 sm:col-span-2">
                                                <Label
                                                    htmlFor={`account-${index}-holder`}
                                                >
                                                    Nama pemilik rekening{' '}
                                                    <span
                                                        className="text-destructive"
                                                        aria-hidden="true"
                                                    >
                                                        *
                                                    </span>
                                                </Label>
                                                <Input
                                                    id={`account-${index}-holder`}
                                                    value={
                                                        account.account_holder
                                                    }
                                                    maxLength={100}
                                                    disabled={form.processing}
                                                    onChange={(event) =>
                                                        updateAccount(index, {
                                                            account_holder:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                    placeholder="PT. Almira Berkah Abadi"
                                                    aria-invalid={
                                                        holderError
                                                            ? true
                                                            : undefined
                                                    }
                                                />
                                                {holderError && (
                                                    <p
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {holderError}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </li>
                                );
                            })}
                        </ol>
                    )}

                    <div className="space-y-2 border-t border-border pt-5">
                        <Label htmlFor="payment-guide">
                            Panduan pembayaran (opsional)
                        </Label>
                        <Textarea
                            id="payment-guide"
                            rows={7}
                            value={form.data.guide}
                            maxLength={5000}
                            disabled={form.processing}
                            onChange={(event) => {
                                form.setData('guide', event.target.value);
                                form.clearErrors('guide');
                            }}
                            placeholder="Tulis langkah pembayaran, misalnya: 1. Transfer ke salah satu rekening di atas. 2. Simpan bukti transfer. 3. Unggah bukti transfer pada field Upload File."
                            aria-invalid={errors.guide ? true : undefined}
                        />
                        <p className="text-sm text-muted-foreground">
                            Teks biasa. Baris baru dipertahankan. Panduan tampil
                            sebagai bagian yang dapat dibuka-tutup di bawah
                            daftar rekening. Kosongkan jika belum ada panduan.
                        </p>
                        {errors.guide && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.guide}
                            </p>
                        )}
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
                                : 'Simpan Informasi Pembayaran'}
                        </Button>
                        {paymentInfo.updated_at && (
                            <p className="text-xs text-muted-foreground">
                                Terakhir diperbarui:{' '}
                                {formatDateTime(paymentInfo.updated_at)}
                            </p>
                        )}
                    </div>
                </form>

                <section className="space-y-4 rounded-xl border border-border bg-card p-4 md:p-6">
                    <div className="space-y-1">
                        <h2 className="text-base font-semibold text-foreground">
                            Pratinjau blok informasi pembayaran
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Tampilan mengikuti isian saat ini. Rekening yang
                            belum lengkap tidak ditampilkan pada pratinjau.
                        </p>
                    </div>
                    <div
                        className="rounded-lg border border-border p-4"
                        style={PREVIEW_THEME}
                    >
                        <PaymentInfoBlock paymentInfo={previewInfo} preview />
                    </div>
                </section>
            </div>
        </>
    );
}

AdminPaymentSettings.layout = {
    breadcrumbs: [
        {
            title: 'Pembayaran',
            href: '/admin/settings/payment',
        },
    ],
};
