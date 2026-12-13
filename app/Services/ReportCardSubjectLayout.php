<?php

namespace App\Services;

use App\Models\ClassroomTerm;
use App\Models\DiniyyahSubject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportCardSubjectLayout
{
    public function arabicNames(array $ids): array
    {
        if (!$ids || !Schema::hasTable('report_card_subject_names')) {
            return [];
        }

        return DB::table('report_card_subject_names')->whereIn('subject_id', $ids)->pluck('arabic_name', 'subject_id')->all();
    }

    public function namesVersion(array $options): string
    {
        ksort($options);

        return hash('sha256', json_encode(array_map(fn ($item) => $item['arabic_name'], $options), JSON_THROW_ON_ERROR));
    }

    public function termOrder(int $termId): array
    {
        if (! Schema::hasTable('report_card_subject_orders')) {
            return [];
        }

        $positions = DB::table('report_card_subject_orders')->where('academic_term_id', $termId)->value('positions');

        return $positions === null ? [] : json_decode($positions, true, flags: JSON_THROW_ON_ERROR);
    }

    public function termOptions(int $termId, array $order): array
    {
        $subjects = DiniyyahSubject::whereHas('classSubjects', fn ($query) => $query
            ->where('is_active', true)->where('appears_on_ledger', true)
            ->whereHas('classroomTerm', fn ($query) => $query->where('academic_term_id', $termId)))
            ->orderBy('sort_order')->orderBy('id')->get();
        $names = $this->arabicNames($subjects->modelKeys());
        $next = $order ? max($order) + 1 : 1;
        $options = [];
        foreach ($subjects as $subject) {
            $options[$subject->id] = [
                'name' => $subject->name,
                'arabic_name' => $names[$subject->id] ?? null,
                'default_arabic_name' => $subject->arabic_name,
                'position' => $order[$subject->id] ?? $next++,
            ];
        }

        return collect($options)->sortBy('position')->all();
    }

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
        $order = $this->termOrder($classroom->academic_term_id);
        $level = $classroom->classroom?->mustawaLevel();

        $assignments = $classroom->diniyyahClassSubjects()->where('is_active', true)->where('appears_on_ledger', true)
            ->with('subject', 'assessmentSets')->get()
            ->filter(fn ($assignment) => $assignment->subject !== null);
        $names = $this->arabicNames($assignments->pluck('subject_id')->all());

        return $assignments
            ->sortBy(fn ($assignment) => [
                $assignment->assessmentSets->where('appears_on_ledger', true)->min('sort_order') ?? $assignment->sort_order,
                $assignment->id,
            ])->values()
            ->map(function ($assignment, int $index) use ($settings, $level, $order, $names): array {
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
                    'sort_order' => $order ? ($order[$subject->id] ?? PHP_INT_MAX) : ($setting['sort_order'] ?? $index + 1),
                    'arabic_name' => $names[$subject->id] ?? $setting['arabic_name'] ?? $subject->arabic_name,
                    'default_arabic_name' => $subject->arabic_name,
                ];
            })->sortBy(fn ($item) => [$item['sort_order'], $order ? $item['id'] : 0])->values()->all();
    }

    public function apply(array $data, ClassroomTerm $classroom): array
    {
        if (! array_key_exists('subject_catalog', $data)) {
            return $data;
        }

        $settings = $this->settings($classroom);
        $order = $this->termOrder($classroom->academic_term_id);
        $names = $this->arabicNames(array_filter(array_column($data['subject_catalog'], 'subject_id')));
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
            // Filter first, then sort only subjects actually present in this report.
            $position = $order
                ? [$order[$entry['subject_id']] ?? PHP_INT_MAX, $entry['subject_id'] ?? PHP_INT_MAX, $index]
                : [$setting['sort_order'] ?? $index + 1, $index];
            $entry['arabic_name'] = $names[$entry['subject_id']] ?? $setting['arabic_name'] ?? $entry['arabic_name'] ?? null;
            if ($section === 'practice' && filled($entry['arabic_name'])) {
                $entry['show_practice_arabic'] = true;
            }
            unset($entry['subject_id'], $entry['subject_code'], $entry['visible_by_default'], $entry['section']);
            $sections[$section][] = ['position' => $position, 'entry' => $entry];
        }

        foreach ($sections as $section => $entries) {
            $data[$section] = collect($entries)->sortBy('position')->pluck('entry')->all();
        }
        $scores = collect($data['subjects'])->pluck('score_raw')->filter(fn ($score) => $score !== null);
        $data['subject_average'] = $scores->isEmpty() ? null : round($scores->avg(), 2);

        return $data;
    }
}
