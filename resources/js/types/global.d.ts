import type { Auth, Flash } from '@/types/auth';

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
            submissionNewCount: number;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
