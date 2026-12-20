import { useFlashToast } from '@/hooks/use-flash-toast';

/** Menampilkan `flash.success/error/info` dari shared props sebagai toast sonner. */
export function FlashToaster() {
    useFlashToast();

    return null;
}
