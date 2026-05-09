<?php

namespace App\Support;

use App\Models\Tenancy;
use App\Models\TenancyRecurringCharge;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class TenancyBillingProfileManager
{
    public function ensureFor(Tenancy $tenancy): void
    {
        $tenancy->loadMissing([
            'lease:id,rent_amount,starts_on',
            'unit:id,room_type_id,monthly_rent',
            'unit.roomType:id,charges',
        ]);

        $startDate = $tenancy->move_in_date?->toDateString()
            ?? $tenancy->lease?->starts_on?->toDateString()
            ?? now()->toDateString();

        $rentAmount = (float) ($tenancy->lease?->rent_amount
            ?? $tenancy->monthly_rent
            ?? $tenancy->unit?->monthly_rent
            ?? 0);

        if ($rentAmount > 0) {
            $rentCharge = TenancyRecurringCharge::query()->firstOrNew([
                'tenancy_id' => $tenancy->id,
                'code' => 'rent',
            ]);

            $rentCharge->fill([
                'name' => 'Monthly Rent',
                'category' => TenancyRecurringCharge::CATEGORY_RENT,
                'amount' => $rentAmount,
                'billing_frequency' => TenancyRecurringCharge::FREQUENCY_MONTHLY,
                'starts_on' => $startDate,
                'is_mandatory' => true,
                'is_active' => true,
                'sort_order' => 0,
                'source' => 'lease',
                'source_reference' => 'rent',
            ])->save();
        }

        $templateCharges = $this->normalizedTemplateCharges($tenancy);

        foreach ($templateCharges as $index => $templateCharge) {
            $alreadyCopied = TenancyRecurringCharge::query()
                ->where('tenancy_id', $tenancy->id)
                ->where('source', 'room_type_template')
                ->where('source_reference', $templateCharge['source_reference'])
                ->exists();

            if ($alreadyCopied) {
                continue;
            }

            TenancyRecurringCharge::query()->create([
                'tenancy_id' => $tenancy->id,
                'name' => $templateCharge['name'],
                'code' => $templateCharge['code'],
                'category' => $templateCharge['category'],
                'amount' => $templateCharge['amount'],
                'billing_frequency' => TenancyRecurringCharge::FREQUENCY_MONTHLY,
                'starts_on' => $startDate,
                'is_mandatory' => (bool) $templateCharge['is_mandatory'],
                'is_active' => true,
                'sort_order' => $index + 1,
                'source' => 'room_type_template',
                'source_reference' => $templateCharge['source_reference'],
                'notes' => 'Copied from the linked room type template at tenancy level.',
            ]);
        }
    }

    /**
     * @return Collection<int, array{
     *   name: string,
     *   code: string,
     *   category: string,
     *   amount: float,
     *   is_mandatory: bool,
     *   source_reference: string
     * }>
     */
    private function normalizedTemplateCharges(Tenancy $tenancy): Collection
    {
        return collect($tenancy->unit?->roomType?->charges ?? [])
            ->map(function (mixed $charge): ?array {
                if (! is_array($charge)) {
                    return null;
                }

                $name = trim((string) Arr::get($charge, 'label', Arr::get($charge, 'name', '')));
                $amount = Arr::get($charge, 'amount', Arr::get($charge, 'price', Arr::get($charge, 'value')));

                if ($name === '' || ! is_numeric($amount) || (float) $amount <= 0) {
                    return null;
                }

                $category = trim((string) Arr::get($charge, 'category', TenancyRecurringCharge::CATEGORY_OTHER));
                $code = trim((string) Arr::get($charge, 'code', Str::slug($name)));

                if ($code === '') {
                    $code = Str::slug($name);
                }

                return [
                    'name' => $name,
                    'code' => $code,
                    'category' => $category !== '' ? $category : TenancyRecurringCharge::CATEGORY_OTHER,
                    'amount' => round((float) $amount, 2),
                    'is_mandatory' => (bool) Arr::get($charge, 'required', true),
                    'source_reference' => $code,
                ];
            })
            ->filter()
            ->values();
    }
}
