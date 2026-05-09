<?php

namespace Tests\Feature\Api;

use App\Models\Application;
use App\Models\Property;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicApplicationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_public_application(): void
    {
        $property = Property::query()->create([
            'name' => 'Maboneng Lofts',
            'slug' => 'maboneng-lofts',
            'property_type' => 'apartment',
            'marketing_status' => 'active',
            'address_line_1' => '12 Fox Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
            'published_at' => now(),
        ]);

        $response = $this->postJson('/api/applications', [
            'propertySlug' => $property->slug,
            'fullName' => 'Client Side Applicant',
            'email' => 'client@example.com',
            'phone' => '+27 82 000 1111',
            'moveInDate' => now()->addWeek()->toDateString(),
            'message' => 'Looking for something close to the CBD.',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('status', Application::STATUS_SUBMITTED);

        $this->assertDatabaseHas('applications', [
            'property_id' => $property->id,
            'email' => 'client@example.com',
            'status' => Application::STATUS_SUBMITTED,
        ]);
    }

    public function test_it_saves_uploaded_documents_for_an_application(): void
    {
        $property = Property::query()->create([
            'name' => 'Maboneng Lofts',
            'slug' => 'maboneng-lofts',
            'property_type' => 'apartment',
            'marketing_status' => 'active',
            'address_line_1' => '12 Fox Street',
            'city' => 'Johannesburg',
            'province' => 'Gauteng',
            'country' => 'South Africa',
            'published_at' => now(),
        ]);

        $application = Application::query()->create([
            'reference' => 'APP-API-0001',
            'property_id' => $property->id,
            'full_name' => 'Client Side Applicant',
            'email' => 'client@example.com',
            'status' => Application::STATUS_SUBMITTED,
        ]);

        $response = $this->postJson('/api/applications/upload', [
            'appId' => $application->id,
            'documents' => [
                [
                    'name' => 'Proof of Income',
                    'fileName' => 'income.pdf',
                    'path' => 'applications/1/income.pdf',
                    'mimeType' => 'application/pdf',
                ],
            ],
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('documentsCount', 1);

        $this->assertDatabaseHas('application_documents', [
            'application_id' => $application->id,
            'label' => 'Proof of Income',
            'original_name' => 'income.pdf',
        ]);
    }
}
