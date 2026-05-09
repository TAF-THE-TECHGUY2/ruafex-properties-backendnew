<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_settings', function (Blueprint $table) {
            $table->string('lease_email_subject')->nullable()->after('youtube_url');
            $table->text('lease_email_body')->nullable()->after('lease_email_subject');
            $table->string('lease_email_from_name')->nullable()->after('lease_email_body');
            $table->string('lease_email_from_address')->nullable()->after('lease_email_from_name');
            $table->string('lease_email_cc')->nullable()->after('lease_email_from_address');
            $table->string('lease_email_bcc')->nullable()->after('lease_email_cc');
        });
    }

    public function down(): void
    {
        Schema::table('website_settings', function (Blueprint $table) {
            $table->dropColumn([
                'lease_email_subject',
                'lease_email_body',
                'lease_email_from_name',
                'lease_email_from_address',
                'lease_email_cc',
                'lease_email_bcc',
            ]);
        });
    }
};
