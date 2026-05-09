<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PaymentSubmission;
use App\Support\BillingPublicLinkFactory;
use App\Support\BillingWorkflowMailer;
use App\Support\InvoiceLifecycleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PublicInvoicePaymentController extends Controller
{
    public function __construct(
        private readonly BillingPublicLinkFactory $linkFactory,
        private readonly BillingWorkflowMailer $billingMailer,
        private readonly InvoiceLifecycleManager $invoiceLifecycle,
    ) {}

    public function show(Request $request, Invoice $invoice): Response
    {
        $invoice->load([
            'tenancy:id,billing_grace_days',
            'property:id,name,city,province',
            'unit:id,code,name',
            'lineItems:id,invoice_id,label,description,quantity,total_amount',
            'paymentSubmissions:id,invoice_id,status,submitted_at',
        ]);

        $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);

        return Inertia::render('billing-public/show', [
            'invoice' => [
                'id' => $invoice->id,
                'invoiceNumber' => $invoice->invoice_number,
                'residentName' => $invoice->resident_name,
                'billingMonthLabel' => optional($invoice->billing_month)->format('F Y'),
                'status' => $invoice->status,
                'statusLabel' => ucfirst(str_replace('_', ' ', $invoice->status)),
                'dueOn' => optional($invoice->due_on)->toDateString(),
                'isOverdue' => $invoice->isOverdue(),
                'daysOverdue' => $invoice->daysOverdue(),
                'total' => (float) $invoice->total,
                'amountPaid' => (float) $invoice->amount_paid,
                'outstandingAmount' => (float) $invoice->outstanding_amount,
                'hasPendingReview' => $invoice->paymentSubmissions->contains('status', PaymentSubmission::STATUS_SUBMITTED),
                'property' => $invoice->property
                    ? [
                        'name' => $invoice->property->name,
                        'city' => $invoice->property->city,
                        'province' => $invoice->property->province,
                    ]
                    : null,
                'unit' => $invoice->unit
                    ? [
                        'code' => $invoice->unit->code,
                        'name' => $invoice->unit->name,
                    ]
                    : null,
                'lineItems' => $invoice->lineItems->map(fn ($lineItem) => [
                    'id' => $lineItem->id,
                    'label' => $lineItem->label,
                    'description' => $lineItem->description,
                    'quantity' => (float) $lineItem->quantity,
                    'totalAmount' => (float) $lineItem->total_amount,
                ])->values(),
            ],
            'submitUrl' => $this->linkFactory->paymentSubmit($invoice),
            'support' => [
                'email' => config('billing.support.email'),
                'name' => config('billing.support.name'),
            ],
        ]);
    }

    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'submitted_by_name' => ['required', 'string', 'max:120'],
            'submitted_by_email' => ['required', 'email:rfc', 'max:255'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'amount_claimed' => ['nullable', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'files' => ['required', 'array', 'min:1', 'max:5'],
            'files.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $invoice->loadMissing('tenancy:id,billing_grace_days');
        $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);

        if ($invoice->status === Invoice::STATUS_PAID) {
            throw ValidationException::withMessages([
                'files' => 'That invoice has already been settled.',
            ]);
        }

        if ($invoice->paymentSubmissions()->where('status', PaymentSubmission::STATUS_SUBMITTED)->exists()) {
            throw ValidationException::withMessages([
                'files' => 'A payment proof is already waiting for review for this invoice.',
            ]);
        }

        $submission = null;

        DB::transaction(function () use ($validated, $invoice, &$submission): void {
            $submission = PaymentSubmission::query()->create([
                'invoice_id' => $invoice->id,
                'submitted_by_name' => $validated['submitted_by_name'],
                'submitted_by_email' => $validated['submitted_by_email'],
                'payment_reference' => $validated['payment_reference'] ?? null,
                'amount_claimed' => $validated['amount_claimed'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => PaymentSubmission::STATUS_SUBMITTED,
                'submitted_at' => now(),
            ]);

            foreach ($validated['files'] as $file) {
                $path = $file->storeAs(
                    "billing/invoices/{$invoice->id}/submissions",
                    Str::uuid()->toString().'.'.$file->getClientOriginalExtension(),
                    'public',
                );

                $submission->files()->create([
                    'file_path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
            }

            $invoice->forceFill([
                'status' => Invoice::STATUS_PENDING_REVIEW,
            ])->save();

            $this->invoiceLifecycle->refreshInvoice($invoice);
            $this->invoiceLifecycle->syncTenancyBalance($invoice->tenancy);
        });

        if ($submission) {
            $submission->loadMissing([
                'invoice:id,invoice_number,resident_name,resident_email,billing_month,due_on,total,outstanding_amount,property_id,unit_id',
                'invoice.property:id,name',
                'invoice.unit:id,code,name',
            ]);

            $this->billingMailer->sendPaymentSubmissionReceived($submission);
            $this->billingMailer->sendNewPaymentSubmissionAlert($submission);
        }

        return redirect($this->linkFactory->paymentPage($invoice))->with('toast', [
            'type' => 'success',
            'message' => 'Proof of payment received. Our team will review it shortly.',
        ]);
    }
}
