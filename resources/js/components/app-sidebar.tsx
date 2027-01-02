import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    CreditCard,
    FileText,
    FileUp,
    History,
    LayoutGrid,
    Settings2,
    Share2,
    ShieldCheck,
    Tags,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth, submissionUnrecordedCount } = usePage().props;

    const mainNavItems: NavItem[] = [
        {
            title: 'Form',
            href: '/forms',
            icon: LayoutGrid,
        },
    ];

    if (auth.can.viewSubmissions) {
        mainNavItems.push({
            title: 'Semua Submission',
            href: '/submissions',
            icon: FileText,
            badge: submissionUnrecordedCount,
        });
    }

    if (auth.can.importSubmissions) {
        mainNavItems.push({
            title: 'Import Data',
            href: '/submissions/import',
            icon: FileUp,
        });
    }

    const adminNavItems: NavItem[] = [];

    if (auth.can.manageForms) {
        adminNavItems.push({
            title: 'Kelola Form',
            href: '/admin/forms',
            icon: Settings2,
        });
    }

    if (auth.can.manageCategories) {
        adminNavItems.push({
            title: 'Kategori',
            href: '/admin/categories',
            icon: Tags,
        });
    }

    if (auth.can.manageTemplates) {
        adminNavItems.push({
            title: 'Template',
            href: '/admin/templates',
            icon: BookOpen,
        });
    }

    if (auth.can.manageUsers) {
        adminNavItems.push({
            title: 'Pengguna',
            href: '/admin/users',
            icon: Users,
        });
    }

    if (auth.can.manageRoles) {
        adminNavItems.push({
            title: 'Role & Akses',
            href: '/admin/roles',
            icon: ShieldCheck,
        });
    }

    if (auth.can.managePayment) {
        adminNavItems.push({
            title: 'Pembayaran',
            href: '/admin/settings/payment',
            icon: CreditCard,
        });
    }

    if (auth.can.manageSocialMedia) {
        adminNavItems.push({
            title: 'Sosial Media',
            href: '/admin/settings/social-media',
            icon: Share2,
        });
    }

    if (auth.can.viewHistory) {
        adminNavItems.push({
            title: 'Riwayat Aktivitas',
            href: '/admin/history',
            icon: History,
        });
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            tooltip={{ children: 'Form Builder Almira' }}
                        >
                            <Link href="/forms">
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} label="Menu" />
                {adminNavItems.length > 0 && (
                    <NavMain items={adminNavItems} label="Administrasi" />
                )}
            </SidebarContent>
        </Sidebar>
    );
}
