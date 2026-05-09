import { Head, useForm } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, CreditCard, Upload } from 'lucide-react';
import { ChangeEvent, FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type PublicInvoice = {
    id: number;
    invoiceNumber: string;
    residentName: string;
    billingMonthLabel: string | null;
    status: string;
    statusLabel: string;
    dueOn: string | null;
    isOverdue: boolean;
    daysOverdue: number;
    total: number;
    amountPaid: number;
    outstandingAmount: number;
    hasPendingReview: boolean;
    property: {
        name: string;
        city: string | null;
        province: string | null;
    } | null;
    unit: {
        code: string;
        name: string | null;
    } | null;
    lineItems: Array<{
        id: number;
        label: string;
        description: string | null;
        quantity: number;
        totalAmount: number;
    }>;
};

function money(value: number): string {
    return new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR',
        maximumFractionDigits: 0,
    }).format(value);
}

export default function BillingPublicShow({
    invoice,
    submitUrl,
    support,
}: {
    invoice: PublicInvoice;
    submitUrl: string;
    support: {
        email: string | null;
        name: string | null;
    };
}) {
    const form = useForm({
        submitted_by_name: invoice.residentName ?? '',
        submitted_by_email: '',
        payment_reference: '',
        amount_claimed:
            invoice.outstandingAmount > 0 ? String(invoice.outstandingAmount) : '',
        notes: '',
        files: [] as File[],
    });

    const onFilesChange = (event: ChangeEvent<HTMLInputElement>) => {
        form.setData('files', Array.from(event.target.files ?? []));
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        form.post(submitUrl, {
            preserveScroll: true,
            forceFormData: true,
        });
    };

    const canSubmit = invoice.status !== 'paid' && !invoice.hasPendingReview;

    return (
        <>
            <Head title={`${invoice.invoiceNumber} Payment`} />

            <div className="mx-auto flex min-h-screen w-full max-w-5xl flex-col gap-6 px-4 py-10 md:px-6">
                <div className="space-y-3">
                    <p className="text-sm font-medium uppercase tracking-[0.24em] text-slate-500">
                        Raulfex Billing
                    </p>
                    <h1 className="text-3xl font-semibold tracking-tight text-slate-950 md:text-4xl">
                        Upload proof of payment
                    </h1>
                    <p className="max-w-3xl text-sm leading-6 text-slate-600">
                        This secure page is linked to your rental invoice. Upload your proof of payment and our team will
                        review it from the admin platform.
                    </p>
                </div>

                <div className="grid gap-6 xl:grid-cols-[1.05fr_0.95fr]">
                    <div className="space-y-6">
                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Invoice summary
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Check the billing month, due date, and amount before uploading payment proof.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2">
                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">Invoice</p>
                                    <p className="mt-2">{invoice.invoiceNumber}</p>
                                    <p>{invoice.billingMonthLabel ?? 'Current billing month'}</p>
                                </div>
                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">Property / unit</p>
                                    <p className="mt-2">{invoice.property?.name ?? 'Property'}</p>
                                    <p>{invoice.unit?.code ?? 'Unit pending'}</p>
                                </div>
                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">Due date</p>
                                    <p className="mt-2">{invoice.dueOn ?? 'TBD'}</p>
                                    {invoice.isOverdue && (
                                        <p className="mt-2 text-rose-700">
                                            {invoice.daysOverdue} day{invoice.daysOverdue === 1 ? '' : 's'} overdue
                                        </p>
                                    )}
                                </div>
                                <div className="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-600">
                                    <p className="font-medium text-slate-900">Outstanding amount</p>
                                    <p className="mt-2 text-lg font-semibold text-slate-950">
                                        {money(invoice.outstandingAmount)}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Charge breakdown
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {invoice.lineItems.map((lineItem) => (
                                    <div
                                        key={lineItem.id}
                                        className="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-4"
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
                    </div>

                    <div className="space-y-6">
                        {invoice.status === 'paid' ? (
                            <Card className="border-emerald-200/80 shadow-sm">
                                <CardHeader>
                                    <CardTitle className="text-xl text-slate-950">
                                        Invoice settled
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex items-start gap-3 rounded-xl bg-emerald-50 px-4 py-4 text-sm text-emerald-900">
                                    <CheckCircle2 className="mt-0.5 size-4" />
                                    <p>This invoice is already fully paid. You do not need to upload another proof.</p>
                                </CardContent>
                            </Card>
                        ) : invoice.hasPendingReview ? (
                            <Card className="border-amber-200/80 shadow-sm">
                                <CardHeader>
                                    <CardTitle className="text-xl text-slate-950">
                                        Proof already received
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex items-start gap-3 rounded-xl bg-amber-50 px-4 py-4 text-sm text-amber-900">
                                    <AlertCircle className="mt-0.5 size-4" />
                                    <p>
                                        Your payment proof is already waiting for review. If you need to change anything,
                                        contact {support.name ?? 'our billing team'} at {support.email ?? 'the billing desk'}.
                                    </p>
                                </CardContent>
                            </Card>
                        ) : null}

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl text-slate-950">
                                    Payment proof upload
                                </CardTitle>
                                <CardDescription className="text-slate-600">
                                    Upload a bank proof, EFT confirmation, or deposit slip so our team can approve your payment.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submit} className="space-y-4">
                                    <label className="grid gap-2">
                                        <span className="text-sm font-medium text-slate-700">
                                            Name
                                        </span>
                                        <Input
                                            value={form.data.submitted_by_name}
                                            onChange={(event) =>
                                                form.setData('submitted_by_name', event.target.value)
                                            }
                                            disabled={!canSubmit}
                                        />
                                    </label>

                                    <label className="grid gap-2">
                                        <span className="text-sm font-medium text-slate-700">
                                            Email
                                        </span>
                                        <Input
                                            type="email"
                                            value={form.data.submitted_by_email}
                                            onChange={(event) =>
                                                form.setData('submitted_by_email', event.target.value)
                                            }
                                            placeholder="you@example.com"
                                            disabled={!canSubmit}
                                        />
                                    </label>

                                    <div className="grid gap-4 md:grid-cols-2">
                                        <label className="grid gap-2">
                                            <span className="text-sm font-medium text-slate-700">
                                                Payment reference
                                            </span>
                                            <Input
                                                value={form.data.payment_reference}
                                                onChange={(event) =>
                                                    form.setData('payment_reference', event.target.value)
                                                }
                                                placeholder="Reference or receipt number"
                                                disabled={!canSubmit}
                                            />
                                        </label>

                                        <label className="grid gap-2">
                                            <span className="text-sm font-medium text-slate-700">
                                                Amount paid
                                            </span>
                                            <Input
                                                value={form.data.amount_claimed}
                                                onChange={(event) =>
                                                    form.setData('amount_claimed', event.target.value)
                                                }
                                                disabled={!canSubmit}
                                            />
                                        </label>
                                    </div>

                                    <label className="grid gap-2">
                                        <span className="text-sm font-medium text-slate-700">
                                            Note
                                        </span>
                                        <textarea
                                            value={form.data.notes}
                                            onChange={(event) =>
                                                form.setData('notes', event.target.value)
                                            }
                                            rows={4}
                                            disabled={!canSubmit}
                                            className="min-h-[120px] rounded-md border border-slate-200 px-3 py-2 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus-visible:border-slate-400 disabled:bg-slate-50"
                                            placeholder="Optional note for the billing team"
                                        />
                                    </label>

                                    <label className="grid gap-2">
                                        <span className="text-sm font-medium text-slate-700">
                                            Proof of payment files
                                        </span>
                                        <Input
                                            type="file"
                                            multiple
                                            accept=".pdf,.jpg,.jpeg,.png"
                                            onChange={onFilesChange}
                                            disabled={!canSubmit}
                                        />
                                        <p className="text-xs text-slate-500">
                                            Accepted: PDF, JPG, JPEG, PNG. Up to 5 files.
                                        </p>
                                    </label>

                                    <Button
                                        type="submit"
                                        disabled={form.processing || !canSubmit}
                                        className="w-full bg-slate-950 text-white hover:bg-slate-800"
                                    >
                                        <Upload className="mr-2 size-4" />
                                        {form.processing ? 'Uploading...' : 'Submit proof of payment'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200/80 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-lg text-slate-950">
                                    Need help?
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm text-slate-600">
                                <p>
                                    Billing support:
                                    {' '}
                                    {support.name ?? 'Raulfex Billing'}
                                </p>
                                <p>{support.email ?? 'No support email configured yet.'}</p>
                                <div className="flex items-center gap-2 rounded-xl bg-slate-50 px-4 py-3 text-slate-700">
                                    <CreditCard className="size-4" />
                                    <span>Always keep the payment reference visible on your proof if possible.</span>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}
