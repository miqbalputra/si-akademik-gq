<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_card_subject_settings', function (Blueprint $table): void {
            $table->foreignId('classroom_term_id')->primary()->constrained();
            $table->json('subjects');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('report_card_subject_settings')->exists()) {
            throw new RuntimeException('Pengaturan mata pelajaran rapor sudah tersimpan dan harus diamankan sebelum rollback.');
        }

        Schema::dropIfExists('report_card_subject_settings');
    }
};
