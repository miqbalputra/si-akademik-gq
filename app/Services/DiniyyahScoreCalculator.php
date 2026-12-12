<?php

namespace App\Services;

use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentResult;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahClassJournal;
use App\Models\DiniyyahClassJournalAbsence;
use App\Models\DiniyyahScore;
use App\Models\DiniyyahScoreComponent;
use App\Models\DiniyyahTeacherAssignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DiniyyahScoreCalculator
{
    public function syncAttendanceScores(DiniyyahAssessmentSet $assessmentSet, ?ClassEnrollment $enrollment = null): void
    {
        $assessmentSet->loadMissing('components', 'classSubject');
        if ($assessmentSet->usesTafsirUas() || $assessmentSet->usesDirectPracticeScore() || $this->frozen($assessmentSet)) {
            return;
        }
        $attendanceComponent = $assessmentSet->components->firstWhere('code', 'keaktifan_presensi');
        if (! $attendanceComponent) {
            return;
        }

        $classSubjectId = $assessmentSet->diniyyah_class_subject_id;

        $assignmentIds = DiniyyahTeacherAssignment::where('diniyyah_class_subject_id', $classSubjectId)->pluck('id');
        $journalIds = DiniyyahClassJournal::whereIn('diniyyah_teacher_assignment_id', $assignmentIds)->pluck('id');

        $totalDays = $journalIds->count();

        if ($totalDays === 0) {
            return;
        }

        $query = DiniyyahClassJournalAbsence::whereIn('diniyyah_class_journal_id', $journalIds)
            ->selectRaw('class_enrollment_id, count(*) as total_absen')
            ->whereIn('status', ['sick', 'permission', 'absent', 'skipped'])
            ->groupBy('class_enrollment_id');

        if ($enrollment) {
            $query->where('class_enrollment_id', $enrollment->id);
            $enrollments = collect([$enrollment->id]);
        } else {
            $enrollments = ClassEnrollment::where('classroom_term_id', $assessmentSet->classSubject->classroom_term_id)
                ->where('status', 'active')
                ->pluck('id');
        }

        $absences = $query->pluck('total_absen', 'class_enrollment_id');

        $upsertData = [];
        $now = now();
        foreach ($enrollments as $enrollmentId) {
            $hadir = max(0, $totalDays - $absences->get($enrollmentId, 0));
            $score = round(($hadir / $totalDays) * 100, 2);

            $upsertData[] = [
                'diniyyah_assessment_set_id' => $assessmentSet->id,
                'diniyyah_score_component_id' => $attendanceComponent->id,
                'class_enrollment_id' => $enrollmentId,
                'score' => $score,
                // Hanya untuk baris baru; baris yang sudah ada mempertahankan
                // statusnya (lihat kolom update di bawah) — jangan menurunkan
                // skor yang sudah submitted/validated kembali ke draft.
                'status' => 'draft',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($upsertData)) {
            DiniyyahScore::upsert(
                $upsertData,
                // Cocokkan constraint unik DB: (component_id, enrollment_id).
                // set_id redundan (komponen sudah terikat ke satu set) dan TIDAK
                // menjadi bagian unique index — memakainya sebagai conflict target
                // membuat SQLite/Postgres menolak ("ON CONFLICT clause does not
                // match any PRIMARY KEY or UNIQUE constraint").
                ['diniyyah_score_component_id', 'class_enrollment_id'],
                // Hanya segarkan nilai & updated_at. Status TIDAK di-overwrite,
                // sehingga skor presensi yang sudah submitted/validated tetap.
                ['score', 'updated_at']
            );
        }
    }

    /**
     * Sinkronkan ulang skor presensi (keaktifan_presensi) untuk SEMUA assessment
     * set dari sebuah class subject. Dipanggil observer jurnal/absensi diniyyah
     * setiap kali jurnal atau catatan absensi dibuat/dihapus, agar skor presensi
     * otomatis menyala dari data jurnal guru (presensi harian dari wali kelas +
     * centang bolos oleh guru diniyyah) tanpa harus menunggu recalc manual admin.
     */
    public function syncAttendanceForClassSubject(int $classSubjectId): void
    {
        $assessmentSetIds = DiniyyahAssessmentSet::query()
            ->where('diniyyah_class_subject_id', $classSubjectId)
            ->whereHas('classSubject', fn ($subject) => $subject->assessed())
            ->pluck('id');

        foreach ($assessmentSetIds as $assessmentSetId) {
            $set = DiniyyahAssessmentSet::find($assessmentSetId);
            if ($this->frozen($set)) {
                continue;
            }
            app(DiniyyahKkmResolver::class)->withAssessmentLock($set, function () use ($set): void {
                $set->refresh();
                if ($set->usesTafsirUas() || $set->usesDirectPracticeScore() || $this->frozen($set)) {
                    return;
                }
                $before = $set->scores()->whereHas('component', fn ($q) => $q->where('code', 'keaktifan_presensi'))->orderBy('class_enrollment_id')->pluck('score', 'class_enrollment_id')->all();
                $this->syncAttendanceScores($set);
                $after = $set->scores()->whereHas('component', fn ($q) => $q->where('code', 'keaktifan_presensi'))->orderBy('class_enrollment_id')->pluck('score', 'class_enrollment_id')->all();
                if ($before !== $after) {
                    if (in_array($set->status, ['submitted', 'validated'], true)) {
                        $set->update(['status' => 'needs_revision']);
                    }
                    $this->calculateAssessmentSetLocked($set);
                }
            });
        }
    }

    public function calculateAssessmentSet(DiniyyahAssessmentSet $assessmentSet): int
    {
        return app(DiniyyahKkmResolver::class)->withAssessmentLock($assessmentSet, function () use ($assessmentSet): int {
            $assessmentSet->refresh();

            return $this->calculateAssessmentSetLocked($assessmentSet);
        });
    }

    private function calculateAssessmentSetLocked(DiniyyahAssessmentSet $assessmentSet): int
    {
        $assessmentSet->loadMissing('classSubject');
        if ($this->frozen($assessmentSet)) {
            throw new \DomainException('Nilai tidak dihitung ulang karena leger atau rapor kelas sudah terkunci.');
        }
        $resolvedKkm = app(DiniyyahKkmResolver::class)->resolve($assessmentSet->classSubject, $assessmentSet->kkm === null ? null : (float) $assessmentSet->kkm);
        $assessmentSet->forceFill($resolvedKkm);

        $enrollments = ClassEnrollment::query()
            ->where('classroom_term_id', $assessmentSet->classSubject->classroom_term_id)
            ->where('status', 'active')
            ->get();

        $this->syncAttendanceScores($assessmentSet);

        // Preload scores to prevent N+1
        $allScores = $assessmentSet->gradingScores()
            ->whereIn('class_enrollment_id', $enrollments->pluck('id'))
            ->get()
            ->groupBy('class_enrollment_id');

        $upsertResults = [];
        $now = now();

        $assessmentSet->loadMissing('components');

        foreach ($enrollments as $enrollment) {
            $scores = $allScores->get($enrollment->id, collect())->keyBy('diniyyah_score_component_id');

            $payload = $this->calculateResult($assessmentSet, $scores);

            $upsertResults[] = array_merge([
                'diniyyah_assessment_set_id' => $assessmentSet->id,
                'class_enrollment_id' => $enrollment->id,
                'kkm' => $assessmentSet->kkm,
                'kkm_revision_id' => $resolvedKkm['kkm_revision_id'],
                'is_passed' => $payload['is_complete']
                    && $assessmentSet->kkm !== null
                    && $payload['final_score'] !== null
                    && $payload['final_score'] >= (float) $assessmentSet->kkm,
                'calculated_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], $payload);
        }

        if (! empty($upsertResults)) {
            $columns = ['exam_raw_score', 'exam_weighted_score', 'final_score', 'kkm', 'kkm_revision_id', 'is_complete', 'is_passed', 'calculated_at', 'updated_at'];
            if (! $assessmentSet->usesTafsirUas()) {
                array_push($columns, 'daily_raw_score', 'daily_weighted_score');
            }
            DiniyyahAssessmentResult::upsert(
                $upsertResults,
                ['diniyyah_assessment_set_id', 'class_enrollment_id'],
                $columns
            );
        }

        return $enrollments->count();
    }

    public function calculate(DiniyyahAssessmentSet $assessmentSet, ClassEnrollment $enrollment): DiniyyahAssessmentResult
    {
        return app(DiniyyahKkmResolver::class)->withAssessmentLock($assessmentSet, fn () => $this->calculateLocked($assessmentSet->refresh(), $enrollment));
    }

    public function updateLegacySecondDailyTest(DiniyyahScoreComponent $component): void
    {
        $set = $component->assessmentSet;
        $classroomId = $set->classSubject->classroom_term_id;

        DB::transaction(function () use ($component, $set, $classroomId): void {
            ClassroomTerm::whereKey($classroomId)->lockForUpdate()->firstOrFail();
            $component->refresh();
            if (! $component->is_required || ! $component->isSecondDailyTest() || app(DiniyyahGradeLock::class)->isLocked($classroomId)) {
                return;
            }

            $component->update(['is_required' => false]);
            $set->refresh()->load('components');
            $set->results()->where('is_complete', false)->whereNull('final_score')->whereNull('locked_at')
                ->whereHas('classEnrollment', fn ($query) => $query->where('classroom_term_id', $classroomId)->where('status', 'active')->forVisibleStudents())
                ->chunkById(200, function (Collection $results) use ($component, $set): void {
                    $scoresByEnrollment = $set->scores()->whereIn('class_enrollment_id', $results->pluck('class_enrollment_id'))
                        ->get()->groupBy('class_enrollment_id');

                    foreach ($results as $result) {
                        $scores = $scoresByEnrollment->get($result->class_enrollment_id, collect())->keyBy('diniyyah_score_component_id');
                        if ($scores->get($component->id)?->score !== null) {
                            continue;
                        }

                        $payload = $this->calculateWeighted($set, $scores);
                        if ($payload['final_score'] !== null) {
                            $result->update($payload + [
                                'is_passed' => $result->kkm !== null && $payload['final_score'] >= (float) $result->kkm,
                                'calculated_at' => now(),
                            ]);
                        }
                    }
                });
        }, 3);
    }

    private function calculateLocked(DiniyyahAssessmentSet $assessmentSet, ClassEnrollment $enrollment): DiniyyahAssessmentResult
    {
        if (! app(DiniyyahGradeLock::class)->allowsInput($assessmentSet)) {
            throw new \DomainException('Nilai tidak dihitung ulang karena leger atau rapor kelas sudah terkunci.');
        }
        $resolvedKkm = app(DiniyyahKkmResolver::class)->resolve($assessmentSet->classSubject, $assessmentSet->kkm === null ? null : (float) $assessmentSet->kkm);
        $assessmentSet->forceFill($resolvedKkm);
        $assessmentSet->loadMissing('components');

        $scores = $assessmentSet->gradingScores()
            ->where('class_enrollment_id', $enrollment->id)
            ->get()
            ->keyBy('diniyyah_score_component_id');

        $payload = $this->calculateResult($assessmentSet, $scores);
        if ($assessmentSet->usesTafsirUas()) {
            unset($payload['daily_raw_score'], $payload['daily_weighted_score']);
        }

        return DiniyyahAssessmentResult::updateOrCreate(
            [
                'diniyyah_assessment_set_id' => $assessmentSet->id,
                'class_enrollment_id' => $enrollment->id,
            ],
            $payload + [
                'kkm' => $assessmentSet->kkm,
                'kkm_revision_id' => $resolvedKkm['kkm_revision_id'],
                'is_passed' => $payload['is_complete']
                    && $assessmentSet->kkm !== null
                    && $payload['final_score'] !== null
                    && $payload['final_score'] >= (float) $assessmentSet->kkm,
                'calculated_at' => now(),
            ],
        );
    }

    private function calculateResult(DiniyyahAssessmentSet $set, Collection $scores): array
    {
        return match (true) {
            $set->usesTafsirUas() => $this->calculateDirectFinal($set, $scores, $set->tafsirScoreGroup()),
            $set->assessment_method === 'direct_final' => $this->calculateDirectFinal($set, $scores),
            default => $this->calculateWeighted($set, $scores),
        };
    }

    /**
     * @param  Collection<int, DiniyyahScore>  $scores
     * @return array<string, mixed>
     */
    private function calculateWeighted(DiniyyahAssessmentSet $assessmentSet, Collection $scores): array
    {
        $dailyComponents = $assessmentSet->components->where('component_group', 'daily');
        $examComponents = $assessmentSet->components->where('component_group', 'exam');

        $dailyScores = $this->scoresForComponents($dailyComponents, $scores);
        $examScores = $this->scoresForComponents($examComponents, $scores);

        $hasSecondDailyTest = $dailyComponents->contains(fn (DiniyyahScoreComponent $component) => $component->isSecondDailyTest());
        $isComplete = $this->requiredComponentsComplete($dailyComponents, $scores, allowNoRequired: $hasSecondDailyTest && $dailyScores->isNotEmpty())
            && $this->requiredComponentsComplete($examComponents, $scores);

        $dailyRaw = $dailyScores->isNotEmpty() ? $dailyScores->avg() : null;
        $examRaw = $examScores->isNotEmpty() ? $examScores->avg() : null;
        $dailyWeight = $assessmentSet->daily_weight ?? 40;
        $examWeight = $assessmentSet->exam_weight ?? 60;

        $dailyWeighted = $dailyRaw !== null ? $dailyRaw * $dailyWeight / 100 : null;
        $examWeighted = $examRaw !== null ? $examRaw * $examWeight / 100 : null;
        $finalScore = $isComplete && $dailyWeighted !== null && $examWeighted !== null
            ? round($dailyWeighted + $examWeighted, 2)
            : null;

        return [
            'daily_raw_score' => $dailyRaw,
            'exam_raw_score' => $examRaw,
            'daily_weighted_score' => $dailyWeighted,
            'exam_weighted_score' => $examWeighted,
            'final_score' => $finalScore,
            'is_complete' => $isComplete,
        ];
    }

    /**
     * @param  Collection<int, DiniyyahScore>  $scores
     * @return array<string, mixed>
     */
    private function calculateDirectFinal(DiniyyahAssessmentSet $assessmentSet, Collection $scores, string $group = 'final'): array
    {
        $finalComponents = $assessmentSet->components->where('component_group', $group);
        $finalScores = $this->scoresForComponents($finalComponents, $scores);
        $isComplete = $this->requiredComponentsComplete($finalComponents, $scores);
        $finalScore = $isComplete && $finalScores->isNotEmpty() ? round($finalScores->avg(), 2) : null;

        return [
            'daily_raw_score' => null,
            'exam_raw_score' => $group === 'exam' ? $finalScore : null,
            'daily_weighted_score' => null,
            'exam_weighted_score' => $group === 'exam' ? $finalScore : null,
            'final_score' => $finalScore,
            'is_complete' => $isComplete,
        ];
    }

    private function scoresForComponents(Collection $components, Collection $scores): Collection
    {
        return $components
            ->map(fn ($component) => $scores->get($component->id)?->score)
            ->filter(fn ($score) => $score !== null)
            ->map(fn ($score) => (float) $score)
            ->values();
    }

    private function requiredComponentsComplete(Collection $components, Collection $scores, bool $allowNoRequired = false): bool
    {
        $requiredComponents = $this->requiredComponents($components);

        return ($allowNoRequired || $requiredComponents->isNotEmpty())
            && $requiredComponents->every(fn ($component) => $scores->get($component->id)?->score !== null);
    }

    public function missingInputs(DiniyyahAssessmentSet $set, Collection $scores): array
    {
        $groups = match (true) {
            $set->usesTafsirUas() => [$set->tafsirScoreGroup()],
            $set->assessment_method === 'direct_final' => ['final'],
            default => ['daily', 'exam'],
        };
        $actions = [];
        foreach ($groups as $group) {
            $components = $set->components->where('component_group', $group);
            $required = $this->requiredComponents($components);
            if ($required->isEmpty()) {
                if ($group === 'daily' && $components->contains(fn ($component) => $component->isSecondDailyTest())) {
                    if ($this->scoresForComponents($components, $scores)->isEmpty()) {
                        $actions[] = 'Isi minimal satu nilai harian.';
                    }
                } else {
                    $label = ['daily' => 'harian', 'exam' => 'ujian', 'final' => 'nilai akhir'][$group];
                    $actions[] = 'Periksa konfigurasi komponen wajib '.$label.'.';
                }

                continue;
            }
            foreach ($required as $component) {
                if ($scores->get($component->id)?->score === null) {
                    $actions[] = $component->code === 'keaktifan_presensi'
                        ? 'Periksa jurnal dan presensi untuk nilai Keaktifan/Presensi.'
                        : 'Isi '.$component->inputLabel().'.';
                }
            }
        }

        return $actions ?: ['Periksa hasil perhitungan nilai akhir.'];
    }

    private function requiredComponents(Collection $components): Collection
    {
        return $components->where('is_required', true)
            ->reject(fn (DiniyyahScoreComponent $component) => $component->isSecondDailyTest());
    }

    private function frozen(DiniyyahAssessmentSet $set): bool
    {
        return app(DiniyyahGradeLock::class)->isLocked($set->classSubject->classroom_term_id);
    }
}
