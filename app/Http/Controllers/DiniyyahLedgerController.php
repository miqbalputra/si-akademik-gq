<?php

namespace App\Http\Controllers;

use App\Jobs\ExportDiniyyahLedgerExcel;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\ReportExportRequest;
use App\Services\DiniyyahLedgerAccess;
use App\Services\DiniyyahKkmResolver;
use App\Services\GradeInputAccess;
use App\Services\TahfidzReportWorkflow;
use App\Services\DiniyyahLedgerSyncService;
use App\Services\DiniyyahInputProgressService;
use App\Services\DiniyyahLedgerGenerator;
use App\Services\DiniyyahLedgerPresentation;
use App\Services\DiniyyahLedgerWorkflow;
use App\Services\Exports\DiniyyahLedgerExporter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiniyyahLedgerController extends Controller
{
    public function __construct(private DiniyyahLedgerAccess $access) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->hasRole('guru'), 403);
        $classrooms = $this->access->classrooms($request->user())->with('academicTerm.academicYear')->latest('academic_term_id')->get();
        $snapshots = DiniyyahLedgerSnapshot::whereIn('classroom_term_id', $classrooms->pluck('id'))->get()->keyBy('classroom_term_id');

        return view('diniyyah.ledger.index', compact('classrooms', 'snapshots'));
    }

    public function generate(Request $request, ClassroomTerm $classroomTerm, DiniyyahLedgerGenerator $generator): RedirectResponse
    {
        abort_unless($this->access->allows($request->user(), $classroomTerm->id), 403);

        try {
            $snapshot = $generator->generate($classroomTerm, $request->user()->id, true);
        } catch (\DomainException $exception) {
            return back()->withErrors(['ledger' => $exception->getMessage()]);
        }

        return redirect()->route('diniyyah.ledger.show', $snapshot);
    }

    public function changes(Request $request, DiniyyahLedgerSnapshot $snapshot, DiniyyahLedgerSyncService $sync): JsonResponse
    {
        abort_unless($this->access->allows($request->user(), $snapshot->classroom_term_id), 403);

        return response()->json([
            'changed' => $request->query('version') !== $snapshot->reviewVersion()
                || $snapshot->revisions()->whereNull('closed_at')->exists()
                || $sync->needsRefresh($snapshot),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(
        Request $request,
        DiniyyahLedgerSnapshot $snapshot,
        DiniyyahLedgerWorkflow $workflow,
        DiniyyahLedgerSyncService $sync,
    ): View
    {
        abort_unless($this->access->allows($request->user(), $snapshot->classroom_term_id), 403);

        $syncError = null;
        try {
            $snapshot = $sync->refreshDraft($snapshot, $request->user());
        } catch (\DomainException|ValidationException $exception) {
            $syncError = $exception->getMessage();
            $snapshot->refresh();
        }

        $snapshot->load(['classroomTerm', 'academicTerm.academicYear', 'rows.cells', 'rows.classEnrollment.student']);
        $columns = collect($snapshot->snapshot_data['columns'] ?? []);
        $summary = $snapshot->snapshot_data['summary'] ?? [];
        $issues = collect($snapshot->snapshot_data['issues'] ?? []);

        $visibleRows = $snapshot->rows
            ->filter(fn ($row): bool => $row->classEnrollment?->student?->status === 'active')
            ->values();
        $visibleEnrollmentIds = $visibleRows->pluck('class_enrollment_id')->map(fn ($id) => (int) $id)->all();
        $issues = $issues
            ->reject(fn (array $issue): bool => isset($issue['class_enrollment_id'])
                && ! in_array((int) $issue['class_enrollment_id'], $visibleEnrollmentIds, true))
            ->values();
        $snapshot->setRelation('rows', $visibleRows);
        $readiness = $workflow->readiness($snapshot);
        $summary['total_students'] = $readiness['total'];
        $summary['complete_rows'] = $readiness['complete'];
        $summary['incomplete_rows'] = $readiness['total'] - $readiness['complete'];
        $summary['blocking_issues'] = $issues->where('level', 'blocking')->count();
        $exports = ReportExportRequest::where('requested_by', $request->user()->id)->where('export_type', 'diniyyah_ledger_excel')->where('filters->snapshot_id', $snapshot->id)->latest('id')->limit(5)->get();
        $ledger = app(DiniyyahLedgerPresentation::class)->build($snapshot);
        $frozen = in_array($snapshot->status, ['locked', 'published'], true);
        $blockingReason = $syncError ?? $readiness['blocking_reason'];
        $revisions = $snapshot->revisions()->whereNull('closed_at')->with('assessmentSet.classSubject.subject', 'editor')->get();
        $live = ! $snapshot->diniyyahIsLocked() || $revisions->isNotEmpty()
            ? app(DiniyyahInputProgressService::class)->forClassroom($snapshot->classroomTerm) : null;

        $canCorrectJuz = ! $syncError && $this->allowsJuzCorrection($snapshot, $revisions)
            && app(GradeInputAccess::class)->isOpen();

        return view('diniyyah.ledger.show', compact('canCorrectJuz', 'snapshot', 'columns', 'summary', 'issues', 'exports', 'ledger', 'frozen', 'blockingReason', 'readiness', 'revisions', 'live', 'syncError'));
    }

    /**
     * Export a ledger snapshot as an Excel-compatible file.
     *
     * For large ledgers, this dispatches a queue job and notifies the user.
     * For normal sizes, it generates synchronously.
     */
    public function exportExcel(Request $request, DiniyyahLedgerSnapshot $snapshot, DiniyyahLedgerExporter $exporter): StreamedResponse|RedirectResponse
    {
        abort_unless($this->access->allows($request->user(), $snapshot->classroom_term_id), 403);

        $includeArchivedStudents = false;
        $studentCount = $includeArchivedStudents
            ? $snapshot->rows()->count()
            : $snapshot->rows()->whereHas('classEnrollment.student', fn ($query) => $query->where('status', 'active'))->count();

        // For large ledgers (30+ students), use queue
        if ($studentCount > 30 && config('queue.default') !== 'sync') {
            $exportRequest = ReportExportRequest::create([
                'requested_by' => $request->user()->id,
                'export_type' => 'diniyyah_ledger_excel',
                'panel_key' => 'diniyyah',
                'filters' => ['snapshot_id' => $snapshot->id],
                'status' => 'queued',
            ]);

            ExportDiniyyahLedgerExcel::dispatch($exportRequest->id);

            return redirect()
                ->route('diniyyah.ledger.show', $snapshot)
                ->with('status', 'Export Excel leger sedang diproses. File akan tersedia saat selesai.');
        }

        // Synchronous export for normal sizes
        $content = $exporter->export($snapshot->id, $includeArchivedStudents);
        $filename = 'Leger-Diniyyah-'.str()->slug($snapshot->classroomTerm?->name ?? 'export').'.xlsx';

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function allowsJuzCorrection(DiniyyahLedgerSnapshot $ledger, \Illuminate\Support\Collection $open): bool
    {
        return ($ledger->snapshot_data['layout_version'] ?? '') === 'combined-v1'
            && (($ledger->status === 'draft' && $open->isEmpty())
                || (in_array($ledger->status, ['locked', 'published'], true) && $open->whereNull('assessment_set_id')->isNotEmpty()));
    }

    public function correctJuz(Request $request, DiniyyahLedgerSnapshot $snapshot, DiniyyahKkmResolver $locks): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->allows($user, $snapshot->classroom_term_id), 403);
        $input = $request->validate([
            'enrollment_id' => ['required', 'integer', 'min:1'],
            'review_version' => ['required', 'string', 'size:64'],
            'restore' => ['sometimes', 'boolean'],
            'text' => ['exclude_if:restore,1', 'required', 'string', 'max:255', 'regex:/\A'.TahfidzReportWorkflow::JUZ_PATTERN.'\z/u'],
        ], [
            'text.required' => 'Isi juz yang diujikan.',
            'text.regex' => 'Ikuti contoh penulisan di bawah. Gunakan nomor juz 1 sampai 30.',
            'text.max' => 'Teks maksimal 255 karakter.',
        ]);

        return $locks->withClassLocks($snapshot->classroomTerm, function () use ($snapshot, $user, $input) {
            app(GradeInputAccess::class)->ensureOpenForWrite();
            $ledger = DiniyyahLedgerSnapshot::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->allows($user, $ledger->classroom_term_id), 403);
            $data = $ledger->snapshot_data;
            $open = $ledger->revisions()->whereNull('closed_at')->get();
            if (! $this->allowsJuzCorrection($ledger, $open)) {
                abort(409, 'Koreksi juz tidak tersedia. Periksa akses revisi Tahfidz dan muat ulang leger.');
            }
            if (! hash_equals($ledger->reviewVersion(), $input['review_version'])
                || app(DiniyyahLedgerSyncService::class)->needsRefresh($ledger)) {
                abort(409, 'Data berubah. Tutup jendela ini dan muat ulang leger sebelum mengedit.');
            }

            $id = (int) $input['enrollment_id'];
            $row = $ledger->rows()->where('class_enrollment_id', $id)->firstOrFail();
            $enrollment = $ledger->classroomTerm->enrollments()->where('status', 'active')->forVisibleStudents()->findOrFail($id);
            $cell = $row->cells()->where('column_key', 'tahfidz_juz')->where('source_type', 'tahfidz_snapshot')->firstOrFail();
            abort_if(blank($cell->value_text), 409, 'Tunggu sampai data juz dari guru Tahfidz tersedia.');
            $before = $data['pending_juz'][$id]['text'] ?? $cell->value_text;
            $original = $data['juz_corrections'][$id]['original'] ?? $cell->value_text;
            $text = ($input['restore'] ?? false) ? $original : $input['text'];
            if ($before !== $text) {
                $correction = ['student_id' => $enrollment->student_id, 'original' => $original, 'text' => $text];
                if ($open->isNotEmpty()) {
                    // Keep the locked cells intact until the previous version has been archived.
                    if ($text === $cell->value_text) {
                        unset($data['pending_juz'][$id]);
                        if (empty($data['pending_juz'])) {
                            unset($data['pending_juz']);
                        }
                    } else {
                        $data['pending_juz'][$id] = $correction;
                    }
                } else {
                    if ($text === $original) {
                        unset($data['juz_corrections'][$id]);
                    } else {
                        $data['juz_corrections'][$id] = $correction;
                    }
                    $cell->update(['value_text' => $text]);
                }
                $ledger->update(['snapshot_data' => $data]);
                activity('academic-data')->performedOn($ledger)->causedBy($user)
                    ->withProperties(['enrollment_id' => $id, 'before' => $before, 'after' => $text])
                    ->log('ledger_juz_corrected');
            }

            return response()->json(['text' => $text, 'version' => $ledger->refresh()->reviewVersion()]);
        });
    }

    public function finalize(Request $request, DiniyyahLedgerSnapshot $snapshot, DiniyyahLedgerWorkflow $workflow): RedirectResponse
    {
        abort_unless($this->access->allows($request->user(), $snapshot->classroom_term_id), 403);
        try {
            $data = $request->validate(['review_version' => ['sometimes', 'string', 'size:64']]);
            $workflow->lock($snapshot, $request->user(), $data['review_version'] ?? null);
        } catch (\DomainException|ValidationException $exception) {
            return back()->withErrors(['ledger' => $exception->getMessage()]);
        }

        return back()->with('status', 'Leger dikunci. Rapor yang belum ada dibuat otomatis. Buka Rapor kelas untuk meninjau dan mencetak F4.');
    }

    public function sealDiniyyah(Request $request, ClassroomTerm $classroomTerm, DiniyyahLedgerWorkflow $workflow): RedirectResponse
    {
        abort_unless($this->access->allows($request->user(), $classroomTerm->id), 403);
        $redirect = redirect()->route('guru.report-workflow', ['classroom_term_id' => $classroomTerm->id]);
        try {
            $snapshot = $workflow->sealDiniyyah($classroomTerm, $request->user());
        } catch (\DomainException|ValidationException $exception) {
            return $redirect->withErrors(['ledger' => $exception->getMessage()])->with('show_diniyyah_lock_issue', true);
        }

        return $redirect->with('status', in_array($snapshot->status, ['locked', 'published'], true)
            ? 'Leger terkunci. Periksa rapor kelas sebelum mencetak.'
            : 'Nilai Diniyyah terkunci. Lengkapi rapor gabungan setelah Tahfidz siap.');
    }

    public function exportPdf(Request $request, DiniyyahLedgerSnapshot $snapshot)
    {
        abort_unless($this->access->allows($request->user(), $snapshot->classroom_term_id), 403);
        $snapshot->load(['classroomTerm', 'academicTerm.academicYear', 'rows.cells', 'rows.classEnrollment.student']);
        $snapshot->setRelation('rows', $snapshot->rows->filter(fn ($row) => $row->classEnrollment?->student?->status === 'active')->values());

        return Pdf::loadView('diniyyah.ledger.pdf', ['snapshot' => $snapshot, 'ledger' => app(DiniyyahLedgerPresentation::class)->build($snapshot)])
            ->setPaper('a4', 'landscape')->download('leger-kelas.pdf')->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function downloadExport(Request $request, ReportExportRequest $exportRequest)
    {
        abort_unless($exportRequest->requested_by === $request->user()->id && $exportRequest->export_type === 'diniyyah_ledger_excel', 403);
        $snapshot = DiniyyahLedgerSnapshot::findOrFail($exportRequest->filters['snapshot_id'] ?? null);
        abort_unless($this->access->allows($request->user(), $snapshot->classroom_term_id), 403);
        abort_unless($exportRequest->status === 'completed' && $exportRequest->file_path && Storage::disk('local')->exists($exportRequest->file_path), 404);

        return Storage::disk('local')->download($exportRequest->file_path, 'leger-kelas.xlsx', ['Cache-Control' => 'private, no-store']);
    }
}
