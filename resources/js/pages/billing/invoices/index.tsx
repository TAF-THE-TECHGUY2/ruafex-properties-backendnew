import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, Mail, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type InvoiceCard = {
    id: number;
    invoiceNumber: string;
    residentName: string;
    residentEmail: string | null;
    residentPhone: string | null;
    billingMonth: string | null;
    billingMonthLabel: string | null;
    status: string;
    statusLabel: string;
    isOverdue: boolean;
    daysOverdue: number;
    dueOn: string | null;
    issuedOn: string | null;
    total: number;
    amountPaid: number;
    outstandingAmount: number;
    pendingSubmissions: number;
    property: {
        name: string;
        city: string | null;
        province: string | null;
    } | null;
    unit: {
        code: string;
        name: string | null;
    } | null;
};

type StatusOption = {
    value: string;
    label: string;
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
        case 'issued':
            return 'border-slate-200 bg-slate-50 text-slate-700';
        case 'pending_review':
            return 'border-amber-200 bg-amber-50 text-amber-900';
        case 'partial':
            return 'border-cyan-200 bg-cyan-50 text-cyan-900';
        case 'paid':
            return 'border-emerald-200 bg-emerald-50 text-emerald-900';
        case 'declined':
            return 'border-rose-200 bg-rose-50 text-rose-900';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function QueueSection({
    title,
    description,
    items,
    empty,
}: {
    title: string;
    description: string;
    items: InvoiceCard[];
    empty: string;
}) {
    return (
        <Card className="border-slate-200/80 shadow-sm">
            <CardHeader>
                <CardTitle className="text-lg text-slate-950">
                    {title}
                </CardTitle>
                <CardDescription className="text-slate-600">
                    {description}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                {items.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">
                        {empty}
                    </div>
                ) : (
                    items.map((invoice) => (
                        <Link
                            key={invoice.id}
                            href={`/billing/invoices/${invoice.id}`}
                            className="block rounded-xl border border-slate-200 bg-white px-4 py-4 transition-colors hover:border-slate-300 hover:bg-slate-50"
                        >
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="font-semibold text-slate-950">
                                    {invoice.residentName}
                                </p>
                                <Badge
                                    variant="outline"
                                    className={cn(statusClass(invoice.status))}
                                >
                                    {invoice.statusLabel}
                                </Badge>
                                {invoice.isOverdue && (
                                    <Badge
                                        variant="outline"
                                        className="border-rose-200 bg-rose-50 text-rose-900"
                                    >
                                        {invoice.daysOverdue} day{invoice.daysOverdue === 1 ? '' : 's'} overdue
                                    </Badge>
                                )}
                            </div>
                            <div className="mt-3 grid gap-2 text-sm text-slate-600">
                                <p>
                                    {invoice.property?.name ?? 'Unknown property'}
                                    {' · '}
                                    {invoice.unit?.code ?? 'No unit'}
                                </p>
                                <p>
                                    Due {invoice.dueOn ?? 'TBD'}
                                    {' · '}
                                    Outstanding {money(invoice.outstandingAmount)}
                                </p>
                            </div>
                        </Link>
                    ))
                )}
            </CardContent>
        </Card>
    );
}

