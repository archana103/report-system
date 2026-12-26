<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Follow-up status for enquiries (same steps as the Arena / Trade Data / Price Tracker leads)
        foreach (['contact_us', 'request_forms', 'blog_requests'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('status', 20)->default('new')->index();
            });
        }

        // Publish control for blogs (press releases and case studies already have Active / Inactive)
        Schema::table('blogs', function (Blueprint $t) {
            $t->string('status', 20)->default('Active')->index();
        });
    }

    public function down(): void
    {
        foreach (['contact_us', 'request_forms', 'blog_requests'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('status'));
        }
        Schema::table('blogs', fn (Blueprint $t) => $t->dropColumn('status'));
    }
};
