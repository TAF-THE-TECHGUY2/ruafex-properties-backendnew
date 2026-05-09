import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download, Search, SlidersHorizontal, Upload } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type RoomTypeListItem = {
    id: number;
    name: string;
    beds: number;
    baths: number;
    areaSqm: number;
    basePrice: number;
    description: string | null;
    charges: Array<{
        id: string;
        name: string;
        amount: number;
    }>;
    isActive: boolean;
    unitsCount: number;
    sortOrder: number;
    editLink: string;
};

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

function statusBadgeClass(isActive: boolean): string {
    return isActive
        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
        : 'border-slate-300 bg-slate-100 text-slate-700';
}

export default function RoomTypesIndex({
    filters,
    summary,
    roomTypes,
}: {
    filters: {
        search: string;
        status: string | null;
    };
    summary: {
        all: number;
        active: number;
        archived: number;
    };
    roomTypes: RoomTypeListItem[];
}) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status ?? '');
    const [showImport, setShowImport] = useState(false);
    const importForm = useForm({
        payload: `[
  {
    "name": "Studio",
    "beds": 1,
    "baths": 1,
    "sqft": 32,
    "basePrice": 6900,
    "description": "Compact starter layout",
    "charges": [
      { "name": "Deposit", "amount": 6900 }
    ]
  }
]`,
    });

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.get(
            '/leasing/room-types',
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
        router.get('/leasing/room-types', {}, { preserveState: true, replace: true });
    };

    const toggleStatus = (roomType: RoomTypeListItem) => {
        router.patch(
            `/leasing/room-types/${roomType.id}/status`,
            {
                is_active: !roomType.isActive,
            },
            {
                preserveScroll: true,
            },
        );
    };

    const destroy = (roomType: RoomTypeListItem) => {
        if (!window.confirm(`Delete ${roomType.name}?`)) {
            return;
        }

        router.delete(`/leasing/room-types/${roomType.id}`, {
            preserveScroll: true,
        });
    };

    const submitImport = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        importForm.post('/leasing/room-types/import', {
            preserveScroll: true,
            onSuccess: () => setShowImport(false),
        });
    };

    return (
        <>
            <Head title="Room Types" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Total templates</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">{summary.all}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Active</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">{summary.active}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Archived</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">{summary.archived}</CardTitle>
                        </CardHeader>
                    </Card>
                </section>

                <Card className="border-slate-200/80 shadow-sm">
                    <CardHeader>
                        <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                            <div>
                                <CardTitle className="text-xl text-slate-950">Room Type Catalog</CardTitle>
                                <CardDescription className="max-w-3xl text-slate-600">
                                    This replaces the old JSON-only room type admin. Keep reusable unit templates, base pricing,
                                    and extra charges here so future unit creation stays consistent.
                                </CardDescription>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <Button variant="outline" asChild>
                                    <a href="/leasing/room-types/export">
                                        <Download className="size-4" />
                                        Export JSON
                                    </a>
                                </Button>
                                <Button type="button" variant="outline" onClick={() => setShowImport((value) => !value)}>
                                    <Upload className="size-4" />
                                    {showImport ? 'Close import' : 'Import JSON'}
                                </Button>
                                <Button asChild>
                                    <Link href="/leasing/room-types/new">New room type</Link>
                                </Button>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <form onSubmit={applyFilters} className="grid gap-3 lg:grid-cols-[1.4fr_0.8fr_auto_auto]">
                            <label className="grid gap-2">
                                <span className="text-sm font-medium text-slate-700">Search</span>
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                    <Input
                                        value={search}
                                        onChange={(event) => setSearch(event.target.value)}
                                        className="pl-9"
                                        placeholder="Template name or description"
                                    />
                                </div>
                            </label>

                            <label className="grid gap-2">
                                <span className="text-sm font-medium text-slate-700">Status</span>
                                <select
                                    value={status}
                                    onChange={(event) => setStatus(event.target.value)}
                                    className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                >
                                    <option value="">All statuses</option>
                                    <option value="active">Active</option>
                                    <option value="archived">Archived</option>
                                </select>
                            </label>

                            <div className="flex items-end">
                                <Button type="submit" className="w-full lg:w-auto">
                                    <SlidersHorizontal className="size-4" />
                                    Apply filters
                                </Button>
                            </div>

                            <div className="flex items-end">
                                <Button type="button" variant="outline" className="w-full lg:w-auto" onClick={clearFilters}>
                                    Clear
                                </Button>
                            </div>
                        </form>

                        {showImport ? (
                            <Card className="border-dashed border-slate-300 shadow-none">
                                <CardHeader>
                                    <CardTitle className="text-lg text-slate-950">Import room types</CardTitle>
                                    <CardDescription className="text-slate-600">
                                        Paste the legacy JSON array here. Existing names will be updated; new names will be created.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form onSubmit={submitImport} className="space-y-4">
                                        <textarea
                                            value={importForm.data.payload}
                                            onChange={(event) => importForm.setData('payload', event.target.value)}
                                            className="min-h-56 w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                        />
                                        {importForm.errors.payload ? (
                                            <p className="text-sm text-rose-600">{importForm.errors.payload}</p>
                                        ) : null}
                                        <div className="flex items-center gap-3">
                                            <Button type="submit" disabled={importForm.processing}>
                                                Import payload
                                            </Button>
                                            <Button type="button" variant="outline" onClick={() => setShowImport(false)}>
                                                Close
                                            </Button>
                                        </div>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : null}

                        <div className="grid gap-4 xl:grid-cols-2">
                            {roomTypes.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-10 text-center text-sm text-slate-600 xl:col-span-2">
                                    No room types matched the current filters.
                                </div>
                            ) : (
                                roomTypes.map((roomType) => (
                                    <Card key={roomType.id} className="border-slate-200/80 shadow-sm">
                                        <CardHeader className="gap-3">
                                            <div className="flex flex-wrap items-start justify-between gap-3">
                                                <div>
                                                    <div className="mb-2 flex flex-wrap items-center gap-2">
                                                        <Badge variant="outline" className={cn(statusBadgeClass(roomType.isActive))}>
                                                            {roomType.isActive ? 'Active' : 'Archived'}
                                                        </Badge>
                                                        <Badge variant="outline" className="border-slate-200 bg-white text-slate-700">
                                                            {roomType.unitsCount} linked unit{roomType.unitsCount === 1 ? '' : 's'}
                                                        </Badge>
                                                    </div>
                                                    <CardTitle className="text-xl text-slate-950">{roomType.name}</CardTitle>
                                                    <CardDescription className="mt-1 text-slate-600">
                                                        {roomType.beds} bed · {roomType.baths} bath · {roomType.areaSqm} sqm · {money(roomType.basePrice)}
                                                    </CardDescription>
                                                </div>
                                                <div className="text-right text-sm text-slate-500">
                                                    Sort order {roomType.sortOrder}
                                                </div>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="space-y-4">
                                            <p className="text-sm leading-6 text-slate-600">
                                                {roomType.description || 'No description set yet.'}
                                            </p>

                                            {roomType.charges.length > 0 ? (
                                                <div className="rounded-xl bg-slate-50 p-4">
                                                    <p className="mb-2 text-sm font-medium text-slate-900">Extra charges</p>
                                                    <div className="space-y-2 text-sm text-slate-600">
                                                        {roomType.charges.map((charge) => (
                                                            <div key={charge.id} className="flex items-center justify-between gap-3">
                                                                <span>{charge.name}</span>
                                                                <span>{money(charge.amount)}</span>
                                                            </div>
                                                        ))}
                                                    </div>
                                                </div>
                                            ) : null}

                                            <div className="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-4">
                                                <Button asChild>
                                                    <Link href={roomType.editLink}>Open workspace</Link>
                                                </Button>
                                                <Button type="button" variant="outline" onClick={() => toggleStatus(roomType)}>
                                                    {roomType.isActive ? 'Archive' : 'Restore'}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    className="text-rose-700 hover:text-rose-700"
                                                    onClick={() => destroy(roomType)}
                                                >
                                                    Delete
                                                </Button>
                                            </div>
                                        </CardContent>
                                    </Card>
                                ))
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
