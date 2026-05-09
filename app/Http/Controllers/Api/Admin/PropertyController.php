<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Support\PropertyPublicPayloadFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PropertyController extends Controller
{
    public function __construct(
        private readonly PropertyPublicPayloadFactory $payloads,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $location = trim((string) $request->query('location', ''));

        $properties = Property::query()
            ->with(['units:id,property_id,code,name,bedrooms,bathrooms,area_sqm,monthly_rent,status,available_from'])
            ->when($location !== '', fn ($q) => $q->where('city', $location))
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (Property $p) => $this->payloads->make($p))
            ->values();

        return response()->json($properties);
    }

    public function show(string $slug): JsonResponse
    {
        $property = $this->findBySlug($slug);

        return response()->json($this->payloads->make($property, detailed: true));
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $this->translatePayload($request);
        $payload['slug'] = $this->ensureUniqueSlug($payload['slug'] ?? null, $payload['name']);

        $rules = $this->rules();
        $rules['slug'][] = Rule::unique('properties', 'slug');

        $validated = validator($payload, $rules)->validate();
        $property = Property::query()->create($this->normalize($validated));

        return response()->json($this->payloads->make($property, detailed: true), 201);
    }

    public function update(Request $request, string $slug): JsonResponse
    {
        $property = $this->findBySlug($slug);

        $payload = $this->translatePayload($request, $property);
        $payload['slug'] = $payload['slug'] ?? $property->slug;

        $rules = $this->rules();
        $rules['slug'][] = Rule::unique('properties', 'slug')->ignore($property->id);

        $validated = validator($payload, $rules)->validate();
        $property->forceFill($this->normalize($validated, $property))->save();

        return response()->json($this->payloads->make($property->fresh(['units']), detailed: true));
    }

    public function destroy(string $slug): JsonResponse
    {
        $property = $this->findBySlug($slug);

        $property->loadCount(['units', 'applications', 'leases', 'tenancies', 'invoices']);

        if (
            $property->units_count > 0
            || $property->applications_count > 0
            || $property->leases_count > 0
            || $property->tenancies_count > 0
            || $property->invoices_count > 0
        ) {
            throw ValidationException::withMessages([
                'property' => ['This property has linked units, applications, leases, tenants or invoices. Archive it instead.'],
            ]);
        }

        $property->delete();

        return response()->json(['message' => 'Property deleted']);
    }

    private function findBySlug(string $slug): Property
    {
        $property = Property::query()
            ->with(['units:id,property_id,code,name,bedrooms,bathrooms,area_sqm,monthly_rent,status,available_from'])
            ->where('slug', $slug)
            ->first();

        if (! $property) {
            abort(response()->json(['message' => 'Property not found'], 404));
        }

        return $property;
    }

    /**
     * Translate React's camelCase simplified payload into the Laravel-shaped array.
     *
     * @return array<string, mixed>
     */
    private function translatePayload(Request $request, ?Property $property = null): array
    {
        $body = $request->all();

        $categoryToType = [
            'residential' => 'residential',
            'commercial' => 'commercial',
            'industrial' => 'industrial',
        ];
        $statusToListing = [
            'rent' => Property::LISTING_TYPE_RENT,
            'sale' => Property::LISTING_TYPE_SALE,
        ];

        $category = strtolower(trim((string) ($body['category'] ?? 'Residential')));
        $listing = strtolower(trim((string) ($body['status'] ?? 'Rent')));

        return [
            'name' => $body['name'] ?? null,
            'slug' => $body['slug'] ?? null,
            'property_type' => $body['property_type'] ?? ($categoryToType[$category] ?? 'residential'),
            'listing_type' => $body['listing_type'] ?? ($statusToListing[$listing] ?? Property::LISTING_TYPE_RENT),
            'marketing_status' => $body['marketing_status'] ?? ($property?->marketing_status ?? Property::MARKETING_STATUS_ACTIVE),
            'is_featured' => $body['is_featured'] ?? $body['featured'] ?? $property?->is_featured ?? false,
            'address_line_1' => $body['address_line_1'] ?? $body['address'] ?? null,
            'address_line_2' => $body['address_line_2'] ?? null,
            'suburb' => $body['suburb'] ?? null,
            'city' => $body['city'] ?? $body['location'] ?? null,
            'province' => $body['province'] ?? null,
            'postal_code' => $body['postal_code'] ?? null,
            'country' => $body['country'] ?? 'South Africa',
            'description' => $body['description'] ?? null,
            'headline' => $body['headline'] ?? null,
            'card_image' => $body['card_image'] ?? $body['cardImage'] ?? $body['heroImage'] ?? $property?->card_image,
            'hero_image' => $body['hero_image'] ?? $body['heroImage'] ?? $property?->hero_image,
            'gallery_images' => $body['gallery_images'] ?? $body['gallery'] ?? null,
            'amenities' => $body['amenities'] ?? null,
            'year_built' => $body['year_built'] ?? null,
            'parking_bays' => $body['parking_bays'] ?? null,
            'agent_name' => $body['agent_name'] ?? $body['agentName'] ?? null,
            'agent_email' => $body['agent_email'] ?? $body['agentEmail'] ?? null,
            'agent_phone' => $body['agent_phone'] ?? $body['agentPhone'] ?? null,
            'agent_whatsapp' => $body['agent_whatsapp'] ?? $body['agentWhatsapp'] ?? null,
            'published_at' => $body['published_at'] ?? null,
        ];
    }

    private function ensureUniqueSlug(?string $candidate, ?string $name): string
    {
        $base = trim((string) $candidate);
        if ($base === '') {
            $base = Str::slug((string) $name);
        }
        if ($base === '') {
            $base = 'property-'.Str::random(6);
        }

        $slug = $base;
        $i = 2;
        while (Property::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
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
            'card_image' => ['nullable', 'string', 'max:4096'],
            'hero_image' => ['nullable', 'string', 'max:4096'],
            'gallery_images' => ['nullable', 'array', 'max:16'],
            'gallery_images.*' => ['string', 'max:4096'],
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
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalize(array $validated, ?Property $property = null): array
    {
        $cleanArr = fn ($v) => collect((array) ($v ?? []))
            ->map(fn ($x) => is_string($x) ? trim($x) : $x)
            ->filter(fn ($x) => $x !== '' && $x !== null)
            ->values()
            ->all();

        $marketing = $validated['marketing_status'];

        return [
            'name' => trim($validated['name']),
            'slug' => trim($validated['slug']),
            'property_type' => trim($validated['property_type']),
            'listing_type' => $validated['listing_type'],
            'marketing_status' => $marketing,
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'address_line_1' => trim($validated['address_line_1']),
            'address_line_2' => $this->nullOrTrim($validated['address_line_2'] ?? null),
            'suburb' => $this->nullOrTrim($validated['suburb'] ?? null),
            'city' => trim($validated['city']),
            'province' => $this->nullOrTrim($validated['province'] ?? null),
            'postal_code' => $this->nullOrTrim($validated['postal_code'] ?? null),
            'country' => trim($validated['country']),
            'description' => $this->nullOrTrim($validated['description'] ?? null),
            'headline' => $this->nullOrTrim($validated['headline'] ?? null),
            'card_image' => $this->nullOrTrim($validated['card_image'] ?? null),
            'hero_image' => $this->nullOrTrim($validated['hero_image'] ?? null),
            'gallery_images' => $cleanArr($validated['gallery_images'] ?? []),
            'amenities' => $cleanArr($validated['amenities'] ?? []),
            'year_built' => $validated['year_built'] ?? null,
            'parking_bays' => $validated['parking_bays'] ?? null,
            'agent_name' => $this->nullOrTrim($validated['agent_name'] ?? null),
            'agent_email' => $this->nullOrTrim($validated['agent_email'] ?? null),
            'agent_phone' => $this->nullOrTrim($validated['agent_phone'] ?? null),
            'agent_whatsapp' => $this->nullOrTrim($validated['agent_whatsapp'] ?? null),
            'published_at' => $marketing === Property::MARKETING_STATUS_ACTIVE
                ? ($validated['published_at'] ? Carbon::parse($validated['published_at']) : ($property?->published_at ?? now()))
                : ($validated['published_at'] ? Carbon::parse($validated['published_at']) : null),
        ];
    }

    private function nullOrTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
