<?php

namespace App\Http\Controllers;

use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\ReportCard;
use App\Services\DiniyyahAssessmentAccess;
use App\Services\DiniyyahInputProgressService;
use App\Services\DiniyyahLedgerAccess;
use App\Services\DiniyyahLedgerWorkflow;
use App\Services\ReportCardPrintService;
use App\Services\TahfidzReportSources;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GuruReportWorkflowController extends Controller
{
    public function __invoke(Request $request, DiniyyahAssessmentAccess $assessments, DiniyyahLedgerAccess $homerooms): View
    {
        $user = $request->user();
        $classroomId = $request->validate(['classroom_term_id' => ['nullable', 'integer', 'min:1']])['classroom_term_id'] ?? null;
        $ownedSubjects = $assessments->classSubjects($user);
        $homeroomClasses = $homerooms->classrooms($user)->pluck('id');
        $classrooms = ClassroomTerm::query()
            ->where(fn ($classes) => $classes->whereIn('id', $homeroomClasses)
                ->orWhereIn('id', (clone $ownedSubjects)->select('classroom_term_id')))
            ->with('academicTerm.academicYear')->orderByDesc('academic_term_id')->orderBy('name')->get();
        $classroom = $classroomId === null ? null : $classrooms->find($classroomId);
        abort_if($classroomId !== null && ! $classroom, 403);
        if ($classroomId === null) {
            $activeHomerooms = $classrooms->filter(fn (ClassroomTerm $class) => $homeroomClasses->contains($class->id) && $class->academicTerm?->is_active);
            $classroom = $activeHomerooms->count() === 1 ? $activeHomerooms->first() : null;
        }

        $details = [];
        if ($classroom) {
            $ownSubjects = $ownedSubjects->where('classroom_term_id', $classroom->id)->with('subject', 'assessmentSets.classSubject.subject')->get();
            $isHomeroom = $homeroomClasses->contains($classroom->id);
            $details = compact('ownSubjects', 'isHomeroom');
            if ($isHomeroom) {
                $details += $this->homeroomProgress($classroom);
            }
        }

        return view('guru.report-workflow', compact('classrooms', 'classroom', 'details'));
    }

    public function live(Request $request, ClassroomTerm $classroom, DiniyyahLedgerAccess $homerooms): Response
    {
        abort_unless($homerooms->allows($request->user(), $classroom->id), 403);

        return response()->view('guru.report-workflow.diniyyah-live', ['classroom' => $classroom] + $this->liveProgress($classroom))
            ->header('Cache-Control', 'private, no-store');
    }

    private function liveProgress(ClassroomTerm $classroom): array
    {
        $snapshot = $classroom->diniyyahLedgerSnapshots()->first();
        $revisions = $snapshot?->revisions()->whereNull('closed_at')->with('assessmentSet.classSubject.subject', 'editor')->get() ?? collect();
        $live = app(DiniyyahInputProgressService::class)->forClassroom($classroom);

        return compact('snapshot', 'revisions', 'live');
    }

    private function homeroomProgress(ClassroomTerm $classroom): array
    {
        $details = $this->liveProgress($classroom);
        $snapshot = $details['snapshot'];
        if ($snapshot && in_array($snapshot->status, ['locked', 'published'], true)) {
            return $details + $this->reportProgress($snapshot) + ['frozen' => true];
        }

        $enrollments = $details['live']['enrollments'];
        $diniyyahReady = $enrollments->isNotEmpty() && $details['live']['columns']->isNotEmpty() && $details['live']['incomplete']->isEmpty();

        $tahfidz = app(TahfidzReportSources::class);
        $sources = $tahfidz->load($classroom, $enrollments->pluck('student_id'));
        $tahfidzByStatus = $enrollments->groupBy(function (ClassEnrollment $enrollment) use ($tahfidz, $sources): string {
            $state = $tahfidz->resolve($sources, $enrollment->student_id);

            return match (true) {
                $state['ready'] => 'reviewed',
                $state['status'] === 'final' => 'review',
                default => 'waiting',
            };
        })->map(fn ($students) => $students->pluck('student.name'));
        $forReview = $tahfidzByStatus->get('review', collect());
        $waitingTahfidz = $tahfidzByStatus->get('waiting', collect());
        $reviewedCount = $tahfidzByStatus->get('reviewed', collect())->count();
        $inputsReady = $diniyyahReady && $forReview->isEmpty() && $waitingTahfidz->isEmpty();
        $ledgerReadiness = $snapshot ? app(DiniyyahLedgerWorkflow::class)->readiness($snapshot) : null;

        return $details + compact('enrollments', 'diniyyahReady', 'forReview', 'waitingTahfidz', 'reviewedCount', 'inputsReady', 'ledgerReadiness')
            + ['frozen' => false];
    }

    private function reportProgress(DiniyyahLedgerSnapshot $snapshot): array
    {
        $print = app(ReportCardPrintService::class);
        $cards = $print->classCards($snapshot);
        $missingReports = $snapshot->rows()->whereHas('classEnrollment.student', fn ($query) => $query->where('status', 'active'))
            ->whereNotIn('class_enrollment_id', $cards->pluck('class_enrollment_id'))->orderBy('row_number')->pluck('student_name');
        [$f4Reports, $archiveReports] = $cards->partition(fn (ReportCard $card) => $print->data($card) !== null);
        $reportIssues = $f4Reports->map(fn (ReportCard $card) => ['card' => $card, 'reasons' => $print->readiness($card)])
            ->filter(fn (array $report) => $report['reasons'] !== [])->values();
        $readyCount = $f4Reports->count() - $reportIssues->count();
        $unpublished = $cards->where('status', '!=', 'published')->count();
        $canDownloadClass = $cards->isNotEmpty() && $missingReports->isEmpty() && $reportIssues->isEmpty() && $archiveReports->isEmpty();

        return compact('cards', 'missingReports', 'archiveReports', 'reportIssues', 'readyCount', 'unpublished', 'canDownloadClass');
    }
}
