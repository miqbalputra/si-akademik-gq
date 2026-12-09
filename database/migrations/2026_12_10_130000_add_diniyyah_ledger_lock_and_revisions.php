<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('diniyyah_ledger_snapshots', function (Blueprint $table): void {
            $table->timestamp('diniyyah_locked_at')->nullable();
        });

        Schema::create('diniyyah_ledger_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ledger_id')->constrained('diniyyah_ledger_snapshots')->restrictOnDelete();
            $table->foreignId('assessment_set_id')->constrained('diniyyah_assessment_sets')->restrictOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['ledger_id', 'closed_at']);
            $table->index(['assessment_set_id', 'closed_at']);
        });

        Schema::create('diniyyah_ledger_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ledger_id')->constrained('diniyyah_ledger_snapshots')->restrictOnDelete();
            $table->json('ledger_data');
            $table->timestamp('archived_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diniyyah_ledger_versions');
        Schema::dropIfExists('diniyyah_ledger_revisions');
        Schema::table('diniyyah_ledger_snapshots', function (Blueprint $table): void {
            $table->dropColumn('diniyyah_locked_at');
        });
    }
};
