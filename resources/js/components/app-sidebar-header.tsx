import { usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useInitials } from '@/hooks/use-initials';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const page = usePage();
    const { auth } = page.props as {
        auth: {
            user?: {
                name: string;
                email: string;
                avatar?: string | null;
            };
        };
    };
    const getInitials = useInitials();
    const currentPath = new URL(
        page.url,
        typeof window !== 'undefined' ? window.location.origin : 'http://localhost',
    ).pathname;
    const titleFromPath =
        currentPath === '/leasing/leases'
            ? 'Leases'
            : currentPath === '/leasing/tenants'
              ? 'Tenants'
              : currentPath === '/leasing/documents'
                ? 'Documents'
                : currentPath === '/leasing/units'
                  ? 'Units / Rooms'
                  : currentPath.startsWith('/leasing/tenancies/')
                    ? 'Tenant Profile'
                    : currentPath.startsWith('/leasing/applications/')
                      ? 'Application Detail'
                      : breadcrumbs[breadcrumbs.length - 1]?.title;
    const currentTitle = titleFromPath ?? 'Admin Platform';
    const sectionLabel =
        breadcrumbs.length > 1 ? breadcrumbs[breadcrumbs.length - 2]?.title : 'Workspace';

    return (
        <header className="sticky top-0 z-20 border-b border-slate-200/80 bg-white/95 px-5 py-3 backdrop-blur xl:px-6">
            <div className="flex items-center justify-between gap-4">
                <div className="flex min-w-0 items-center gap-3">
                    <SidebarTrigger className="h-9 w-9 rounded-xl border border-slate-200 bg-white text-slate-600 shadow-none hover:bg-slate-50" />
                    <div className="min-w-0">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                        <div className="mt-1 flex flex-wrap items-center gap-2">
                            <h1 className="text-lg font-semibold tracking-tight text-slate-950">
                                {currentTitle}
                            </h1>
                            <span className="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-medium uppercase tracking-[0.14em] text-slate-500">
                                {sectionLabel}
                            </span>
                        </div>
                    </div>
                </div>

                <div className="flex items-center gap-3">
                    <button
                        type="button"
                        className="relative inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50"
                    >
                        <Bell className="size-4" />
                        <span className="absolute top-2 right-2 h-2 w-2 rounded-full bg-indigo-500" />
                    </button>

                    {auth.user ? (
                        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2">
                            <Avatar className="h-8 w-8 rounded-full">
                                <AvatarImage src={auth.user.avatar ?? undefined} alt={auth.user.name} />
                                <AvatarFallback className="bg-slate-100 text-slate-700">
                                    {getInitials(auth.user.name)}
                                </AvatarFallback>
                            </Avatar>
                            <div className="hidden min-w-0 sm:block">
                                <p className="truncate text-sm font-medium text-slate-900">
                                    {auth.user.name}
                                </p>
                                <p className="truncate text-xs text-slate-500">
                                    {auth.user.email}
                                </p>
                            </div>
                        </div>
                    ) : null}
                </div>
            </div>
        </header>
    );
}
