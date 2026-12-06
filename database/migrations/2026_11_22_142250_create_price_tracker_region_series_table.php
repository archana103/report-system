<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_tracker_region_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_tracker_id')->constrained('price_trackers')->cascadeOnDelete();
            // Fixed region keys: north_america, europe, asia_pacific, latin_america, middle_east_africa
            $table->string('region', 50);
            $table->json('drivers')->nullable(); // ordered array of driver strings
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['price_tracker_id', 'region'], 'ptrs_tracker_region_unique');
            $table->index(['price_tracker_id', 'is_active'], 'ptrs_tracker_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_tracker_region_series');
    }
};
