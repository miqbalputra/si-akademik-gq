<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('rpps', 'promes_slot')) {
            Schema::table('rpps', fn (Blueprint $table) => $table->string('promes_slot', 64)->nullable()->index());
        }
        if (! Schema::hasColumn('diniyyah_class_journals', 'rpp_id')) {
            // SQLite table rebuilds lose the WHERE clause of the active-journal unique index.
            \Illuminate\Support\Facades\DB::statement(
                'ALTER TABLE diniyyah_class_journals ADD COLUMN rpp_id BIGINT NULL REFERENCES rpps(id) ON DELETE RESTRICT'
            );
            Schema::table('diniyyah_class_journals', fn (Blueprint $table) => $table->index('rpp_id'));
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Pertahankan relasi RPP dan jurnal saat mengembalikan versi aplikasi.');
    }
};
