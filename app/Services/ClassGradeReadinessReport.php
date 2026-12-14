<?php

namespace App\Services;

use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\TahfidzHalaqahMember;
use App\Models\TahfidzReportClaim;
use Illuminate\Support\Collection;

class ClassGradeReadinessReport
{
    public const TAHFIDZ_FIELDS = [
        'tahfidz_juz' => 'Juz yang diuji',
        'tahfidz_uas' => 'Nilai UAS Tahfidz',
        'tahfidz_sabaq' => 'Nilai Sabaq',
        'tahfidz_sabqi' => 'Nilai Sabqi',
        'tahfidz_manzil' => 'Nilai Manzil',
    ];

    public function __construct(
        private readonly DiniyyahInputProgressService $progress,
        private readonly DiniyyahScoreCalculator $scores,
        private readonly DiniyyahKkmResolver $kkm,
        private readonly TahfidzReportSources $tahfidz,
        private readonly DiniyyahLedgerWorkflow $ledgers,
        private readonly ReportCardPrintService $print,
        private readonly GradeInputAccess $inputAccess,
    ) {}

    public function build(ClassroomTerm $classroom): array
    {
        $classroom->loadMissing('academicTerm.academicYear', 'classroom');
        $progress = $this->progress->forClassroom($classroom);
        $names = $progress['enrollments']->countBy('student.name');
        $students = $progress['enrollments']->mapWithKeys(function ($enrollment) use ($names): array {
            $student = $enrollment->student;
            $label = $names[$student->name] > 1
                ? $student->name.' (NIS '.($student->nis ?: 'belum ada').')'
                : $student->name;

            return [$enrollment->id => $label];
        });
        $snapshot = $classroom->diniyyahLedgerSnapshots()->with('rows.cells')->first();
        $locked = $snapshot && in_array($snapshot->status, ['locked', 'published'], true);
        $subjectLabels = $this->subjectLabels($progress['columns']);
        $subjects = array_values($subjectLabels);
        $revisions = $snapshot?->revisions()->whereNull('closed_at')->pluck('assessment_set_id') ?? collect();
        $homerooms = $classroom->homeroomAssignments()->withWhereHas('teacher', fn ($teacher) => $teacher->where('status', 'active'))
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhereDate('starts_at', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', today()))
            ->get()->pluck('teacher')->unique('id')->values();
        $issues = [];
        $add = function (string $group, string $item, string $action, ?int $enrollmentId = null, ?string $owner = null) use (&$issues, $students): void {
            $key = implode("\n", [$group, $item, $action, $owner]);
            $issues[$key] ??= ['group' => $group, 'item' => $item, 'action' => $action, 'owner' => $owner, 'students' => []];
            if ($enrollmentId !== null && $students->has($enrollmentId)) {
                $issues[$key]['students'][$enrollmentId] = $students[$enrollmentId];
            }
        };

        if ($students->isEmpty()) {
            $add('Data kelas', 'Daftar santri', 'Periksa penempatan santri aktif untuk periode ini.');
        }
        if ($homerooms->count() !== 1) {
            $add('Data kelas', 'Wali kelas', $homerooms->isEmpty()
                ? 'Tetapkan wali kelas aktif untuk periode ini.'
                : 'Periksa penugasan dan tetapkan satu wali kelas aktif.');
        }
        if (! $locked || $revisions->isNotEmpty()) {
            $columns = $locked
                ? $progress['columns']->filter(fn ($column) => $revisions->contains($column['set']?->id))
                : $progress['columns'];
            $this->diniyyah($columns, $subjectLabels, $students, $add);
        }
        if (! $locked || $revisions->containsStrict(null)) {
            $this->tahfidz($classroom, $progress['enrollments'], $add);
            if (! $classroom->academicTerm->report_issue_date) {
                $add('Rapor', 'Tanggal rapor', 'Isi tanggal terbit rapor pada pengaturan semester.', owner: 'Admin');
            }
        }
        if (collect($issues)->whereIn('group', ['Diniyyah', 'Tahfidz'])->isNotEmpty() && ! $this->inputAccess->isOpen()) {
            $add('Data kelas', 'Akses input nilai ditutup', 'Koordinasikan pembukaan akses dengan Admin jika ada nilai yang perlu diisi atau diubah.', owner: 'Admin');
        }
        if ($revisions->isNotEmpty()) {
            $add('Leger', 'Revisi nilai terbuka', 'Periksa revisi dan kunci ulang leger Diniyyah.', owner: 'Wali kelas');
        }

        $readiness = $snapshot ? $this->ledgers->readiness($snapshot) : null;
        if ($locked) {
            $this->frozenGrades($snapshot, $students, $subjectLabels, $subjects, $add);
            if ($readiness['percentage'] < 100) {
                $add('Leger', 'Leger terkunci', 'Tinjau baris nilai atau peringkat yang masih kosong pada leger terkunci.', owner: 'Admin');
            }
            $this->reportCards($snapshot, $students, $add);
        } else {
            $this->ledgerSteps($snapshot, $readiness, $issues, $add);
        }

        $byTopic = collect($issues)->values()->groupBy('group');
        $studentIssues = collect($issues)->flatMap(fn ($issue) => collect($issue['students'])
            ->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'group' => $issue['group'], 'item' => $issue['item'], 'action' => $issue['action']]));
        $byStudent = $studentIssues->groupBy('id')->map(fn ($entries, $id) => [
            'name' => $students[$id],
            'items' => $entries->groupBy(fn ($entry) => $entry['group'].' / '.$entry['item'])
                ->map(fn ($actions) => $actions->pluck('action')->unique()->implode(' ')),
        ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $classroomName = $classroom->name;
        $term = $classroom->academicTerm;
        $homeroomNames = $homerooms->pluck('name')->join(', ') ?: 'Belum ditetapkan';
        $generatedAt = now('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i').' WIB';
        $ranking = match (true) {
            $locked && $readiness['percentage'] === 100 && $revisions->isEmpty() && $students->keys()->diff($snapshot->rows->pluck('class_enrollment_id'))->isEmpty() => 'Peringkat pada leger terkunci',
            $snapshot === null => 'Leger belum dibuat',
            default => 'Peringkat perlu ditinjau',
        };

        $report = compact('classroomName', 'term', 'homeroomNames', 'generatedAt', 'ranking', 'byTopic', 'byStudent', 'students', 'subjects', 'locked')
            + ['studentCount' => $students->count(), 'issueCount' => count($issues)];
        $report['readyToPrint'] = $locked && $students->isNotEmpty() && $byTopic->isEmpty();
        $message = $this->message($report);
        $recipients = $homerooms->map(fn ($teacher) => [
            'name' => $teacher->name,
            'phone' => $this->whatsappNumber($teacher->whatsapp) ?: $this->whatsappNumber($teacher->phone),
        ])->filter(fn ($teacher) => $teacher['phone'] !== null)->values();

        return $report + compact('message', 'recipients');
    }

    private function subjectLabels(Collection $columns): array
    {
        $counts = $columns->countBy('name');

        return $columns->mapWithKeys(function ($column, $index) use ($counts): array {
            $item = $column['name'];
            $set = $column['set'];
            if ($set && $counts[$item] > 1 && trim($set->title) !== $item) {
                $item .= ' / '.$set->title;
            }

            return [$set?->id ?? 'missing-'.$index => $item];
        })->all();
    }

    private function diniyyah(Collection $columns, array $subjectLabels, Collection $students, callable $add): void
    {
        if ($columns->isEmpty()) {
            $add('Diniyyah', 'Mapel kelas', 'Periksa mapel aktif yang ditampilkan pada leger.');
        }
        $rawSets = DiniyyahAssessmentSet::whereKey($columns->pluck('set.id')->filter()->all())->with([
            'components' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
            'scores' => fn ($query) => $query->whereIn('class_enrollment_id', $students->keys()->all()),
        ])->get()->keyBy('id');
        foreach ($columns as $column) {
            $set = $column['set'];
            $item = $set ? ($subjectLabels[$set->id] ?? $column['name']) : $column['name'];
            $owner = $column['teachers'];
            if (! $set) {
                $add('Diniyyah', $item, 'Buat set penilaian untuk mapel ini.', owner: $owner);
                foreach ($students->keys() as $id) {
                    $add('Diniyyah', $item, 'Isi nilai setelah set penilaian dibuat.', $id, $owner);
                }

                continue;
            }
            if ($set->missingExamName()) {
                $add('Diniyyah', $item, 'Isi nama ujian Praktik Ibadah.', owner: $owner);
            }
            if ($this->kkm->required($set->classSubject)) {
                $official = $this->kkm->scopeFor($set->classSubject)?->activeRevision;
                $schoolKkm = $set->classSubject->subject?->schoolKkm();
                if ($schoolKkm !== null && ! $official?->is_school_fixed) {
                    $add('Diniyyah', $item, 'Periksa penetapan KKM sekolah untuk mapel ini.', owner: 'Admin');
                } elseif (! $official) {
                    $add('Diniyyah', $item, 'Ajukan atau setujui KKM resmi untuk mapel ini.', owner: $owner);
                }
            }
            $raw = $rawSets->get($set->id);
            if (! $raw) {
                continue;
            }
            $raw->setRelation('classSubject', $set->classSubject);
            $scoresByStudent = $raw->scores->groupBy('class_enrollment_id');
            foreach ($students->keys()->diff($column['scores']->keys()) as $id) {
                foreach ($this->scores->missingInputs($raw, $scoresByStudent->get($id, collect())->keyBy('diniyyah_score_component_id')) as $action) {
                    $add('Diniyyah', $item, $action, $id, $owner);
                }
            }
        }
    }

    private function frozenGrades(DiniyyahLedgerSnapshot $snapshot, Collection $students, array $subjectLabels, array &$subjects, callable $add): void
    {
        $columns = collect($snapshot->snapshot_data['columns'] ?? [])->where('source_type', 'diniyyah_assessment_set')
            ->mapWithKeys(fn ($column) => [$column['key'] => $subjectLabels[$column['assessment_set_id'] ?? 0]
                ?? $column['subject_name'] ?? $column['label']]);
        $subjects = $columns->values()->all();
        if ($columns->isEmpty()) {
            $add('Diniyyah', 'Mapel kelas', 'Periksa mapel pada leger terkunci.', owner: 'Admin');
        }
        $rows = $snapshot->rows->keyBy('class_enrollment_id');
        foreach ($students->keys() as $id) {
            $cells = $rows->get($id)?->cells->keyBy('column_key') ?? collect();
            foreach ($columns as $key => $label) {
                if ($cells->get($key)?->value_numeric === null) {
                    $add('Diniyyah', $label, 'Periksa nilai pada leger terkunci.', $id, 'Admin');
                }
            }
            foreach (self::TAHFIDZ_FIELDS as $key => $label) {
                $cell = $cells->get($key);
                $value = $key === 'tahfidz_juz' ? $cell?->value_text : $cell?->scoreValue();
                if (! filled($value)) {
                    $add('Tahfidz', $label, 'Periksa data Tahfidz pada leger terkunci.', $id, 'Admin');
                }
            }
        }
    }

    private function tahfidz(ClassroomTerm $classroom, Collection $enrollments, callable $add): void
    {
        $ids = $enrollments->pluck('student_id');
        $sources = $this->tahfidz->load($classroom, $ids);
        $selection = $classroom->academicTerm->usesTeacherTahfidzSelection();
        $teachers = $selection
            ? TahfidzReportClaim::activeInTerm($classroom->academic_term_id)->whereIn('student_id', $ids)->with('teacher')->get()
                ->groupBy('student_id')->map(fn ($claims) => $claims->pluck('teacher')->filter(fn ($teacher) => $teacher?->status === 'active'))
            : TahfidzHalaqahMember::activeInTerm($classroom->academic_term_id)->whereIn('student_id', $ids)->with('halaqah.teacher')->get()
                ->groupBy('student_id')->map(fn ($members) => $members->pluck('halaqah.teacher')->filter(fn ($teacher) => $teacher?->status === 'active'));
        foreach ($enrollments as $enrollment) {
            $studentId = $enrollment->student_id;
            $state = $this->tahfidz->resolve($sources, $studentId);
            if ($state['ready']) {
                continue;
            }
            $instructors = $teachers->get($studentId, collect());
            $owner = $instructors->pluck('name')->unique()->join(', ') ?: 'Guru Tahfidz';
            $duplicateUas = ! $state['entry'] && $sources['uas']->get($studentId, collect())->count() > 1;
            $duplicateRecap = ! $state['entry'] && $sources['recaps']->get($studentId, collect())->count() > 1;
            $hasMissing = false;
            foreach (self::TAHFIDZ_FIELDS as $field => $label) {
                if (filled($state['values'][$field])) {
                    continue;
                }
                $hasMissing = true;
                $duplicate = in_array($field, ['tahfidz_juz', 'tahfidz_uas'], true) ? $duplicateUas : $duplicateRecap;
                if (! $duplicate) {
                    $add('Tahfidz', $label, 'Lengkapi isian di Nilai Tahfidz Rapor.', $enrollment->id, $owner);
                }
            }
            if ($state['status'] !== 'final' && $instructors->count() !== 1) {
                $action = match (true) {
                    $instructors->count() > 1 => 'Periksa penempatan ganda dan tentukan satu guru pengampu.',
                    $selection => 'Pilih santri di menu Nilai Tahfidz Rapor agar ada guru yang bertanggung jawab.',
                    default => 'Periksa penempatan santri pada halaqah aktif.',
                };
                $add('Tahfidz', 'Pengampu Tahfidz', $action, $enrollment->id, 'Kabag Tahfidz');
            }
            if ($duplicateUas) {
                $add('Tahfidz', 'Sumber nilai UAS', 'Periksa sumber UAS Tahfidz yang ganda pada semester ini.', $enrollment->id, 'Kabag Tahfidz');
            }
            if ($duplicateRecap) {
                $add('Tahfidz', 'Sumber rekap semester', 'Periksa sumber rekap Tahfidz semester yang ganda.', $enrollment->id, 'Kabag Tahfidz');
            }
            if ($state['status'] === 'final') {
                $add('Tahfidz', 'Pemeriksaan nilai', 'Periksa nilai Tahfidz yang sudah dikirim.', $enrollment->id, 'Wali kelas');
            } elseif ($state['status'] === 'draft' && TahfidzReportWorkflow::hasInvalidJuzFormat($state['values']['tahfidz_juz'])) {
                $add('Tahfidz', 'Juz yang diuji', 'Perbaiki format juz di Nilai Tahfidz Rapor sebelum dikirim.', $enrollment->id, $owner);
            } elseif ($state['status'] === 'draft' && ! $hasMissing) {
                $add('Tahfidz', 'Pengiriman nilai', 'Kirim draf lengkap ke wali kelas.', $enrollment->id, $owner);
            } elseif (! $state['entry'] && ! $hasMissing) {
                $add('Tahfidz', 'Validasi nilai', 'Periksa status validasi nilai lama atau lengkapi melalui Nilai Tahfidz Rapor.', $enrollment->id, $owner);
            }
        }
    }

    private function ledgerSteps(?DiniyyahLedgerSnapshot $snapshot, ?array $readiness, array $issues, callable $add): void
    {
        $blocking = collect($issues)->whereIn('group', ['Diniyyah', 'Tahfidz', 'Data kelas'])->isNotEmpty();
        if (! $snapshot) {
            $add('Leger', 'Leger kelas', 'Buat dan tinjau leger setelah semua sumber nilai lengkap.', owner: 'Wali kelas');
        } elseif ($snapshot->snapshot_data['kkm_stale'] ?? false) {
            $add('Leger', 'Draf leger', 'Segarkan draf leger karena data KKM berubah.', owner: 'Wali kelas');
        } elseif ($readiness['blocking_reason']) {
            $add('Leger', 'Draf leger', $readiness['blocking_reason'], owner: 'Wali kelas');
        } elseif (! $blocking) {
            $add('Leger', 'Leger kelas', 'Tinjau presensi dan kunci leger untuk menyiapkan rapor.', owner: 'Wali kelas');
        }
    }

    private function reportCards(DiniyyahLedgerSnapshot $snapshot, Collection $students, callable $add): void
    {
        $cards = $this->print->classCards($snapshot)->keyBy('class_enrollment_id');
        $rowIds = $snapshot->rows->pluck('class_enrollment_id');
        foreach ($students->keys() as $id) {
            if (! $rowIds->contains($id)) {
                $add('Leger', 'Daftar santri', 'Tinjau santri aktif yang belum tercantum pada leger terkunci.', $id, 'Admin');
            } elseif (! $cards->has($id)) {
                $add('Rapor', 'Rapor belum dibuat', 'Buat rapor dari leger yang sudah terkunci.', $id, 'Wali kelas');
            } elseif (! $this->print->data($cards[$id])) {
                $add('Rapor', 'Format rapor', 'Gunakan cetakan arsip atau minta Admin meninjau ketersediaan format F4.', $id);
            } else {
                foreach ($this->print->readiness($cards[$id]) as $reason) {
                    $label = self::TAHFIDZ_FIELDS[str_replace(' ', '_', $reason)] ?? $reason;
                    $owner = match ($reason) {
                        'Tanggal rapor', 'Nama kepala', 'Jabatan kepala', 'Tempat penerbitan', 'Wali kelas aktif yang tunggal' => 'Admin',
                        default => 'Wali kelas',
                    };
                    $add('Rapor', 'Kelengkapan cetak F4', 'Lengkapi '.$label.'.', $id, $owner);
                }
            }
        }
    }

    private function message(array $report): string
    {
        $lines = ["Assalamu'alaikum Ustadz/Ustadzah Wali Kelas {$report['classroomName']}.", '',
            "Mohon cek rekap kelengkapan nilai dan rapor {$report['term']->name} {$report['term']->academicYear?->name}.",
            "Data per {$report['generatedAt']}."];
        if ($report['issueCount'] > 0) {
            $lines[] = 'Santri dengan tindak lanjut: '.$report['byStudent']->count().' dari '.$report['studentCount'].'.';
            foreach ($report['byTopic'] as $group => $issues) {
                $labels = $issues->pluck('item')->unique()->values();
                $remaining = $labels->count() - 5;
                $lines[] = '- '.$group.': '.$labels->take(5)->join(', ').($remaining > 0 ? " dan {$remaining} lainnya." : '.');
            }
            $lines[] = '';
            $lines[] = 'Nama santri dan isian yang perlu dilengkapi tercantum di rekap. Mohon koordinasikan dengan guru terkait dan kabari jika sudah selesai.';
        } else {
            $lines[] = 'Saat diperiksa, tidak ada tindak lanjut yang tercatat.';
        }
        $lines[] = '';
        $lines[] = 'Jazaakumullaahu khairan.';

        return implode("\n", $lines);
    }

    private function whatsappNumber(?string $number): ?string
    {
        $number = trim($number ?? '');
        if (! preg_match('/^\+?[0-9][0-9 .()-]+$/D', $number)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $number);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return preg_match('/^[1-9]\d{7,14}$/D', $digits) ? $digits : null;
    }
}
