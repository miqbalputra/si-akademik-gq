<?php

namespace App\Services;

use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use DomainException;
use Illuminate\Support\Collection;

class DiniyyahCombinedLedger
{
    private const FIELDS = [
        'tahfidz_juz' => ['Juz UAS Tahfidz', 'juz_tested', false],
        'tahfidz_uas' => ['UAS Tahfidz', 'final_score', true],
        'tahfidz_sabaq' => ['Sabaq', 'sabaq_semester_score', true],
        'tahfidz_sabqi' => ['Sabqi', 'sabqi_score', true],
        'tahfidz_manzil' => ['Manzil', 'manzil_average_score', true],
    ];

    /** Copy existing, validated Tahfidz data; never recalculate or edit the source. */
    public function append(DiniyyahLedgerSnapshot $snapshot): void
    {
        if (in_array($snapshot->status, ['locked', 'published'], true)) {
            throw new DomainException('Leger terkunci tidak boleh diubah.');
        }
        $snapshot->load('rows.classEnrollment');
        $sources = $this->sources($snapshot->classroomTerm, $snapshot->rows->pluck('classEnrollment.student_id'));
        $data = $snapshot->snapshot_data;
        $columns = collect($data['columns']);
        $tahfidzColumns = collect(self::FIELDS)->map(fn ($field, $key) => [
            'key' => $key, 'label' => $field[0], 'source_type' => 'tahfidz_snapshot', 'numeric' => $field[2],
        ]);
        $data['columns'] = $columns->reject(fn ($c) => $c['source_type'] === 'student_attendance_recap')
            ->concat($tahfidzColumns)->concat($columns->where('source_type', 'student_attendance_recap'))->values()->all();
        $data['layout_version'] = 'combined-v1';
        $data['tahfidz_fingerprint'] = $sources['fingerprint'];
        $data['diniyyah_fingerprint'] = $this->diniyyahFingerprint($snapshot);
        $data['tahfidz_sources'] = [];
        $ranked = collect();
        $completeRows = 0;
        foreach ($snapshot->rows as $row) {
            $studentId = $row->classEnrollment->student_id;
            $resolved = app(TahfidzReportSources::class)->resolve($sources, $studentId);
            $values = [];
            foreach (self::FIELDS as $key => [$label, $field, $numeric]) {
                $sourceId = $resolved['entry']?->id ?? (in_array($key, ['tahfidz_juz', 'tahfidz_uas']) ? $resolved['uas_id'] : $resolved['recap_id']);
                $value = $resolved['ready'] ? $resolved['values'][$key] : null;
                if ($key === 'tahfidz_juz' && isset($data['juz_corrections'][$row->class_enrollment_id])) {
                    $correction = $data['juz_corrections'][$row->class_enrollment_id];
                    if ((int) $studentId !== (int) $correction['student_id']
                        || (filled($value) && $value !== $correction['original'])) {
                        unset($data['juz_corrections'][$row->class_enrollment_id]);
                    } elseif (filled($value)) {
                        $value = $correction['text'];
                    }
                }
                $values[$key] = $value;
                $row->cells()->create([
                    'column_key' => $key, 'label' => $label, 'source_type' => 'tahfidz_snapshot', 'source_id' => $sourceId,
                    'value_numeric' => $numeric && is_numeric($value) ? $value : null, 'value_text' => $value === null ? null : (string) $value,
                    'sort_order' => 500 + array_search($key, array_keys(self::FIELDS)),
                ]);
            }
            $data['tahfidz_sources'][$studentId] = ['uas_id' => $resolved['uas_id'], 'recap_id' => $resolved['recap_id'], 'report_entry_id' => $resolved['entry']?->id];
            $complete = $row->total_diniyyah_score !== null && collect($values)->every(fn ($v) => $v !== null && $v !== '');
            if (! $complete) {
                $data['issues'][] = ['level' => 'blocking', 'code' => 'tahfidz_incomplete', 'class_enrollment_id' => $row->class_enrollment_id,
                    'message' => $row->student_name.': Tahfidz belum lengkap/final/diperiksa wali kelas atau sumber semester belum tunggal.'];
            } else {
                $completeRows++;
            }
            $scores = collect($values)->except('tahfidz_juz')->filter(fn ($value) => is_numeric($value));
            $total = $complete ? round((float) $row->total_diniyyah_score + $scores->sum(), 2) : null;
            $average = $complete ? round($total / ($data['summary']['score_columns'] + $scores->count()), 2) : null;
            foreach (['combined_total' => $total, 'combined_average' => $average] as $key => $value) {
                $row->cells()->create(['column_key' => $key, 'label' => $key, 'source_type' => 'combined_summary', 'value_numeric' => $value]);
            }
            if ($complete) {
                $ranked->push(['row' => $row, 'total' => $total]);
            }
        }
        $ranked->sortByDesc('total')->values()->each(fn ($item, $index) => $item['row']->cells()->create([
            'column_key' => 'combined_rank', 'label' => 'Peringkat gabungan', 'source_type' => 'combined_summary', 'value_numeric' => $index + 1,
        ]));
        $data['summary']['complete_rows'] = $completeRows;
        $data['summary']['incomplete_rows'] = $snapshot->rows->count() - $completeRows;
        $data['summary']['blocking_issues'] = collect($data['issues'])->where('level', 'blocking')->count();
        $data['summary']['tahfidz_columns'] = 5;
        $snapshot->update(['snapshot_data' => $data]);
    }

