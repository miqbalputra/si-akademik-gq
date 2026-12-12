<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_input_access', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled');
        });

        DB::table('grade_input_access')->insert(['id' => 1, 'enabled' => true]);

        Schema::create('grade_input_access_changes', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->timestamp('changed_at');
        });
    }

    public function down(): void
    {
        if (DB::table('grade_input_access_changes')->exists()) {
            throw new RuntimeException('Riwayat perubahan akses input nilai harus diamankan sebelum rollback.');
        }

        Schema::dropIfExists('grade_input_access_changes');
        Schema::dropIfExists('grade_input_access');
    }
};
