<?php

namespace App\Services;

use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerRow;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\ReportCard;
use DomainException;

class ReportCardGenerator
{
    public function __construct(private readonly AttendanceRecapService $attendanceRecapService) {}

    public function generateFromLedgerSnapshot(DiniyyahLedgerSnapshot $snapshot, ?int $generatedBy = null, bool $includeArchivedStudents = false): int
    {
        $snapshot->loadMissing('rows.cells', 'rows.classEnrollment.student');
        if (! $includeArchivedStudents) {
            $visibleRows = $snapshot->rows
                ->filter(fn ($row): bool => $row->classEnrollment?->student?->status === 'active')
                ->values();
            $visibleEnrollmentIds = $visibleRows->pluck('class_enrollment_id')->map(fn ($id): int => (int) $id)->all();
            $snapshotData = $snapshot->snapshot_data ?? [];
            if (array_key_exists('issues', $snapshotData)) {
                $issues = collect($snapshotData['issues'])
                    ->reject(fn (array $issue): bool => isset($issue['class_enrollment_id'])
                        && ! in_array((int) $issue['class_enrollment_id'], $visibleEnrollmentIds, true));
                $snapshotData['issues'] = $issues->values()->all();
                $snapshotData['summary']['blocking_issues'] = $issues->where('level', 'blocking')->count();
            }
            $snapshot->setRelation('rows', $visibleRows);
            $snapshot->snapshot_data = $snapshotData;
        }
        $this->ensureSnapshotCanGenerateReportCards($snapshot);

        return app(DiniyyahKkmResolver::class)->withClassLocks($snapshot->classroomTerm, function () use ($snapshot, $generatedBy, $includeArchivedStudents) {
            $count = 0;

            foreach ($snapshot->rows->whereNotNull('rank_in_class') as $row) {
                $this->generateFromLedgerRow($snapshot, $row, $generatedBy, $includeArchivedStudents);
                $count++;
            }

            // Notifikasi: rapor di-generate → kabag_diniyyah + wali kelas.
            $this->notifyGenerated($snapshot, $count, $generatedBy);

            return $count;
        });
    }

    public function generateFromLedgerRow(DiniyyahLedgerSnapshot $snapshot, DiniyyahLedgerRow $row, ?int $generatedBy = null, bool $includeArchivedStudents = false, bool $preserveOtherLines = false): ReportCard
    {
        return app(DiniyyahKkmResolver::class)->withClassLocks($snapshot->classroomTerm, fn () => $this->persistLedgerRow($snapshot, $row, $generatedBy, $includeArchivedStudents, $preserveOtherLines));
    }

