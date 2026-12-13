<?php

namespace App\Services;

use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use DomainException;

class DiniyyahLedgerGenerator
{
    public function __construct(private readonly AttendanceRecapService $attendanceRecapService) {}

    public function generate(ClassroomTerm $classroomTerm, ?int $generatedBy = null, bool $includeTahfidz = false, bool $notify = true): DiniyyahLedgerSnapshot
    {
        return app(DiniyyahKkmResolver::class)->withClassLocks($classroomTerm, function () use ($classroomTerm, $generatedBy, $includeTahfidz, $notify) {
            $classroomTerm->loadMissing('academicTerm');

            $existingSnapshot = DiniyyahLedgerSnapshot::query()
                ->where('academic_term_id', $classroomTerm->academic_term_id)
                ->where('classroom_term_id', $classroomTerm->id)
                ->first();

            if ($existingSnapshot && in_array($existingSnapshot->status, ['locked', 'published'], true)) {
                throw new DomainException('Leger sudah dikunci dan tidak bisa digenerate ulang.');
            }
            if ($existingSnapshot?->revisions()->whereNull('closed_at')->exists()) {
                throw new DomainException('Leger sedang direvisi. Gunakan Kunci Ulang Leger Diniyyah.');
            }
            $corrections = $existingSnapshot?->snapshot_data['juz_corrections'] ?? [];
            $sealedScores = $existingSnapshot?->snapshot_data['diniyyah_sealed_scores'] ?? null;
            if ($sealedScores && $sealedScores !== app(DiniyyahCombinedLedger::class)->diniyyahFingerprint($existingSnapshot, gradesOnly: true)) {
                throw new DomainException('Data Diniyyah berubah setelah dikunci. Hubungi Admin untuk meninjau sumber nilai.');
            }
            $includeTahfidz = $includeTahfidz || ($existingSnapshot?->snapshot_data['layout_version'] ?? '') === 'combined-v1';
            // A previously sealed ledger must keep the assessment scope that was sealed.
            $applyAssessmentPolicy = ! $sealedScores || ($existingSnapshot->snapshot_data['assessment_policy'] ?? null) === 'tafsir-uas-v1';
            $assessmentPolicy = $applyAssessmentPolicy ? ['assessment_policy' => 'tafsir-uas-v1'] : [];

            $assessmentSets = DiniyyahAssessmentSet::query()
                ->with(['classSubject.subject', 'classSubject.classroomTerm.classroom', 'results'])
                ->whereHas('classSubject', function ($query) use ($classroomTerm, $applyAssessmentPolicy) {
                    $query->where('classroom_term_id', $classroomTerm->id)
                        ->where('appears_on_ledger', true)
                        ->where('is_active', true)
                        ->when($applyAssessmentPolicy, fn ($query) => $query->assessed());
                })
                ->where('appears_on_ledger', true)
                ->orderBy('sort_order')
                ->get();

            $scoreColumns = $assessmentSets->map(fn (DiniyyahAssessmentSet $set) => [
                'key' => $this->columnKey($set),
                'label' => $set->title,
                'subject_id' => $set->classSubject?->subject_id,
                'subject_name' => $set->classSubject?->subject?->name,
                'subject_code' => $set->classSubject?->subject?->code,
                'subject_arabic_name' => $set->classSubject?->subject?->arabic_name,
                'appears_on_report' => $set->appears_on_report && $set->classSubject->appears_on_report,
                'assessment_method' => $set->assessment_method,
                'tested_material' => $set->tested_material,
                'source_type' => 'diniyyah_assessment_set',
                'assessment_set_id' => $set->id,
                'status' => $set->status,
                ...app(DiniyyahKkmResolver::class)->resolve($set->classSubject, $set->kkm === null ? null : (float) $set->kkm),
            ])->values();
            $attendanceColumns = collect($this->attendanceColumns());
            $columns = $scoreColumns->merge($attendanceColumns)->values();

            $snapshot = DiniyyahLedgerSnapshot::updateOrCreate(
                [
                    'academic_term_id' => $classroomTerm->academic_term_id,
                    'classroom_term_id' => $classroomTerm->id,
                ],
                [
                    'title' => 'Leger Diniyyah '.$classroomTerm->name,
                    'status' => 'draft',
                    'generated_at' => now(),
                    'generated_by' => $generatedBy,
                    'validated_at' => null,
                    'validated_by' => null,
                    'snapshot_data' => [
                        'columns' => $columns->all(),
                    ] + $assessmentPolicy + ($sealedScores ? ['diniyyah_sealed_scores' => $sealedScores] : []),
                ],
            );

            $snapshot->rows()->delete();

            $enrollments = ClassEnrollment::query()
                ->with('student')
                ->where('classroom_term_id', $classroomTerm->id)
                ->where('status', 'active')
                ->when($includeTahfidz, fn ($query) => $query->forVisibleStudents())
                ->orderBy('roll_number')
                ->orderBy('student_id')
                ->get();

            $rankPayload = [];
            $issues = [];
            if ($includeTahfidz) {
                $withoutSet = $classroomTerm->diniyyahClassSubjects()->where('is_active', true)
                    ->when($applyAssessmentPolicy, fn ($query) => $query->assessed())
                    ->where('appears_on_ledger', true)->whereDoesntHave('assessmentSets')->with('subject')->get();
                foreach ($withoutSet as $subject) {
                    $issues[] = ['level' => 'blocking', 'code' => 'assessment_set_missing',
                        'message' => ($subject->subject?->name ?? 'Mapel kelas').' belum memiliki set penilaian. Minta guru pengampu membuka Input Nilai.'];
                }
            }
            foreach ($assessmentSets as $set) {
                if ($set->missingExamName()) {
                    $issues[] = ['level' => 'blocking', 'code' => 'practice_exam_name_missing', 'assessment_set_id' => $set->id,
                        'message' => 'Nama ujian '.$set->title.' belum diisi oleh guru pengampu.'];
                }
                if (app(DiniyyahKkmResolver::class)->required($set->classSubject)
                    && ! app(DiniyyahKkmResolver::class)->resolve($set->classSubject)['kkm_revision_id']) {
                    $issues[] = ['level' => 'blocking', 'code' => 'kkm_not_approved', 'assessment_set_id' => $set->id, 'message' => 'KKM '.$set->title.' belum disetujui.'];
                }
            }
            $completeRows = 0;
            $incompleteRows = 0;
            $missingCells = 0;

            if ($assessmentSets->isEmpty()) {
                $issues[] = [
                    'level' => 'blocking',
                    'code' => 'no_assessment_columns',
                    'message' => 'Belum ada mapel atau set penilaian yang muncul di leger.',
                ];
            }

            if ($enrollments->isEmpty()) {
                $issues[] = [
                    'level' => 'blocking',
                    'code' => 'no_active_students',
                    'message' => 'Belum ada santri aktif pada kelas ini.',
                ];
            }

            foreach ($includeTahfidz ? [] : $assessmentSets->where('status', '!=', 'validated') as $assessmentSet) {
                $issues[] = [
                    'level' => 'blocking',
                    'code' => 'assessment_not_validated',
                    'assessment_set_id' => $assessmentSet->id,
                    'message' => "Set penilaian {$assessmentSet->title} belum tervalidasi untuk leger arsip.",
                ];
            }

            foreach ($enrollments as $index => $enrollment) {
                $row = $snapshot->rows()->create([
                    'class_enrollment_id' => $enrollment->id,
                    'row_number' => $index + 1,
                    'student_name' => $enrollment->student->name,
                    'student_nis' => $enrollment->student->nis,
                ]);

                $numericScores = [];
                $isRowComplete = $assessmentSets->isNotEmpty();

                foreach ($assessmentSets as $assessmentSet) {
                    $result = $assessmentSet->results->firstWhere('class_enrollment_id', $enrollment->id);

                    $score = $result?->final_score !== null ? (float) $result->final_score : null;
                    $isCellComplete = $result?->is_complete === true && $score !== null;
                    if ($applyAssessmentPolicy && $assessmentSet->usesTafsirUas()) {
                        $score = $assessmentSet->savedTafsirUas($result);
                        $isCellComplete = $score !== null;
                    }

                    if ($isCellComplete) {
                        $numericScores[] = $score;
                    } else {
                        $isRowComplete = false;
                        $missingCells++;
                    }

                    $row->cells()->create([
                        'column_key' => $this->columnKey($assessmentSet),
                        'label' => $assessmentSet->title,
                        'source_type' => 'diniyyah_assessment_set',
                        'source_id' => $assessmentSet->id,
                        'value_numeric' => $score,
                        'value_text' => $score === null ? null : (string) $score,
                        'sort_order' => $assessmentSet->sort_order,
                    ]);
                }

                $attendanceRecap = $this->attendanceRecapService->recapForEnrollment($classroomTerm->academic_term_id, $enrollment->id);

                foreach ($this->attendanceColumns() as $column) {
                    $value = $attendanceRecap[$column['count_key']];

                    $row->cells()->create([
                        'column_key' => $column['key'],
                        'label' => $column['label'],
                        'source_type' => 'student_attendance_recap',
                        'source_id' => null,
                        'value_numeric' => $value,
                        'value_text' => (string) $value,
                        'sort_order' => $column['sort_order'],
                    ]);
                }

                $total = $isRowComplete ? round(array_sum($numericScores), 2) : null;
                $average = $isRowComplete && count($numericScores) > 0 ? round($total / count($numericScores), 2) : null;

                $row->update([
                    'total_diniyyah_score' => $total,
                    'average_diniyyah_score' => $average,
                ]);

                if ($isRowComplete) {
                    $completeRows++;
                    $rankPayload[] = ['row' => $row, 'total' => $total];
                } else {
                    $incompleteRows++;
                    $issues[] = [
                        'level' => 'blocking',
                        'code' => 'student_scores_incomplete',
                        'class_enrollment_id' => $enrollment->id,
                        'student_name' => $enrollment->student->name,
                        'message' => "Nilai {$enrollment->student->name} belum lengkap.",
                    ];
                }
            }

            collect($rankPayload)
                ->sortByDesc('total')
                ->values()
                ->each(fn (array $payload, int $index) => $payload['row']->update(['rank_in_class' => $index + 1]));

            $snapshot->update([
                'snapshot_data' => [
                    'columns' => $columns->all(),
                    'summary' => [
                        'total_columns' => $assessmentSets->count(),
                        'score_columns' => $assessmentSets->count(),
                        'attendance_columns' => $attendanceColumns->count(),
                        'total_students' => $enrollments->count(),
                        'complete_rows' => $completeRows,
                        'incomplete_rows' => $incompleteRows,
                        'missing_cells' => $missingCells,
                        'blocking_issues' => collect($issues)->where('level', 'blocking')->count(),
                    ],
                    'issues' => $issues,
                    'juz_corrections' => $corrections,
                ] + $assessmentPolicy + ($sealedScores ? ['diniyyah_sealed_scores' => $sealedScores] : []),
            ]);

            if ($includeTahfidz) {
                app(DiniyyahCombinedLedger::class)->append($snapshot);
            }

            $savedData = $snapshot->snapshot_data;
            // Distinguish two generations even if the totals are identical.
            $savedData['generation_id'] = (string) \Illuminate\Support\Str::uuid();
            $savedData['attendance_fingerprint'] = $this->attendanceRecapService->ledgerFingerprint($snapshot);
            $savedData['diniyyah_fingerprint'] = app(DiniyyahCombinedLedger::class)->diniyyahFingerprint($snapshot);
            $snapshot->update(['snapshot_data' => $savedData]);

            if ($notify) {
                $this->notifyGenerated($snapshot);
            }

            return $snapshot->fresh(['rows.cells']);
        });
    }