    public function ensureCurrent(DiniyyahLedgerSnapshot $snapshot): void
    {
        if (($snapshot->snapshot_data['layout_version'] ?? '') !== 'combined-v1') {
            return;
        }
        if ($this->tahfidzHasChanged($snapshot)) {
            throw new DomainException('Data Tahfidz berubah. Tinjau rekap terbaru sebelum mengunci.');
        }
        if (($snapshot->snapshot_data['diniyyah_fingerprint'] ?? '') !== $this->diniyyahFingerprint($snapshot)) {
            throw new DomainException('Nilai Diniyyah berubah. Tinjau rekap terbaru sebelum mengunci.');
        }
    }

    public function tahfidzHasChanged(DiniyyahLedgerSnapshot $snapshot): bool
    {
        $studentIds = $snapshot->rows()->with('classEnrollment')->get()->pluck('classEnrollment.student_id');

        return ($snapshot->snapshot_data['tahfidz_fingerprint'] ?? '') !== $this->sources($snapshot->classroomTerm, $studentIds)['fingerprint'];
    }

    public function diniyyahHasChanged(DiniyyahLedgerSnapshot $snapshot): bool
    {
        $savedFingerprint = $snapshot->snapshot_data['diniyyah_fingerprint'] ?? null;
        if (! is_string($savedFingerprint) || $savedFingerprint === '') {
            return false;
        }

        return ! hash_equals($savedFingerprint, $this->diniyyahFingerprint($snapshot));
    }

