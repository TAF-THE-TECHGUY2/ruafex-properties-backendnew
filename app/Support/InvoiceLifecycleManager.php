<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\PaymentSubmission;
use App\Models\Tenancy;

class InvoiceLifecycleManager
{
    public function refreshInvoice(Invoice $invoice): Invoice
    {
        $invoice->loadMissing('tenancy:id,billing_grace_days');

        $outstandingAmount = max(
            round((float) $invoice->total - (float) $invoice->amount_paid, 2),
            0
        );

        $hasPendingSubmission = $invoice->paymentSubmissions()
            ->where('status', PaymentSubmission::STATUS_SUBMITTED)
            ->exists();

        $status = match (true) {
            $invoice->voided_at !== null || $invoice->status === Invoice::STATUS_VOID => Invoice::STATUS_VOID,
            $outstandingAmount <= 0 => Invoice::STATUS_PAID,
            $hasPendingSubmission => Invoice::STATUS_PENDING_REVIEW,
            (float) $invoice->amount_paid > 0 => Invoice::STATUS_PARTIAL,
            $invoice->status === Invoice::STATUS_DECLINED => Invoice::STATUS_DECLINED,
            default => Invoice::STATUS_ISSUED,
        };

        $updates = [];

        if ((float) $invoice->outstanding_amount !== $outstandingAmount) {
            $updates['outstanding_amount'] = $outstandingAmount;
        }

        if ($invoice->status !== $status) {
            $updates['status'] = $status;
        }

        if ($status === Invoice::STATUS_PAID && $invoice->paid_at === null) {
            $updates['paid_at'] = now();
        }

        if ($status !== Invoice::STATUS_PAID && $invoice->paid_at !== null) {
            $updates['paid_at'] = null;
        }

        if ($updates !== []) {
            $invoice->forceFill($updates)->save();
        }

        return $invoice;
    }

    public function syncTenancyBalance(Tenancy $tenancy): void
    {
        $balance = (float) Invoice::query()
            ->where('tenancy_id', $tenancy->id)
            ->where('status', '!=', Invoice::STATUS_VOID)
            ->sum('outstanding_amount');

        if ((float) $tenancy->balance !== $balance) {
            $tenancy->forceFill([
                'balance' => $balance,
            ])->save();
        }
    }
}
