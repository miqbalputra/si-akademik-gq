<?php

namespace App\Services;

use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\ReportCard;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class DiniyyahGradeLock
{
    public function openClassRevision(DiniyyahLedgerSnapshot $ledger, User $actor, string $scope, ?string $reason): void
    {
        abort_unless($actor->hasRole('admin') && in_array($scope, ['diniyyah', 'tahfidz', 'all'], true), 403);
        app(DiniyyahKkmResolver::class)->withClassLocks($ledger->classroomTerm, function () use ($ledger, $actor, $scope, $reason) {
            $ledger = DiniyyahLedgerSnapshot::whereKey($ledger->id)->lockForUpdate()->firstOrFail();
            $partial = $ledger->status === 'draft' && $ledger->diniyyahIsLocked();
            if ((! $partial && ! in_array($ledger->status, ['locked', 'published'], true))
                || ($ledger->snapshot_data['layout_version'] ?? '') !== 'combined-v1') {
                throw ValidationException::withMessages(['scope' => 'Pilih leger gabungan yang sudah dikunci.']);
            }
            if ($partial && $scope === 'tahfidz') {
                throw ValidationException::withMessages(['scope' => 'Hanya nilai Diniyyah yang sudah dikunci.']);
            }
            $audit = ['opened_by' => $actor->id, 'reason' => $reason];
            if ($scope !== 'tahfidz') {
                $ids = collect($ledger->snapshot_data['columns'])->where('source_type', 'diniyyah_assessment_set')
                    ->pluck('assessment_set_id')->filter()->unique();
                $count = DiniyyahAssessmentSet::whereKey($ids->all())
                    ->whereHas('classSubject', fn ($q) => $q->where('classroom_term_id', $ledger->classroom_term_id))->count();
                if (! $count || $count !== $ids->count()) {
                    throw ValidationException::withMessages(['scope' => 'Periksa kembali daftar mapel kelas ini.']);
                }
                foreach ($ids as $id) {
                    $ledger->revisions()->whereNull('closed_at')->firstOrCreate(['assessment_set_id' => $id], $audit);
                }
            }
            if (! $partial && $scope !== 'diniyyah') {
                $ledger->revisions()->whereNull('closed_at')->firstOrCreate(['assessment_set_id' => null], $audit + ['tahfidz_student_ids' => []]);
            }
        });
    }

    public function hasPendingRevision(int $classroomId): bool
    {
        return $this->lockedLedger($classroomId)?->revisions()->whereNull('closed_at')->exists() ?? false;
    }

    public function lockedLedger(int $classroomId): ?DiniyyahLedgerSnapshot
    {
        return DiniyyahLedgerSnapshot::where('classroom_term_id', $classroomId)
            ->where(fn ($query) => $query->whereNotNull('diniyyah_locked_at')->orWhereIn('status', ['locked', 'published']))
            ->first();
    }

    public function isLocked(int $classroomId): bool
    {
        return $this->lockedLedger($classroomId) !== null
            || ReportCard::where('classroom_term_id', $classroomId)->whereIn('status', ['locked', 'published'])->exists();
    }

    public function allowsInput(DiniyyahAssessmentSet $set): bool
    {
        $ledger = $this->lockedLedger($set->classSubject->classroom_term_id);
        if ($ledger) {
            return $ledger->revisions()->where('assessment_set_id', $set->id)->whereNull('closed_at')->exists();
        }

        return ! ReportCard::where('classroom_term_id', $set->classSubject->classroom_term_id)->whereIn('status', ['locked', 'published'])->exists();
    }

    public function openRevision(DiniyyahAssessmentSet $set, User $actor, ?string $reason): void
    {
        abort_unless($actor->hasAnyRole(['admin', 'kabag_diniyyah']), 403);
        app(DiniyyahKkmResolver::class)->withClassLocks($set->classSubject->classroomTerm, function () use ($set, $actor, $reason): void {
            $ledger = $this->lockedLedger($set->classSubject->classroom_term_id);
            if (! $ledger || ! collect($ledger->snapshot_data['columns'] ?? [])->contains('assessment_set_id', $set->id)) {
                throw ValidationException::withMessages(['notes' => 'Mapel ini belum tercatat di leger Diniyyah yang terkunci.']);
            }

            $ledger->revisions()->whereNull('closed_at')->firstOrCreate(
                ['assessment_set_id' => $set->id],
                ['opened_by' => $actor->id, 'reason' => $reason],
            );
        });
    }

    /** Called only after a saved change, while holding the same lock as finalization. */
    public function recordChange(DiniyyahAssessmentSet $set, User $teacher): void
    {
        $ledger = $this->lockedLedger($set->classSubject->classroom_term_id);
        $revision = $ledger?->revisions()->where('assessment_set_id', $set->id)->whereNull('closed_at')->first();
        if (! $revision) {
            if (! $ledger) {
                app(DiniyyahLedgerSyncService::class)->afterScoreChange($set, $teacher);
            }

            return;
        }
        $newEditor = $revision->edited_at === null || $revision->edited_by !== $teacher->id;
        $revision->update(['edited_at' => now(), 'edited_by' => $teacher->id]);
        if ($newEditor) {
            $subject = $set->classSubject->subject?->name ?? $set->title;
            app(NotificationDispatcher::class)->dispatchToHomeroomTeacher(
                $ledger->classroom_term_id,
                "{$teacher->name} melakukan revisi nilai",
                "Nilai {$subject} telah direvisi. Silakan kunci ulang leger rapor.",
                'diniyyah_ledger_revision',
                route('guru.report-workflow', ['classroom_term_id' => $ledger->classroom_term_id, 'revisi' => $revision->id]),
                'warning',
            );
        }
    }
}
