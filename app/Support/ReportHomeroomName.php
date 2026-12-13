<?php

namespace App\Support;

use App\Models\ReportCard;
use App\Models\Teacher;

class ReportHomeroomName
{
    public static function format(ReportCard $card, ?string $name, ?int $teacherId = null): ?string
    {
        if (blank($name) || trim($name) === '-' || preg_match('/^\s*(?:usta[dz]+(?:ah)?|ust[dz]?(?:ah|h)?)(?:\.|\s|$)/iu', $name)) {
            return $name;
        }

        if ($teacherId) {
            $gender = Teacher::whereKey($teacherId)->value('gender');
        } else {
            // Older reports only recorded a name. Never substitute the current teacher.
            $teachers = $card->classroomTerm?->homeroomAssignments()->with('teacher')->get()
                ->pluck('teacher')->filter(fn ($teacher) => $teacher && mb_strtolower(trim($teacher->name)) === mb_strtolower(trim($name)))
                ->unique('id');
            $gender = $teachers?->count() === 1 ? $teachers->first()->gender : null;
        }

        return match ($gender) {
            'male' => 'Ustadz '.trim($name),
            'female' => 'Ustadzah '.trim($name),
            default => $name,
        };
    }
}
