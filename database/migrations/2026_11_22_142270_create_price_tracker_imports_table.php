<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_tracker_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('price_tracker_region_series_id');
            $table->foreign('price_tracker_region_series_id', 'pti_series_fk')
                  ->references('id')->on('price_tracker_region_series')
                  ->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('storage_path');
            $table->string('status', 20)->default('pending'); // pending, completed, failed
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->json('error_summary')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['price_tracker_region_series_id', 'created_at'], 'pti_series_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_tracker_imports');
    }
};
