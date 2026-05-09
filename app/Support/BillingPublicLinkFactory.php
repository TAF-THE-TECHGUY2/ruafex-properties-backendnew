<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Support\Facades\URL;

class BillingPublicLinkFactory
{
    public function paymentPage(Invoice $invoice): string
    {
        return URL::temporarySignedRoute(
            'billing.public.show',
            now()->addDays((int) config('billing.public_payment_link_expires_days', 30)),
            ['invoice' => $invoice->id],
        );
    }

    public function paymentSubmit(Invoice $invoice): string
    {
        return URL::temporarySignedRoute(
            'billing.public.store',
            now()->addDays((int) config('billing.public_payment_link_expires_days', 30)),
            ['invoice' => $invoice->id],
        );
    }
}
