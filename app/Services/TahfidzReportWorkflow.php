<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\TahfidzHalaqah;
use App\Models\TahfidzHalaqahMember;
use App\Models\TahfidzReportClaim;
use App\Models\TahfidzReportEntry;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TahfidzReportWorkflow
{
    public const INPUT_ROLE = 'guru_halaqah';

    public const SELECTION_INPUT_ROLE = 'guru_pilih_santri';

    public const FIELDS = [
        'juz_tested' => 'Juz yang diujikan',
        'uas_score' => 'Nilai Ujian Tahfidz',
        'sabaq_score' => 'Sabaq',
        'sabqi_score' => 'Sabqi',
        'manzil_score' => 'Manzil',
    ];

    public const OPTIONAL_EXAMS = ['sabaq_score', 'sabqi_score', 'manzil_score'];

    public const OPTIONAL_SCORE_PATTERN = '-|0*(?:100(?:[.,]0{0,2})?|[0-9]{1,2}(?:[.,][0-9]{0,2})?)|[.,][0-9]{1,2}';

    public const OPTIONAL_SCORE_ERROR = 'Masukkan nilai 0–100, maksimal 2 angka desimal, atau tanda - jika ujian tidak diadakan.';

    private const JUZ_NUMBER = '(?:[1-9]|[12][0-9]|30)';

    private const SPACE = '\p{Zs}';

    private const SURAH_WORD = '[\'‘’]?\p{L}[\p{L}\p{M}\'‘’]*';

    private const SURAH_NAME = self::SURAH_WORD.'(?:(?:'.self::SPACE.'+|\p{Pd})'.self::SURAH_WORD.')*';

    // Shared by PHP validation and the form's HTML pattern attribute.
    public const JUZ_PATTERN = self::SPACE.'*Juz'.self::SPACE.'+'.self::JUZ_NUMBER
        .'(?:(?:,'.self::SPACE.'+'.self::JUZ_NUMBER.')*'.self::SPACE.'+&'.self::SPACE.'+'.self::JUZ_NUMBER.')?'
        .'(?:'.self::SPACE.'+\('.self::SURAH_NAME.'(?:'.self::SPACE.'+\p{Pd}'.self::SPACE.'+'.self::SURAH_NAME.')?\))?'
        .self::SPACE.'*';

    public const JUZ_FORMAT_ERROR = 'Format juz belum sesuai. Ikuti contoh pada panduan pengisian.';

    private const JUZ_REGEX = '/\A'.self::JUZ_PATTERN.'\z/u';

    public function eligibleEnrollments(User $user, int $termId): Builder
    {
        $teacher = $this->teacher($user);
        $enrollments = ClassEnrollment::where('academic_term_id', $termId)->where('status', 'active')->forVisibleStudents();

        return $teacher ? $enrollments->whereHas('student', fn (Builder $student) => $student->where('gender', $teacher->gender))
            : $enrollments->whereIn('id', []);
    }

    public function enrollments(User $user, AcademicTerm $term): Builder
    {
        $teacher = $this->teacher($user);
        $enrollments = $this->eligibleEnrollments($user, $term->id);
        if (! $teacher) {
            return $enrollments;
        }
        if ($term->usesTeacherTahfidzSelection()) {
            return $enrollments->whereIn('student_id', TahfidzReportClaim::activeInTerm($term->id)
                ->where('teacher_id', $teacher->id)->select('student_id'));
        }

        $memberships = TahfidzHalaqahMember::activeInTerm($term->id)->select('student_id');

        return $enrollments->whereIn('student_id', (clone $memberships)->groupBy('student_id')->havingRaw('COUNT(*) = 1'))
            ->whereIn('student_id', $memberships->whereHas('halaqah', fn (Builder $halaqah) => $halaqah->where('teacher_id', $teacher->id)));
    }

    public function inputRole(AcademicTerm $term): string
    {
        return $term->usesTeacherTahfidzSelection() ? self::SELECTION_INPUT_ROLE : self::INPUT_ROLE;
    }

    public function updateSelection(User $user, ClassEnrollment $enrollment, bool $release = false, int $expectedVersion = 0): void
    {
        $teacher = $this->teacher($user);
        abort_unless($teacher, 403);

        DB::transaction(function () use ($user, $enrollment, $teacher, $release, $expectedVersion): void {
            $term = $this->lockTerm($enrollment->academic_term_id);
            abort_unless($term->usesTeacherTahfidzSelection(), 403, 'Semester ini memakai penempatan halaqoh.');
            $this->lockClass($enrollment->classroomTerm);
            $student = Student::whereKey($enrollment->student_id)->lockForUpdate()->firstOrFail();
            abort_unless($student->gender === $teacher->gender && $this->currentEnrollment($enrollment), 403);
            $this->ensureOpen($enrollment->classroomTerm);

            $claim = TahfidzReportClaim::where('academic_term_id', $term->id)->where('student_id', $student->id)
                ->lockForUpdate()->first();
            if ($release) {
                if ($this->revisionLedger($enrollment->classroomTerm)) {
                    throw ValidationException::withMessages(['student' => 'Saat revisi, perbaiki nilai tanpa melepas santri.']);
                }
                abort_unless($claim && $claim->released_at === null && $claim->teacher_id === $teacher->id, 403);
                $previous = $this->latest($term->id, $student->id);
                $this->ensureVersion($previous, $expectedVersion);
                $cleared = $this->record($user, $enrollment, $previous, [], TahfidzReportEntry::STATUS_CLEARED, $this->inputRole($term));
                $claim->update(['released_at' => now()]);
                activity('report_cards')->performedOn($claim)->causedBy($user)
                    ->withProperties(['teacher_id' => $teacher->id, 'cleared_entry_id' => $cleared->id])->log('tahfidz_report_student_released');

                return;
            }

            if ($claim && $claim->released_at === null) {
                if ($claim->teacher_id !== $teacher->id) {
                    throw ValidationException::withMessages(['student' => 'Santri ini sudah dipilih oleh '.$claim->teacher->name.'.']);
                }

                return;
            }
            $claim ??= new TahfidzReportClaim(['academic_term_id' => $term->id, 'student_id' => $student->id]);
            $claim->fill(['teacher_id' => $teacher->id, 'released_at' => null])->save();
            activity('report_cards')->performedOn($claim)->causedBy($user)
                ->withProperties(['teacher_id' => $teacher->id])->log('tahfidz_report_student_selected');
        }, 3);
    }

    private function teacher(User $user): ?Teacher
    {
        $teacher = $user->teacher;

        return $user->hasRole('guru') && $teacher?->status === 'active' && in_array($teacher->gender, ['male', 'female'], true)
            ? $teacher : null;
    }

    public static function valueRules(): array
    {
        return [
            'juz_tested' => ['bail', 'nullable', 'string', 'max:255', 'regex:'.self::JUZ_REGEX],
            'uas_score' => ['nullable', 'numeric', 'between:0,100'],
        ] + array_fill_keys(self::OPTIONAL_EXAMS, ['nullable', 'regex:/\A(?:'.self::OPTIONAL_SCORE_PATTERN.')\z/']);
    }

    public static function valueMessages(): array
    {
        return ['juz_tested.regex' => self::JUZ_FORMAT_ERROR]
            + array_fill_keys(array_map(fn ($field) => $field.'.regex', self::OPTIONAL_EXAMS), self::OPTIONAL_SCORE_ERROR);
    }

    public static function hasInvalidJuzFormat(?string $value): bool
    {
        return filled($value) && preg_match(self::JUZ_REGEX, $value) !== 1;
    }

    public function save(User $user, ClassEnrollment $enrollment, array $values, bool $final, int $expectedVersion): TahfidzReportEntry
    {
        abort_unless($this->enrollments($user, $enrollment->academicTerm)->whereKey($enrollment->id)->exists(), 403);
        $values = Validator::make($values, self::valueRules(), self::valueMessages())->validate();

        return DB::transaction(function () use ($user, $enrollment, $values, $final, $expectedVersion) {
            $term = $this->lockTerm($enrollment->academic_term_id);
            $this->lockClass($enrollment->classroomTerm);
            $this->ensureOpen($enrollment->classroomTerm);
            $student = Student::whereKey($enrollment->student_id)->lockForUpdate()->firstOrFail();
            abort_unless($this->currentEnrollment($enrollment) && $this->isInstructor($user, $term, $student), 403);
            $previous = $this->latest($enrollment->academic_term_id, $enrollment->student_id);
            $this->ensureVersion($previous, $expectedVersion);
            if ($final && ! $this->complete($values)) {
                throw ValidationException::withMessages(['tahfidz' => 'Lengkapi juz dan seluruh nilai sebelum menyimpan final. Isi tanda - untuk Sabaq, Sabqi, atau Manzil jika ujiannya tidak diadakan.']);
            }

            return $this->record($user, $enrollment, $previous, $values, $final ? 'final' : 'draft', $this->inputRole($term));
        }, 3);
    }

    public function canSendDraft(?TahfidzReportEntry $entry, User $user, AcademicTerm $term): bool
    {
        return $entry?->status === 'draft' && $entry->input_by === $user->id
            && $entry->input_role === $this->inputRole($term) && $this->complete($this->entryValues($entry))
            && ! self::hasInvalidJuzFormat($entry->juz_tested);
    }

    public function sendDrafts(User $user, AcademicTerm $term, array $draftIds, ?int $classroomId): void
    {
        DB::transaction(function () use ($user, $term, $draftIds, $classroomId): void {
            $term = $this->lockTerm($term->id);
            $enrollments = $this->enrollments($user, $term)->when($classroomId, fn ($query) => $query->where('classroom_term_id', $classroomId))
                ->with('classroomTerm')->get();
            $ready = [];

            foreach ($enrollments->groupBy('classroom_term_id')->sortKeys() as $members) {
                $classroom = $members->first()->classroomTerm;
                $this->lockClass($classroom);
                if ($this->isLocked($classroom, forUpdate: true)) {
                    continue;
                }

                foreach ($members->sortBy('student_id') as $enrollment) {
                    $student = Student::whereKey($enrollment->student_id)->lockForUpdate()->first();
                    $entry = $this->latest($term->id, $enrollment->student_id);
                    if ($student && $this->canSendDraft($entry, $user, $term)
                        && $this->currentEnrollment($enrollment) && $this->isInstructor($user, $term, $student)) {
                        $ready[$entry->id] = [$enrollment, $entry];
                    }
                }
            }

            $confirmedIds = array_map('intval', $draftIds);
            $readyIds = array_keys($ready);
            sort($confirmedIds);
            sort($readyIds);
            if ($confirmedIds === [] || $confirmedIds !== $readyIds) {
                throw ValidationException::withMessages(['drafts' => 'Periksa daftar terbaru dan centang “Sudah benar” untuk setiap santri sebelum mengirim.']);
            }

            foreach ($ready as [$enrollment, $entry]) {
                $this->record($user, $enrollment, $entry, $this->entryValues($entry), 'final', $entry->input_role);
            }
        }, 3);
    }

    public function review(User $user, ClassEnrollment $enrollment, int $expectedVersion): TahfidzReportEntry
    {
        abort_unless(app(DiniyyahLedgerAccess::class)->allows($user, $enrollment->classroom_term_id), 403);

        return DB::transaction(function () use ($user, $enrollment, $expectedVersion) {
            $this->lockClass($enrollment->classroomTerm);
            $this->ensureOpen($enrollment->classroomTerm);
            Student::whereKey($enrollment->student_id)->lockForUpdate()->firstOrFail();
            abort_unless(app(DiniyyahLedgerAccess::class)->allows($user, $enrollment->classroom_term_id), 403);
            abort_unless($this->currentEnrollment($enrollment), 403);
            $previous = $this->latest($enrollment->academic_term_id, $enrollment->student_id);
            $this->ensureVersion($previous, $expectedVersion);
            if ($previous?->status !== 'final') {
                throw ValidationException::withMessages(['tahfidz' => 'Hanya nilai final yang dapat diperiksa wali kelas.']);
            }
            $entry = TahfidzReportEntry::create(array_merge($previous->only([...array_keys(self::FIELDS), 'not_assessed_components']), [
                'academic_term_id' => $enrollment->academic_term_id, 'student_id' => $enrollment->student_id,
                'version' => $previous->version + 1, 'status' => 'reviewed', 'input_by' => $previous->input_by,
                'input_role' => $previous->input_role,
                'recorded_by' => $user->id, 'reviewed_by' => $user->id, 'reviewed_at' => now(),
            ]));
            activity('report_cards')->performedOn($entry)->causedBy($user)->withProperties(['previous_entry_id' => $previous->id])->log('tahfidz_report_reviewed');

            return $entry;
        }, 3);
    }

    public function isLocked(ClassroomTerm $classroom, bool $forUpdate = false): bool
    {
        if ($this->revisionLedger($classroom)) {
            return false;
        }

        return DiniyyahLedgerSnapshot::where('classroom_term_id', $classroom->id)->whereIn('status', ['locked', 'published'])->lock($forUpdate ? true : null)->first(['id']) !== null
            || ReportCard::where('classroom_term_id', $classroom->id)->whereIn('status', ['locked', 'published'])->lock($forUpdate ? true : null)->first(['id']) !== null;
    }

    public function revisionLedger(ClassroomTerm $classroom): ?DiniyyahLedgerSnapshot
    {
        return DiniyyahLedgerSnapshot::where('classroom_term_id', $classroom->id)
            ->where('academic_term_id', $classroom->academic_term_id)->whereIn('status', ['locked', 'published'])
            ->whereHas('revisions', fn ($q) => $q->whereNull('assessment_set_id')->whereNull('closed_at'))->first();
    }

    private function ensureOpen(ClassroomTerm $classroom): void
    {
        if ($this->isLocked($classroom, forUpdate: true)) {
            throw ValidationException::withMessages(['tahfidz' => 'Leger/rapor kelas sudah dikunci. Nilai final tidak dapat diubah.']);
        }
    }

    private function lockClass(ClassroomTerm $classroom): void
    {
        // Ledger and report generation use the same classroom lock.
        ClassroomTerm::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
    }

    private function lockTerm(int $id): AcademicTerm
    {
        // Keep the selected mode stable while saving, sending or changing a selection.
        return AcademicTerm::whereKey($id)->sharedLock()->firstOrFail();
    }

    private function currentEnrollment(ClassEnrollment $enrollment): bool
    {
        return ClassEnrollment::where('academic_term_id', $enrollment->academic_term_id)->where('status', 'active')->forVisibleStudents()
            ->where('classroom_term_id', $enrollment->classroom_term_id)->where('student_id', $enrollment->student_id)
            ->whereKey($enrollment->id)->lockForUpdate()->first() !== null;
    }

    private function isInstructor(User $user, AcademicTerm $term, Student $student): bool
    {
        $teacher = $this->teacher($user);
        if (! $teacher || $teacher->gender !== $student->gender) {
            return false;
        }
        if ($term->usesTeacherTahfidzSelection()) {
            return TahfidzReportClaim::activeInTerm($term->id)->where('student_id', $student->id)
                ->where('teacher_id', $teacher->id)->lockForUpdate()->first(['id']) !== null;
        }

        $members = TahfidzHalaqahMember::activeInTerm($term->id)->where('student_id', $student->id)
            ->lockForUpdate()->get(['tahfidz_halaqah_id']);

        return $members->count() === 1 && TahfidzHalaqah::whereKey($members->first()->tahfidz_halaqah_id)
            ->where('academic_term_id', $term->id)->where('status', 'active')->where('teacher_id', $teacher->id)
            ->lockForUpdate()->first(['id']) !== null;
    }

    private function latest(int $termId, int $studentId): ?TahfidzReportEntry
    {
        return TahfidzReportEntry::where('academic_term_id', $termId)->where('student_id', $studentId)
            ->latest('version')->lockForUpdate()->first();
    }

    private function complete(array $values): bool
    {
        return collect(array_keys(self::FIELDS))->every(fn ($field) => filled($values[$field] ?? null));
    }

    private function entryValues(TahfidzReportEntry $entry): array
    {
        return array_replace($entry->only(array_keys(self::FIELDS)),
            array_fill_keys($entry->not_assessed_components ?? [], TahfidzReportEntry::NOT_ASSESSED));
    }

    private function record(User $user, ClassEnrollment $enrollment, ?TahfidzReportEntry $previous, array $values, string $status, string $inputRole): TahfidzReportEntry
    {
        // All writers already hold the classroom lock, including bulk submission.
        if ($ledger = $this->revisionLedger($enrollment->classroomTerm)) {
            if (! $ledger->rows()->where('class_enrollment_id', $enrollment->id)->exists()) {
                throw ValidationException::withMessages(['tahfidz' => 'Santri tidak tercatat di leger yang direvisi.']);
            }
            $revision = $ledger->revisions()->whereNull('assessment_set_id')->whereNull('closed_at')->sole();
            $revision->update([
                'edited_at' => now(), 'edited_by' => $user->id,
                'tahfidz_student_ids' => array_values(array_unique([...$revision->tahfidz_student_ids, (int) $enrollment->student_id])),
            ]);
        }
        $values = array_replace(array_fill_keys(array_keys(self::FIELDS), null), $values);
        $notAssessed = [];
        foreach (self::OPTIONAL_EXAMS as $field) {
            if ($values[$field] === TahfidzReportEntry::NOT_ASSESSED) {
                $notAssessed[] = $field;
                $values[$field] = null;
            } elseif (is_string($values[$field])) {
                $values[$field] = str_replace(',', '.', $values[$field]);
            }
        }
        $entry = TahfidzReportEntry::create(array_merge($values, [
            'not_assessed_components' => $notAssessed ?: null,
            'academic_term_id' => $enrollment->academic_term_id, 'student_id' => $enrollment->student_id,
            'version' => ($previous?->version ?? 0) + 1, 'status' => $status,
            'input_by' => $user->id, 'input_role' => $inputRole, 'recorded_by' => $user->id,
        ]));
        activity('report_cards')->performedOn($entry)->causedBy($user)->withProperties(['previous_entry_id' => $previous?->id])
            ->log($status === TahfidzReportEntry::STATUS_CLEARED ? 'tahfidz_report_scores_cleared' : 'tahfidz_report_saved');

        return $entry;
    }

    private function ensureVersion(?TahfidzReportEntry $entry, int $version): void
    {
        if (($entry?->version ?? 0) !== $version) {
            throw ValidationException::withMessages(['tahfidz' => 'Data telah diperbarui. Muat ulang halaman sebelum melanjutkan.']);
        }
    }
}
