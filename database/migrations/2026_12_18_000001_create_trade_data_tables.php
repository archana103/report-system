<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trade Data portal. Each dataset is one page on the website, filled from one
 * "Trade Data Export" workbook (sheets: Shipments, Monthly Trade, Partner Split, Read Me).
 * Datasets do not depend on any report.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_datasets', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('summary')->nullable();
            $table->string('reporter_country', 100)->default('India');
            $table->string('currency', 10)->default('USD');
            $table->unsignedTinyInteger('open_percent')->default(20);   // share of data shown free on the website
            $table->json('open_hs_codes')->nullable();                 // HS lines shown in full as samples
            $table->string('partner_period_label', 100)->nullable();   // e.g. "Jan–Nov 2026", from the Partner Split header
            $table->json('meta')->nullable();                          // Read Me details (client, period, generated ...)
            $table->json('stats')->nullable();                         // counts and month range, refreshed on each upload
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 500)->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('trade_data_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_dataset_id')->constrained('trade_datasets')->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('storage_path')->default('');
            $table->string('status', 20)->default('imported');
            $table->unsignedInteger('monthly_rows')->default(0);
            $table->unsignedInteger('partner_rows')->default(0);
            $table->unsignedInteger('shipment_rows')->default(0);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_monthly_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_dataset_id')->constrained('trade_datasets')->cascadeOnDelete();
            $table->date('month');
            $table->string('flow', 10);                // Import | Export
            $table->string('hs_code', 12);
            $table->string('product');
            $table->string('unit', 20)->nullable();
            $table->decimal('value_usd', 20, 2);
            $table->decimal('quantity', 20, 3)->nullable();
            $table->index(['trade_dataset_id', 'hs_code', 'flow', 'month'], 'tmv_lookup_idx');
        });

        Schema::create('trade_partner_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_dataset_id')->constrained('trade_datasets')->cascadeOnDelete();
            $table->string('flow', 10);
            $table->string('hs_code', 12);
            $table->string('product');
            $table->string('partner_iso', 3)->nullable();
            $table->string('partner_country', 100);
            $table->decimal('value_usd', 20, 2);
            $table->index(['trade_dataset_id', 'hs_code', 'flow'], 'tpv_lookup_idx');
        });

        Schema::create('trade_shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_dataset_id')->constrained('trade_datasets')->cascadeOnDelete();
            $table->string('record_id', 50)->nullable();
            $table->date('shipment_date');
            $table->string('flow', 10);
            $table->string('hs_code', 12);
            $table->string('product');
            $table->string('partner_iso', 3)->nullable();
            $table->string('partner_country', 100)->nullable();
            $table->string('port', 120)->nullable();
            $table->string('buyer', 150)->nullable();
            $table->string('supplier', 150)->nullable();
            $table->decimal('quantity', 20, 3)->nullable();
            $table->string('unit', 20)->nullable();
            $table->decimal('unit_value_usd', 20, 4)->nullable();
            $table->decimal('value_usd', 20, 2)->nullable();
            $table->string('mode', 20)->nullable();
            $table->index(['trade_dataset_id', 'hs_code', 'flow', 'shipment_date'], 'tsh_lookup_idx');
        });

        Schema::create('trade_data_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_dataset_id')->nullable()->constrained('trade_datasets')->nullOnDelete();
            $table->string('full_name');
            $table->string('work_email');
            $table->string('company');
            $table->string('phone', 40)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('usage', 20)->nullable();           // Business | Personal
            $table->string('subject', 100)->nullable();        // Request full dataset, Ask for pricing ...
            $table->string('hs_interest', 255)->nullable();
            $table->text('requirement')->nullable();
            $table->string('viewed_hs', 12)->nullable();       // HS line on screen when the form was sent
            $table->string('viewed_flow', 10)->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->string('status', 20)->default('new');
            $table->text('admin_notes')->nullable();
            $table->timestamps();
            $table->index(['trade_dataset_id', 'created_at'], 'tdl_dataset_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_data_leads');
        Schema::dropIfExists('trade_shipments');
        Schema::dropIfExists('trade_partner_values');
        Schema::dropIfExists('trade_monthly_values');
        Schema::dropIfExists('trade_data_imports');
        Schema::dropIfExists('trade_datasets');
    }
};
