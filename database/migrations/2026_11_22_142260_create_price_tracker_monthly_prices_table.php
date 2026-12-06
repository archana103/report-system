<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_tracker_monthly_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('price_tracker_region_series_id');
            $table->foreign('price_tracker_region_series_id', 'ptmp_series_fk')
                  ->references('id')->on('price_tracker_region_series')
                  ->cascadeOnDelete();
            $table->date('month'); // stored as first day of month: 2026-09-01
            $table->decimal('price_usd', 15, 4);
            $table->decimal('growth_rate_percentage', 8, 4)->nullable();
            $table->timestamps();

            $table->unique(['price_tracker_region_series_id', 'month'], 'ptmp_series_month_unique');
            $table->index(['price_tracker_region_series_id', 'month'], 'ptmp_series_month_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_tracker_monthly_prices');
    }
};
