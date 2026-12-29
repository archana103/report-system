<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Epignosis Capacity Atlas: production capacity and output by factory, per product.
 * One product per admin form; a workbook upload replaces that product's plants, values and projects.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('capacity_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_id')->nullable();           // optional link to report_lists.id
            $table->string('product_code', 40)->nullable();                // Product Code in the workbook, e.g. GL-PE
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('vertical')->nullable();
            $table->string('unit', 40)->default('kt/yr');                  // capacity unit
            $table->unsignedSmallInteger('last_actual_year')->nullable();  // later years are forecasts
            $table->text('summary')->nullable();
            $table->string('hs_codes', 255)->nullable();
            $table->unsignedTinyInteger('open_percent')->default(20);      // share of figures shown free
            $table->json('stats')->nullable();                             // plants, countries, totals ... refreshed on upload
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 500)->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index('report_id');
        });

        Schema::create('capacity_plants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capacity_product_id')->constrained('capacity_products')->cascadeOnDelete();
            $table->string('plant_code', 40);                              // Plant ID in the workbook, e.g. PE-001
            $table->string('name', 150);
            $table->string('company', 150);
            $table->string('company_group', 20);                           // Global | Regional | Local
            $table->string('country', 100);
            $table->string('region', 40);                                  // worked out from the country
            $table->string('city', 100)->nullable();
            $table->decimal('latitude', 8, 5);
            $table->decimal('longitude', 8, 5);
            $table->string('status', 30);                                  // Operating | Under construction | Planned | Idle | Closed
            $table->unsignedSmallInteger('start_year')->nullable();
            $table->string('technology', 150)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->unique(['capacity_product_id', 'plant_code'], 'cp_product_plant_uq');
            $table->index(['capacity_product_id', 'country'], 'cp_product_country_idx');
        });

        Schema::create('capacity_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capacity_product_id')->constrained('capacity_products')->cascadeOnDelete();
            $table->foreignId('capacity_plant_id')->constrained('capacity_plants')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('capacity', 16, 3);
            $table->decimal('production', 16, 3)->nullable();
            $table->string('note', 255)->nullable();
            $table->unique(['capacity_plant_id', 'year'], 'cv_plant_year_uq');
            $table->index(['capacity_product_id', 'year'], 'cv_product_year_idx');
        });

        Schema::create('capacity_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capacity_product_id')->constrained('capacity_products')->cascadeOnDelete();
            $table->foreignId('capacity_plant_id')->constrained('capacity_plants')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('project_type', 30);                            // New plant | Expansion | Debottlenecking | Closure | Conversion
            $table->decimal('capacity_change', 16, 3);
            $table->string('project_status', 30);                          // Announced | Under construction | Completed | Cancelled
            $table->string('note', 500)->nullable();
            $table->index(['capacity_product_id', 'year'], 'cpj_product_year_idx');
        });

        Schema::create('capacity_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capacity_product_id')->constrained('capacity_products')->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('storage_path')->default('');
            $table->unsignedInteger('plant_rows')->default(0);
            $table->unsignedInteger('value_rows')->default(0);
            $table->unsignedInteger('project_rows')->default(0);
            $table->unsignedInteger('uploaded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('capacity_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capacity_product_id')->nullable()->constrained('capacity_products')->nullOnDelete();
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
            $table->index(['capacity_product_id', 'created_at'], 'cl_product_created_idx');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capacity_leads');
        Schema::dropIfExists('capacity_imports');
        Schema::dropIfExists('capacity_projects');
        Schema::dropIfExists('capacity_values');
        Schema::dropIfExists('capacity_plants');
        Schema::dropIfExists('capacity_products');
    }
};
