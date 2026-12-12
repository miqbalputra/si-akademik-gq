<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_presence_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled');
        });

        DB::table('user_presence_settings')->insert(['id' => 1, 'enabled' => false]);
    }

    public function down(): void
    {
        Schema::dropIfExists('user_presence_settings');
    }
};