export default function BillingInvoicesIndex({
    filters,
    actions,
    statusOptions,
    summary,
    sections,
}: {
    filters: {
        search: string;
        status: string;
        month: string;
    };
    actions: {
        canGenerate: boolean;
    };
    statusOptions: StatusOption[];
    summary: {
        outstandingAmount: number;
        pendingReview: number;
        overdue: number;
        paidThisMonth: number;
    };
    sections: {
        reviewQueue: InvoiceCard[];
        overdue: InvoiceCard[];
        filteredInvoices: InvoiceCard[];
    };
}) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [month, setMonth] = useState(filters.month);
    const [generating, setGenerating] = useState(false);

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.get(
            '/billing/invoices',
            {
                search: search || undefined,
                status: status || undefined,
                month: month || undefined,
            },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const generateInvoices = () => {
        setGenerating(true);

        router.post(
            '/billing/invoices/generate',
            {
                month,
            },
            {
                preserveScroll: true,
                onFinish: () => setGenerating(false),
            },
        );
    };

    return (
        <>
            <Head title="Billing" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Outstanding</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">
                                {money(summary.outstandingAmount)}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Pending Review</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">
                                {summary.pendingReview}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Overdue</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">
                                {summary.overdue}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Paid This Month</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">
                                {summary.paidThisMonth}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                </section>

                <Card className="border-slate-200/80 shadow-sm">
                    <CardHeader className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                        <div>
                            <CardTitle className="text-xl text-slate-950">
                                Billing Workspace
                            </CardTitle>
                            <CardDescription className="max-w-3xl text-slate-600">
                                Generate monthly invoices, see who is late, and review proof of payment without losing the
                                resident context.
                            </CardDescription>
                        </div>
                        {actions.canGenerate && (
                            <Button
                                type="button"
                                onClick={generateInvoices}
                                disabled={generating}
                                className="bg-slate-950 text-white hover:bg-slate-800"
                            >
                                <Mail className="mr-2 size-4" />
                                {generating ? 'Generating...' : 'Generate & email invoices'}
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <form
                            onSubmit={applyFilters}
                            className="grid gap-3 xl:grid-cols-[1fr_180px_180px_auto]"
                        >
                            <label className="grid gap-2">
                                <span className="text-sm font-medium text-slate-700">
                                    Search
                                </span>
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                    <Input
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                        placeholder="Resident, property, unit, or invoice"
                                        className="pl-9"
                                    />
                                </div>
                            </label>

                            <label className="grid gap-2">
                                <span className="text-sm font-medium text-slate-700">
                                    Status
                                </span>
                                <select
                                    value={status}
                                    onChange={(event) => setStatus(event.target.value)}
                                    className="flex h-10 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs outline-none transition placeholder:text-slate-400 focus-visible:border-slate-400"
                                >
                                    {statusOptions.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="grid gap-2">
                                <span className="text-sm font-medium text-slate-700">
                                    Billing Month
                                </span>
                                <Input
                                    type="month"
                                    value={month}
                                    onChange={(event) => setMonth(event.target.value)}
                                />
                            </label>

                            <div className="flex items-end gap-3">
                                <Button type="submit" className="bg-slate-950 text-white hover:bg-slate-800">
                                    Filter
                                </Button>
                            </div>
                        </form>

                        <div className="grid gap-6 xl:grid-cols-2">
                            <QueueSection
                                title="Review Queue"
                                description="Payment proofs waiting for an approval decision."
                                items={sections.reviewQueue}
                                empty="No payment proofs are waiting for review."
                            />
                            <QueueSection
                                title="Overdue"
                                description="Residents with unpaid invoices past their grace window."
                                items={sections.overdue}
                                empty="No invoices are overdue right now."
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card className="border-slate-200/80 shadow-sm">
                    <CardHeader>
                        <CardTitle className="text-xl text-slate-950">
                            Invoice List
                        </CardTitle>
                        <CardDescription className="text-slate-600">
                            The filtered monthly view keeps paid, unpaid, and late residents visible in one place.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {sections.filteredInvoices.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-sm text-slate-600">
                                No invoices match this filter set yet.
                            </div>
                        ) : (
                            sections.filteredInvoices.map((invoice) => (
                                <Link
                                    key={invoice.id}
                                    href={`/billing/invoices/${invoice.id}`}
                                    className="block rounded-2xl border border-slate-200 bg-white px-5 py-5 transition-colors hover:border-slate-300 hover:bg-slate-50"
                                >
                                    <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                                        <div className="space-y-3">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="text-lg font-semibold text-slate-950">
                                                    {invoice.residentName}
                                                </p>
                                                <Badge
                                                    variant="outline"
                                                    className={cn(statusClass(invoice.status))}
                                                >
                                                    {invoice.statusLabel}
                                                </Badge>
                                                {invoice.isOverdue && (
                                                    <Badge
                                                        variant="outline"
                                                        className="border-rose-200 bg-rose-50 text-rose-900"
                                                    >
                                                        {invoice.daysOverdue} day{invoice.daysOverdue === 1 ? '' : 's'} overdue
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="grid gap-2 text-sm text-slate-600 md:grid-cols-2">
                                                <p>
                                                    <span className="font-medium text-slate-900">Invoice:</span>
                                                    {' '}
                                                    {invoice.invoiceNumber}
                                                </p>
                                                <p>
                                                    <span className="font-medium text-slate-900">Billing month:</span>
                                                    {' '}
                                                    {invoice.billingMonthLabel ?? 'Not set'}
                                                </p>
                                                <p>
                                                    <span className="font-medium text-slate-900">Property / unit:</span>
                                                    {' '}
                                                    {invoice.property?.name ?? 'Unknown property'}
                                                    {' · '}
                                                    {invoice.unit?.code ?? 'No unit'}
                                                </p>
                                                <p>
                                                    <span className="font-medium text-slate-900">Due date:</span>
                                                    {' '}
                                                    {invoice.dueOn ?? 'TBD'}
                                                </p>
                                            </div>
                                        </div>

                                        <div className="grid gap-3 text-sm text-slate-600 xl:min-w-[250px]">
                                            <div className="rounded-xl bg-slate-50 px-4 py-3">
                                                <p className="text-xs uppercase tracking-[0.2em] text-slate-500">
                                                    Outstanding
                                                </p>
                                                <p className="text-lg font-semibold text-slate-950">
                                                    {money(invoice.outstandingAmount)}
                                                </p>
                                            </div>
                                            <div className="rounded-xl bg-slate-50 px-4 py-3">
                                                <p className="text-xs uppercase tracking-[0.2em] text-slate-500">
                                                    Paid so far
                                                </p>
                                                <p className="text-lg font-semibold text-slate-950">
                                                    {money(invoice.amountPaid)}
                                                </p>
                                            </div>
                                            {invoice.pendingSubmissions > 0 && (
                                                <div className="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900">
                                                    <AlertCircle className="size-4" />
                                                    <span>
                                                        {invoice.pendingSubmissions} proof submission{invoice.pendingSubmissions === 1 ? '' : 's'} waiting
                                                    </span>
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                </Link>
                            ))
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
