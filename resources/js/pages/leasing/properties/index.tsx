import { Head, Link, router } from '@inertiajs/react';
import { Eye, Globe, Plus, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { AdminMetricCard } from '@/components/admin/metric-card';
import { AdminPageHeader } from '@/components/admin/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type StatusOption = {
    value: string;
    label: string;
};

type PropertyListItem = {
    id: number;
    name: string;
    slug: string;
    headline: string | null;
    city: string | null;
    province: string | null;
    listingType: string;
    listingTypeLabel: string;
    marketingStatus: string;
    marketingStatusLabel: string;
    isFeatured: boolean;
    publishedAt: string | null;
    createdAt: string | null;
    unitsCount: number;
    vacantUnitsCount: number;
    fromRent: number;
    image: string | null;
    readinessScore: number;
    publishable: boolean;
    blockers: string[];
    nextAction: string;
    previewLink: string;
    publicUrl: string | null;
    editLink: string;
    canDelete: boolean;
};

type Summary = {
    all: number;
    live: number;
    draft: number;
    paused: number;
    readyToPublish: number;
    needsAttention: number;
};

const PLACEHOLDER_IMAGE =
    "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='160' height='112' viewBox='0 0 160 112'%3E%3Cdefs%3E%3ClinearGradient id='g' x1='0' y1='0' x2='1' y2='1'%3E%3Cstop stop-color='%232f4bff'/%3E%3Cstop offset='1' stop-color='%238b5cf6'/%3E%3C/linearGradient%3E%3C/defs%3E%3Crect width='160' height='112' rx='18' fill='url(%23g)'/%3E%3C/svg%3E";

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

function statusBadgeClass(status: string): string {
    switch (status) {
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700';
        case 'paused':
            return 'border-amber-200 bg-amber-50 text-amber-700';
        case 'archived':
            return 'border-rose-200 bg-rose-50 text-rose-700';
        default:
            return 'border-indigo-200 bg-indigo-50 text-indigo-700';
    }
}

