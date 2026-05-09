import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    BedDouble,
    Bath,
    CheckCircle2,
    ExternalLink,
    Eye,
    Globe,
    LoaderCircle,
    PauseCircle,
    Rocket,
    Save,
    Sparkles,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { cn } from '@/lib/utils';

type PropertyPreviewRecord = {
    id: number;
    name: string;
    slug: string;
};

type Workflow = {
    statusLabel: string;
    readinessScore: number;
    completionSummary: string;
    canPublish: boolean;
    blockers: string[];
    nextAction: string;
    previewUrl: string;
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
    slug: string;
    headline: string | null;
    address: string;
    description: string | null;
    heroImage: string | null;
    image: string | null;
    gallery: string[];
    amenities: string[];
    agentName: string | null;
    agentEmail: string | null;
    agentPhone: string | null;
    agentWhatsapp: string | null;
    unitsAvailable: number;
    price: number;
    beds: number;
    baths: number;
    sqft: number;
    category: string;
    status: string;
    units?: Array<{
        id: number;
        code: string;
        name: string;
        beds: number;
        baths: number;
        sqft: number;
        price: number;
        status: string;
        available: boolean;
        availableFrom: string | null;
    }>;
};

const PLACEHOLDER_IMAGE =
    "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='1200' height='800' viewBox='0 0 1200 800'%3E%3Cdefs%3E%3ClinearGradient id='g' x1='0' y1='0' x2='1' y2='1'%3E%3Cstop stop-color='%230f172a'/%3E%3Cstop offset='1' stop-color='%23f97316'/%3E%3C/linearGradient%3E%3C/defs%3E%3Crect width='1200' height='800' fill='url(%23g)'/%3E%3Ctext x='50%25' y='50%25' dominant-baseline='middle' text-anchor='middle' fill='white' font-family='Arial,sans-serif' font-size='58' font-weight='700'%3EProperty Preview%3C/text%3E%3C/svg%3E";

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

