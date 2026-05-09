<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenancy;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $pendingStatuses = [
            Application::STATUS_SUBMITTED,
            Application::STATUS_DOCS_REQUIRED,
            Application::STATUS_UNDER_REVIEW,
        ];

        $recentApplications = Application::query()
            ->with([
                'property:id,name',
                'unit:id,code,name',
            ])
            ->latest()
            ->take(6)
            ->get()
            ->map(fn (Application $application) => [
                'id' => $application->id,
                'reference' => $application->reference,
                'fullName' => $application->full_name,
                'email' => $application->email,
                'status' => $application->status,
                'statusLabel' => $this->applicationStatusLabel($application->status),
                'propertyName' => $application->property?->name,
                'unitCode' => $application->unit?->code ?: $application->unit?->name,
                'submittedAt' => optional($application->created_at)->toDateTimeString(),
                'href' => "/leasing/applications/{$application->id}",
            ])
            ->values();

        $recentLeases = Tenancy::query()
            ->with([
                'property:id,name',
                'unit:id,code,name',
                'lease:id,status,sent_at,signed_at,updated_at',
            ])
            ->latest('updated_at')
            ->take(6)
            ->get()
            ->map(fn (Tenancy $tenancy) => [
                'id' => $tenancy->id,
                'residentName' => $tenancy->resident_name,
                'propertyName' => $tenancy->property?->name,
                'unitCode' => $tenancy->unit?->code ?: $tenancy->unit?->name,
                'leaseStatus' => $tenancy->lease?->status,
                'leaseStatusLabel' => $this->leaseStatusLabel($tenancy->lease?->status),
                'tenancyStatusLabel' => $this->tenancyStatusLabel($tenancy->status),
                'updatedAt' => optional($tenancy->updated_at)->toDateTimeString(),
                'href' => "/leasing/tenancies/{$tenancy->id}",
            ])
            ->values();

        return Inertia::render('dashboard', [
            'stats' => [
                ['label' => 'Total Properties', 'value' => Property::query()->count(), 'description' => 'All managed properties across the rental portfolio.'],
                ['label' => 'Available Units', 'value' => Unit::query()->where('status', Unit::STATUS_VACANT)->count(), 'description' => 'Inventory still visible to the public website.'],
                ['label' => 'Reserved Units', 'value' => Unit::query()->where('status', Unit::STATUS_RESERVED)->count(), 'description' => 'Rooms currently held during approval and lease prep.'],
                ['label' => 'Occupied Units', 'value' => Unit::query()->where('status', Unit::STATUS_OCCUPIED)->count(), 'description' => 'Rooms already converted into occupied tenancies.'],
                ['label' => 'Pending Applications', 'value' => Application::query()->whereIn('status', $pendingStatuses)->count(), 'description' => 'Applicant files still waiting for review or documents.'],
                ['label' => 'Completed Leases', 'value' => Lease::query()->where('status', Lease::STATUS_ACTIVE)->count(), 'description' => 'Lease files that have completed the move-in workflow.'],
                ['label' => 'Active Tenants', 'value' => Tenancy::query()->where('status', Tenancy::STATUS_ACTIVE)->count(), 'description' => 'Residents currently tied to occupied units.'],
            ],
            'recentApplications' => $recentApplications,
            'recentLeases' => $recentLeases,
            'queues' => [
                [
                    'title' => 'Pending applications',
                    'value' => Application::query()->whereIn('status', $pendingStatuses)->count(),
                    'href' => '/leasing/applications',
                ],
                [
                    'title' => 'Leases awaiting signature',
                    'value' => Lease::query()->where('status', Lease::STATUS_PENDING_SIGNATURE)->count(),
                    'href' => '/leasing/leases',
                ],
                [
                    'title' => 'Upcoming move-ins',
                    'value' => Tenancy::query()->where('status', Tenancy::STATUS_UPCOMING)->count(),
                    'href' => '/leasing/tenancies',
                ],
            ],
            'applicationTrends' => $this->applicationTrends(),
            'applicationStatusBreakdown' => collect(Application::statusOptions())
                ->map(fn (array $option) => [
                    'status' => $option['value'],
                    'label' => $option['label'],
                    'count' => Application::query()->where('status', $option['value'])->count(),
                ])
                ->values(),
        ]);
    }

    /**
     * @return array<int, array{label: string, count: int}>
     */
    private function applicationTrends(): array
    {
        $currentMonth = CarbonImmutable::now()->startOfMonth();

        return collect(range(5, 0))
            ->map(function (int $monthsBack) use ($currentMonth) {
                $month = $currentMonth->subMonths($monthsBack);

                return [
                    'label' => $month->format('M'),
                    'count' => Application::query()
                        ->whereBetween('created_at', [$month, $month->endOfMonth()])
                        ->count(),
                ];
            })
            ->values()
            ->all();
    }

    private function applicationStatusLabel(string $status): string
    {
        return match ($status) {
            Application::STATUS_SUBMITTED => 'Pending',
            Application::STATUS_DOCS_REQUIRED => 'Docs Required',
            Application::STATUS_UNDER_REVIEW => 'Reviewing',
            Application::STATUS_APPROVED => 'Approved',
            Application::STATUS_DECLINED => 'Rejected',
            Application::STATUS_LEASE_PENDING => 'Lease Sent',
            Application::STATUS_READY_FOR_MOVE_IN => 'Ready For Move In',
            Application::STATUS_CONVERTED => 'Completed',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    private function leaseStatusLabel(?string $status): string
    {
        return match ($status) {
            Lease::STATUS_DRAFT => 'Draft',
            Lease::STATUS_PENDING_SIGNATURE => 'Lease Sent',
            Lease::STATUS_SIGNED => 'Signed',
            Lease::STATUS_ACTIVE => 'Completed',
            Lease::STATUS_CANCELLED => 'Cancelled',
            Lease::STATUS_ENDED => 'Ended',
            default => 'No Lease',
        };
    }

    private function tenancyStatusLabel(?string $status): string
    {
        return match ($status) {
            Tenancy::STATUS_UPCOMING => 'Upcoming',
            Tenancy::STATUS_ACTIVE => 'Active',
            Tenancy::STATUS_NOTICE_GIVEN => 'Notice Given',
            Tenancy::STATUS_VACATED => 'Vacated',
            Tenancy::STATUS_ARCHIVED => 'Archived',
            default => 'Unknown',
        };
    }
}
