import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { Flash } from '@/types';

/**
 * Referensi flash terakhir yang sudah ditampilkan.
 * Mencegah toast dobel (mis. React StrictMode) untuk respons yang sama,
 * tetapi tetap menampilkan toast pada setiap navigasi Inertia baru.
 */
let lastShownFlash: Flash | null = null;

export function useFlashToast(): void {
    const { flash } = usePage().props;

    useEffect(() => {
        if (!flash || flash === lastShownFlash) {
            return;
        }

        lastShownFlash = flash;

        if (flash.success) {
            toast.success(flash.success);
        }

        if (flash.error) {
            toast.error(flash.error);
        }

        if (flash.info) {
            toast.info(flash.info);
        }
    }, [flash]);
}
