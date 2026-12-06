<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_tracker_leads', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->string('work_email');
            $table->string('company');
            $table->foreignId('price_tracker_id')->nullable()->constrained('price_trackers')->nullOnDelete();
            $table->unsignedBigInteger('price_tracker_region_series_id')->nullable();
            $table->foreign('price_tracker_region_series_id', 'ptl_series_fk')
                  ->references('id')->on('price_tracker_region_series')
                  ->nullOnDelete();
            $table->string('unlock_context')->nullable(); // e.g. "analyst_outlook"
            $table->timestamp('consent_at')->nullable();
            $table->timestamps();

            $table->index(['price_tracker_id', 'created_at'], 'ptl_tracker_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_tracker_leads');
    }
};
