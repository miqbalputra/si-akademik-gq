<?php

namespace App\Filament\Pages;

use App\Models\AcademicTerm;
use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\Student;
use App\Models\TahfidzHalaqah;
use App\Models\TahfidzHalaqahMember;
use App\Services\PlacementService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class HalaqahPlacementBoard extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Tahfidz';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Penempatan Halaqah';

    protected static ?int $navigationSort = 11;

    protected string $view = 'filament.pages.halaqah-placement-board';

    public ?int $academicTermId = null;

    public string $mode = 'dropdown';

    public string $search = '';

    public ?string $gender = null;

    public int $teacherId = 0;

    public int $halaqahId = 0;

    public int $classroomTermId = 0;

    public int $studentId = 0;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'kabag_diniyyah', 'kabag_tahfidz']) ?? false;
    }

    public function getTitle(): string|Htmlable
    {
        return 'Penempatan Halaqah';
    }

    public function mount(): void
    {
        $this->academicTermId = AcademicTerm::orderByDesc('is_active')->orderByDesc('id')->value('id');
    }

    public function updated(string $property): void
    {
        if ($property === 'academicTermId') {
            $this->reset('teacherId', 'halaqahId', 'classroomTermId', 'studentId');
        }
        if ($property === 'teacherId') {
            $this->reset('halaqahId', 'classroomTermId', 'studentId');
            if ($this->academicTermId && $this->teacherId) {
                $ids = $this->availableHalaqahs()->where('teacher_id', $this->teacherId)->limit(2)->pluck('id');
                $this->halaqahId = $ids->count() === 1 ? $ids->first() : 0;
            }
        }
        if (in_array($property, ['halaqahId', 'classroomTermId', 'mode'], true)) {
            $this->reset('studentId');
        }
    }

    public function assignDropdown(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'academicTermId' => ['required', 'integer', 'min:1'],
            'teacherId' => ['required', 'integer', 'min:1'],
            'halaqahId' => ['required', 'integer', 'min:1'],
            'classroomTermId' => ['required', 'integer', 'min:1'],
            'studentId' => ['required', 'integer', 'min:1'],
        ], [], [
            'academicTermId' => 'periode akademik', 'teacherId' => 'guru', 'halaqahId' => 'halaqoh',
            'classroomTermId' => 'kelas', 'studentId' => 'santri',
        ]);

        if ($this->place($this->studentId, $this->halaqahId, $this->teacherId)) {
            $this->reset('studentId');
        }
    }

    public function assignToHalaqah(int $studentId, ?int $halaqahId): void
    {
        abort_unless(static::canAccess(), 403);
        $this->place($studentId, $halaqahId);
    }

    private function place(int $studentId, ?int $halaqahId, ?int $teacherId = null): bool
    {
        abort_unless($this->academicTermId && AcademicTerm::whereKey($this->academicTermId)->exists(), 404);
        $this->resetErrorBag();
        try {
            $member = app(PlacementService::class)->assignHalaqah(
                $this->academicTermId, $studentId, $halaqahId, $this->classroomTermId ?: null, $teacherId
            );
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());
            Notification::make()->danger()->title('Gagal menempatkan santri')->body($exception->getMessage())->send();

            return false;
        }

        Notification::make()->success()->title($halaqahId ? 'Santri ditempatkan ke halaqah' : 'Santri dikeluarkan dari halaqah')
            ->body($member ? $member->student->name.' · '.$member->halaqah->name : null)->send();

        return true;
    }

    protected function getViewData(): array
    {
        $terms = AcademicTerm::with('academicYear')->orderByDesc('id')->get();
        $academicTerms = $terms
            ->mapWithKeys(fn (AcademicTerm $term) => [$term->id => ($term->academicYear?->name ?? '—').' · '.$term->name]);
        $term = $terms->find($this->academicTermId);
        $hasTerm = $term !== null;
        if (! $hasTerm) {
            return compact('academicTerms', 'hasTerm');
        }

        $selfSelection = $term->usesTeacherTahfidzSelection();
        $halaqahs = $this->availableHalaqahs()->with('teacher')->orderBy('name')->get();
        $teachers = $halaqahs->pluck('teacher')->unique('id')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
        $classrooms = ClassroomTerm::where('academic_term_id', $this->academicTermId)->orderBy('name')->get(['id', 'name']);
        $enrollments = ClassEnrollment::where('academic_term_id', $this->academicTermId)->where('status', 'active')->forVisibleStudents()
            ->when($this->mode === 'drag' && $this->classroomTermId, fn (Builder $query) => $query->where('classroom_term_id', $this->classroomTermId))
            ->with('student', 'classroomTerm')->get()->keyBy('student_id');
        $members = TahfidzHalaqahMember::activeInTerm($this->academicTermId)
            ->when($this->mode === 'drag' && $this->classroomTermId, fn (Builder $query) => $query->whereIn('student_id', $enrollments->keys()))
            ->with('student', 'halaqah')->get();

        $teacherHalaqahs = $halaqahs->where('teacher_id', $this->teacherId);
        $target = $teacherHalaqahs->firstWhere('id', $this->halaqahId);
        $targetMembers = $members->where('tahfidz_halaqah_id', $this->halaqahId)->where('student.status', 'active')->keyBy('student_id');
        $classCandidates = $target && $this->classroomTermId ? $enrollments
            ->where('classroom_term_id', $this->classroomTermId)
            ->filter(fn (ClassEnrollment $enrollment) => $enrollment->student->gender === $target->teacher->gender) : collect();
        $studentOptions = $classCandidates->reject(fn (ClassEnrollment $enrollment) => $targetMembers->has($enrollment->student_id))
            ->sortBy('student.name', SORT_NATURAL | SORT_FLAG_CASE);
        $assignedNames = $members->mapWithKeys(fn (TahfidzHalaqahMember $member) => [$member->student_id => $member->halaqah->name]);
        $studentClasses = $enrollments->pluck('classroomTerm.name', 'student_id');

        $placed = collect();
        $unassigned = collect();
        if ($this->mode === 'drag') {
            $visibleMembers = $members->whereIn('tahfidz_halaqah_id', $halaqahs->pluck('id'));
            $placed = $visibleMembers->filter(fn (TahfidzHalaqahMember $member) => $member->student && $this->matchesFilters($member->student))
                ->groupBy('tahfidz_halaqah_id')->map(fn ($group) => $group->map(fn (TahfidzHalaqahMember $member) => $this->card($member->student, $enrollments->get($member->student_id))));
            $unassigned = Student::where('status', 'active')->whereNotIn('id', $visibleMembers->pluck('student_id'))
                ->when($this->classroomTermId, fn (Builder $query) => $query->whereIn('id', $enrollments->keys()))
                ->orderBy('name')->get()->filter($this->matchesFilters(...))
                ->map(fn (Student $student) => $this->card($student, $enrollments->get($student->id)));
        }

        return compact('academicTerms', 'hasTerm', 'selfSelection', 'halaqahs', 'teachers', 'classrooms', 'teacherHalaqahs', 'target', 'targetMembers',
            'studentOptions', 'classCandidates', 'assignedNames', 'studentClasses', 'placed', 'unassigned');
    }

    private function availableHalaqahs(): Builder
    {
        return TahfidzHalaqah::where('academic_term_id', $this->academicTermId)->where('status', 'active')
            ->whereHas('teacher', fn (Builder $teacher) => $teacher->where('status', 'active')->whereIn('gender', ['male', 'female']));
    }

    private function matchesFilters(Student $student): bool
    {
        return $student->status === 'active' && (! $this->gender || $student->gender === $this->gender)
            && str_contains(mb_strtolower($student->name.' '.$student->nis), mb_strtolower(trim($this->search)));
    }

    private function card(Student $student, ?ClassEnrollment $enrollment): array
    {
        return ['id' => $student->id, 'name' => $student->name, 'nis' => $student->nis, 'gender' => $student->gender,
            'classroom' => $enrollment?->classroomTerm?->name ?? '—'];
    }
}
