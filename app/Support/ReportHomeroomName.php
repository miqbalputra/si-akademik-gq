<?php

namespace App\Support;

use App\Models\ReportCard;
use App\Models\Teacher;

class ReportHomeroomName
{
    private const SALUTATION = '/^\s*(?:usta[dz]+(?:ah)?|ust[dz]?(?:ah|h)?)(?:\.\s*|\s+|$)/iu';

    public static function teacher(ReportCard $card, ?string $name, ?int $teacherId = null): ?Teacher
    {
        if ($teacherId) {
            return Teacher::find($teacherId);
        }

        // Legacy snapshots lack an ID. Only match the same class and period.
        $key = self::identity($name);
        if ($key === '' || $key === '-') {
            return null;
        }

        $teachers = $card->classroomTerm?->homeroomAssignments()->with('teacher')->get()
            ->filter(fn ($assignment) => ! $card->created_at || (
                (! $assignment->starts_at || $assignment->starts_at->lte($card->created_at))
                && (! $assignment->ends_at || $assignment->ends_at->endOfDay()->gte($card->created_at))
                && (! $assignment->created_at || $assignment->created_at->lte($card->created_at))
            ))
            ->pluck('teacher')->filter(fn ($teacher) => $teacher && self::identity($teacher->name) === $key)
            ->unique('id');

        return $teachers?->count() === 1 ? $teachers->first() : null;
    }

    private static function identity(?string $name): string
    {
        $name = preg_replace(self::SALUTATION, '', (string) $name);
        $name = preg_replace('/^(?:(?:prof|drs?|dra|ir|hj|h)\.\s+)+/iu', '', $name);
        $name = explode(',', $name, 2)[0];
        $name = preg_replace('/(?:\s+(?:s|m|a|d|ph|ll|b)\.[a-z.]+)+$/iu', '', $name);

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }

    public static function format(ReportCard $card, ?string $name, ?int $teacherId = null): ?string
    {
        $teacher = self::teacher($card, $name, $teacherId);
        if (! $teacher || blank($teacher->name)) {
            return $name;
        }

        $current = trim($teacher->name);
        if (preg_match(self::SALUTATION, $current)) {
            return $current;
        }

        return match ($teacher->gender) {
            'male' => 'Ustadz '.$current,
            'female' => 'Ustadzah '.$current,
            default => (preg_match(self::SALUTATION, (string) $name, $match) ? trim($match[0]).' ' : '').$current,
        };
    }
}
