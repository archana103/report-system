<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Follow-up fields for price tracker leads, edited by the team in admin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_tracker_leads', function (Blueprint $table) {
            $table->string('status', 20)->default('new')->after('consent_at'); // new, contacted, qualified, converted, closed
            $table->text('admin_notes')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('price_tracker_leads', function (Blueprint $table) {
            $table->dropColumn(['status', 'admin_notes']);
        });
    }
};
