<?php

namespace App\Services;

use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahClassSubject;
use Illuminate\Support\Collection;

class DiniyyahInputProgressService
{
    public function forClassroom(ClassroomTerm $classroom): array
    {
        $enrollments = $classroom->enrollments()->where('status', 'active')->forVisibleStudents()
            ->with('student:id,name,nis')->orderBy('roll_number')->orderBy('id')->get();
        $subjects = $classroom->diniyyahClassSubjects()->where('is_active', true)->where('appears_on_ledger', true)->assessed()
            ->with(['subject', 'teacherAssignments.teacher', 'assessmentSets.results' => fn ($query) => $query->whereIn('class_enrollment_id', $enrollments->modelKeys())])
            ->orderBy('sort_order')->orderBy('id')->get();
        $homeroomNames = $this->currentTeacherNames($classroom->homeroomAssignments()->with('teacher')->get());
        $columns = $subjects->flatMap(function (DiniyyahClassSubject $subject) use ($classroom, $enrollments, $homeroomNames): array {
            $subject->setRelation('classroomTerm', $classroom);
            $sets = $subject->assessmentSets->where('appears_on_ledger', true);
            $teachers = $subject->subject?->isSuluk() ? $homeroomNames : $this->currentTeacherNames($subject->teacherAssignments);
            $name = $subject->subject?->name ?? 'Mapel kelas';
            if ($sets->isEmpty()) {
                return [['name' => $name, 'teachers' => $teachers, 'set' => null, 'scores' => collect(),
                    'count' => 0, 'reason' => 'Set penilaian belum dibuat.']];
            }

            return $sets->map(function (DiniyyahAssessmentSet $set) use ($enrollments, $subject, $name, $teachers): array {
                $set->setRelation('classSubject', $subject);
                $scores = $set->results->where('is_complete', true)->whereNotNull('final_score')->pluck('final_score', 'class_enrollment_id');
                if ($set->usesTafsirUas()) {
                    $scores = $set->results->keyBy('class_enrollment_id')
                        ->map(fn ($result) => $set->savedTafsirUas($result))->filter(fn ($score) => $score !== null);
                }
                $reason = match (true) {
                    $set->missingExamName() => 'Nama ujian Praktik Ibadah belum diisi.',
                    $scores->count() < $enrollments->count() => $scores->count().' dari '.$enrollments->count().' santri sudah dinilai.',
                    $enrollments->isEmpty() => 'Belum ada santri aktif.',
                    default => null,
                };

                return ['name' => $name, 'teachers' => $teachers, 'set' => $set, 'scores' => $scores, 'count' => $scores->count(), 'reason' => $reason];
            })->values()->all();
        });

        return [
            'enrollments' => $enrollments,
            'columns' => $columns,
            'incomplete' => $columns->filter(fn ($column) => $column['reason'] !== null)->values(),
        ];
    }

    private function currentTeacherNames(Collection $assignments): string
    {
        return $assignments
            ->filter(fn ($assignment) => $assignment->teacher?->status === 'active'
                && (! $assignment->starts_at || $assignment->starts_at->lte(today()))
                && (! $assignment->ends_at || $assignment->ends_at->gte(today())))
            ->pluck('teacher.name')->filter()->unique()->join(', ') ?: 'Guru belum ditugaskan';
    }

    public function summaries(): Collection
    {
        return DiniyyahAssessmentSet::query()
            ->with([
                'classSubject.classroomTerm' => function ($query) {
                    $query->withCount(['enrollments as active_enrollments_count' => function ($q) {
                        $q->where('status', 'active')->forVisibleStudents();
                    }]);
                },
                'classSubject.subject',
                'classSubject.teacherAssignments.teacher',
                'results',
            ])
            ->latest()
            ->get()
            ->map(fn (DiniyyahAssessmentSet $assessmentSet) => $this->summary($assessmentSet));
    }

    /** @return array<string, mixed> */
    public function summary(DiniyyahAssessmentSet $assessmentSet): array
    {
        $assessmentSet->loadMissing([
            'classSubject.classroomTerm' => function ($query) {
                $query->withCount(['enrollments as active_enrollments_count' => function ($q) {
                    $q->where('status', 'active')->forVisibleStudents();
                }]);
            },
            'classSubject.subject',
            'classSubject.teacherAssignments.teacher',
        ]);

        $totalStudents = $assessmentSet->classSubject?->classroomTerm?->active_enrollments_count;

        if ($totalStudents === null) {
            $totalStudents = ClassEnrollment::query()
                ->where('classroom_term_id', $assessmentSet->classSubject->classroom_term_id)
                ->where('status', 'active')
                ->forVisibleStudents()
                ->count();
        }

        $completeStudents = $assessmentSet->complete_students_count ?? $assessmentSet->results()->where('is_complete', true)->whereNotNull('final_score')
            ->whereHas('classEnrollment', fn ($q) => $q->where('classroom_term_id', $assessmentSet->classSubject->classroom_term_id)
                ->where('status', 'active')->forVisibleStudents())->count();
        $incompleteStudents = max($totalStudents - $completeStudents, 0);
        $progressPercentage = $totalStudents > 0 ? round($completeStudents / $totalStudents * 100, 2) : 0.0;
        $teachers = $assessmentSet->classSubject?->subject?->isSuluk()
            ? $assessmentSet->classSubject->classroomTerm->homeroomAssignments()->with('teacher')
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', today()))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', today()))->get()
            : $assessmentSet->classSubject?->teacherAssignments;

        return [
            'assessment_set' => $assessmentSet,
            'classroom_name' => $assessmentSet->classSubject?->classroomTerm?->name,
            'subject_name' => $assessmentSet->classSubject?->subject?->name,
            'teacher_names' => $teachers
                ?->pluck('teacher.name')
                ->filter()
                ->unique()
                ->values()
                ->all() ?? [],
            'total_students' => $totalStudents,
            'complete_students' => $completeStudents,
            'incomplete_students' => $incompleteStudents,
            'progress_percentage' => $progressPercentage,
            'status' => $assessmentSet->status,
        ];
    }
}
