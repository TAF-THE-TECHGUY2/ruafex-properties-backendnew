<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Property extends Model
{
    use HasFactory;

    public const LISTING_TYPE_RENT = 'rent';

    public const LISTING_TYPE_SALE = 'sale';

    public const MARKETING_STATUS_DRAFT = 'draft';

    public const MARKETING_STATUS_ACTIVE = 'active';

    public const MARKETING_STATUS_PAUSED = 'paused';

    public const MARKETING_STATUS_ARCHIVED = 'archived';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'property_type',
        'listing_type',
        'marketing_status',
        'is_featured',
        'address_line_1',
        'address_line_2',
        'suburb',
        'city',
        'province',
        'postal_code',
        'country',
        'description',
        'headline',
        'card_image',
        'hero_image',
        'gallery_images',
        'amenities',
        'year_built',
        'parking_bays',
        'agent_name',
        'agent_email',
        'agent_phone',
        'agent_whatsapp',
        'published_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'gallery_images' => 'array',
            'amenities' => 'array',
            'is_featured' => 'boolean',
        ];
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function tenancies(): HasMany
    {
        return $this->hasMany(Tenancy::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
