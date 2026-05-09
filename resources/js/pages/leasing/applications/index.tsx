import { Head, Link, router } from '@inertiajs/react';
import { Search, SlidersHorizontal } from 'lucide-react';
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

type ApplicationListItem = {
    id: number;
    reference: string;
    status: string;
    statusLabel: string;
    fullName: string;
    email: string;
    phone: string | null;
    source: string | null;
    desiredMoveInDate: string | null;
    documentsCount: number;
    property: {
        id: number;
        name: string;
        city: string | null;
        province: string | null;
    } | null;
    unit: {
        id: number;
        code: string;
        status: string;
    } | null;
    assignedAgent: {
        id: number;
        name: string;
    } | null;
};

type PaginatedApplications = {
    data: ApplicationListItem[];
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
};

type Summary = {
    submitted: number;
    docsRequired: number;
    underReview: number;
    approved: number;
};

function paginationLabel(label: string): string {
    return label
        .replaceAll('&laquo;', '')
        .replaceAll('&raquo;', '')
        .replaceAll('<span aria-hidden="true">', '')
        .replaceAll('</span>', '')
        .trim();
}

function statusBadgeClass(status: string): string {
    switch (status) {
        case 'submitted':
            return 'border-amber-200 bg-amber-50 text-amber-700';
        case 'docs_required':
            return 'border-orange-200 bg-orange-50 text-orange-700';
        case 'under_review':
            return 'border-indigo-200 bg-indigo-50 text-indigo-700';
        case 'approved':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700';
        case 'declined':
            return 'border-rose-200 bg-rose-50 text-rose-700';
        case 'lease_pending':
            return 'border-sky-200 bg-sky-50 text-sky-700';
        case 'ready_for_move_in':
        case 'converted':
            return 'border-slate-200 bg-slate-100 text-slate-700';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function shortStatus(label: string): string {
    if (label === 'Submitted' || label === 'Docs Required') {
        return 'Pending';
    }

    if (label === 'Under Review') {
        return 'Reviewing';
    }

    if (label === 'Lease Pending') {
        return 'Lease Sent';
    }

    if (label === 'Ready For Move In' || label === 'Converted') {
        return 'Completed';
    }

    if (label === 'Declined') {
        return 'Rejected';
    }

    return label;
}

export default function ApplicationsIndex({
    filters,
    statusOptions,
    applications,
    summary,
}: {
    filters: {
        status: string | null;
        search: string;
    };
    statusOptions: StatusOption[];
    applications: PaginatedApplications;
    summary: Summary;
}) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status ?? '');

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.get(
            '/leasing/applications',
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
        router.get('/leasing/applications', {}, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title="Applications" />

            <div className="flex h-full flex-1 flex-col gap-6 p-5">
                <AdminPageHeader
                    title="Applications"
                    description="Review applicant files, verify documents, reserve units, and move approved renters into lease generation."
                    actions={
                        <Button variant="outline" className="h-9 rounded-lg">
                            Filter
                        </Button>
                    }
                />

                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <AdminMetricCard label="Pending" value={summary.submitted} tone="orange" />
                    <AdminMetricCard label="Docs Required" value={summary.docsRequired} tone="orange" />
                    <AdminMetricCard label="Reviewing" value={summary.underReview} tone="blue" />
                    <AdminMetricCard label="Approved" value={summary.approved} tone="green" />
                </section>

                <Card className="premium-panel">
                    <CardHeader className="pb-4">
                        <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle className="text-base text-slate-950">Applications</CardTitle>
                                <CardDescription className="text-slate-500">
                                    Search the queue and open any application to review details or trigger the next action.
                                </CardDescription>
                            </div>
                            <form onSubmit={applyFilters} className="flex flex-col gap-3 md:flex-row">
                                <div className="relative min-w-64">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                    <Input
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                        className="h-9 rounded-lg border-slate-200 bg-white pl-9"
                                        placeholder="Search applications..."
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
                                    <SlidersHorizontal className="size-4" />
                                    Apply
                                </Button>
                                <Button type="button" variant="outline" className="h-9 rounded-lg" onClick={clearFilters}>
                                    Clear
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-4 overflow-x-auto">
                        <table className="min-w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-slate-200 text-xs uppercase tracking-[0.12em] text-slate-400">
                                    <th className="pb-3 font-medium">Applicant</th>
                                    <th className="pb-3 font-medium">Property</th>
                                    <th className="pb-3 font-medium">Unit</th>
                                    <th className="pb-3 font-medium">Status</th>
                                    <th className="pb-3 font-medium">Submitted</th>
                                    <th className="pb-3 font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {applications.data.length === 0 ? (
                                    <tr>
                                        <td colSpan={6} className="py-10 text-center text-slate-500">
                                            No applications matched the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    applications.data.map((application) => (
                                        <tr key={application.id} className="border-b border-slate-100 last:border-b-0">
                                            <td className="py-3 pr-4">
                                                <div className="min-w-[180px]">
                                                    <p className="font-medium text-slate-900">{application.fullName}</p>
                                                    <p className="text-xs text-slate-500">{application.reference}</p>
                                                </div>
                                            </td>
                                            <td className="py-3 pr-4 text-slate-600">
                                                {application.property?.name ?? 'Unassigned'}
                                            </td>
                                            <td className="py-3 pr-4 text-slate-600">{application.unit?.code ?? '—'}</td>
                                            <td className="py-3 pr-4">
                                                <Badge variant="outline" className={cn(statusBadgeClass(application.status), 'rounded-full')}>
                                                    {shortStatus(application.statusLabel)}
                                                </Badge>
                                            </td>
                                            <td className="py-3 pr-4 text-slate-500">{application.desiredMoveInDate ?? '—'}</td>
                                            <td className="py-3 text-indigo-600">
                                                <Link href={`/leasing/applications/${application.id}`}>View</Link>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="flex flex-wrap gap-2">
                            {applications.links.map((link, index) => (
                                <Button
                                    key={`${link.label}-${index}`}
                                    asChild={Boolean(link.url)}
                                    variant={link.active ? 'default' : 'outline'}
                                    size="sm"
                                    className="rounded-lg"
                                    disabled={!link.url}
                                >
                                    {link.url ? <Link href={link.url}>{paginationLabel(link.label)}</Link> : <span>{paginationLabel(link.label)}</span>}
                                </Button>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ApplicationsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Applications',
            href: '/leasing/applications',
        },
    ],
};