    /** Replace only approved columns and reviewed Tahfidz entries. Keep attendance frozen. */
    public function applyDiniyyahRevisions(DiniyyahLedgerSnapshot $snapshot, Collection $setIds, array $tahfidzIds = []): bool
    {
        $snapshot->load('rows.cells', 'rows.classEnrollment.student');
        $activeIds = $snapshot->classroomTerm->enrollments()->where('status', 'active')->forVisibleStudents()->pluck('id');
        if ($activeIds->diff($snapshot->rows->pluck('class_enrollment_id'))->isNotEmpty()) {
            throw new DomainException('Daftar santri bertambah setelah leger dikunci. Hubungi Admin untuk meninjau daftar kelas.');
        }
        $sets = DiniyyahAssessmentSet::with('results', 'classSubject.subject')->whereKey($setIds->all())->get()->keyBy('id');
        $data = $snapshot->snapshot_data;
        $columns = collect($data['columns'] ?? [])->where('source_type', 'diniyyah_assessment_set')->keyBy('assessment_set_id');
        if ($sets->count() !== $setIds->count() || $setIds->diff($columns->keys())->isNotEmpty()) {
            throw new DomainException('Set penilaian revisi tidak cocok dengan leger yang dikunci.');
        }

        $usesNewPolicy = ($data['assessment_policy'] ?? null) === 'tafsir-uas-v1';
        $values = $sets->map(fn ($set) => $usesNewPolicy && $set->usesTafsirUas()
            ? $set->results->keyBy('class_enrollment_id')->map(fn ($result) => $set->savedTafsirUas($result))
            : $set->results->where('is_complete', true)->whereNotNull('final_score')->pluck('final_score', 'class_enrollment_id'));
        $ranking = collect();
        $combined = ($data['layout_version'] ?? '') === 'combined-v1';
        $numericTahfidz = collect(self::FIELDS)->filter(fn ($field) => $field[2])->keys();
        $revisedColumns = $columns->only($setIds->all());
        $changed = false;
        if ($tahfidzIds) {
            $students = $snapshot->rows->whereIn('class_enrollment_id', $activeIds)->pluck('classEnrollment.student_id');
            if (! $combined || collect($tahfidzIds)->diff($students)->isNotEmpty()) {
                throw new DomainException('Daftar santri revisi Tahfidz tidak sesuai dengan leger.');
            }
            $sources = $this->sources($snapshot->classroomTerm, $students);
            $data['tahfidz_fingerprint'] = $sources['fingerprint'];
        }
        foreach ($snapshot->rows->sortBy('row_number') as $row) {
            $cells = $row->cells->keyBy('column_key');
            $studentId = (int) $row->classEnrollment->student_id;
            if (in_array($studentId, $tahfidzIds, true)) {
                $state = app(TahfidzReportSources::class)->resolve($sources, $studentId);
                if (! $state['ready'] || $state['status'] !== 'reviewed') {
                    throw new DomainException("Revisi Tahfidz {$row->student_name} harus dikirim guru dan diperiksa wali kelas sebelum dikunci ulang.");
                }
                $data['tahfidz_sources'][$studentId] = [
                    'report_entry_id' => $state['entry']->id, 'uas_id' => $state['uas_id'], 'recap_id' => $state['recap_id'],
                ];
                foreach (self::FIELDS as $key => [, , $numeric]) {
                    $cell = $cells->get($key);
                    if (! $cell || $cell->source_type !== 'tahfidz_snapshot') {
                        throw new DomainException('Kolom Tahfidz tidak lengkap. Perubahan dibatalkan.');
                    }
                    $value = $state['values'][$key];
                    if (! $numeric && isset($data['juz_corrections'][$row->class_enrollment_id])) {
                        $correction = $data['juz_corrections'][$row->class_enrollment_id];
                        if ($correction['original'] === $value && (int) $correction['student_id'] === (int) $studentId) {
                            $value = $correction['text'];
                        } else {
                            unset($data['juz_corrections'][$row->class_enrollment_id]);
                        }
                    }
                    $previous = $numeric ? $cell->scoreValue() : $cell->value_text;
                    $changed = $changed || $previous != $value;
                    $cell->update(['source_id' => $state['entry']->id, 'value_text' => (string) $value,
                        'value_numeric' => $numeric && is_numeric($value) ? $value : null]);
                }
            }
            if ($activeIds->contains($row->class_enrollment_id)) {
                foreach ($revisedColumns as $setId => $column) {
                    $score = $values->get($setId)->get($row->class_enrollment_id);
                    $cell = $cells->get($column['key']);
                    if ($score === null || ! $cell) {
                        throw new DomainException("Nilai {$column['label']} milik {$row->student_name} belum lengkap.");
                    }
                    if ($cell->value_numeric === null || (float) $score !== (float) $cell->value_numeric) {
                        $changed = true;
                        $cell->update(['value_numeric' => $score, 'value_text' => (string) (float) $score]);
                    }
                }
            }
            $scores = $row->cells->where('source_type', 'diniyyah_assessment_set')->pluck('value_numeric');
            if ($scores->count() !== $columns->count() || $scores->containsStrict(null)) {
                throw new DomainException('Baris nilai leger tidak lengkap. Perubahan dibatalkan.');
            }
            $total = (float) $row->total_diniyyah_score;
            if ($setIds->isNotEmpty()) {
                $total = round($scores->sum(), 2);
                $row->update(['total_diniyyah_score' => $total, 'average_diniyyah_score' => round($total / $scores->count(), 2)]);
            }
            $combinedTotal = null;
            if ($combined) {
                if (! $cells->has(['combined_total', 'combined_average'])) {
                    throw new DomainException('Ringkasan gabungan pada leger tidak lengkap. Perubahan dibatalkan.');
                }
                $tahfidz = $numericTahfidz->map(fn ($key) => $cells->get($key)?->scoreValue());
                $tahfidzScores = $tahfidz->filter(fn ($value) => is_numeric($value));
                if (filled($cells->get('tahfidz_juz')?->value_text) && ! $tahfidz->containsStrict(null)) {
                    $combinedTotal = round($total + $tahfidzScores->sum(), 2);
                }
                $average = $combinedTotal === null ? null : round($combinedTotal / ($scores->count() + $tahfidzScores->count()), 2);
                $cells->get('combined_total')->update(['value_numeric' => $combinedTotal]);
                $cells->get('combined_average')->update(['value_numeric' => $average]);
            }
            $ranking->push(['row' => $row, 'total' => $total, 'combined' => $combinedTotal]);
        }
        if ($setIds->isNotEmpty()) {
            $ranking->sortByDesc('total')->values()
                ->each(fn ($item, $index) => $item['row']->update(['rank_in_class' => $index + 1]));
        }
        $ranking->whereNotNull('combined')->sortByDesc('combined')->values()
            ->each(fn ($item, $index) => $item['row']->cells()->updateOrCreate(['column_key' => 'combined_rank'],
                ['label' => 'Peringkat gabungan', 'source_type' => 'combined_summary', 'value_numeric' => $index + 1]));

        foreach ($data['columns'] as &$column) {
            if (isset($column['assessment_set_id']) && $sets->has($column['assessment_set_id'])) {
                $material = $sets->get($column['assessment_set_id'])->tested_material;
                $changed = $changed || ($column['tested_material'] ?? null) !== $material;
                $column['tested_material'] = $material;
            }
        }
        unset($column);
        if ($setIds->isNotEmpty()) {
            $data['diniyyah_fingerprint'] = $this->diniyyahFingerprint($snapshot);
            if (isset($data['diniyyah_sealed_scores'])) {
                $data['diniyyah_sealed_scores'] = $this->diniyyahFingerprint($snapshot, gradesOnly: true);
            }
        }
        $snapshot->update(['snapshot_data' => $data]);
        $snapshot->unsetRelation('rows');

        return $changed;
    }

