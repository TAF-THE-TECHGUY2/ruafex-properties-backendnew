<?php

namespace App\Http\Controllers\Leasing;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Lease;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
        ]);

        $documents = $this->applicationDocuments()
            ->merge($this->leaseDocuments())
            ->sortByDesc('uploadedAt')
            ->values();

        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));

        if ($search !== '') {
            $needle = Str::lower($search);

            $documents = $documents
                ->filter(function (array $document) use ($needle) {
                    return collect([
                        $document['title'],
                        $document['personName'],
                        $document['propertyName'],
                        $document['unitCode'],
                        $document['reference'],
                        $document['typeLabel'],
                    ])
                        ->filter()
                        ->contains(fn ($value) => Str::contains(Str::lower((string) $value), $needle));
                })
                ->values();
        }

        if ($status !== '') {
            $documents = $documents
                ->filter(fn (array $document) => $document['status'] === $status)
                ->values();
        }

        return Inertia::render('leasing/documents/index', [
            'filters' => [
                'search' => $search,
                'status' => $status !== '' ? $status : null,
            ],
            'statusOptions' => [
                ['value' => ApplicationDocument::STATUS_PENDING, 'label' => 'Pending'],
                ['value' => ApplicationDocument::STATUS_VERIFIED, 'label' => 'Verified'],
                ['value' => ApplicationDocument::STATUS_NEEDS_UPDATE, 'label' => 'Needs Update'],
                ['value' => 'lease_document', 'label' => 'Lease Documents'],
            ],
            'summary' => [
                'total' => $documents->count(),
                'pending' => $documents->where('status', ApplicationDocument::STATUS_PENDING)->count(),
                'verified' => $documents->where('status', ApplicationDocument::STATUS_VERIFIED)->count(),
                'needsUpdate' => $documents->where('status', ApplicationDocument::STATUS_NEEDS_UPDATE)->count(),
            ],
            'documents' => $documents->all(),
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function applicationDocuments(): Collection
    {
        return ApplicationDocument::query()
            ->with([
                'application:id,reference,full_name,status,property_id,unit_id,created_at',
                'application.property:id,name',
                'application.unit:id,code,name',
                'application.lease.tenancy:id,lease_id,resident_name',
            ])
            ->latest()
            ->get()
            ->map(fn (ApplicationDocument $document) => [
                'id' => "application-{$document->id}",
                'kind' => 'application',
                'title' => $document->label ?: $document->original_name ?: 'Applicant document',
                'typeLabel' => ucfirst(str_replace('_', ' ', $document->document_type)),
                'personName' => $document->application?->full_name,
                'propertyName' => $document->application?->property?->name,
                'unitCode' => $document->application?->unit?->code ?: $document->application?->unit?->name,
                'reference' => $document->application?->reference,
                'status' => $document->verification_status,
                'statusLabel' => match ($document->verification_status) {
                    ApplicationDocument::STATUS_VERIFIED => 'Verified',
                    ApplicationDocument::STATUS_NEEDS_UPDATE => 'Needs Update',
                    default => 'Pending',
                },
                'uploadedAt' => optional($document->created_at)->toDateTimeString(),
                'verifiedAt' => optional($document->verified_at)->toDateTimeString(),
                'fileUrl' => $this->fileUrl($document->file_path),
                'workspaceHref' => $document->application_id ? "/leasing/applications/{$document->application_id}" : null,
            ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function leaseDocuments(): Collection
    {
        return Lease::query()
            ->with([
                'property:id,name',
                'unit:id,code,name',
                'application:id,reference,full_name',
                'tenancy:id,lease_id,resident_name',
            ])
            ->whereNotNull('document_path')
            ->latest('updated_at')
            ->get()
            ->map(fn (Lease $lease) => [
                'id' => "lease-{$lease->id}",
                'kind' => 'lease',
                'title' => 'Lease document',
                'typeLabel' => 'Lease Packet',
                'personName' => $lease->tenancy?->resident_name ?: $lease->application?->full_name,
                'propertyName' => $lease->property?->name,
                'unitCode' => $lease->unit?->code ?: $lease->unit?->name,
                'reference' => $lease->application?->reference,
                'status' => 'lease_document',
                'statusLabel' => 'Lease Document',
                'uploadedAt' => optional($lease->updated_at)->toDateTimeString(),
                'verifiedAt' => optional($lease->signed_at)->toDateTimeString(),
                'fileUrl' => $this->fileUrl($lease->document_path),
                'workspaceHref' => $lease->tenancy ? "/leasing/tenancies/{$lease->tenancy->id}" : null,
            ]);
    }

    private function fileUrl(?string $path): ?string
    {
        if (! is_string($path)) {
            return null;
        }

        $trimmed = trim($path);

        if ($trimmed === '') {
            return null;
        }

        if (Str::startsWith($trimmed, ['http://', 'https://', 'data:'])) {
            return $trimmed;
        }

        $encoded = collect(explode('/', ltrim($trimmed, '/')))
            ->filter()
            ->map(fn (string $segment) => rawurlencode($segment))
            ->implode('/');

        return url("/api/uploads/{$encoded}");
    }
}
