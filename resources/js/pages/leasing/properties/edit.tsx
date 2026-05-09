import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    CircleCheckBig,
    ExternalLink,
    Eye,
    Globe,
    ImagePlus,
    LoaderCircle,
    PauseCircle,
    Rocket,
    Save,
    Upload,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ChangeEvent, FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type Option = {
    value: string;
    label: string;
};

type PropertyFormShape = {
    id: number | null;
    name: string;
    slug: string;
    propertyType: string;
    listingType: string;
    marketingStatus: string;
    isFeatured: boolean;
    addressLine1: string;
    addressLine2: string;
    suburb: string;
    city: string;
    province: string;
    postalCode: string;
    country: string;
    description: string;
    headline: string;
    cardImage: string;
    heroImage: string;
    galleryImages: string[];
    amenities: string[];
    yearBuilt: string;
    parkingBays: string;
    agentName: string;
    agentEmail: string;
    agentPhone: string;
    agentWhatsapp: string;
    publishedAt: string;
    imagePreview: string | null;
    heroPreview: string | null;
};

type UnitSummary = {
    total: number;
    vacant: number;
    reserved: number;
    occupied: number;
};

type UnitRow = {
    id: number;
    code: string;
    name: string;
    status: string;
    beds: number;
    baths: number;
    areaSqm: number;
    rent: number;
    availableFrom: string | null;
};

type Workflow = {
    statusLabel: string;
    readinessScore: number;
    completionSummary: string;
    canPublish: boolean;
    blockers: string[];
    nextAction: string;
    previewUrl: string | null;
    publicUrl: string | null;
    isLive: boolean;
    checklist: Array<{
        label: string;
        completed: boolean;
        help: string;
    }>;
};

type PublicPreview = {
    name: string;
    headline: string | null;
    address: string;
    heroImage: string | null;
    image: string | null;
    agentName: string | null;
    unitsAvailable: number;
    amenities: string[];
    price: number;
    beds: number;
    baths: number;
    category: string;
};

type UploadResponse = {
    path: string;
    url: string;
};

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

function assetUrl(value: string | null): string | null {
    if (!value) {
        return null;
    }

    if (value.startsWith('http://') || value.startsWith('https://') || value.startsWith('data:')) {
        return value;
    }

    const encoded = value
        .split('/')
        .filter(Boolean)
        .map((segment) => encodeURIComponent(segment))
        .join('/');

    return `${window.location.origin}/api/uploads/${encoded}`;
}

