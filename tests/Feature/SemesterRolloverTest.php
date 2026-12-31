<?php

namespace Tests\Feature;

use App\Filament\Resources\AcademicTerms\Pages\ListAcademicTerms;
use App\Filament\Resources\ReportCards\Pages\ListReportCards;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\DiniyyahKkmScope;
use App\Models\DiniyyahSubject;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\Student;
use App\Models\TahfidzHalaqah;
use App\Models\Teacher;
use App\Models\User;
use App\Services\SemesterRollover;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SemesterRolloverTest extends TestCase
{
    use RefreshDatabase;

    private AcademicTerm $old;

    private User $admin;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $school = School::create(['name' => 'Sekolah']);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2026/2027']);
        $this->old = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => 'Ganjil', 'semester' => 'ganjil', 'starts_at' => '2026-07-01', 'ends_at' => '2026-12-31', 'is_active' => true]);
        $this->data = ['starts_at' => '2027-01-01', 'ends_at' => '2027-06-30', 'copy' => array_keys(SemesterRollover::OPTIONS), 'confirm' => true];
    }

    public function test_admin_can_reach_the_panel_from_the_application_entry_point(): void
    {
        $this->get(route('app.start'))->assertRedirect(url('/admin'));
    }

    public function test_admin_rollover_and_archive_print(): void
    {
        $old = $this->old;
        $class = Classroom::create(['name' => 'Kelas A', 'level_name' => 'M1']);
        $room = $old->classroomTerms()->create(['classroom_id' => $class->id, 'name' => 'Kelas A']);
        $student = Student::create(['name' => 'Santri Lama', 'gender' => 'male', 'nis' => '001', 'status' => 'active']);
        $enrollment = $old->classEnrollments()->create(['student_id' => $student->id, 'classroom_term_id' => $room->id]);
        $group = TahfidzHalaqah::create(['academic_term_id' => $old->id, 'name' => 'A']);
        $group->members()->create(['student_id' => $student->id, 'class_enrollment_id' => $enrollment->id]);
        $role = Role::findOrCreate('guru', 'web');
        $teacher = Teacher::create(['user_id' => User::factory()->create()->assignRole($role)->id, 'name' => 'Guru', 'gender' => 'male', 'status' => 'active']);
        $room->homeroomAssignments()->create(['teacher_id' => $teacher->id]);
        $subject = DiniyyahSubject::create(['name' => 'Fiqih', 'code' => 'fiqh', 'default_assessment_method' => 'direct_final']);
        $cs = $room->diniyyahClassSubjects()->create(['subject_id' => $subject->id, 'assessment_method' => 'direct_final', 'kkm' => 70]);
        $cs->teacherAssignments()->create(['teacher_id' => $teacher->id]);
        $scope = DiniyyahKkmScope::create(['academic_term_id' => $old->id, 'subject_id' => $subject->id, 'mustawa' => 1]);
        $revision = $scope->revisions()->create(['version' => 1, 'criteria' => ['support' => ['score' => 75]], 'status' => 'approved', 'final_kkm' => 75]);
        $scope->update(['active_revision_id' => $revision->id, 'assigned_teacher_id' => $teacher->id]);
        $card = ReportCard::create(['academic_term_id' => $old->id, 'classroom_term_id' => $room->id, 'class_enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'report_type' => 'diniyyah', 'status' => 'draft', 'total_score' => 85]);
        DB::table('report_cards')->where('id', $card->id)->update(['status' => 'published', 'published_at' => now()]);
        $before = $card->refresh()->getAttributes();
        Livewire::test(ListAcademicTerms::class)->callTableAction('rollover', $old, $this->data)->assertHasNoTableActionErrors();
        $new = AcademicTerm::where('is_active', true)->sole();
        $this->assertSame('genap', $new->semester);
        $this->assertNotNull($old->refresh()->archived_at);
        $next = $new->classroomTerms()->sole();
        $this->assertSame($teacher->id, $next->homeroomAssignments()->sole()->teacher_id);
        $this->assertSame($new->classEnrollments()->sole()->id, TahfidzHalaqah::where('academic_term_id', $new->id)->sole()->members()->sole()->class_enrollment_id);
        $this->assertSame('2027-01-01', $next->diniyyahClassSubjects()->sole()->teacherAssignments()->sole()->starts_at->toDateString());
        $newScope = DiniyyahKkmScope::where('academic_term_id', $new->id)->sole();
        $this->assertNull($newScope->assigned_teacher_id);
        $this->assertSame('draft', $newScope->workingRevision->status);
        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.kkm.bulk.preview', ['academic_term_id' => $new->id, 'gender' => 'previous']));
        $response->assertOk()->assertSee('Guru semester lalu')->assertSee('Guru yang ditugaskan');
        $this->assertSame($teacher->id, $response->viewData('roster')['rows'][0]['previous_id']);
        $this->assertNull($newScope->fresh()->assigned_teacher_id);
        $replacement = Teacher::create(['user_id' => User::factory()->create()->assignRole($role)->id, 'name' => 'Guru Genap', 'gender' => 'male', 'status' => 'active']);
        $newSubject = $next->diniyyahClassSubjects()->sole();
        $newSubject->teacherAssignments()->create(['teacher_id' => $replacement->id]);
        $assigned = app(\App\Services\DiniyyahKkmWorkflow::class)->assign($newSubject, $replacement->id, $this->admin);
        $this->assertSame($replacement->id, $assigned->assigned_teacher_id);
        $this->assertSame($newScope->working_revision_id, $assigned->working_revision_id);
        $this->assertSame(75, $assigned->workingRevision->criteria['support']['score']);
        $this->assertSame($teacher->id, $scope->fresh()->assigned_teacher_id);
        $this->assertDatabaseCount('report_cards', 1);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::withQueryParams(['filters' => ['academic_term_id' => ['value' => $old->id]]])->test(ListReportCards::class)->assertCanSeeTableRecords([$card])->assertTableActionVisible('printArchive', $card);
        $this->get(route('admin.archive.print', $card))->assertOk()->assertSee('Santri Lama');
        $this->assertSame($before, $card->refresh()->getAttributes());
        foreach ([
            fn () => $old->delete(),
            fn () => DB::table('report_cards')->where('id', $card->id)->update(['total_score' => 1]),
            fn () => DB::table('diniyyah_teacher_assignments')->where('diniyyah_class_subject_id', $cs->id)->delete(),
            fn () => $room->homeroomAssignments()->create(['teacher_id' => $teacher->id]),
        ] as $write) {
            try {
                DB::transaction($write);
                $this->fail('Arsip dapat diubah.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('sudah diarsipkan', $e->getMessage());
            }
        }
        $this->expectException(ValidationException::class);
        app(SemesterRollover::class)->run($this->admin, $old->id, $this->data);
    }

    public function test_archive_triggers_resolve_their_owner_columns(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite trigger compilation check');
        }
        $tables = DB::table('sqlite_master')->where('type', 'trigger')->where('name', 'like', 'archive_%')->distinct()->pluck('tbl_name');
        $this->assertGreaterThan(40, $tables->count());
        foreach ($tables as $table) {
            DB::statement("DELETE FROM $table WHERE 1 = 0");
        }
    }

    public function test_existing_genap_cannot_be_overwritten(): void
    {
        AcademicTerm::create(['academic_year_id' => $this->old->academic_year_id, 'name' => 'Genap', 'semester' => 'Semester II']);
        $this->expectException(ValidationException::class);
        app(SemesterRollover::class)->run($this->admin, $this->old->id, $this->data);
    }

    public function test_non_admin_cannot_run_rollover(): void
    {
        $this->expectException(HttpException::class);
        app(SemesterRollover::class)->run(User::factory()->create(), $this->old->id, $this->data);
    }

    public function test_calendar_is_optional_and_shifted_with_new_class_targets(): void
    {
        $school = $this->old->academicYear->school_id;
        $room = $this->old->classroomTerms()->create(['name' => 'A', 'classroom_id' => Classroom::create(['name' => 'A'])->id]);
        $event = $this->old->schoolEvents()->create(['school_id' => $school, 'title' => 'Acara', 'starts_on' => '2026-07-07', 'ends_on' => '2026-07-08']);
        $event->targetClassroomTerms()->attach($room->id);
        $this->old->schoolHolidays()->create(['school_id' => $school, 'holiday_date' => '2026-07-02', 'title' => 'Libur']);
        $new = app(SemesterRollover::class)->run($this->admin, $this->old->id, $this->data);
        $this->assertSame('2027-01-02', $new->schoolHolidays()->sole()->holiday_date->toDateString());
        $this->assertSame('2027-01-08', $new->schoolEvents()->sole()->ends_on->toDateString());
        $this->assertSame($new->classroomTerms()->sole()->id, $new->schoolEvents()->sole()->targetClassroomTerms()->sole()->id);
    }

    public function test_late_failure_rolls_back_archive_and_activation(): void
    {
        $this->old->schoolHolidays()->create(['school_id' => $this->old->academicYear->school_id, 'holiday_date' => '2026-12-31', 'title' => 'Libur']);
        try {
            app(SemesterRollover::class)->run($this->admin, $this->old->id, $this->data);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertStringContainsString('di luar Genap', $e->getMessage());
        }
        $this->assertDatabaseCount('academic_terms', 1);
        $this->assertTrue($this->old->refresh()->is_active);
        $this->assertNull($this->old->archived_at);
    }
}
