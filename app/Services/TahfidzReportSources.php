<?php

namespace App\Services;

use App\Models\ClassroomTerm;
use App\Models\TahfidzReportEntry;
use App\Models\TahfidzSemesterRecap;
use App\Models\TahfidzUasResult;
use Illuminate\Support\Collection;

class TahfidzReportSources
{
    public const STATUS_LABELS = [
        'draft' => 'Disimpan sementara',
        'final' => 'Dikirim ke wali kelas',
        'reviewed' => 'Sudah diperiksa',
        'legacy_validated' => 'Nilai lama sudah diperiksa',
    ];

    public function load(ClassroomTerm $classroom, Collection $studentIds): array
    {
        return $this->loadForTerm($classroom->academic_term_id, $studentIds);
    }

    public function loadForTerm(int $termId, Collection $studentIds): array
    {
        $uas = TahfidzUasResult::where('academic_term_id', $termId)->whereIn('student_id', $studentIds)->orderBy('id')->get();
        $recaps = TahfidzSemesterRecap::where('academic_term_id', $termId)->whereIn('student_id', $studentIds)->orderBy('id')->get();
        // The unique (term, student, version) key guarantees one latest row per student.
        $entries = TahfidzReportEntry::where('academic_term_id', $termId)->whereIn('student_id', $studentIds)
            ->where('version', '=', fn ($query) => $query->from('tahfidz_report_entries as history')
                ->selectRaw('MAX(history.version)')
                ->whereColumn('history.academic_term_id', 'tahfidz_report_entries.academic_term_id')
                ->whereColumn('history.student_id', 'tahfidz_report_entries.student_id'))
            ->orderBy('student_id')->get();
        $payload = [$uas->toArray(), $recaps->toArray()];
        // Preserve historical fingerprints when newer fields are empty.
        if ($entries->isNotEmpty()) {
            $payload[] = $entries->map(function (TahfidzReportEntry $entry): array {
                $values = $entry->toArray();
                foreach (['input_role', 'not_assessed_components'] as $field) {
                    if ($entry->$field === null) {
                        unset($values[$field]);
                    }
                }

                return $values;
            })->all();
        }

        return ['uas' => $uas->groupBy('student_id'), 'recaps' => $recaps->groupBy('student_id'), 'entries' => $entries->keyBy('student_id'),
            'fingerprint' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR))];
    }

    public function resolve(array $sources, int $studentId): array
    {
        $entry = $sources['entries']->get($studentId);
        $uas = $sources['uas']->get($studentId, collect());
        $recaps = $sources['recaps']->get($studentId, collect());
        $result = $uas->count() === 1 ? $uas->first() : null;
        $recap = $recaps->count() === 1 ? $recaps->first() : null;
        $values = $entry ? [
            'tahfidz_juz' => $entry->juz_tested, 'tahfidz_uas' => $entry->uas_score,
            'tahfidz_sabaq' => $entry->reportValue('sabaq_score'), 'tahfidz_sabqi' => $entry->reportValue('sabqi_score'),
            'tahfidz_manzil' => $entry->reportValue('manzil_score'),
        ] : [
            'tahfidz_juz' => $result?->juz_tested, 'tahfidz_uas' => $result?->final_score,
            'tahfidz_sabaq' => $recap?->sabaq_semester_score, 'tahfidz_sabqi' => $recap?->sabqi_score, 'tahfidz_manzil' => $recap?->manzil_average_score,
        ];
        $values = TahfidzReportEntry::normalizeDaily($values);
        $complete = collect($values)->every(fn ($v) => $v !== null && $v !== '');
        $ready = $entry ? $entry->status === 'reviewed' : ($result?->is_complete && in_array($result?->status, ['validated', 'locked', 'published'], true) && in_array($recap?->status, ['validated', 'locked', 'published'], true));

        return ['values' => $values, 'ready' => $complete && $ready, 'status' => $entry?->status ?? ($complete && $ready ? 'legacy_validated' : 'missing'),
            'entry' => $entry, 'uas_id' => $result?->id, 'recap_id' => $recap?->id];
    }

    public function hasSavedScores(array $state): bool
    {
        $values = $state['values'];

        return ($state['entry'] !== null || $state['status'] === 'legacy_validated')
            && (filled($values['tahfidz_uas']) || filled($values['tahfidz_sabaq'])
                || filled($values['tahfidz_sabqi']) || filled($values['tahfidz_manzil']));
    }

    public function entryValues(array $sources, int $studentId): array
    {
        $values = $this->resolve($sources, $studentId)['values'];

        return [
            'juz_tested' => $values['tahfidz_juz'],
            'uas_score' => $values['tahfidz_uas'],
            'sabaq_score' => $values['tahfidz_sabaq'],
            'sabqi_score' => $values['tahfidz_sabqi'],
            'manzil_score' => $values['tahfidz_manzil'],
        ];
    }
}
