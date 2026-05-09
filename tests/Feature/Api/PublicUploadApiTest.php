<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicUploadApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_uploads_a_public_file(): void
    {
        Storage::fake('public');

        $response = $this->post('/api/uploads', [
            'folder' => 'applications/preview',
            'file' => UploadedFile::fake()->image('profile.png'),
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('ok', true);

        Storage::disk('public')->assertExists($response->json('path'));
    }
}
