<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_terms', function (Blueprint $table) {
            $table->enum('tahfidz_report_mode', ['halaqah', 'teacher_selection'])->default('halaqah');
        });

        Schema::create('tahfidz_report_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_term_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained()->restrictOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['academic_term_id', 'student_id']);
            $table->index(['academic_term_id', 'teacher_id', 'released_at'], 'tahfidz_report_claims_teacher_index');
        });
    }

    public function down(): void
    {
        if (DB::table('tahfidz_report_claims')->exists()
            || DB::table('academic_terms')->where('tahfidz_report_mode', 'teacher_selection')->exists()) {
            throw new RuntimeException('Rollback dibatalkan karena mode pilih sendiri atau riwayat pilihan santri sudah digunakan.');
        }

        Schema::dropIfExists('tahfidz_report_claims');
        Schema::table('academic_terms', fn (Blueprint $table) => $table->dropColumn('tahfidz_report_mode'));
    }
};
