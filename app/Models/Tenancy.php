<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenancy extends Model
{
    use HasFactory;

    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_NOTICE_GIVEN = 'notice_given';

    public const STATUS_VACATED = 'vacated';

    public const STATUS_ARCHIVED = 'archived';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'lease_id',
        'property_id',
        'unit_id',
        'resident_user_id',
        'resident_name',
        'resident_email',
        'resident_phone',
        'status',
        'move_in_date',
        'move_out_date',
        'billing_day_of_month',
        'billing_grace_days',
        'notice_given_at',
        'monthly_rent',
        'deposit_held',
        'balance',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'move_in_date' => 'date',
            'move_out_date' => 'date',
            'billing_day_of_month' => 'integer',
            'billing_grace_days' => 'integer',
            'notice_given_at' => 'datetime',
            'monthly_rent' => 'decimal:2',
            'deposit_held' => 'decimal:2',
            'balance' => 'decimal:2',
        ];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function residentUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resident_user_id');
    }

    public function recurringCharges(): HasMany
    {
        return $this->hasMany(TenancyRecurringCharge::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->latest('billing_month');
    }
}
