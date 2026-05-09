import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    CheckCircle2,
    FileCheck2,
    FileWarning,
    Home,
    Mail,
    Phone,
    ShieldCheck,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { cn } from '@/lib/utils';

type UnitOption = {
    id: number;
    code: string;
    name: string | null;
    status: string;
    monthlyRent: number;
    depositAmount: number;
    availableFrom: string | null;
    isSelectable: boolean;
    reservedByCurrentApplication: boolean;
};

type PersonRef = {
    id: number;
    name: string;
} | null;

type DocumentItem = {
    id: number;
    type: string;
    label: string | null;
    fileName: string | null;
    filePath: string | null;
    fileUrl: string | null;
    verificationStatus: string;
    expiresAt: string | null;
    verifiedAt: string | null;
    verifiedByName: string | null;
};

type ApplicationDetails = {
    id: number;
    reference: string;
    status: string;
    statusLabel: string;
    fullName: string;
    email: string;
    phone: string | null;
    source: string | null;
    desiredMoveInDate: string | null;
    reviewedAt: string | null;
    approvedAt: string | null;
    declinedAt: string | null;
    declineReason: string | null;
    message: string | null;
    internalNotes: string | null;
    documentSummary: {
        total: number;
        verified: number;
        needsUpdate: number;
        pending: number;
    };
    leaseWorkspace: {
        href: string;
        leaseStatus: string;
        tenancyStatus: string;
    } | null;
    property: {
        id: number;
        name: string;
        city: string | null;
        province: string | null;
        suburb: string | null;
        addressLine1: string | null;
    } | null;
    unit: {
        id: number;
        code: string;
        name: string | null;
        status: string;
        monthlyRent: number;
        depositAmount: number;
        availableFrom: string | null;
        reservedByCurrentApplication: boolean;
    } | null;
    assignedAgent: PersonRef;
    reviewer: PersonRef;
    approver: PersonRef;
    documents: DocumentItem[];
};

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

