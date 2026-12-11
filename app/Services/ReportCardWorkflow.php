<?php

namespace App\Services;

use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\ReportCard;
use App\Models\ReportCardRevisionLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class ReportCardWorkflow
{
    public function lock(ReportCard $reportCard, User $user): void
    {
        app(DiniyyahKkmResolver::class)->withClassLocks($reportCard->classroomTerm, function () use ($reportCard, $user): void {
            $reportCard = ReportCard::whereKey($reportCard->id)->lockForUpdate()->firstOrFail();
            if ($reportCard->classroomTerm?->academicTerm?->kkm_workflow_enabled) {
                foreach ($reportCard->lines()->where('line_type', 'subject')->get() as $line) {
                    $set = DiniyyahAssessmentSet::find($line->source_id);
                    if (! $set) {
                        throw new DomainException('Sumber penilaian rapor tidak ditemukan.');
                    }
                    $resolved = app(DiniyyahKkmResolver::class)->ensureApproved($set);
                    if ($line->kkm_revision_id !== $resolved['kkm_revision_id']) {
                        throw new DomainException('KKM rapor telah berubah. Buat ulang rapor dari leger terkini.');
                    }
                }
            }
            $this->lockOpenReport($reportCard, $user);
        });
        $reportCard->refresh();
    }

    private function lockOpenReport(ReportCard $reportCard, User $user): void
    {
        $this->ensureLedgerRevisionsAreClosed($reportCard);
        if ($reportCard->status !== 'draft') {
            throw new DomainException('Hanya rapor draf yang dapat dikunci.');
        }

        $this->ensurePrintComplete($reportCard);
        $snapshot = $reportCard->snapshots()->latest('id')->first();
        $data = $snapshot?->snapshot_data;
        if (isset($data['print'])) {
            $data['print'] = app(ReportCardPrintService::class)->data($reportCard);
        }
        if (($snapshot?->snapshot_data['print']['date_policy'] ?? '') === 'admin-period-v1') {
            $date = $reportCard->academicTerm?->report_issue_date?->format('Y-m-d');
            if (! $date) {
                throw new DomainException('Admin belum menetapkan tanggal rapor periode ini.');
            }
            $data['print']['options']['issue_date'] = $date;
            $reportCard->update(['issue_date' => $date]);
        }
        if ($snapshot && $data !== $snapshot->snapshot_data) {
            $reportCard->snapshots()->create(['layout_version' => $snapshot->layout_version, 'snapshot_data' => $data, 'generated_by' => $user->id, 'generated_at' => now()]);
        }

        $reportCard->update([
            'status' => 'locked',
            'locked_at' => now(),
            'locked_by' => $user->id,
        ]);

        $this->notifyLocked($reportCard, $user);
    }

    public function publish(ReportCard $reportCard, User $user): void
    {
        app(DiniyyahKkmResolver::class)->withClassLocks($reportCard->classroomTerm, fn () => $this->publishLocked(ReportCard::whereKey($reportCard->id)->lockForUpdate()->firstOrFail(), $user));
        $reportCard->refresh();
    }

    private function publishLocked(ReportCard $reportCard, User $user): void
    {
        $this->ensureLedgerRevisionsAreClosed($reportCard);
        if ($reportCard->status !== 'locked') {
            throw new DomainException('Rapor harus dikunci sebelum dipublish.');
        }

        $this->ensurePrintComplete($reportCard);
        $reportCard->update([
            'status' => 'published',
            'published_at' => now(),
            'published_by' => $user->id,
        ]);

        $revision = ReportCardRevisionLog::query()
            ->where('report_card_id', $reportCard->id)
            ->where('action', 'opened')
            ->orderByDesc('revision_number')
            ->first();

        if ($revision && ! ReportCardRevisionLog::query()
            ->where('report_card_id', $reportCard->id)
            ->where('revision_number', $revision->revision_number)
            ->where('action', 'published')
            ->exists()) {
            $reportCard->load(['lines', 'attendance', 'signatures']);
            ReportCardRevisionLog::create([
                'report_card_id' => $reportCard->id,
                'revision_number' => $revision->revision_number,
                'action' => 'published',
                'reason' => $revision->reason,
                'after_data' => $reportCard->toArray(),
                'performed_by' => $user->id,
                'performed_at' => now(),
            ]);
        }

        $this->notifyPublished($reportCard, $user);
    }

    private function ensurePrintComplete(ReportCard $reportCard): void
    {
        $missing = $this->printProblems($reportCard);
        if ($missing !== []) {
            throw new DomainException(($reportCard->student?->name ?? 'Santri').' — lengkapi rapor: '.implode(', ', $missing).'.');
        }
    }

    private function ensureLedgerRevisionsAreClosed(ReportCard $reportCard): void
    {
        if ($reportCard->report_type === 'diniyyah' && app(DiniyyahGradeLock::class)->hasPendingRevision($reportCard->classroom_term_id)) {
            throw new DomainException('Kunci ulang leger Diniyyah sebelum mengunci atau menerbitkan rapor.');
        }
    }

    private function printProblems(ReportCard $reportCard): array
    {
        $print = app(ReportCardPrintService::class);
        $ledgerId = $print->data($reportCard)['ledger_snapshot_id'] ?? null;
        if (! $ledgerId || (DiniyyahLedgerSnapshot::find($ledgerId)?->snapshot_data['layout_version'] ?? '') !== 'combined-v1') {
            return [];
        }

        return $print->readiness($reportCard);
    }

    public function canOpenRevision(ReportCard $reportCard): bool
    {
        return $reportCard->status === 'published' || ($reportCard->status === 'locked' && $this->printProblems($reportCard) !== []);
    }

    public function openRevision(ReportCard $reportCard, User $user, string $reason): void
    {
        $reason = trim($reason);
        if (! $user->hasAnyRole(['admin', 'kabag_diniyyah'])) {
            throw new DomainException('Anda tidak berwenang membuka revisi rapor.');
        }
        if (mb_strlen($reason) < 10) {
            throw new DomainException('Alasan revisi minimal 10 karakter.');
        }

        DB::transaction(function () use ($reportCard, $user, $reason): void {
            $reportCard = ReportCard::query()->lockForUpdate()->with(['lines', 'attendance', 'signatures'])->findOrFail($reportCard->id);
            if (! $this->canOpenRevision($reportCard)) {
                throw new DomainException('Revisi tersedia untuk rapor terbit atau rapor F4 terkunci yang pelengkapnya masih kurang.');
            }

            $this->archiveAndReopen($reportCard, $reason, $user->id);
        });
    }

    /** The ledger workflow calls this after a recorded administrative grant. */
    public function archiveAndReopen(ReportCard $reportCard, string $reason, ?int $authorizedBy): void
    {
        $reportCard->loadMissing('lines', 'attendance', 'signatures');
        $revisionNumber = (int) $reportCard->revisionLogs()->max('revision_number') + 1;
        $beforeData = $reportCard->toArray();
        if ($reportCard->status !== 'draft') {
            $reportCard->authorizeRevisionTransition();
            $reportCard->update([
                'status' => 'draft',
                'published_at' => null,
                'published_by' => null,
                'locked_at' => null,
                'locked_by' => null,
            ]);
        }

        ReportCardRevisionLog::create([
            'report_card_id' => $reportCard->id,
            'revision_number' => $revisionNumber,
            'action' => 'opened',
            'reason' => $reason,
            'before_data' => $beforeData,
            'performed_by' => $authorizedBy,
            'performed_at' => now(),
        ]);
    }

    // ── Notifikasi ────────────────────────────────────────────────────────

    private function notifyLocked(ReportCard $reportCard, User $user): void
    {
        $studentName = $reportCard->student?->name ?? 'santri';
        $kelas = $reportCard->classroomTerm?->name ?? 'kelas';
        $dispatcher = app(NotificationDispatcher::class);
        $linkUrl = route('report-cards.show', $reportCard);
        $body = "Rapor {$studentName} kelas {$kelas} dikunci oleh {$user->name}.";

        // Wali kelas kelas tsb.
        if ($reportCard->classroom_term_id) {
            $dispatcher->dispatchToHomeroomTeacher(
                $reportCard->classroom_term_id,
                "Rapor {$studentName} dikunci",
                $body,
                'rapor_locked',
                $linkUrl,
                'info',
            );
        }

        // Kepala sekolah.
        $dispatcher->dispatchToRole(
            'kepala_sekolah',
            "Rapor {$studentName} dikunci",
            $body,
            'rapor_locked',
            $linkUrl,
            'info',
        );
    }

    private function notifyPublished(ReportCard $reportCard, User $user): void
    {
        $studentName = $reportCard->student?->name ?? 'santri';
        $kelas = $reportCard->classroomTerm?->name ?? 'kelas';
        $dispatcher = app(NotificationDispatcher::class);
        $linkUrl = route('report-cards.show', $reportCard);
        $body = "Rapor {$studentName} kelas {$kelas} telah diterbitkan oleh {$user->name}. Wali santri kini dapat melihatnya di portal.";

        // Wali santri (orang tua) santri tsb.
        if ($reportCard->student_id) {
            $dispatcher->dispatchToGuardiansOfStudent(
                $reportCard->student_id,
                'Rapor anak Anda telah diterbitkan',
                "Rapor anak Anda ({$studentName}) kelas {$kelas} telah diterbitkan. Silakan lihat di dashboard wali santri.",
                'rapor_published',
                route('wali.dashboard'),
                'success',
            );
        }

        // Wali kelas kelas tsb.
        if ($reportCard->classroom_term_id) {
            $dispatcher->dispatchToHomeroomTeacher(
                $reportCard->classroom_term_id,
                "Rapor {$studentName} diterbitkan",
                $body,
                'rapor_published',
                $linkUrl,
                'success',
            );
        }

        // Kepala sekolah.
        $dispatcher->dispatchToRole(
            'kepala_sekolah',
            "Rapor {$studentName} diterbitkan",
            $body,
            'rapor_published',
            $linkUrl,
            'success',
        );
    }
}
