<?php

namespace App\Http\Controllers;

use App\Models\ClassEnrollment;
use App\Models\TahfidzHalaqahMember;
use App\Models\TasmiExaminerAssignment;
use App\Models\TasmiRecord;
use App\Models\TasmiSubmission;
use App\Models\Teacher;
use App\Services\TasmiService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TasmiSubmissionController extends Controller
{
    public function __construct(private readonly TasmiService $service) {}

    private function roster(Request $request)
    {
        $teacher = $request->user()->teacher;
        $term = $this->service->activeAcademicTerm();
        abort_unless($teacher?->status === 'active' && $term, 403);
        $members = TahfidzHalaqahMember::activeInTerm($term->id)
            ->whereHas('halaqah', fn ($q) => $q->where(fn ($h) => $h
                ->where('teacher_id', $teacher->id)->orWhere('assistant_teacher_id', $teacher->id)));

        return ClassEnrollment::where('academic_term_id', $term->id)->where('status', 'active')
            ->forVisibleStudents()->whereIn('student_id', $members->select('student_id'))
            ->with(['student', 'classroomTerm.classroom']);
    }

    public function index(Request $request)
    {
        $students = $this->roster($request)->get()->sortBy('student.name');
        $pending = TasmiSubmission::where('teacher_id', $request->user()->teacher->id)
            ->whereIn('class_enrollment_id', $students->modelKeys())->whereNull('tasmi_record_id')
            ->with('enrollment.student')->oldest()->get();

        return view('guru.tasmi.submit', compact('students', 'pending'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'exam_type' => ['required', Rule::in(array_keys(TasmiRecord::examTypeOptions()))],
            'juz_start' => ['required', 'integer', 'between:1,30'],
            'juz_end' => ['required_if:exam_type,5_juz', 'nullable', 'integer', 'between:1,30'],
        ]);
        $enrollment = $this->roster($request)->where('student_id', $data['student_id'])->first();
        abort_unless($enrollment, 403);
        $start = (int) $data['juz_start'];
        $end = (int) ($data['juz_end'] ?? $start);
        $length = $data['exam_type'] === TasmiRecord::EXAM_TYPE_ONE_JUZ ? 1 : 5;
        if (abs($start - $end) + 1 !== $length) {
            throw ValidationException::withMessages(['juz_end' => "Ubah rentang menjadi tepat {$length} juz."]);
        }

        $gender = $enrollment->student->gender;
        $pj = TasmiExaminerAssignment::where('academic_term_id', $enrollment->academic_term_id)
            ->where('status', 'active')->whereHas('teacher', fn ($q) => $q->where('gender', $gender)
                ->where('status', 'active')->whereNotNull('user_id'))->exists();
        $class = $enrollment->classroomTerm;
        if (! $pj || ! in_array($gender, ['male', 'female'], true) || $class->status !== 'active'
            || ! $class->classroom->is_active || $class->classroom->gender_group !== $gender) {
            throw ValidationException::withMessages(['student_id' => 'Periksa kelas, jenis kelamin santri dan penugasan PJ aktif dengan admin.']);
        }

        try {
            TasmiSubmission::create([
                'teacher_id' => $request->user()->teacher->id,
                'class_enrollment_id' => $enrollment->id,
                'exam_type' => $data['exam_type'],
                'juz_start' => $start,
                'juz_end' => $end,
                'pending_key' => implode('-', [$enrollment->id, min($start, $end), max($start, $end)]),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['student_id' => 'Ujian ini sudah ada dalam antrean.']);
        }

        return back()->with('status', "Pengajuan {$enrollment->student->name} masuk antrean PJ Tasmi'.");
    }

    public function notice(Request $request)
    {
        $teacher = $request->user()->teacher;
        abort_unless($teacher && $request->user()->isTasmiExaminer(), 403);
        $assignment = $this->service->activeExaminerAssignment($teacher);
        abort_unless($assignment, 403);
        $ids = TasmiSubmission::waitingFor($teacher, $assignment->academic_term_id)->pluck('id');

        return response()->json(['count' => $ids->count(), 'latest' => $ids->max()]);
    }
}
