<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebsiteSetting;
use Illuminate\Http\JsonResponse;

class PublicWebsiteSettingsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $settings = WebsiteSetting::singleton();

        return response()->json([
            'homepageHeading' => $settings->homepage_heading,
            'homepageSubheading' => $settings->homepage_subheading,
            'contactEmail' => $settings->contact_email,
            'phoneNumber' => $settings->phone_number,
            'address' => $settings->address,
            'socialLinks' => array_filter([
                'facebook' => $settings->facebook_url,
                'instagram' => $settings->instagram_url,
                'linkedin' => $settings->linkedin_url,
                'x' => $settings->x_url,
                'youtube' => $settings->youtube_url,
            ]),
        ]);
    }
}
