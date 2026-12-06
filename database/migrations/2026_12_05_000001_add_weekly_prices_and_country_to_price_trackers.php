<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Price tracker v3
 * - weekly prices per region (from the "Weekly Data" sheet of the upload file)
 * - the country whose prices are in a region's file (other countries open the sample form)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_tracker_weekly_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('price_tracker_region_series_id');
            $table->foreign('price_tracker_region_series_id', 'ptwp_series_fk')
                  ->references('id')->on('price_tracker_region_series')
                  ->cascadeOnDelete();
            $table->date('week_start'); // Monday of the week
            $table->decimal('price_usd', 15, 4);
            $table->decimal('growth_rate_percentage', 8, 4)->nullable();
            $table->timestamps();

            $table->unique(['price_tracker_region_series_id', 'week_start'], 'ptwp_series_week_unique');
        });

        Schema::table('price_tracker_region_series', function (Blueprint $table) {
            $table->string('country', 100)->nullable()->after('region');
        });
    }

    public function down(): void
    {
        Schema::table('price_tracker_region_series', function (Blueprint $table) {
            $table->dropColumn('country');
        });
        Schema::dropIfExists('price_tracker_weekly_prices');
    }
};
