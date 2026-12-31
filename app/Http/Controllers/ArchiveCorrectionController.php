<?php

namespace App\Http\Controllers;

use App\Models\ReportCard;
use App\Services\ArchiveReportCorrection;
use App\Services\ReportCardPrintService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ArchiveCorrectionController extends Controller
{
    public function edit(ReportCard $reportCard, ArchiveReportCorrection $service, ReportCardPrintService $printer)
    {
        abort_unless($reportCard->academicTerm->archived_at && $reportCard->status === 'locked' && ! $reportCard->published_at, 403);
        $history = DB::table('archive_report_corrections as c')->join('users as u', 'u.id', '=', 'c.admin_id')
            ->where('report_card_id', $reportCard->id)->orderByDesc('version')->get(['version', 'reason', 'c.created_at', 'u.name']);
        $print = $printer->data($reportCard);
        abort_unless($print, 409, 'Tidak ada data cetak pada arsip ini.');

        return response()->view('report-cards.correct-archive', [
            'card' => $reportCard, 'print' => $print, 'history' => $history, 'fields' => $service->fields($print),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, ReportCard $reportCard, ArchiveReportCorrection $service)
    {
        $service->save($reportCard, $request->user(), $request->only('reason', 'version', 'values'));

        return to_route('admin.archive.edit', $reportCard)->with('saved',true);
    }
}
