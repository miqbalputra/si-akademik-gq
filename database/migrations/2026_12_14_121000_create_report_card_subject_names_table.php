<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_card_subject_names', function (Blueprint $table): void {
            $table->foreignId('subject_id')->primary()->constrained('diniyyah_subjects');
            $table->string('arabic_name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('report_card_subject_names')->exists()) {
            throw new RuntimeException('Pengaturan mata pelajaran rapor sudah tersimpan dan harus diamankan sebelum rollback.');
        }

        Schema::dropIfExists('report_card_subject_names');
    }
};
