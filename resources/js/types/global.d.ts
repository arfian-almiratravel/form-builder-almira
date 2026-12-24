import type { Auth, Flash } from '@/types/auth';

declare global {
    interface Window {
        dataLayer?: Array<Record<string, unknown>>;
        fbq?: (...args: unknown[]) => void;
    }
}

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            flash: Flash;
            submissionUnrecordedCount: number;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
