<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PaymentSubmission;
use App\Support\BillingWorkflowMailer;
use App\Support\InvoiceLifecycleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentSubmissionReviewController extends Controller
{
    public function __construct(
        private readonly InvoiceLifecycleManager $invoiceLifecycle,
        private readonly BillingWorkflowMailer $billingMailer,
    ) {}

    public function approve(Request $request, PaymentSubmission $paymentSubmission): RedirectResponse
    {
        $validated = $request->validate([
            'approved_amount' => ['nullable', 'numeric', 'min:0.01'],
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($paymentSubmission, $request, $validated): void {
            $submission = PaymentSubmission::query()
                ->lockForUpdate()
                ->with('invoice.tenancy')
                ->findOrFail($paymentSubmission->id);

            if ($submission->status !== PaymentSubmission::STATUS_SUBMITTED) {
                throw ValidationException::withMessages([
                    'submission' => 'That payment submission has already been reviewed.',
                ]);
            }

            $invoice = Invoice::query()
                ->lockForUpdate()
                ->findOrFail($submission->invoice_id);

            $approvedAmount = (float) ($validated['approved_amount']
                ?? $submission->amount_claimed
                ?? $invoice->outstanding_amount);

            if ($approvedAmount <= 0 || $approvedAmount > (float) $invoice->outstanding_amount) {
                throw ValidationException::withMessages([
                    'approved_amount' => 'Approved amount must be between zero and the outstanding balance.',
                ]);
            }

            $submission->forceFill([
                'status' => PaymentSubmission::STATUS_APPROVED,
                'approved_amount' => round($approvedAmount, 2),
                'reviewed_by' => $request->user()?->id,
                'reviewed_at' => now(),
                'review_notes' => $validated['review_notes'] ?? null,
            ])->save();

            $invoice->forceFill([
                'amount_paid' => round((float) $invoice->amount_paid + $approvedAmount, 2),
            ])->save();

            $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);
            $this->invoiceLifecycle->syncTenancyBalance($invoice->tenancy);
        });

        $paymentSubmission->refresh();
        $this->billingMailer->sendPaymentApproved($paymentSubmission);

        return to_route('billing.invoices.show', $paymentSubmission->invoice_id)->with('toast', [
            'type' => 'success',
            'message' => 'Payment approved and the resident account updated.',
        ]);
    }

    public function decline(Request $request, PaymentSubmission $paymentSubmission): RedirectResponse
    {
        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($paymentSubmission, $request, $validated): void {
            $submission = PaymentSubmission::query()
                ->lockForUpdate()
                ->with('invoice.tenancy')
                ->findOrFail($paymentSubmission->id);

            if ($submission->status !== PaymentSubmission::STATUS_SUBMITTED) {
                throw ValidationException::withMessages([
                    'submission' => 'That payment submission has already been reviewed.',
                ]);
            }

            $invoice = Invoice::query()
                ->lockForUpdate()
                ->findOrFail($submission->invoice_id);

            $submission->forceFill([
                'status' => PaymentSubmission::STATUS_DECLINED,
                'reviewed_by' => $request->user()?->id,
                'reviewed_at' => now(),
                'review_notes' => $validated['review_notes'],
            ])->save();

            $invoice->forceFill([
                'status' => Invoice::STATUS_DECLINED,
            ])->save();

            $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);
            $this->invoiceLifecycle->syncTenancyBalance($invoice->tenancy);
        });

        $paymentSubmission->refresh();
        $this->billingMailer->sendPaymentDeclined($paymentSubmission);

        return to_route('billing.invoices.show', $paymentSubmission->invoice_id)->with('toast', [
            'type' => 'success',
            'message' => 'Payment declined and the resident has been asked to resubmit proof.',
        ]);
    }
}
