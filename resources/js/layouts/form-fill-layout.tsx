import { ArrowLeft, ClipboardList } from 'lucide-react';
import type { ReactNode } from 'react';
import { FlashToaster } from '@/components/app/flash-toaster';

/**
 * Layout minimal halaman isi form CS: tanpa sidebar admin, navigasi kembali
 * ke daftar form tersedia, dan flash toast tetap ditampilkan.
 */
export default function FormFillLayout({ children }: { children: ReactNode }) {
    return (
        <div className="flex min-h-svh flex-col bg-background">
            <FlashToaster />
            <header className="border-b border-border bg-card">
                <div className="mx-auto flex w-full max-w-[720px] items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <a
                        href="/forms"
                        className="inline-flex items-center gap-2 rounded-md text-sm font-medium text-primary underline-offset-4 hover:underline"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Kembali ke daftar form
                    </a>
                    <span className="flex items-center gap-1.5 text-sm font-semibold text-foreground">
                        <ClipboardList
                            className="size-4 text-primary"
                            aria-hidden="true"
                        />
                        Form Builder Almira
                    </span>
                </div>
            </header>
            <main className="flex min-h-0 flex-1 flex-col">{children}</main>
        </div>
    );
}