    private function persistLedgerRow(DiniyyahLedgerSnapshot $snapshot, DiniyyahLedgerRow $row, ?int $generatedBy, bool $includeArchivedStudents, bool $preserveOtherLines): ReportCard
    {
        $this->ensureSnapshotCanGenerateReportCards($snapshot);
        if ((int) $row->diniyyah_ledger_snapshot_id !== (int) $snapshot->id) {
            throw new DomainException('Baris nilai tidak berasal dari leger ini.');
        }

        if ($row->rank_in_class === null || $row->total_diniyyah_score === null || $row->average_diniyyah_score === null) {
            throw new DomainException('Rapor tidak bisa dibuat dari baris leger yang belum lengkap.');
        }

        $row->loadMissing('classEnrollment.student');
        if ((int) $row->classEnrollment?->classroom_term_id !== (int) $snapshot->classroom_term_id) {
            throw new DomainException('Pendaftaran santri tidak cocok dengan kelas leger.');
        }
        if (! $includeArchivedStudents && $row->classEnrollment?->student?->status !== 'active') {
            throw new DomainException('Rapor siswa arsip hanya dapat dibuat oleh admin.');
        }
        $scoreCells = $row->cells()
            ->where('source_type', 'diniyyah_assessment_set')
            ->orderBy('sort_order')
            ->get();
        $assessmentSets = DiniyyahAssessmentSet::query()
            ->whereIn('id', $scoreCells->pluck('source_id')->filter()->all())
            ->get()
            ->keyBy('id');

        // Cari rapor yang sudah ada untuk enrollment+term+type ini. Bila sudah
        // ada, segarkan HANYA data nilai (total/average/rank) tanpa menurunkan
        // status workflow — jangan mengembalikan kartu yang sudah locked/published
        // kembali ke draft, karena itu mencabut akses wali dan menghapus audit
        // trail (locked_at/published_at/locked_by/published_by). Kartu baru tetap
        // dibuat dengan status 'draft'.
        $reportCard = ReportCard::where([
            'academic_term_id' => $snapshot->academic_term_id,
            'class_enrollment_id' => $row->class_enrollment_id,
            'report_type' => 'diniyyah',
        ])->lockForUpdate()->first();

        if ($reportCard && $reportCard->status !== 'draft') {
            throw new DomainException('Rapor terkunci atau terbit tidak boleh ditimpa generator. Buka revisi tercatat terlebih dahulu.');
        }

        $savedCells = $row->cells->keyBy('column_key');
        if (($snapshot->snapshot_data['layout_version'] ?? '') === 'combined-v1') {
            foreach (['combined_total', 'combined_average', 'combined_rank'] as $key) {
                if ($savedCells->get($key)?->value_numeric === null) {
                    throw new DomainException('Ringkasan gabungan Diniyyah dan Tahfidz pada leger belum lengkap.');
                }
            }
        }
        $previousPrintOptions = $reportCard?->snapshots()->latest('id')->first()?->snapshot_data['print']['options'] ?? [];
        $scoreData = [
            'classroom_term_id' => $snapshot->classroom_term_id,
            'student_id' => $row->classEnrollment->student_id,
            'total_score' => $savedCells->get('combined_total')?->value_numeric ?? $row->total_diniyyah_score,
            'average_score' => \App\Models\DiniyyahLedgerCell::combinedAverage($savedCells) ?? $row->average_diniyyah_score,
            // PostgreSQL integer columns reject ledger decimal strings such as "1.00".
            'rank_in_class' => (int) ($savedCells->get('combined_rank')?->value_numeric ?? $row->rank_in_class),
        ];

        if ($reportCard) {
            $reportCard->fill($scoreData)->save();
        } else {
            $reportCard = ReportCard::create(array_merge($scoreData, [
                'academic_term_id' => $snapshot->academic_term_id,
                'class_enrollment_id' => $row->class_enrollment_id,
                'report_type' => 'diniyyah',
                'status' => 'draft',
            ]));
        }

        $reportCard->lines()->when($preserveOtherLines, fn ($query) => $query->where('source_type', 'diniyyah_assessment_set'))->delete();

        foreach ($scoreCells as $cell) {
            $assessmentSet = $assessmentSets->get($cell->source_id);
            $score = $cell->value_numeric === null ? null : (float) $cell->value_numeric;
            $column = collect($snapshot->snapshot_data['columns'] ?? [])->firstWhere('assessment_set_id', $cell->source_id);
            if ($snapshot->classroomTerm?->academicTerm?->kkm_workflow_enabled && empty($column['kkm_revision_id'])) {
                throw new DomainException('Snapshot leger belum menyimpan KKM yang disetujui. Generate ulang leger sebelum membuat rapor.');
            }
            $kkm = $column && array_key_exists('kkm', $column) ? $column['kkm'] : $assessmentSet?->kkm;

            $reportCard->lines()->create([
                'line_type' => 'subject',
                'source_type' => $cell->source_type,
                'source_id' => $cell->source_id,
                'subject_name' => $cell->label,
                'subject_arabic_name' => $column['subject_arabic_name'] ?? $assessmentSet?->classSubject?->subject?->arabic_name,
                'tested_material' => $column['tested_material'] ?? $assessmentSet?->tested_material,
                'kkm' => $kkm,
                'kkm_revision_id' => $column['kkm_revision_id'] ?? null,
                'score_numeric' => $score,
                'score_letter' => $score === null ? null : $this->scorePredicate($score),
                'score_words' => $score === null ? null : $this->scoreWords($score),
                'is_passed' => $score !== null && ($kkm === null || $score >= (float) $kkm),
                'sort_order' => $cell->sort_order,
            ]);
        }

        if (($snapshot->snapshot_data['layout_version'] ?? '') === 'combined-v1') {
            $counts = [];
            foreach (['sick_count' => 'attendance_sick', 'permission_count' => 'attendance_permission', 'absent_count' => 'attendance_absent'] as $key => $cellKey) {
                $value = $savedCells->get($cellKey)?->value_numeric;
                if ($value === null) {
                    throw new DomainException('Presensi pada leger belum lengkap.');
                }
                $counts[$key] = (int) $value;
            }
            $attendance = $reportCard->attendance()->updateOrCreate([], $counts);
        } else {
            $attendance = $this->attendanceRecapService->syncReportCardAttendance($reportCard);
        }
        $reportCard->setRelation('attendance', $attendance);
        $printData = app(ReportCardTemplateData::class)->capture($snapshot, $row, $reportCard);
        $printData['options'] = array_replace($printData['options'], $previousPrintOptions);

        $reportCard->snapshots()->create([
            'layout_version' => config('report-cards.layout_version'),
            'snapshot_data' => [
                'print' => $printData,
                'student' => [
                    'name' => $row->student_name,
                    'nis' => $row->student_nis,
                ],
                'summary' => [
                    'total_score' => $row->total_diniyyah_score,
                    'average_score' => $row->average_diniyyah_score,
                    'rank_in_class' => $row->rank_in_class,
                    'attendance' => [
                        'sick_count' => $attendance->sick_count,
                        'permission_count' => $attendance->permission_count,
                        'absent_count' => $attendance->absent_count,
                    ],
                    'classroom_name' => $snapshot->classroomTerm?->name,
                    'academic_term_id' => $snapshot->academic_term_id,
                    'classroom_term_id' => $snapshot->classroom_term_id,
                ],
                'lines' => $reportCard->lines()->orderBy('sort_order')->get()->toArray(),
            ],
            'generated_at' => now(),
            'generated_by' => $generatedBy,
        ]);

        return $reportCard->fresh(['lines', 'attendance', 'snapshots']);
    }

