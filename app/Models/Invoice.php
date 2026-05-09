<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_PAID = 'paid';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_VOID = 'void';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenancy_id',
        'property_id',
        'unit_id',
        'invoice_number',
        'resident_name',
        'resident_email',
        'billing_month',
        'billing_period_start',
        'billing_period_end',
        'issued_on',
        'due_on',
        'status',
        'subtotal',
        'total',
        'amount_paid',
        'outstanding_amount',
        'last_emailed_at',
        'paid_at',
        'voided_at',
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
            'billing_month' => 'date',
            'billing_period_start' => 'date',
            'billing_period_end' => 'date',
            'issued_on' => 'date',
            'due_on' => 'date',
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'last_emailed_at' => 'datetime',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(InvoiceLineItem::class);
    }

    public function paymentSubmissions(): HasMany
    {
        return $this->hasMany(PaymentSubmission::class)->latest();
    }

    public function graceDeadline(): ?CarbonInterface
    {
        if (! $this->due_on) {
            return null;
        }

        $graceDays = (int) ($this->tenancy?->billing_grace_days ?? config('billing.default_grace_days', 3));

        return $this->due_on->copy()->addDays($graceDays);
    }

    public function isOverdue(): bool
    {
        if (! $this->graceDeadline()) {
            return false;
        }

        if (in_array($this->status, [self::STATUS_PAID, self::STATUS_VOID, self::STATUS_PENDING_REVIEW], true)) {
            return false;
        }

        return (float) $this->outstanding_amount > 0 && now()->startOfDay()->gt($this->graceDeadline()->startOfDay());
    }

    public function daysOverdue(): int
    {
        if (! $this->isOverdue()) {
            return 0;
        }

        return (int) $this->graceDeadline()->diffInDays(now()->startOfDay());
    }
}
