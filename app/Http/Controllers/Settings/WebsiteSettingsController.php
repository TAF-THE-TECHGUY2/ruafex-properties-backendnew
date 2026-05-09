<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\WebsiteSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WebsiteSettingsController extends Controller
{
    public function edit(): Response
    {
        $settings = WebsiteSetting::singleton();
        $this->authorize('view', $settings);

        return Inertia::render('settings/website', [
            'settings' => [
                'homepageHeading' => $settings->homepage_heading ?? '',
                'homepageSubheading' => $settings->homepage_subheading ?? '',
                'contactEmail' => $settings->contact_email ?? '',
                'phoneNumber' => $settings->phone_number ?? '',
                'address' => $settings->address ?? '',
                'facebookUrl' => $settings->facebook_url ?? '',
                'instagramUrl' => $settings->instagram_url ?? '',
                'linkedinUrl' => $settings->linkedin_url ?? '',
                'xUrl' => $settings->x_url ?? '',
                'youtubeUrl' => $settings->youtube_url ?? '',
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $settings = WebsiteSetting::singleton();
        $this->authorize('update', $settings);

        $validated = $request->validate([
            'homepage_heading' => ['nullable', 'string', 'max:180'],
            'homepage_subheading' => ['nullable', 'string', 'max:4000'],
            'contact_email' => ['nullable', 'email:rfc', 'max:180'],
            'phone_number' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:2000'],
            'facebook_url' => ['nullable', 'url', 'max:2048'],
            'instagram_url' => ['nullable', 'url', 'max:2048'],
            'linkedin_url' => ['nullable', 'url', 'max:2048'],
            'x_url' => ['nullable', 'url', 'max:2048'],
            'youtube_url' => ['nullable', 'url', 'max:2048'],
        ]);

        $settings->update([
            'homepage_heading' => $this->nullableString($validated['homepage_heading'] ?? null),
            'homepage_subheading' => $this->nullableString($validated['homepage_subheading'] ?? null),
            'contact_email' => $this->nullableString($validated['contact_email'] ?? null),
            'phone_number' => $this->nullableString($validated['phone_number'] ?? null),
            'address' => $this->nullableString($validated['address'] ?? null),
            'facebook_url' => $this->nullableString($validated['facebook_url'] ?? null),
            'instagram_url' => $this->nullableString($validated['instagram_url'] ?? null),
            'linkedin_url' => $this->nullableString($validated['linkedin_url'] ?? null),
            'x_url' => $this->nullableString($validated['x_url'] ?? null),
            'youtube_url' => $this->nullableString($validated['youtube_url'] ?? null),
        ]);

        return to_route('settings.website.edit')->with('toast', [
            'type' => 'success',
            'message' => 'Website settings updated.',
        ]);
    }

    private function nullableString(?string $value): ?string
    {
        $trimmed = is_string($value) ? trim($value) : '';

        return $trimmed === '' ? null : $trimmed;
    }
}
