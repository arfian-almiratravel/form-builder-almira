import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    FileText,
    LayoutGrid,
    Settings2,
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

const mainNavItems: NavItem[] = [
    {
        title: 'Form',
        href: '/forms',
        icon: LayoutGrid,
    },
    {
        title: 'Semua Submission',
        href: '/submissions',
        icon: FileText,
    },
];

export function AppSidebar() {
    const { auth } = usePage().props;

    const adminNavItems: NavItem[] = [];

    if (auth.can.manageForms) {
        adminNavItems.push({
            title: 'Kelola Form',
            href: '/admin/forms',
            icon: Settings2,
        });
        adminNavItems.push({
            title: 'Kategori',
            href: '/admin/categories',
            icon: Tags,
        });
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
