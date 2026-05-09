<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\RoomType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoomTypeController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = RoomType::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (RoomType $r) => $this->present($r))
            ->values();

        return response()->json($rows);
    }

    public function show(RoomType $roomType): JsonResponse
    {
        return response()->json($this->present($roomType));
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $this->translate($request->all());
        $validated = validator($payload, $this->rules())->validate();

        $row = RoomType::query()->create($this->normalize($validated));

        return response()->json($this->present($row), 201);
    }

    public function update(Request $request, RoomType $roomType): JsonResponse
    {
        $payload = $this->translate($request->all(), $roomType);
        $validated = validator($payload, $this->rules($roomType))->validate();

        $roomType->forceFill($this->normalize($validated))->save();

        return response()->json($this->present($roomType->fresh()));
    }

    public function destroy(RoomType $roomType): JsonResponse
    {
        $roomType->loadCount('units');

        if ($roomType->units_count > 0) {
            throw ValidationException::withMessages([
                'roomType' => ['This room type is still assigned to '.$roomType->units_count.' unit(s). Mark inactive instead.'],
            ]);
        }

        $roomType->delete();

        return response()->json(['message' => 'Room type deleted']);
    }

    /**
     * Bulk upsert by name. Accepts an array of room type objects.
     */
    public function bulkImport(Request $request): JsonResponse
    {
        $items = $request->all();
        if (! is_array($items) || ! array_is_list($items)) {
            $items = $request->input('items', []);
        }

        if (! is_array($items) || count($items) === 0) {
            throw ValidationException::withMessages(['items' => ['Provide a non-empty array of room types.']]);
        }

        $created = 0;
        $updated = 0;

        foreach ($items as $i => $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $payload = $this->translate($raw);

            $name = trim((string) ($payload['name'] ?? ''));
            if ($name === '') {
                throw ValidationException::withMessages(["items.{$i}.name" => ['name is required for each row.']]);
            }

            $existing = RoomType::query()->where('name', $name)->first();
            $rules = $this->rules($existing);
            $validated = validator($payload, $rules)->validate();
            $data = $this->normalize($validated);

            if ($existing) {
                $existing->forceFill($data)->save();
                $updated++;
            } else {
                RoomType::query()->create($data);
                $created++;
            }
        }

        return response()->json([
            'created' => $created,
            'updated' => $updated,
            'items' => RoomType::query()->orderBy('name')->get()->map(fn ($r) => $this->present($r))->values(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function translate(array $body, ?RoomType $existing = null): array
    {
        $sqft = $body['sqft'] ?? null;
        $sqm = $body['area_sqm'] ?? ($sqft !== null ? round(((float) $sqft) * 0.092903, 2) : null);

        return [
            'name' => $body['name'] ?? $existing?->name,
            'beds' => $body['beds'] ?? $existing?->beds ?? 0,
            'baths' => $body['baths'] ?? $existing?->baths ?? 0,
            'area_sqm' => $sqm ?? $existing?->area_sqm ?? 0,
            'base_price' => $body['base_price'] ?? $body['basePrice'] ?? $existing?->base_price ?? 0,
            'description' => $body['description'] ?? $existing?->description,
            'charges' => $body['charges'] ?? $existing?->charges ?? [],
            'is_active' => $body['is_active'] ?? $body['isActive'] ?? $existing?->is_active ?? true,
            'sort_order' => $body['sort_order'] ?? $body['sortOrder'] ?? $existing?->sort_order ?? 0,
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(?RoomType $existing = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('room_types', 'name')->ignore($existing?->id)],
            'beds' => ['required', 'integer', 'min:0', 'max:20'],
            'baths' => ['required', 'integer', 'min:0', 'max:20'],
            'area_sqm' => ['required', 'numeric', 'min:0', 'max:100000'],
            'base_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'description' => ['nullable', 'string'],
            'charges' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalize(array $validated): array
    {
        return [
            'name' => trim((string) $validated['name']),
            'beds' => (int) $validated['beds'],
            'baths' => (int) $validated['baths'],
            'area_sqm' => (float) $validated['area_sqm'],
            'base_price' => (float) $validated['base_price'],
            'description' => is_string($validated['description'] ?? null) ? trim($validated['description']) : null,
            'charges' => $validated['charges'] ?? [],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(RoomType $r): array
    {
        return [
            'id' => $r->id,
            'name' => $r->name,
            'beds' => (int) $r->beds,
            'baths' => (int) $r->baths,
            'sqft' => $r->area_sqm ? (int) round((float) $r->area_sqm * 10.7639) : 0,
            'areaSqm' => (float) $r->area_sqm,
            'basePrice' => (float) $r->base_price,
            'description' => $r->description,
            'charges' => $r->charges ?? [],
            'isActive' => (bool) $r->is_active,
            'sortOrder' => (int) $r->sort_order,
        ];
    }
}
