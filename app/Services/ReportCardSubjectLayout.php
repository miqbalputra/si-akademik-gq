<?php

namespace App\Services;

use App\Models\ClassroomTerm;
use App\Models\DiniyyahSubject;
use Illuminate\Support\Facades\DB;

class ReportCardSubjectLayout
{
    public function settings(ClassroomTerm $classroom): array
    {
        $subjects = DB::table('report_card_subject_settings')->where('classroom_term_id', $classroom->id)->value('subjects');

        return $subjects === null ? [] : json_decode($subjects, true, flags: JSON_THROW_ON_ERROR);
    }

    public function save(ClassroomTerm $classroom, array $subjects): void
    {
        DB::table('report_card_subject_settings')->upsert([
            'classroom_term_id' => $classroom->id,
            'subjects' => json_encode($subjects, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ], ['classroom_term_id'], ['subjects', 'updated_at']);
    }

    public function options(ClassroomTerm $classroom): array
    {
        $settings = $this->settings($classroom);
        $level = $classroom->classroom?->mustawaLevel();

        return $classroom->diniyyahClassSubjects()->where('is_active', true)->where('appears_on_ledger', true)
            ->with('subject', 'assessmentSets')->get()
            ->filter(fn ($assignment) => $assignment->subject !== null)
            ->sortBy(fn ($assignment) => [
                $assignment->assessmentSets->where('appears_on_ledger', true)->min('sort_order') ?? $assignment->sort_order,
                $assignment->id,
            ])->values()
            ->map(function ($assignment, int $index) use ($settings, $level): array {
                $subject = $assignment->subject;
                $isTafsir = DiniyyahSubject::isTafsir($subject->code, $subject->name);
                $available = ! ($isTafsir && $level > 1);
                $sets = $assignment->assessmentSets->where('appears_on_ledger', true);
                $defaultVisible = ($isTafsir && $level === 1)
                    || ($assignment->appears_on_report && ($sets->isEmpty() || $sets->contains('appears_on_report', true)));
                $setting = $settings[$subject->id] ?? [];

                return [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'available' => $available,
                    'visible' => $available && ($setting['visible'] ?? $defaultVisible),
                    'sort_order' => $setting['sort_order'] ?? $index + 1,
                    'arabic_name' => $setting['arabic_name'] ?? null,
                    'default_arabic_name' => $subject->arabic_name,
                ];
            })->sortBy('sort_order')->values()->all();
    }

    public function apply(array $data, ClassroomTerm $classroom): array
    {
        if (! array_key_exists('subject_catalog', $data)) {
            return $data;
        }

        $settings = $this->settings($classroom);
        $data['subject_layout_configured'] = $settings !== [];
        $level = $classroom->classroom?->mustawaLevel();
        $sections = ['subjects' => [], 'practice' => []];
        foreach ($data['subject_catalog'] as $index => $entry) {
            $isTafsir = DiniyyahSubject::isTafsir($entry['subject_code'], $entry['name']);
            $setting = $settings[$entry['subject_id']] ?? [];
            $defaultVisible = $entry['visible_by_default'] || ($isTafsir && $level === 1);
            if (($isTafsir && $level > 1) || ! ($setting['visible'] ?? $defaultVisible)) {
                continue;
            }

            $section = $entry['section'];
            $sortOrder = $setting['sort_order'] ?? $index + 1;
            if (isset($setting['arabic_name'])) {
                $entry['arabic_name'] = $setting['arabic_name'];
            }
            if ($section === 'practice' && filled($entry['arabic_name'])) {
                $entry['show_practice_arabic'] = true;
            }
            unset($entry['subject_id'], $entry['subject_code'], $entry['visible_by_default'], $entry['section']);
            $sections[$section][] = ['position' => [$sortOrder, $index], 'entry' => $entry];
        }

        foreach ($sections as $section => $entries) {
            $data[$section] = collect($entries)->sortBy('position')->pluck('entry')->all();
        }
        $scores = collect($data['subjects'])->pluck('score_raw')->filter(fn ($score) => $score !== null);
        $data['subject_average'] = $scores->isEmpty() ? null : round($scores->avg(), 2);

        return $data;
    }
}
