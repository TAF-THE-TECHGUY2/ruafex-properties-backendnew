import { Head, Link } from '@inertiajs/react';
import {
    Building2,
    ClipboardList,
    FileSignature,
    Home,
    Users,
} from 'lucide-react';
import { AdminMetricCard } from '@/components/admin/metric-card';
import { AdminPageHeader } from '@/components/admin/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type Stat = {
    label: string;
    value: number;
    description: string;
};

type Queue = {
    title: string;
    value: number;
    href: string;
};

type RecentApplication = {
    id: number;
    reference: string;
    fullName: string;
    email: string;
    status: string;
    statusLabel: string;
    propertyName: string | null;
    unitCode: string | null;
    submittedAt: string | null;
    href: string;
};

type RecentLease = {
    id: number;
    residentName: string;
    propertyName: string | null;
    unitCode: string | null;
    leaseStatus: string | null;
    leaseStatusLabel: string;
    tenancyStatusLabel: string;
    updatedAt: string | null;
    href: string;
};

type TrendPoint = {
    label: string;
    count: number;
};

type StatusBreakdown = {
    status: string;
    label: string;
    count: number;
};

function statusTone(status: string): string {
    switch (status) {
        case 'approved':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700';
        case 'under_review':
            return 'border-indigo-200 bg-indigo-50 text-indigo-700';
        case 'docs_required':
        case 'lease_pending':
            return 'border-amber-200 bg-amber-50 text-amber-700';
        case 'declined':
            return 'border-rose-200 bg-rose-50 text-rose-700';
        case 'converted':
            return 'border-slate-200 bg-slate-100 text-slate-700';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function leaseTone(status: string | null): string {
    switch (status) {
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700';
        case 'pending_signature':
            return 'border-amber-200 bg-amber-50 text-amber-700';
        case 'signed':
            return 'border-indigo-200 bg-indigo-50 text-indigo-700';
        default:
            return 'border-slate-200 bg-slate-100 text-slate-700';
    }
}

function metricIcon(label: string) {
    if (label.includes('Properties')) {
        return <Building2 className="size-4" />;
    }

    if (label.includes('Applications')) {
        return <ClipboardList className="size-4" />;
    }

    if (label.includes('Leases')) {
        return <FileSignature className="size-4" />;
    }

    if (label.includes('Tenants')) {
        return <Users className="size-4" />;
    }

    return <Home className="size-4" />;
}

function metricTone(label: string): 'blue' | 'green' | 'orange' | 'red' {
    if (label.includes('Available') || label.includes('Completed Leases') || label.includes('Active Tenants')) {
        return 'green';
    }

    if (label.includes('Reserved') || label.includes('Pending')) {
        return 'orange';
    }

    if (label.includes('Occupied')) {
        return 'red';
    }

    return 'blue';
}

function LineChart({ points }: { points: TrendPoint[] }) {
    const width = 460;
    const height = 180;
    const maxValue = Math.max(...points.map((point) => point.count), 1);
    const step = points.length > 1 ? width / (points.length - 1) : width;
    const path = points
        .map((point, index) => {
            const x = index * step;
            const y = height - (point.count / maxValue) * 120 - 20;

            return `${index === 0 ? 'M' : 'L'} ${x} ${y}`;
        })
        .join(' ');

    return (
        <div className="space-y-3">
            <svg viewBox={`0 0 ${width} ${height}`} className="h-44 w-full" aria-hidden="true">
                {points.map((point, index) => {
                    const x = index * step;

                    return (
                        <line
                            key={point.label}
                            x1={x}
                            y1={height}
                            x2={x}
                            y2={20}
                            stroke="rgba(148,163,184,0.18)"
                            strokeDasharray="4 8"
                        />
                    );
                })}
                <path
                    d={path}
                    fill="none"
                    stroke="#4f5dff"
                    strokeWidth="3"
                    strokeLinecap="round"
                />
                {points.map((point, index) => {
                    const x = index * step;
                    const y = height - (point.count / maxValue) * 120 - 20;

                    return <circle key={`${point.label}-dot`} cx={x} cy={y} r="4" fill="#4f5dff" />;
                })}
            </svg>

            <div className="grid grid-cols-6 gap-2 text-center text-xs text-slate-500">
                {points.map((point) => (
                    <div key={point.label}>
                        <p>{point.label}</p>
                    </div>
                ))}
            </div>
        </div>
    );
}

function DonutChart({ items }: { items: StatusBreakdown[] }) {
    const total = items.reduce((sum, item) => sum + item.count, 0);
    const circumference = 2 * Math.PI * 42;
    const palette = ['#fbbf24', '#4f5dff', '#22c55e', '#ef4444', '#94a3b8', '#8b5cf6'];
    const segments = items.reduce(
        (result, item) => {
            const dash = total > 0 ? (item.count / total) * circumference : 0;
            const dashOffset = circumference - dash - result.offset;

            return {
                offset: result.offset + dash,
                segments: [...result.segments, { dash, dashOffset }],
            };
        },
        { offset: 0, segments: [] as Array<{ dash: number; dashOffset: number }> },
    ).segments;

    return (
        <div className="flex items-center gap-6">
            <div className="relative flex h-36 w-36 items-center justify-center">
                <svg viewBox="0 0 120 120" className="h-full w-full -rotate-90" aria-hidden="true">
                    <circle cx="60" cy="60" r="42" fill="none" stroke="#eef2f7" strokeWidth="12" />
                    {items.map((item, index) => {
                        const segment = segments[index] ?? { dash: 0, dashOffset: circumference };

                        return (
                            <circle
                                key={item.status}
                                cx="60"
                                cy="60"
                                r="42"
                                fill="none"
                                stroke={palette[index % palette.length]}
                                strokeWidth="12"
                                strokeDasharray={`${segment.dash} ${circumference}`}
                                strokeDashoffset={-segment.dashOffset}
                                strokeLinecap="round"
                            />
                        );
                    })}
                </svg>
                <div className="absolute text-center">
                    <p className="text-xs font-medium uppercase tracking-[0.16em] text-slate-400">Total</p>
                    <p className="text-2xl font-semibold text-slate-950">{total}</p>
                </div>
            </div>

            <div className="space-y-3 text-sm">
                {items.map((item, index) => (
                    <div key={item.status} className="flex items-center gap-3">
                        <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: palette[index % palette.length] }} />
                        <span className="min-w-28 text-slate-600">{item.label}</span>
                        <span className="font-medium text-slate-900">{item.count}</span>
                    </div>
                ))}
            </div>
        </div>
    );
}

