import { Head, Link, router, useForm } from '@inertiajs/react';
import { Building2, LoaderCircle, Trash2, Users } from 'lucide-react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Option = {
    value: string;
    label: string;
};

type UnitFormPayload = {
    id: number | null;
    propertyId: string;
    code: string;
    name: string;
    roomTypeId: string;
    bedrooms: string;
    bathrooms: string;
    areaSqm: string;
    floor: string;
    monthlyRent: string;
    depositAmount: string;
    status: string;
    availableFrom: string;
};

type Usage = {
    reservedApplication: {
        reference: string;
        fullName: string;
    } | null;
    tenancies: Array<{
        id: number;
        residentName: string;
        status: string;
        href: string;
    }>;
} | null;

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
            return 'border-emerald-200 bg-emerald-50 text-emerald-800';
        case 'reserved':
            return 'border-amber-200 bg-amber-50 text-amber-800';
        case 'occupied':
            return 'border-slate-300 bg-slate-100 text-slate-700';
        case 'maintenance':
            return 'border-rose-200 bg-rose-50 text-rose-800';
        case 'offline':
            return 'border-slate-300 bg-slate-100 text-slate-700';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function statusLabel(status: string): string {
    switch (status) {
        case 'vacant':
            return 'Available';
        case 'offline':
            return 'Inactive';
        case 'maintenance':
            return 'Maintenance';
        case 'reserved':
            return 'Reserved';
        case 'occupied':
            return 'Occupied';
        default:
            return status;
    }
}

