<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Epignosis Arena: market share shift and competitive intensity, one page per market.
 * Each market is filled from the "Epignosis Arena - Upload Format" workbook and can
 * optionally be linked to a report.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arena_markets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_id')->nullable();          // optional link to report_lists.id
            $table->string('market_code', 40)->nullable();                 // Market ID in the workbook, e.g. JP-FORK
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category')->nullable();
            $table->string('geography', 100)->nullable();
            $table->string('unit', 30)->default('USD m');                   // unit of market size
            $table->text('summary')->nullable();
            $table->json('weights')->nullable();                           // per-market score weights (%)
            $table->json('scales')->nullable();                            // per-market full-score values
            $table->unsignedTinyInteger('open_percent')->default(20);      // share of figures shown free
            $table->json('stats')->nullable();                             // years, companies, latest score ... refreshed on upload
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 500)->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index('report_id');
        });

        Schema::create('arena_market_sizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('arena_market_id')->constrained('arena_markets')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('size', 20, 2);
            $table->unique(['arena_market_id', 'year']);
        });

        Schema::create('arena_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('arena_market_id')->constrained('arena_markets')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('company', 150);
            $table->string('company_group', 20);                           // Global leader | Global | Regional | Local | Others
            $table->string('hq_country', 100)->nullable();
            $table->decimal('share', 6, 2);
            $table->index(['arena_market_id', 'year']);
        });

        Schema::create('arena_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('arena_market_id')->constrained('arena_markets')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('company', 150);
            $table->string('event', 10);                                   // Entry | Exit
            $table->string('note', 500)->nullable();
        });

        Schema::create('arena_signals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('arena_market_id')->constrained('arena_markets')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('price_change', 8, 2)->nullable();             // % year on year (Price Tracker)
            $table->decimal('import_share', 6, 2)->nullable();             // % of market (Trade Data); empty = not used
            $table->string('note', 255)->nullable();
            $table->unique(['arena_market_id', 'year']);
        });

        Schema::create('arena_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('arena_market_id')->constrained('arena_markets')->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('storage_path')->default('');
            $table->unsignedInteger('share_rows')->default(0);
            $table->unsignedSmallInteger('years')->default(0);
            $table->unsignedInteger('uploaded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('arena_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('arena_market_id')->nullable()->constrained('arena_markets')->nullOnDelete();
            $table->string('full_name');
            $table->string('work_email');
            $table->string('company');
            $table->string('phone', 40)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('subject', 100)->nullable();
            $table->text('requirement')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->string('status', 20)->default('new');
            $table->text('admin_notes')->nullable();
            $table->timestamps();
            $table->index(['arena_market_id', 'created_at'], 'al_market_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('arena_leads');
        Schema::dropIfExists('arena_imports');
        Schema::dropIfExists('arena_signals');
        Schema::dropIfExists('arena_events');
        Schema::dropIfExists('arena_shares');
        Schema::dropIfExists('arena_market_sizes');
        Schema::dropIfExists('arena_markets');
    }
};
