<?php

namespace Tests\Feature\Leasing;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verifying_the_last_required_document_moves_the_application_into_review(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$application, $document] = $this->makeFixture();

        $response = $this->actingAs($admin)->patch(
            route('leasing.applications.documents.verify', [$application, $document]),
        );

        $response->assertRedirect(
            route('leasing.applications.show', $application, absolute: false),
        );

        $document->refresh();
        $application->refresh();

        $this->assertSame(ApplicationDocument::STATUS_VERIFIED, $document->verification_status);
        $this->assertSame($admin->id, $document->verified_by);
        $this->assertSame(Application::STATUS_UNDER_REVIEW, $application->status);
    }

    public function test_flagging_a_document_for_update_returns_the_application_to_docs_required(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        [$application, $document] = $this->makeFixture(Application::STATUS_UNDER_REVIEW, ApplicationDocument::STATUS_VERIFIED);

        $response = $this->actingAs($admin)->patch(
            route('leasing.applications.documents.needs-update', [$application, $document]),
        );

        $response->assertRedirect(
            route('leasing.applications.show', $application, absolute: false),
        );

        $document->refresh();
        $application->refresh();

        $this->assertSame(ApplicationDocument::STATUS_NEEDS_UPDATE, $document->verification_status);
        $this->assertSame(Application::STATUS_DOCS_REQUIRED, $application->status);
    }

    /**
     * @return array{0: Application, 1: ApplicationDocument}
     */
    private function makeFixture(
        string $applicationStatus = Application::STATUS_DOCS_REQUIRED,
        string $documentStatus = ApplicationDocument::STATUS_PENDING,
    ): array {
        $property = Property::query()->create([
            'name' => 'Braam Campus Living',
            'slug' => 'braam-campus-living',
            'property_type' => 'apartment',
            'marketing_status' => 'active',
            'address_line_1' => '18 Jorissen Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
        ]);

        $application = Application::query()->create([
            'reference' => 'APP-DOC-0001',
            'property_id' => $property->id,
            'full_name' => 'Document Test',
            'email' => 'document-test@example.com',
            'phone' => '+27 82 555 0101',
            'status' => $applicationStatus,
        ]);

        $document = ApplicationDocument::query()->create([
            'application_id' => $application->id,
            'document_type' => 'bank_statement',
            'label' => 'Bank Statement',
            'file_path' => 'demo/test-bank.pdf',
            'original_name' => 'test-bank.pdf',
            'mime_type' => 'application/pdf',
            'verification_status' => $documentStatus,
        ]);

        return [$application, $document];
    }
}
