<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diniyyah_assessment_sets', function (Blueprint $table): void {
            $table->timestamp('sent_to_homeroom_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('diniyyah_assessment_sets', function (Blueprint $table): void {
            $table->dropColumn('sent_to_homeroom_at');
        });
    }
};
