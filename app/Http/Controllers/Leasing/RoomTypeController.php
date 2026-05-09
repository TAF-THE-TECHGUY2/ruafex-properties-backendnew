<?php

namespace App\Http\Controllers\Leasing;

use App\Http\Controllers\Controller;
use App\Models\RoomType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoomTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'archived'])],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;

        $roomTypes = RoomType::query()
            ->withCount('units')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'archived', fn ($query) => $query->where('is_active', false))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $summary = RoomType::query()->get(['is_active']);

        return Inertia::render('leasing/room-types/index', [
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'summary' => [
                'all' => $summary->count(),
                'active' => $summary->where('is_active', true)->count(),
                'archived' => $summary->where('is_active', false)->count(),
            ],
            'roomTypes' => $roomTypes->map(fn (RoomType $roomType) => $this->serializeListItem($roomType))->values(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('leasing/room-types/form', [
            'mode' => 'create',
            'roomType' => $this->serializeForm(new RoomType([
                'name' => '',
                'beds' => 1,
                'baths' => 1,
                'area_sqm' => 30,
                'base_price' => 0,
                'description' => '',
                'charges' => [],
                'is_active' => true,
                'sort_order' => 0,
            ])),
            'usage' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $roomType = RoomType::query()->create($this->validatedPayload($request));

        return to_route('leasing.room-types.edit', $roomType)->with('toast', [
            'type' => 'success',
            'message' => 'Room type created.',
        ]);
    }

    public function edit(RoomType $roomType): Response
    {
        $roomType->loadCount('units')
            ->load([
                'units:id,room_type_id,property_id,code,name,status',
                'units.property:id,name',
            ]);

        return Inertia::render('leasing/room-types/form', [
            'mode' => 'edit',
            'roomType' => $this->serializeForm($roomType),
            'usage' => [
                'unitsCount' => $roomType->units_count,
                'units' => $roomType->units
                    ->sortBy('code')
                    ->values()
                    ->map(fn ($unit) => [
                        'id' => $unit->id,
                        'code' => $unit->code,
                        'name' => $unit->name ?: $unit->code,
                        'status' => $unit->status,
                        'propertyName' => $unit->property?->name,
                    ]),
            ],
        ]);
    }

    public function update(Request $request, RoomType $roomType): RedirectResponse
    {
        $roomType->update($this->validatedPayload($request, $roomType));

        return to_route('leasing.room-types.edit', $roomType)->with('toast', [
            'type' => 'success',
            'message' => 'Room type updated.',
        ]);
    }

    public function destroy(RoomType $roomType): RedirectResponse
    {
        $roomType->loadCount('units');

        if ($roomType->units_count > 0) {
            return to_route('leasing.room-types.index')->with('toast', [
                'type' => 'warning',
                'message' => 'This room type is still assigned to units. Archive it instead of deleting it.',
            ]);
        }

        $roomType->delete();

        return to_route('leasing.room-types.index')->with('toast', [
            'type' => 'warning',
            'message' => 'Room type deleted.',
        ]);
    }

    public function updateStatus(Request $request, RoomType $roomType): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $roomType->forceFill([
            'is_active' => (bool) $validated['is_active'],
        ])->save();

        return to_route('leasing.room-types.index')->with('toast', [
            'type' => 'success',
            'message' => $roomType->is_active ? 'Room type restored.' : 'Room type archived.',
        ]);
    }

    public function export(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $payload = RoomType::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (RoomType $roomType) => [
                'name' => $roomType->name,
                'beds' => (int) $roomType->beds,
                'baths' => (int) $roomType->baths,
                'sqft' => (float) $roomType->area_sqm,
                'basePrice' => (float) $roomType->base_price,
                'description' => $roomType->description,
                'charges' => $this->normalizeCharges($roomType->charges ?? []),
                'isActive' => (bool) $roomType->is_active,
                'sortOrder' => (int) $roomType->sort_order,
            ])
            ->values();

        $fileName = 'room-types-'.now()->format('Y-m-d').'.json';

        return response()->streamDownload(function () use ($payload): void {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }, $fileName, [
            'Content-Type' => 'application/json',
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payload' => ['required', 'string'],
        ]);

        $decoded = json_decode($validated['payload'], true);

        if (! is_array($decoded)) {
            return back()->withErrors([
                'payload' => 'Paste a JSON array of room types.',
            ]);
        }

        $imported = 0;

        foreach ($decoded as $item) {
            if (! is_array($item) || trim((string) ($item['name'] ?? '')) === '') {
                continue;
            }

            $roomType = RoomType::query()->firstOrNew([
                'name' => trim((string) $item['name']),
            ]);

            $roomType->fill([
                'beds' => max(0, (int) ($item['beds'] ?? 0)),
                'baths' => max(0, (int) ($item['baths'] ?? 0)),
                'area_sqm' => max(0, (float) ($item['sqft'] ?? $item['area_sqm'] ?? 0)),
                'base_price' => max(0, (float) ($item['basePrice'] ?? $item['base_price'] ?? 0)),
                'description' => $this->nullableString($item['description'] ?? null),
                'charges' => $this->normalizeCharges($item['charges'] ?? []),
                'is_active' => array_key_exists('isActive', $item) ? (bool) $item['isActive'] : true,
                'sort_order' => max(0, (int) ($item['sortOrder'] ?? $item['sort_order'] ?? 0)),
            ])->save();

            $imported++;
        }

        return to_route('leasing.room-types.index')->with('toast', [
            'type' => 'success',
            'message' => "Imported {$imported} room type".($imported === 1 ? '' : 's').'.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request, ?RoomType $roomType = null): array
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('room_types', 'name')->ignore($roomType?->id),
            ],
            'beds' => ['required', 'integer', 'min:0', 'max:20'],
            'baths' => ['required', 'integer', 'min:0', 'max:20'],
            'area_sqm' => ['required', 'numeric', 'min:0', 'max:10000'],
            'base_price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'description' => ['nullable', 'string'],
            'charges' => ['nullable', 'array', 'max:20'],
            'charges.*.id' => ['nullable', 'string', 'max:80'],
            'charges.*.name' => ['required', 'string', 'max:120'],
            'charges.*.amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        return [
            'name' => trim($validated['name']),
            'beds' => (int) $validated['beds'],
            'baths' => (int) $validated['baths'],
            'area_sqm' => (float) $validated['area_sqm'],
            'base_price' => (float) $validated['base_price'],
            'description' => $this->nullableString($validated['description'] ?? null),
            'charges' => $this->normalizeCharges($validated['charges'] ?? []),
            'is_active' => (bool) $validated['is_active'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }

    /**
     * @param  array<int, mixed>  $charges
     * @return array<int, array<string, mixed>>
     */
    private function normalizeCharges(array $charges): array
    {
        $normalized = [];

        foreach ($charges as $charge) {
            if (! is_array($charge)) {
                continue;
            }

            $name = trim((string) ($charge['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $normalized[] = [
                'id' => trim((string) ($charge['id'] ?? '')) ?: str()->uuid()->toString(),
                'name' => $name,
                'amount' => (float) ($charge['amount'] ?? 0),
            ];
        }

        return $normalized;
    }

    private function nullableString(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeListItem(RoomType $roomType): array
    {
        return [
            'id' => $roomType->id,
            'name' => $roomType->name,
            'beds' => (int) $roomType->beds,
            'baths' => (int) $roomType->baths,
            'areaSqm' => (float) $roomType->area_sqm,
            'basePrice' => (float) $roomType->base_price,
            'description' => $roomType->description,
            'charges' => $this->normalizeCharges($roomType->charges ?? []),
            'isActive' => (bool) $roomType->is_active,
            'unitsCount' => (int) ($roomType->units_count ?? 0),
            'sortOrder' => (int) $roomType->sort_order,
            'editLink' => route('leasing.room-types.edit', $roomType),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeForm(RoomType $roomType): array
    {
        return [
            'id' => $roomType->id,
            'name' => $roomType->name ?? '',
            'beds' => (string) ($roomType->beds ?? 0),
            'baths' => (string) ($roomType->baths ?? 0),
            'areaSqm' => (string) (float) ($roomType->area_sqm ?? 0),
            'basePrice' => (string) (float) ($roomType->base_price ?? 0),
            'description' => $roomType->description ?? '',
            'charges' => $this->normalizeCharges($roomType->charges ?? []),
            'isActive' => (bool) ($roomType->is_active ?? true),
            'sortOrder' => (string) ($roomType->sort_order ?? 0),
        ];
    }
}
