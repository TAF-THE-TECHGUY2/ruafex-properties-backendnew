import { Head, Link, useForm } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Download, Mail } from 'lucide-react';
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

type InvoiceDetail = {
    id: number;
    invoiceNumber: string;
    residentName: string;
    residentEmail: string | null;
    residentPhone: string | null;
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
    lastEmailedAt: string | null;
    paidAt: string | null;
    paymentLink: string;
    canSendPaymentLink: boolean;
    property: {
        name: string;
        city: string | null;
        province: string | null;
        suburb: string | null;
        addressLine1: string | null;
    } | null;
    unit: {
        code: string;
        name: string | null;
    } | null;
    tenancy: {
        id: number;
        balance: number;
        billingGraceDays: number;
        recurringCharges: Array<{
            id: number;
            name: string;
            category: string;
            amount: number;
            source: string;
            isActive: boolean;
        }>;
    } | null;
    lineItems: Array<{
        id: number;
        label: string;
        description: string | null;
        quantity: number;
        unitAmount: number;
        totalAmount: number;
    }>;
    paymentSubmissions: Array<{
        id: number;
        status: string;
        statusLabel: string;
        submittedByName: string | null;
        submittedByEmail: string | null;
        paymentReference: string | null;
        amountClaimed: number;
        approvedAmount: number;
        notes: string | null;
        submittedAt: string | null;
        reviewedAt: string | null;
        reviewNotes: string | null;
        reviewerName: string | null;
        files: Array<{
            id: number;
            originalName: string;
            mimeType: string | null;
            sizeBytes: number | null;
            downloadHref: string;
        }>;
    }>;
};

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

function invoiceStatusClass(status: string): string {
    switch (status) {
        case 'issued':
            return 'border-slate-200 bg-slate-50 text-slate-700';
        case 'pending_review':
        case 'submitted':
            return 'border-amber-200 bg-amber-50 text-amber-900';
        case 'partial':
            return 'border-cyan-200 bg-cyan-50 text-cyan-900';
        case 'paid':
        case 'approved':
            return 'border-emerald-200 bg-emerald-50 text-emerald-900';
        case 'declined':
            return 'border-rose-200 bg-rose-50 text-rose-900';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700';
    }
}

