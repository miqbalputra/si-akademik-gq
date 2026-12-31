<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\ClassEnrollment;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahKkmScope;
use App\Models\DiniyyahTeacherAssignment;
use App\Models\HomeroomAssignment;
use App\Models\ReportCard;
use App\Models\SchoolEvent;
use App\Models\SchoolHoliday;
use App\Models\TahfidzHalaqah;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SemesterRollover
{
    public const OPTIONS = [
        'classes' => 'Kelas dan wali kelas',
        'students' => 'Penempatan santri aktif',
        'subjects' => 'Mata pelajaran per kelas',
        'teachers' => 'Penugasan guru mengajar',
        'halaqah' => 'Halaqoh dan anggota aktif',
        'kkm' => 'Salin KKM yang disetujui sebagai draf tanpa penugasan penyusun',
        'calendar' => 'Libur dan kegiatan sesuai selisih tanggal awal semester',
    ];

    private function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['rollover' => $message]);
        }
    }

    public function run(User $actor, int $sourceId, array $data, bool $scheduled = false): AcademicTerm
    {
        abort_unless($actor->hasRole('admin'), 403);
        $validated = Validator::make($data, [
            'starts_at' => 'required|date_format:Y-m-d',
            'ends_at' => 'required|date_format:Y-m-d|after:starts_at',
            'copy' => 'present|array',
            'copy.*' => 'in:'.implode(',', array_keys(self::OPTIONS)),
        ])->validate();
        $copy = array_fill_keys($validated['copy'], true);
        $this->check(isset($copy['classes']) || ! array_intersect(array_keys($copy), ['students', 'subjects', 'calendar']), 'Pilih kelas untuk menyalin santri, mapel atau kalender.');
        $this->check(isset($copy['subjects']) || ! isset($copy['teachers']) && ! isset($copy['kkm']), 'Pilih mata pelajaran untuk menyalin guru atau KKM.');

        return DB::transaction(function () use ($actor, $sourceId, $validated, $copy, $scheduled) {
            $terms = AcademicTerm::orderBy('id')->lockForUpdate()->get();
            $old = $terms->find($sourceId);
            $this->check($old && $old->is_active && ! $old->archived_at && $terms->where('is_active', true)->count() === 1, 'Pastikan hanya semester sumber yang aktif. Muat ulang halaman.');
            $this->check(ReportCardTemplateData::semester($old->semester) === 'ganjil', 'Pergantian ini khusus Ganjil ke Genap dalam tahun ajaran yang sama.');
            $this->check(! $terms->where('academic_year_id', $old->academic_year_id)->contains(fn ($t) => ReportCardTemplateData::semester($t->semester) === 'genap'), 'Semester Genap sudah ada. Data tidak ditimpa.');
            $start = $validated['starts_at'];
            $pending = DB::table('semester_transitions')->where('source_id', $old->id)->whereNull('target_id')->first();
            if ($pending) {
                $this->check($pending->starts_at === $start && $pending->ends_at === $validated['ends_at']
                    && $scheduled,
                    'Pergantian sudah terjadwal. Tunggu aktivasi otomatis pada tanggal mulai.');
            }
            $end = $validated['ends_at'];
            $this->check(! ($old->ends_at ?? $old->starts_at)?->gte($start), 'Tanggal mulai harus sesudah semester Ganjil.');
            $this->check(! DB::table('diniyyah_ledger_revisions')->whereNull('closed_at')->whereIn('ledger_id', $old->diniyyahLedgerSnapshots()->select('id'))->exists(), 'Tutup revisi dan kunci ulang leger sebelum pergantian agar rapor bisa dicetak.');
            $this->check(! DB::table('report_cards')->where('academic_term_id', $old->id)->where('status', 'draft')->exists(), 'Selesaikan dan kunci rapor yang masih draf sebelum mengarsipkan semester.');

            $print = app(ReportCardPrintService::class);
            foreach (ReportCard::where('academic_term_id', $old->id)->with('academicTerm')->lazyById(100) as $card) {
                // Legacy cards without a print snapshot use the separate archive template.
                if ($print->data($card) && ($issues = $print->readiness($card))) {
                    $this->check(false, "Periksa rapor #{$card->id} sebelum mengarsipkan. ".implode(', ', $issues));
                }
            }

            $old->forceFill(['is_active' => false, 'archived_at' => now()])->save();
            $new = AcademicTerm::create([
                'academic_year_id' => $old->academic_year_id, 'name' => 'Semester Genap', 'semester' => 'genap',
                'starts_at' => $start, 'ends_at' => $end, 'is_active' => true, 'kkm_workflow_enabled' => true,
                'tahfidz_report_mode' => $old->tahfidz_report_mode ?? AcademicTerm::TAHFIDZ_HALAQAH,
            ]);
            $classes = $students = [];
            if (isset($copy['classes'])) {
                $cutoff = ($old->ends_at ?? $new->starts_at->copy()->subDay())->toDateString();
                foreach ($old->classroomTerms()->where('status', 'active')->whereHas('classroom', fn ($q) => $q->where('is_active', true))->get() as $room) {
                    $classes[$room->id] = $new->classroomTerms()->create($room->only('classroom_id', 'name', 'capacity', 'status'))->id;
                }
                $active = fn ($q) => $q->whereHas('teacher', fn ($q) => $q->where('status', 'active'))
                    ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', $cutoff))
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $cutoff));
                $dates = ['starts_at' => $start, 'ends_at' => $end];
                foreach ($active(HomeroomAssignment::whereIn('classroom_term_id', array_keys($classes)))->get() as $home) {
                    HomeroomAssignment::create($dates + ['classroom_term_id' => $classes[$home->classroom_term_id], 'teacher_id' => $home->teacher_id]);
                }
                if (isset($copy['students'])) {
                    foreach ($old->classEnrollments()->forVisibleStudents()->where('status', 'active')->whereIn('classroom_term_id', array_keys($classes))->get() as $entry) {
                        $students[$entry->student_id] = ClassEnrollment::create([
                            'academic_term_id' => $new->id, 'classroom_term_id' => $classes[$entry->classroom_term_id],
                        ] + $entry->only('student_id', 'roll_number', 'status'))->id;
                    }
                }
                if (isset($copy['subjects'])) {
                    $subjects = [];
                    foreach (DiniyyahClassSubject::whereIn('classroom_term_id', array_keys($classes))->where('is_active', true)->whereHas('subject', fn ($q) => $q->where('is_active', true))->get() as $subject) {
                        $subjects[$subject->id] = DiniyyahClassSubject::create([
                            'classroom_term_id' => $classes[$subject->classroom_term_id], 'created_by' => $actor->id, 'updated_by' => $actor->id,
                        ] + $subject->only('subject_id', 'assessment_method', 'daily_weight', 'exam_weight', 'appears_on_ledger', 'appears_on_report', 'sort_order', 'is_active'))->id;
                    }
                    if (isset($copy['teachers'])) {
                        foreach ($active(DiniyyahTeacherAssignment::whereIn('diniyyah_class_subject_id', array_keys($subjects)))->get() as $assignment) {
                            DiniyyahTeacherAssignment::create($dates + [
                                'diniyyah_class_subject_id' => $subjects[$assignment->diniyyah_class_subject_id], 'assigned_by' => $actor->id,
                            ] + $assignment->only('teacher_id', 'assignment_role'));
                        }
                    }
                    if (isset($copy['kkm'])) {
                        $this->drafts($old, $new);
                    }
                }
            }
            if (isset($copy['halaqah'])) {
                foreach (TahfidzHalaqah::where('academic_term_id', $old->id)->where('status', 'active')->with(['activeMembers', 'teacher', 'assistantTeacher'])->get() as $group) {
                    $next = TahfidzHalaqah::create([
                        'academic_term_id' => $new->id, 'created_by' => $actor->id,
                        'teacher_id' => $group->teacher?->status === 'active' ? $group->teacher_id : null,
                        'assistant_teacher_id' => $group->assistantTeacher?->status === 'active' ? $group->assistant_teacher_id : null,
                    ] + $group->only('name', 'status'));
                    foreach ($group->activeMembers as $member) {
                        $next->members()->create(['class_enrollment_id' => $students[$member->student_id] ?? null, 'joined_at' => $start] + $member->only('student_id', 'status', 'sort_order'));
                    }
                }
            }
            if (isset($copy['calendar'])) {
                $this->calendar($old, $new, $classes);
            }
            activity('academic_terms')->causedBy($actor)->performedOn($new)->withProperties(['source' => $old->id, 'copy' => array_keys($copy)])->log('semester_rollover');

            return $new;
        }, 3);
    }

    private function drafts(AcademicTerm $old, AcademicTerm $new): void
    {
        foreach (DiniyyahKkmScope::where('academic_term_id', $old->id)->with('activeRevision', 'subject')->get() as $scope) {
            $approved = $scope->activeRevision;
            if ($approved?->status !== 'approved' || $scope->subject?->schoolKkm() !== null) {
                continue;
            }
            $next = new DiniyyahKkmScope(['academic_term_id' => $new->id] + $scope->only('subject_id', 'mustawa'));
            if (! app(DiniyyahKkmResolver::class)->classSubjects($next)->exists()) {
                continue;
            }
            $next->save();
            $draft = $next->revisions()->create(['version' => 1] + app(DiniyyahKkmCalculator::class)->calculate($approved->criteria ?? []));
            $next->update(['working_revision_id' => $draft->id]);
        }
    }

    private function calendar(AcademicTerm $old, AcademicTerm $new, array $classes): void
    {
        $this->check((bool) $old->starts_at, 'Tanggal mulai Ganjil diperlukan untuk menggeser kalender.');
        $offset = (int) $old->starts_at->diffInDays($new->starts_at);
        $shift = function ($date) use ($offset, $new) {
            $day = $date->copy()->addDays($offset);
            $this->check($day->between($new->starts_at, $new->ends_at), 'Ada tanggal di luar Genap. Sesuaikan periode atau matikan salin kalender.');

            return $day;
        };
        foreach (SchoolHoliday::where('academic_term_id', $old->id)->get() as $holiday) {
            $day = $shift($holiday->holiday_date);
            $this->check(! SchoolHoliday::where('school_id', $holiday->school_id)->whereDate('holiday_date', $day)->exists(), 'Tanggal libur bertabrakan. Matikan salin kalender.');
            $new->schoolHolidays()->create(['holiday_date' => $day] + $holiday->only('school_id', 'title', 'description'));
        }
        foreach (SchoolEvent::where('academic_term_id', $old->id)->with('targetClassroomTerms')->get() as $event) {
            $next = $new->schoolEvents()->create(['starts_on' => $shift($event->starts_on), 'ends_on' => $event->ends_on ? $shift($event->ends_on) : null] + $event->only($event->getFillable()));
            $ids = $event->targetClassroomTerms->modelKeys();
            $this->check(! array_diff($ids, array_keys($classes)), 'Kelas tujuan kegiatan tidak disalin. Matikan salin kalender.');
            $next->targetClassroomTerms()->sync(array_map(fn ($id) => $classes[$id],$ids));
        }
    }
}
