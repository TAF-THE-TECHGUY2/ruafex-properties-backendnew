import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    CalendarDays,
    CheckCircle2,
    ExternalLink,
    FileSignature,
    Home,
    Mail,
    Phone,
    Upload,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import type { ChangeEvent } from 'react';
import { AdminPageHeader } from '@/components/admin/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type TenancyDetails = {
    id: number;
    residentName: string;
    residentEmail: string | null;
    residentPhone: string | null;
    tenancyStatus: string;
    tenancyStatusLabel: string;
    leaseStatus: string | null;
    leaseStatusLabel: string;
    moveInDate: string | null;
    depositHeld: number;
    balance: number;
    noticeGivenAt: string | null;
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
    } | null;
    lease: {
        id: number;
        status: string;
        statusLabel: string;
        startsOn: string | null;
        endsOn: string | null;
        sentAt: string | null;
        signedAt: string | null;
        countersignedAt: string | null;
        rentAmount: number;
        depositAmount: number;
        applicationReference: string | null;
        applicationStatus: string | null;
        documentPath: string | null;
        documentUrl: string | null;
    } | null;
    application: {
        reference: string;
        status: string;
        approvedAt: string | null;
        desiredMoveInDate: string | null;
    } | null;
    documents: {
        leaseDocument: {
            label: string;
            filePath: string;
            fileUrl: string | null;
        } | null;
        applicationDocuments: Array<{
            id: number;
            label: string | null;
            type: string;
            fileName: string | null;
            filePath: string | null;
            fileUrl: string | null;
            verificationStatus: string;
            verifiedAt: string | null;
        }>;
    };
    actions: {
        canSendLease: boolean;
        canMarkSigned: boolean;
        canCompleteMoveIn: boolean;
        canEditLease: boolean;
    };
};

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

