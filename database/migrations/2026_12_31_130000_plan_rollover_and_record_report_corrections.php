<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_report_corrections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('report_card_id')->constrained()->restrictOnDelete();
            $t->foreignId('admin_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->text('reason');
            $t->json('print_data');
            $t->timestamp('created_at');
            $t->unique(['report_card_id', 'version']);
        });
        Schema::create('semester_transitions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_id')->unique()->constrained('academic_terms')->restrictOnDelete();
            $t->foreignId('admin_id')->constrained('users')->restrictOnDelete();
            $t->date('starts_at');
            $t->date('ends_at');
            $t->unsignedInteger('report_count');
            $t->string('print_digest');
            $t->json('copy');
            $t->foreignId('target_id')->nullable()->constrained('academic_terms')->restrictOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('semester_transitions');
        Schema::dropIfExists('archive_report_corrections');
    }
};
