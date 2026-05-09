<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Property;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PublicApplicationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'propertySlug' => ['required', 'string', 'max:120'],
            'unitId' => ['nullable'],
            'fullName' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'message' => ['nullable', 'string', 'max:2000'],
            'moveInDate' => ['nullable', 'date'],
        ]);

        $property = Property::query()
            ->select(['id', 'slug'])
            ->where('slug', $validated['propertySlug'])
            ->first();

        if (! $property) {
            return response()->json([
                'message' => 'Property not found',
            ], 404);
        }

        $unitId = $this->resolveUnitId($validated['unitId'] ?? null, $property->id);

        $application = DB::transaction(function () use ($validated, $property, $unitId) {
            return Application::query()->create([
                'reference' => $this->nextReference(),
                'property_id' => $property->id,
                'unit_id' => $unitId,
                'full_name' => $validated['fullName'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'desired_move_in_date' => $validated['moveInDate'] ?? null,
                'source' => 'public_web',
                'message' => $validated['message'] ?? null,
                'status' => Application::STATUS_SUBMITTED,
            ]);
        });

        return response()->json([
            'id' => $application->id,
            'reference' => $application->reference,
            'status' => $application->status,
        ], 201);
    }

    public function storeDocuments(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'appId' => ['required', 'integer', 'exists:applications,id'],
            'documents' => ['required', 'array', 'min:1'],
            'documents.*.name' => ['required', 'string', 'max:120'],
            'documents.*.fileName' => ['required', 'string', 'max:255'],
            'documents.*.path' => ['nullable', 'string', 'max:255'],
            'documents.*.url' => ['nullable', 'url', 'max:2048'],
            'documents.*.mimeType' => ['nullable', 'string', 'max:120'],
        ]);

        $application = Application::query()
            ->with('property:id,name')
            ->findOrFail($validated['appId']);

        DB::transaction(function () use ($validated, $application) {
            collect($validated['documents'])
                ->each(function (array $document) use ($application) {
                    ApplicationDocument::query()->create([
                        'application_id' => $application->id,
                        'document_type' => (string) Str::of($document['name'])->snake()->replace('_', '-'),
                        'label' => $document['name'],
                        'file_path' => $document['path'] ?? $document['url'] ?? '',
                        'original_name' => $document['fileName'],
                        'mime_type' => $document['mimeType'] ?? null,
                        'verification_status' => ApplicationDocument::STATUS_PENDING,
                    ]);
                });
        });

        return response()->json([
            'id' => $application->id,
            'reference' => $application->reference,
            'documentsCount' => $application->documents()->count(),
        ]);
    }

    private function resolveUnitId(mixed $unitId, int $propertyId): ?int
    {
        if ($unitId === null) {
            return null;
        }

        $candidate = trim((string) $unitId);

        if ($candidate === '' || ! ctype_digit($candidate)) {
            return null;
        }

        return Unit::query()
            ->where('property_id', $propertyId)
            ->whereKey((int) $candidate)
            ->value('id');
    }

    private function nextReference(): string
    {
        return 'APP-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
    }
}
