<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const VIDEO = [
        'title' => "Cetak Rapor Griya Qur'an via Aplikasi Edu Griya Qur'an",
        'drive_url' => 'https://drive.google.com/file/d/1MtbJgPGp1NEHc1oVMgbpqVt5uBrgcvdf/view',
    ];

    public function up(): void
    {
        if (! DB::table('teacher_tutorials')->where('drive_url', self::VIDEO['drive_url'])->exists()) {
            DB::table('teacher_tutorials')->insert(self::VIDEO + ['created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('teacher_tutorials')->where(self::VIDEO)->whereColumn('created_at', 'updated_at')->delete();
    }
};
