<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diniyyah_promes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('academic_term_id')->constrained()->restrictOnDelete();
            $t->foreignId('subject_id')->constrained('diniyyah_subjects')->restrictOnDelete();
            $t->unsignedTinyInteger('mustawa');
            $t->unique(['academic_term_id', 'subject_id', 'mustawa'], 'promes_scope');
            $t->foreignId('teacher_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('version')->default(1);
            $t->string('status')->default('draft');
            $t->unsignedTinyInteger('jp')->default(1);
            $t->text('goal')->nullable();
            $t->json('calendar');
            $t->json('weeks')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });
        Schema::table('diniyyah_class_journals', fn (Blueprint $t) => $t->string('promes_slot', 64)->nullable());
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback otomatis dinonaktifkan untuk melindungi riwayat Promes dan jurnal.');
    }
};
