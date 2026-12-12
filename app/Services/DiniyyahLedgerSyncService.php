<?php

namespace App\Services;

use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DiniyyahLedgerSyncService
{
    /** Called after a saved score change, while the class grade lock is held. */
    public function afterScoreChange(DiniyyahAssessmentSet $set, User $teacher): void
    {
        $classroom = $set->classSubject->classroomTerm;
        $snapshot = DiniyyahLedgerSnapshot::query()
            ->where('classroom_term_id', $classroom->id)
            ->first();

        if ($snapshot?->diniyyahIsLocked()
            || $snapshot?->revisions()->whereNull('closed_at')->exists()) {
            return;
        }

        if ($snapshot) {
            $snapshot->load('rows.cells');
            if ($snapshot->rows->isNotEmpty()) {
                DB::table('diniyyah_ledger_versions')->insert([
                    'ledger_id' => $snapshot->id,
                    'ledger_data' => json_encode($snapshot->toArray(), JSON_THROW_ON_ERROR),
                    'archived_at' => now(),
                ]);
            }
        }

        $snapshot = app(DiniyyahLedgerGenerator::class)->generate(
            $classroom,
            $teacher->id,
            includeTahfidz: ! $snapshot || ($snapshot->snapshot_data['layout_version'] ?? '') === 'combined-v1',
            notify: false,
        );

        $subject = $set->classSubject->subject?->name ?? $set->title;
        $dispatcher = app(NotificationDispatcher::class);
        $dispatcher->dispatchToHomeroomTeacher(
            $classroom->id,
            "Nilai {$subject} diperbarui",
            "Nilai {$subject} kelas {$classroom->name} baru diperbarui oleh {$teacher->name}. Leger otomatis disinkronkan; buka leger untuk melihat nilai terbaru.",
            'diniyyah_score_updated',
            route('diniyyah.ledger.show', $snapshot),
            'info',
        );
    }
}
