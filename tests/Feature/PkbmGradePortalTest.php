<?php

namespace Tests\Feature;

use App\Filament\Resources\PkbmGradeLinks\Pages\CreatePkbmGradeLink;
use App\Filament\Resources\PkbmGradeLinks\Pages\EditPkbmGradeLink;
use App\Filament\Resources\PkbmGradeLinks\PkbmGradeLinkResource;
use App\Http\Middleware\ResetDefaultGuard;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahSubject;
use App\Models\DiniyyahTeacherAssignment;
use App\Models\PkbmGradeLink;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DiniyyahTeacherScoreEditor;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PkbmGradePortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_pin_and_every_grade_url_enforce_the_class_and_subject_allowlist(): void
    {
        $class = $this->classroom('Kelas Lima Hijau');
        $otherClass = $this->classroom('Kelas Lima Biru');
        $allowed = $this->subject($class, 'Matematika');
        $unshared = $this->subject($class, 'IPA');
        $outside = $this->subject($otherClass, 'IPS');
        $link = $this->link($class, [$allowed->id, $outside->id]);
        $otherLink = $this->link($otherClass, [$outside->id]);
        $gradeUrl = route('pkbm.grades', [$link, $allowed->id]);
        $pinUrl = route('pkbm.unlock', $link);

        $this->get($link->publicUrl())->assertOk()->assertSee('PIN akses')
            ->assertDontSee('Kelas Lima Hijau')->assertDontSee('Matematika')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get($gradeUrl)->assertRedirect($link->publicUrl());
        $this->post($pinUrl, ['pin' => '12345678'])->assertUnprocessable()->assertSee('PIN belum cocok')->assertDontSee('12345678');
        $this->post($pinUrl, ['pin' => '04567891'])->assertRedirect($link->publicUrl());
        $this->assertGuest('web');
        $this->assertGuest('admin');
        $this->get($link->publicUrl())->assertOk()->assertSee('Kelas Lima Hijau')->assertSee('Matematika')->assertDontSee('IPA')->assertDontSee('IPS');
        $this->get($gradeUrl)->assertOk()->assertSee('Belum ada santri aktif');
        $this->get(route('pkbm.grades', [$link, $unshared->id]))->assertNotFound();
        $this->get(route('pkbm.grades', [$link, $outside->id]))->assertNotFound();
        $this->get(route('pkbm.grades', [$otherLink, $outside->id]))->assertRedirect($otherLink->publicUrl());
        $this->put($gradeUrl, ['score' => 99])->assertMethodNotAllowed();
        $this->post(route('pkbm.lock', $link))->assertRedirect($link->publicUrl());
        $this->get($gradeUrl)->assertRedirect($link->publicUrl());
    }

    public function test_pin_guesses_are_limited_and_existing_sessions_expire_or_are_revoked(): void
    {
        $class = $this->classroom('Kelas Empat');
        $subject = $this->subject($class, 'Bahasa Indonesia');
        $link = $this->link($class, [$subject->id]);
        $pinUrl = route('pkbm.unlock', $link);
        $gradeUrl = route('pkbm.grades', [$link, $subject->id]);

        for ($i = 0; $i < 5; $i++) {
            $this->post($pinUrl, ['pin' => '99999999'])->assertUnprocessable();
        }
        $this->post($pinUrl, ['pin' => '04567891'])->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->post($pinUrl, ['pin' => '04567891'])->assertRedirect($link->publicUrl());
        $this->get($gradeUrl)->assertOk();

        $link->update(['pin_hash' => Hash::make('98765432')]);
        $this->get($gradeUrl)->assertRedirect($link->publicUrl());
        $this->post($pinUrl, ['pin' => '04567891'])->assertUnprocessable();
        $this->post($pinUrl, ['pin' => '98765432'])->assertRedirect($link->publicUrl());
        $link->update(['enabled' => false]);
        $this->get($gradeUrl)->assertNotFound()->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->post($pinUrl, ['pin' => '98765432'])->assertNotFound();
        $link->update(['enabled' => true]);
        $this->get($gradeUrl)->assertRedirect($link->publicUrl());
        $this->post($pinUrl, ['pin' => '98765432'])->assertRedirect($link->publicUrl());
        $this->travel(4)->hours();
        $this->get($gradeUrl)->assertRedirect($link->publicUrl());
    }

    public function test_existing_grades_are_preserved_and_teacher_updates_appear_on_the_same_tutor_session(): void
    {
        $class = $this->classroom('Kelas Enam');
        $subject = $this->subject($class, 'Matematika');
        $student = Student::create(['name' => 'Santri Uji', 'gender' => 'male', 'nis' => 'IDENTITAS-PRIVAT']);
        $enrollment = $class->enrollments()->create(['academic_term_id' => $class->academic_term_id, 'student_id' => $student->id, 'roll_number' => 7]);
        $teacherUser = $this->user('guru');
        $teacher = Teacher::create(['user_id' => $teacherUser->id, 'name' => 'Guru Uji']);
        DiniyyahTeacherAssignment::create(['teacher_id' => $teacher->id, 'diniyyah_class_subject_id' => $subject->id, 'assignment_role' => 'primary']);
        $set = $subject->assessmentSets()->create(['title' => 'Penilaian Paket A', 'assessment_method' => 'direct_final', 'status' => 'active']);
        $component = $set->components()->create(['code' => 'final', 'name' => 'Ujian Paket A', 'component_group' => 'final', 'is_required' => true]);
        $save = fn ($score, $original) => app(DiniyyahTeacherScoreEditor::class)->save($set, $teacherUser, [[
            'enrollment_id' => $enrollment->id,
            'component_id' => $component->id,
            'score' => $score,
            'original' => $original,
        ]]);
        $save(0, null);
        $before = $this->sourceRows();

        $migration = require database_path('migrations/2026_12_02_120000_create_pkbm_grade_links_table.php');
        $migration->down();
        $migration->up();
        $this->assertSame($before, $this->sourceRows());

        $link = $this->link($class, [$subject->id]);
        $gradeUrl = route('pkbm.grades', [$link, $subject->id]);
        $this->post(route('pkbm.unlock', $link), ['pin' => '04567891'])->assertRedirect($link->publicUrl());
        $this->get($gradeUrl)->assertOk()->assertSee('Ujian Paket A')->assertSee('Santri Uji')->assertSee('0,00')
            ->assertSee('Belum tervalidasi')->assertDontSee('IDENTITAS-PRIVAT');
        $this->assertSame($before, $this->sourceRows());
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => []])->assertUnauthorized();

        $save(89.5, 0);
        $after = $this->sourceRows();
        $this->assertSame('89.50', $set->results()->sole()->final_score);
        $this->get($gradeUrl)->assertOk()->assertSeeInOrder(['Santri Uji', '89,50', '89,50']);
        $this->assertSame($after, $this->sourceRows());
    }

    public function test_only_the_school_admin_can_configure_links_and_foreign_subjects_are_rejected(): void
    {
        $class = $this->classroom('Kelas Tiga');
        $otherClass = $this->classroom('Kelas Dua');
        $allowed = $this->subject($class, 'Matematika');
        $outside = $this->subject($otherClass, 'IPA');

        $this->actingAs($this->user('kabag_diniyyah'), 'admin')->get(PkbmGradeLinkResource::getUrl())->assertForbidden();
        $this->actingAs($this->user('admin'), 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(PkbmGradeLinkResource::getUrl())->assertOk()->assertSee('Buat tautan kelas');

        // Livewire's synthetic mount does not replay the panel's persistent authentication middleware.
        $this->withoutMiddleware(ResetDefaultGuard::class);
        auth()->shouldUse('admin');

        $data = ['classroom_term_id' => $class->id, 'class_subject_ids' => [$allowed->id], 'enabled' => true];
        Livewire::test(CreatePkbmGradeLink::class)
            ->fillForm(array_replace($data, ['class_subject_ids' => [$outside->id], 'pin_hash' => '04567891']))
            ->call('create')->assertHasFormErrors(['class_subject_ids.0' => 'in']);
        $this->assertDatabaseCount('pkbm_grade_links', 0);

        Livewire::test(CreatePkbmGradeLink::class)
            ->fillForm($data + ['pin_hash' => '04567891'])
            ->call('create')->assertHasNoFormErrors()->assertRedirect();
        $link = PkbmGradeLink::sole();
        $hash = $link->pin_hash;
        $this->assertTrue(Hash::check('04567891', $hash));
        $listing = $this->get(PkbmGradeLinkResource::getUrl())->assertOk();
        $this->assertStringContainsString('Salin tautan', $listing->getContent());
        $this->assertStringContainsString($link->token, $listing->getContent());
        $this->assertStringNotContainsString($hash, $listing->getContent());
        Livewire::test(CreatePkbmGradeLink::class)
            ->fillForm($data + ['pin_hash' => '04567891'])
            ->call('create')->assertHasFormErrors(['classroom_term_id']);
        Livewire::test(EditPkbmGradeLink::class, ['record' => $link->getRouteKey()])
            ->assertFormSet(['pin_hash' => null])
            ->fillForm(['enabled' => false])
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame($hash, $link->fresh()->pin_hash);
        $this->assertFalse($link->fresh()->enabled);
        $this->assertSame($link->publicUrl(), $link->fresh()->publicUrl());
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

        return $user;
    }

    private function classroom(string $name): ClassroomTerm
    {
        $school = School::firstOrCreate(['name' => 'Sekolah Pengujian PKBM']);
        $year = AcademicYear::firstOrCreate(['school_id' => $school->id, 'name' => '2026/2027']);
        $term = AcademicTerm::firstOrCreate(['academic_year_id' => $year->id, 'name' => 'Ganjil', 'semester' => 'ganjil']);
        $class = Classroom::create(['name' => $name]);

        return ClassroomTerm::create(['academic_term_id' => $term->id, 'classroom_id' => $class->id, 'name' => $name]);
    }

    private function subject(ClassroomTerm $class, string $name): DiniyyahClassSubject
    {
        $subject = DiniyyahSubject::firstOrCreate(['code' => str($name)->slug('-')->value()], ['name' => $name]);

        return $class->diniyyahClassSubjects()->create(['subject_id' => $subject->id, 'assessment_method' => 'direct_final']);
    }

    private function link(ClassroomTerm $class, array $ids): PkbmGradeLink
    {
        return PkbmGradeLink::create([
            'classroom_term_id' => $class->id,
            'class_subject_ids' => $ids,
            'pin_hash' => Hash::make('04567891'),
            'enabled' => true,
        ]);
    }

    private function sourceRows(): array
    {
        $tables = ['classroom_terms', 'class_enrollments', 'students', 'diniyyah_class_subjects', 'diniyyah_assessment_sets', 'diniyyah_score_components', 'diniyyah_scores', 'diniyyah_assessment_results', 'report_cards', 'diniyyah_ledger_snapshots', 'score_change_logs'];

        return array_map(fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all(), $tables);
    }
}
