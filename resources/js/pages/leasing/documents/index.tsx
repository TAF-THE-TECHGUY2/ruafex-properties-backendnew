import { Head, Link, router } from '@inertiajs/react';
import { ExternalLink, FileStack, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type StatusOption = {
    value: string;
    label: string;
};

type DocumentItem = {
    id: string;
    kind: 'application' | 'lease';
    title: string;
    typeLabel: string;
    personName: string | null;
    propertyName: string | null;
    unitCode: string | null;
    reference: string | null;
    status: string;
    statusLabel: string;
    uploadedAt: string | null;
    verifiedAt: string | null;
    fileUrl: string | null;
    workspaceHref: string | null;
};

function statusClass(status: string): string {
    switch (status) {
        case 'verified':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700';
        case 'needs_update':
            return 'border-amber-200 bg-amber-50 text-amber-700';
        case 'lease_document':
            return 'border-indigo-200 bg-indigo-50 text-indigo-700';
        default:
            return 'border-slate-200 bg-slate-100 text-slate-700';
    }
}

export default function DocumentsIndex({
    filters,
    statusOptions,
    summary,
    documents,
}: {
    filters: {
        search: string;
        status: string | null;
    };
    statusOptions: StatusOption[];
    summary: {
        total: number;
        pending: number;
        verified: number;
        needsUpdate: number;
    };
    documents: DocumentItem[];
}) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status ?? '');

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.get(
            '/leasing/documents',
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
        router.get('/leasing/documents', {}, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title="Documents" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <section className="premium-card overflow-hidden">
                    <CardContent className="grid gap-6 p-6 xl:grid-cols-[1.2fr_0.8fr]">
                        <div className="space-y-4">
                            <Badge className="premium-gradient rounded-full px-3 py-1 text-white shadow-none">
                                Applicant and lease records
                            </Badge>
                            <div className="space-y-3">
                                <h2 className="max-w-3xl text-4xl font-semibold tracking-tight text-slate-950">
                                    Review uploaded application documents and lease files in one searchable library.
                                </h2>
                                <p className="max-w-3xl text-sm leading-7 text-slate-600">
                                    Every applicant submission and lease packet stays attached to the profile it belongs to, so
                                    the team can verify, reopen, and trace a file without hunting across screens.
                                </p>
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            {[
                                ['All files', summary.total],
                                ['Pending', summary.pending],
                                ['Verified', summary.verified],
                                ['Needs update', summary.needsUpdate],
                            ].map(([label, value]) => (
                                <div key={String(label)} className="premium-muted p-4">
                                    <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">{label}</p>
                                    <p className="mt-3 text-3xl font-semibold tracking-tight text-slate-950">{value}</p>
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </section>

                <Card className="premium-panel">
                    <CardHeader className="gap-5">
                        <div>
                            <CardTitle className="text-xl text-slate-950">Documents</CardTitle>
                            <CardDescription className="text-slate-600">
                                Filter the document store by status, then open the related application or tenant profile directly.
                            </CardDescription>
                        </div>

                        <form onSubmit={applyFilters} className="grid gap-3 lg:grid-cols-[1.4fr_0.8fr_auto_auto]">
                            <label className="grid gap-2">
                                <span className="text-sm font-medium text-slate-700">Search</span>
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                    <Input
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                        className="h-11 rounded-2xl border-slate-200 bg-white pl-9 shadow-sm"
                                        placeholder="Applicant, tenant, property, or reference"
                                    />
                                </div>
                            </label>

                            <label className="grid gap-2">
                                <span className="text-sm font-medium text-slate-700">Status</span>
                                <select
                                    value={status}
                                    onChange={(event) => setStatus(event.target.value)}
                                    className="h-11 rounded-2xl border border-slate-200 bg-white px-3 text-sm text-slate-900 shadow-sm outline-none focus:border-slate-300"
                                >
                                    <option value="">All statuses</option>
                                    {statusOptions.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <div className="flex items-end">
                                <Button type="submit" className="h-11 w-full rounded-2xl lg:w-auto">
                                    Apply
                                </Button>
                            </div>

                            <div className="flex items-end">
                                <Button type="button" variant="outline" className="h-11 w-full rounded-2xl lg:w-auto" onClick={clearFilters}>
                                    Clear
                                </Button>
                            </div>
                        </form>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="min-w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-slate-200 text-slate-500">
                                    <th className="pb-3 font-medium">Document</th>
                                    <th className="pb-3 font-medium">Person</th>
                                    <th className="pb-3 font-medium">Property / unit</th>
                                    <th className="pb-3 font-medium">Status</th>
                                    <th className="pb-3 font-medium">Updated</th>
                                    <th className="pb-3 font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {documents.length === 0 ? (
                                    <tr>
                                        <td colSpan={6} className="py-10 text-center text-slate-500">
                                            No documents matched the current filters.
                                        </td>
                                    </tr>
                                ) : (
                                    documents.map((document) => (
                                        <tr key={document.id} className="border-b border-slate-100 align-top last:border-b-0">
                                            <td className="py-4 pr-4">
                                                <div className="min-w-[220px] space-y-1">
                                                    <div className="flex items-center gap-2">
                                                        <div className="rounded-2xl bg-slate-100 p-2 text-slate-600">
                                                            <FileStack className="size-4" />
                                                        </div>
                                                        <div>
                                                            <p className="font-semibold text-slate-950">{document.title}</p>
                                                            <p className="text-slate-500">{document.typeLabel}</p>
                                                        </div>
                                                    </div>
                                                    <p className="text-xs text-slate-400">{document.reference ?? 'No reference linked'}</p>
                                                </div>
                                            </td>
                                            <td className="py-4 pr-4 text-slate-600">{document.personName ?? 'Unknown'}</td>
                                            <td className="py-4 pr-4 text-slate-600">
                                                <p className="font-medium text-slate-900">{document.propertyName ?? 'No property linked'}</p>
                                                <p>{document.unitCode ?? 'No unit linked'}</p>
                                            </td>
                                            <td className="py-4 pr-4">
                                                <Badge variant="outline" className={cn(statusClass(document.status))}>
                                                    {document.statusLabel}
                                                </Badge>
                                            </td>
                                            <td className="py-4 pr-4 text-slate-500">
                                                {document.verifiedAt ?? document.uploadedAt ?? 'Just now'}
                                            </td>
                                            <td className="py-4">
                                                <div className="flex min-w-[220px] flex-wrap gap-2">
                                                    {document.workspaceHref ? (
                                                        <Button asChild size="sm" variant="outline" className="rounded-xl">
                                                            <Link href={document.workspaceHref}>Open profile</Link>
                                                        </Button>
                                                    ) : null}
                                                    {document.fileUrl ? (
                                                        <Button asChild size="sm" variant="outline" className="rounded-xl">
                                                            <a href={document.fileUrl} target="_blank" rel="noreferrer">
                                                                File
                                                                <ExternalLink className="size-4" />
                                                            </a>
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

DocumentsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Documents',
            href: '/leasing/documents',
        },
    ],
};
