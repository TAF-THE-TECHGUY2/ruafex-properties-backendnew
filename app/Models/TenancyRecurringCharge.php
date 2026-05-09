<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenancyRecurringCharge extends Model
{
    use HasFactory;

    public const CATEGORY_RENT = 'rent';

    public const CATEGORY_PARKING = 'parking';

    public const CATEGORY_UTILITY = 'utility';

    public const CATEGORY_SERVICE = 'service';

    public const CATEGORY_FEE = 'fee';

    public const CATEGORY_OTHER = 'other';

    public const FREQUENCY_MONTHLY = 'monthly';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenancy_id',
        'name',
        'code',
        'category',
        'amount',
        'billing_frequency',
        'starts_on',
        'ends_on',
        'is_mandatory',
        'is_active',
        'sort_order',
        'source',
        'source_reference',
        'notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_mandatory' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class);
    }

    public function invoiceLineItems(): HasMany
    {
        return $this->hasMany(InvoiceLineItem::class, 'recurring_charge_id');
    }
}
