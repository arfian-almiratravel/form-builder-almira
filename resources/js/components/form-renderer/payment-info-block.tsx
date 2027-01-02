import { useEffect, useId, useRef, useState } from 'react';
import { Check, ChevronDown, Copy, Landmark } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { PaymentAccount, PaymentInfo } from '@/types';

type Props = {
    paymentInfo: PaymentInfo;
    preview?: boolean;
};

function copyAccountNumber(account: PaymentAccount): Promise<void> {
    if (typeof navigator !== 'undefined' && navigator.clipboard) {
        return navigator.clipboard.writeText(account.account_number);
    }

    return Promise.reject(new Error('Clipboard tidak tersedia.'));
}

export function PaymentInfoBlock({ paymentInfo, preview = false }: Props) {
    const accounts = paymentInfo.accounts ?? [];
    const guide = (paymentInfo.guide ?? '').trim();
    const [copiedKey, setCopiedKey] = useState<string | null>(null);
    const [copyErrorKey, setCopyErrorKey] = useState<string | null>(null);
    const [guideOpen, setGuideOpen] = useState(false);
    const resetTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const guideId = useId();

    useEffect(() => {
        return () => {
            if (resetTimer.current) {
                clearTimeout(resetTimer.current);
            }
        };
    }, []);

    if (accounts.length === 0 && guide === '') {
        if (!preview) {
            return null;
        }

        return (
            <div className="rounded-xl border border-dashed border-current/25 px-4 py-6 text-center text-sm opacity-70">
                Belum ada rekening atau panduan pembayaran. Atur di menu
                Pembayaran pada area Administrasi.
            </div>
        );
    }

    const handleCopy = (account: PaymentAccount, key: string): void => {
        setCopyErrorKey(null);

        copyAccountNumber(account)
            .then(() => {
                setCopiedKey(key);

                if (resetTimer.current) {
                    clearTimeout(resetTimer.current);
                }

                resetTimer.current = setTimeout(() => {
                    setCopiedKey((current) =>
                        current === key ? null : current,
                    );
                }, 2000);
            })
            .catch(() => {
                setCopyErrorKey(key);
            });
    };

    return (
        <div className="space-y-4 rounded-xl border border-current/15 bg-current/[0.02] p-4">
            <div className="flex items-start gap-3">
                <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-[var(--form-primary)] text-[var(--form-button-text)]">
                    <Landmark className="size-4" aria-hidden="true" />
                </span>
                <div className="min-w-0 space-y-0.5">
                    <h3 className="text-base font-semibold tracking-tight sm:text-lg">
                        Informasi Pembayaran
                    </h3>
                    <p className="text-sm opacity-75">
                        {accounts.length > 0
                            ? 'Silakan transfer ke salah satu rekening resmi berikut.'
                            : 'Ikuti panduan pembayaran berikut.'}
                    </p>
                </div>
            </div>

            {accounts.length > 0 && (
                <ul className="grid gap-3 sm:grid-cols-2">
                    {accounts.map((account, index) => {
                        const key = `${account.bank}-${account.account_number}-${index}`;
                        const copied = copiedKey === key;
                        const copyFailed = copyErrorKey === key;
                        const bankLabel = [account.bank, account.currency]
                            .filter(
                                (part): part is string =>
                                    typeof part === 'string' &&
                                    part.trim() !== '',
                            )
                            .join(' ');

                        return (
                            <li
                                key={key}
                                className="flex flex-col gap-2 rounded-lg border border-current/15 bg-[var(--form-surface)] p-3"
                            >
                                <div className="space-y-0.5">
                                    <p className="text-sm font-semibold">
                                        {bankLabel}
                                    </p>
                                    {account.branch && (
                                        <p className="text-xs opacity-70">
                                            {account.branch}
                                        </p>
                                    )}
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-mono text-base font-semibold tracking-wide break-all">
                                        {account.account_number}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => handleCopy(account, key)}
                                        aria-label={`Salin nomor rekening ${account.bank}`}
                                        className="inline-flex items-center gap-1 rounded-md border border-current/20 px-2 py-1 text-xs font-medium transition-colors hover:bg-current/10"
                                    >
                                        {copied ? (
                                            <Check
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <Copy
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                        )}
                                        {copied ? 'Tersalin' : 'Salin'}
                                    </button>
                                </div>

                                {copyFailed && (
                                    <p
                                        role="alert"
                                        className="text-xs text-destructive"
                                    >
                                        Gagal menyalin. Salin nomor secara
                                        manual.
                                    </p>
                                )}

                                <p className="text-xs opacity-80">
                                    a.n. {account.account_holder}
                                </p>
                            </li>
                        );
                    })}
                </ul>
            )}

            {guide !== '' && (
                <div className="rounded-lg border border-current/15 bg-[var(--form-surface)]">
                    <button
                        type="button"
                        onClick={() => setGuideOpen((open) => !open)}
                        aria-expanded={guideOpen}
                        aria-controls={guideId}
                        className="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left text-sm font-semibold"
                    >
                        <span>Panduan Pembayaran</span>
                        <ChevronDown
                            className={cn(
                                'size-4 shrink-0 transition-transform',
                                guideOpen && 'rotate-180',
                            )}
                            aria-hidden="true"
                        />
                    </button>
                    {guideOpen && (
                        <div
                            id={guideId}
                            className="border-t border-current/15 px-3 py-3 text-sm leading-relaxed whitespace-pre-line opacity-90"
                        >
                            {guide}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
