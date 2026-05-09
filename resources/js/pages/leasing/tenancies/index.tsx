import { Head, Link, router } from '@inertiajs/react';
import { FileSignature, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { AdminMetricCard } from '@/components/admin/metric-card';
import { AdminPageHeader } from '@/components/admin/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type TenancyCard = {
    id: number;
    residentName: string;
    residentEmail: string | null;
    residentPhone: string | null;
    tenancyStatus: string;
    tenancyStatusLabel: string;
    leaseStatus: string | null;
    leaseStatusLabel: string;
    moveInDate: string | null;
    property: {
        name: string;
        city: string | null;
        province: string | null;
    } | null;
    unit: {
        code: string;
        name: string | null;
    } | null;
    rentAmount: number;
    applicationReference: string | null;
};

type Sections = {
    leasePreparation: TenancyCard[];
    moveInsReady: TenancyCard[];
    activeTenancies: TenancyCard[];
};

type Summary = {
    draftLeases: number;
    awaitingSignature: number;
    moveInsReady: number;
    activeTenancies: number;
};

type ViewMode = 'workflow' | 'leases' | 'tenants';

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

function leaseStatusClass(status: string | null): string {
    switch (status) {
        case 'draft':
            return 'border-slate-200 bg-slate-100 text-slate-700';
        case 'pending_signature':
            return 'border-amber-200 bg-amber-50 text-amber-700';
        case 'signed':
            return 'border-indigo-200 bg-indigo-50 text-indigo-700';
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function tenancyStatusClass(status: string): string {
    switch (status) {
        case 'upcoming':
            return 'border-indigo-200 bg-indigo-50 text-indigo-700';
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700';
        case 'notice_given':
            return 'border-amber-200 bg-amber-50 text-amber-700';
        default:
            return 'border-slate-200 bg-slate-100 text-slate-700';
    }
}

function WorkspaceTable({
    title,
    description,
    items,
}: {
    title: string;
    description: string;
    items: TenancyCard[];
}) {
    return (
        <Card className="premium-panel">
            <CardHeader className="pb-3">
                <CardTitle className="text-base text-slate-950">{title}</CardTitle>
                <CardDescription className="text-slate-500">{description}</CardDescription>
            </CardHeader>
            <CardContent className="overflow-x-auto">
                <table className="min-w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-slate-200 text-xs uppercase tracking-[0.12em] text-slate-400">
                            <th className="pb-3 font-medium">Resident</th>
                            <th className="pb-3 font-medium">Property</th>
                            <th className="pb-3 font-medium">Lease</th>
                            <th className="pb-3 font-medium">Move-In</th>
                            <th className="pb-3 font-medium">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        {items.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="py-8 text-center text-slate-500">
                                    Nothing is waiting in this stage right now.
                                </td>
                            </tr>
                        ) : (
                            items.map((item) => (
                                <tr key={item.id} className="border-b border-slate-100 last:border-b-0">
                                    <td className="py-3 pr-4">
                                        <p className="font-medium text-slate-900">{item.residentName}</p>
                                        <p className="text-xs text-slate-500">{item.residentEmail ?? 'No email provided'}</p>
                                    </td>
                                    <td className="py-3 pr-4 text-slate-600">
                                        <p>{item.property?.name ?? 'Unknown property'}</p>
                                        <p className="text-xs text-slate-400">{item.unit?.code ?? 'No unit linked'}</p>
                                    </td>
                                    <td className="py-3 pr-4">
                                        <div className="flex flex-wrap gap-2">
                                            <Badge variant="outline" className={cn(leaseStatusClass(item.leaseStatus), 'rounded-full')}>
                                                {item.leaseStatusLabel}
                                            </Badge>
                                            <Badge variant="outline" className={cn(tenancyStatusClass(item.tenancyStatus), 'rounded-full')}>
                                                {item.tenancyStatusLabel}
                                            </Badge>
                                        </div>
                                    </td>
                                    <td className="py-3 pr-4 text-slate-600">
                                        <p>{item.moveInDate ?? 'Not scheduled'}</p>
                                        <p className="text-xs text-slate-400">{money(item.rentAmount)}</p>
                                    </td>
                                    <td className="py-3 text-indigo-600">
                                        <Link href={`/leasing/tenancies/${item.id}`}>View</Link>
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </CardContent>
        </Card>
    );
}

export default function TenanciesIndex({
    view,
    filters,
    summary,
    sections,
}: {
    view: ViewMode;
    filters: {
        search: string;
    };
    summary: Summary;
    sections: Sections;
}) {
    const [search, setSearch] = useState(filters.search);

    const pageCopy = useMemo(() => {
        switch (view) {
            case 'leases':
                return {
                    title: 'Leases',
                    subtitle: 'Manage lease preparation, signing, and completion.',
                    href: '/leasing/leases',
                };
            case 'tenants':
                return {
                    title: 'Tenants',
                    subtitle: 'View active residents, upcoming move-ins, and occupancy links.',
                    href: '/leasing/tenants',
                };
            default:
                return {
                    title: 'Leasing Workflow',
                    subtitle: 'Carry approved applications through lease and move-in completion.',
                    href: '/leasing/tenancies',
                };
        }
    }, [view]);

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.get(
            pageCopy.href,
            {
                search: search || undefined,
            },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const clearFilters = () => {
        setSearch('');
        router.get(pageCopy.href, {}, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title={pageCopy.title} />

            <div className="flex h-full flex-1 flex-col gap-6 p-5">
                <AdminPageHeader
                    title={pageCopy.title}
                    description={pageCopy.subtitle}
                    actions={
                        <div className="flex gap-2">
                            <Link href="/leasing/leases" className={cn('rounded-lg px-3 py-2 text-sm', view === 'leases' ? 'bg-indigo-600 text-white' : 'border border-slate-200 bg-white text-slate-600')}>
                                Leases
                            </Link>
                            <Link href="/leasing/tenants" className={cn('rounded-lg px-3 py-2 text-sm', view === 'tenants' ? 'bg-indigo-600 text-white' : 'border border-slate-200 bg-white text-slate-600')}>
                                Tenants
                            </Link>
                            <Link href="/leasing/tenancies" className={cn('rounded-lg px-3 py-2 text-sm', view === 'workflow' ? 'bg-indigo-600 text-white' : 'border border-slate-200 bg-white text-slate-600')}>
                                Workflow
                            </Link>
                        </div>
                    }
                />

                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <AdminMetricCard label="Draft Leases" value={summary.draftLeases} />
                    <AdminMetricCard label="Awaiting Signature" value={summary.awaitingSignature} tone="orange" />
                    <AdminMetricCard label="Move-Ins Ready" value={summary.moveInsReady} tone="blue" />
                    <AdminMetricCard label="Active Tenants" value={summary.activeTenancies} tone="green" />
                </section>

                <Card className="premium-panel">
                    <CardHeader className="pb-4">
                        <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle className="text-base text-slate-950">{pageCopy.title}</CardTitle>
                                <CardDescription className="text-slate-500">
                                    Search residents, units, properties, or references to open the correct profile quickly.
                                </CardDescription>
                            </div>
                            <form onSubmit={applyFilters} className="flex flex-col gap-3 md:flex-row">
                                <div className="relative min-w-64">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                    <Input
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                        className="h-9 rounded-lg border-slate-200 bg-white pl-9"
                                        placeholder="Search residents..."
                                    />
                                </div>
                                <Button type="submit" variant="outline" className="h-9 rounded-lg">
                                    <FileSignature className="size-4" />
                                    Apply
                                </Button>
                                <Button type="button" variant="outline" className="h-9 rounded-lg" onClick={clearFilters}>
                                    Clear
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                </Card>

                <div className="grid gap-4">
                    <WorkspaceTable
                        title="Lease Preparation"
                        description="Approved applications that still need a lease packet or signature follow-up."
                        items={sections.leasePreparation}
                    />
                    <WorkspaceTable
                        title="Move-Ins Ready"
                        description="Signed leases ready to convert into occupied units and active tenants."
                        items={sections.moveInsReady}
                    />
                    <WorkspaceTable
                        title="Active Residents"
                        description="Tenants currently linked to occupied rooms in the portfolio."
                        items={sections.activeTenancies}
                    />
                </div>
            </div>
        </>
    );
}

TenanciesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Leasing',
            href: '/leasing/tenancies',
        },
    ],
};