export default function UnitForm({
    mode,
    unit,
    propertyOptions,
    roomTypeOptions,
    statusOptions,
    usage,
}: {
    mode: 'create' | 'edit';
    unit: UnitFormPayload;
    propertyOptions: Option[];
    roomTypeOptions: Option[];
    statusOptions: Option[];
    usage: Usage;
}) {
    const form = useForm({
        propertyId: unit.propertyId,
        code: unit.code,
        name: unit.name,
        roomTypeId: unit.roomTypeId,
        bedrooms: unit.bedrooms,
        bathrooms: unit.bathrooms,
        areaSqm: unit.areaSqm,
        floor: unit.floor,
        monthlyRent: unit.monthlyRent,
        depositAmount: unit.depositAmount,
        status: unit.status,
        availableFrom: unit.availableFrom,
    });
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        form.transform((data) => ({
            property_id: Number(data.propertyId),
            code: data.code,
            name: data.name || null,
            room_type_id: data.roomTypeId ? Number(data.roomTypeId) : null,
            bedrooms: Number(data.bedrooms || 0),
            bathrooms: Number(data.bathrooms || 0),
            area_sqm: data.areaSqm ? Number(data.areaSqm) : null,
            floor: data.floor || null,
            monthly_rent: Number(data.monthlyRent || 0),
            deposit_amount: data.depositAmount ? Number(data.depositAmount) : 0,
            status: data.status,
            available_from: data.availableFrom || null,
        }));

        if (mode === 'create') {
            form.post('/leasing/units', { preserveScroll: true });

            return;
        }

        form.patch(`/leasing/units/${unit.id}`, { preserveScroll: true });
    };

    const deleteUnit = () => {
        if (!unit.id) {
            return;
        }

        if (!window.confirm(`Delete unit ${unit.code}? This is only safe when it has no leasing history.`)) {
            return;
        }

        router.delete(`/leasing/units/${unit.id}`, {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title={mode === 'create' ? 'New Unit' : `${unit.code} - Unit`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <div className="space-y-3">
                        <Link href="/leasing/units" className="text-sm font-medium text-slate-500 transition-colors hover:text-slate-700">
                            Back to units
                        </Link>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-3xl font-semibold tracking-tight text-slate-950">
                                {mode === 'create' ? 'New Unit' : unit.code}
                            </h1>
                            <Badge variant="outline" className={statusClass(form.data.status)}>
                                {statusLabel(form.data.status)}
                            </Badge>
                        </div>
                        <p className="max-w-3xl text-sm leading-6 text-slate-600">
                            Create and maintain room inventory that stays connected to properties, applications, leases, and active tenants.
                        </p>
                    </div>

                    <Card className="w-full border-slate-200/80 shadow-sm xl:max-w-md">
                        <CardHeader>
                            <CardTitle className="text-lg text-slate-950">Snapshot</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3 text-sm text-slate-600">
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Monthly rent</span>
                                <span className="font-medium text-slate-900">{money(Number(form.data.monthlyRent || 0))}</span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Deposit</span>
                                <span className="font-medium text-slate-900">{money(Number(form.data.depositAmount || 0))}</span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Layout</span>
                                <span className="font-medium text-slate-900">
                                    {form.data.bedrooms || 0} bed · {form.data.bathrooms || 0} bath
                                </span>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <form onSubmit={submit} className="grid gap-6 xl:grid-cols-[1.15fr_0.85fr]">
                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">Unit details</CardTitle>
                                <CardDescription className="text-slate-600">
                                    Link the unit to a property and capture the physical and financial details that drive the rental workflow.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2 md:col-span-2">
                                    <Label htmlFor="property-id">Property</Label>
                                    <select
                                        id="property-id"
                                        value={form.data.propertyId}
                                        onChange={(event) => form.setData('propertyId', event.target.value)}
                                        className="flex h-10 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs outline-none transition focus-visible:border-slate-400"
                                    >
                                        <option value="">Select property</option>
                                        {propertyOptions.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.property_id ? <p className="text-sm text-rose-600">{errors.property_id}</p> : null}
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="code">Unit number</Label>
                                    <Input id="code" value={form.data.code} onChange={(event) => form.setData('code', event.target.value)} />
                                    {errors.code ? <p className="text-sm text-rose-600">{errors.code}</p> : null}
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="name">Display name</Label>
                                    <Input id="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} placeholder="Optional human-friendly label" />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="room-type-id">Room type</Label>
                                    <select
                                        id="room-type-id"
                                        value={form.data.roomTypeId}
                                        onChange={(event) => form.setData('roomTypeId', event.target.value)}
                                        className="flex h-10 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs outline-none transition focus-visible:border-slate-400"
                                    >
                                        <option value="">No template</option>
                                        {roomTypeOptions.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="status">Availability status</Label>
                                    <select
                                        id="status"
                                        value={form.data.status}
                                        onChange={(event) => form.setData('status', event.target.value)}
                                        className="flex h-10 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs outline-none transition focus-visible:border-slate-400"
                                    >
                                        {statusOptions.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                    <p className="text-xs text-slate-500">Reserved and occupied are usually driven by application approval and move-in completion.</p>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="bedrooms">Bedrooms</Label>
                                    <Input id="bedrooms" type="number" value={form.data.bedrooms} onChange={(event) => form.setData('bedrooms', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="bathrooms">Bathrooms</Label>
                                    <Input id="bathrooms" type="number" value={form.data.bathrooms} onChange={(event) => form.setData('bathrooms', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="area-sqm">Area (sqm)</Label>
                                    <Input id="area-sqm" type="number" value={form.data.areaSqm} onChange={(event) => form.setData('areaSqm', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="floor">Floor</Label>
                                    <Input id="floor" value={form.data.floor} onChange={(event) => form.setData('floor', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="monthly-rent">Rent amount</Label>
                                    <Input id="monthly-rent" type="number" value={form.data.monthlyRent} onChange={(event) => form.setData('monthlyRent', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="deposit-amount">Deposit amount</Label>
                                    <Input id="deposit-amount" type="number" value={form.data.depositAmount} onChange={(event) => form.setData('depositAmount', event.target.value)} />
                                </div>

                                <div className="grid gap-2 md:col-span-2">
                                    <Label htmlFor="available-from">Available from</Label>
                                    <Input id="available-from" type="date" value={form.data.availableFrom} onChange={(event) => form.setData('availableFrom', event.target.value)} />
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Building2 className="size-4" />}
                                {mode === 'create' ? 'Create unit' : 'Save unit'}
                            </Button>
                            <Button type="button" variant="outline" asChild>
                                <Link href="/leasing/units">Back to board</Link>
                            </Button>
                            {mode === 'edit' ? (
                                <Button type="button" variant="outline" onClick={deleteUnit}>
                                    <Trash2 className="size-4" />
                                    Delete unit
                                </Button>
                            ) : null}
                        </div>
                    </div>

                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-lg text-slate-950">Workflow usage</CardTitle>
                                <CardDescription className="text-slate-600">
                                    Anything attached to this unit in the leasing flow should remain visible from here.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {!usage ? (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">
                                        Save the unit first to see linked applications or tenants.
                                    </div>
                                ) : (
                                    <>
                                        {usage.reservedApplication ? (
                                            <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-900">
                                                <p className="font-medium">Reserved application</p>
                                                <p className="mt-1">
                                                    {usage.reservedApplication.reference} · {usage.reservedApplication.fullName}
                                                </p>
                                            </div>
                                        ) : null}

                                        {usage.tenancies.length === 0 ? (
                                            <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">
                                                No linked tenancies yet.
                                            </div>
                                        ) : (
                                            usage.tenancies.map((tenancy) => (
                                                <Link key={tenancy.id} href={tenancy.href} className="block rounded-xl border border-slate-200 px-4 py-4 transition-colors hover:border-slate-300 hover:bg-slate-50">
                                                    <div className="flex items-start justify-between gap-3">
                                                        <div>
                                                            <p className="font-medium text-slate-950">{tenancy.residentName}</p>
                                                            <p className="mt-1 text-sm text-slate-500">{statusLabel(tenancy.status)}</p>
                                                        </div>
                                                        <Users className="size-4 text-slate-500" />
                                                    </div>
                                                </Link>
                                            ))
                                        )}
                                    </>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </form>
            </div>
        </>
    );
}

UnitForm.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Units Board',
            href: '/leasing/units',
        },
    ],
};
