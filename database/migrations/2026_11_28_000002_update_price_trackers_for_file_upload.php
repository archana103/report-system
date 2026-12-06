<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Price tracker v2: one tracker per report, data comes from uploaded files.
 * - drivers ("What's driving prices") now live on the tracker, one list per commodity
 * - decimal_places is set automatically from the uploaded prices
 * - category is filled from the linked report's category, so it becomes optional
 * - a report can only have one tracker
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_trackers', function (Blueprint $table) {
            $table->json('drivers')->nullable()->after('unit');
            $table->unsignedTinyInteger('decimal_places')->default(2)->after('drivers');
            $table->string('category')->nullable()->change();
            $table->unique('report_id', 'price_trackers_report_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('price_trackers', function (Blueprint $table) {
            $table->dropUnique('price_trackers_report_id_unique');
            $table->dropColumn(['drivers', 'decimal_places']);
        });
    }
};
