import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

export function NavMain({
    items,
    label = 'Navigasi',
}: {
    items: NavItem[];
    label?: string;
}) {
    const { currentUrl } = useCurrentUrl();
    const { isMobile, setOpenMobile } = useSidebar();

    const isActive = (item: NavItem): boolean => {
        const href = toUrl(item.href);
        const path = href.startsWith('http') ? new URL(href).pathname : href;

        return currentUrl === path || currentUrl.startsWith(`${path}/`);
    };

    return (
        <nav aria-label={label}>
            <SidebarGroup className="px-2 py-0">
                <SidebarGroupLabel>{label}</SidebarGroupLabel>
                <SidebarMenu>
                    {items.map((item) => {
                        const active = item.isActive ?? isActive(item);
                        const badge =
                            typeof item.badge === 'number' && item.badge > 0
                                ? item.badge
                                : null;
                        const badgeLabel =
                            badge !== null
                                ? badge > 99
                                    ? '99+'
                                    : String(badge)
                                : null;

                        return (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={active}
                                    tooltip={{
                                        children:
                                            badge !== null
                                                ? `${item.title} (${badge} belum dicatat)`
                                                : item.title,
                                    }}
                                    className={cn(
                                        'data-[active=true]:shadow-[inset_3px_0_0_var(--primary)]',
                                        badge !== null && 'pr-8',
                                    )}
                                >
                                    <Link
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        onClick={() => {
                                            if (isMobile) {
                                                setOpenMobile(false);
                                            }
                                        }}
                                    >
                                        {item.icon && (
                                            <item.icon aria-hidden="true" />
                                        )}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                                {badgeLabel !== null && (
                                    <SidebarMenuBadge
                                        aria-label={`${badge} belum dicatat`}
                                        title={`${badge} belum dicatat`}
                                        className="rounded-full bg-brand-accent font-semibold text-foreground"
                                    >
                                        {badgeLabel}
                                    </SidebarMenuBadge>
                                )}
                            </SidebarMenuItem>
                        );
                    })}
                </SidebarMenu>
            </SidebarGroup>
        </nav>
    );
}