function PaymentSubmissionReviewCard({
    submission,
    canManage,
}: {
    submission: InvoiceDetail['paymentSubmissions'][number];
    canManage: boolean;
}) {
    const approveForm = useForm({
        approved_amount:
            submission.amountClaimed > 0 ? String(submission.amountClaimed) : '',
        review_notes: '',
    });
    const declineForm = useForm({
        review_notes: submission.reviewNotes ?? '',
    });

    const approve = () => {
        approveForm.patch(`/billing/payment-submissions/${submission.id}/approve`, {
            preserveScroll: true,
        });
    };

    const decline = () => {
        declineForm.patch(`/billing/payment-submissions/${submission.id}/decline`, {
            preserveScroll: true,
        });
    };

    return (
        <Card className="border-slate-200/80 shadow-sm">
            <CardHeader>
                <div className="flex flex-wrap items-center gap-2">
                    <CardTitle className="text-lg text-slate-950">
                        {submission.submittedByName ?? 'Payment submission'}
                    </CardTitle>
                    <Badge
                        variant="outline"
                        className={cn(invoiceStatusClass(submission.status))}
                    >
                        {submission.statusLabel}
                    </Badge>
                </div>
                <CardDescription className="text-slate-600">
                    Submitted {submission.submittedAt ?? 'just now'}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
                <div className="grid gap-3 text-sm text-slate-600 md:grid-cols-2">
                    <div className="rounded-xl bg-slate-50 px-4 py-3">
                        <p className="font-medium text-slate-900">Claimed amount</p>
                        <p>{money(submission.amountClaimed)}</p>
                    </div>
                    <div className="rounded-xl bg-slate-50 px-4 py-3">
                        <p className="font-medium text-slate-900">Reference</p>
                        <p>{submission.paymentReference ?? 'No reference provided'}</p>
                    </div>
                    <div className="rounded-xl bg-slate-50 px-4 py-3">
                        <p className="font-medium text-slate-900">Email</p>
                        <p>{submission.submittedByEmail ?? 'No email provided'}</p>
                    </div>
                    <div className="rounded-xl bg-slate-50 px-4 py-3">
                        <p className="font-medium text-slate-900">Reviewed by</p>
                        <p>{submission.reviewerName ?? 'Not reviewed yet'}</p>
                    </div>
                </div>

                {submission.notes && (
                    <div className="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm text-slate-600">
                        <p className="font-medium text-slate-900">Resident note</p>
                        <p className="mt-2">{submission.notes}</p>
                    </div>
                )}

                {submission.reviewNotes && (
                    <div className="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm text-slate-600">
                        <p className="font-medium text-slate-900">Review note</p>
                        <p className="mt-2">{submission.reviewNotes}</p>
                    </div>
                )}

                <div className="space-y-2">
                    <p className="text-sm font-medium text-slate-900">
                        Uploaded files
                    </p>
                    {submission.files.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-4 text-sm text-slate-600">
                            No files were attached to this submission.
                        </div>
                    ) : (
                        <div className="grid gap-3 md:grid-cols-2">
                            {submission.files.map((file) => (
                                <a
                                    key={file.id}
                                    href={file.downloadHref}
                                    className="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 transition-colors hover:border-slate-300 hover:bg-slate-50"
                                >
                                    <span>{file.originalName}</span>
                                    <Download className="size-4" />
                                </a>
                            ))}
                        </div>
                    )}
                </div>

                {canManage && submission.status === 'submitted' && (
                    <div className="grid gap-4 xl:grid-cols-2">
                        <Card className="border-emerald-200/80 shadow-none">
                            <CardHeader>
                                <CardTitle className="text-base text-slate-950">
                                    Approve payment
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Confirm the amount received and clear the resident balance.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">
                                        Approved amount
                                    </span>
                                    <Input
                                        value={approveForm.data.approved_amount}
                                        onChange={(event) =>
                                            approveForm.setData('approved_amount', event.target.value)
                                        }
                                    />
                                </label>
                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">
                                        Optional note
                                    </span>
                                    <textarea
                                        value={approveForm.data.review_notes}
                                        onChange={(event) =>
                                            approveForm.setData('review_notes', event.target.value)
                                        }
                                        rows={4}
                                        className="min-h-[110px] rounded-md border border-slate-200 px-3 py-2 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus-visible:border-slate-400"
                                    />
                                </label>
                                <Button
                                    type="button"
                                    onClick={approve}
                                    disabled={approveForm.processing}
                                    className="w-full bg-emerald-600 text-white hover:bg-emerald-700"
                                >
                                    <CheckCircle2 className="mr-2 size-4" />
                                    Approve submission
                                </Button>
                            </CardContent>
                        </Card>

                        <Card className="border-rose-200/80 shadow-none">
                            <CardHeader>
                                <CardTitle className="text-base text-slate-950">
                                    Decline submission
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Explain what needs to be corrected before the resident resubmits.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">
                                        Review note
                                    </span>
                                    <textarea
                                        value={declineForm.data.review_notes}
                                        onChange={(event) =>
                                            declineForm.setData('review_notes', event.target.value)
                                        }
                                        rows={5}
                                        className="min-h-[130px] rounded-md border border-slate-200 px-3 py-2 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus-visible:border-slate-400"
                                    />
                                </label>
                                <Button
                                    type="button"
                                    onClick={decline}
                                    disabled={declineForm.processing}
                                    variant="outline"
                                    className="w-full border-rose-300 text-rose-700 hover:bg-rose-50"
                                >
                                    Decline and email resident
                                </Button>
                            </CardContent>
                        </Card>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

export default function BillingInvoiceShow({
    invoice,
    actions,
}: {
    invoice: InvoiceDetail;
    actions: {
        canManage: boolean;
    };
}) {
    const sendLinkForm = useForm({});

    const sendPaymentLink = () => {
        sendLinkForm.patch(`/billing/invoices/${invoice.id}/send-link`, {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title={`${invoice.invoiceNumber} Billing`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <div className="space-y-3">
                        <Link
                            href="/billing/invoices"
                            className="text-sm font-medium text-slate-500 transition-colors hover:text-slate-700"
                        >
                            Back to billing
                        </Link>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-3xl font-semibold tracking-tight text-slate-950">
                                {invoice.invoiceNumber}
                            </h1>
                            <Badge
                                variant="outline"
                                className={cn(invoiceStatusClass(invoice.status))}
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
                        <p className="max-w-3xl text-sm leading-6 text-slate-600">
                            This workspace keeps invoice totals, resident proof uploads, and review decisions together so
                            arrears and approvals stay operationally obvious.
                        </p>
                    </div>

                    <Card className="w-full border-slate-200/80 shadow-sm xl:max-w-md">
                        <CardHeader>
                            <CardTitle className="text-lg text-slate-950">
                                Snapshot
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3 text-sm text-slate-600">
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Resident</span>
                                <span className="font-medium text-slate-900">
                                    {invoice.residentName}
                                </span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Billing month</span>
                                <span className="font-medium text-slate-900">
                                    {invoice.billingMonthLabel ?? 'Not set'}
                                </span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Due date</span>
                                <span className="font-medium text-slate-900">
                                    {invoice.dueOn ?? 'TBD'}
                                </span>
                            </div>
                            <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3">
                                <span>Outstanding</span>
                                <span className="font-medium text-slate-900">
                                    {money(invoice.outstandingAmount)}
                                </span>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-6 xl:grid-cols-[1.1fr_0.9fr]">
                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Resident & Account
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Keep resident billing, property context, and total exposure visible while reviewing payments.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">Resident</p>
                                    <p className="mt-2">{invoice.residentName}</p>
                                    <p>{invoice.residentEmail ?? 'No email provided'}</p>
                                    <p>{invoice.residentPhone ?? 'No phone provided'}</p>
                                </div>
                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">Property / unit</p>
                                    <p className="mt-2">{invoice.property?.name ?? 'Unknown property'}</p>
                                    <p>{invoice.unit?.code ?? 'No unit assigned'}</p>
                                    <p>{invoice.property?.addressLine1 ?? 'No address recorded'}</p>
                                </div>
                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">Account totals</p>
                                    <p className="mt-2">Invoice total: {money(invoice.total)}</p>
                                    <p>Paid so far: {money(invoice.amountPaid)}</p>
                                    <p>Resident balance: {money(invoice.tenancy?.balance ?? invoice.outstandingAmount)}</p>
                                </div>
                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">Workflow</p>
                                    <p className="mt-2">Issued: {invoice.issuedOn ?? 'Not set'}</p>
                                    <p>Last emailed: {invoice.lastEmailedAt ?? 'Never'}</p>
                                    <p>Grace days: {invoice.tenancy?.billingGraceDays ?? 0}</p>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Monthly Charge Breakdown
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Each line item is a frozen snapshot from the tenancy billing profile for this month.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {invoice.lineItems.map((lineItem) => (
                                    <div
                                        key={lineItem.id}
                                        className="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4 md:flex-row md:items-center md:justify-between"
                                    >
                                        <div>
                                            <p className="font-medium text-slate-950">
                                                {lineItem.label}
                                            </p>
                                            {lineItem.description && (
                                                <p className="text-sm text-slate-600">
                                                    {lineItem.description}
                                                </p>
                                            )}
                                        </div>
                                        <p className="font-semibold text-slate-950">
                                            {money(lineItem.totalAmount)}
                                        </p>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Payment Review
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Residents upload proof through the secure link. Staff review it here and either approve or send it back.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {invoice.paymentSubmissions.length === 0 ? (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-sm text-slate-600">
                                        No payment submissions have been uploaded for this invoice yet.
                                    </div>
                                ) : (
                                    invoice.paymentSubmissions.map((submission) => (
                                        <PaymentSubmissionReviewCard
                                            key={submission.id}
                                            submission={submission}
                                            canManage={actions.canManage}
                                        />
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Resident Payment Link
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    This signed link takes the resident straight to the proof-of-payment upload page.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4 text-sm text-slate-600">
                                <div className="rounded-xl bg-slate-50 px-4 py-4">
                                    <p className="font-medium text-slate-900">
                                        Current payment page
                                    </p>
                                    <a
                                        href={invoice.paymentLink}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="mt-2 block break-all text-slate-700 underline-offset-4 hover:underline"
                                    >
                                        {invoice.paymentLink}
                                    </a>
                                </div>
                                {actions.canManage && invoice.canSendPaymentLink && (
                                    <Button
                                        type="button"
                                        onClick={sendPaymentLink}
                                        disabled={sendLinkForm.processing}
                                        className="w-full bg-slate-950 text-white hover:bg-slate-800"
                                    >
                                        <Mail className="mr-2 size-4" />
                                        {sendLinkForm.processing ? 'Sending...' : 'Email payment link'}
                                    </Button>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Recurring Billing Profile
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    This is the tenancy-level snapshot future invoices will keep pulling from.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {invoice.tenancy?.recurringCharges.length ? (
                                    invoice.tenancy.recurringCharges.map((charge) => (
                                        <div
                                            key={charge.id}
                                            className="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-4"
                                        >
                                            <div>
                                                <p className="font-medium text-slate-950">
                                                    {charge.name}
                                                </p>
                                                <p className="text-sm text-slate-600">
                                                    {charge.category}
                                                    {' · '}
                                                    {charge.source}
                                                </p>
                                            </div>
                                            <p className="font-semibold text-slate-950">
                                                {money(charge.amount)}
                                            </p>
                                        </div>
                                    ))
                                ) : (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">
                                        No recurring charges are attached to this tenancy yet.
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {invoice.isOverdue && (
                            <Card className="border-rose-200/80 shadow-sm">
                                <CardHeader>
                                    <CardTitle className="text-xl text-slate-950">
                                        Overdue Risk
                                    </CardTitle>
                                    <CardDescription className="text-slate-600">
                                        This invoice is outside its grace period and still carries a balance.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="flex items-start gap-3 rounded-xl bg-rose-50 px-4 py-4 text-sm text-rose-900">
                                    <AlertCircle className="mt-0.5 size-4" />
                                    <p>
                                        {invoice.residentName} is currently {invoice.daysOverdue} day
                                        {invoice.daysOverdue === 1 ? '' : 's'} overdue with {money(invoice.outstandingAmount)} still open.
                                    </p>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}
