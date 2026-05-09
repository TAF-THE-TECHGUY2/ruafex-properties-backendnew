import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Plus, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { AdminMetricCard } from '@/components/admin/metric-card';
import { AdminPageHeader } from '@/components/admin/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type Option = {
    value: string;
    label: string;
};

type UnitCard = {
    id: number;
    code: string;
    name: string | null;
    status: string;
    property: {
        id: number;
        name: string;
        city: string | null;
        province: string | null;
    } | null;
    roomType: string | null;
    bedrooms: number;
    bathrooms: number;
    monthlyRent: number;
    depositAmount: number;
    availableFrom: string | null;
    context: {
        label: string;
        detail: string;
    } | null;
    linkedTenantName: string | null;
    workspaceLink: string | null;
    editLink: string;
    canManageInventory: boolean;
    canReleaseReservation: boolean;
};

type Board = {
    vacant: UnitCard[];
    reserved: UnitCard[];
    occupied: UnitCard[];
    maintenance: UnitCard[];
    offline: UnitCard[];
};

type Summary = {
    vacant: number;
    reserved: number;
    occupied: number;
    maintenance: number;
    offline: number;
};

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

function statusClass(status: string): string {
    switch (status) {
        case 'vacant':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700';
        case 'reserved':
            return 'border-amber-200 bg-amber-50 text-amber-700';
        case 'occupied':
            return 'border-rose-200 bg-rose-50 text-rose-700';
        case 'maintenance':
            return 'border-slate-200 bg-slate-100 text-slate-700';
        case 'offline':
            return 'border-slate-300 bg-slate-200 text-slate-700';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function statusLabel(status: string): string {
    switch (status) {
        case 'vacant':
            return 'Available';
        case 'reserved':
            return 'Reserved';
        case 'occupied':
            return 'Occupied';
        case 'maintenance':
            return 'Maintenance';
        case 'offline':
            return 'Inactive';
        default:
            return status;
    }
}

export default function UnitsIndex({
    filters,
    propertyOptions,
    summary,
    board,
}: {
    filters: {
        search: string;
        propertyId: string;
    };
    propertyOptions: Option[];
    summary: Summary;
    board: Board;
}) {
    const [search, setSearch] = useState(filters.search);
    const [propertyId, setPropertyId] = useState(filters.propertyId);
    const [processingKey, setProcessingKey] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);

    const units = useMemo(
        () => [...board.vacant, ...board.reserved, ...board.occupied, ...board.maintenance, ...board.offline],
        [board],
    );

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.get(
            '/leasing/units',
            {
                search: search || undefined,
                property_id: propertyId || undefined,
            },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const clearFilters = () => {
        setSearch('');
        setPropertyId('');
        router.get('/leasing/units', {}, { preserveState: true, replace: true });
    };

    const updateStatus = (unitId: number, status: 'vacant' | 'maintenance' | 'offline') => {
        setActionError(null);
        setProcessingKey(`${unitId}:${status}`);

        router.patch(
            `/leasing/units/${unitId}/status`,
            { status },
            {
                preserveScroll: true,
                onError: (errors) => {
                    setActionError(typeof errors.status === 'string' ? errors.status : 'The unit status could not be updated.');
                },
                onFinish: () => setProcessingKey(null),
            },
        );
    };

    const releaseReservation = (unitId: number) => {
        setActionError(null);
        setProcessingKey(`${unitId}:release`);

        router.patch(
            `/leasing/units/${unitId}/release-reservation`,
            {},
            {
                preserveScroll: true,
                onError: (errors) => {
                    setActionError(typeof errors.unit === 'string' ? errors.unit : 'The reservation could not be released.');
                },
                onFinish: () => setProcessingKey(null),
            },
        );
    };

    return (
        <>
            <Head title="Units / Rooms" />

            <div className="flex h-full flex-1 flex-col gap-6 p-5">
                <AdminPageHeader
                    title="Units / Rooms"
                    description="Track room inventory, current availability, and leasing links across every property."
                    actions={
                        <Button asChild className="h-9 rounded-lg premium-gradient text-white hover:opacity-95">
                            <Link href="/leasing/units/new">
                                <Plus className="size-4" />
                                Add Unit
                            </Link>
                        </Button>
                    }
                />

                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                    <AdminMetricCard label="Available Units" value={summary.vacant} tone="green" />
                    <AdminMetricCard label="Reserved Units" value={summary.reserved} tone="orange" />
                    <AdminMetricCard label="Occupied Units" value={summary.occupied} tone="red" />
                    <AdminMetricCard label="Maintenance" value={summary.maintenance} />
                    <AdminMetricCard label="Inactive" value={summary.offline} />
                </section>

                <Card className="premium-panel">
                    <CardHeader className="pb-4">
                        <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle className="text-base text-slate-950">Units / Rooms</CardTitle>
                                <CardDescription className="text-slate-500">
                                    Group inventory by property and manage availability without breaking the workflow.
                                </CardDescription>
                            </div>
                            <form onSubmit={applyFilters} className="flex flex-col gap-3 md:flex-row">
                                <div className="relative min-w-64">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                    <Input
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                        className="h-9 rounded-lg border-slate-200 bg-white pl-9"
                                        placeholder="Search units..."
                                    />
                                </div>
                                <select
                                    value={propertyId}
                                    onChange={(event) => setPropertyId(event.target.value)}
                                    className="h-9 rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-900 outline-none"
                                >
                                    <option value="">All properties</option>
                                    {propertyOptions.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                                <Button type="submit" variant="outline" className="h-9 rounded-lg">
                                    Apply
                                </Button>
                                <Button type="button" variant="outline" className="h-9 rounded-lg" onClick={clearFilters}>
                                    Clear
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-4 overflow-x-auto">
                        {actionError ? <p className="text-sm text-rose-600">{actionError}</p> : null}

                        <table className="min-w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-slate-200 text-xs uppercase tracking-[0.12em] text-slate-400">
                                    <th className="pb-3 font-medium">Unit</th>
                                    <th className="pb-3 font-medium">Property</th>
                                    <th className="pb-3 font-medium">Type</th>
                                    <th className="pb-3 font-medium">Rent</th>
                                    <th className="pb-3 font-medium">Status</th>
                                    <th className="pb-3 font-medium">Linked Tenant</th>
                                    <th className="pb-3 font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {units.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="py-10 text-center text-slate-500">
                                            No units matched the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    units.map((unit) => (
                                        <tr key={unit.id} className="border-b border-slate-100 last:border-b-0">
                                            <td className="py-3 pr-4">
                                                <div className="min-w-[130px]">
                                                    <p className="font-medium text-slate-900">{unit.code}</p>
                                                    <p className="text-xs text-slate-500">{unit.name || `${unit.bedrooms} Bed / ${unit.bathrooms} Bath`}</p>
                                                </div>
                                            </td>
                                            <td className="py-3 pr-4 text-slate-600">
                                                {unit.property?.name ?? 'Unknown property'}
                                            </td>
                                            <td className="py-3 pr-4 text-slate-600">
                                                {unit.roomType ?? `${unit.bedrooms} Bed / ${unit.bathrooms} Bath`}
                                            </td>
                                            <td className="py-3 pr-4 text-slate-600">{money(unit.monthlyRent)}</td>
                                            <td className="py-3 pr-4">
                                                <Badge variant="outline" className={cn(statusClass(unit.status), 'rounded-full')}>
                                                    {statusLabel(unit.status)}
                                                </Badge>
                                            </td>
                                            <td className="py-3 pr-4 text-slate-600">
                                                {unit.linkedTenantName ?? '—'}
                                            </td>
                                            <td className="py-3">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Button asChild size="sm" variant="outline" className="h-8 rounded-lg px-3">
                                                        <Link href={unit.editLink}>Edit</Link>
                                                    </Button>
                                                    {unit.workspaceLink ? (
                                                        <Button asChild size="sm" variant="outline" className="h-8 rounded-lg px-3">
                                                            <Link href={unit.workspaceLink}>
                                                                View
                                                                <ArrowRight className="size-4" />
                                                            </Link>
                                                        </Button>
                                                    ) : null}
                                                    {unit.canManageInventory ? (
                                                        <>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-8 rounded-lg px-3"
                                                                disabled={processingKey === `${unit.id}:vacant` || unit.status === 'vacant'}
                                                                onClick={() => updateStatus(unit.id, 'vacant')}
                                                            >
                                                                Available
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-8 rounded-lg px-3"
                                                                disabled={processingKey === `${unit.id}:maintenance` || unit.status === 'maintenance'}
                                                                onClick={() => updateStatus(unit.id, 'maintenance')}
                                                            >
                                                                Maint
                                                            </Button>
                                                        </>
                                                    ) : null}
                                                    {unit.canReleaseReservation ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-8 rounded-lg px-3"
                                                            disabled={processingKey === `${unit.id}:release`}
                                                            onClick={() => releaseReservation(unit.id)}
                                                        >
                                                            Release
                                                        </Button>
                                                    ) : null}
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

UnitsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Units / Rooms',
            href: '/leasing/units',
        },
    ],
};
