<?php

namespace App\Http\Controllers\Leasing;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Unit;
use App\Support\PropertyPublicPayloadFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PropertyController extends Controller
{
    public function __construct(
        private readonly PropertyPublicPayloadFactory $publicPayloads,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Property::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in([
                Property::MARKETING_STATUS_DRAFT,
                Property::MARKETING_STATUS_ACTIVE,
                Property::MARKETING_STATUS_PAUSED,
                Property::MARKETING_STATUS_ARCHIVED,
            ])],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;

        $properties = Property::query()
            ->withCount([
                'units',
                'units as vacant_units_count' => fn ($query) => $query->where('status', Unit::STATUS_VACANT),
            ])
            ->with([
                'units:id,property_id,status',
            ])
            ->withMin('units', 'monthly_rent')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('suburb', 'like', "%{$search}%");
                });
            })
            ->when($status, fn ($query) => $query->where('marketing_status', $status))
            ->orderByRaw("case when marketing_status = 'active' then 0 when marketing_status = 'paused' then 1 else 2 end")
            ->orderByDesc('published_at')
            ->orderBy('name')
            ->get();

        $summary = Property::query()->get(['marketing_status']);
        $serialized = $properties->map(fn (Property $property) => $this->serializeListItem($property))->values();

        return Inertia::render('leasing/properties/index', [
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'statusOptions' => [
                ['value' => Property::MARKETING_STATUS_ACTIVE, 'label' => 'Live'],
                ['value' => Property::MARKETING_STATUS_DRAFT, 'label' => 'Draft'],
                ['value' => Property::MARKETING_STATUS_PAUSED, 'label' => 'Paused'],
                ['value' => Property::MARKETING_STATUS_ARCHIVED, 'label' => 'Archived'],
            ],
            'summary' => [
                'all' => $summary->count(),
                'live' => $summary->where('marketing_status', Property::MARKETING_STATUS_ACTIVE)->count(),
                'draft' => $summary->where('marketing_status', Property::MARKETING_STATUS_DRAFT)->count(),
                'paused' => $summary->where('marketing_status', Property::MARKETING_STATUS_PAUSED)->count(),
                'readyToPublish' => $serialized->where('publishable', true)
                    ->where('marketingStatus', '!=', Property::MARKETING_STATUS_ACTIVE)
                    ->count(),
                'needsAttention' => $serialized->filter(fn (array $property) => count($property['blockers']) > 0)->count(),
            ],
            'sections' => [
                'needsAttention' => $serialized
                    ->filter(fn (array $property) => count($property['blockers']) > 0)
                    ->take(4)
                    ->values(),
                'readyToPublish' => $serialized
                    ->where('publishable', true)
                    ->where('marketingStatus', '!=', Property::MARKETING_STATUS_ACTIVE)
                    ->take(4)
                    ->values(),
                'liveNow' => $serialized
                    ->where('marketingStatus', Property::MARKETING_STATUS_ACTIVE)
                    ->take(4)
                    ->values(),
            ],
            'properties' => $serialized,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Property::class);

        $property = new Property([
            'property_type' => 'residential',
            'listing_type' => Property::LISTING_TYPE_RENT,
            'marketing_status' => Property::MARKETING_STATUS_DRAFT,
            'country' => 'South Africa',
            'gallery_images' => [],
            'amenities' => [],
            'is_featured' => false,
        ]);
        $property->setRelation('units', collect());

        return Inertia::render('leasing/properties/edit', [
            'mode' => 'create',
            'property' => $this->serializeForm($property),
            'statusOptions' => [
                ['value' => Property::MARKETING_STATUS_DRAFT, 'label' => 'Drafting'],
                ['value' => Property::MARKETING_STATUS_ACTIVE, 'label' => 'Published'],
                ['value' => Property::MARKETING_STATUS_PAUSED, 'label' => 'Paused'],
                ['value' => Property::MARKETING_STATUS_ARCHIVED, 'label' => 'Archived'],
            ],
            'listingTypeOptions' => [
                ['value' => Property::LISTING_TYPE_RENT, 'label' => 'Rent'],
                ['value' => Property::LISTING_TYPE_SALE, 'label' => 'Sale'],
            ],
            'unitSummary' => [
                'total' => 0,
                'vacant' => 0,
                'reserved' => 0,
                'occupied' => 0,
            ],
            'workflow' => $this->serializeWorkflow($property),
            'publicPreview' => $this->publicPayloads->make($property, detailed: true),
            'units' => [],
        ]);
    }

    public function edit(Property $property): Response
    {
        $this->authorize('view', $property);

        $property->load([
            'units:id,property_id,code,name,status,bedrooms,bathrooms,area_sqm,monthly_rent,available_from',
        ]);

        $units = $property->units->sortBy('code')->values();

        return Inertia::render('leasing/properties/edit', [
            'mode' => 'edit',
            'property' => $this->serializeForm($property),
            'statusOptions' => [
                ['value' => Property::MARKETING_STATUS_DRAFT, 'label' => 'Drafting'],
                ['value' => Property::MARKETING_STATUS_ACTIVE, 'label' => 'Published'],
                ['value' => Property::MARKETING_STATUS_PAUSED, 'label' => 'Paused'],
                ['value' => Property::MARKETING_STATUS_ARCHIVED, 'label' => 'Archived'],
            ],
            'listingTypeOptions' => [
                ['value' => Property::LISTING_TYPE_RENT, 'label' => 'Rent'],
                ['value' => Property::LISTING_TYPE_SALE, 'label' => 'Sale'],
            ],
            'unitSummary' => [
                'total' => $units->count(),
                'vacant' => $units->where('status', Unit::STATUS_VACANT)->count(),
                'reserved' => $units->where('status', Unit::STATUS_RESERVED)->count(),
                'occupied' => $units->where('status', Unit::STATUS_OCCUPIED)->count(),
            ],
            'workflow' => $this->serializeWorkflow($property),
            'publicPreview' => $this->publicPayloads->make($property, detailed: true),
            'units' => $units->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'code' => $unit->code,
                'name' => $unit->name ?: $unit->code,
                'status' => $unit->status,
                'beds' => (int) $unit->bedrooms,
                'baths' => (int) $unit->bathrooms,
                'areaSqm' => (float) ($unit->area_sqm ?? 0),
                'rent' => (float) ($unit->monthly_rent ?? 0),
                'availableFrom' => optional($unit->available_from)->toDateString(),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Property::class);

        $validated = $request->validate($this->propertyRules());

        $property = Property::query()->create($this->propertyPayload($validated));

        return to_route('leasing.properties.edit', $property)->with('toast', [
            'type' => 'success',
            'message' => 'Property created.',
        ]);
    }

    public function preview(Property $property): Response
    {
        $this->authorize('view', $property);

        $property->load([
            'units:id,property_id,code,name,status,bedrooms,bathrooms,area_sqm,monthly_rent,available_from',
        ]);

        return Inertia::render('leasing/properties/preview', [
            'property' => $this->serializeForm($property),
            'workflow' => $this->serializeWorkflow($property),
            'publicPreview' => $this->publicPayloads->make($property, detailed: true),
        ]);
    }

    public function update(Request $request, Property $property): RedirectResponse
    {
        $this->authorize('update', $property);

        $validated = $request->validate($this->propertyRules($property));

        $property->forceFill($this->propertyPayload($validated, $property))->save();

        return to_route('leasing.properties.edit', $property)->with('toast', [
            'type' => 'success',
            'message' => 'Property workspace updated.',
        ]);
    }

    public function destroy(Property $property): RedirectResponse
    {
        $this->authorize('delete', $property);

        $property->loadCount(['units', 'applications', 'leases', 'tenancies', 'invoices']);

        if (
            $property->units_count > 0
            || $property->applications_count > 0
            || $property->leases_count > 0
            || $property->tenancies_count > 0
            || $property->invoices_count > 0
        ) {
            throw ValidationException::withMessages([
                'property' => 'This property still has linked units, applications, leases, tenants, or invoices. Archive it instead of deleting it.',
            ]);
        }

        $property->delete();

        return to_route('leasing.properties.index')->with('toast', [
            'type' => 'warning',
            'message' => 'Property deleted.',
        ]);
    }

    public function publish(Property $property): RedirectResponse
    {
        $workflow = $this->publishingChecklist($property);

        if (! $workflow['canPublish']) {
            throw ValidationException::withMessages([
                'property' => 'This property is not ready to publish yet. Clear the publishing blockers first.',
            ]);
        }

        $property->forceFill([
            'marketing_status' => Property::MARKETING_STATUS_ACTIVE,
            'published_at' => $property->published_at ?? now(),
        ])->save();

        return to_route('leasing.properties.edit', $property)->with('toast', [
            'type' => 'success',
            'message' => 'Property published. The public Raulfex site now reads from this listing.',
        ]);
    }

    public function pause(Property $property): RedirectResponse
    {
        $property->forceFill([
            'marketing_status' => Property::MARKETING_STATUS_PAUSED,
        ])->save();

        return to_route('leasing.properties.edit', $property)->with('toast', [
            'type' => 'success',
            'message' => 'Property paused and hidden from the public site.',
        ]);
    }

    public function moveToDraft(Property $property): RedirectResponse
    {
        $property->forceFill([
            'marketing_status' => Property::MARKETING_STATUS_DRAFT,
            'published_at' => null,
        ])->save();

        return to_route('leasing.properties.edit', $property)->with('toast', [
            'type' => 'success',
            'message' => 'Property moved back to draft.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeListItem(Property $property): array
    {
        $workflow = $this->publishingChecklist($property);
        $preview = $this->publicPayloads->make($property);

        return [
            'id' => $property->id,
            'name' => $property->name,
            'slug' => $property->slug,
            'headline' => $property->headline,
            'city' => $property->city,
            'province' => $property->province,
            'listingType' => $property->listing_type,
            'listingTypeLabel' => $property->listing_type === Property::LISTING_TYPE_SALE ? 'Sale' : 'Rent',
            'marketingStatus' => $property->marketing_status,
            'marketingStatusLabel' => $this->marketingStatusLabel($property->marketing_status),
            'isFeatured' => (bool) $property->is_featured,
            'publishedAt' => optional($property->published_at)->toDateString(),
            'createdAt' => optional($property->created_at)->toDateString(),
            'unitsCount' => (int) ($property->units_count ?? 0),
            'vacantUnitsCount' => (int) ($property->vacant_units_count ?? 0),
            'fromRent' => (float) ($property->units_min_monthly_rent ?? 0),
            'image' => $preview['image'],
            'readinessScore' => $workflow['readinessScore'],
            'publishable' => $workflow['canPublish'],
            'blockers' => $workflow['blockers'],
            'nextAction' => $workflow['nextAction'],
            'previewLink' => route('leasing.properties.preview', $property),
            'publicUrl' => $workflow['publicUrl'],
            'editLink' => route('leasing.properties.edit', $property),
            'canDelete' => (int) ($property->units_count ?? 0) === 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeForm(Property $property): array
    {
        $preview = $this->publicPayloads->make($property);

        return [
            'id' => $property->exists ? $property->id : null,
            'name' => $property->name ?? '',
            'slug' => $property->slug ?? '',
            'propertyType' => $property->property_type ?? 'residential',
            'listingType' => $property->listing_type ?? Property::LISTING_TYPE_RENT,
            'marketingStatus' => $property->marketing_status ?? Property::MARKETING_STATUS_DRAFT,
            'isFeatured' => (bool) $property->is_featured,
            'addressLine1' => $property->address_line_1 ?? '',
            'addressLine2' => $property->address_line_2 ?? '',
            'suburb' => $property->suburb ?? '',
            'city' => $property->city ?? '',
            'province' => $property->province ?? '',
            'postalCode' => $property->postal_code ?? '',
            'country' => $property->country ?? 'South Africa',
            'description' => $property->description ?? '',
            'headline' => $property->headline ?? '',
            'cardImage' => $property->card_image ?? '',
            'heroImage' => $property->hero_image ?? '',
            'galleryImages' => $this->cleanStringArray($property->gallery_images ?? []),
            'amenities' => $this->cleanStringArray($property->amenities ?? []),
            'yearBuilt' => $property->year_built ? (string) $property->year_built : '',
            'parkingBays' => $property->parking_bays ? (string) $property->parking_bays : '',
            'agentName' => $property->agent_name ?? '',
            'agentEmail' => $property->agent_email ?? '',
            'agentPhone' => $property->agent_phone ?? '',
            'agentWhatsapp' => $property->agent_whatsapp ?? '',
            'publishedAt' => optional($property->published_at)->format('Y-m-d') ?? '',
            'imagePreview' => $preview['image'],
            'heroPreview' => $preview['heroImage'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeWorkflow(Property $property): array
    {
        $workflow = $this->publishingChecklist($property);

        return [
            'statusLabel' => $this->marketingStatusLabel($property->marketing_status),
            'readinessScore' => $workflow['readinessScore'],
            'completionSummary' => "{$workflow['completedChecks']}/{$workflow['totalChecks']} publish checks complete",
            'canPublish' => $workflow['canPublish'],
            'blockers' => $workflow['blockers'],
            'nextAction' => $workflow['nextAction'],
            'previewUrl' => $property->exists ? route('leasing.properties.preview', $property) : null,
            'publicUrl' => $workflow['publicUrl'],
            'isLive' => $property->marketing_status === Property::MARKETING_STATUS_ACTIVE,
            'checklist' => $workflow['checklist'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function propertyPayload(array $validated, ?Property $property = null): array
    {
        $marketingStatus = $validated['marketing_status'];
        $publishedAtInput = $validated['published_at'] ?? null;

        return [
            'name' => trim($validated['name']),
            'slug' => trim($validated['slug']),
            'property_type' => trim($validated['property_type']),
            'listing_type' => $validated['listing_type'],
            'marketing_status' => $marketingStatus,
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'address_line_1' => trim($validated['address_line_1']),
            'address_line_2' => $this->nullableString($validated['address_line_2'] ?? null),
            'suburb' => $this->nullableString($validated['suburb'] ?? null),
            'city' => trim($validated['city']),
            'province' => $this->nullableString($validated['province'] ?? null),
            'postal_code' => $this->nullableString($validated['postal_code'] ?? null),
            'country' => trim($validated['country']),
            'description' => $this->nullableString($validated['description'] ?? null),
            'headline' => $this->nullableString($validated['headline'] ?? null),
            'card_image' => $this->nullableString($validated['card_image'] ?? null),
            'hero_image' => $this->nullableString($validated['hero_image'] ?? null),
            'gallery_images' => $this->cleanStringArray($validated['gallery_images'] ?? []),
            'amenities' => $this->cleanStringArray($validated['amenities'] ?? []),
            'year_built' => $validated['year_built'] ?? null,
            'parking_bays' => $validated['parking_bays'] ?? null,
            'agent_name' => $this->nullableString($validated['agent_name'] ?? null),
            'agent_email' => $this->nullableString($validated['agent_email'] ?? null),
            'agent_phone' => $this->nullableString($validated['agent_phone'] ?? null),
            'agent_whatsapp' => $this->nullableString($validated['agent_whatsapp'] ?? null),
            'published_at' => $marketingStatus === Property::MARKETING_STATUS_ACTIVE
                ? ($publishedAtInput ? Carbon::parse($publishedAtInput) : ($property?->published_at ?? now()))
                : ($publishedAtInput ? Carbon::parse($publishedAtInput) : null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function propertyRules(?Property $property = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('properties', 'slug')->ignore($property?->id),
            ],
            'property_type' => ['required', 'string', 'max:80'],
            'listing_type' => ['required', Rule::in([
                Property::LISTING_TYPE_RENT,
                Property::LISTING_TYPE_SALE,
            ])],
            'marketing_status' => ['required', Rule::in([
                Property::MARKETING_STATUS_DRAFT,
                Property::MARKETING_STATUS_ACTIVE,
                Property::MARKETING_STATUS_PAUSED,
                Property::MARKETING_STATUS_ARCHIVED,
            ])],
            'is_featured' => ['nullable', 'boolean'],
            'address_line_1' => ['required', 'string', 'max:180'],
            'address_line_2' => ['nullable', 'string', 'max:180'],
            'suburb' => ['nullable', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'country' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'headline' => ['nullable', 'string', 'max:180'],
            'card_image' => ['nullable', 'string', 'max:2048'],
            'hero_image' => ['nullable', 'string', 'max:2048'],
            'gallery_images' => ['nullable', 'array', 'max:16'],
            'gallery_images.*' => ['string', 'max:2048'],
            'amenities' => ['nullable', 'array', 'max:24'],
            'amenities.*' => ['string', 'max:80'],
            'year_built' => ['nullable', 'integer', 'min:1800', 'max:'.(date('Y') + 2)],
            'parking_bays' => ['nullable', 'integer', 'min:0', 'max:500'],
            'agent_name' => ['nullable', 'string', 'max:120'],
            'agent_email' => ['nullable', 'email:rfc', 'max:120'],
            'agent_phone' => ['nullable', 'string', 'max:60'],
            'agent_whatsapp' => ['nullable', 'string', 'max:60'],
            'published_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array{
     *   readinessScore: int,
     *   canPublish: bool,
     *   blockers: array<int, string>,
     *   checklist: array<int, array{label: string, completed: bool, help: string}>,
     *   completedChecks: int,
     *   totalChecks: int,
     *   nextAction: string,
     *   publicUrl: string|null
     * }
     */
    private function publishingChecklist(Property $property): array
    {
        $property->loadMissing('units:id,property_id,status');

        $hasCopy = filled($property->headline) && filled($property->description);
        $hasImage = filled($property->hero_image) || filled($property->card_image);
        $hasLocation = filled($property->address_line_1) && filled($property->city);
        $hasContact = filled($property->agent_name) && (filled($property->agent_email) || filled($property->agent_phone));
        $hasUnits = $property->units->isNotEmpty();
        $hasAmenities = count($property->amenities ?? []) > 0;

        $checklist = [
            [
                'label' => 'Listing story',
                'completed' => $hasCopy,
                'help' => 'Add a headline and description so the page explains itself clearly.',
            ],
            [
                'label' => 'Hero or card image',
                'completed' => $hasImage,
                'help' => 'The public site needs a strong first image to feel intentional.',
            ],
            [
                'label' => 'Address details',
                'completed' => $hasLocation,
                'help' => 'At minimum, set the address line and city.',
            ],
            [
                'label' => 'Leasing contact',
                'completed' => $hasContact,
                'help' => 'Renters should always know who to contact next.',
            ],
            [
                'label' => 'Real inventory attached',
                'completed' => $hasUnits,
                'help' => 'Attach units so pricing and availability come from real stock.',
            ],
            [
                'label' => 'Amenities list',
                'completed' => $hasAmenities,
                'help' => 'Add a few amenities so the listing is easier to scan.',
            ],
        ];

        $blockers = collect($checklist)
            ->filter(fn (array $item) => ! $item['completed'])
            ->map(fn (array $item) => $item['label'])
            ->values()
            ->all();

        $completedChecks = collect($checklist)->where('completed', true)->count();
        $totalChecks = count($checklist);
        $readinessScore = (int) round(($completedChecks / max($totalChecks, 1)) * 100);
        $canPublish = $blockers === [];
        $publicUrl = $property->marketing_status === Property::MARKETING_STATUS_ACTIVE && $property->published_at
            ? $this->publicSiteUrl("/properties/{$property->slug}")
            : null;

        $nextAction = match (true) {
            ! $hasCopy => 'Write the public story first so staff and renters see the same message.',
            ! $hasImage => 'Add the hero or card image next.',
            ! $hasContact => 'Set the leasing contact before sending people to the listing.',
            ! $canPublish => 'Clear the remaining blockers before publishing.',
            $property->marketing_status !== Property::MARKETING_STATUS_ACTIVE => 'Preview the listing, then publish it to the public site.',
            default => 'This property is live. Keep the story, pricing context, and imagery current.',
        };

        return [
            'readinessScore' => $readinessScore,
            'canPublish' => $canPublish,
            'blockers' => $blockers,
            'checklist' => $checklist,
            'completedChecks' => $completedChecks,
            'totalChecks' => $totalChecks,
            'nextAction' => $nextAction,
            'publicUrl' => $publicUrl,
        ];
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, string>
     */
    private function cleanStringArray(array $items): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (mixed $item) => is_string($item) ? trim($item) : '',
            $items,
        ))));
    }

    private function nullableString(?string $value): ?string
    {
        $trimmed = is_string($value) ? trim($value) : '';

        return $trimmed === '' ? null : $trimmed;
    }

    private function marketingStatusLabel(string $status): string
    {
        return match ($status) {
            Property::MARKETING_STATUS_ACTIVE => 'Published',
            Property::MARKETING_STATUS_PAUSED => 'Paused',
            Property::MARKETING_STATUS_ARCHIVED => 'Archived',
            default => 'Draft',
        };
    }

    private function publicSiteUrl(string $path): ?string
    {
        $baseUrl = trim((string) config('leasing.public_site_url'));

        if ($baseUrl === '') {
            return null;
        }

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }
}
