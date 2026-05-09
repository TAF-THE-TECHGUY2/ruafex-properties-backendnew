import { Link } from '@inertiajs/react';
import {
    Building2,
    ClipboardList,
    FileStack,
    LayoutGrid,
    Settings,
    Sparkles,
    Users,
    Warehouse,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarSeparator,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Properties',
        href: '/leasing/properties',
        icon: Building2,
    },
    {
        title: 'Units / Rooms',
        href: '/leasing/units',
        icon: Warehouse,
    },
    {
        title: 'Applications',
        href: '/leasing/applications',
        icon: ClipboardList,
    },
    {
        title: 'Leases',
        href: '/leasing/leases',
        icon: FileStack,
    },
    {
        title: 'Tenants',
        href: '/leasing/tenants',
        icon: Users,
    },
    {
        title: 'Documents',
        href: '/leasing/documents',
        icon: Sparkles,
    },
    {
        title: 'Settings',
        href: '/settings/website',
        icon: Settings,
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset" className="border-r border-slate-200/80 bg-white">
            <SidebarHeader className="px-3 pt-5">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="h-auto rounded-xl border border-slate-200/80 bg-white px-3 py-3 shadow-none hover:bg-slate-50"
                        >
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarSeparator className="mx-3 bg-slate-200/80" />

            <SidebarContent className="px-2 pb-2 pt-3">
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter className="px-3 pb-4">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
