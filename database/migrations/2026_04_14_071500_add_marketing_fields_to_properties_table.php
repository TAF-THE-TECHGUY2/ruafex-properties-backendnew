<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('listing_type')->default('rent')->after('property_type');
            $table->string('headline')->nullable()->after('description');
            $table->text('card_image')->nullable()->after('headline');
            $table->text('hero_image')->nullable()->after('card_image');
            $table->json('gallery_images')->nullable()->after('hero_image');
            $table->json('amenities')->nullable()->after('gallery_images');
            $table->unsignedSmallInteger('year_built')->nullable()->after('amenities');
            $table->unsignedSmallInteger('parking_bays')->nullable()->after('year_built');
            $table->string('agent_name')->nullable()->after('parking_bays');
            $table->string('agent_email')->nullable()->after('agent_name');
            $table->string('agent_phone')->nullable()->after('agent_email');
            $table->string('agent_whatsapp')->nullable()->after('agent_phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn([
                'listing_type',
                'headline',
                'card_image',
                'hero_image',
                'gallery_images',
                'amenities',
                'year_built',
                'parking_bays',
                'agent_name',
                'agent_email',
                'agent_phone',
                'agent_whatsapp',
            ]);
        });
    }
};
