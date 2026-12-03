<?php

namespace Tests\Feature;

use App\Filament\Pages\ClassPlacementBoard;
use App\Filament\Pages\HalaqahPlacementBoard;
use App\Filament\Resources\TahfidzHalaqahs\Pages\EditTahfidzHalaqah;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassEnrollment;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\School;
use App\Models\Student;
use App\Models\TahfidzHalaqah;
use App\Models\TahfidzHalaqahMember;
use App\Models\Teacher;
use App\Models\User;
use App\Services\PlacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlacementBoardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'kabag_diniyyah', 'kabag_tahfidz', 'kepala_sekolah', 'guru'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
    }

    private function admin(): User
    {
        $u = User::create(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => bcrypt('x')]);
        $u->assignRole('admin');

        return $u;
    }

    private function userWithRole(string $role): User
    {
        $u = User::create(['name' => $role, 'email' => $role.'@test.com', 'password' => bcrypt('x')]);
        $u->assignRole($role);

        return $u;
    }

    private function makeTerm(): AcademicTerm
    {
        $school = School::create(['name' => 'SMP GQ']);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2026/2027']);

        return AcademicTerm::create([
            'academic_year_id' => $year->id,
            'name' => 'Semester Ganjil',
            'semester' => 'ganjil',
            'is_active' => true,
        ]);
    }

    private function makeStudent(string $name, string $nis, string $gender = 'male'): Student
    {
        return Student::create([
            'name' => $name,
            'nis' => $nis,
            'gender' => $gender,
        ]);
    }

    private function makeClassroomTerm(AcademicTerm $term, string $name): ClassroomTerm
    {
        $classroom = Classroom::create(['name' => $name]);

        return ClassroomTerm::create([
            'academic_term_id' => $term->id,
            'classroom_id' => $classroom->id,
            'name' => $name,
        ]);
    }

    private function makeHalaqah(AcademicTerm $term, string $name, string $gender = 'male'): TahfidzHalaqah
    {
        $teacher = Teacher::create(['name' => 'Guru '.$name, 'gender' => $gender, 'status' => 'active']);

        return TahfidzHalaqah::create([
            'academic_term_id' => $term->id,
            'name' => $name,
            'teacher_id' => $teacher->id,
        ]);
    }

    // ── CLASS BOARD ────────────────────────────────────────────────────────

    public function test_admin_can_place_student_to_class(): void
    {
        $term = $this->makeTerm();
        $ct = $this->makeClassroomTerm($term, 'Kelas A');
        $student = $this->makeStudent('Ahmad', 'N001');

        Livewire::actingAs($this->admin(), 'admin')
            ->test(ClassPlacementBoard::class)
            ->set('academicTermId', $term->id)
            ->call('assignToClass', $student->id, $ct->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('class_enrollments', [
            'academic_term_id' => $term->id,
            'classroom_term_id' => $ct->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);
    }

    public function test_moving_student_between_classes_keeps_single_row(): void
    {
        $term = $this->makeTerm();
        $a = $this->makeClassroomTerm($term, 'Kelas A');
        $b = $this->makeClassroomTerm($term, 'Kelas B');
        $student = $this->makeStudent('Ahmad', 'N001');

        $page = Livewire::actingAs($this->admin(), 'admin')->test(ClassPlacementBoard::class)
            ->set('academicTermId', $term->id);

        $page->call('assignToClass', $student->id, $a->id);
        $page->call('assignToClass', $student->id, $b->id);

        $this->assertSame(1, ClassEnrollment::where('student_id', $student->id)->count());
        $this->assertDatabaseHas('class_enrollments', [
            'student_id' => $student->id,
            'classroom_term_id' => $b->id,
            'status' => 'active',
        ]);
    }

    public function test_unassign_class_sets_inactive(): void
    {
        $term = $this->makeTerm();
        $a = $this->makeClassroomTerm($term, 'Kelas A');
        $student = $this->makeStudent('Ahmad', 'N001');

        $page = Livewire::actingAs($this->admin(), 'admin')->test(ClassPlacementBoard::class)
            ->set('academicTermId', $term->id);

        $page->call('assignToClass', $student->id, $a->id);
        $page->call('assignToClass', $student->id, null);

        $this->assertSame(1, ClassEnrollment::where('student_id', $student->id)->count());
        $this->assertDatabaseHas('class_enrollments', [
            'student_id' => $student->id,
            'status' => 'inactive',
        ]);
    }

    public function test_non_admin_forbidden_on_class_board(): void
    {
        $this->actingAs($this->userWithRole('kepala_sekolah'), 'admin')
            ->get('/admin/class-placement-board')
            ->assertForbidden();
    }

    // ── HALAQAH BOARD ──────────────────────────────────────────────────────

    public function test_admin_can_place_student_to_halaqah(): void
    {
        $term = $this->makeTerm();
        $h = $this->makeHalaqah($term, 'Halaqah 1');
        $student = $this->makeStudent('Ahmad', 'N001');
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->assertSee('Penempatan Halaqah');

        Livewire::actingAs($admin, 'admin')
            ->test(HalaqahPlacementBoard::class)
            ->set('academicTermId', $term->id)
            ->call('assignToHalaqah', $student->id, $h->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('tahfidz_halaqah_members', [
            'tahfidz_halaqah_id' => $h->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);
    }

    public function test_halaqah_member_links_active_class_enrollment(): void
    {
        $term = $this->makeTerm();
        $ct = $this->makeClassroomTerm($term, 'Kelas A');
        $h = $this->makeHalaqah($term, 'Halaqah 1');
        $student = $this->makeStudent('Ahmad', 'N001');

        $enrollment = ClassEnrollment::create([
            'academic_term_id' => $term->id,
            'classroom_term_id' => $ct->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        Livewire::actingAs($this->admin(), 'admin')
            ->test(HalaqahPlacementBoard::class)
            ->set('academicTermId', $term->id)
            ->call('assignToHalaqah', $student->id, $h->id);

        $this->assertDatabaseHas('tahfidz_halaqah_members', [
            'tahfidz_halaqah_id' => $h->id,
            'student_id' => $student->id,
            'class_enrollment_id' => $enrollment->id,
            'status' => 'active',
        ]);
    }

    public function test_moving_halaqah_soft_moves_old_member(): void
    {
        $term = $this->makeTerm();
        $h1 = $this->makeHalaqah($term, 'Halaqah 1');
        $h2 = $this->makeHalaqah($term, 'Halaqah 2');
        $student = $this->makeStudent('Ahmad', 'N001');

        $page = Livewire::actingAs($this->admin(), 'admin')->test(HalaqahPlacementBoard::class)
            ->set('academicTermId', $term->id);

        $page->call('assignToHalaqah', $student->id, $h1->id);
        $page->call('assignToHalaqah', $student->id, $h2->id);

        // Satu member aktif saja di periode ini.
        $active = TahfidzHalaqahMember::query()
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->whereHas('halaqah', fn ($q) => $q->where('academic_term_id', $term->id))
            ->get();
        $this->assertCount(1, $active);
        $this->assertSame($h2->id, (int) $active->first()->tahfidz_halaqah_id);

        // Member lama ditandai pindah + punya tanggal keluar.
        $this->assertDatabaseHas('tahfidz_halaqah_members', [
            'tahfidz_halaqah_id' => $h1->id,
            'student_id' => $student->id,
            'status' => 'moved',
        ]);
        $moved = TahfidzHalaqahMember::where('tahfidz_halaqah_id', $h1->id)->where('student_id', $student->id)->first();
        $this->assertNotNull($moved->left_at);
    }

    public function test_unassign_halaqah_soft_moves_without_new_member(): void
    {
        $term = $this->makeTerm();
        $h1 = $this->makeHalaqah($term, 'Halaqah 1');
        $student = $this->makeStudent('Ahmad', 'N001');

        $page = Livewire::actingAs($this->admin(), 'admin')->test(HalaqahPlacementBoard::class)
            ->set('academicTermId', $term->id);

        $page->call('assignToHalaqah', $student->id, $h1->id);
        $page->call('assignToHalaqah', $student->id, null);

        $this->assertSame(0, TahfidzHalaqahMember::query()
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->whereHas('halaqah', fn ($q) => $q->where('academic_term_id', $term->id))
            ->count());
        $this->assertDatabaseHas('tahfidz_halaqah_members', [
            'tahfidz_halaqah_id' => $h1->id,
            'student_id' => $student->id,
            'status' => 'moved',
        ]);
    }

    public function test_rejoin_same_halaqah_reactivates_existing_row(): void
    {
        // unique(tahfidz_halaqah_id, student_id) berlaku untuk semua status.
        // Masuk -> keluar -> masuk lagi ke halaqah yang sama harus reaktifasi,
        // bukan insert baru (kalau insert akan tabrakan constraint).
        $term = $this->makeTerm();
        $h1 = $this->makeHalaqah($term, 'Halaqah 1');
        $student = $this->makeStudent('Ahmad', 'N001');

        $page = Livewire::actingAs($this->admin(), 'admin')->test(HalaqahPlacementBoard::class)
            ->set('academicTermId', $term->id);

        $page->call('assignToHalaqah', $student->id, $h1->id);
        $page->call('assignToHalaqah', $student->id, null);   // keluar -> moved
        $page->call('assignToHalaqah', $student->id, $h1->id); // masuk balik

        // Tetap satu baris untuk (h1, student), status aktif, left_at null.
        $this->assertSame(1, TahfidzHalaqahMember::query()
            ->where('tahfidz_halaqah_id', $h1->id)
            ->where('student_id', $student->id)
            ->count());
        $row = TahfidzHalaqahMember::query()
            ->where('tahfidz_halaqah_id', $h1->id)
            ->where('student_id', $student->id)
            ->first();
        $this->assertSame('active', $row->status);
        $this->assertNull($row->left_at);
    }

    public function test_return_to_previous_halaqah_after_moving_reactivates_row(): void
    {
        $term = $this->makeTerm();
        $h1 = $this->makeHalaqah($term, 'Halaqah 1');
        $h2 = $this->makeHalaqah($term, 'Halaqah 2');
        $student = $this->makeStudent('Ahmad', 'N001');

        $page = Livewire::actingAs($this->admin(), 'admin')->test(HalaqahPlacementBoard::class)
            ->set('academicTermId', $term->id);

        $page->call('assignToHalaqah', $student->id, $h1->id);
        $page->call('assignToHalaqah', $student->id, $h2->id); // h1 -> moved, h2 active
        $page->call('assignToHalaqah', $student->id, $h1->id); // balik ke h1

        $active = TahfidzHalaqahMember::query()
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->whereHas('halaqah', fn ($q) => $q->where('academic_term_id', $term->id))
            ->get();
        $this->assertCount(1, $active);
        $this->assertSame($h1->id, (int) $active->first()->tahfidz_halaqah_id);

        // h2 sekarang moved, h1 aktif. Total baris = 2 (satu per halaqah).
        $this->assertSame(2, TahfidzHalaqahMember::query()->where('student_id', $student->id)->count());
        $this->assertDatabaseHas('tahfidz_halaqah_members', [
            'tahfidz_halaqah_id' => $h2->id,
            'student_id' => $student->id,
            'status' => 'moved',
        ]);
    }

    public function test_kepala_sekolah_forbidden_on_halaqah_board(): void
    {
        $this->actingAs($this->userWithRole('kepala_sekolah'), 'admin')
            ->get('/admin/halaqah-placement-board')
            ->assertForbidden();
    }

    public function test_kabag_tahfidz_can_access_halaqah_board(): void
    {
        $this->makeTerm(); // agar mount() menemukan periode aktif

        $this->actingAs($this->userWithRole('kabag_tahfidz'), 'admin')
            ->get('/admin/halaqah-placement-board')
            ->assertOk();
    }

    public static function placementRoles(): array
    {
        return [
            'admin' => ['admin'],
            'kabag diniyyah' => ['kabag_diniyyah'],
            'kabag tahfidz' => ['kabag_tahfidz'],
        ];
    }

    #[DataProvider('placementRoles')]
    public function test_placement_from_dropdown_accepts_same_gender_students_from_different_classes(string $role): void
    {
        $term = $this->makeTerm();
        $halaqah = $this->makeHalaqah($term, 'Halaqoh Campuran Kelas');
        $firstClass = $this->makeClassroomTerm($term, 'Kelas A');
        $secondClass = $this->makeClassroomTerm($term, 'Kelas B');
        $first = $this->makeStudent('Santri Kelas A', 'N100');
        $second = $this->makeStudent('Santri Kelas B', 'N200');
        $girl = $this->makeStudent('Santriwati Kelas A', 'N300', 'female');
        foreach ([[$first, $firstClass], [$second, $secondClass], [$girl, $firstClass]] as [$student, $class]) {
            ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'student_id' => $student->id, 'status' => 'active']);
        }

        $page = Livewire::actingAs($this->userWithRole($role), 'admin')
            ->test(HalaqahPlacementBoard::class)
            ->set('teacherId', $halaqah->teacher_id)->assertSet('halaqahId', $halaqah->id)
            ->set('classroomTermId', $firstClass->id)->assertSee('Santri Kelas A')->assertDontSee('Santriwati Kelas A')->assertDontSee('Santri Kelas B')
            ->set('studentId', $first->id)->call('assignDropdown')->assertHasNoErrors()
            ->set('classroomTermId', $secondClass->id)->assertSee('Santri Kelas B')
            ->set('studentId', $second->id)->call('assignDropdown')->assertHasNoErrors();
        $this->assertSame(2, $halaqah->activeMembers()->count());
        $page->set('classroomTermId', $firstClass->id)->set('studentId', $girl->id)->call('assignDropdown')->assertHasErrors('studentId');
        $this->assertDatabaseMissing('tahfidz_halaqah_members', ['student_id' => $girl->id]);
    }

    #[DataProvider('placementRoles')]
    public function test_drag_uses_the_selected_class_and_rejects_incompatible_targets(string $role): void
    {
        $term = $this->makeTerm();
        $maleHalaqah = $this->makeHalaqah($term, 'Halaqah Laki-laki');
        $femaleHalaqah = $this->makeHalaqah($term, 'Halaqah Perempuan', 'female');
        $firstClass = $this->makeClassroomTerm($term, 'Kelas A');
        $secondClass = $this->makeClassroomTerm($term, 'Kelas B');
        $student = $this->makeStudent('Santri Tarik', 'N090');
        ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $firstClass->id, 'student_id' => $student->id, 'status' => 'active']);
        $page = Livewire::actingAs($this->userWithRole($role), 'admin')
            ->test(HalaqahPlacementBoard::class)->set('mode', 'drag')
            ->set('classroomTermId', $secondClass->id)->assertDontSee('Santri Tarik')
            ->call('assignToHalaqah', $student->id, $maleHalaqah->id)->assertHasErrors('studentId')
            ->set('classroomTermId', $firstClass->id)->assertSee('Santri Tarik')
            ->call('assignToHalaqah', $student->id, $femaleHalaqah->id)->assertHasErrors('studentId');
        $this->assertDatabaseCount('tahfidz_halaqah_members', 0);
        $page->call('assignToHalaqah', $student->id, $maleHalaqah->id)->assertHasNoErrors();
        $this->assertDatabaseHas('tahfidz_halaqah_members', ['student_id' => $student->id, 'tahfidz_halaqah_id' => $maleHalaqah->id, 'status' => 'active']);
    }

    public function test_editing_halaqah_cannot_replace_the_instructor_with_a_different_gender(): void
    {
        $term = $this->makeTerm();
        $halaqah = $this->makeHalaqah($term, 'Halaqoh Laki-laki');
        $student = $this->makeStudent('Santri Aktif', 'N928');
        app(PlacementService::class)->assignHalaqah($term->id, $student->id, $halaqah->id);
        $replacement = Teacher::create(['user_id' => $this->userWithRole('guru')->id,
            'name' => 'Ustadzah Pengganti', 'gender' => 'female', 'status' => 'active']);

        Livewire::actingAs($this->userWithRole('kabag_tahfidz'), 'admin')
            ->test(EditTahfidzHalaqah::class, ['record' => $halaqah->getRouteKey()])
            ->fillForm(['teacher_id' => $replacement->id])
            ->call('save')->assertHasFormErrors(['teacher_id']);

        $this->assertSame($halaqah->teacher_id, $halaqah->fresh()->teacher_id);
        $this->assertSame(1, $halaqah->activeMembers()->count());
    }

    public function test_admin_can_access_class_board_page(): void
    {
        $this->makeTerm();

        $this->actingAs($this->admin(), 'admin')
            ->get('/admin/class-placement-board')
            ->assertOk();
    }
}
