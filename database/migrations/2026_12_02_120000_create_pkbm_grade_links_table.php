<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkbm_grade_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_term_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token', 32)->unique();
            $table->string('pin_hash');
            $table->string('access_version', 32);
            $table->json('class_subject_ids');
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pkbm_grade_links');
    }
};
