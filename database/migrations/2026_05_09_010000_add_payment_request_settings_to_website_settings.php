<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_settings', function (Blueprint $table) {
            $table->string('payment_link')->nullable()->after('lease_email_bcc');
            $table->string('bank_name')->nullable()->after('payment_link');
            $table->string('bank_account_name')->nullable()->after('bank_name');
            $table->string('bank_account_number')->nullable()->after('bank_account_name');
            $table->string('bank_branch_code')->nullable()->after('bank_account_number');
            $table->string('bank_reference_format')->nullable()->after('bank_branch_code');
            $table->string('payment_email_subject')->nullable()->after('bank_reference_format');
            $table->text('payment_email_body')->nullable()->after('payment_email_subject');
            $table->string('payment_email_from_name')->nullable()->after('payment_email_body');
            $table->string('payment_email_from_address')->nullable()->after('payment_email_from_name');
            $table->string('payment_email_cc')->nullable()->after('payment_email_from_address');
            $table->string('payment_email_bcc')->nullable()->after('payment_email_cc');
        });
    }

    public function down(): void
    {
        Schema::table('website_settings', function (Blueprint $table) {
            $table->dropColumn([
                'payment_link',
                'bank_name',
                'bank_account_name',
                'bank_account_number',
                'bank_branch_code',
                'bank_reference_format',
                'payment_email_subject',
                'payment_email_body',
                'payment_email_from_name',
                'payment_email_from_address',
                'payment_email_cc',
                'payment_email_bcc',
            ]);
        });
    }
};
