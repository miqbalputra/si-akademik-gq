<?php

namespace App\Jobs;

use App\Models\ReportCard;
use App\Services\DiniyyahGradeLock;
use App\Services\DiniyyahKkmResolver;
use App\Services\ReportCardPrintService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GenerateReportCardPdf implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(
        public int $reportCardId,
    ) {}

    public function handle(): void
    {
        $reportCard = ReportCard::with([
            'academicTerm.academicYear',
            'classroomTerm',
            'student',
            'lines',
            'attendance',
            'signatures',
        ])->findOrFail($this->reportCardId);

        $service = app(ReportCardPrintService::class);
        $source = app(DiniyyahKkmResolver::class)->withClassLocks($reportCard->classroomTerm, function () use ($reportCard, $service): ?array {
            if ($reportCard->report_type === 'diniyyah' && app(DiniyyahGradeLock::class)->hasPendingRevision($reportCard->classroom_term_id)) {
                return null;
            }
            $reportCard->refresh();
            $target = $reportCard->snapshots()->latest('id')->first();
            if (! $service->data($reportCard)) {
                return [$target, null, Pdf::loadView('report-cards.print', compact('reportCard'))
                    ->setPaper([0, 0, 215.9 * 72 / 25.4, 330.2 * 72 / 25.4])->output()];
            }
            $page = $service->page($reportCard);
            if ($page['missing'] !== []) {
                throw new \DomainException('Lengkapi rapor sebelum membuat PDF.');
            }

            return [$target, view('report-cards.template-print', ['pages' => [$page], 'isPdf' => true])->render(), null];
        });
        if ($source === null) {
            return;
        }

        [$targetSnapshot, $html, $content] = $source;
        $content ??= $service->renderPdf($html);
        $filename = "rapor/rapor-{$reportCard->id}-".($targetSnapshot?->id ?? 'arsip').'-'.bin2hex(random_bytes(6)).'.pdf';
        Storage::disk('local')->put($filename, $content);

        $targetSnapshot?->update([
            'pdf_path' => $filename,
        ]);

        Log::info('Report card PDF generated via queue', [
            'report_card_id' => $this->reportCardId,
            'file' => $filename,
        ]);
    }
}
