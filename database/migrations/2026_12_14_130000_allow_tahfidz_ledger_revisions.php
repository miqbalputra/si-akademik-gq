<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diniyyah_ledger_revisions', function (Blueprint $table) {
            // A Tahfidz revision belongs to the ledger, not to a Diniyyah assessment.
            $table->foreignId('assessment_set_id')->nullable()->change();
            $table->json('tahfidz_student_ids')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('diniyyah_ledger_revisions')->whereNull('assessment_set_id')->exists()) {
            throw new RuntimeException('Riwayat revisi Tahfidz masih digunakan. Pembatalan migrasi dihentikan.');
        }
        Schema::table('diniyyah_ledger_revisions', function (Blueprint $table) {
            $table->foreignId('assessment_set_id')->nullable(false)->change();
            $table->dropColumn('tahfidz_student_ids');
        });
    }
};
