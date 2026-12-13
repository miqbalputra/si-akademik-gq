<?php

namespace App\Services;

use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DiniyyahLedgerSyncService
{
    public function needsRefresh(DiniyyahLedgerSnapshot $snapshot): bool
    {
        if ($snapshot->status !== 'draft' || $snapshot->revisions()->whereNull('closed_at')->exists()) {
            return false;
        }

        $data = $snapshot->snapshot_data;
        $combined = app(DiniyyahCombinedLedger::class);
        if (($data['layout_version'] ?? '') !== 'combined-v1') {
            return ! $snapshot->diniyyahIsLocked() && $combined->diniyyahHasChanged($snapshot);
        }

        // Never rebuild a historical or partially sealed draft without its original safeguards.
        if (! $snapshot->supportsDraftSync()) {
            return false;
        }

        $roster = $snapshot->classroomTerm->enrollments()->where('status', 'active')->forVisibleStudents()
            ->with('student:id,name,nis')->orderBy('roll_number')->orderBy('student_id')->get()
            ->map(fn ($entry) => [$entry->id, $entry->student->name, $entry->student->nis]);
        $saved = $snapshot->rows()->orderBy('row_number')->get()
            ->map(fn ($row) => [(int) $row->class_enrollment_id, $row->student_name, $row->student_nis]);

        return ($data['kkm_stale'] ?? false)
            || $roster->all() !== $saved->all()
            || $data['attendance_fingerprint'] !== app(AttendanceRecapService::class)->ledgerFingerprint($snapshot)
            || $combined->tahfidzHasChanged($snapshot)
            || $combined->diniyyahHasChanged($snapshot);
    }

    public function refreshDraft(DiniyyahLedgerSnapshot $snapshot, User $user): DiniyyahLedgerSnapshot
    {
        if (! $this->needsRefresh($snapshot)) {
            return $snapshot;
        }

        return app(DiniyyahKkmResolver::class)->withClassLocks($snapshot->classroomTerm, function () use ($snapshot, $user) {
            $current = DiniyyahLedgerSnapshot::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            if (! $this->needsRefresh($current)) {
                return $current;
            }

            $this->archive($current);

            return app(DiniyyahLedgerGenerator::class)->generate($current->classroomTerm, $user->id, notify: false);
        });
    }

    private function archive(DiniyyahLedgerSnapshot $snapshot): void
    {
        $snapshot->load('rows.cells');
        if ($snapshot->rows->isNotEmpty()) {
            DB::table('diniyyah_ledger_versions')->insert([
                'ledger_id' => $snapshot->id,
                'ledger_data' => json_encode($snapshot->toArray(), JSON_THROW_ON_ERROR),
                'archived_at' => now(),
            ]);
        }
    }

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
            $this->archive($snapshot);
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
