import { usePage } from '@inertiajs/react';
import { ArrowLeft, ClipboardList } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import { FlashToaster } from '@/components/app/flash-toaster';
import { useEmbedAutoHeight } from '@/lib/embed';

function EmbedFormLayout({ children }: { children: ReactNode }) {
    const rootRef = useRef<HTMLDivElement | null>(null);
    useEmbedAutoHeight(rootRef);

    return (
        <div ref={rootRef} className="flex w-full flex-col bg-background">
            <FlashToaster />
            <main className="flex w-full flex-col">{children}</main>
        </div>
    );
}

/**
 * Layout minimal halaman isi form: tanpa sidebar admin. Link kembali ke
 * daftar form internal hanya tampil untuk user yang login; pengisi publik
 * (jamaah/CS tanpa login) hanya melihat identitas form. Pada mode embed
 * (`?embed=1`) header aplikasi tidak dirender dan tinggi konten dilaporkan
 * ke halaman induk lewat postMessage.
 */
export default function FormFillLayout({ children }: { children: ReactNode }) {
    const page = usePage();
    const user = page.props.auth?.user ?? null;
    const isEmbed = page.props.embed !== null && page.props.embed !== undefined;

    if (isEmbed) {
        return <EmbedFormLayout>{children}</EmbedFormLayout>;
    }

    return (
        <div className="flex min-h-svh flex-col bg-background">
            <FlashToaster />
            <header className="border-b border-border bg-card">
                <div className="mx-auto flex w-full max-w-[720px] items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    {user ? (
                        <a
                            href="/forms"
                            className="inline-flex items-center gap-2 rounded-md text-sm font-medium text-primary underline-offset-4 hover:underline"
                        >
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            Kembali ke daftar form
                        </a>
                    ) : (
                        <span className="text-sm font-medium text-muted-foreground">
                            Formulir Online
                        </span>
                    )}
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
