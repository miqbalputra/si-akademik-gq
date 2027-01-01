<?php

namespace App\Support;

use App\Models;
use Illuminate\Database\Eloquent\Builder;

final class GuruSemesterScope
{
    public static function register(): void
    {
        // Evaluate the route when querying, including during implicit route binding.
        // The same teacher may also use Kabag or Admin routes to review archives.
        self::scope(Models\AcademicTerm::class, static function (Builder $query): void {
            // Older installations may have no active flag. Never fall back to an archive.
            $query->where($query->qualifyColumn('id'), Models\AcademicTerm::withoutGlobalScope('guruSemester')
                ->select('id')->whereNull('archived_at')
                ->orderByDesc('is_active')->orderByDesc('starts_at')->orderByDesc('id')->limit(1));
        });

        foreach ([
            Models\ClassroomTerm::class, Models\ClassEnrollment::class,
            Models\ReportCard::class, Models\StudentAttendance::class,
            Models\DiniyyahPromes::class, Models\DiniyyahKkmScope::class,
            Models\TahfidzHalaqah::class, Models\TahfidzWeek::class,
            Models\TahfidzMonthlyRecap::class, Models\TahfidzSemesterRecap::class,
            Models\TahfidzUasCategory::class, Models\TahfidzUasDay::class,
            Models\TahfidzUasScore::class, Models\TahfidzUasResult::class,
            Models\TasmiExaminerAssignment::class, Models\TasmiRecord::class,
        ] as $model) {
            self::scope($model, static fn (Builder $query) => $query->whereIn(
                $query->qualifyColumn('academic_term_id'), Models\AcademicTerm::query()->select('id')
            ));
        }

        // Each parent is itself scoped, up to the semester above.
        foreach ([
            Models\HomeroomAssignment::class => 'classroomTerm',
            Models\DiniyyahClassSubject::class => 'classroomTerm',
            Models\DiniyyahTeacherAssignment::class => 'classSubject',
            Models\DiniyyahAssessmentSet::class => 'classSubject',
            Models\DiniyyahTeachingSchedule::class => 'teacherAssignment',
            Models\DiniyyahClassJournal::class => 'teacherAssignment',
            Models\Rpp::class => 'classSubject',
            Models\TahfidzWeeklyScore::class => 'week',
        ] as $model => $relation) {
            self::scope($model, static fn (Builder $query) => $query->whereHas($relation));
        }

        // Legacy schedule changes can lack an assignment. Use their creation date.
        self::scope(Models\DiniyyahScheduleChangeLog::class, static function (Builder $query): void {
            $query->whereHas('assignment')->orWhere(function (Builder $legacy): void {
                $legacy->whereNull('diniyyah_teacher_assignment_id');
                $term = Models\AcademicTerm::first();
                if ($term?->starts_at) {
                    $legacy->whereDate('created_at', '>=', $term->starts_at);
                }
                if ($term?->ends_at) {
                    $legacy->whereDate('created_at', '<=', $term->ends_at);
                }
                if (! $term && Models\AcademicTerm::withoutGlobalScope('guruSemester')->exists()) {
                    $legacy->whereRaw('1 = 0');
                }
            });
        });
    }

    private static function scope(string $model, callable $filter): void
    {
        $model::addGlobalScope('guruSemester', static function (Builder $query) use ($filter): void {
            if (request()->routeIs('guru.*')) {
                $filter($query);
            }
        });
    }
}
