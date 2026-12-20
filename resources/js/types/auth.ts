export type Role = 'admin' | 'cs';

export type User = {
    id: number;
    name: string;
    email: string;
    role: Role;
    avatar?: string;
};

export type AuthCan = {
    manageForms: boolean;
    manageUsers: boolean;
    deleteSubmissions: boolean;
};

export type Auth = {
    user: User | null;
    can: AuthCan;
};

export type Flash = {
    success: string | null;
    error: string | null;
    info: string | null;
};
