<?php

namespace App\Http\Controllers;

use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\ReportCard;
use App\Services\DiniyyahAssessmentAccess;
use App\Services\DiniyyahLedgerAccess;
use App\Services\DiniyyahLedgerWorkflow;
use App\Services\ReportCardPrintService;
use App\Services\TahfidzReportSources;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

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
                $details += $this->homeroomProgress($classroom, $ownSubjects);
            }
        }

        return view('guru.report-workflow', compact('classrooms', 'classroom', 'details'));
    }

    private function homeroomProgress(ClassroomTerm $classroom, Collection $ownSubjects): array
    {
        $snapshot = DiniyyahLedgerSnapshot::where('classroom_term_id', $classroom->id)
            ->where('academic_term_id', $classroom->academic_term_id)->first();
        if ($snapshot && in_array($snapshot->status, ['locked', 'published'], true)) {
            return $this->reportProgress($snapshot) + ['snapshot' => $snapshot, 'frozen' => true];
        }

        $enrollments = $classroom->enrollments()->where('status', 'active')->forVisibleStudents()
            ->with('student:id,name')->orderBy('roll_number')->orderBy('id')->get(['id', 'student_id']);
        $subjects = $classroom->diniyyahClassSubjects()->where('is_active', true)->where('appears_on_ledger', true)
            ->with('subject', 'assessmentSets.results', 'assessmentSets.classSubject.subject')->get();
        $sets = $subjects->flatMap->assessmentSets->where('appears_on_ledger', true);
        $withoutSet = $subjects->filter(fn ($subject) => $subject->assessmentSets->isEmpty())
            ->map(fn (DiniyyahClassSubject $subject) => $subject->subject?->name ?? 'Mapel kelas')->values();
        $diniyyahIssues = $sets->map(fn (DiniyyahAssessmentSet $set) => $this->assessmentIssue(
            $set, $enrollments, $ownSubjects->contains('id', $set->diniyyah_class_subject_id), (bool) $classroom->academicTerm->kkm_workflow_enabled,
        ))->filter()->values();
        $diniyyahReady = $enrollments->isNotEmpty() && $sets->isNotEmpty() && $withoutSet->isEmpty() && $diniyyahIssues->isEmpty();
        $editableIssue = $diniyyahIssues->firstWhere('can_edit', true);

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

        return compact('snapshot', 'enrollments', 'sets', 'withoutSet', 'diniyyahIssues', 'diniyyahReady', 'editableIssue', 'forReview',
            'waitingTahfidz', 'reviewedCount', 'inputsReady', 'ledgerReadiness') + ['frozen' => false];
    }

    private function assessmentIssue(DiniyyahAssessmentSet $set, Collection $enrollments, bool $owned, bool $requiresKkm): ?array
    {
        $complete = $set->results->where('is_complete', true)->whereNotNull('final_score')->pluck('class_enrollment_id');
        $missingStudents = $enrollments->whereNotIn('id', $complete)->pluck('student.name');
        [$reason, $canEdit] = match (true) {
            $set->status === 'validated' && ($set->missingExamName() || $missingStudents->isNotEmpty()) => ['Minta Kabag Diniyyah membuka revisi untuk melengkapi penilaian.', false],
            $set->status === 'submitted' => ['Menunggu validasi Kabag Diniyyah atau Admin.', false],
            $set->missingExamName() => [$owned ? 'Isi nama ujian.' : 'Nama ujian perlu diisi oleh guru mapel.', $owned],
            $set->status === 'needs_revision' => [$owned ? 'Perbaiki nilai sesuai catatan pemeriksa.' : 'Guru mapel perlu memperbaiki nilai.', $owned],
            $missingStudents->isNotEmpty() => [$owned ? 'Lengkapi nilai santri.' : 'Nilai santri perlu dilengkapi oleh guru mapel.', $owned],
            $requiresKkm && $set->kkm_revision_id === null => ['Menunggu KKM yang disahkan Kabag Diniyyah atau Admin.', false],
            $set->status !== 'validated' => [$owned ? 'Ajukan nilai untuk divalidasi.' : 'Guru mapel perlu mengajukan nilai untuk divalidasi.', $owned],
            default => [null, false],
        };

        return $reason ? [
            'set' => $set, 'reason' => $reason, 'students' => $missingStudents,
            'can_edit' => $canEdit,
        ] : null;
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