    public function diniyyahFingerprint(DiniyyahLedgerSnapshot $snapshot, bool $gradesOnly = false): string
    {
        $applyAssessmentPolicy = ($snapshot->snapshot_data['assessment_policy'] ?? null) === 'tafsir-uas-v1';
        $sets = DiniyyahAssessmentSet::where('appears_on_ledger', true)
            ->whereHas('classSubject', fn ($q) => $q->where('classroom_term_id', $snapshot->classroom_term_id)
                ->where('is_active', true)->where('appears_on_ledger', true)->when($applyAssessmentPolicy, fn ($q) => $q->assessed()))
            ->with(['components', 'scores', 'results', 'classSubject.subject', 'classSubject.classroomTerm.classroom'])->orderBy('id')->get();

        if ($gradesOnly) {
            return hash('sha256', json_encode($sets->map(fn ($set) => [
                $set->id, $set->title, $set->tested_material, $set->assessment_method, $set->daily_weight, $set->exam_weight, $set->sort_order,
                $set->results->sortBy('class_enrollment_id')->map(fn ($result) => [$result->class_enrollment_id, $result->final_score, $result->is_complete,
                    ...($applyAssessmentPolicy && $set->usesTafsirUas() ? [$result->exam_raw_score] : [])])->values(),
            ])->all(), JSON_THROW_ON_ERROR));
        }

        return hash('sha256', json_encode($sets->map(fn ($set) => [
            $set->id, $set->title, $set->tested_material, $set->assessment_method, $set->status, $set->kkm ?? $set->classSubject->kkm, $set->kkm_revision_id, $set->daily_weight, $set->exam_weight, $set->sort_order,
            $set->components->sortBy('id')->map(fn ($c) => [$c->id, $c->code, $c->component_group, $c->is_required])->values(),
            $set->scores->sortBy('id')->map(fn ($s) => [$s->id, $s->class_enrollment_id, $s->diniyyah_score_component_id, $s->score])->values(),
            $set->results->sortBy('id')->map(fn ($r) => [$r->id, $r->class_enrollment_id, $r->final_score, $r->is_complete, $r->kkm_revision_id,
                ...($applyAssessmentPolicy && $set->usesTafsirUas() ? [$r->exam_raw_score] : [])])->values(),
        ])->all(), JSON_THROW_ON_ERROR));
    }

    private function sources(ClassroomTerm $classroom, Collection $studentIds): array
    {
        return app(TahfidzReportSources::class)->load($classroom, $studentIds);
    }
}