export default function Dashboard({
    stats,
    recentApplications,
    recentLeases,
    queues,
    applicationTrends,
    applicationStatusBreakdown,
}: {
    stats: Stat[];
    recentApplications: RecentApplication[];
    recentLeases: RecentLease[];
    queues: Queue[];
    applicationTrends: TrendPoint[];
    applicationStatusBreakdown: StatusBreakdown[];
}) {
    return (
        <>
            <Head title="Dashboard" />

            <div className="flex h-full flex-1 flex-col gap-6 p-5">
                <AdminPageHeader
                    title="Dashboard"
                    description="Welcome back. Here’s the current picture across properties, inventory, applications, leases, and tenants."
                    actions={
                        <div className="flex gap-2">
                            <Button variant="outline" className="h-9 rounded-lg text-xs">
                                May 12 - May 18, 2024
                            </Button>
                        </div>
                    }
                />

                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    {stats.slice(0, 4).map((stat) => (
                        <AdminMetricCard
                            key={stat.label}
                            label={stat.label}
                            value={stat.value}
                            delta={stat.description}
                            icon={metricIcon(stat.label)}
                            tone={metricTone(stat.label)}
                        />
                    ))}
                </section>

                <section className="grid gap-4 xl:grid-cols-[1.15fr_0.85fr]">
                    <div className="grid gap-4">
                        <div className="grid gap-4 md:grid-cols-3">
                            {stats.slice(4).map((stat) => (
                                <AdminMetricCard
                                    key={stat.label}
                                    label={stat.label}
                                    value={stat.value}
                                    delta={stat.description}
                                    icon={metricIcon(stat.label)}
                                    tone={metricTone(stat.label)}
                                />
                            ))}
                        </div>

                        <Card className="premium-panel">
                            <CardHeader className="pb-2">
                                <div className="flex items-center justify-between gap-3">
                                    <div>
                                        <CardTitle className="text-base text-slate-950">Applications Over Time</CardTitle>
                                        <CardDescription className="text-slate-500">
                                            Recent intake from the public website.
                                        </CardDescription>
                                    </div>
                                    <Button variant="outline" className="h-8 rounded-lg text-xs">
                                        Last 7 Days
                                    </Button>
                                </div>
                            </CardHeader>
                            <CardContent>
                                <LineChart points={applicationTrends} />
                            </CardContent>
                        </Card>
                    </div>

                    <div className="grid gap-4">
                        <Card className="premium-panel">
                            <CardHeader>
                                <CardTitle className="text-base text-slate-950">Applications by Status</CardTitle>
                                <CardDescription className="text-slate-500">
                                    Current spread across the review pipeline.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <DonutChart items={applicationStatusBreakdown} />
                            </CardContent>
                        </Card>

                        <Card className="premium-panel">
                            <CardHeader>
                                <CardTitle className="text-base text-slate-950">Action Queues</CardTitle>
                                <CardDescription className="text-slate-500">
                                    Jump straight into the work that needs attention.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {queues.map((queue) => (
                                    <Link
                                        key={queue.title}
                                        href={queue.href}
                                        className="flex items-center justify-between rounded-xl border border-slate-200 px-4 py-3 transition hover:border-slate-300 hover:bg-slate-50"
                                    >
                                        <div>
                                            <p className="font-medium text-slate-900">{queue.title}</p>
                                            <p className="text-xs text-slate-500">Open workflow</p>
                                        </div>
                                        <span className="text-lg font-semibold text-slate-950">{queue.value}</span>
                                    </Link>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                </section>

                <section className="grid gap-4 xl:grid-cols-[1.15fr_0.85fr]">
                    <Card className="premium-panel">
                        <CardHeader className="pb-2">
                            <div className="flex items-center justify-between gap-3">
                                <div>
                                    <CardTitle className="text-base text-slate-950">Recent Applications</CardTitle>
                                    <CardDescription className="text-slate-500">
                                        Latest applicant activity flowing into the admin.
                                    </CardDescription>
                                </div>
                                <Link href="/leasing/applications" className="text-xs font-medium text-indigo-600">
                                    View All Applications
                                </Link>
                            </div>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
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
                                    {recentApplications.map((application) => (
                                        <tr key={application.id} className="border-b border-slate-100 last:border-b-0">
                                            <td className="py-3 pr-4">
                                                <p className="font-medium text-slate-900">{application.fullName}</p>
                                                <p className="text-xs text-slate-500">{application.reference}</p>
                                            </td>
                                            <td className="py-3 pr-4 text-slate-600">{application.propertyName ?? 'Unassigned'}</td>
                                            <td className="py-3 pr-4 text-slate-600">{application.unitCode ?? '-'}</td>
                                            <td className="py-3 pr-4">
                                                <Badge variant="outline" className={cn(statusTone(application.status), 'rounded-full')}>
                                                    {application.statusLabel}
                                                </Badge>
                                            </td>
                                            <td className="py-3 pr-4 text-slate-500">{application.submittedAt ?? 'Just now'}</td>
                                            <td className="py-3 text-indigo-600">
                                                <Link href={application.href}>View</Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>

                    <Card className="premium-panel">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base text-slate-950">Recent Leases</CardTitle>
                            <CardDescription className="text-slate-500">
                                Lease progress and most recent updates.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {recentLeases.map((lease) => (
                                <Link
                                    key={lease.id}
                                    href={lease.href}
                                    className="block rounded-xl border border-slate-200 p-4 transition hover:border-slate-300 hover:bg-slate-50"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="space-y-2">
                                            <p className="font-medium text-slate-900">{lease.residentName}</p>
                                            <p className="text-sm text-slate-500">
                                                {[lease.propertyName, lease.unitCode].filter(Boolean).join(' · ') || 'No property linked'}
                                            </p>
                                            <div className="flex flex-wrap gap-2">
                                                <Badge variant="outline" className={cn(leaseTone(lease.leaseStatus), 'rounded-full')}>
                                                    {lease.leaseStatusLabel}
                                                </Badge>
                                                <Badge variant="outline" className="rounded-full border-slate-200 bg-slate-50 text-slate-600">
                                                    {lease.tenancyStatusLabel}
                                                </Badge>
                                            </div>
                                        </div>
                                        <p className="text-xs text-slate-400">{lease.updatedAt ?? 'Just now'}</p>
                                    </div>
                                </Link>
                            ))}
                        </CardContent>
                    </Card>
                </section>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
