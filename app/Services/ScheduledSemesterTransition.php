<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\ReportCard;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ScheduledSemesterTransition
{
    public function __construct(private ReportCardPrintService $printer, private ReportCardWorkflow $workflow, private SemesterRollover $rollover) {}

    public function prepare(int $source, User $admin, string $start, string $end, int $expected): void
    {
        abort_unless($admin->hasRole('admin'), 403);
        Validator::make(compact('start', 'end', 'expected'), [
            'start' => 'required|date_format:Y-m-d', 'end' => 'required|date_format:Y-m-d|after:start', 'expected' => 'required|integer|min:1',
        ])->validate();
        DB::transaction(function () use ($source, $admin, $start, $end, $expected) {
            $term = AcademicTerm::lockForUpdate()->findOrFail($source);
            if (! $term->is_active || $term->archived_at || $start < now('Asia/Jakarta')->toDateString()
                || DB::table('semester_transitions')->where('source_id', $source)->exists()) {
                throw new DomainException('Sumber tidak aktif, tanggal sudah lewat atau pergantian telah direncanakan.');
            }
            $before = $this->digest($source, $expected, true, $admin);
            $after = $this->digest($source, $expected);
            if ($before !== $after) {
                throw new DomainException('Isi cetakan berubah saat penguncian. Transaksi dibatalkan.');
            }
            DB::table('semester_transitions')->insert([
                'source_id' => $source, 'admin_id' => $admin->id, 'starts_at' => $start, 'ends_at' => $end,
                'report_count' => $expected, 'print_digest' => $after,
                'copy' => json_encode(array_values(array_diff(array_keys(SemesterRollover::OPTIONS), ['calendar'])), JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            activity('academic_terms')->performedOn($term)->causedBy($admin)
                ->withProperties(compact('start', 'end', 'expected'))->log('semester_scheduled_from_console');
        });
    }

    private function digest(int $source, int $expected, bool $lockDrafts = false, ?User $admin = null): string
    {
        $cards = ReportCard::where('academic_term_id', $source)->orderBy('id')->lockForUpdate()->get();
        if ($cards->count() !== $expected) {
            throw new DomainException('Jumlah rapor berbeda dari jumlah yang disetujui.');
        }
        $pages = [];
        foreach ($cards as $card) {
            if ($card->published_at || $card->published_by || ! in_array($card->status, $lockDrafts ? ['draft', 'locked'] : ['locked'], true)) {
                throw new DomainException("Status rapor #{$card->id} tidak sesuai.");
            }
            $page = $this->printer->page($card);
            if ($page['missing']) {
                throw new DomainException("Rapor #{$card->id} belum siap cetak.");
            }
            $pages[$card->id] = hash('sha256', json_encode($page, JSON_THROW_ON_ERROR));
            if ($lockDrafts && $card->status === 'draft') {
                $this->workflow->lock($card, $admin);
            }
        }

        return hash('sha256', json_encode($pages, JSON_THROW_ON_ERROR));
    }

    public function activate(int $source, bool $simulate = false): ?int
    {
        return DB::transaction(function () use ($source, $simulate) {
            $plan = DB::table('semester_transitions')->where('source_id', $source)->lockForUpdate()->firstOrFail();
            if ($plan->target_id || (! $simulate && $plan->starts_at !== now('Asia/Jakarta')->toDateString())) {
                return null;
            }
            $admin = User::findOrFail($plan->admin_id);
            $new = $this->rollover->run($admin, $source, [
                'starts_at' => $plan->starts_at, 'ends_at' => $plan->ends_at, 'copy' => json_decode($plan->copy, true, 512, JSON_THROW_ON_ERROR),
            ], true);
            if ($this->digest($source, $plan->report_count) !== $plan->print_digest) {
                throw new DomainException('Isi cetak arsip tidak sama dengan rapor yang dikunci.');
            }
            DB::table('semester_transitions')->where('id', $plan->id)->update(['target_id' => $new->id, 'updated_at' => now()]);
            if ($simulate) {
                throw new TransitionPreviewComplete('Simulasi berhasil. Tidak ada perubahan semester yang disimpan.');
            }

            return $new->id;
        }, 3);
    }
}
