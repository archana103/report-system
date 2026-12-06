<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_trackers', function (Blueprint $table) {
            $table->unsignedBigInteger('report_id')->nullable()->after('id');
            $table->foreign('report_id')->references('id')->on('report_lists')->nullOnDelete();
            $table->index('report_id');
        });
    }

    public function down(): void
    {
        Schema::table('price_trackers', function (Blueprint $table) {
            $table->dropForeign(['report_id']);
            $table->dropIndex(['report_id']);
            $table->dropColumn('report_id');
        });
    }
};
