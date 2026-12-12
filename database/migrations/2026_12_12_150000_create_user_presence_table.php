<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_presence', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('session_hash', 64);
            $table->timestamp('last_seen_at')->index();
            $table->primary(['user_id', 'session_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_presence');
    }
};
