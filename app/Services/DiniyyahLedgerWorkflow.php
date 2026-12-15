<?php

namespace App\Services;

use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\DiniyyahSubject;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class DiniyyahLedgerWorkflow
{
    public function sealDiniyyah(ClassroomTerm $classroom, User $user): DiniyyahLedgerSnapshot
    {
        return app(DiniyyahKkmResolver::class)->withClassLocks($classroom, function () use ($classroom, $user): DiniyyahLedgerSnapshot {
            $snapshot = $classroom->diniyyahLedgerSnapshots()->lockForUpdate()->first();
            $revisions = $snapshot?->revisions()->whereNull('closed_at')->get();
            if ($snapshot?->diniyyahIsLocked() && $revisions->isEmpty()) {
                throw new DomainException('Leger Diniyyah sudah dikunci.');
            }

            $progress = app(DiniyyahInputProgressService::class)->forClassroom($classroom);
            if ($progress['enrollments']->isEmpty() || $progress['columns']->isEmpty()) {
                throw new DomainException('Kelas perlu memiliki santri aktif dan mata pelajaran Diniyyah.');
            }
            if ($progress['incomplete']->isNotEmpty()) {
                $subjects = $progress['incomplete']->map(fn ($column) => $column['name'].' ('.$column['teachers'].')')->unique()->join(', ');
                throw new DomainException('Mata pelajaran belum selesai input nilai Diniyyah: '.$subjects.'.');
            }

            if ($revisions?->isNotEmpty()) {
                $this->relockDiniyyah($snapshot, $revisions, $user);

                return $snapshot->refresh();
            }

            $snapshot = app(DiniyyahLedgerGenerator::class)->generate($classroom, $user->id, includeTahfidz: true, notify: false);
            $data = $snapshot->snapshot_data;
            $data['diniyyah_sealed_scores'] = app(DiniyyahCombinedLedger::class)->diniyyahFingerprint($snapshot, gradesOnly: true);
            $snapshot->update(['diniyyah_locked_at' => now(), 'snapshot_data' => $data]);
            activity('academic-data')->performedOn($snapshot)->causedBy($user)->log('diniyyah_ledger_scores_locked');
            if ($this->readiness($snapshot)['blocking_reason'] === null) {
                $this->lock($snapshot, $user);
            }

            return $snapshot;
        });
    }

    private function relockDiniyyah(DiniyyahLedgerSnapshot $snapshot, Collection $revisions, User $user): void
    {
        $edited = $revisions->whereNotNull('edited_at');
        $pending = $snapshot->snapshot_data['pending_juz'] ?? [];
        $tahfidz = $revisions->whereNull('assessment_set_id')->first();
        if ($pending && ! $tahfidz) {
            throw new DomainException('Buka revisi Tahfidz sebelum menerapkan koreksi juz.');
        }
        $changed = false;
        if ($edited->isNotEmpty() || $pending) {
            $snapshot->load('rows.cells');
            $archive = $snapshot->toArray();
            unset($archive['snapshot_data']['pending_juz']);
            DB::table('diniyyah_ledger_versions')->insert([
                'ledger_id' => $snapshot->id,
                'ledger_data' => json_encode($archive, JSON_THROW_ON_ERROR),
                'archived_at' => now(),
            ]);
        }
        if ($edited->isNotEmpty()) {
            $changed = app(DiniyyahCombinedLedger::class)->applyDiniyyahRevisions(
                $snapshot, $edited->pluck('assessment_set_id')->filter(),
                $edited->whereNull('assessment_set_id')->first()?->tahfidz_student_ids ?? []
            );
        }
        if ($pending) {
            $this->applyJuzCorrections($snapshot, $pending);
            if (! $tahfidz->edited_at) {
                $tahfidz->update(['edited_at' => now(), 'edited_by' => $user->id]);
            }
        }
        $snapshot->update(['diniyyah_locked_at' => now()]);
        $snapshot->revisions()->whereIn('id', $revisions->modelKeys())->update(['closed_at' => now()]);
        if (($changed || $pending) && in_array($snapshot->status, ['locked', 'published'], true)) {
            $snapshot->update(['locked_at' => now(), 'locked_by' => $user->id]);
            app(ReportCardAutomation::class)->refreshAfterLedgerRevision(
                $snapshot, $user, $changed ? $edited->first()->opened_by : $tahfidz->opened_by,
                juzOnly: $changed ? [] : $pending,
            );
        }
        activity('academic-data')->performedOn($snapshot)->causedBy($user)
            ->withProperties(['revision_ids' => $revisions->modelKeys()])->log('diniyyah_ledger_scores_relocked');
    }

    private function applyJuzCorrections(DiniyyahLedgerSnapshot $snapshot, array $pending): void
    {
        $data = $snapshot->snapshot_data;
        $rows = $snapshot->rows()->whereIn('class_enrollment_id', array_keys($pending))
            ->with('cells')->get()->keyBy('class_enrollment_id');
        $students = $snapshot->classroomTerm->enrollments()->where('status', 'active')
            ->forVisibleStudents()->pluck('student_id', 'id');
        foreach ($pending as $id => $correction) {
            $cell = $rows->get($id)?->cells->firstWhere('column_key', 'tahfidz_juz');
            if ($cell?->source_type !== 'tahfidz_snapshot' || (int) $students->get($id) !== (int) $correction['student_id']) {
                throw new DomainException('Data santri atau kolom juz berubah. Penguncian ulang dibatalkan.');
            }
            $original = $data['juz_corrections'][$id]['original'] ?? $cell->value_text;
            if ($original !== $correction['original']) {
                if (in_array($correction['text'], [$original, $correction['original']], true)) {
                    continue;
                }
                throw new DomainException("Juz {$rows->get($id)->student_name} juga diubah guru Tahfidz. Kembalikan koreksi ke teks asli sebelum mengunci ulang untuk memakai revisi guru.");
            }
            if ($correction['text'] === $original) {
                unset($data['juz_corrections'][$id]);
            } else {
                $data['juz_corrections'][$id] = $correction;
            }
            $cell->update(['value_text' => $correction['text']]);
        }
        unset($data['pending_juz']);
        $snapshot->update(['snapshot_data' => $data]);
    }

    public function lock(DiniyyahLedgerSnapshot $snapshot, User $user, ?string $reviewVersion = null): void
    {
        app(DiniyyahKkmResolver::class)->withClassLocks($snapshot->classroomTerm, function () use ($snapshot, $user, $reviewVersion): void {
            $snapshot = DiniyyahLedgerSnapshot::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            if ($reviewVersion !== null && ! hash_equals($snapshot->reviewVersion(), $reviewVersion)) {
                throw new DomainException('Rekap berubah sejak Anda membukanya. Periksa kembali nilai dan presensi terbaru sebelum mengunci.');
            }
            if ($snapshot->revisions()->whereNull('closed_at')->exists()) {
                throw new DomainException('Ada revisi nilai. Gunakan Kunci Ulang Leger Diniyyah.');
            }
            if (isset($snapshot->snapshot_data['attendance_fingerprint']) && ($snapshot->snapshot_data['layout_version'] ?? '') === 'combined-v1') {
                $progress = app(DiniyyahInputProgressService::class)->forClassroom($snapshot->classroomTerm);
                if ($progress['columns']->isEmpty() || $progress['incomplete']->isNotEmpty() || $progress['enrollments']->isEmpty()) {
                    throw new DomainException('Periksa kelengkapan nilai Diniyyah di Alur Nilai & Rapor.');
                }
            }
            $this->ensureKkmCurrent($snapshot);
            $this->lockOpenSnapshot($snapshot, $user);
            if (($snapshot->snapshot_data['layout_version'] ?? '') === 'combined-v1') {
                app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
            }
        });
        $snapshot->refresh();
    }

    private function lockOpenSnapshot(DiniyyahLedgerSnapshot $snapshot, User $user): void
    {
        if (in_array($snapshot->status, ['locked', 'published'], true)) {
            throw new DomainException('Leger yang sudah terkunci atau terbit tidak bisa dikunci ulang.');
        }

        if ($reason = $this->completionIssue($snapshot, $this->completion($snapshot))) {
            throw new DomainException($reason);
        }

        $snapshot->update([
            'status' => 'locked',
            'locked_at' => now(),
            'locked_by' => $user->id,
        ]);

        $this->notifyLocked($snapshot, $user);
    }

    public function validate(DiniyyahLedgerSnapshot $snapshot, User $user): void
    {
        $this->ensureKkmCurrent($snapshot);
        if (in_array($snapshot->status, ['locked', 'published'], true)) {
            throw new DomainException('Leger terkunci tidak bisa divalidasi ulang.');
        }
        if ($reason = $this->completionIssue($snapshot, $this->completion($snapshot))) {
            throw new DomainException($reason);
        }

        $snapshot->update([
            'status' => 'validated',
            'validated_at' => now(),
            'validated_by' => $user->id,
        ]);

        $this->notifyValidated($snapshot, $user);
    }

    // ── Notifikasi ────────────────────────────────────────────────────────
    public function readiness(DiniyyahLedgerSnapshot $snapshot): array
    {
        $completion = $this->completion($snapshot);
        if (in_array($snapshot->status, ['locked', 'published'], true)) {
            return $completion + ['blocking_reason' => null];
        }
        try {
            $this->ensureSourcesCurrent($snapshot);
        } catch (DomainException $exception) {
            return $completion + ['blocking_reason' => $exception->getMessage()];
        }

        return $completion + ['blocking_reason' => $this->completionIssue($snapshot, $completion)];
    }

    private function completion(DiniyyahLedgerSnapshot $snapshot): array
    {
        $snapshot->loadMissing('rows.cells');
        $frozen = in_array($snapshot->status, ['locked', 'published'], true);
        $enrollmentIds = $frozen ? $snapshot->rows->pluck('class_enrollment_id')
            : $snapshot->classroomTerm->enrollments()->where('status', 'active')->forVisibleStudents()->pluck('id');
        $total = $enrollmentIds->count();
        $columns = collect($snapshot->snapshot_data['columns'] ?? []);
        $hasAssessments = $columns->contains('source_type', 'diniyyah_assessment_set');
        $numericKeys = $columns->whereIn('source_type', ['diniyyah_assessment_set', 'student_attendance_recap'])->pluck('key');
        $combined = ($snapshot->snapshot_data['layout_version'] ?? '') === 'combined-v1';
        if ($combined) {
            $numericKeys = $numericKeys->merge(['tahfidz_uas', 'tahfidz_sabaq', 'tahfidz_sabqi', 'tahfidz_manzil',
                'attendance_sick', 'attendance_permission', 'attendance_absent', 'combined_total', 'combined_average', 'combined_rank'])->unique();
        }
        $complete = $hasAssessments ? $snapshot->rows->whereIn('class_enrollment_id', $enrollmentIds)->filter(function ($row) use ($numericKeys, $combined): bool {
            $cells = $row->cells->keyBy('column_key');

            return $row->total_diniyyah_score !== null && $row->average_diniyyah_score !== null && $row->rank_in_class !== null
                && $numericKeys->every(fn ($key) => $cells->get($key)?->scoreValue() !== null)
                && (! $combined || filled($cells->get('tahfidz_juz')?->value_text));
        })->count() : 0;

        return ['total' => $total, 'complete' => $complete, 'percentage' => $total > 0 ? intdiv($complete * 100, $total) : 0];
    }

    private function completionIssue(DiniyyahLedgerSnapshot $snapshot, array $completion): ?string
    {
        if ($completion['percentage'] < 100) {
            return $completion['total'] === 0
                ? 'Leger belum memiliki santri aktif.'
                : 'Periksa nilai dan presensi yang belum lengkap. Rekap bisa dikunci setelah kelengkapan mencapai 100%.';
        }

        return ($snapshot->snapshot_data['summary']['blocking_issues'] ?? 0) > 0
            ? 'Periksa kendala yang tercatat di leger.'
            : null;
    }

    private function ensureSourcesCurrent(DiniyyahLedgerSnapshot $snapshot): void
    {
        $assessmentPolicy = $snapshot->snapshot_data['assessment_policy'] ?? null;
        if (! $assessmentPolicy && ! $snapshot->diniyyahIsLocked()) {
            $setIds = collect($snapshot->snapshot_data['columns'] ?? [])->pluck('assessment_set_id')->filter();
            if ($snapshot->classroomTerm->classroom?->mustawaLevel() && DiniyyahAssessmentSet::whereIn('id', $setIds)
                ->with('classSubject.subject')->get()->contains(fn ($set) => DiniyyahSubject::isTafsir(
                    $set->classSubject?->subject?->code, $set->classSubject?->subject?->name,
                ))) {
                throw new DomainException('Aturan penilaian Tafsir berubah. Segarkan draf leger sebelum dikunci.');
            }
        }
        if (isset($snapshot->snapshot_data['attendance_fingerprint'])
            && $snapshot->snapshot_data['attendance_fingerprint'] !== app(AttendanceRecapService::class)->ledgerFingerprint($snapshot)) {
            throw new DomainException('Presensi peserta didik berubah. Tinjau kembali rekap presensi terbaru.');
        }
        if (($snapshot->snapshot_data['layout_version'] ?? '') === 'combined-v1' && isset($snapshot->snapshot_data['attendance_fingerprint'])) {
            $current = $snapshot->classroomTerm->enrollments()->where('status', 'active')->forVisibleStudents()->orderBy('id')->pluck('id')->all();
            $saved = $snapshot->rows()->orderBy('class_enrollment_id')->pluck('class_enrollment_id')->all();
            if ($current !== $saved) {
                throw new DomainException('Daftar santri aktif berubah. Tinjau kembali daftar santri sebelum mengunci.');
            }
            if ($snapshot->classroomTerm->diniyyahClassSubjects()->where('is_active', true)->where('appears_on_ledger', true)
                ->assessed()->whereDoesntHave('assessmentSets')->exists()) {
                throw new DomainException('Masih ada mapel kelas yang belum memiliki set penilaian. Minta guru pengampu membuka Input Nilai.');
            }
        }
        $unnamedPractice = DiniyyahAssessmentSet::where('appears_on_ledger', true)
            ->whereHas('classSubject', fn ($q) => $q->where('classroom_term_id', $snapshot->classroom_term_id)->where('is_active', true)->where('appears_on_ledger', true))
            ->with('classSubject.subject')->get()->contains(fn ($set) => $set->missingExamName());
        if ($unnamedPractice) {
            throw new DomainException('Nama ujian Praktik Ibadah belum diisi. Minta guru pengampu melengkapinya.');
        }
        app(DiniyyahCombinedLedger::class)->ensureCurrent($snapshot);
    }

    private function ensureKkmCurrent(DiniyyahLedgerSnapshot $snapshot): void
    {
        $this->ensureSourcesCurrent($snapshot);
        if (! $snapshot->classroomTerm?->academicTerm?->kkm_workflow_enabled) {
            return;
        }
        if ($snapshot->snapshot_data['kkm_stale'] ?? false) {
            throw new DomainException('KKM berubah. Generate ulang leger.');
        }
        $sets = DiniyyahAssessmentSet::where('appears_on_ledger', true)
            ->whereHas('classSubject', fn ($q) => $q->where('classroom_term_id', $snapshot->classroom_term_id)
                ->where('is_active', true)->where('appears_on_ledger', true)
                ->when(($snapshot->snapshot_data['assessment_policy'] ?? null) === 'tafsir-uas-v1', fn ($q) => $q->assessed()))->get();
        $columns = collect($snapshot->snapshot_data['columns'] ?? [])->where('source_type', 'diniyyah_assessment_set');
        if ($sets->isEmpty() || $sets->count() !== $columns->count()) {
            throw new DomainException('Struktur leger berubah atau belum lengkap. Generate ulang leger.');
        }
        foreach ($sets as $set) {
            $column = $columns->firstWhere('assessment_set_id', $set->id);
            $current = app(DiniyyahKkmResolver::class)->ensureApproved($set);
            if (($column['kkm_revision_id'] ?? null) !== $current['kkm_revision_id']
                || (($snapshot->snapshot_data['layout_version'] ?? '') !== 'combined-v1' && $set->status !== 'validated')) {
                throw new DomainException('Versi KKM atau validasi nilai berubah. Generate ulang leger.');
            }
        }
    }

    private function notifyValidated(DiniyyahLedgerSnapshot $snapshot, User $user): void
    {
        $kelas = $snapshot->classroomTerm?->name ?? 'kelas';
        $dispatcher = app(NotificationDispatcher::class);
        $linkUrl = route('diniyyah.ledger.show', $snapshot);

        // Wali kelas kelas tsb.
        if ($snapshot->classroom_term_id) {
            $dispatcher->dispatchToHomeroomTeacher(
                $snapshot->classroom_term_id,
                "Leger {$kelas} divalidasi",
                "Leger kelas {$kelas} telah divalidasi oleh {$user->name}. Siap untuk dikunci.",
                'ledger_validated',
                $linkUrl,
                'success',
            );
        }

        // Kabag diniyyah (info).
        $dispatcher->dispatchToRole(
            'kabag_diniyyah',
            "Leger {$kelas} divalidasi",
            "Leger kelas {$kelas} divalidasi oleh {$user->name}.",
            'ledger_validated',
            $linkUrl,
            'info',
        );
    }

    private function notifyLocked(DiniyyahLedgerSnapshot $snapshot, User $user): void
    {
        $kelas = $snapshot->classroomTerm?->name ?? 'kelas';
        $dispatcher = app(NotificationDispatcher::class);
        $linkUrl = route('diniyyah.ledger.show', $snapshot);
        $body = "Leger kelas {$kelas} dikunci oleh {$user->name}. Perubahan nilai diniyyah untuk kelas ini dinonaktifkan.";

        // Kepala sekolah (info).
        $dispatcher->dispatchToRole(
            'kepala_sekolah',
            "Leger {$kelas} dikunci",
            $body,
            'ledger_locked',
            $linkUrl,
            'info',
        );

        // Kabag diniyyah.
        $dispatcher->dispatchToRole(
            'kabag_diniyyah',
            "Leger {$kelas} dikunci",
            $body,
            'ledger_locked',
            $linkUrl,
            'info',
        );

        // Wali kelas kelas tsb.
        if ($snapshot->classroom_term_id) {
            $dispatcher->dispatchToHomeroomTeacher(
                $snapshot->classroom_term_id,
                "Leger {$kelas} dikunci",
                $body,
                'ledger_locked',
                $linkUrl,
                'warning',
            );
        }

        // Guru pemilik nilai kelas tsb (nilai dibekukan).
        $assessmentSets = DiniyyahAssessmentSet::query()
            ->whereHas('classSubject', function ($q) use ($snapshot) {
                $q->where('classroom_term_id', $snapshot->classroom_term_id);
            })
            ->pluck('id');
        foreach ($assessmentSets as $setId) {
            $dispatcher->dispatchToSubjectTeachers(
                $setId,
                "Leger {$kelas} dikunci",
                $body.' Input nilai dinonaktifkan.',
                'ledger_locked',
                route('guru.diniyyah-scores.index'),
                'warning',
            );
        }
    }
}
