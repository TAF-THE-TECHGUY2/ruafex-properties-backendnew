<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Tenancy;
use App\Models\TenancyRecurringCharge;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MonthlyInvoiceGenerator
{
    public function __construct(
        private readonly TenancyBillingProfileManager $billingProfiles,
        private readonly InvoiceLifecycleManager $invoiceLifecycle,
    ) {}

    /**
     * @return Collection<int, Invoice>
     */
    public function generateForMonth(CarbonInterface|string $month): Collection
    {
        $billingMonth = CarbonImmutable::parse($month)->startOfMonth();
        $periodStart = $billingMonth->startOfMonth();
        $periodEnd = $billingMonth->endOfMonth();

        $tenancies = Tenancy::query()
            ->with([
                'lease:id,rent_amount,starts_on',
                'unit:id,property_id,room_type_id,code,name,monthly_rent',
                'unit.roomType:id,charges',
                'property:id,name',
            ])
            ->whereIn('status', [Tenancy::STATUS_ACTIVE, Tenancy::STATUS_NOTICE_GIVEN])
            ->where(function ($query) use ($periodEnd) {
                $query
                    ->whereNull('move_in_date')
                    ->orWhereDate('move_in_date', '<=', $periodEnd->toDateString());
            })
            ->where(function ($query) use ($periodStart) {
                $query
                    ->whereNull('move_out_date')
                    ->orWhereDate('move_out_date', '>=', $periodStart->toDateString());
            })
            ->orderBy('property_id')
            ->orderBy('unit_id')
            ->get();

        $createdInvoices = collect();

        DB::transaction(function () use ($tenancies, $billingMonth, $periodStart, $periodEnd, $createdInvoices): void {
            foreach ($tenancies as $tenancy) {
                $this->billingProfiles->ensureFor($tenancy);

                $existingInvoice = Invoice::query()
                    ->where('tenancy_id', $tenancy->id)
                    ->whereDate('billing_month', $billingMonth->toDateString())
                    ->first();

                if ($existingInvoice) {
                    $this->invoiceLifecycle->refreshInvoice($existingInvoice);
                    $this->invoiceLifecycle->syncTenancyBalance($tenancy);
                    continue;
                }

                $charges = TenancyRecurringCharge::query()
                    ->where('tenancy_id', $tenancy->id)
                    ->where('is_active', true)
                    ->where('billing_frequency', TenancyRecurringCharge::FREQUENCY_MONTHLY)
                    ->where(function ($query) use ($periodEnd) {
                        $query
                            ->whereNull('starts_on')
                            ->orWhereDate('starts_on', '<=', $periodEnd->toDateString());
                    })
                    ->where(function ($query) use ($periodStart) {
                        $query
                            ->whereNull('ends_on')
                            ->orWhereDate('ends_on', '>=', $periodStart->toDateString());
                    })
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();

                if ($charges->isEmpty()) {
                    continue;
                }

                $subtotal = round((float) $charges->sum('amount'), 2);

                $invoice = Invoice::query()->create([
                    'tenancy_id' => $tenancy->id,
                    'property_id' => $tenancy->property_id,
                    'unit_id' => $tenancy->unit_id,
                    'invoice_number' => $this->invoiceNumber($billingMonth, $tenancy),
                    'resident_name' => $tenancy->resident_name,
                    'resident_email' => $tenancy->resident_email,
                    'billing_month' => $billingMonth->toDateString(),
                    'billing_period_start' => $periodStart->toDateString(),
                    'billing_period_end' => $periodEnd->toDateString(),
                    'issued_on' => now()->toDateString(),
                    'due_on' => $this->dueDateForMonth($billingMonth, $tenancy),
                    'status' => Invoice::STATUS_ISSUED,
                    'subtotal' => $subtotal,
                    'total' => $subtotal,
                    'amount_paid' => 0,
                    'outstanding_amount' => $subtotal,
                ]);

                foreach ($charges as $index => $charge) {
                    $invoice->lineItems()->create([
                        'recurring_charge_id' => $charge->id,
                        'item_type' => 'recurring_charge',
                        'label' => $charge->name,
                        'description' => $charge->notes,
                        'quantity' => 1,
                        'unit_amount' => $charge->amount,
                        'total_amount' => $charge->amount,
                        'sort_order' => $index,
                    ]);
                }

                $createdInvoices->push($this->invoiceLifecycle->refreshInvoice(
                    $invoice->fresh(['tenancy:id,billing_grace_days']),
                ));

                $this->invoiceLifecycle->syncTenancyBalance($tenancy);
            }
        });

        return $createdInvoices;
    }

    private function dueDateForMonth(CarbonImmutable $billingMonth, Tenancy $tenancy): string
    {
        $dayOfMonth = max(1, min((int) $tenancy->billing_day_of_month, $billingMonth->daysInMonth));

        return $billingMonth->day($dayOfMonth)->toDateString();
    }

    private function invoiceNumber(CarbonImmutable $billingMonth, Tenancy $tenancy): string
    {
        return sprintf('INV-%s-T%04d', $billingMonth->format('Ym'), $tenancy->id);
    }
}
