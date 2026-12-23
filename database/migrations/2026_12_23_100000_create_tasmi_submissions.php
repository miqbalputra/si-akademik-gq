<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasmi_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained();
            $table->foreignId('class_enrollment_id')->constrained();
            $table->string('exam_type');
            $table->unsignedTinyInteger('juz_start');
            $table->unsignedTinyInteger('juz_end');
            $table->foreignId('tasmi_record_id')->nullable()->unique()->constrained();
            $table->string('pending_key')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasmi_submissions');
    }
};