function leaseStatusClass(status: string | null): string {
    switch (status) {
        case 'draft':
            return 'border-slate-200 bg-slate-50 text-slate-700';
        case 'pending_signature':
            return 'border-orange-200 bg-orange-50 text-orange-800';
        case 'signed':
            return 'border-cyan-200 bg-cyan-50 text-cyan-800';
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function tenancyStatusClass(status: string): string {
    switch (status) {
        case 'upcoming':
            return 'border-violet-200 bg-violet-50 text-violet-800';
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800';
        case 'notice_given':
            return 'border-amber-200 bg-amber-50 text-amber-800';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

export default function TenancyShow({
    tenancy,
}: {
    tenancy: TenancyDetails;
}) {
    const moveInForm = useForm({
        move_in_date: tenancy.moveInDate ?? '',
    });
    const leaseForm = useForm({
        status: tenancy.lease?.status ?? 'draft',
        starts_on: tenancy.lease?.startsOn ?? '',
        ends_on: tenancy.lease?.endsOn ?? '',
        document_path: tenancy.lease?.documentPath ?? '',
    });
    const [leaseAction, setLeaseAction] = useState<'send' | 'signed' | null>(
        null,
    );
    const [leaseActionError, setLeaseActionError] = useState<string | null>(
        null,
    );
    const [uploadingLeaseDoc, setUploadingLeaseDoc] = useState(false);
    const workflowSteps = [
        {
            label: 'Application',
            complete: Boolean(tenancy.application?.reference),
            current: false,
        },
        {
            label: 'Approved',
            complete: ['approved', 'lease_pending', 'ready_for_move_in', 'converted'].includes(tenancy.application?.status ?? ''),
            current: tenancy.application?.status === 'approved',
        },
        {
            label: 'Lease Sent',
            complete: ['pending_signature', 'signed', 'active'].includes(tenancy.lease?.status ?? ''),
            current: tenancy.lease?.status === 'pending_signature',
        },
        {
            label: 'Signed',
            complete: ['signed', 'active'].includes(tenancy.lease?.status ?? ''),
            current: tenancy.lease?.status === 'signed',
        },
        {
            label: 'Completed',
            complete: tenancy.lease?.status === 'active' || tenancy.tenancyStatus === 'active',
            current: tenancy.tenancyStatus === 'active',
        },
    ];

    const runLeaseAction = (
        action: 'send' | 'signed',
        url: string,
    ) => {
        setLeaseAction(action);
        setLeaseActionError(null);

        router.patch(
            url,
            {},
            {
                preserveScroll: true,
                onError: (errors) => {
                    setLeaseActionError(
                        typeof errors.tenancy === 'string'
                            ? errors.tenancy
                            : 'The lease action could not be completed.',
                    );
                },
                onFinish: () => setLeaseAction(null),
            },
        );
    };

    const completeMoveIn = () => {
        moveInForm.patch(`/leasing/tenancies/${tenancy.id}/complete-move-in`, {
            preserveScroll: true,
        });
    };

    const saveLease = () => {
        leaseForm.patch(`/leasing/tenancies/${tenancy.id}/lease`, {
            preserveScroll: true,
        });
    };

    const uploadLeaseDocument = async (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];

        if (!file) {
            return;
        }

        setUploadingLeaseDoc(true);
        setLeaseActionError(null);

        try {
            const body = new FormData();
            body.append('file', file);
            body.append('folder', `leases/${tenancy.id}`);

            const response = await fetch('/api/uploads', {
                method: 'POST',
                body,
                credentials: 'include',
            });

            if (!response.ok) {
                throw new Error((await response.text()) || 'Upload failed.');
            }

            const payload = (await response.json()) as { path?: string };

            if (!payload.path) {
                throw new Error('Upload completed without a file path.');
            }

            leaseForm.setData('document_path', payload.path);
        } catch (error) {
            setLeaseActionError(
                error instanceof Error ? error.message : 'Upload failed.',
            );
        } finally {
            setUploadingLeaseDoc(false);
            event.target.value = '';
        }
    };

    return (
        <>
            <Head title={`${tenancy.residentName} - Lease Workspace`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <AdminPageHeader
                    title="Tenant Profile"
                    description="View the resident record, linked lease, submitted documents, and move-in workflow from one place."
                    actions={
                        <>
                            <Link
                                href="/leasing/tenancies"
                                className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-600"
                            >
                                Back
                            </Link>
                            <div className="flex items-center gap-2">
                                <Badge
                                    variant="outline"
                                    className={cn(
                                        leaseStatusClass(tenancy.leaseStatus),
                                        'rounded-full',
                                    )}
                                >
                                    {tenancy.leaseStatusLabel}
                                </Badge>
                                <Badge
                                    variant="outline"
                                    className={cn(
                                        tenancyStatusClass(tenancy.tenancyStatus),
                                        'rounded-full',
                                    )}
                                >
                                    {tenancy.tenancyStatusLabel}
                                </Badge>
                            </div>
                        </>
                    }
                />

                {tenancy.tenancyStatus === 'active' ? (
                    <div className="rounded-[16px] border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        Lease completed. The applicant is now an active tenant and the linked unit is occupied.
                    </div>
                ) : null}

                <Card className="premium-card overflow-hidden">
                    <CardHeader>
                        <CardTitle className="text-xl text-slate-950">
                            Lease workflow
                        </CardTitle>
                        <CardDescription className="text-slate-600">
                            Application to tenant conversion should be explicit at every step.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-5">
                        {workflowSteps.map((step, index) => (
                            <div key={step.label} className="flex items-center gap-3">
                                <div
                                    className={cn(
                                        'flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border text-sm font-semibold',
                                        step.complete
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                            : step.current
                                              ? 'border-indigo-200 bg-indigo-50 text-indigo-700'
                                              : 'border-slate-200 bg-white text-slate-500',
                                    )}
                                >
                                    {index + 1}
                                </div>
                                <div className="min-w-0">
                                    <p className="font-medium text-slate-950">{step.label}</p>
                                    <p className="text-xs text-slate-500">
                                        {step.complete ? 'Done' : step.current ? 'In progress' : 'Waiting'}
                                    </p>
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <div className="grid gap-6 xl:grid-cols-[1.15fr_0.85fr]">
                    <div className="space-y-6">
                        <Card id="tenant-profile" className="premium-panel">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Resident & Property
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    The lease, the resident, and the physical unit should remain connected at every step.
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
                                                {tenancy.residentEmail ?? 'No email provided'}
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
                                                {tenancy.residentPhone ?? 'No phone provided'}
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
                                                {tenancy.property?.name ?? 'Not linked'}
                                            </p>
                                            <p className="text-sm text-slate-500">
                                                {[
                                                    tenancy.property?.addressLine1,
                                                    tenancy.property?.suburb,
                                                    tenancy.property?.city,
                                                    tenancy.property?.province,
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
                                            Unit
                                        </p>
                                        <p className="mt-1 text-sm text-slate-600">
                                            {tenancy.unit?.code ?? 'No unit'}
                                            {tenancy.unit?.name
                                                ? ` · ${tenancy.unit.name}`
                                                : ''}
                                        </p>
                                        <p className="text-sm text-slate-500">
                                            Current unit status: {tenancy.unit?.status ?? 'unknown'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-sm font-medium text-slate-900">
                                            Application trail
                                        </p>
                                        <p className="mt-1 text-sm text-slate-600">
                                            {tenancy.lease?.applicationReference ??
                                                'No linked application reference'}
                                        </p>
                                        <p className="text-sm text-slate-500">
                                            Application status: {tenancy.lease?.applicationStatus ?? 'unknown'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-sm font-medium text-slate-900">
                                            Financial snapshot
                                        </p>
                                        <p className="mt-1 text-sm text-slate-600">
                                            Deposit held: {money(tenancy.depositHeld)}
                                        </p>
                                        <p className="text-sm text-slate-500">
                                            Balance: {money(tenancy.balance)}
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="premium-panel">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Lease Timeline
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Each milestone should make the next operational step obvious.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <div className="grid gap-3 md:grid-cols-2">
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">
                                            Starts on
                                        </p>
                                        <p className="mt-2 text-lg font-semibold text-slate-950">
                                            {tenancy.lease?.startsOn ?? 'Not set'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">
                                            Sent at
                                        </p>
                                        <p className="mt-2 text-lg font-semibold text-slate-950">
                                            {tenancy.lease?.sentAt ?? 'Not sent'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">
                                            Signed at
                                        </p>
                                        <p className="mt-2 text-lg font-semibold text-slate-950">
                                            {tenancy.lease?.signedAt ?? 'Not signed'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-slate-50 px-4 py-4">
                                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">
                                            Move-in date
                                        </p>
                                        <p className="mt-2 text-lg font-semibold text-slate-950">
                                            {tenancy.moveInDate ?? 'Not completed'}
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="premium-panel">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Resident Documents
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Anything submitted by the applicant or tenant should remain visible from the resident profile after conversion.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3 text-sm">
                                    <span className="rounded-lg bg-indigo-50 px-3 py-1.5 font-medium text-indigo-700">
                                        Documents
                                    </span>
                                    <span className="rounded-lg bg-slate-50 px-3 py-1.5 text-slate-400">
                                        Payment History
                                    </span>
                                    <span className="rounded-lg bg-slate-50 px-3 py-1.5 text-slate-400">
                                        Maintenance Requests
                                    </span>
                                    <span className="rounded-lg bg-slate-50 px-3 py-1.5 text-slate-400">
                                        Notes
                                    </span>
                                </div>

                                {tenancy.documents.leaseDocument ? (
                                    <div className="rounded-xl border border-slate-200 bg-white px-4 py-4">
                                        <p className="font-medium text-slate-900">
                                            {tenancy.documents.leaseDocument.label}
                                        </p>
                                        <p className="mt-1 text-sm text-slate-500">
                                            {tenancy.documents.leaseDocument.filePath}
                                        </p>
                                        {tenancy.documents.leaseDocument.fileUrl ? (
                                            <a
                                                href={tenancy.documents.leaseDocument.fileUrl}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="mt-3 inline-flex items-center gap-2 text-sm font-medium text-slate-900 underline-offset-4 hover:underline"
                                            >
                                                Open lease document
                                                <ExternalLink className="size-4" />
                                            </a>
                                        ) : null}
                                    </div>
                                ) : (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">
                                        No lease document attached yet.
                                    </div>
                                )}

                                {tenancy.documents.applicationDocuments.length === 0 ? (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">
                                        No applicant documents were attached to this file.
                                    </div>
                                ) : (
                                    tenancy.documents.applicationDocuments.map((document) => (
                                        <div key={document.id} className="rounded-xl border border-slate-200 bg-white px-4 py-4">
                                            <div className="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                                                <div>
                                                    <p className="font-medium text-slate-900">
                                                        {document.label || document.type}
                                                    </p>
                                                    <p className="mt-1 text-sm text-slate-500">
                                                        {document.fileName || document.filePath || 'Uploaded file'}
                                                    </p>
                                                    <p className="mt-2 text-xs uppercase tracking-[0.18em] text-slate-500">
                                                        {document.verificationStatus}
                                                    </p>
                                                </div>
                                                {document.fileUrl ? (
                                                    <a
                                                        href={document.fileUrl}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-2 text-sm font-medium text-slate-900 underline-offset-4 hover:underline"
                                                    >
                                                        Open file
                                                        <ExternalLink className="size-4" />
                                                    </a>
                                                ) : null}
                                            </div>
                                        </div>
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card className="premium-panel">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Lease Record
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Keep the lease document and record metadata attached to the resident profile.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {leaseActionError && (
                                    <p className="text-sm text-rose-600">
                                        {leaseActionError}
                                    </p>
                                )}

                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">
                                        Lease status
                                    </span>
                                    <select
                                        value={leaseForm.data.status}
                                        onChange={(event) => leaseForm.setData('status', event.target.value)}
                                        className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                        disabled={!tenancy.actions.canEditLease}
                                    >
                                        <option value="draft">Draft</option>
                                        <option value="pending_signature">Sent</option>
                                        <option value="signed">Signed</option>
                                        <option value="active">Completed</option>
                                        <option value="cancelled">Cancelled</option>
                                    </select>
                                </label>

                                <div className="grid gap-4 md:grid-cols-2">
                                    <label className="grid gap-2">
                                        <span className="text-sm font-medium text-slate-700">
                                            Starts on
                                        </span>
                                        <Input
                                            type="date"
                                            value={leaseForm.data.starts_on}
                                            onChange={(event) => leaseForm.setData('starts_on', event.target.value)}
                                            disabled={!tenancy.actions.canEditLease}
                                        />
                                    </label>
                                    <label className="grid gap-2">
                                        <span className="text-sm font-medium text-slate-700">
                                            Ends on
                                        </span>
                                        <Input
                                            type="date"
                                            value={leaseForm.data.ends_on}
                                            onChange={(event) => leaseForm.setData('ends_on', event.target.value)}
                                            disabled={!tenancy.actions.canEditLease}
                                        />
                                    </label>
                                </div>

                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">
                                        Lease document path
                                    </span>
                                    <div className="flex gap-2">
                                        <Input
                                            value={leaseForm.data.document_path}
                                            onChange={(event) => leaseForm.setData('document_path', event.target.value)}
                                            disabled={!tenancy.actions.canEditLease}
                                        />
                                        <label className="inline-flex cursor-pointer items-center rounded-md border border-slate-300 px-3 text-sm font-medium text-slate-700">
                                            <Upload className="mr-2 size-4" />
                                            Upload
                                            <input type="file" className="hidden" onChange={uploadLeaseDocument} />
                                        </label>
                                    </div>
                                </label>

                                <Button type="button" className="w-full" disabled={!tenancy.actions.canEditLease || leaseForm.processing || uploadingLeaseDoc} onClick={saveLease}>
                                    Save lease record
                                </Button>
                            </CardContent>
                        </Card>

                        <Card className="premium-panel">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Lease Actions
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Move the file from draft to signed without losing clarity around who still needs what.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {leaseActionError && (
                                    <p className="text-sm text-rose-600">
                                        {leaseActionError}
                                    </p>
                                )}

                                <Button
                                    type="button"
                                    className="w-full"
                                    disabled={!tenancy.actions.canSendLease || leaseAction !== null}
                                    onClick={() =>
                                        runLeaseAction(
                                            'send',
                                            `/leasing/tenancies/${tenancy.id}/send-lease`,
                                        )
                                    }
                                >
                                    <FileSignature className="size-4" />
                                    Send lease packet
                                </Button>

                                <Button
                                    type="button"
                                    variant="outline"
                                    className="w-full"
                                    disabled={!tenancy.actions.canMarkSigned || leaseAction !== null}
                                    onClick={() =>
                                        runLeaseAction(
                                            'signed',
                                            `/leasing/tenancies/${tenancy.id}/mark-signed`,
                                        )
                                    }
                                >
                                    <CheckCircle2 className="size-4" />
                                    Mark lease signed
                                </Button>

                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">
                                        Current lease state
                                    </p>
                                    <p className="mt-2">
                                        {tenancy.leaseStatusLabel} for unit {tenancy.unit?.code ?? 'unknown'}.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="premium-panel">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Move-in Activation
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Only signed leases should enter the move-in queue. Completing move-in activates the tenancy and occupies the unit.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">
                                        Move-in date
                                    </span>
                                    <Input
                                        type="date"
                                        value={moveInForm.data.move_in_date}
                                        onChange={(event) =>
                                            moveInForm.setData(
                                                'move_in_date',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>

                                {moveInForm.errors.move_in_date && (
                                    <p className="text-sm text-rose-600">
                                        {moveInForm.errors.move_in_date}
                                    </p>
                                )}

                                <Button
                                    type="button"
                                    className="w-full"
                                    disabled={!tenancy.actions.canCompleteMoveIn || moveInForm.processing}
                                    onClick={completeMoveIn}
                                >
                                    <CalendarDays className="size-4" />
                                    Complete move-in
                                </Button>

                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">
                                        After move-in
                                    </p>
                                    <p className="mt-2">
                                        The lease becomes active, the tenancy becomes active, and the unit moves into occupied inventory.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="premium-gradient border-0 text-white shadow-[0_18px_40px_rgba(47,75,255,0.24)]">
                            <CardHeader>
                                <CardTitle className="text-lg">
                                    Operational Guidance
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm text-slate-200">
                                <div className="flex items-start gap-3 rounded-xl border border-white/10 bg-white/5 p-3">
                                    <FileSignature className="mt-0.5 size-4" />
                                    <p>Use this workspace once the application is approved so lease work does not disappear into generic tenant records.</p>
                                </div>
                                <div className="flex items-start gap-3 rounded-xl border border-white/10 bg-white/5 p-3">
                                    <CalendarDays className="mt-0.5 size-4" />
                                    <p>Signed leases move into a distinct move-in queue so operations can plan keys, onboarding, and occupancy changes.</p>
                                </div>
                                <div className="flex items-start gap-3 rounded-xl border border-white/10 bg-white/5 p-3">
                                    <Users className="mt-0.5 size-4" />
                                    <p>Completing move-in is what turns the resident into an active tenancy and the unit into occupied inventory.</p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}

TenancyShow.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Leases & Move-ins',
            href: '/leasing/tenancies',
        },
    ],
};