function statusBadgeClass(status: string): string {
    switch (status) {
        case 'submitted':
            return 'border-sky-200 bg-sky-50 text-sky-800';
        case 'docs_required':
            return 'border-amber-200 bg-amber-50 text-amber-800';
        case 'under_review':
            return 'border-violet-200 bg-violet-50 text-violet-800';
        case 'approved':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800';
        case 'lease_pending':
            return 'border-orange-200 bg-orange-50 text-orange-800';
        case 'ready_for_move_in':
            return 'border-cyan-200 bg-cyan-50 text-cyan-800';
        case 'declined':
            return 'border-rose-200 bg-rose-50 text-rose-800';
        case 'converted':
            return 'border-slate-300 bg-slate-100 text-slate-700';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function unitStatusClass(status: string, current: boolean): string {
    if (current) {
        return 'border-violet-200 bg-violet-50 text-violet-800';
    }

    switch (status) {
        case 'vacant':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800';
        case 'reserved':
            return 'border-amber-200 bg-amber-50 text-amber-800';
        case 'occupied':
            return 'border-slate-300 bg-slate-100 text-slate-700';
        case 'maintenance':
            return 'border-rose-200 bg-rose-50 text-rose-800';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function documentStatusClass(status: string): string {
    switch (status) {
        case 'verified':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800';
        case 'needs_update':
            return 'border-amber-200 bg-amber-50 text-amber-800';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function workspaceStatusClass(status: string): string {
    switch (status) {
        case 'draft':
            return 'border-slate-200 bg-slate-50 text-slate-700';
        case 'pending_signature':
            return 'border-orange-200 bg-orange-50 text-orange-800';
        case 'signed':
            return 'border-cyan-200 bg-cyan-50 text-cyan-800';
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800';
        case 'upcoming':
            return 'border-violet-200 bg-violet-50 text-violet-800';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

export default function ApplicationShow({
    application,
    unitOptions,
    statusOptions,
}: {
    application: ApplicationDetails;
    unitOptions: UnitOption[];
    statusOptions: Array<{ value: string; label: string }>;
}) {
    const reserveForm = useForm({
        unit_id: application.unit?.id ? String(application.unit.id) : '',
    });
    const declineForm = useForm({
        reason: application.declineReason ?? '',
    });
    const reviewForm = useForm({
        status: ['submitted', 'docs_required', 'under_review'].includes(application.status)
            ? application.status
            : 'submitted',
        internal_notes: application.internalNotes ?? '',
    });
    const [approveError, setApproveError] = useState<string | null>(null);
    const [approving, setApproving] = useState(false);
    const [documentActionKey, setDocumentActionKey] = useState<string | null>(null);
    const [documentActionError, setDocumentActionError] = useState<string | null>(null);

    const canReserve = application.status !== 'approved' && application.status !== 'declined';
    const canApprove =
        Boolean(application.unit?.reservedByCurrentApplication) &&
        application.status !== 'approved' &&
        application.status !== 'declined';
    const canDecline = application.status !== 'approved' && application.status !== 'declined';
    const canReviewDocuments = ![
        'approved',
        'lease_pending',
        'ready_for_move_in',
        'declined',
        'converted',
    ].includes(application.status);
    const canUpdateReview = ![
        'approved',
        'lease_pending',
        'ready_for_move_in',
        'declined',
        'converted',
    ].includes(application.status);

    const reserveUnit = () => {
        reserveForm.patch(`/leasing/applications/${application.id}/reserve-unit`, {
            preserveScroll: true,
        });
    };

    const approveApplication = () => {
        setApproveError(null);
        setApproving(true);

        router.patch(`/leasing/applications/${application.id}/approve`, {}, {
            preserveScroll: true,
            onError: (errors) => {
                setApproveError(
                    typeof errors.application === 'string'
                        ? errors.application
                        : 'The application could not be approved.',
                );
            },
            onFinish: () => setApproving(false),
        });
    };

    const declineApplication = () => {
        declineForm.patch(`/leasing/applications/${application.id}/decline`, {
            preserveScroll: true,
        });
    };

    const updateDocument = (
        documentId: number,
        action: 'verify' | 'needs-update' | 'reset',
    ) => {
        setDocumentActionError(null);
        setDocumentActionKey(`${documentId}:${action}`);

        router.patch(
            `/leasing/applications/${application.id}/documents/${documentId}/${action}`,
            {},
            {
                preserveScroll: true,
                onError: (errors) => {
                    setDocumentActionError(
                        typeof errors.document === 'string'
                            ? errors.document
                            : 'The document status could not be updated.',
                    );
                },
                onFinish: () => setDocumentActionKey(null),
            },
        );
    };

    const saveReview = () => {
        reviewForm.patch(`/leasing/applications/${application.id}`, {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title={`Application ${application.reference}`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <div className="space-y-3">
                        <Link
                            href="/leasing/applications"
                            className="text-sm font-medium text-slate-500 transition-colors hover:text-slate-700"
                        >
                            Back to applications
                        </Link>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-3xl font-semibold tracking-tight text-slate-950">
                                {application.fullName}
                            </h1>
                            <Badge
                                variant="outline"
                                className={cn(statusBadgeClass(application.status))}
                            >
                                {application.statusLabel}
                            </Badge>
                            <span className="text-sm text-slate-500">
                                {application.reference}
                            </span>
                        </div>
                        <p className="max-w-3xl text-sm leading-6 text-slate-600">
                            Review the file, verify the documents, reserve the right unit, and move the
                            applicant forward without bouncing between disconnected screens.
                        </p>
                    </div>

                    <Card className="w-full border-slate-200/80 shadow-sm xl:max-w-md">
                        <CardHeader>
                            <CardTitle className="text-lg text-slate-950">
                                Decision Snapshot
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3 text-sm text-slate-600">
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Assigned agent</span>
                                <span className="font-medium text-slate-900">
                                    {application.assignedAgent?.name ?? 'Unassigned'}
                                </span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Reviewer</span>
                                <span className="font-medium text-slate-900">
                                    {application.reviewer?.name ?? 'Not reviewed'}
                                </span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Approver</span>
                                <span className="font-medium text-slate-900">
                                    {application.approver?.name ?? 'Awaiting decision'}
                                </span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Target move-in</span>
                                <span className="font-medium text-slate-900">
                                    {application.desiredMoveInDate ?? 'Not set'}
                                </span>
                            </div>
                            {application.leaseWorkspace && (
                                <Link
                                    href={application.leaseWorkspace.href}
                                    className="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-3 transition-colors hover:border-slate-300 hover:bg-slate-50"
                                >
                                    <div className="space-y-2">
                                        <p className="font-medium text-slate-900">
                                            Lease workspace
                                        </p>
                                        <div className="flex flex-wrap gap-2">
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    workspaceStatusClass(
                                                        application.leaseWorkspace.leaseStatus,
                                                    ),
                                                )}
                                            >
                                                Lease: {application.leaseWorkspace.leaseStatus}
                                            </Badge>
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    workspaceStatusClass(
                                                        application.leaseWorkspace.tenancyStatus,
                                                    ),
                                                )}
                                            >
                                                Tenancy: {application.leaseWorkspace.tenancyStatus}
                                            </Badge>
                                        </div>
                                    </div>
                                    <ArrowRight className="size-4 text-slate-500" />
                                </Link>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-6 xl:grid-cols-[1.2fr_0.8fr]">
                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Applicant Details
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Keep the person, the property, and the next action visible in one place.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-6 md:grid-cols-2">
                                <div className="space-y-4">
                                    <div className="flex items-start gap-3 rounded-xl bg-slate-50 px-4 py-4">
                                        <Mail className="mt-0.5 size-4 text-slate-500" />
                                        <div>
                                            <p className="text-sm font-medium text-slate-900">
                                                Email
                                            </p>
                                            <p className="text-sm text-slate-600">
                                                {application.email}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex items-start gap-3 rounded-xl bg-slate-50 px-4 py-4">
                                        <Phone className="mt-0.5 size-4 text-slate-500" />
                                        <div>
                                            <p className="text-sm font-medium text-slate-900">
                                                Phone
                                            </p>
                                            <p className="text-sm text-slate-600">
                                                {application.phone ?? 'No phone provided'}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex items-start gap-3 rounded-xl bg-slate-50 px-4 py-4">
                                        <Home className="mt-0.5 size-4 text-slate-500" />
                                        <div>
                                            <p className="text-sm font-medium text-slate-900">
                                                Property
                                            </p>
                                            <p className="text-sm text-slate-600">
                                                {application.property?.name ?? 'Not linked'}
                                            </p>
                                            <p className="text-sm text-slate-500">
                                                {[
                                                    application.property?.addressLine1,
                                                    application.property?.suburb,
                                                    application.property?.city,
                                                    application.property?.province,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ') || 'No address available'}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <div className="space-y-4">
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-sm font-medium text-slate-900">
                                            Source
                                        </p>
                                        <p className="mt-1 text-sm leading-6 text-slate-600">
                                            {application.source ?? 'Unknown'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-sm font-medium text-slate-900">
                                            Applicant message
                                        </p>
                                        <p className="mt-1 text-sm leading-6 text-slate-600">
                                            {application.message ?? 'No applicant note was submitted.'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-sm font-medium text-slate-900">
                                            Internal notes
                                        </p>
                                        <p className="mt-1 text-sm leading-6 text-slate-600">
                                            {application.internalNotes ?? 'No internal notes yet.'}
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Documents
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Verification should be explicit, visible, and tied to the decision queue.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-3 md:grid-cols-4">
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">
                                            Total
                                        </p>
                                        <p className="mt-2 text-3xl font-semibold text-slate-950">
                                            {application.documentSummary.total}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-emerald-50 px-4 py-4">
                                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-emerald-700">
                                            Verified
                                        </p>
                                        <p className="mt-2 text-3xl font-semibold text-emerald-900">
                                            {application.documentSummary.verified}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-amber-50 px-4 py-4">
                                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-amber-700">
                                            Needs Update
                                        </p>
                                        <p className="mt-2 text-3xl font-semibold text-amber-900">
                                            {application.documentSummary.needsUpdate}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">
                                            Pending
                                        </p>
                                        <p className="mt-2 text-3xl font-semibold text-slate-950">
                                            {application.documentSummary.pending}
                                        </p>
                                    </div>
                                </div>

                                {documentActionError && (
                                    <p className="text-sm text-rose-600">
                                        {documentActionError}
                                    </p>
                                )}

                                {application.documents.length === 0 ? (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-8 text-sm text-slate-600">
                                        No documents have been uploaded for this application yet.
                                    </div>
                                ) : (
                                    application.documents.map((document) => (
                                        <div
                                            key={document.id}
                                            className="rounded-xl border border-slate-200 bg-white px-4 py-4"
                                        >
                                            <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                                                <div className="space-y-2">
                                                    <div className="flex flex-wrap items-center gap-3">
                                                        <p className="text-sm font-semibold text-slate-900">
                                                            {document.label ?? document.type}
                                                        </p>
                                                        <Badge
                                                            variant="outline"
                                                            className={cn(
                                                                documentStatusClass(
                                                                    document.verificationStatus,
                                                                ),
                                                            )}
                                                        >
                                                            {document.verificationStatus}
                                                        </Badge>
                                                    </div>
                                                    <p className="text-sm text-slate-600">
                                                        {document.fileName ?? 'Unnamed upload'}
                                                    </p>
                                                    {document.fileUrl ? (
                                                        <a
                                                            href={document.fileUrl}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="inline-flex text-sm font-medium text-slate-900 underline-offset-4 hover:underline"
                                                        >
                                                            Open uploaded file
                                                        </a>
                                                    ) : null}
                                                    <div className="flex flex-wrap gap-4 text-xs text-slate-500">
                                                        <span>
                                                            Reviewed by:{' '}
                                                            {document.verifiedByName ?? 'Pending'}
                                                        </span>
                                                        <span>
                                                            Reviewed at:{' '}
                                                            {document.verifiedAt ?? 'Pending'}
                                                        </span>
                                                        <span>
                                                            Expires:{' '}
                                                            {document.expiresAt ?? 'Not set'}
                                                        </span>
                                                    </div>
                                                </div>

                                                <div className="flex flex-wrap gap-2 xl:justify-end">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant={
                                                            document.verificationStatus === 'verified'
                                                                ? 'default'
                                                                : 'outline'
                                                        }
                                                        disabled={
                                                            !canReviewDocuments ||
                                                            documentActionKey === `${document.id}:verify`
                                                        }
                                                        onClick={() =>
                                                            updateDocument(
                                                                document.id,
                                                                'verify',
                                                            )
                                                        }
                                                    >
                                                        Verify
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            !canReviewDocuments ||
                                                            documentActionKey ===
                                                                `${document.id}:needs-update`
                                                        }
                                                        onClick={() =>
                                                            updateDocument(
                                                                document.id,
                                                                'needs-update',
                                                            )
                                                        }
                                                    >
                                                        Needs update
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        disabled={
                                                            !canReviewDocuments ||
                                                            documentActionKey === `${document.id}:reset`
                                                        }
                                                        onClick={() =>
                                                            updateDocument(
                                                                document.id,
                                                                'reset',
                                                            )
                                                        }
                                                    >
                                                        Reset
                                                    </Button>
                                                </div>
                                            </div>
                                        </div>
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Unit Reservation
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Reserve stock before approval so the team has a single source of truth for held units.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">
                                        Select a unit
                                    </span>
                                    <select
                                        value={reserveForm.data.unit_id}
                                        onChange={(event) =>
                                            reserveForm.setData(
                                                'unit_id',
                                                event.target.value,
                                            )
                                        }
                                        disabled={!canReserve}
                                        className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        <option value="">Choose a unit</option>
                                        {unitOptions.map((unit) => (
                                            <option
                                                key={unit.id}
                                                value={unit.id}
                                                disabled={!unit.isSelectable}
                                            >
                                                {unit.code} - {unit.name ?? 'Unit'} -{' '}
                                                {money(unit.monthlyRent)} /{' '}
                                                {unit.status}
                                            </option>
                                        ))}
                                    </select>
                                </label>

                                {reserveForm.errors.unit_id && (
                                    <p className="text-sm text-rose-600">
                                        {reserveForm.errors.unit_id}
                                    </p>
                                )}

                                <Button
                                    type="button"
                                    className="w-full"
                                    disabled={
                                        !canReserve ||
                                        !reserveForm.data.unit_id ||
                                        reserveForm.processing
                                    }
                                    onClick={reserveUnit}
                                >
                                    Reserve selected unit
                                </Button>

                                <div className="space-y-3 rounded-xl bg-slate-50 px-4 py-4">
                                    <p className="text-sm font-medium text-slate-900">
                                        Unit board
                                    </p>
                                    <div className="space-y-3">
                                        {unitOptions.map((unit) => (
                                            <div
                                                key={unit.id}
                                                className="rounded-xl border border-slate-200 bg-white px-4 py-4"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-3">
                                                    <div>
                                                        <p className="font-semibold text-slate-950">
                                                            {unit.code}
                                                            {unit.name
                                                                ? ` - ${unit.name}`
                                                                : ''}
                                                        </p>
                                                        <p className="mt-1 text-sm text-slate-600">
                                                            {money(unit.monthlyRent)} rent
                                                            {' · '}
                                                            {money(unit.depositAmount)} deposit
                                                        </p>
                                                    </div>
                                                    <Badge
                                                        variant="outline"
                                                        className={cn(
                                                            unitStatusClass(
                                                                unit.status,
                                                                unit.reservedByCurrentApplication,
                                                            ),
                                                        )}
                                                    >
                                                        {unit.reservedByCurrentApplication
                                                            ? 'Held for this file'
                                                            : unit.status}
                                                    </Badge>
                                                </div>
                                                <p className="mt-2 text-sm text-slate-500">
                                                    Available from{' '}
                                                    {unit.availableFrom ??
                                                        'unspecified'}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {application.leaseWorkspace && (
                            <Card className="border-slate-200/80 shadow-sm">
                                <CardHeader>
                                    <CardTitle className="text-xl text-slate-950">
                                        Lease Workspace
                                    </CardTitle>
                                    <CardDescription className="text-slate-600">
                                        This file has already created a lease and tenancy record. Continue the resident
                                        journey from the dedicated post-approval workspace.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <Link
                                        href={application.leaseWorkspace.href}
                                        className="flex items-center justify-between rounded-xl border border-slate-200 px-4 py-4 transition-colors hover:border-slate-300 hover:bg-slate-50"
                                    >
                                        <div className="space-y-2">
                                            <p className="font-medium text-slate-900">
                                                Open Leases & Move-ins
                                            </p>
                                            <div className="flex flex-wrap gap-2">
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        workspaceStatusClass(
                                                            application.leaseWorkspace.leaseStatus,
                                                        ),
                                                    )}
                                                >
                                                    {application.leaseWorkspace.leaseStatus}
                                                </Badge>
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        workspaceStatusClass(
                                                            application.leaseWorkspace.tenancyStatus,
                                                        ),
                                                    )}
                                                >
                                                    {application.leaseWorkspace.tenancyStatus}
                                                </Badge>
                                            </div>
                                        </div>
                                        <ArrowRight className="size-4 text-slate-500" />
                                    </Link>
                                </CardContent>
                            </Card>
                        )}

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Review Controls
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Keep the applicant status and internal notes on the profile so everyone sees the same file context.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">
                                        Review status
                                    </span>
                                    <select
                                        value={reviewForm.data.status}
                                        onChange={(event) => reviewForm.setData('status', event.target.value)}
                                        className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                        disabled={!canUpdateReview}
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
                                        Internal notes
                                    </span>
                                    <textarea
                                        value={reviewForm.data.internal_notes}
                                        onChange={(event) => reviewForm.setData('internal_notes', event.target.value)}
                                        className="min-h-32 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                        placeholder="Capture call notes, document concerns, or internal leasing context."
                                        disabled={!canUpdateReview}
                                    />
                                </label>

                                {reviewForm.errors.status ? <p className="text-sm text-rose-600">{reviewForm.errors.status}</p> : null}
                                {reviewForm.errors.internal_notes ? <p className="text-sm text-rose-600">{reviewForm.errors.internal_notes}</p> : null}

                                <Button type="button" className="w-full" disabled={!canUpdateReview || reviewForm.processing} onClick={saveReview}>
                                    Save review details
                                </Button>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Decision Actions
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Approval creates the draft lease package and upcoming tenancy. Decline releases any held unit.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {approveError && (
                                    <p className="text-sm text-rose-600">
                                        {approveError}
                                    </p>
                                )}

                                <Button
                                    type="button"
                                    className="w-full"
                                    disabled={!canApprove || approving}
                                    onClick={approveApplication}
                                >
                                    <ShieldCheck className="size-4" />
                                    Approve and prepare lease
                                </Button>

                                <div className="rounded-xl bg-slate-50 px-4 py-4">
                                    <p className="text-sm font-medium text-slate-900">
                                        Decline application
                                    </p>
                                    <p className="mt-1 text-sm leading-6 text-slate-600">
                                        Use this when the file is not moving forward and the reserved unit should return to inventory.
                                    </p>

                                    <label className="mt-4 grid gap-2">
                                        <span className="text-sm font-medium text-slate-700">
                                            Reason
                                        </span>
                                        <textarea
                                            value={declineForm.data.reason}
                                            onChange={(event) =>
                                                declineForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                            className="min-h-28 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                            placeholder="Capture the decision so the team can understand the outcome later."
                                        />
                                    </label>

                                    {declineForm.errors.reason && (
                                        <p className="mt-2 text-sm text-rose-600">
                                            {declineForm.errors.reason}
                                        </p>
                                    )}

                                    <Button
                                        type="button"
                                        variant="destructive"
                                        className="mt-4 w-full"
                                        disabled={
                                            !canDecline || declineForm.processing
                                        }
                                        onClick={declineApplication}
                                    >
                                        <FileWarning className="size-4" />
                                        Decline application
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 bg-slate-950 text-white shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-lg">
                                    Workflow Guidance
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm text-slate-200">
                                <div className="flex items-start gap-3 rounded-xl border border-white/10 bg-white/5 p-3">
                                    <FileCheck2 className="mt-0.5 size-4" />
                                    <p>Document review should close gaps before approval, not after the lease packet is already out.</p>
                                </div>
                                <div className="flex items-start gap-3 rounded-xl border border-white/10 bg-white/5 p-3">
                                    <CheckCircle2 className="mt-0.5 size-4" />
                                    <p>Reserve the correct unit before approval so inventory remains trustworthy for the rest of the team.</p>
                                </div>
                                <div className="flex items-start gap-3 rounded-xl border border-white/10 bg-white/5 p-3">
                                    <ShieldCheck className="mt-0.5 size-4" />
                                    <p>Approval creates the next records needed for leasing without pretending the resident has already moved in.</p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}

ApplicationShow.layout = {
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
