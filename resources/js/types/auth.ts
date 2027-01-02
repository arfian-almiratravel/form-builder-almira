export type RoleSummary = {
    id: number;
    slug: string;
    name: string;
};

export type RoleOption = {
    id: number;
    slug: string;
    name: string;
    is_system?: boolean;
};

export type User = {
    id: number;
    name: string;
    email: string;
    role: RoleSummary;
    avatar?: string;
};

export type AuthCan = {
    manageForms: boolean;
    publishForms: boolean;
    manageCategories: boolean;
    manageTemplates: boolean;
    viewSubmissions: boolean;
    exportSubmissions: boolean;
    editSubmissions: boolean;
    deleteSubmissions: boolean;
    importSubmissions: boolean;
    manageUsers: boolean;
    manageRoles: boolean;
    manageGoogleSheets: boolean;
    manageGoogleTagManager: boolean;
    manageMetaPixel: boolean;
    manageTelegram: boolean;
    manageN8n: boolean;
    manageSocialMedia: boolean;
    managePayment: boolean;
    viewHistory: boolean;
};

export type Auth = {
    user: User | null;
    permissions: string[];
    can: AuthCan;
};

export type Flash = {
    success: string | null;
    error: string | null;
    info: string | null;
};
