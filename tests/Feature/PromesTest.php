<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\ClassSession;
use App\Models\DiniyyahClassJournal;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahPromes;
use App\Models\DiniyyahSubject;
use App\Models\DiniyyahTeacherAssignment;
use App\Models\DiniyyahTeachingSchedule;
use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use App\Support\SessionTimetable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\Concerns\WithPresentJournalAttendance;
use Tests\TestCase;

class PromesTest extends TestCase
{
    use RefreshDatabase;
    use WithPresentJournalAttendance;

    public function test_shared_plan_and_separate_progress(): void
    {
        foreach (['admin', 'kabag_diniyyah', 'guru', 'wali_santri'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $admin = User::factory()->create(['name' => 'Admin KKM']);
        $admin->assignRole('admin');
        $kabag = User::factory()->create(['name' => 'Kabag Diniyyah']);
        $kabag->assignRole('kabag_diniyyah');
        $school = School::create(['name' => 'Sekolah KKM']);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2026/2027']);
        $term = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => 'Genap', 'semester' => 'genap', 'starts_at' => '2027-01-01', 'ends_at' => '2027-06-30', 'is_active' => true, 'kkm_workflow_enabled' => true]);
        $subject = DiniyyahSubject::create(['code' => 'akidah_kkm', 'name' => 'Akidah Akhlak', 'default_assessment_method' => 'direct_final']);
        $teachers = $subjects = $users = [];
        foreach (['female' => 'Mustawa 1', 'male' => 'M1'] as $gender => $level) {
            $user = User::factory()->create(['name' => $gender === 'female' ? 'Guru Akhwat' : 'Guru Ikhwan']);
            $user->assignRole('guru');
            $teacher = Teacher::create(['user_id' => $user->id, 'name' => $user->name, 'gender' => $gender, 'status' => 'active']);
            $classroom = Classroom::create(['name' => 'Mustawa 1 '.($gender === 'female' ? 'Akhwat' : 'Ikhwan'), 'level_name' => $level, 'gender_group' => $gender, 'is_active' => true]);
            $ct = ClassroomTerm::create(['academic_term_id' => $term->id, 'classroom_id' => $classroom->id, 'name' => $classroom->name, 'status' => 'active']);
            $cs = DiniyyahClassSubject::create(['classroom_term_id' => $ct->id, 'subject_id' => $subject->id, 'assessment_method' => 'direct_final', 'kkm' => 70, 'is_active' => true]);
            DiniyyahTeacherAssignment::create(['diniyyah_class_subject_id' => $cs->id, 'teacher_id' => $teacher->id]);
            $teachers[$gender] = $teacher;
            $subjects[$gender] = $cs;
            $users[$gender] = $user;
        }

        $this->assertCount(16, DiniyyahPromes::calendar(6, $term));
        $this->assertSame('UAS Diniyyah', DiniyyahPromes::calendar(6, $term)[13]['event']);
        $this->assertSame('UAS Diniyyah', DiniyyahPromes::calendar(1, $term)[17]['event']);
        $oldTerm = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => 'Ganjil', 'semester' => 'ganjil', 'starts_at' => '2026-07-01', 'ends_at' => '2026-12-31']);
        $oldRoom = ClassroomTerm::create(['academic_term_id' => $oldTerm->id, 'classroom_id' => $classroom->id, 'name' => 'Lama', 'status' => 'active']);
        $oldCs = DiniyyahClassSubject::create(['classroom_term_id' => $oldRoom->id, 'subject_id' => $subject->id, 'assessment_method' => 'direct_final', 'kkm' => 70, 'is_active' => true]);
        $oldTask = DiniyyahTeacherAssignment::create(['diniyyah_class_subject_id' => $oldCs->id, 'teacher_id' => $teacher->id]);
        $legacy = DiniyyahClassJournal::create(['diniyyah_teacher_assignment_id' => $oldTask->id, 'date' => '2026-10-03', 'session_hour' => '1', 'material' => 'Riwayat', 'jp_count' => 1]);
        $original = $legacy->fresh()->getAttributes();
        $this->withoutVite();
        $url = '/kabag/promes/'.$subjects['male']->id;
        $edit = '/guru/promes/'.$subjects['female']->id;
        $this->actingAs($kabag)->get('/kabag/promes')->assertOk()->assertSee('Akidah Akhlak');
        $this->post($url, ['action' => 'assign', 'teacher_id' => $teachers['male']->id, 'version' => 0])->assertSessionHasNoErrors();
        $data = ['action' => 'submit', 'version' => 1, 'goal' => 'Tujuan', 'jp' => 2, 'weeks' => array_fill(0, 18, ['chapter' => 'Bab', 'material' => 'Akidah'])];
        $this->actingAs($users['female'])->post($edit, $data)->assertForbidden();
        $this->actingAs($users['male'])->get('/guru/promes')->assertOk()->assertSee('Januari');
        $this->post($edit, $data)->assertSessionHasNoErrors();
        $a = $subjects['female']->teacherAssignments()->first();
        $b = $subjects['male']->teacherAssignments()->first();
        $this->assertSame([], DiniyyahPromes::options($a->id));
        $this->actingAs($kabag)->post($url, ['version' => 2, 'action' => 'return', 'note' => 'Perjelas'])->assertSessionHasNoErrors();
        $this->actingAs($users['male'])->get('/guru/promes')->assertSee('Perjelas');
        $this->post($edit, $data)->assertSessionHasErrors('version');
        $data['version'] = 3;
        $this->post($edit, $data)->assertSessionHasNoErrors();
        $this->actingAs($kabag)->post($url, ['version' => 4, 'action' => 'approve'])->assertSessionHasNoErrors();
        $slot = array_key_first(DiniyyahPromes::options($a->id));
        $this->assertNotNull($slot);
        $entry = ['diniyyah_teacher_assignment_id' => $a->id, 'material' => 'Test', 'date' => '2027-01-12', 'session_hour' => '1', 'jp_count' => 1];
        foreach ([null, '999-1'] as $invalid) {
            try {
                DiniyyahClassJournal::create($entry + ['promes_slot' => $invalid]);
                $this->fail();
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('promes_slot', $e->errors());
            }
        }
        $j = DiniyyahClassJournal::create($entry + ['promes_slot' => $slot]);
        $this->assertStringContainsString('1x terlaksana', DiniyyahPromes::options($a->id)[$slot]);
        $this->assertStringContainsString('0x terlaksana', DiniyyahPromes::options($b->id)[$slot]);
        $this->get('/kabag/promes')->assertOk()->assertSee('1x');
        $entry['date'] = '2027-01-13';
        $repeat = DiniyyahClassJournal::create($entry + ['promes_slot' => $slot]);
        $this->assertStringContainsString('2x terlaksana', DiniyyahPromes::options($a->id)[$slot]);
        $this->get('/kabag/promes')->assertSee('2x')->assertSee('7.7%');
        $this->assertSame($original, $legacy->fresh()->getAttributes());
        $this->actingAs($admin, 'admin')->get('/admin/promes')->assertOk()->assertSee('2x');
        $this->travelTo(now()->parse('2027-01-18 12:00'));
        $room = $b->classSubject->classroomTerm;
        SessionTimetable::seedForClassroom($room->classroom);
        $session = ClassSession::where('session_name', '1')->firstOrFail();
        DiniyyahTeachingSchedule::create(['class_session_id' => $session->id, 'diniyyah_teacher_assignment_id' => $b->id, 'day_of_week' => 1]);
        $query = ['classroom_term_id' => $room->id, 'date' => '2027-01-18'];
        $this->actingAs($users['male'], 'web')->get(route('guru.diniyyah-journals.index', $query))->assertOk()->assertSee('0x terlaksana');
        $post = $query + ['session_hour' => '1', 'material' => 'Akidah', 'diniyyah_teacher_assignment_id' => $b->id];
        $this->post(route('guru.diniyyah-journals.store'), $post)->assertSessionHasErrors('promes_slot');
        $this->post(route('guru.diniyyah-journals.store'), $post + ['promes' => [$b->id => $slot]])->assertSessionHas('success');
        $this->assertStringContainsString('1x terlaksana', DiniyyahPromes::options($b->id)[$slot]);
        $repeat->delete();
        $j->delete();
        $this->assertStringContainsString('0x terlaksana', DiniyyahPromes::options($a->id)[$slot]);
    }
}