    private function ensureSnapshotCanGenerateReportCards(DiniyyahLedgerSnapshot $snapshot): void
    {
        if ($snapshot->revisions()->whereNull('closed_at')->exists()) {
            throw new DomainException('Kunci ulang leger Diniyyah sebelum membuat rapor.');
        }
        if (! in_array($snapshot->status, ['locked', 'published'], true)) {
            throw new DomainException('Rapor hanya bisa dibuat dari leger yang sudah dikunci.');
        }

        if (($snapshot->snapshot_data['summary']['blocking_issues'] ?? 0) > 0) {
            throw new DomainException('Rapor tidak bisa dibuat karena leger masih memiliki masalah kelengkapan.');
        }

        if ($snapshot->rows->whereNotNull('rank_in_class')->isEmpty()) {
            throw new DomainException('Rapor tidak bisa dibuat karena belum ada baris leger yang lengkap.');
        }
    }

    private function notifyGenerated(DiniyyahLedgerSnapshot $snapshot, int $count, ?int $generatedBy): void
    {
        if ($count <= 0) {
            return;
        }
        $kelas = $snapshot->classroomTerm?->name ?? 'kelas';
        $dispatcher = app(NotificationDispatcher::class);
        $linkUrl = route('diniyyah.ledger.show', $snapshot);
        $body = "{$count} rapor kelas {$kelas} berhasil di-generate dari leger.";

        // Kabag diniyyah.
        $dispatcher->dispatchToRole(
            'kabag_diniyyah',
            "Rapor kelas {$kelas} di-generate",
            $body,
            'rapor_generated',
            $linkUrl,
            'success',
        );

        // Wali kelas kelas tsb.
        if ($snapshot->classroom_term_id) {
            $dispatcher->dispatchToHomeroomTeacher(
                $snapshot->classroom_term_id,
                "Rapor kelas {$kelas} di-generate",
                $body.' Silakan tinjau sebelum dikunci.',
                'rapor_generated',
                $linkUrl,
                'info',
            );
        }
    }

    private function scorePredicate(float $score): string
    {
        return match (true) {
            $score >= 90 => 'Mumtaz',
            $score >= 80 => 'Jayyid Jiddan',
            $score >= 70 => 'Jayyid',
            $score >= 60 => 'Maqbul',
            default => 'Perlu Bimbingan',
        };
    }

    private function scoreWords(float $score): string
    {
        $rounded = (int) round($score);

        if ($rounded < 0 || $rounded > 100) {
            return (string) round($score, 2);
        }

        $words = [
            0 => 'Nol',
            1 => 'Satu',
            2 => 'Dua',
            3 => 'Tiga',
            4 => 'Empat',
            5 => 'Lima',
            6 => 'Enam',
            7 => 'Tujuh',
            8 => 'Delapan',
            9 => 'Sembilan',
            10 => 'Sepuluh',
            11 => 'Sebelas',
        ];

        if ($rounded <= 11) {
            return $words[$rounded];
        }

        if ($rounded < 20) {
            return $words[$rounded - 10].' Belas';
        }

        if ($rounded < 100) {
            $tens = intdiv($rounded, 10);
            $ones = $rounded % 10;

            return trim($words[$tens].' Puluh '.($ones > 0 ? $words[$ones] : ''));
        }

        return 'Seratus';
    }
}
