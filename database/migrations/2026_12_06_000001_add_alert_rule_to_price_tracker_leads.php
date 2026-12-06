<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Price alert conditions set by website visitors
 * (e.g. "price falls below $4.20/kg" or "price drops more than 5%").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_tracker_leads', function (Blueprint $table) {
            $table->json('alert_rule')->nullable()->after('unlock_context');
            $table->boolean('alert_active')->default(true)->after('alert_rule');
            $table->string('alert_last_period', 10)->nullable()->after('alert_active');
            $table->timestamp('alert_last_sent_at')->nullable()->after('alert_last_period');
        });
    }

    public function down(): void
    {
        Schema::table('price_tracker_leads', function (Blueprint $table) {
            $table->dropColumn(['alert_rule', 'alert_active', 'alert_last_period', 'alert_last_sent_at']);
        });
    }
};
