import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus, X } from 'lucide-react';
import { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Charge = {
    id: string;
    name: string;
    amount: number;
};

type RoomTypeFormPayload = {
    id?: number;
    name: string;
    beds: string;
    baths: string;
    areaSqm: string;
    basePrice: string;
    description: string;
    charges: Charge[];
    isActive: boolean;
    sortOrder: string;
};

type Usage = {
    unitsCount: number;
    units: Array<{
        id: number;
        code: string;
        name: string;
        status: string;
        propertyName: string | null;
    }>;
} | null;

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

export default function RoomTypeForm({
    mode,
    roomType,
    usage,
}: {
    mode: 'create' | 'edit';
    roomType: RoomTypeFormPayload;
    usage: Usage;
}) {
    const form = useForm({
        name: roomType.name,
        beds: roomType.beds,
        baths: roomType.baths,
        areaSqm: roomType.areaSqm,
        basePrice: roomType.basePrice,
        description: roomType.description,
        charges: roomType.charges,
        isActive: roomType.isActive,
        sortOrder: roomType.sortOrder,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        form.transform((data) => ({
            name: data.name,
            beds: Number(data.beds || 0),
            baths: Number(data.baths || 0),
            area_sqm: Number(data.areaSqm || 0),
            base_price: Number(data.basePrice || 0),
            description: data.description || null,
            charges: data.charges,
            is_active: data.isActive,
            sort_order: Number(data.sortOrder || 0),
        }));

        if (mode === 'create') {
            form.post('/leasing/room-types', { preserveScroll: true });
            return;
        }

        form.patch(`/leasing/room-types/${roomType.id}`, { preserveScroll: true });
    };

    const addCharge = () => {
        form.setData('charges', [
            ...form.data.charges,
            {
                id: `chg_${Math.random().toString(36).slice(2, 10)}`,
                name: '',
                amount: 0,
            },
        ]);
    };

    const updateCharge = (id: string, patch: Partial<Charge>) => {
        form.setData(
            'charges',
            form.data.charges.map((charge) => (charge.id === id ? { ...charge, ...patch } : charge)),
        );
    };

    const removeCharge = (id: string) => {
        form.setData(
            'charges',
            form.data.charges.filter((charge) => charge.id !== id),
        );
    };

    return (
        <>
            <Head title={mode === 'create' ? 'New Room Type' : `${roomType.name} - Room Type`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <div className="space-y-3">
                        <Link href="/leasing/room-types" className="text-sm font-medium text-slate-500 transition-colors hover:text-slate-700">
                            Back to room types
                        </Link>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-3xl font-semibold tracking-tight text-slate-950">
                                {mode === 'create' ? 'New Room Type' : roomType.name}
                            </h1>
                            <Badge variant="outline" className={statusBadgeClass(form.data.isActive)}>
                                {form.data.isActive ? 'Active' : 'Archived'}
                            </Badge>
                        </div>
                        <p className="max-w-3xl text-sm leading-6 text-slate-600">
                            Use this workspace to define reusable layouts and pricing scaffolding before new units are added.
                        </p>
                    </div>

                    <Card className="w-full border-slate-200/80 shadow-sm xl:max-w-md">
                        <CardHeader>
                            <CardTitle className="text-lg text-slate-950">Snapshot</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3 text-sm text-slate-600">
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Base price</span>
                                <span className="font-medium text-slate-900">{money(Number(form.data.basePrice || 0))}</span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Layout</span>
                                <span className="font-medium text-slate-900">
                                    {form.data.beds || 0} bed · {form.data.baths || 0} bath
                                </span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Area</span>
                                <span className="font-medium text-slate-900">{form.data.areaSqm || 0} sqm</span>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <form onSubmit={submit} className="grid gap-6 xl:grid-cols-[1.15fr_0.85fr]">
                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">Template details</CardTitle>
                                <CardDescription className="text-slate-600">
                                    Keep the basic geometry and pricing assumptions here so staff do not recreate them manually.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2 md:col-span-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input id="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                                    {form.errors.name ? <p className="text-sm text-rose-600">{form.errors.name}</p> : null}
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="beds">Beds</Label>
                                    <Input id="beds" type="number" value={form.data.beds} onChange={(event) => form.setData('beds', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="baths">Baths</Label>
                                    <Input id="baths" type="number" value={form.data.baths} onChange={(event) => form.setData('baths', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="area-sqm">Area (sqm)</Label>
                                    <Input id="area-sqm" type="number" value={form.data.areaSqm} onChange={(event) => form.setData('areaSqm', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="base-price">Base price</Label>
                                    <Input id="base-price" type="number" value={form.data.basePrice} onChange={(event) => form.setData('basePrice', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="sort-order">Sort order</Label>
                                    <Input id="sort-order" type="number" value={form.data.sortOrder} onChange={(event) => form.setData('sortOrder', event.target.value)} />
                                </div>

                                <label className="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 md:col-span-2">
                                    <input
                                        type="checkbox"
                                        checked={form.data.isActive}
                                        onChange={(event) => form.setData('isActive', event.target.checked)}
                                        className="size-4 rounded border-slate-300"
                                    />
                                    <div>
                                        <p className="font-medium text-slate-900">Active template</p>
                                        <p className="text-sm text-slate-600">Archived room types stay visible historically but are treated as retired.</p>
                                    </div>
                                </label>

                                <div className="grid gap-2 md:col-span-2">
                                    <Label htmlFor="description">Description</Label>
                                    <textarea
                                        id="description"
                                        value={form.data.description}
                                        onChange={(event) => form.setData('description', event.target.value)}
                                        className="min-h-32 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                        placeholder="What makes this layout useful or where should staff use it?"
                                    />
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <div className="flex items-center justify-between gap-3">
                                    <div>
                                        <CardTitle className="text-xl text-slate-950">Charges</CardTitle>
                                        <CardDescription className="text-slate-600">
                                            Extra charges travel with the template so staff do not miss deposits or recurring fees.
                                        </CardDescription>
                                    </div>
                                    <Button type="button" variant="outline" onClick={addCharge}>
                                        <Plus className="size-4" />
                                        Add charge
                                    </Button>
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {form.data.charges.length === 0 ? (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">
                                        No charges added yet.
                                    </div>
                                ) : (
                                    form.data.charges.map((charge) => (
                                        <div key={charge.id} className="grid gap-3 rounded-xl border border-slate-200 p-4 md:grid-cols-[1fr_180px_auto]">
                                            <Input
                                                value={charge.name}
                                                onChange={(event) => updateCharge(charge.id, { name: event.target.value })}
                                                placeholder="Charge name"
                                            />
                                            <Input
                                                type="number"
                                                value={charge.amount}
                                                onChange={(event) => updateCharge(charge.id, { amount: Number(event.target.value || 0) })}
                                                placeholder="Amount"
                                            />
                                            <Button type="button" variant="outline" onClick={() => removeCharge(charge.id)}>
                                                <X className="size-4" />
                                                Remove
                                            </Button>
                                        </div>
                                    ))
                                )}
                                {form.errors.charges ? <p className="text-sm text-rose-600">{form.errors.charges}</p> : null}
                            </CardContent>
                        </Card>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : null}
                                Save room type
                            </Button>
                            <Button type="button" variant="outline" asChild>
                                <Link href="/leasing/room-types">Back to list</Link>
                            </Button>
                        </div>
                    </div>

                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-lg text-slate-950">Usage</CardTitle>
                                <CardDescription className="text-slate-600">
                                    When units start using this template, they will show up here.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {!usage || usage.unitsCount === 0 ? (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">
                                        No units are linked to this room type yet.
                                    </div>
                                ) : (
                                    usage.units.map((unit) => (
                                        <div key={unit.id} className="rounded-xl border border-slate-200 px-4 py-4">
                                            <div className="flex items-start justify-between gap-3">
                                                <div>
                                                    <p className="font-medium text-slate-950">{unit.name}</p>
                                                    <p className="text-sm text-slate-500">{unit.propertyName ?? 'Unknown property'}</p>
                                                </div>
                                                <Badge variant="outline">{unit.status}</Badge>
                                            </div>
                                            <p className="mt-2 text-sm text-slate-600">{unit.code}</p>
                                        </div>
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </form>
            </div>
        </>
    );
}
