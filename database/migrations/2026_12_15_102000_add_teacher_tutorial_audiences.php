<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_tutorials', function (Blueprint $table) {
            $table->string('audience', 20)->default('all');
        });

        DB::table('teacher_tutorials')
            ->where('drive_url', 'like', 'https://drive.google.com/file/d/1MtbJgPGp1NEHc1oVMgbpqVt5uBrgcvdf/%')
            ->update(['audience' => 'homeroom']);

        Schema::create('teacher_tutorial_recipients', function (Blueprint $table) {
            $table->foreignId('tutorial_id')->constrained('teacher_tutorials')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['tutorial_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_tutorial_recipients');
        Schema::table('teacher_tutorials', fn (Blueprint $table) => $table->dropColumn('audience'));
    }
};
