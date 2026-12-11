<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tahfidz_report_entries', function (Blueprint $table) {
            $table->json('not_assessed_components')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('tahfidz_report_entries')->whereNotNull('not_assessed_components')->exists()) {
            throw new RuntimeException('Rollback dibatalkan: penanda ujian Tahfidz sudah tersimpan.');
        }

        Schema::table('tahfidz_report_entries', function (Blueprint $table) {
            $table->dropColumn('not_assessed_components');
        });
    }
};
