<?php

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenancy;
use App\Models\Unit;
use App\Notifications\Leasing\DocumentUpdateRequestedNotification;
use App\Notifications\Leasing\LeasePacketSentNotification;
use App\Notifications\Leasing\MoveInCompletedNotification;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('leasing:send-preview-emails {email}', function (string $email) {
    $validator = Validator::make(['email' => $email], [
        'email' => ['required', 'email:rfc'],
    ]);

    if ($validator->fails()) {
        $this->error($validator->errors()->first('email'));

        return self::FAILURE;
    }

    $property = new Property([
        'name' => 'Maboneng Lofts',
        'city' => 'Johannesburg',
        'province' => 'Gauteng',
    ]);

    $documentApplication = new Application([
        'reference' => 'APP-PREVIEW-1001',
        'full_name' => 'Nomvula Dlamini',
        'email' => $email,
        'phone' => '+27 82 000 0001',
        'desired_move_in_date' => now()->addDays(14),
        'status' => Application::STATUS_DOCS_REQUIRED,
    ]);
    $documentApplication->setRelation('property', $property);

    $document = new ApplicationDocument([
        'document_type' => 'proof_of_income',
        'label' => 'Latest Payslip',
        'original_name' => 'nomvula-payslip.pdf',
        'verification_status' => ApplicationDocument::STATUS_NEEDS_UPDATE,
    ]);

    $leaseApplication = new Application([
        'reference' => 'APP-PREVIEW-2001',
        'full_name' => 'Sipho Maseko',
        'email' => $email,
        'phone' => '+27 82 000 0003',
        'desired_move_in_date' => now()->addDays(5),
        'status' => Application::STATUS_LEASE_PENDING,
    ]);

    $lease = new Lease([
        'status' => Lease::STATUS_PENDING_SIGNATURE,
        'resident_name' => 'Sipho Maseko',
        'resident_email' => $email,
        'resident_phone' => '+27 82 000 0003',
        'rent_amount' => 11250,
        'deposit_amount' => 11250,
        'starts_on' => now()->addDays(5),
    ]);
    $lease->setRelation('application', $leaseApplication);

    $leaseTenancy = new Tenancy([
        'resident_name' => 'Sipho Maseko',
        'resident_email' => $email,
        'resident_phone' => '+27 82 000 0003',
        'status' => Tenancy::STATUS_UPCOMING,
        'move_in_date' => now()->addDays(5),
        'monthly_rent' => 11250,
        'deposit_held' => 11250,
        'balance' => 0,
    ]);
    $leaseTenancy->setRelation('property', $property);
    $leaseTenancy->setRelation('unit', new Unit([
        'code' => 'A102',
        'name' => 'Corner Loft A102',
        'status' => Unit::STATUS_RESERVED,
        'monthly_rent' => 11250,
        'deposit_amount' => 11250,
    ]));
    $leaseTenancy->setRelation('lease', $lease);

    $moveInLease = new Lease([
        'status' => Lease::STATUS_ACTIVE,
        'resident_name' => 'Thando Nkosi',
        'resident_email' => $email,
        'resident_phone' => '+27 82 000 0004',
        'rent_amount' => 9700,
        'deposit_amount' => 9700,
        'starts_on' => now()->subDay(),
    ]);

    $moveInTenancy = new Tenancy([
        'resident_name' => 'Thando Nkosi',
        'resident_email' => $email,
        'resident_phone' => '+27 82 000 0004',
        'status' => Tenancy::STATUS_ACTIVE,
        'move_in_date' => now()->toDateString(),
        'monthly_rent' => 9700,
        'deposit_held' => 9700,
        'balance' => 0,
    ]);
    $moveInTenancy->setRelation('property', $property);
    $moveInTenancy->setRelation('unit', new Unit([
        'code' => 'A103',
        'name' => 'Skyline Loft A103',
        'status' => Unit::STATUS_OCCUPIED,
        'monthly_rent' => 9700,
        'deposit_amount' => 9700,
    ]));
    $moveInTenancy->setRelation('lease', $moveInLease);

    Notification::route('mail', $email)->notify(
        new DocumentUpdateRequestedNotification($documentApplication, $document),
    );

    Notification::route('mail', $email)->notify(
        new LeasePacketSentNotification($leaseTenancy),
    );

    Notification::route('mail', $email)->notify(
        new MoveInCompletedNotification($moveInTenancy),
    );

    $this->info("Sent 3 preview workflow emails to {$email}.");

    return self::SUCCESS;
})->purpose('Send preview leasing workflow emails to a target inbox');