function statusBadgeClass(status: string): string {
    switch (status) {
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800';
        case 'paused':
            return 'border-amber-200 bg-amber-50 text-amber-800';
        case 'archived':
            return 'border-slate-300 bg-slate-100 text-slate-700';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function readinessTone(score: number): string {
    if (score >= 100) {
        return 'bg-emerald-500';
    }

    if (score >= 67) {
        return 'bg-amber-500';
    }

    return 'bg-rose-500';
}

export default function EditProperty({
    mode,
    property,
    statusOptions,
    listingTypeOptions,
    unitSummary,
    workflow,
    publicPreview,
    units,
}: {
    mode: 'create' | 'edit';
    property: PropertyFormShape;
    statusOptions: Option[];
    listingTypeOptions: Option[];
    unitSummary: UnitSummary;
    workflow: Workflow;
    publicPreview: PublicPreview;
    units: UnitRow[];
}) {
    const form = useForm({
        name: property.name,
        slug: property.slug,
        propertyType: property.propertyType,
        listingType: property.listingType,
        marketingStatus: property.marketingStatus,
        isFeatured: property.isFeatured,
        addressLine1: property.addressLine1,
        addressLine2: property.addressLine2,
        suburb: property.suburb,
        city: property.city,
        province: property.province,
        postalCode: property.postalCode,
        country: property.country,
        description: property.description,
        headline: property.headline,
        cardImage: property.cardImage,
        heroImage: property.heroImage,
        galleryImages: property.galleryImages,
        amenities: property.amenities,
        yearBuilt: property.yearBuilt,
        parkingBays: property.parkingBays,
        agentName: property.agentName,
        agentEmail: property.agentEmail,
        agentPhone: property.agentPhone,
        agentWhatsapp: property.agentWhatsapp,
        publishedAt: property.publishedAt,
    });

    const [uploadingKey, setUploadingKey] = useState<string | null>(null);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const [workflowAction, setWorkflowAction] = useState<string | null>(null);
    const errors = form.errors as Record<string, string | undefined>;

    const previewImage = useMemo(
        () => assetUrl(form.data.cardImage || form.data.heroImage) ?? property.imagePreview,
        [form.data.cardImage, form.data.heroImage, property.imagePreview],
    );
    const previewHero = useMemo(
        () => assetUrl(form.data.heroImage || form.data.cardImage) ?? property.heroPreview,
        [form.data.cardImage, form.data.heroImage, property.heroPreview],
    );

    const setListField = (field: 'galleryImages' | 'amenities', value: string) => {
        form.setData(
            field,
            value
                .split('\n')
                .map((item) => item.trim())
                .filter(Boolean),
        );
    };

    const uploadAsset = async (
        event: ChangeEvent<HTMLInputElement>,
        field: 'cardImage' | 'heroImage' | 'galleryImages',
    ) => {
        const fileList = event.target.files;

        if (!fileList || fileList.length === 0) {
            return;
        }

        setUploadError(null);
        setUploadingKey(field);

        try {
            const uploadedPaths: string[] = [];

            for (const file of Array.from(fileList)) {
                const body = new FormData();
                body.append('file', file);
                body.append('folder', `properties/${form.data.slug || 'draft'}`);

                const response = await fetch('/api/uploads', {
                    method: 'POST',
                    body,
                    credentials: 'include',
                });

                if (!response.ok) {
                    throw new Error((await response.text()) || 'Upload failed.');
                }

                const payload = (await response.json()) as Partial<UploadResponse>;

                if (typeof payload.path !== 'string' || payload.path.trim() === '') {
                    throw new Error('Upload completed without a file path.');
                }

                uploadedPaths.push(payload.path);
            }

            if (field === 'galleryImages') {
                form.setData('galleryImages', [...form.data.galleryImages, ...uploadedPaths]);
            } else {
                form.setData(field, uploadedPaths[0] ?? '');
            }
        } catch (error) {
            setUploadError(error instanceof Error ? error.message : 'Upload failed.');
        } finally {
            setUploadingKey(null);
            event.target.value = '';
        }
    };

    const removeGalleryItem = (value: string) => {
        form.setData(
            'galleryImages',
            form.data.galleryImages.filter((item) => item !== value),
        );
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        form.transform((data) => ({
            name: data.name,
            slug: data.slug,
            property_type: data.propertyType,
            listing_type: data.listingType,
            marketing_status: data.marketingStatus,
            is_featured: data.isFeatured,
            address_line_1: data.addressLine1,
            address_line_2: data.addressLine2 || null,
            suburb: data.suburb || null,
            city: data.city,
            province: data.province || null,
            postal_code: data.postalCode || null,
            country: data.country,
            description: data.description || null,
            headline: data.headline || null,
            card_image: data.cardImage || null,
            hero_image: data.heroImage || null,
            gallery_images: data.galleryImages,
            amenities: data.amenities,
            year_built: data.yearBuilt ? Number(data.yearBuilt) : null,
            parking_bays: data.parkingBays ? Number(data.parkingBays) : null,
            agent_name: data.agentName || null,
            agent_email: data.agentEmail || null,
            agent_phone: data.agentPhone || null,
            agent_whatsapp: data.agentWhatsapp || null,
            published_at: data.publishedAt || null,
        }));

        if (mode === 'create') {
            form.post('/leasing/properties', { preserveScroll: true });

            return;
        }

        form.patch(`/leasing/properties/${property.id}`, { preserveScroll: true });
    };

    const runWorkflowAction = (path: string, action: string) => {
        setWorkflowAction(action);

        router.patch(
            path,
            {},
            {
                preserveScroll: true,
                onFinish: () => setWorkflowAction(null),
            },
        );
    };

    return (
        <>
            <Head title={mode === 'create' ? 'New Property' : `${property.name} - Property Workspace`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <Card className="overflow-hidden border-slate-200/80 bg-[radial-gradient(circle_at_top_left,_rgba(251,146,60,0.20),_transparent_36%),linear-gradient(135deg,_#ffffff,_#fff7ed_45%,_#f8fafc)] shadow-sm">
                    <CardContent className="grid gap-6 p-6 xl:grid-cols-[1.2fr_0.8fr] xl:items-end">
                        <div className="space-y-4">
                            <Link href="/leasing/properties" className="text-sm font-medium text-slate-500 transition-colors hover:text-slate-700">
                                Back to properties
                            </Link>
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="text-4xl font-semibold tracking-tight text-slate-950">
                                    {mode === 'create' ? 'New Property' : property.name}
                                </h1>
                                <Badge variant="outline" className={cn(statusBadgeClass(form.data.marketingStatus))}>
                                    {workflow.statusLabel}
                                </Badge>
                                <Badge variant="outline" className="border-slate-200 bg-white text-slate-700">
                                    {listingTypeOptions.find((option) => option.value === form.data.listingType)?.label ?? 'Rent'}
                                </Badge>
                                {form.data.isFeatured ? (
                                    <Badge variant="outline" className="border-orange-200 bg-orange-50 text-orange-800">
                                        Featured
                                    </Badge>
                                ) : null}
                            </div>
                            <p className="max-w-3xl text-sm leading-6 text-slate-600">
                                Shape the public listing story, attach imagery and amenities, and control whether this property is ready for the public website.
                            </p>
                        </div>

                        <div className="rounded-3xl border border-white/70 bg-white/85 p-5 backdrop-blur">
                            <div className="flex items-end justify-between gap-3">
                                <div>
                                    <p className="text-sm font-medium text-slate-600">Publish readiness</p>
                                    <p className="mt-2 text-4xl font-semibold tracking-tight text-slate-950">
                                        {workflow.readinessScore}%
                                    </p>
                                </div>
                                <p className="max-w-[180px] text-right text-sm text-slate-600">
                                    {workflow.completionSummary}
                                </p>
                            </div>
                            <div className="mt-4 h-2 overflow-hidden rounded-full bg-slate-200">
                                <div
                                    className={cn('h-full rounded-full transition-all', readinessTone(workflow.readinessScore))}
                                    style={{ width: `${workflow.readinessScore}%` }}
                                />
                            </div>
                            <p className="mt-4 text-sm leading-6 text-slate-600">
                                {workflow.nextAction}
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <form onSubmit={submit} className="grid gap-6 xl:grid-cols-[1.15fr_0.85fr]">
                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">1. Listing identity</CardTitle>
                                <CardDescription className="text-slate-600">
                                    These are the essentials that make the listing understandable on the public website and easy to manage internally.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Property name</Label>
                                    <Input id="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                                    {errors.name ? <p className="text-sm text-rose-600">{errors.name}</p> : null}
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="slug">Slug</Label>
                                    <Input id="slug" value={form.data.slug} onChange={(event) => form.setData('slug', event.target.value)} />
                                    <p className="text-xs text-slate-500">Used by the public property URL and public API lookup.</p>
                                    {errors.slug ? <p className="text-sm text-rose-600">{errors.slug}</p> : null}
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="property-type">Property type</Label>
                                    <Input
                                        id="property-type"
                                        value={form.data.propertyType}
                                        onChange={(event) => form.setData('propertyType', event.target.value)}
                                        placeholder="apartment, office, warehouse"
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="listing-type">Listing type</Label>
                                    <select
                                        id="listing-type"
                                        value={form.data.listingType}
                                        onChange={(event) => form.setData('listingType', event.target.value)}
                                        className="flex h-10 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs outline-none transition placeholder:text-slate-400 focus-visible:border-slate-400"
                                    >
                                        {listingTypeOptions.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="marketing-status">Status</Label>
                                    <select
                                        id="marketing-status"
                                        value={form.data.marketingStatus}
                                        onChange={(event) => form.setData('marketingStatus', event.target.value)}
                                        className="flex h-10 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs outline-none transition placeholder:text-slate-400 focus-visible:border-slate-400"
                                    >
                                        {statusOptions.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <label className="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 md:col-span-2">
                                    <input
                                        type="checkbox"
                                        checked={form.data.isFeatured}
                                        onChange={(event) => form.setData('isFeatured', event.target.checked)}
                                        className="size-4 rounded border-slate-300"
                                    />
                                    <div>
                                        <p className="font-medium text-slate-900">Feature this property</p>
                                        <p className="text-sm text-slate-600">Featured properties can be highlighted on the website and internal landing pages.</p>
                                    </div>
                                </label>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">2. Public story</CardTitle>
                                <CardDescription className="text-slate-600">
                                    Write the public message staff want renters to see first. Keep it clear, specific, and short enough to scan.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="headline">Headline</Label>
                                    <Input
                                        id="headline"
                                        value={form.data.headline}
                                        onChange={(event) => form.setData('headline', event.target.value)}
                                        placeholder="Short positioning line for listing cards and page headers"
                                    />
                                    {errors.headline ? <p className="text-sm text-rose-600">{errors.headline}</p> : null}
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="description">Description</Label>
                                    <textarea
                                        id="description"
                                        value={form.data.description}
                                        onChange={(event) => form.setData('description', event.target.value)}
                                        className="min-h-44 rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs outline-none transition placeholder:text-slate-400 focus-visible:border-slate-400"
                                        placeholder="Describe what makes this property appealing, who it suits, and why it stands out."
                                    />
                                    {errors.description ? <p className="text-sm text-rose-600">{errors.description}</p> : null}
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">3. Media</CardTitle>
                                <CardDescription className="text-slate-600">
                                    The listing card and hero image shape the first impression. Gallery images deepen the story once someone opens the property.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-6">
                                {uploadError ? <p className="text-sm text-rose-600">{uploadError}</p> : null}

                                <div className="grid gap-4 md:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="card-image">Card image</Label>
                                        <div className="flex gap-2">
                                            <Input
                                                id="card-image"
                                                value={form.data.cardImage}
                                                onChange={(event) => form.setData('cardImage', event.target.value)}
                                                placeholder="Relative upload path or hosted image URL"
                                            />
                                            <label className="inline-flex cursor-pointer items-center rounded-md border border-slate-300 px-3 text-sm font-medium text-slate-700">
                                                <Upload className="mr-2 size-4" />
                                                Upload
                                                <input type="file" accept="image/*" className="hidden" onChange={(event) => uploadAsset(event, 'cardImage')} />
                                            </label>
                                        </div>
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="hero-image">Hero image</Label>
                                        <div className="flex gap-2">
                                            <Input
                                                id="hero-image"
                                                value={form.data.heroImage}
                                                onChange={(event) => form.setData('heroImage', event.target.value)}
                                                placeholder="Relative upload path or hosted image URL"
                                            />
                                            <label className="inline-flex cursor-pointer items-center rounded-md border border-slate-300 px-3 text-sm font-medium text-slate-700">
                                                <Upload className="mr-2 size-4" />
                                                Upload
                                                <input type="file" accept="image/*" className="hidden" onChange={(event) => uploadAsset(event, 'heroImage')} />
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <div className="grid gap-3">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <Label htmlFor="gallery-images">Gallery images</Label>
                                        <label className="inline-flex cursor-pointer items-center rounded-md border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700">
                                            <ImagePlus className="mr-2 size-4" />
                                            Add gallery uploads
                                            <input type="file" accept="image/*" multiple className="hidden" onChange={(event) => uploadAsset(event, 'galleryImages')} />
                                        </label>
                                    </div>
                                    <textarea
                                        id="gallery-images"
                                        value={form.data.galleryImages.join('\n')}
                                        onChange={(event) => setListField('galleryImages', event.target.value)}
                                        className="min-h-32 rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs outline-none transition placeholder:text-slate-400 focus-visible:border-slate-400"
                                        placeholder="One uploaded path or image URL per line"
                                    />

                                    {form.data.galleryImages.length > 0 ? (
                                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                            {form.data.galleryImages.map((item) => (
                                                <div key={item} className="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                                    <img
                                                        src={assetUrl(item) ?? ''}
                                                        alt="Gallery preview"
                                                        className="h-28 w-full object-cover"
                                                    />
                                                    <div className="flex items-center justify-between gap-2 px-3 py-2">
                                                        <span className="truncate text-xs text-slate-500">{item}</span>
                                                        <button
                                                            type="button"
                                                            className="rounded-md p-1 text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900"
                                                            onClick={() => removeGalleryItem(item)}
                                                        >
                                                            <X className="size-4" />
                                                        </button>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    ) : null}
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">4. Location and leasing handoff</CardTitle>
                                <CardDescription className="text-slate-600">
                                    This section should make it obvious where the property is and who handles the next step once a renter is interested.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2 md:col-span-2">
                                    <Label htmlFor="address-line-1">Address line 1</Label>
                                    <Input id="address-line-1" value={form.data.addressLine1} onChange={(event) => form.setData('addressLine1', event.target.value)} />
                                </div>

                                <div className="grid gap-2 md:col-span-2">
                                    <Label htmlFor="address-line-2">Address line 2</Label>
                                    <Input id="address-line-2" value={form.data.addressLine2} onChange={(event) => form.setData('addressLine2', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="suburb">Suburb</Label>
                                    <Input id="suburb" value={form.data.suburb} onChange={(event) => form.setData('suburb', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="city">City</Label>
                                    <Input id="city" value={form.data.city} onChange={(event) => form.setData('city', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="province">Province</Label>
                                    <Input id="province" value={form.data.province} onChange={(event) => form.setData('province', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="postal-code">Postal code</Label>
                                    <Input id="postal-code" value={form.data.postalCode} onChange={(event) => form.setData('postalCode', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="country">Country</Label>
                                    <Input id="country" value={form.data.country} onChange={(event) => form.setData('country', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="published-at">Published date</Label>
                                    <Input id="published-at" type="date" value={form.data.publishedAt} onChange={(event) => form.setData('publishedAt', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="agent-name">Agent name</Label>
                                    <Input id="agent-name" value={form.data.agentName} onChange={(event) => form.setData('agentName', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="agent-email">Agent email</Label>
                                    <Input id="agent-email" value={form.data.agentEmail} onChange={(event) => form.setData('agentEmail', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="agent-phone">Agent phone</Label>
                                    <Input id="agent-phone" value={form.data.agentPhone} onChange={(event) => form.setData('agentPhone', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="agent-whatsapp">Agent WhatsApp</Label>
                                    <Input id="agent-whatsapp" value={form.data.agentWhatsapp} onChange={(event) => form.setData('agentWhatsapp', event.target.value)} />
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">5. Practical details</CardTitle>
                                <CardDescription className="text-slate-600">
                                    These details help the public page feel complete and give staff more confidence before they publish.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="year-built">Year built</Label>
                                    <Input id="year-built" type="number" value={form.data.yearBuilt} onChange={(event) => form.setData('yearBuilt', event.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="parking-bays">Parking bays</Label>
                                    <Input id="parking-bays" type="number" value={form.data.parkingBays} onChange={(event) => form.setData('parkingBays', event.target.value)} />
                                </div>

                                <div className="grid gap-2 md:col-span-2">
                                    <Label htmlFor="amenities">Amenities</Label>
                                    <textarea
                                        id="amenities"
                                        value={form.data.amenities.join('\n')}
                                        onChange={(event) => setListField('amenities', event.target.value)}
                                        className="min-h-32 rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs outline-none transition placeholder:text-slate-400 focus-visible:border-slate-400"
                                        placeholder="One amenity per line"
                                    />
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" disabled={form.processing || uploadingKey !== null} className="bg-slate-950 text-white hover:bg-slate-800">
                                {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                                {mode === 'create' ? 'Create property' : 'Save changes'}
                            </Button>
                            {workflow.previewUrl ? (
                                <Button type="button" variant="outline" asChild>
                                    <Link href={workflow.previewUrl}>
                                        <Eye className="size-4" />
                                        Open full preview
                                    </Link>
                                </Button>
                            ) : (
                                <Button type="button" variant="outline" disabled>
                                    <Eye className="size-4" />
                                    Save to unlock preview
                                </Button>
                            )}
                            {uploadingKey ? <span className="text-sm text-slate-500">Uploading {uploadingKey}...</span> : null}
                        </div>
                    </div>

                    <div className="space-y-6 xl:sticky xl:top-6 xl:self-start">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">Publishing workflow</CardTitle>
                                <CardDescription className="text-slate-600">
                                    These controls make it explicit when the listing is just being drafted, ready for review, or actually live.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-4">
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="text-sm font-medium text-slate-600">Current state</span>
                                        <Badge variant="outline" className={cn(statusBadgeClass(form.data.marketingStatus))}>
                                            {workflow.statusLabel}
                                        </Badge>
                                    </div>
                                    <p className="mt-3 text-sm leading-6 text-slate-600">
                                        {workflow.nextAction}
                                    </p>
                                </div>

                                <div className="space-y-3">
                                    {workflow.checklist.map((item) => (
                                        <div key={item.label} className="rounded-xl border border-slate-200 bg-white px-4 py-4">
                                            <div className="flex items-start gap-3">
                                                <div className={cn(
                                                    'mt-0.5 rounded-full p-1',
                                                    item.completed ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700',
                                                )}>
                                                    <CircleCheckBig className="size-4" />
                                                </div>
                                                <div>
                                                    <p className="font-medium text-slate-950">
                                                        {item.label}
                                                    </p>
                                                    <p className="mt-1 text-sm leading-6 text-slate-600">
                                                        {item.help}
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                {workflow.blockers.length > 0 ? (
                                    <div className="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-4 text-sm text-rose-900">
                                        <p className="font-medium">Publishing blockers</p>
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            {workflow.blockers.map((blocker) => (
                                                <span key={blocker} className="rounded-full border border-rose-200 bg-white px-3 py-1 text-xs font-medium text-rose-800">
                                                    {blocker}
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                ) : null}

                                {property.id ? (
                                    <div className="grid gap-3">
                                        <Button type="button" variant="outline" onClick={() => runWorkflowAction(`/leasing/properties/${property.id}/move-to-draft`, 'draft')} disabled={workflowAction !== null}>
                                            {workflowAction === 'draft' ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                                            Move to draft
                                        </Button>
                                        <Button type="button" variant="outline" onClick={() => runWorkflowAction(`/leasing/properties/${property.id}/pause`, 'pause')} disabled={workflowAction !== null}>
                                            {workflowAction === 'pause' ? <LoaderCircle className="size-4 animate-spin" /> : <PauseCircle className="size-4" />}
                                            Pause listing
                                        </Button>
                                        <Button type="button" onClick={() => runWorkflowAction(`/leasing/properties/${property.id}/publish`, 'publish')} disabled={workflowAction !== null || !workflow.canPublish} className="bg-slate-950 text-white hover:bg-slate-800">
                                            {workflowAction === 'publish' ? <LoaderCircle className="size-4 animate-spin" /> : <Rocket className="size-4" />}
                                            Publish to public site
                                        </Button>
                                    </div>
                                ) : (
                                    <div className="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                        Save the property first, then you can preview it, publish it, and connect units to the listing.
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="overflow-hidden border-slate-200/80 shadow-sm">
                            <div className="aspect-[4/3] bg-slate-100">
                                {previewHero ? (
                                    <img src={previewHero} alt={form.data.name} className="h-full w-full object-cover" />
                                ) : (
                                    <div className="flex h-full items-center justify-center bg-gradient-to-br from-slate-900 to-orange-500 px-6 text-center text-lg font-semibold text-white">
                                        Add a hero image to shape the public first impression.
                                    </div>
                                )}
                            </div>
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">Live listing connection</CardTitle>
                                <CardDescription className="text-slate-600">
                                    The public `raufex-properties` site reads from this property record when the listing is published.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="rounded-xl bg-slate-50 px-4 py-4">
                                    <div className="flex items-center justify-between gap-3">
                                        <div>
                                            <p className="text-sm font-medium text-slate-900">
                                                Public headline
                                            </p>
                                            <p className="mt-2 text-sm leading-6 text-slate-600">
                                                {form.data.headline || 'No headline yet. Add one so the listing feels intentional.'}
                                            </p>
                                        </div>
                                        {previewImage ? <img src={previewImage} alt="" className="h-16 w-16 rounded-xl object-cover" /> : null}
                                    </div>
                                </div>

                                <div className="grid gap-3 text-sm text-slate-600">
                                    <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                        <span>Public price anchor</span>
                                        <span className="font-medium text-slate-900">
                                            {publicPreview.price > 0 ? money(publicPreview.price) : 'Set pricing'}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                        <span>Units available</span>
                                        <span className="font-medium text-slate-900">{publicPreview.unitsAvailable}</span>
                                    </div>
                                    <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                        <span>Public contact</span>
                                        <span className="font-medium text-slate-900">{publicPreview.agentName || 'Leasing fallback'}</span>
                                    </div>
                                </div>

                                <div className="flex flex-wrap gap-3">
                                    {workflow.previewUrl ? (
                                        <Button type="button" variant="outline" asChild>
                                            <Link href={workflow.previewUrl}>
                                                <Eye className="size-4" />
                                                Preview listing
                                            </Link>
                                        </Button>
                                    ) : null}
                                    {workflow.publicUrl ? (
                                        <Button type="button" variant="outline" asChild>
                                            <a href={workflow.publicUrl} target="_blank" rel="noreferrer">
                                                <Globe className="size-4" />
                                                View live page
                                                <ExternalLink className="size-4" />
                                            </a>
                                        </Button>
                                    ) : null}
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-lg text-slate-950">Inventory context</CardTitle>
                                <CardDescription className="text-slate-600">
                                    Marketing should stay grounded in the real units attached to this property.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3 text-sm text-slate-600">
                                <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                    <span>Total units</span>
                                    <span className="font-medium text-slate-900">{unitSummary.total}</span>
                                </div>
                                <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                    <span>Vacant now</span>
                                    <span className="font-medium text-slate-900">{unitSummary.vacant}</span>
                                </div>
                                <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                    <span>Reserved</span>
                                    <span className="font-medium text-slate-900">{unitSummary.reserved}</span>
                                </div>
                                <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                    <span>Occupied</span>
                                    <span className="font-medium text-slate-900">{unitSummary.occupied}</span>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-lg text-slate-950">Unit snapshot</CardTitle>
                                <CardDescription className="text-slate-600">
                                    Quick inventory context while you edit the public story.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {units.length === 0 ? (
                                    <div className="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">
                                        No units are attached to this property yet.
                                    </div>
                                ) : (
                                    units.slice(0, 4).map((unit) => (
                                        <div key={unit.id} className="rounded-xl border border-slate-200 px-4 py-4">
                                            <div className="flex flex-wrap items-start justify-between gap-3">
                                                <div>
                                                    <p className="font-medium text-slate-950">{unit.name}</p>
                                                    <p className="text-sm text-slate-500">
                                                        {unit.code} · {unit.beds} bed · {unit.baths} bath
                                                    </p>
                                                </div>
                                                <div className="text-right">
                                                    <p className="font-medium text-slate-950">{money(unit.rent)}</p>
                                                    <p className="text-sm capitalize text-slate-500">{unit.status}</p>
                                                </div>
                                            </div>
                                            <p className="mt-3 text-sm text-slate-600">
                                                {unit.availableFrom ? `Available from ${unit.availableFrom}` : 'Availability date not set'}
                                            </p>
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
