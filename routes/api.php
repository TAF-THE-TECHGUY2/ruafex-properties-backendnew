<?php

use App\Http\Controllers\Api\Admin\ApplicationController as AdminApplicationController;
use App\Http\Controllers\Api\Admin\BillingController as AdminBillingController;
use App\Http\Controllers\Api\Admin\PropertyController as AdminPropertyController;
use App\Http\Controllers\Api\Admin\RoomTypeController as AdminRoomTypeController;
use App\Http\Controllers\Api\Admin\TenancyController as AdminTenancyController;
use App\Http\Controllers\Api\Admin\UnitController as AdminUnitController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\Admin\WebsiteSettingsController as AdminWebsiteSettingsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PublicApplicationController;
use App\Http\Controllers\Api\PublicPropertyController;
use App\Http\Controllers\Api\PublicUploadController;
use App\Http\Controllers\Api\PublicWebsiteSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('properties', [PublicPropertyController::class, 'index']);
Route::get('properties/{slug}', [PublicPropertyController::class, 'show']);
Route::get('units', [PublicPropertyController::class, 'units']);
Route::get('website-settings', PublicWebsiteSettingsController::class);

Route::post('applications', [PublicApplicationController::class, 'store']);
Route::post('applications/upload', [PublicApplicationController::class, 'storeDocuments']);

Route::post('uploads', [PublicUploadController::class, 'store']);
Route::get('uploads/{path}', [PublicUploadController::class, 'show'])
    ->where('path', '.*');

Route::post('auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    Route::middleware('role:admin|manager|agent|clerk|read_only')->prefix('admin')->group(function () {
        Route::get('properties', [AdminPropertyController::class, 'index']);
        Route::get('properties/{slug}', [AdminPropertyController::class, 'show']);
        Route::get('units', [AdminUnitController::class, 'index']);
        Route::get('units/{unit}', [AdminUnitController::class, 'show']);
        Route::get('applications', [AdminApplicationController::class, 'index']);
        Route::get('applications/{id}', [AdminApplicationController::class, 'show'])->whereNumber('id');
        Route::get('tenants', [AdminTenancyController::class, 'index']);
        Route::get('tenants/{id}', [AdminTenancyController::class, 'show'])->whereNumber('id');
        Route::get('billing/overview', [AdminBillingController::class, 'overview']);
        Route::get('room-types', [AdminRoomTypeController::class, 'index']);
        Route::get('room-types/{roomType}', [AdminRoomTypeController::class, 'show']);
    });

    // Room types: admin-only writes (matches Inertia controller's policy: role:admin)
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::post('room-types', [AdminRoomTypeController::class, 'store']);
        Route::post('room-types/bulk', [AdminRoomTypeController::class, 'bulkImport']);
        Route::put('room-types/{roomType}', [AdminRoomTypeController::class, 'update']);
        Route::patch('room-types/{roomType}', [AdminRoomTypeController::class, 'update']);
        Route::delete('room-types/{roomType}', [AdminRoomTypeController::class, 'destroy']);

        Route::get('users', [AdminUserController::class, 'index']);
        Route::post('users', [AdminUserController::class, 'store']);
        Route::patch('users/{user}', [AdminUserController::class, 'update']);
        Route::put('users/{user}', [AdminUserController::class, 'update']);
        Route::delete('users/{user}', [AdminUserController::class, 'destroy']);
    });

    Route::middleware('role:admin|manager|agent|clerk')->prefix('admin')->group(function () {
        Route::post('properties', [AdminPropertyController::class, 'store']);
        Route::put('properties/{slug}', [AdminPropertyController::class, 'update']);
        Route::patch('properties/{slug}', [AdminPropertyController::class, 'update']);
        Route::delete('properties/{slug}', [AdminPropertyController::class, 'destroy']);

        Route::post('units', [AdminUnitController::class, 'store']);
        Route::patch('units/release-reservation', [AdminUnitController::class, 'releaseReservation']);
        Route::put('units/{unit}', [AdminUnitController::class, 'update']);
        Route::patch('units/{unit}', [AdminUnitController::class, 'update']);
        Route::delete('units/{unit}', [AdminUnitController::class, 'destroy']);

        Route::patch('applications/approve', [AdminApplicationController::class, 'approve']);
        Route::post('applications', [AdminApplicationController::class, 'store']);
        Route::delete('applications/reject', [AdminApplicationController::class, 'reject']);
        Route::patch('applications/assign-unit', [AdminApplicationController::class, 'assignUnit']);
        Route::patch('applications/unassign-unit', [AdminApplicationController::class, 'unassignUnit']);
        Route::post('applications/documents', [AdminApplicationController::class, 'addDocument']);
        Route::post('applications/{id}/send-lease', [AdminApplicationController::class, 'sendLease'])->whereNumber('id');

        Route::patch('tenants/status', [AdminTenancyController::class, 'setStatus']);
        Route::patch('tenants/{id}/mark-lease-signed', [AdminTenancyController::class, 'markLeaseSigned'])->whereNumber('id');
        Route::patch('tenants/{id}/complete-move-in', [AdminTenancyController::class, 'completeMoveIn'])->whereNumber('id');
        Route::post('tenants/documents', [AdminTenancyController::class, 'addDocument']);
        Route::post('tenants/{id}/request-payment', [AdminTenancyController::class, 'requestPayment'])->whereNumber('id');

        Route::post('billing/generate', [AdminBillingController::class, 'generate']);
        Route::post('billing/reminders', [AdminBillingController::class, 'sendBulkReminders']);
        Route::post('billing/invoices/{invoiceId}/send-reminder', [AdminBillingController::class, 'sendReminder'])->whereNumber('invoiceId');
        Route::post('billing/invoices/{invoiceId}/record-payment', [AdminBillingController::class, 'recordPayment'])->whereNumber('invoiceId');
    });

    // Website settings — admin-only read + write (used for lease email defaults).
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('website-settings', [AdminWebsiteSettingsController::class, 'show']);
        Route::put('website-settings', [AdminWebsiteSettingsController::class, 'update']);
        Route::patch('website-settings', [AdminWebsiteSettingsController::class, 'update']);
    });
});