export default function PropertiesIndex({
    filters,
    statusOptions,
    summary,
    properties,
}: {
    filters: {
        search: string;
        status: string | null;
    };
    statusOptions: StatusOption[];
    summary: Summary;
    sections: {
        needsAttention: PropertyListItem[];
        readyToPublish: PropertyListItem[];
        liveNow: PropertyListItem[];
    };
    properties: PropertyListItem[];
}) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status ?? '');

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.get(
            '/leasing/properties',
            {
                search: search || undefined,
                status: status || undefined,
            },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const clearFilters = () => {
        setSearch('');
        setStatus('');
        router.get('/leasing/properties', {}, { preserveState: true, replace: true });
    };

    const deleteProperty = (property: PropertyListItem) => {
        if (!property.canDelete) {
            return;
        }

        if (!window.confirm(`Delete ${property.name}? This only works when there is no linked inventory or leasing history.`)) {
            return;
        }

        router.delete(`/leasing/properties/${property.id}`, {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Properties" />

            <div className="flex h-full flex-1 flex-col gap-6 p-5">
                <AdminPageHeader
                    title="Properties"
                    description="Manage the property records that feed your public website and the internal leasing workflow."
                    actions={
                        <>
                            <Button variant="outline" className="h-9 rounded-lg">
                                Filter
                            </Button>
                            <Button asChild className="h-9 rounded-lg premium-gradient text-white hover:opacity-95">
                                <Link href="/leasing/properties/new">
                                    <Plus className="size-4" />
                                    Add Property
                                </Link>
                            </Button>
                        </>
                    }
                />

                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <AdminMetricCard label="Total Properties" value={summary.all} />
                    <AdminMetricCard label="Published" value={summary.live} tone="green" />
                    <AdminMetricCard label="Ready To Publish" value={summary.readyToPublish} tone="blue" />
                    <AdminMetricCard label="Needs Attention" value={summary.needsAttention} tone="orange" />
                </section>

                <Card className="premium-panel">
                    <CardHeader className="pb-4">
                        <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle className="text-base text-slate-950">Properties</CardTitle>
                                <CardDescription className="text-slate-500">
                                    Search, filter, and manage property visibility across the public site.
                                </CardDescription>
                            </div>
                            <form onSubmit={applyFilters} className="flex flex-col gap-3 md:flex-row">
                                <div className="relative min-w-64">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                    <Input
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                        className="h-9 rounded-lg border-slate-200 bg-white pl-9"
                                        placeholder="Search properties..."
                                    />
                                </div>
                                <select
                                    value={status}
                                    onChange={(event) => setStatus(event.target.value)}
                                    className="h-9 rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-900 outline-none"
                                >
                                    <option value="">All statuses</option>
                                    {statusOptions.map((option) => (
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
                    <CardContent className="overflow-x-auto">
                        <table className="min-w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-slate-200 text-xs uppercase tracking-[0.12em] text-slate-400">
                                    <th className="pb-3 font-medium">Property</th>
                                    <th className="pb-3 font-medium">Location</th>
                                    <th className="pb-3 font-medium">Units</th>
                                    <th className="pb-3 font-medium">Available</th>
                                    <th className="pb-3 font-medium">Status</th>
                                    <th className="pb-3 font-medium">Created</th>
                                    <th className="pb-3 font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {properties.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="py-10 text-center text-slate-500">
                                            No properties matched the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    properties.map((property) => (
                                        <tr key={property.id} className="border-b border-slate-100 last:border-b-0">
                                            <td className="py-3 pr-4">
                                                <div className="flex min-w-[280px] items-center gap-3">
                                                    <img
                                                        src={property.image ?? PLACEHOLDER_IMAGE}
                                                        alt={property.name}
                                                        className="h-14 w-20 rounded-xl object-cover"
                                                    />
                                                    <div>
                                                        <div className="flex items-center gap-2">
                                                            <p className="font-medium text-slate-900">{property.name}</p>
                                                            {property.isFeatured ? (
                                                                <Badge variant="outline" className="rounded-full border-indigo-200 bg-indigo-50 text-indigo-700">
                                                                    Featured
                                                                </Badge>
                                                            ) : null}
                                                        </div>
                                                        <p className="text-xs text-slate-500">{property.slug}</p>
                                                        <p className="text-xs text-slate-400">
                                                            {property.fromRent > 0 ? `From ${money(property.fromRent)}` : 'Rent not set'}
                                                        </p>
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="py-3 pr-4 text-slate-600">
                                                {[property.city, property.province].filter(Boolean).join(', ') || 'No location'}
                                            </td>
                                            <td className="py-3 pr-4 text-slate-600">{property.unitsCount}</td>
                                            <td className="py-3 pr-4 text-slate-600">{property.vacantUnitsCount}</td>
                                            <td className="py-3 pr-4">
                                                <div className="space-y-1">
                                                    <Badge variant="outline" className={cn(statusBadgeClass(property.marketingStatus), 'rounded-full')}>
                                                        {property.marketingStatusLabel}
                                                    </Badge>
                                                    <p className="text-xs text-slate-400">
                                                        {property.blockers.length > 0 ? `${property.blockers.length} blockers` : 'Ready'}
                                                    </p>
                                                </div>
                                            </td>
                                            <td className="py-3 pr-4 text-slate-500">{property.createdAt ?? '—'}</td>
                                            <td className="py-3">
                                                <div className="flex items-center gap-3 text-slate-400">
                                                    <Link href={property.editLink} className="hover:text-indigo-600">
                                                        <Eye className="size-4" />
                                                    </Link>
                                                    <Link href={property.previewLink} className="hover:text-indigo-600">
                                                        <Eye className="size-4" />
                                                    </Link>
                                                    {property.publicUrl ? (
                                                        <a href={property.publicUrl} target="_blank" rel="noreferrer" className="hover:text-indigo-600">
                                                            <Globe className="size-4" />
                                                        </a>
                                                    ) : null}
                                                    <button
                                                        type="button"
                                                        className="hover:text-rose-500 disabled:cursor-not-allowed disabled:opacity-30"
                                                        disabled={!property.canDelete}
                                                        onClick={() => deleteProperty(property)}
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </button>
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

PropertiesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Properties',
            href: '/leasing/properties',
        },
    ],
};
