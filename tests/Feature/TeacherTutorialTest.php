<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\HomeroomAssignment;
use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TeacherTutorialTest extends TestCase
{
    use RefreshDatabase;

    public function test_printing_tutorial_requires_current_homeroom_assignment(): void
    {
        $guru = User::factory()->create()->assignRole(Role::findOrCreate('guru', 'web'));
        $this->actingAs($guru, 'web')->get('/guru/tutorial')->assertOk()
            ->assertDontSee('Cetak Rapor Griya')->assertDontSee('1MtbJgPGp1NEHc1oVMgbpqVt5uBrgcvdf');
        $this->get('/guru/tutorial?video=1')->assertNotFound();
        $teacher = Teacher::create(['user_id' => $guru->id, 'name' => 'Guru', 'gender' => 'male', 'status' => 'active']);
        $school = School::create(['name' => 'Sekolah']);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2026/2027']);
        $term = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => 'Ganjil', 'semester' => 'ganjil', 'is_active' => true]);
        $class = Classroom::create(['school_id' => $school->id, 'name' => 'Kelas']);
        $room = ClassroomTerm::create(['academic_term_id' => $term->id, 'classroom_id' => $class->id, 'name' => 'Kelas']);
        $assignment = HomeroomAssignment::create(['teacher_id' => $teacher->id, 'classroom_term_id' => $room->id]);
        $this->actingAs($guru->fresh(), 'web')->get('/guru/tutorial?video=1')->assertOk()->assertSee('Cetak Rapor Griya');
        $assignment->update(['ends_at' => now('Asia/Jakarta')->subDay()->toDateString()]);
        $this->get('/guru/tutorial?video=1')->assertNotFound();
        $assignment->update(['ends_at' => null, 'starts_at' => now('Asia/Jakarta')->addDay()->toDateString()]);
        $this->get('/guru/tutorial?video=1')->assertNotFound();
        $assignment->update(['starts_at' => null]);
        $term->update(['is_active' => false]);
        $this->get('/guru/tutorial?video=1')->assertNotFound();
    }

    public function test_only_selected_teachers_see_video_until_admin_changes_access(): void
    {
        $admin = User::factory()->create()->assignRole(Role::findOrCreate('admin', 'web'));
        $teacher = User::factory()->create()->assignRole(Role::findOrCreate('guru', 'web'));
        $other = User::factory()->create()->assignRole('guru');
        $data = ['title' => 'Khusus', 'audience' => 'selected', 'drive_url' => 'https://drive.google.com/file/d/123456789012/view'];
        $this->actingAs($admin, 'admin')->put('/admin/tutorial/1', $data)->assertSessionHasErrors('recipients');
        $this->put('/admin/tutorial/1', $data + ['recipients' => [$admin->id]])->assertSessionHasErrors('recipients');
        $this->put('/admin/tutorial/1', $data + ['recipients' => [$teacher->id]])->assertSessionHasNoErrors();
        $this->get('/admin/tutorial?video=1')->assertOk()->assertSee('Guru tertentu');
        $this->actingAs($teacher, 'web')->get('/guru/tutorial?video=1')->assertOk()->assertSee('123456789012/preview');
        $this->actingAs($other, 'web')->get('/guru/tutorial?video=1')->assertNotFound();
        $this->actingAs($admin, 'admin')->put('/admin/tutorial/1', ['audience' => 'homeroom'] + $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('teacher_tutorial_recipients', 0);
        $this->actingAs($teacher, 'web')->get('/guru/tutorial?video=1')->assertNotFound();
    }

    public function test_admin_publishes_and_teacher_can_only_watch(): void
    {
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('guru', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $guru = User::factory()->create()->assignRole('guru');
        $this->getJson('/guru/tutorial')->assertUnauthorized();
        $this->actingAs($admin, 'admin')->get('/admin/tutorial')->assertOk()
            ->assertSee("Cetak Rapor Griya Qur'an via Aplikasi Edu Griya Qur'an")
            ->assertSee('https://drive.google.com/file/d/1MtbJgPGp1NEHc1oVMgbpqVt5uBrgcvdf/preview');
        $this->delete('/admin/tutorial/1')->assertRedirect();
        $this->get('/admin/tutorial')->assertOk()->assertSee('Belum ada video');
        $file = 'https://drive.google.com/file/d/view123456789';
        $data = ['audience' => 'all', 'title' => 'Cetak rapor', 'drive_url' => $file.'/view?usp=sharing&resourcekey=0-abc'];
        $this->post('/admin/tutorial', ['drive_url' => 'https://drive.google.com.evil.com/file/d/1234567890/view'] + $data)
            ->assertSessionHasErrors('drive_url');
        $this->post('/admin/tutorial', $data)->assertRedirect();
        $this->get('/admin/tutorial')->assertOk()->assertSee('Hapus dari portal');
        $this->actingAs($guru, 'web')->get('/guru/tutorial')->assertOk()->assertSee('Cetak rapor')
            ->assertSee($file.'/preview?resourcekey=0-abc')->assertDontSee('Hapus dari portal')
            ->assertHeaderContains('Content-Security-Policy', 'https://drive.google.com');
        $id = \Illuminate\Support\Facades\DB::table('teacher_tutorials')->value('id');
        $this->actingAs($guru, 'admin')->post('/admin/tutorial', $data)->assertForbidden();
        $this->delete("/admin/tutorial/{$id}")->assertForbidden();
        $this->actingAs($admin, 'admin')->put("/admin/tutorial/{$id}", ['title' => 'Revisi'] + $data)->assertRedirect();
        $this->assertDatabaseHas('teacher_tutorials', ['title' => 'Revisi']);
        $this->put(route('admin.kkm.video.update'), ['youtube_url' => $data['drive_url']])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('diniyyah_kkm_settings', ['youtube_url' => $file.'/view?resourcekey=0-abc']);
        $this->delete("/admin/tutorial/{$id}")->assertRedirect();
        $this->assertDatabaseCount('teacher_tutorials', 0);
    }
}
