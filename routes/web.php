<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Billing\InvoiceController as BillingInvoiceController;
use App\Http\Controllers\Billing\PaymentSubmissionReviewController;
use App\Http\Controllers\Billing\PublicInvoicePaymentController;
use App\Http\Controllers\Leasing\ApplicationController;
use App\Http\Controllers\Leasing\DocumentController;
use App\Http\Controllers\Leasing\PropertyController;
use App\Http\Controllers\Leasing\RoomTypeController;
use App\Http\Controllers\Leasing\TenancyController;
use App\Http\Controllers\Leasing\UnitController;
use App\Models\Property;
use App\Http\Controllers\Settings\UserManagementController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return auth()->check() ? to_route('dashboard') : to_route('login');
})->name('home');

Route::prefix('billing')
    ->name('billing.')
    ->group(function () {
        Route::get('pay/{invoice}', [PublicInvoicePaymentController::class, 'show'])
            ->middleware('signed')
            ->name('public.show');
        Route::post('pay/{invoice}', [PublicInvoicePaymentController::class, 'store'])
            ->middleware('signed')
            ->name('public.store');
    });

Route::middleware(['auth'])->group(function () {
    Route::get('legacy/admin-cutover', function (Request $request) {
        $validated = $request->validate([
            'section' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'string', 'max:255'],
        ]);

        $section = strtolower(trim((string) ($validated['section'] ?? 'workspace')));
        $sourcePath = trim((string) ($validated['from'] ?? ''));

        [$suggestedHref, $suggestedLabel] = match ($section) {
            'users' => ['/settings/profile', 'Profile & security settings'],
            'room-types' => ['/leasing/properties', 'Property marketing workspace'],
            default => ['/dashboard', 'Dashboard'],
        };

        $sectionLabel = match ($section) {
            'users' => 'Users',
            'room-types' => 'Room Types',
            default => ucfirst($section),
        };

        return Inertia::render('legacy/admin-cutover', [
            'section' => $section,
            'sectionLabel' => $sectionLabel,
            'sourcePath' => $sourcePath !== '' ? $sourcePath : null,
            'suggestedWorkspace' => [
                'href' => $suggestedHref,
                'label' => $suggestedLabel,
            ],
            'notes' => match ($section) {
                'users' => [
                    'User and role management has not been rebuilt in Laravel yet.',
                    'Profile, password, and two-factor settings already live under the new settings area.',
                    'Keep routing people into Laravel so we do not fall back to the retired Node admin.',
                ],
                'room-types' => [
                    'Room type CRUD from the old admin has been retired.',
                    'Property and unit workflows now live in the Laravel leasing workspace.',
                    'If room types are still needed as first-class records, that should be the next migration slice.',
                ],
                default => [
                    'This legacy admin route no longer exists in the React app.',
                    'Use the Laravel workspaces as the new source of truth for admin operations.',
                ],
            },
        ]);
    })->name('legacy.admin-cutover');

    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('billing')
        ->name('billing.')
        ->group(function () {
            Route::middleware('role:admin|manager|agent|clerk|read_only')->group(function () {
                Route::get('invoices', [BillingInvoiceController::class, 'index'])->name('invoices.index');
                Route::get('invoices/{invoice}', [BillingInvoiceController::class, 'show'])->name('invoices.show');
                Route::get('payment-submission-files/{paymentSubmissionFile}/download', [BillingInvoiceController::class, 'downloadSubmissionFile'])
                    ->name('payment-submission-files.download');
            });

            Route::middleware('role:admin|manager|agent|clerk')->group(function () {
                Route::post('invoices/generate', [BillingInvoiceController::class, 'generate'])->name('invoices.generate');
                Route::patch('invoices/{invoice}/send-link', [BillingInvoiceController::class, 'sendPaymentLink'])->name('invoices.send-link');
                Route::patch('payment-submissions/{paymentSubmission}/approve', [PaymentSubmissionReviewController::class, 'approve'])
                    ->name('payment-submissions.approve');
                Route::patch('payment-submissions/{paymentSubmission}/decline', [PaymentSubmissionReviewController::class, 'decline'])
                    ->name('payment-submissions.decline');
            });
        });

    Route::prefix('leasing')
        ->name('leasing.')
        ->group(function () {
            Route::middleware('role:admin|manager|agent|clerk|read_only')->group(function () {
                Route::get('properties', [PropertyController::class, 'index'])->name('properties.index');
                Route::get('properties/new', [PropertyController::class, 'create'])->name('properties.create');
                Route::get('properties/slug/{property:slug}/edit', function (Property $property) {
                    return to_route('leasing.properties.edit', $property);
                })->name('properties.edit-by-slug');
                Route::get('properties/{property}/edit', [PropertyController::class, 'edit'])->name('properties.edit');
                Route::get('properties/{property}/preview', [PropertyController::class, 'preview'])->name('properties.preview');
                Route::get('applications', [ApplicationController::class, 'index'])->name('applications.index');
                Route::get('applications/{application}', [ApplicationController::class, 'show'])->name('applications.show');
                Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
                Route::get('leases', [TenancyController::class, 'leases'])->name('leases.index');
                Route::get('tenants', [TenancyController::class, 'tenants'])->name('tenants.index');
                Route::get('tenancies', [TenancyController::class, 'index'])->name('tenancies.index');
                Route::get('tenancies/{tenancy}', [TenancyController::class, 'show'])->name('tenancies.show');
                Route::get('units', [UnitController::class, 'index'])->name('units.index');
                Route::get('units/new', [UnitController::class, 'create'])->name('units.create');
                Route::get('units/{unit}/edit', [UnitController::class, 'edit'])->name('units.edit');
            });

            Route::middleware('role:admin')->group(function () {
                Route::get('room-types', [RoomTypeController::class, 'index'])->name('room-types.index');
                Route::get('room-types/new', [RoomTypeController::class, 'create'])->name('room-types.create');
                Route::get('room-types/{roomType}/edit', [RoomTypeController::class, 'edit'])->name('room-types.edit');
                Route::get('room-types/export', [RoomTypeController::class, 'export'])->name('room-types.export');
                Route::post('room-types', [RoomTypeController::class, 'store'])->name('room-types.store');
                Route::post('room-types/import', [RoomTypeController::class, 'import'])->name('room-types.import');
                Route::patch('room-types/{roomType}', [RoomTypeController::class, 'update'])->name('room-types.update');
                Route::patch('room-types/{roomType}/status', [RoomTypeController::class, 'updateStatus'])->name('room-types.update-status');
                Route::delete('room-types/{roomType}', [RoomTypeController::class, 'destroy'])->name('room-types.destroy');
            });

            Route::middleware('role:admin|manager|agent|clerk')->group(function () {
                Route::post('properties', [PropertyController::class, 'store'])->name('properties.store');
                Route::patch('properties/{property}', [PropertyController::class, 'update'])->name('properties.update');
                Route::delete('properties/{property}', [PropertyController::class, 'destroy'])->name('properties.destroy');
                Route::patch('properties/{property}/publish', [PropertyController::class, 'publish'])->name('properties.publish');
                Route::patch('properties/{property}/pause', [PropertyController::class, 'pause'])->name('properties.pause');
                Route::patch('properties/{property}/move-to-draft', [PropertyController::class, 'moveToDraft'])->name('properties.move-to-draft');
                Route::patch('applications/{application}', [ApplicationController::class, 'update'])->name('applications.update');
                Route::patch('applications/{application}/reserve-unit', [ApplicationController::class, 'reserveUnit'])->name('applications.reserve-unit');
                Route::patch('applications/{application}/approve', [ApplicationController::class, 'approve'])->name('applications.approve');
                Route::patch('applications/{application}/decline', [ApplicationController::class, 'decline'])->name('applications.decline');
                Route::patch('applications/{application}/documents/{document}/verify', [ApplicationController::class, 'verifyDocument'])->name('applications.documents.verify');
                Route::patch('applications/{application}/documents/{document}/needs-update', [ApplicationController::class, 'requestDocumentUpdate'])->name('applications.documents.needs-update');
                Route::patch('applications/{application}/documents/{document}/reset', [ApplicationController::class, 'resetDocumentVerification'])->name('applications.documents.reset');
                Route::patch('tenancies/{tenancy}/lease', [TenancyController::class, 'updateLease'])->name('tenancies.lease.update');
                Route::patch('tenancies/{tenancy}/send-lease', [TenancyController::class, 'sendLease'])->name('tenancies.send-lease');
                Route::patch('tenancies/{tenancy}/mark-signed', [TenancyController::class, 'markLeaseSigned'])->name('tenancies.mark-signed');
                Route::patch('tenancies/{tenancy}/complete-move-in', [TenancyController::class, 'completeMoveIn'])->name('tenancies.complete-move-in');
                Route::post('units', [UnitController::class, 'store'])->name('units.store');
                Route::patch('units/{unit}', [UnitController::class, 'update'])->name('units.update');
                Route::delete('units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');
                Route::patch('units/{unit}/status', [UnitController::class, 'updateStatus'])->name('units.update-status');
                Route::patch('units/{unit}/release-reservation', [UnitController::class, 'releaseReservation'])->name('units.release-reservation');
            });
        });

    Route::prefix('settings')
        ->name('settings.')
        ->middleware('role:admin')
        ->group(function () {
            Route::get('users', [UserManagementController::class, 'index'])->name('users.index');
            Route::post('users', [UserManagementController::class, 'store'])->name('users.store');
            Route::patch('users/{user}', [UserManagementController::class, 'update'])->name('users.update');
            Route::delete('users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');
        });
});

require __DIR__.'/settings.php';