    private function notifyGenerated(DiniyyahLedgerSnapshot $snapshot): void
    {
        $kelas = $snapshot->classroomTerm?->name ?? 'kelas';
        $dispatcher = app(NotificationDispatcher::class);
        $linkUrl = route('diniyyah.ledger.show', $snapshot);
        $body = "Draf leger kelas {$kelas} siap ditinjau.";

        // Kabag diniyyah + kepala sekolah.
        // Pengelola memantau pengajuan nilai; rincian leger hanya untuk wali kelas.

        // Wali kelas kelas tsb.
        if ($snapshot->classroom_term_id) {
            $dispatcher->dispatchToHomeroomTeacher(
                $snapshot->classroom_term_id,
                "Leger {$kelas} di-generate",
                $body,
                'ledger_generated',
                $linkUrl,
                'info',
            );
        }
    }

    private function columnKey(DiniyyahAssessmentSet $assessmentSet): string
    {
        return 'assessment_'.$assessmentSet->id;
    }

    /** @return list<array{key: string, label: string, source_type: string, count_key: string, sort_order: int}> */
    private function attendanceColumns(): array
    {
        return [
            [
                'key' => 'attendance_sick',
                'label' => 'Presensi Sakit',
                'source_type' => 'student_attendance_recap',
                'count_key' => 'sick_count',
                'sort_order' => 10010,
            ],
            [
                'key' => 'attendance_permission',
                'label' => 'Presensi Izin',
                'source_type' => 'student_attendance_recap',
                'count_key' => 'permission_count',
                'sort_order' => 10020,
            ],
            [
                'key' => 'attendance_absent',
                'label' => 'Presensi Alpa',
                'source_type' => 'student_attendance_recap',
                'count_key' => 'absent_count',
                'sort_order' => 10030,
            ],
        ];
    }
}
