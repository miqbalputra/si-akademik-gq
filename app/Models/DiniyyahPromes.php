<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class DiniyyahPromes extends Model
{
    protected $table = 'diniyyah_promes';

    protected $guarded = [];

    protected $casts = ['teacher_id' => 'integer', 'mustawa' => 'integer', 'calendar' => 'array', 'weeks' => 'array', 'jp' => 'integer', 'version' => 'integer'];

    public const STATUS = ['draft' => 'Draf', 'submitted' => 'Menunggu ACC', 'returned' => 'Perlu revisi', 'approved' => 'Disetujui'];

    public static function calendar(int $level, AcademicTerm $term): array
    {
        $weeks = [];
        // The supplied calendars are specific to semester genap 2026/27.
        // Freeze subsequent semesters at assignment time so date edits cannot move journal slots.
        if ($term->starts_at->toDateString() >= '2027-07-01') {
            $start = $term->starts_at->copy();
            $end = $term->ends_at ?? $start->copy()->addMonthsNoOverflow(6)->subDay();
            while ($start <= $end) {
                $weeks[] = ['label' => 'P'.(count($weeks) + 1).' · '.$start->format('d/m/Y'), 'event' => null];
                $start->addWeek();
            }

            return $weeks;
        }
        foreach (['Januari' => [2, 3, 4, 5], 'Februari' => [1, '2–4'], 'Maret' => ['1–4'], 'April' => range(1, 4), 'Mei' => range(1, 5), 'Juni' => [1, 2]] as $month => $numbers) {
            if ($level === 6 && $month === 'Juni') {
                break;
            }
            foreach ($numbers as $n) {
                $weeks[] = "$month · P$n";
            }
        }
        $events = [5 => 'KBM Ramadhan', 6 => 'Libur Idul Fitri', 14 => 'Libur Idul Adha'] + ($level === 6 ? [12 => 'Murajaah Diniyyah', 13 => 'UAS Diniyyah', 15 => 'Pembahasan soal'] : [16 => 'Murajaah Diniyyah', 17 => 'UAS Diniyyah']);
        foreach ($weeks as $i => $label) {
            $weeks[$i] = ['label' => $label, 'event' => $events[$i] ?? null];
        }

        return $weeks;
    }

    public static function scopeKey(DiniyyahClassSubject $cs): ?array
    {
        $ct = $cs->classroomTerm;
        $term = $ct?->academicTerm;
        $level = $ct?->classroom?->mustawaLevel();
        if (! $level || ! $term?->starts_at || $term->starts_at->toDateString() < '2027-01-01') {
            return null;
        }

        return ['academic_term_id' => $term->id, 'mustawa' => $level, 'subject_id' => $cs->subject_id];
    }

    public function slots(bool $includeEvents = false): array
    {
        $slots = [];
        foreach ($this->calendar as $i => $week) {
            if ($week['event']) {
                if ($includeEvents && ! str_starts_with($week['event'], 'Libur')) {
                    $slots[$this->id.'-'.$i] = $week['label'].' · '.$week['event'];
                }

                continue;
            }
            $row = $this->weeks[$i] ?? [];
            $slots[$this->id.'-'.$i] = $week['label'].' · '.($row['chapter'] ?? '').' — '.($row['material'] ?? '');
        }

        return $slots;
    }

    // null = periode lama, [] = wajib tetapi belum disetujui.
    public static function options(DiniyyahTeacherAssignment|int|null $assignmentId, ?int $exclude = null): ?array
    {
        if (! $assignmentId) {
            return null;
        }
        $assignment = $assignmentId instanceof DiniyyahTeacherAssignment ? $assignmentId : DiniyyahTeacherAssignment::findOrFail($assignmentId);
        $cs = $assignment->classSubject;
        if (! $cs || ! ($key = self::scopeKey($cs))) {
            return null;
        }
        $plan = self::where($key)->where('status', 'approved')->first();
        if (! $plan) {
            return [];
        }
        $counts = DiniyyahClassJournal::whereHas('teacherAssignment', fn ($q) => $q->where('diniyyah_class_subject_id', $cs->id))
            ->when($exclude, fn ($q) => $q->whereKeyNot($exclude))->whereNotNull('promes_slot')->get(['promes_slot'])->countBy('promes_slot');
        $labels = [];
        foreach ($plan->slots(true) as $slot => $label) {
            $labels[$slot] = $cs->subject->name.' · '.$label.' ('.($counts[$slot] ?? 0).'x terlaksana)';
        }

        return $labels;
    }

    public static function checkSlot(int $assignmentId, mixed $value): void
    {
        $options = self::options($assignmentId);
        if ($options === null && $value === null) {
            return;
        }
        if (! is_string($value) || ! isset($options[$value])) {
            throw ValidationException::withMessages(['promes_slot' => 'Pilih pekan dari Promes yang sudah disetujui untuk setiap kelas.']);
        }
    }
}
