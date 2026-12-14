<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\TahfidzHalaqahMember;
use App\Models\TahfidzReportClaim;
use App\Models\TahfidzReportEntry;
use App\Models\User;
use App\Services\DiniyyahLedgerAccess;
use App\Services\GradeInputAccess;
use App\Services\TahfidzReportSources;
use App\Services\TahfidzReportWorkbook;
use App\Services\TahfidzReportWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TahfidzReportController extends Controller
{
    public function __construct(
        private readonly TahfidzReportWorkflow $workflow,
        private readonly TahfidzReportSources $sources,
    ) {}

    public function index(Request $request, GradeInputAccess $access): View
    {
        $gradeInputOpen = $access->isOpen();
        $filters = $request->validate([
            'academic_term_id' => ['nullable', 'integer', 'min:1'],
            'classroom_term_id' => ['nullable', 'integer', 'min:1'],
            'enrollment_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $terms = AcademicTerm::with('academicYear')->orderByDesc('is_active')->orderByDesc('id')->get();
        $term = isset($filters['academic_term_id']) ? $terms->find($filters['academic_term_id']) : $terms->first();
        abort_if(isset($filters['academic_term_id']) && ! $term, 404);

        $selfSelection = $term?->usesTeacherTahfidzSelection() ?? false;
        $roster = $term ? $this->workflow->enrollments($request->user(), $term) : null;
        $eligible = $term ? $this->workflow->eligibleEnrollments($request->user(), $term->id) : null;
        $classOptions = $selfSelection ? $eligible : $roster;
        $classrooms = $classOptions ? ClassroomTerm::whereIn('id', (clone $classOptions)->select('classroom_term_id'))
            ->orderBy('name')->orderBy('id')->get() : collect();
        $classroom = $classrooms->firstWhere('id', $filters['classroom_term_id'] ?? null);
        abort_if(isset($filters['classroom_term_id']) && ! $classroom, 403);
        $candidates = $eligible && $classroom ? $eligible->where('classroom_term_id', $classroom->id)->with('student')->get()
            ->sortBy('student.name', SORT_NATURAL | SORT_FLAG_CASE) : collect();
        $candidateTeachers = collect();
        if ($candidates->isNotEmpty()) {
            $studentIds = $candidates->pluck('student_id');
            $candidateTeachers = $selfSelection
                ? TahfidzReportClaim::activeInTerm($term->id)->whereIn('student_id', $studentIds)
                    ->with('teacher')->get()->keyBy('student_id')->map->teacher
                : TahfidzHalaqahMember::activeInTerm($term->id)->whereIn('student_id', $studentIds)
                    ->with('halaqah.teacher')->get()->groupBy('student_id')
                    ->map(fn ($members) => $members->count() === 1 ? $members->first()->halaqah->teacher : null);
        }
        $semesterEnrollments = $roster ? $roster->with('student', 'classroomTerm')->orderBy('roll_number')->orderBy('student_id')->get()
            ->sortBy(fn (ClassEnrollment $enrollment) => $enrollment->classroomTerm->name, SORT_NATURAL | SORT_FLAG_CASE) : collect();
        $enrollments = $classroom ? $semesterEnrollments->where('classroom_term_id', $classroom->id)->values() : $semesterEnrollments;
        $selectedEnrollment = $enrollments->firstWhere('id', $filters['enrollment_id'] ?? null);
        abort_if(isset($filters['enrollment_id']) && ! $selectedEnrollment, 403);
        $states = [];
        $values = [];
        $lockedClasses = $classroom ? [$classroom->id => $this->workflow->isLocked($classroom)] : [];
        if ($semesterEnrollments->isNotEmpty()) {
            $sources = $this->sources->loadForTerm($term->id, $semesterEnrollments->pluck('student_id'));
            foreach ($semesterEnrollments as $enrollment) {
                $states[$enrollment->id] = $this->sources->resolve($sources, $enrollment->student_id);
                $lockedClasses[$enrollment->classroom_term_id] ??= $this->workflow->isLocked($enrollment->classroomTerm);
            }
            if ($selectedEnrollment) {
                $values = $this->sources->entryValues($sources, $selectedEnrollment->student_id);
            }
        }
        $readyToSend = $semesterEnrollments->filter(fn (ClassEnrollment $enrollment) => $gradeInputOpen && ! $lockedClasses[$enrollment->classroom_term_id]
            && $this->workflow->canSendDraft($states[$enrollment->id]['entry'], $request->user(), $term))->values();
        $reportEnrollments = $semesterEnrollments->filter(fn (ClassEnrollment $enrollment) => $this->sources->hasSavedScores($states[$enrollment->id]));
        $canDownloadReport = $reportEnrollments->isNotEmpty();
        $canDownloadClassReport = $classroom && $reportEnrollments->contains('classroom_term_id', $classroom->id);
        $revisionClasses = DiniyyahLedgerSnapshot::whereIn('classroom_term_id', array_keys($lockedClasses))
            ->whereHas('revisions', fn ($query) => $query->whereNull('closed_at')->whereNull('assessment_set_id'))
            ->pluck('classroom_term_id');

        return view('guru.tahfidz-report.index', compact(
            'terms', 'term', 'classrooms', 'classroom', 'enrollments', 'selectedEnrollment', 'states', 'values', 'revisionClasses',
            'lockedClasses', 'selfSelection', 'candidates', 'candidateTeachers', 'readyToSend', 'canDownloadReport', 'canDownloadClassReport', 'gradeInputOpen'
        ));
    }

    public function claim(Request $request, ClassroomTerm $classroom): RedirectResponse
    {
        $data = $request->validate(['enrollment_id' => ['required', 'integer', 'min:1']], [], ['enrollment_id' => 'santri']);
        $enrollment = $classroom->enrollments()->find($data['enrollment_id']);
        if (! $enrollment) {
            throw ValidationException::withMessages(['enrollment_id' => 'Santri sudah tidak terdaftar di kelas ini. Pilih ulang.']);
        }

        $this->workflow->updateSelection($request->user(), $enrollment);

        return redirect()->to(route('guru.tahfidz-report.index', [
            'academic_term_id' => $classroom->academic_term_id, 'classroom_term_id' => $classroom->id, 'enrollment_id' => $enrollment->id,
        ]).'#isi-nilai')->with('status', $enrollment->student->name.' ditambahkan ke daftar Anda.');
    }

    public function release(Request $request, ClassEnrollment $enrollment): RedirectResponse
    {
        $data = $request->validate(['release_version' => ['required', 'integer', 'min:0']], [
            'release_version.required' => 'Muat ulang halaman sebelum melepas pilihan santri.',
        ]);
        $this->workflow->updateSelection($request->user(), $enrollment, release: true, expectedVersion: (int) $data['release_version']);

        return to_route('guru.tahfidz-report.index', [
            'academic_term_id' => $enrollment->academic_term_id, 'classroom_term_id' => $enrollment->classroom_term_id,
        ])->with('status', 'Pilihan untuk '.$enrollment->student->name.' dilepas. Semua isian Nilai Tahfidz Rapor dikosongkan.');
    }

    public function save(Request $request, ClassEnrollment $enrollment): RedirectResponse
    {
        $data = $request->validate(TahfidzReportWorkflow::valueRules() + [
            'version' => ['required', 'integer', 'min:0'],
        ], TahfidzReportWorkflow::valueMessages());
        $this->workflow->save($request->user(), $enrollment, $data, false, (int) $data['version']);

        return to_route('guru.tahfidz-report.index', [
            'academic_term_id' => $enrollment->academic_term_id, 'classroom_term_id' => $enrollment->classroom_term_id,
        ])->with('status', $enrollment->student->name.' · Nilai disimpan sementara.');
    }

    public function send(Request $request, AcademicTerm $term): RedirectResponse
    {
        $data = $request->validate([
            'classroom_term_id' => ['nullable', 'integer', 'min:1'],
            'drafts' => ['required', 'array', 'list', 'min:1'],
            'drafts.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], ['drafts.required' => 'Centang “Sudah benar” untuk setiap santri sebelum mengirim.']);
        $classroomId = isset($data['classroom_term_id']) ? (int) $data['classroom_term_id'] : null;
        $this->workflow->sendDrafts($request->user(), $term, $data['drafts'], $classroomId);

        return to_route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'classroom_term_id' => $classroomId])
            ->with('status', 'Nilai '.count($data['drafts']).' santri sudah dikirim ke wali kelas untuk diperiksa.');
    }

    public function download(Request $request, AcademicTerm $term, TahfidzReportWorkbook $workbooks): StreamedResponse|RedirectResponse
    {
        $classId = $request->validate(['classroom_term_id' => ['nullable', 'integer', 'min:1']])['classroom_term_id'] ?? null;
        $classroom = $classId ? ClassroomTerm::where('academic_term_id', $term->id)->findOrFail($classId) : null;
        $enrollments = $this->workflow->enrollments($request->user(), $term)
            ->when($classroom, fn ($query) => $query->where('classroom_term_id', $classroom->id))
            ->with('student', 'classroomTerm')->orderBy('roll_number')->orderBy('student_id')->get()
            ->sortBy(fn ($enrollment) => $enrollment->classroomTerm->name, SORT_NATURAL | SORT_FLAG_CASE);
        abort_if($enrollments->isEmpty(), 403, 'Belum ada santri yang dapat Anda isi pada pilihan ini.');
        $sources = $this->sources->loadForTerm($term->id, $enrollments->pluck('student_id'));
        $states = $enrollments->mapWithKeys(fn (ClassEnrollment $enrollment) => [
            $enrollment->id => $this->sources->resolve($sources, $enrollment->student_id),
        ])->filter(fn (array $state) => $this->sources->hasSavedScores($state));
        if ($states->isEmpty()) {
            return to_route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'classroom_term_id' => $classId])
                ->withErrors(['report' => 'Belum ada nilai Tahfidz tersimpan untuk pilihan ini.']);
        }

        $term->load('academicYear');
        $workbook = $workbooks->create($term, $classroom, $enrollments->whereIn('id', $states->keys()), $states->all());
        $scope = $classroom ? Str::slug($classroom->name).'-'.$classroom->id
            : ($term->usesTeacherTahfidzSelection() ? 'semua-santri-pilihan' : 'semua-anggota-halaqoh');
        $period = Str::slug($term->academicYear?->name.'-'.$term->name);

        return response()->streamDownload(function () use ($workbook) {
            try {
                (new Xlsx($workbook))->save('php://output');
            } finally {
                $workbook->disconnectWorksheets();
            }
        }, "laporan-nilai-tahfidz-{$period}-{$scope}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function monitor(Request $request, ClassroomTerm $classroom, DiniyyahLedgerAccess $access): View
    {
        abort_unless($access->allows($request->user(), $classroom->id), 403);
        $classroom->load('academicTerm.academicYear');
        $enrollments = $classroom->enrollments()->where('status', 'active')->forVisibleStudents()
            ->with('student')->orderBy('roll_number')->orderBy('student_id')->get();
        $sources = $this->sources->load($classroom, $enrollments->pluck('student_id'));
        $states = $enrollments->mapWithKeys(fn ($enrollment) => [
            $enrollment->id => $this->sources->resolve($sources, $enrollment->student_id),
        ]);
        $users = User::with('teacher')->whereIn('id', $states->pluck('entry.input_by')->filter()->unique())->get()
            ->mapWithKeys(fn ($user) => [$user->id => $user->teacher?->name ?? $user->name]);
        $locked = $this->workflow->isLocked($classroom);
        $selfSelection = $classroom->academicTerm->usesTeacherTahfidzSelection();
        $studentIds = $enrollments->pluck('student_id');
        $claims = $selfSelection ? TahfidzReportClaim::activeInTerm($classroom->academic_term_id)
            ->whereIn('student_id', $studentIds)->with('teacher')->get()->keyBy('student_id') : collect();
        $memberships = $selfSelection ? collect() : TahfidzHalaqahMember::activeInTerm($classroom->academic_term_id)
            ->whereIn('student_id', $studentIds)->with('halaqah.teacher')->get()->groupBy('student_id');
        $inputRole = $this->workflow->inputRole($classroom->academicTerm);
        $filledByInstructor = $enrollments->mapWithKeys(function (ClassEnrollment $enrollment) use ($claims, $memberships, $states, $inputRole) {
            $members = $memberships->get($enrollment->student_id);
            $teacher = $claims->get($enrollment->student_id)?->teacher
                ?? ($members?->count() === 1 ? $members->first()->halaqah->teacher : null);
            $entry = $states[$enrollment->id]['entry'];

            return [$enrollment->id => $teacher?->status === 'active' && ! $teacher->trashed() && $teacher->gender === $enrollment->student->gender
                && $teacher->user_id !== null && $teacher->user_id === $entry?->input_by
                && $entry->input_role === $inputRole && $entry->status !== TahfidzReportEntry::STATUS_CLEARED];
        });

        $revising = ! $locked && $this->workflow->revisionLedger($classroom) !== null;
        return view('guru.tahfidz-report.monitor', compact('classroom', 'enrollments', 'states', 'users', 'locked', 'memberships', 'filledByInstructor', 'selfSelection', 'claims', 'revising'));
    }

    public function review(Request $request, ClassEnrollment $enrollment): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $this->workflow->review($request->user(), $enrollment, (int) $data['version']);

        return back()->with('status', 'Nilai ditandai sudah diperiksa. Buka Alur Nilai & Rapor untuk memperbarui rekap kelas.');
    }
}
