<?php

namespace App\Services;

use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahScoreValidation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class DiniyyahAssessmentWorkflow
{
    public function approve(DiniyyahAssessmentSet $assessmentSet, User $validator, ?string $notes = null): DiniyyahScoreValidation
    {
        return app(DiniyyahKkmResolver::class)->withAssessmentLock($assessmentSet, fn () => $this->approveLocked($assessmentSet, $validator, $notes));
    }

    private function approveLocked(DiniyyahAssessmentSet $assessmentSet, User $validator, ?string $notes): DiniyyahScoreValidation
    {
        $this->ensureOpen($assessmentSet, ['submitted']);
        $this->ensureExamName($assessmentSet);
        app(DiniyyahKkmResolver::class)->ensureApproved($assessmentSet);
        $assessmentSet->update(['status' => 'validated']);
        $assessmentSet->gradingScores()->whereIn('status', ['draft', 'submitted'])->update(['status' => 'validated']);

        $validation = DiniyyahScoreValidation::create([
            'diniyyah_assessment_set_id' => $assessmentSet->id,
            'validated_by' => $validator->id,
            'status' => 'approved',
            'validated_at' => now(),
            'notes' => $notes,
        ]);

        $this->notifyApproved($assessmentSet, $validator);

        return $validation;
    }

    public function requestRevision(DiniyyahAssessmentSet $assessmentSet, User $validator, ?string $notes = null): DiniyyahScoreValidation
    {
        return app(DiniyyahKkmResolver::class)->withClassLocks($assessmentSet->classSubject->classroomTerm, function () use ($assessmentSet, $validator, $notes): DiniyyahScoreValidation {
            $this->ensureOpen($assessmentSet, ['submitted', 'validated']);
            return $this->revise($assessmentSet, $validator, $notes);
        });
    }

    private function revise(DiniyyahAssessmentSet $assessmentSet, User $validator, ?string $notes): DiniyyahScoreValidation
    {
        $assessmentSet->update(['status' => 'needs_revision']);

        $validation = DiniyyahScoreValidation::create([
            'diniyyah_assessment_set_id' => $assessmentSet->id,
            'validated_by' => $validator->id,
            'status' => 'needs_revision',
            'validated_at' => now(),
            'notes' => $notes,
        ]);

        $this->notifyNeedsRevision($assessmentSet, $validator, $notes);

        return $validation;
    }

    private function ensureOpen(DiniyyahAssessmentSet $assessmentSet, array $statuses): void
    {
        $assessmentSet->refresh();
        $classroomId = $assessmentSet->classSubject->classroom_term_id;
        if (app(DiniyyahGradeLock::class)->isLocked($classroomId)) {
            throw ValidationException::withMessages(['scores' => 'Leger atau rapor kelas sudah terkunci.']);
        }
        if (! in_array($assessmentSet->status, $statuses, true)) {
            throw ValidationException::withMessages(['scores' => 'Status penilaian berubah. Muat ulang halaman untuk melanjutkan.']);
        }
    }

    private function ensureExamName(DiniyyahAssessmentSet $assessmentSet): void
    {
        if ($assessmentSet->missingExamName()) {
            throw ValidationException::withMessages(['tested_material' => 'Isi nama ujian Praktik Ibadah sebelum penilaian masuk ke leger.']);
        }
    }

    // ── Notifikasi ────────────────────────────────────────────────────────

    private function notifyApproved(DiniyyahAssessmentSet $set, User $validator): void
    {
        $mapel = $set->classSubject?->subject?->name ?? 'mapel';
        $kelas = $set->classSubject?->classroomTerm?->name ?? 'kelas';
        $validatorName = $validator->name ?? 'Kabag Diniyyah';

        app(NotificationDispatcher::class)->dispatchToSubjectTeachers(
            $set->id,
            "Nilai {$mapel} divalidasi",
            "Nilai {$mapel} kelas {$kelas} telah divalidasi oleh {$validatorName}.",
            'assessment_approved',
            route('guru.diniyyah-scores.edit', $set),
            'success',
        );
    }

    private function notifyNeedsRevision(DiniyyahAssessmentSet $set, User $validator, ?string $notes): void
    {
        $mapel = $set->classSubject?->subject?->name ?? 'mapel';
        $kelas = $set->classSubject?->classroomTerm?->name ?? 'kelas';
        $validatorName = $validator->name ?? 'Kabag Diniyyah';
        $body = "Nilai {$mapel} kelas {$kelas} perlu direvisi oleh {$validatorName}.";
        if ($notes) {
            $body .= " Catatan: {$notes}";
        }

        app(NotificationDispatcher::class)->dispatchToSubjectTeachers(
            $set->id,
            "Nilai {$mapel} perlu revisi",
            $body,
            'assessment_needs_revision',
            route('guru.diniyyah-scores.edit', $set),
            'warning',
        );
    }
}
