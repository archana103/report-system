<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_trackers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category'); // Agriculture, Chemicals, Paper, Energy, Semiconductors
            $table->string('benchmark_label')->nullable();
            $table->string('currency', 10)->default('USD');
            $table->string('unit'); // kg, tonne, etc.
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_trackers');
    }
};
