<?php

namespace Database\Seeders;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenancy;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $admin = User::query()->updateOrCreate([
            'email' => 'admin@raufex.test',
        ], [
            'name' => 'Raulfex Admin',
            'phone' => '+27 10 000 0000',
            'status' => 'active',
            'password' => 'password',
        ]);

        $agent = User::query()->updateOrCreate([
            'email' => 'agent@raufex.test',
        ], [
            'name' => 'Leasing Agent',
            'phone' => '+27 10 000 0001',
            'status' => 'active',
            'password' => 'password',
        ]);

        $admin->syncRoles(['admin']);
        $agent->syncRoles(['agent']);

        if (! app()->isLocal()) {
            return;
        }

        $demoAsset = static function (string $title, string $startColor, string $endColor): string {
            $safeTitle = htmlspecialchars($title, ENT_QUOTES);
            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="1600" height="1000" viewBox="0 0 1600 1000">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
      <stop stop-color="{$startColor}" />
      <stop offset="1" stop-color="{$endColor}" />
    </linearGradient>
  </defs>
  <rect width="1600" height="1000" fill="url(#g)" />
  <circle cx="1360" cy="180" r="180" fill="rgba(255,255,255,0.12)" />
  <circle cx="250" cy="800" r="240" fill="rgba(255,255,255,0.08)" />
  <text x="120" y="470" fill="#ffffff" font-family="Arial, sans-serif" font-size="86" font-weight="700">{$safeTitle}</text>
  <text x="120" y="560" fill="rgba(255,255,255,0.88)" font-family="Arial, sans-serif" font-size="34">Raulfex demo property media seeded from Laravel</text>
</svg>
SVG;

            return 'data:image/svg+xml;utf8,'.rawurlencode($svg);
        };

        $property = Property::query()->updateOrCreate([
            'slug' => 'maboneng-lofts',
        ], [
            'name' => 'Maboneng Lofts',
            'property_type' => 'apartment',
            'listing_type' => Property::LISTING_TYPE_RENT,
            'marketing_status' => Property::MARKETING_STATUS_ACTIVE,
            'address_line_1' => '12 Fox Street',
            'suburb' => 'Maboneng',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'postal_code' => '2094',
            'country' => 'South Africa',
            'description' => 'Adaptive loft apartments for young professionals and remote-first teams.',
            'headline' => 'Industrial-style loft living with secure access and flexible move-in options.',
            'card_image' => $demoAsset('Maboneng Lofts', '#111827', '#f97316'),
            'hero_image' => $demoAsset('Industrial Loft Homes', '#7c2d12', '#fdba74'),
            'gallery_images' => [
                $demoAsset('Open-plan living', '#1e293b', '#f59e0b'),
                $demoAsset('Sunlit bedrooms', '#7c2d12', '#fb923c'),
                $demoAsset('Secure rooftop access', '#1d4ed8', '#60a5fa'),
            ],
            'amenities' => [
                '24/7 access control',
                'Fibre-ready units',
                'Backup water supply',
                'Secure parking',
                'On-site maintenance support',
            ],
            'year_built' => 2018,
            'parking_bays' => 12,
            'agent_name' => 'Raulfex Leasing Desk',
            'agent_email' => 'leasing@raulfex.com',
            'agent_phone' => '+27 10 446 9021',
            'agent_whatsapp' => '+27 82 446 9021',
            'published_at' => now()->subDays(10),
        ]);

        $unitA101 = Unit::query()->updateOrCreate([
            'property_id' => $property->id,
            'code' => 'A101',
        ], [
            'name' => 'Studio Loft A101',
            'bedrooms' => 1,
            'bathrooms' => 1,
            'area_sqm' => 48,
            'floor' => '1',
            'monthly_rent' => 8900,
            'deposit_amount' => 8900,
            'status' => Unit::STATUS_VACANT,
            'reserved_application_id' => null,
            'available_from' => now()->addDays(7),
        ]);

        Unit::query()->updateOrCreate([
            'property_id' => $property->id,
            'code' => 'A102',
        ], [
            'name' => 'Corner Loft A102',
            'bedrooms' => 2,
            'bathrooms' => 1,
            'area_sqm' => 63,
            'floor' => '1',
            'monthly_rent' => 11250,
            'deposit_amount' => 11250,
            'status' => Unit::STATUS_VACANT,
            'reserved_application_id' => null,
            'available_from' => now()->addDays(21),
        ]);

        $unitA103 = Unit::query()->updateOrCreate([
            'property_id' => $property->id,
            'code' => 'A103',
        ], [
            'name' => 'Skyline Loft A103',
            'bedrooms' => 1,
            'bathrooms' => 1,
            'area_sqm' => 55,
            'floor' => '2',
            'monthly_rent' => 9700,
            'deposit_amount' => 9700,
            'status' => Unit::STATUS_OCCUPIED,
            'reserved_application_id' => null,
            'available_from' => null,
        ]);

        $unitA104 = Unit::query()->updateOrCreate([
            'property_id' => $property->id,
            'code' => 'A104',
        ], [
            'name' => 'Garden Loft A104',
            'bedrooms' => 1,
            'bathrooms' => 1,
            'area_sqm' => 51,
            'floor' => '2',
            'monthly_rent' => 9150,
            'deposit_amount' => 9150,
            'status' => Unit::STATUS_MAINTENANCE,
            'reserved_application_id' => null,
            'available_from' => now()->addDays(28),
        ]);

        $applicationOne = Application::query()->updateOrCreate([
            'reference' => 'APP-2026-0001',
        ], [
            'property_id' => $property->id,
            'unit_id' => null,
            'assigned_agent_id' => $agent->id,
            'full_name' => 'Nomvula Dlamini',
            'email' => 'nomvula@example.com',
            'phone' => '+27 82 000 0001',
            'desired_move_in_date' => now()->addDays(14),
            'source' => 'Website inquiry',
            'message' => 'Looking for a quiet space close to the CBD and flexible move-in timing.',
            'status' => Application::STATUS_SUBMITTED,
            'internal_notes' => 'High-intent applicant. Wants to move quickly.',
        ]);

        $applicationTwo = Application::query()->updateOrCreate([
            'reference' => 'APP-2026-0002',
        ], [
            'property_id' => $property->id,
            'unit_id' => $unitA101->id,
            'assigned_agent_id' => $agent->id,
            'full_name' => 'Anele Khumalo',
            'email' => 'anele@example.com',
            'phone' => '+27 82 000 0002',
            'desired_move_in_date' => now()->addDays(10),
            'source' => 'WhatsApp referral',
            'message' => 'Needs proof-of-income review before approval.',
            'status' => Application::STATUS_DOCS_REQUIRED,
            'internal_notes' => 'Requested bank statements and updated payslip.',
        ]);

        ApplicationDocument::query()->updateOrCreate([
            'application_id' => $applicationOne->id,
            'document_type' => 'id_document',
        ], [
            'label' => 'South African ID',
            'file_path' => 'demo/id-nomvula.pdf',
            'original_name' => 'nomvula-id.pdf',
            'mime_type' => 'application/pdf',
            'verification_status' => ApplicationDocument::STATUS_PENDING,
        ]);

        ApplicationDocument::query()->updateOrCreate([
            'application_id' => $applicationTwo->id,
            'document_type' => 'bank_statement',
        ], [
            'label' => 'Latest Bank Statement',
            'file_path' => 'demo/bank-anele.pdf',
            'original_name' => 'anele-bank-statement.pdf',
            'mime_type' => 'application/pdf',
            'verification_status' => ApplicationDocument::STATUS_NEEDS_UPDATE,
            'verified_by' => $agent->id,
            'verified_at' => now()->subDay(),
        ]);

        ApplicationDocument::query()->updateOrCreate([
            'application_id' => $applicationTwo->id,
            'document_type' => 'proof_of_income',
        ], [
            'label' => 'Payslip',
            'file_path' => 'demo/income-anele.pdf',
            'original_name' => 'anele-payslip.pdf',
            'mime_type' => 'application/pdf',
            'verification_status' => ApplicationDocument::STATUS_VERIFIED,
            'verified_by' => $agent->id,
            'verified_at' => now()->subDay(),
        ]);

        $applicationThree = Application::query()->updateOrCreate([
            'reference' => 'APP-2026-0003',
        ], [
            'property_id' => $property->id,
            'unit_id' => Unit::query()->where('property_id', $property->id)->where('code', 'A102')->value('id'),
            'assigned_agent_id' => $agent->id,
            'full_name' => 'Sipho Maseko',
            'email' => 'sipho@example.com',
            'phone' => '+27 82 000 0003',
            'desired_move_in_date' => now()->addDays(5),
            'source' => 'Property24',
            'message' => 'Ready to sign once lease terms are issued.',
            'status' => Application::STATUS_APPROVED,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now()->subDays(2),
            'approved_by' => $admin->id,
            'approved_at' => now()->subDays(2),
            'internal_notes' => 'Approved and waiting for lease packet.',
        ]);

        $unitA102 = Unit::query()->where('property_id', $property->id)->where('code', 'A102')->firstOrFail();
        $unitA102->forceFill([
            'status' => Unit::STATUS_RESERVED,
            'reserved_application_id' => null,
        ])->save();

        $leaseThree = Lease::query()->updateOrCreate([
            'application_id' => $applicationThree->id,
        ], [
            'property_id' => $property->id,
            'unit_id' => $unitA102->id,
            'resident_name' => $applicationThree->full_name,
            'resident_email' => $applicationThree->email,
            'resident_phone' => $applicationThree->phone,
            'status' => Lease::STATUS_DRAFT,
            'rent_amount' => $unitA102->monthly_rent,
            'deposit_amount' => $unitA102->deposit_amount,
            'starts_on' => $applicationThree->desired_move_in_date,
        ]);

        Tenancy::query()->updateOrCreate([
            'lease_id' => $leaseThree->id,
        ], [
            'property_id' => $property->id,
            'unit_id' => $unitA102->id,
            'resident_name' => $applicationThree->full_name,
            'resident_email' => $applicationThree->email,
            'resident_phone' => $applicationThree->phone,
            'status' => Tenancy::STATUS_UPCOMING,
            'move_in_date' => $applicationThree->desired_move_in_date,
            'monthly_rent' => $unitA102->monthly_rent,
            'deposit_held' => $unitA102->deposit_amount,
            'balance' => 0,
        ]);

        $applicationFour = Application::query()->updateOrCreate([
            'reference' => 'APP-2026-0004',
        ], [
            'property_id' => $property->id,
            'unit_id' => $unitA103->id,
            'assigned_agent_id' => $agent->id,
            'full_name' => 'Thando Nkosi',
            'email' => 'thando@example.com',
            'phone' => '+27 82 000 0004',
            'desired_move_in_date' => now()->subDays(12),
            'source' => 'Returning customer',
            'message' => 'Transferred from another Raulfex-managed property.',
            'status' => Application::STATUS_CONVERTED,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now()->subDays(25),
            'approved_by' => $admin->id,
            'approved_at' => now()->subDays(20),
            'internal_notes' => 'Active resident.',
        ]);

        $leaseFour = Lease::query()->updateOrCreate([
            'application_id' => $applicationFour->id,
        ], [
            'property_id' => $property->id,
            'unit_id' => $unitA103->id,
            'resident_name' => $applicationFour->full_name,
            'resident_email' => $applicationFour->email,
            'resident_phone' => $applicationFour->phone,
            'status' => Lease::STATUS_ACTIVE,
            'rent_amount' => $unitA103->monthly_rent,
            'deposit_amount' => $unitA103->deposit_amount,
            'starts_on' => now()->subDays(15),
            'sent_at' => now()->subDays(22),
            'signed_at' => now()->subDays(20),
            'countersigned_at' => now()->subDays(19),
        ]);

        Tenancy::query()->updateOrCreate([
            'lease_id' => $leaseFour->id,
        ], [
            'property_id' => $property->id,
            'unit_id' => $unitA103->id,
            'resident_name' => $applicationFour->full_name,
            'resident_email' => $applicationFour->email,
            'resident_phone' => $applicationFour->phone,
            'status' => Tenancy::STATUS_ACTIVE,
            'move_in_date' => now()->subDays(12),
            'monthly_rent' => $unitA103->monthly_rent,
            'deposit_held' => $unitA103->deposit_amount,
            'balance' => 0,
        ]);
    }
}
