<?php

namespace App\Services;

use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahScore;

class PkbmGradeReader
{
    public function __construct(private DiniyyahAssessmentComponentBuilder $components) {}

    public function read(ClassroomTerm $classroom, DiniyyahClassSubject $subject): array
    {
        $enrollments = $classroom->enrollments()
            ->where('academic_term_id', $classroom->academic_term_id)
            ->where('status', 'active')
            ->forVisibleStudents()
            ->with('student:id,name')
            ->orderByRaw('roll_number IS NULL')
            ->orderBy('roll_number')
            ->orderBy('student_id')
            ->get(['id', 'student_id', 'roll_number']);
        $enrollmentIds = $enrollments->modelKeys();

        $assessments = $subject->assessmentSets()
            ->with([
                'components',
                'scores' => fn ($query) => $query->whereIn('class_enrollment_id', $enrollmentIds),
                'results' => fn ($query) => $query->whereIn('class_enrollment_id', $enrollmentIds),
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (DiniyyahAssessmentSet $set) use ($subject): array {
                $set->setRelation('classSubject', $subject);
                if ($set->usesDirectPracticeScore()) {
                    $set->setRelation('components', $set->components->where('component_group', 'final'));
                }

                return [
                    'title' => $set->title,
                    'testedMaterial' => in_array(trim($set->tested_material ?? ''), DiniyyahAssessmentSet::EMPTY_EXAM_NAMES, true) ? null : $set->tested_material,
                    'validated' => $set->status === 'validated',
                    'components' => $this->components->ordered($set),
                    'scores' => $set->scores->groupBy('class_enrollment_id')
                        ->map(fn ($scores) => $scores->keyBy(fn (DiniyyahScore $score) => $score->diniyyah_score_component_id)),
                    'results' => $set->results->keyBy('class_enrollment_id'),
                ];
            });

        return compact('enrollments', 'assessments');
    }
}