function statusBadgeClass(status: string): string {
    switch (status.toLowerCase()) {
        case 'published':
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

export default function PropertyPreviewPage({
    property,
    workflow,
    publicPreview,
}: {
    property: PropertyPreviewRecord;
    workflow: Workflow;
    publicPreview: PublicPreview;
}) {
    const [workflowAction, setWorkflowAction] = useState<string | null>(null);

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

    const primaryImage = publicPreview.heroImage ?? publicPreview.image ?? PLACEHOLDER_IMAGE;
    const gallery = publicPreview.gallery.length > 0
        ? publicPreview.gallery
        : [primaryImage].filter(Boolean) as string[];

    return (
        <>
            <Head title={`${property.name} - Listing Preview`} />

            <div className="flex h-full flex-1 flex-col gap-6 bg-[#fcfaf7] p-4 md:p-6">
                <Card className="overflow-hidden border-[#eadfce] bg-[radial-gradient(circle_at_top_left,_rgba(251,146,60,0.18),_transparent_36%),linear-gradient(135deg,_#fff9f1,_#ffffff_45%,_#f8fafc)] shadow-sm">
                    <CardContent className="grid gap-6 p-6 xl:grid-cols-[1.2fr_0.8fr] xl:items-end">
                        <div className="space-y-4">
                            <Link href={`/leasing/properties/${property.id}/edit`} className="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition-colors hover:text-slate-800">
                                <ArrowLeft className="size-4" />
                                Back to property workspace
                            </Link>
                            <div className="space-y-3">
                                <div className="flex flex-wrap items-center gap-3">
                                    <Badge variant="outline" className={cn(statusBadgeClass(workflow.statusLabel))}>
                                        {workflow.statusLabel}
                                    </Badge>
                                    <Badge variant="outline" className="border-orange-200 bg-orange-50 text-orange-800">
                                        Preview mode
                                    </Badge>
                                </div>
                                <h1 className="max-w-4xl text-4xl font-semibold tracking-tight text-slate-950">
                                    Preview the exact story your team is about to publish.
                                </h1>
                                <p className="max-w-3xl text-sm leading-6 text-slate-600">
                                    This page helps non-technical staff check confidence, clarity, and missing details before anything goes live on `raufex-properties`.
                                </p>
                            </div>
                        </div>

                        <div className="rounded-3xl border border-white/70 bg-white/90 p-5 backdrop-blur">
                            <div className="flex items-center justify-between gap-3">
                                <div>
                                    <p className="text-sm font-medium text-slate-600">Publish readiness</p>
                                    <p className="mt-2 text-4xl font-semibold tracking-tight text-slate-950">
                                        {workflow.readinessScore}%
                                    </p>
                                </div>
                                <Sparkles className="size-10 text-orange-500" />
                            </div>
                            <p className="mt-3 text-sm text-slate-600">{workflow.completionSummary}</p>
                            <p className="mt-4 text-sm leading-6 text-slate-700">{workflow.nextAction}</p>
                        </div>
                    </CardContent>
                </Card>

                <div className="grid gap-6 xl:grid-cols-[1.15fr_0.85fr]">
                    <div className="space-y-6">
                        <Card className="overflow-hidden border-[#eadfce] bg-white shadow-sm">
                            <div className="aspect-[16/10] bg-slate-100">
                                <img src={primaryImage} alt={publicPreview.name} className="h-full w-full object-cover" />
                            </div>
                            <CardContent className="space-y-6 p-6">
                                <div className="space-y-3">
                                    <div className="flex flex-wrap items-center gap-3">
                                        <Badge variant="outline" className="border-slate-200 bg-slate-50 text-slate-700">
                                            {publicPreview.category}
                                        </Badge>
                                        <Badge variant="outline" className="border-slate-200 bg-slate-50 text-slate-700">
                                            {publicPreview.status}
                                        </Badge>
                                        <Badge variant="outline" className="border-slate-200 bg-slate-50 text-slate-700">
                                            {publicPreview.unitsAvailable} units available
                                        </Badge>
                                    </div>
                                    <div className="space-y-2">
                                        <h2 className="text-3xl font-semibold tracking-tight text-slate-950">
                                            {publicPreview.name}
                                        </h2>
                                        <p className="text-lg text-slate-600">
                                            {publicPreview.headline || 'Add a headline so the public listing opens with a stronger message.'}
                                        </p>
                                        <p className="text-sm text-slate-500">
                                            {publicPreview.address || 'Address details still need attention before publishing.'}
                                        </p>
                                    </div>
                                </div>

                                <div className="grid gap-4 md:grid-cols-3">
                                    <div className="rounded-2xl bg-slate-50 px-4 py-4">
                                        <p className="text-xs uppercase tracking-[0.18em] text-slate-500">From price</p>
                                        <p className="mt-2 text-2xl font-semibold text-slate-950">
                                            {publicPreview.price > 0 ? money(publicPreview.price) : 'Set pricing'}
                                        </p>
                                    </div>
                                    <div className="rounded-2xl bg-slate-50 px-4 py-4">
                                        <p className="text-xs uppercase tracking-[0.18em] text-slate-500">Lead unit</p>
                                        <div className="mt-2 flex items-center gap-4 text-slate-950">
                                            <span className="inline-flex items-center gap-2 text-sm font-medium">
                                                <BedDouble className="size-4" />
                                                {publicPreview.beds || 0} beds
                                            </span>
                                            <span className="inline-flex items-center gap-2 text-sm font-medium">
                                                <Bath className="size-4" />
                                                {publicPreview.baths || 0} baths
                                            </span>
                                        </div>
                                    </div>
                                    <div className="rounded-2xl bg-slate-50 px-4 py-4">
                                        <p className="text-xs uppercase tracking-[0.18em] text-slate-500">Leasing contact</p>
                                        <p className="mt-2 text-sm font-medium text-slate-950">
                                            {publicPreview.agentName || 'Set the leasing contact'}
                                        </p>
                                        <p className="mt-1 text-sm text-slate-600">
                                            {publicPreview.agentEmail || publicPreview.agentPhone || 'No contact details yet'}
                                        </p>
                                    </div>
                                </div>

                                <div className="space-y-3">
                                    <h3 className="text-lg font-semibold text-slate-950">Public description</h3>
                                    <div className="rounded-2xl bg-[#f8f4ed] px-5 py-5 text-sm leading-7 text-slate-700">
                                        {publicPreview.description || 'Add a property description so the listing explains what makes this property worth considering.'}
                                    </div>
                                </div>

                                <div className="space-y-3">
                                    <h3 className="text-lg font-semibold text-slate-950">Amenities</h3>
                                    {publicPreview.amenities.length > 0 ? (
                                        <div className="flex flex-wrap gap-2">
                                            {publicPreview.amenities.map((amenity) => (
                                                <span key={amenity} className="rounded-full border border-orange-200 bg-orange-50 px-3 py-1.5 text-sm font-medium text-orange-900">
                                                    {amenity}
                                                </span>
                                            ))}
                                        </div>
                                    ) : (
                                        <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-sm text-slate-600">
                                            No amenities are showing yet.
                                        </div>
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-[#eadfce] bg-white shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">Gallery flow</CardTitle>
                                <CardDescription className="text-slate-600">
                                    This is the visual sequence people will feel as they move deeper into the listing.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                    {gallery.map((image, index) => (
                                        <div key={`${image}-${index}`} className="overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
                                            <img src={image} alt={`Listing preview ${index + 1}`} className="h-44 w-full object-cover" />
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-[#eadfce] bg-white shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">Available units in context</CardTitle>
                                <CardDescription className="text-slate-600">
                                    The public story should stay grounded in the inventory your team can actually lease.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                {publicPreview.units && publicPreview.units.length > 0 ? (
                                    publicPreview.units.map((unit) => (
                                        <div key={unit.id} className="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-4 md:flex-row md:items-center md:justify-between">
                                            <div>
                                                <p className="font-medium text-slate-950">{unit.name || unit.code}</p>
                                                <p className="text-sm text-slate-600">
                                                    {unit.code} · {unit.beds} bed · {unit.baths} bath · {unit.sqft > 0 ? `${unit.sqft} sqft` : 'Area not set'}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-3">
                                                <Badge variant="outline" className={cn(statusBadgeClass(unit.available ? 'active' : unit.status))}>
                                                    {unit.available ? 'Available' : unit.status}
                                                </Badge>
                                                <span className="font-semibold text-slate-950">
                                                    {unit.price > 0 ? money(unit.price) : 'Set pricing'}
                                                </span>
                                            </div>
                                        </div>
                                    ))
                                ) : (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-sm text-slate-600">
                                        No units are attached yet, so the public listing still lacks real inventory context.
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-6 xl:sticky xl:top-6 xl:self-start">
                        <Card className="border-[#eadfce] bg-white shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">Publishing actions</CardTitle>
                                <CardDescription className="text-slate-600">
                                    Keep these decisions explicit so staff always know whether they are drafting, pausing, or going live.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="rounded-2xl bg-slate-50 px-4 py-4">
                                    <p className="text-sm font-medium text-slate-900">Next action</p>
                                    <p className="mt-2 text-sm leading-6 text-slate-600">{workflow.nextAction}</p>
                                </div>

                                <div className="space-y-3">
                                    <Button type="button" className="w-full bg-slate-950 text-white hover:bg-slate-800" asChild>
                                        <Link href={`/leasing/properties/${property.id}/edit`}>
                                            <Eye className="size-4" />
                                            Return to editor
                                        </Link>
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-full"
                                        onClick={() => runWorkflowAction(`/leasing/properties/${property.id}/move-to-draft`, 'draft')}
                                        disabled={workflowAction !== null}
                                    >
                                        {workflowAction === 'draft' ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                                        Move to draft
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-full"
                                        onClick={() => runWorkflowAction(`/leasing/properties/${property.id}/pause`, 'pause')}
                                        disabled={workflowAction !== null}
                                    >
                                        {workflowAction === 'pause' ? <LoaderCircle className="size-4 animate-spin" /> : <PauseCircle className="size-4" />}
                                        Pause listing
                                    </Button>
                                    <Button
                                        type="button"
                                        className="w-full bg-orange-500 text-white hover:bg-orange-400"
                                        onClick={() => runWorkflowAction(`/leasing/properties/${property.id}/publish`, 'publish')}
                                        disabled={workflowAction !== null || !workflow.canPublish}
                                    >
                                        {workflowAction === 'publish' ? <LoaderCircle className="size-4 animate-spin" /> : <Rocket className="size-4" />}
                                        Publish to public site
                                    </Button>
                                </div>

                                <div className="flex flex-wrap gap-3">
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

                        <Card className="border-[#eadfce] bg-white shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">Publish checklist</CardTitle>
                                <CardDescription className="text-slate-600">
                                    A simple checklist is easier to trust than hidden validation rules.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {workflow.checklist.map((item) => (
                                    <div key={item.label} className="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-4">
                                        <div className="flex items-start gap-3">
                                            <div className={cn(
                                                'mt-0.5 rounded-full p-1',
                                                item.completed ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700',
                                            )}>
                                                <CheckCircle2 className="size-4" />
                                            </div>
                                            <div>
                                                <p className="font-medium text-slate-950">{item.label}</p>
                                                <p className="mt-1 text-sm leading-6 text-slate-600">{item.help}</p>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        <Card className="border-[#eadfce] bg-white shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">Public connection</CardTitle>
                                <CardDescription className="text-slate-600">
                                    This preview is powered by the same property payload that the public site uses once the listing is published.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm text-slate-600">
                                <div className="rounded-2xl bg-slate-50 px-4 py-4">
                                    <p className="font-medium text-slate-900">Source of truth</p>
                                    <p className="mt-2 leading-6">
                                        Property edits in Laravel drive the public `raufex-properties` listing page. Staff do not need a second CMS to keep the public site current.
                                    </p>
                                </div>
                                {workflow.blockers.length > 0 ? (
                                    <div className="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-4 text-rose-900">
                                        <p className="font-medium">Still blocking publish</p>
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            {workflow.blockers.map((blocker) => (
                                                <span key={blocker} className="rounded-full border border-rose-200 bg-white px-3 py-1 text-xs font-medium text-rose-800">
                                                    {blocker}
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                ) : null}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}
