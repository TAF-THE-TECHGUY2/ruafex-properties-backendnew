<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Application extends Model
{
    use HasFactory;

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_DOCS_REQUIRED = 'docs_required';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_LEASE_PENDING = 'lease_pending';

    public const STATUS_READY_FOR_MOVE_IN = 'ready_for_move_in';

    public const STATUS_CONVERTED = 'converted';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'reference',
        'property_id',
        'unit_id',
        'assigned_agent_id',
        'full_name',
        'email',
        'phone',
        'desired_move_in_date',
        'source',
        'message',
        'status',
        'reviewed_by',
        'reviewed_at',
        'approved_by',
        'approved_at',
        'declined_at',
        'decline_reason',
        'internal_notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'desired_move_in_date' => 'date',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'declined_at' => 'datetime',
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function statusOptions(): array
    {
        return [
            ['value' => self::STATUS_SUBMITTED, 'label' => 'Submitted'],
            ['value' => self::STATUS_DOCS_REQUIRED, 'label' => 'Docs Required'],
            ['value' => self::STATUS_UNDER_REVIEW, 'label' => 'Under Review'],
            ['value' => self::STATUS_APPROVED, 'label' => 'Approved'],
            ['value' => self::STATUS_DECLINED, 'label' => 'Declined'],
            ['value' => self::STATUS_LEASE_PENDING, 'label' => 'Lease Pending'],
            ['value' => self::STATUS_READY_FOR_MOVE_IN, 'label' => 'Ready For Move In'],
            ['value' => self::STATUS_CONVERTED, 'label' => 'Converted'],
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_agent_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }

    public function lease(): HasOne
    {
        return $this->hasOne(Lease::class);
    }
}
