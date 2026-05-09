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
        Schema::table('tenancies', function (Blueprint $table) {
            $table->unsignedTinyInteger('billing_day_of_month')
                ->default(1)
                ->after('move_out_date');
            $table->unsignedTinyInteger('billing_grace_days')
                ->default(3)
                ->after('billing_day_of_month');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenancies', function (Blueprint $table) {
            $table->dropColumn([
                'billing_day_of_month',
                'billing_grace_days',
            ]);
        });
    }
};
