<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassEnrollment;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentResult;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahKkmRevision;
use App\Models\DiniyyahKkmScope;
use App\Models\DiniyyahKkmSetting;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\DiniyyahSubject;
use App\Models\DiniyyahTeacherAssignment;
use App\Models\PanelNotification;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DiniyyahKkmAccess;
use App\Services\DiniyyahKkmCalculator;
use App\Services\DiniyyahKkmDeletion;
use App\Services\DiniyyahKkmExportService;
use App\Services\DiniyyahKkmPolicyRollout;
use App\Services\DiniyyahKkmWorkflow;
use App\Services\DiniyyahLedgerGenerator;
use App\Services\DiniyyahLedgerWorkflow;
use App\Services\ReportCardGenerator;
use App\Services\ReportCardWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DiniyyahKkmTest extends TestCase
{
    use RefreshDatabase;

    private function context(): array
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
        $term = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => 'Ganjil', 'semester' => 'ganjil', 'starts_at' => '2026-07-01', 'ends_at' => '2026-12-31', 'is_active' => true, 'kkm_workflow_enabled' => true]);
        $subject = DiniyyahSubject::create(['code' => 'akidah_kkm', 'name' => 'Akidah Akhlak', 'default_assessment_method' => 'direct_final']);
        $teachers = $subjects = $users = [];
        foreach (['female' => 'Mustawa 1', 'male' => 'M1'] as $gender => $level) {
            $user = User::factory()->create(['name' => $gender === 'female' ? 'Guru Akhwat' : 'Guru Ikhwan']);
            $user->assignRole('guru');
            $teacher = Teacher::create(['user_id' => $user->id, 'name' => $user->name, 'gender' => $gender, 'status' => 'active']);
            $classroom = Classroom::create(['name' => 'M1 '.$gender, 'level_name' => $level, 'gender_group' => $gender, 'is_active' => true]);
            $ct = ClassroomTerm::create(['academic_term_id' => $term->id, 'classroom_id' => $classroom->id, 'name' => $classroom->name, 'status' => 'active']);
            $cs = DiniyyahClassSubject::create(['classroom_term_id' => $ct->id, 'subject_id' => $subject->id, 'assessment_method' => 'direct_final', 'kkm' => 70, 'is_active' => true]);
            DiniyyahTeacherAssignment::create(['diniyyah_class_subject_id' => $cs->id, 'teacher_id' => $teacher->id]);
            $teachers[$gender] = $teacher;
            $subjects[$gender] = $cs;
            $users[$gender] = $user;
        }
        $scope = app(DiniyyahKkmWorkflow::class)->assign($subjects['female'], $teachers['female']->id, $admin);

        return compact('admin', 'kabag', 'term', 'subject', 'teachers', 'subjects', 'users', 'scope');
    }

    private function input(int $score = 75): array
    {
        return array_fill_keys(array_keys(DiniyyahKkmCalculator::CRITERIA), ['score' => $score, 'reason' => 'Pertimbangan guru berdasarkan kondisi pembelajaran.']);
    }

    private function submitted(array $c, int $score = 75): DiniyyahKkmRevision
    {
        $workflow = app(DiniyyahKkmWorkflow::class);
        $revision = $workflow->startRevision($c['scope']->fresh(), $c['users']['female']);

        return $workflow->save($revision, $this->input($score), $c['users']['female'], $revision->lock_version, true);
    }

    private function approved(array $c, int $score = 75): DiniyyahKkmRevision
    {
        $revision = $this->submitted($c, $score);
        app(DiniyyahKkmWorkflow::class)->review($revision, $c['kabag'], $revision->lock_version, true);

        return $revision->fresh();
    }

    public static function bands(): array
    {
        return [[60, 'Tinggi', 'Kurang Mendukung', 'Rendah'], [65, 'Tinggi', 'Kurang Mendukung', 'Rendah'], [66, 'Sedang', 'Cukup Mendukung', 'Sedang'], [79, 'Sedang', 'Cukup Mendukung', 'Sedang'], [80, 'Rendah', 'Sangat Mendukung', 'Tinggi'], [100, 'Rendah', 'Sangat Mendukung', 'Tinggi']];
    }

    #[DataProvider('bands')]
    public function test_category_boundaries(int $score, string $complexity, string $support, string $intake): void
    {
        $result = app(DiniyyahKkmCalculator::class)->calculate($this->input($score), true);
        $this->assertSame($complexity, $result['criteria']['complexity']['category']);
        $this->assertSame($support, $result['criteria']['support']['category']);
        $this->assertSame($intake, $result['criteria']['intake']['category']);
        $this->assertEquals($score, $result['average']);
    }

    public static function finalKkmBands(): array
    {
        return [
            'minimum' => [[60, 60, 60], 60, 65],
            'below lower boundary' => [[70, 70, 69], 209 / 3, 65],
            'lower boundary' => [[70, 70, 70], 70, 70],
            'middle band' => [[70, 75, 74], 73, 70],
            'below upper boundary' => [[75, 75, 74], 224 / 3, 70],
            'upper boundary' => [[80, 75, 70], 75, 75],
            'above upper boundary' => [[80, 90, 100], 90, 75],
            'maximum' => [[100, 100, 100], 100, 75],
        ];
    }

    #[DataProvider('finalKkmBands')]
    public function test_final_kkm_uses_the_unrounded_average(array $scores, float $average, int $kkm): void
    {
        $input = $this->input();
        foreach (array_keys(DiniyyahKkmCalculator::CRITERIA) as $index => $key) {
            $input[$key]['score'] = $scores[$index];
        }
        $result = app(DiniyyahKkmCalculator::class)->calculate($input, true);
        $this->assertEqualsWithDelta($average, $result['average'], 0.00001);
        $this->assertSame($kkm, $result['final_kkm']);
        $this->assertSame(DiniyyahKkmCalculator::POLICY, $result['criteria']['calculation_policy']);
    }

    public function test_banded_calculation_and_incomplete_draft(): void
    {
        $calculator = app(DiniyyahKkmCalculator::class);
        $input = $this->input(65);
        $input['intake']['score'] = 75;
        $this->assertSame(65, $calculator->calculate($input, true)['final_kkm']);
        $this->assertNull($calculator->calculate([])['final_kkm']);
    }

    public static function invalidInputs(): array
    {
        return [[59], [101], [65.5], ['abc'], [null]];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_inputs_cannot_be_submitted(mixed $score): void
    {
        $input = $this->input();
        $input['complexity']['score'] = $score;
        $this->expectException(ValidationException::class);
        app(DiniyyahKkmCalculator::class)->calculate($input, true);
    }

    public function test_reason_is_required_and_client_categories_are_ignored(): void
    {
        $input = $this->input();
        $input['complexity']['category'] = 'FAKE';
        $this->assertSame('Sedang', app(DiniyyahKkmCalculator::class)->calculate($input, true)['criteria']['complexity']['category']);
        $input['support']['reason'] = '   ';
        $this->expectException(ValidationException::class);
        app(DiniyyahKkmCalculator::class)->calculate($input, true);
    }

    public function test_akhwat_author_and_ikhwan_reader_across_approval_and_exports(): void
    {
        $c = $this->context();
        $revision = $this->submitted($c);
        $this->actingAs($c['users']['male'], 'web')->get(route('guru.kkm.show', $c['scope']))->assertForbidden();
        $this->get(route('guru.kkm.export', [$revision, 'xlsx']))->assertForbidden();
        $this->put(route('guru.kkm.save', $revision), ['action' => 'save', 'lock_version' => $revision->lock_version, 'criteria' => $this->input()])->assertForbidden();
        app(DiniyyahKkmWorkflow::class)->review($revision, $c['kabag'], $revision->lock_version, true);
        $this->get(route('guru.kkm.show', $c['scope']))->assertOk()->assertSee('75')->assertDontSee('Ajukan untuk ACC');
        $this->get(route('guru.kkm.export', [$revision, 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $pdf = $this->get(route('guru.kkm.export', [$revision, 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->qa('approved.pdf', $pdf->getContent());
        $this->qa('approved.xlsx', $this->get(route('guru.kkm.export', [$revision, 'xlsx']))->getContent());
        $this->qa('reader.html', $this->get(route('guru.kkm.show', $c['scope']))->getContent());
        foreach ($c['subjects'] as $cs) {
            $this->assertSame('75.00', $cs->fresh()->kkm);
            $this->assertSame($revision->id, $cs->fresh()->kkm_revision_id);
        }
        $this->assertDatabaseHas('panel_notifications', ['user_id' => $c['users']['male']->id, 'notification_type' => 'kkm_approved']);
    }

    public function test_admin_can_review_and_teachers_of_other_subjects_cannot_see_official_kkm(): void
    {
        $c = $this->context();
        $otherSubject = DiniyyahSubject::create(['code' => 'fiqih_reader', 'name' => 'Fiqih']);
        $otherClassSubject = DiniyyahClassSubject::create(['classroom_term_id' => $c['subjects']['male']->classroom_term_id, 'subject_id' => $otherSubject->id, 'assessment_method' => 'direct_final', 'is_active' => true]);
        $reader = User::factory()->create();
        $reader->assignRole('guru');
        $teacher = Teacher::create(['user_id' => $reader->id, 'name' => 'Guru Fiqih', 'status' => 'active']);
        DiniyyahTeacherAssignment::create(['diniyyah_class_subject_id' => $otherClassSubject->id, 'teacher_id' => $teacher->id]);

        $this->actingAs($c['users']['female'], 'web')->post(route('guru.kkm.start', $c['scope']))->assertRedirect();
        $revision = $c['scope']->fresh()->workingRevision;
        $this->put(route('guru.kkm.save', $revision), ['action' => 'submit', 'lock_version' => $revision->lock_version, 'criteria' => $this->input(78)])->assertRedirect()->assertSessionHasNoErrors();
        $revision->refresh();
        $this->actingAs($reader, 'web')->get(route('guru.kkm.show', $c['scope']))->assertForbidden();
        $this->actingAs($c['kabag'], 'web')->get(route('kabag.kkm.show', $c['scope']))->assertOk()->assertSee('Setujui KKM');
        $this->actingAs($c['admin'], 'admin')->get(route('admin.kkm.show', $c['scope']))->assertOk()->assertSee('Setujui KKM');
        $this->post(route('admin.kkm.review', $revision), ['decision' => 'approve', 'lock_version' => $revision->lock_version])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($c['admin']->id, $revision->fresh()->reviewed_by);
        $this->actingAs($reader, 'web')->get(route('guru.kkm.index'))->assertOk()->assertDontSee('Akidah Akhlak');
        $this->get(route('guru.kkm.show', $c['scope']))->assertForbidden();
        $this->get(route('guru.kkm.export', [$revision, 'xlsx']))->assertForbidden();
        $this->get(route('guru.kkm.export', [$revision, 'pdf']))->assertForbidden();
        $recap = $this->get(route('guru.kkm.recap', ['format' => 'xlsx', 'academic_term_id' => $c['term']->id, 'mustawa' => 1]))->assertOk();
        $this->assertNull($this->readRecapKkm($recap->getContent()));
        $this->post(route('guru.kkm.start', $c['scope']))->assertForbidden();
        $this->assertDatabaseMissing('panel_notifications', ['user_id' => $reader->id, 'notification_type' => 'kkm_approved']);
        $this->assertNull($otherClassSubject->fresh()->kkm);
        foreach ($c['subjects'] as $subject) {
            $this->assertSame('75.00', $subject->fresh()->kkm);
        }
    }

    public function test_author_and_management_pages_render_and_guards_stay_separate(): void
    {
        $c = $this->context();
        $this->actingAs($c['users']['female'], 'web')->get(route('guru.kkm.index'))->assertOk()->assertSee('Akidah Akhlak');
        $this->get(route('guru.kkm.show', $c['scope']))->assertOk()->assertSee('Mulai menyusun KKM');
        $this->post(route('guru.kkm.start', $c['scope']))->assertRedirect();
        $this->get(route('guru.kkm.show', $c['scope']))->assertOk()->assertSee('Ajukan untuk ACC');
        $this->qa('author.html', $this->get(route('guru.kkm.show', $c['scope']))->getContent());
        $this->get(route('admin.kkm.index'))->assertRedirect();
        $this->actingAs($c['admin'], 'admin')->get(route('admin.kkm.index'))->assertOk()->assertSee('Status KKM')->assertDontSee('name="teacher_id"', false);
        $this->get(route('admin.notifications.feed'))->assertOk();
        $this->get(route('admin.notifications.index'))->assertOk();
    }

    public function test_revision_keeps_old_active_until_acc_and_hides_pending_from_readers(): void
    {
        $c = $this->context();
        $old = $this->approved($c, 70);
        $new = $this->submitted($c, 80);
        $this->assertSame($old->id, $c['scope']->fresh()->active_revision_id);
        $c['users']['male']->assignRole('kabag_diniyyah');
        $this->actingAs($c['users']['male'])->get(route('guru.kkm.show', $c['scope']))->assertOk()->assertDontSee('Menunggu ACC')->assertDontSee('Ubah guru penyusun');
        $this->get(route('guru.kkm.export', [$new, 'pdf']))->assertForbidden();
        $this->get(route('guru.kkm.index', ['status' => 'submitted']))->assertOk()->assertDontSee('Akidah Akhlak');
        $this->get(route('guru.kkm.index', ['status' => 'approved']))->assertOk()->assertSee('Akidah Akhlak');
        $recap = $this->get(route('guru.kkm.recap', ['format' => 'xlsx']))->assertOk();
        $this->assertSame(70, $this->readRecapKkm($recap->getContent()));
        $this->get(route('kabag.kkm.show', $c['scope']))->assertOk()->assertSee('Setujui KKM');
        $this->get(route('kabag.kkm.export', [$new, 'pdf']))->assertOk();
        $this->post('/guru/kkm/versi/'.$new->id.'/review', ['decision' => 'approve', 'lock_version' => $new->lock_version])->assertNotFound();
        $this->post('/guru/kkm/penugasan')->assertStatus(405);
        $this->actingAs($c['users']['female'], 'web')->get(route('guru.kkm.index', ['status' => 'submitted']))->assertOk()->assertSee('Akidah Akhlak');
        $this->get(route('guru.kkm.index', ['status' => 'approved']))->assertOk()->assertDontSee('Akidah Akhlak');
        app(DiniyyahKkmWorkflow::class)->review($new, $c['kabag'], $new->lock_version, true);
        $this->assertSame($new->id, $c['scope']->fresh()->active_revision_id);
        $this->assertSame('superseded', $old->fresh()->status);
        $this->assertSame(2, $new->version);
    }

    public function test_reassignment_invalidates_pending_submission_and_old_author(): void
    {
        $c = $this->context();
        $revision = $this->submitted($c);
        app(DiniyyahKkmWorkflow::class)->assign($c['subjects']['male'], $c['teachers']['male']->id, $c['admin']);
        $this->assertSame('draft', $revision->fresh()->status);
        $this->assertFalse(app(DiniyyahKkmAccess::class)->writes($c['users']['female'], $c['scope']->fresh()));
        $this->expectException(ValidationException::class);
        app(DiniyyahKkmWorkflow::class)->review($revision, $c['kabag'], $revision->lock_version, true);
    }

    public function test_self_approval_is_denied_even_with_kabag_role(): void
    {
        $c = $this->context();
        $revision = $this->submitted($c);
        $c['users']['female']->assignRole('kabag_diniyyah');
        $this->expectException(ValidationException::class);
        app(DiniyyahKkmWorkflow::class)->review($revision, $c['users']['female'], $revision->lock_version, true);
    }

    public function test_request_revision_requires_reason_and_can_be_resubmitted(): void
    {
        $c = $this->context();
        $revision = $this->submitted($c);
        $this->actingAs($c['kabag'], 'web')->post(route('kabag.kkm.review', $revision), ['decision' => 'revise', 'lock_version' => $revision->lock_version])->assertSessionHasErrors('kkm');
        app(DiniyyahKkmWorkflow::class)->review($revision, $c['kabag'], $revision->lock_version, false, 'Lengkapi pertimbangan fasilitas.');
        $this->assertSame('needs_revision', $revision->fresh()->status);
        $revision = $revision->fresh();
        $new = app(DiniyyahKkmWorkflow::class)->save($revision, $this->input(80), $c['users']['female'], $revision->lock_version, true);
        $this->assertSame('submitted', $new->status);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'kkm', 'event' => 'revision_requested']);
    }

    public function test_double_approval_is_rejected_without_duplicate_notifications(): void
    {
        $c = $this->context();
        $revision = $this->submitted($c);
        $version = $revision->lock_version;
        app(DiniyyahKkmWorkflow::class)->review($revision, $c['kabag'], $version, true);
        $count = PanelNotification::where('notification_type', 'kkm_approved')->count();
        try {
            app(DiniyyahKkmWorkflow::class)->review($revision, $c['kabag'], $version, true);
            $this->fail('ACC ganda harus ditolak.');
        } catch (ValidationException) {
        }
        $this->assertSame($count, PanelNotification::where('notification_type', 'kkm_approved')->count());
    }

    public function test_locked_ledger_blocks_acc_and_preserves_history(): void
    {
        $c = $this->context();
        $revision = $this->submitted($c);
        DiniyyahLedgerSnapshot::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['subjects']['male']->classroom_term_id, 'title' => 'Leger historis', 'status' => 'locked']);
        $this->expectException(ValidationException::class);
        app(DiniyyahKkmWorkflow::class)->review($revision, $c['kabag'], $revision->lock_version, true);
    }

    public function test_old_kkm_cannot_bypass_approval_or_locking_ledger(): void
    {
        $c = $this->context();
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['male']->id, 'title' => 'Akidah', 'assessment_method' => 'direct_final', 'kkm' => 99, 'status' => 'validated']);
        $this->assertNull($set->kkm);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($set->classSubject->classroomTerm);
        $this->assertContains('kkm_not_approved', array_column($snapshot->snapshot_data['issues'], 'code'));
        $this->expectException(ValidationException::class);
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['admin']);
    }

    public function test_acc_updates_pass_status_without_modifying_final_score_and_marks_ledger_stale(): void
    {
        $c = $this->context();
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['male']->id, 'title' => 'Akidah', 'assessment_method' => 'direct_final', 'status' => 'validated']);
        $student = Student::create(['name' => 'Santri KKM', 'gender' => 'male', 'nis' => 'KKM1']);
        $enrollment = ClassEnrollment::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $set->classSubject->classroom_term_id, 'student_id' => $student->id, 'status' => 'active']);
        $result = DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $set->id, 'class_enrollment_id' => $enrollment->id, 'final_score' => 72, 'is_complete' => true]);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($set->classSubject->classroomTerm);
        $revision = $this->approved($c, 70);
        $this->assertTrue($result->fresh()->is_passed);
        $this->assertSame('72.00', $result->fresh()->final_score);
        $this->assertSame($revision->id, $result->fresh()->kkm_revision_id);
        $this->assertSame('submitted', $set->fresh()->status);
        $this->assertTrue($snapshot->fresh()->snapshot_data['kkm_stale']);
        $set->refresh()->forceFill(['status' => 'validated', 'sent_to_homeroom_at' => now()])->save();
        $this->approved($c, 80);
        $this->assertFalse($result->fresh()->is_passed);
        $this->assertSame('72.00', $result->fresh()->final_score);
        $this->assertSame('validated', $set->fresh()->status);
        $this->assertNotNull($set->fresh()->sent_to_homeroom_at);
    }

    public function test_kkm_can_be_approved_after_diniyyah_grades_are_sealed_without_changing_them(): void
    {
        $context = $this->context();
        $subject = $context['subjects']['male'];
        $classroom = $subject->classroomTerm;
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $subject->id,
            'title' => 'Akidah', 'assessment_method' => 'direct_final', 'status' => 'active']);
        $student = Student::create(['name' => 'Santri Kunci KKM', 'gender' => 'male', 'nis' => 'KKM-SEAL', 'status' => 'active']);
        $enrollment = $classroom->enrollments()->create(['academic_term_id' => $context['term']->id, 'student_id' => $student->id, 'status' => 'active']);
        $set->results()->create(['class_enrollment_id' => $enrollment->id, 'final_score' => 72, 'is_complete' => true]);

        $ledger = app(DiniyyahLedgerWorkflow::class)->sealDiniyyah($classroom, $context['users']['male']);
        $this->assertTrue($ledger->diniyyahIsLocked());
        $this->assertSame('draft', $ledger->status);
        $this->assertContains('kkm_not_approved', array_column($ledger->snapshot_data['issues'], 'code'));

        $revision = $this->approved($context, 75);
        $refreshed = app(DiniyyahLedgerGenerator::class)->generate($classroom, null, true);
        $this->assertSame($ledger->snapshot_data['diniyyah_sealed_scores'], $refreshed->snapshot_data['diniyyah_sealed_scores']);
        $this->assertSame($revision->id, collect($refreshed->snapshot_data['columns'])->firstWhere('assessment_set_id', $set->id)['kkm_revision_id']);
        $this->assertSame('72.00', $refreshed->rows()->sole()->cells()->where('source_id', $set->id)
            ->where('source_type', 'diniyyah_assessment_set')->sole()->value_numeric);
    }

    public function test_new_parallel_class_inherits_approved_kkm_and_import_cannot_override(): void
    {
        $c = $this->context();
        $revision = $this->approved($c);
        $classroom = Classroom::create(['name' => 'M1 paralel', 'level_name' => 'mustawa 1', 'gender_group' => 'male']);
        $ct = ClassroomTerm::create(['academic_term_id' => $c['term']->id, 'classroom_id' => $classroom->id, 'name' => 'Paralel']);
        $cs = DiniyyahClassSubject::create(['classroom_term_id' => $ct->id, 'subject_id' => $c['subject']->id, 'assessment_method' => 'weighted', 'kkm' => 99]);
        $this->assertSame('75.00', $cs->kkm);
        $this->assertSame($revision->id, $cs->kkm_revision_id);
        $cs->update(['kkm' => 99]);
        $this->assertSame('75.00', $cs->fresh()->kkm);
    }

    public function test_other_subject_level_and_semester_do_not_inherit(): void
    {
        $c = $this->context();
        $this->approved($c);
        foreach ([['mustawa' => 2], ['subject' => true], ['term' => true]] as $variant) {
            $term = isset($variant['term']) ? AcademicTerm::create(['academic_year_id' => $c['term']->academic_year_id, 'name' => 'Genap', 'semester' => 'genap', 'kkm_workflow_enabled' => true]) : $c['term'];
            $subject = isset($variant['subject']) ? DiniyyahSubject::create(['code' => 'fiqih-kkm', 'name' => 'Fiqih', 'default_assessment_method' => 'weighted']) : $c['subject'];
            $classroom = Classroom::create(['name' => 'Kelas lain', 'level_name' => 'Mustawa '.($variant['mustawa'] ?? 1), 'gender_group' => 'male']);
            $ct = ClassroomTerm::create(['academic_term_id' => $term->id, 'classroom_id' => $classroom->id, 'name' => 'Kelas lain']);
            $cs = DiniyyahClassSubject::create(['classroom_term_id' => $ct->id, 'subject_id' => $subject->id, 'assessment_method' => 'weighted', 'kkm' => 99]);
            $this->assertNull($cs->kkm);
        }
    }

    public function test_xlsx_preserves_teacher_text_and_contains_categories_and_formula_description(): void
    {
        $c = $this->context();
        $revision = app(DiniyyahKkmWorkflow::class)->startRevision($c['scope'], $c['users']['female']);
        $input = $this->input(65);
        $input['complexity']['reason'] = '=HYPERLINK("https://example.invalid","x")';
        $revision = app(DiniyyahKkmWorkflow::class)->save($revision, $input, $c['users']['female'], 0);
        $bytes = app(DiniyyahKkmExportService::class)->xlsx(collect([$revision]));
        $path = tempnam(sys_get_temp_dir(), 'kkm-test-');
        try {
            file_put_contents($path, $bytes);
            $workbook = IOFactory::load($path);
            $this->assertSame('s', $workbook->getSheetByName('Pertimbangan')->getCell('I6')->getDataType());
            $this->assertSame($input['complexity']['reason'], $workbook->getSheetByName('Pertimbangan')->getCell('I6')->getValue());
            $this->assertSame('Tinggi', $workbook->getSheetByName('Pertimbangan')->getCell('H6')->getValue());
            $this->assertStringContainsString('BELUM DISETUJUI', $workbook->getActiveSheet()->getCell('E6')->getValue());
            $this->assertSame(65, $workbook->getActiveSheet()->getCell('J6')->getValue());
            $workbook->disconnectWorksheets();
        } finally {
            @unlink($path);
        }
    }

    private function readRecapKkm(string $bytes): mixed
    {
        $path = tempnam(sys_get_temp_dir(), 'kkm-recap-');
        try {
            file_put_contents($path, $bytes);
            $workbook = IOFactory::load($path);
            $value = $workbook->getSheetByName('Rekap KKM')->getCell('J6')->getValue();
            $workbook->disconnectWorksheets();

            return $value;
        } finally {
            @unlink($path);
        }
    }

    public function test_approved_version_is_snapshotted_in_ledger_and_report_card(): void
    {
        $c = $this->context();
        $c['term']->update(['report_issue_date' => '2026-12-20']);
        $revision = $this->approved($c, 75);
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['male']->id, 'title' => 'Akidah Akhlak', 'assessment_method' => 'direct_final', 'status' => 'validated', 'appears_on_ledger' => true, 'appears_on_report' => true]);
        $student = Student::create(['name' => 'Santri Rapor KKM', 'gender' => 'male', 'nis' => 'KKM-RAPOR', 'status' => 'active']);
        $enrollment = ClassEnrollment::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $set->classSubject->classroom_term_id, 'student_id' => $student->id, 'status' => 'active']);
        DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $set->id, 'class_enrollment_id' => $enrollment->id, 'final_score' => 72, 'is_complete' => true, 'kkm' => 75, 'kkm_revision_id' => $revision->id]);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($set->classSubject->classroomTerm);
        $this->assertSame(0, $snapshot->snapshot_data['summary']['blocking_issues']);
        $this->assertSame($revision->id, $snapshot->snapshot_data['columns'][0]['kkm_revision_id']);
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['admin']);
        $snapshot->refresh();
        app(ReportCardGenerator::class)->generateFromLedgerSnapshot($snapshot, $c['admin']->id);
        $report = ReportCard::where('class_enrollment_id', $enrollment->id)->firstOrFail();
        $line = $report->lines()->firstOrFail();
        $this->assertSame('75.00', $line->kkm);
        $this->assertSame($revision->id, $line->kkm_revision_id);
        $this->assertSame('Jayyid', $line->score_letter);
        $this->assertFalse($line->is_passed);
        app(ReportCardWorkflow::class)->lock($report, $c['admin']);
        $this->assertSame('locked', $report->fresh()->status);
        $this->expectException(ValidationException::class);
        app(DiniyyahKkmWorkflow::class)->startRevision($c['scope']->fresh(), $c['users']['female']);
    }

    public function test_stale_browser_cannot_overwrite_a_newer_draft(): void
    {
        $c = $this->context();
        $workflow = app(DiniyyahKkmWorkflow::class);
        $revision = $workflow->startRevision($c['scope'], $c['users']['female']);
        $workflow->save($revision, $this->input(75), $c['users']['female'], 0);
        $this->expectException(ValidationException::class);
        $workflow->save($revision, $this->input(80), $c['users']['female'], 0);
    }

    public function test_admin_and_kabag_notifications_link_to_their_authenticated_portal(): void
    {
        $c = $this->context();
        $c['admin']->assignRole('guru');
        $c['kabag']->assignRole('guru');
        $this->submitted($c);
        $response = $this->actingAs($c['admin'], 'admin')->getJson(route('admin.notifications.feed'))->assertOk();
        $links = collect($response->json('notifications'))->where('type', 'kkm_submitted')->pluck('link_url');
        $this->assertContains(route('admin.kkm.show', $c['scope']), $links);
        $this->post(route('admin.notifications.read-all'))->assertRedirect();
        $this->assertDatabaseHas('panel_notifications', ['user_id' => $c['admin']->id, 'notification_type' => 'kkm_submitted', 'status' => 'read']);
        $response = $this->actingAs($c['kabag'], 'web')->getJson(route('notifications.feed'))->assertOk();
        $links = collect($response->json('notifications'))->where('type', 'kkm_submitted')->pluck('link_url');
        $this->assertContains(route('kabag.kkm.show', $c['scope']), $links);
    }

    public function test_pdf_and_xlsx_handle_long_reasons_without_losing_text(): void
    {
        $c = $this->context();
        $revision = app(DiniyyahKkmWorkflow::class)->startRevision($c['scope'], $c['users']['female']);
        $input = $this->input();
        foreach ($input as &$criterion) {
            $criterion['reason'] = str_repeat('Pertimbangan pembelajaran dan fasilitas kelas. ', 70).'PENUTUP_ALASAN_KKM';
        }
        unset($criterion);
        $revision = app(DiniyyahKkmWorkflow::class)->save($revision, $input, $c['users']['female'], 0);
        $response = $this->actingAs($c['users']['female'])->get(route('guru.kkm.export', [$revision, 'pdf']))->assertOk();
        $this->qa('long-reasons.pdf', $response->getContent());
        $bytes = app(DiniyyahKkmExportService::class)->xlsx(collect([$revision]));
        $this->qa('long-reasons.xlsx', $bytes);
        $path = tempnam(sys_get_temp_dir(), 'kkm-long-');
        try {
            file_put_contents($path, $bytes);
            $workbook = IOFactory::load($path);
            $sheet = $workbook->getSheetByName('Pertimbangan');
            $text = '';
            for ($row = 6; $row <= $sheet->getHighestRow(); $row++) {
                $text .= $sheet->getCell('I'.$row)->getValue();
                $this->assertLessThanOrEqual(150, $sheet->getRowDimension($row)->getRowHeight());
            }
            $this->assertSame(3, substr_count($text, 'PENUTUP_ALASAN_KKM'));
            $workbook->disconnectWorksheets();
        } finally {
            @unlink($path);
        }
    }

    public function test_incomplete_snapshot_cannot_be_locked_even_after_kkm_approval(): void
    {
        $c = $this->context();
        $this->approved($c);
        DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['male']->id, 'title' => 'Akidah', 'assessment_method' => 'direct_final', 'status' => 'validated', 'appears_on_ledger' => true]);
        $snapshot = DiniyyahLedgerSnapshot::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['subjects']['male']->classroom_term_id, 'title' => 'Leger kosong', 'status' => 'draft', 'snapshot_data' => ['summary' => ['blocking_issues' => 0]]]);
        $this->expectException(\DomainException::class);
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['admin']);
    }

    private function legacyApproved(array $c, int $score = 78): DiniyyahKkmRevision
    {
        $revision = $this->approved($c, $score);
        $revision->update(['criteria' => $this->input($score), 'average' => $score, 'final_kkm' => $score]);
        app(DiniyyahKkmWorkflow::class)->synchronize($c['scope']->fresh(), $revision);

        return $revision->fresh();
    }

    private function enrollment(array $c): ClassEnrollment
    {
        $student = Student::create(['name' => 'Santri aturan KKM', 'gender' => 'male', 'nis' => 'KKM-POLICY', 'status' => 'active']);

        return ClassEnrollment::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['subjects']['male']->classroom_term_id, 'student_id' => $student->id, 'status' => 'active']);
    }

    public function test_policy_rollout_versions_legacy_approval_and_updates_pass_status_without_changing_scores(): void
    {
        $c = $this->context();
        $old = $this->legacyApproved($c);
        $before = $old->getAttributes();
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['male']->id, 'title' => 'Akidah', 'assessment_method' => 'direct_final', 'status' => 'validated']);
        $result = DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $set->id, 'class_enrollment_id' => $this->enrollment($c)->id, 'daily_raw_score' => 76, 'exam_raw_score' => 76, 'final_score' => 76, 'kkm' => 78, 'kkm_revision_id' => $old->id, 'is_complete' => true, 'is_passed' => false]);
        $snapshot = DiniyyahLedgerSnapshot::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $set->classSubject->classroom_term_id, 'title' => 'Leger terbuka', 'status' => 'validated', 'snapshot_data' => ['columns' => [['kkm' => 78, 'kkm_revision_id' => $old->id]], 'summary' => ['blocking_issues' => 0]]]);

        (require database_path('migrations/2026_11_12_120000_apply_banded_kkm_policy.php'))->up();

        $active = $c['scope']->fresh()->activeRevision;
        $this->assertNotSame($old->id, $active->id);
        $this->assertSame(2, $active->version);
        $this->assertSame('approved', $active->status);
        $this->assertSame(75, $active->final_kkm);
        $this->assertSame(78.0, $active->average);
        $this->assertSame($old->id, $active->criteria['policy_source_revision_id']);
        $this->assertNull($active->reviewed_by);
        $this->assertSame('Sekolah (penyesuaian aturan KKM)', $active->reviewer_label);
        $this->assertSame('superseded', $old->fresh()->status);
        foreach (['criteria', 'average', 'final_kkm', 'reviewed_by', 'reviewed_at', 'submitted_by', 'submitted_at'] as $key) {
            $this->assertSame($before[$key], $old->fresh()->getAttributes()[$key]);
        }
        foreach ($c['subjects'] as $subject) {
            $this->assertSame('75.00', $subject->fresh()->kkm);
            $this->assertSame($active->id, $subject->fresh()->kkm_revision_id);
        }
        $this->assertSame('75.00', $set->fresh()->kkm);
        $this->assertSame('submitted', $set->fresh()->status);
        $this->assertSame('76.00', $result->fresh()->final_score);
        $this->assertSame('76.00', $result->fresh()->daily_raw_score);
        $this->assertSame('76.00', $result->fresh()->exam_raw_score);
        $this->assertSame($active->id, $result->fresh()->kkm_revision_id);
        $this->assertTrue($result->fresh()->is_passed);
        $this->assertSame('draft', $snapshot->fresh()->status);
        $this->assertTrue($snapshot->fresh()->snapshot_data['kkm_stale']);
        $this->assertSame(78, $snapshot->fresh()->snapshot_data['columns'][0]['kkm']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'kkm', 'event' => 'calculation_policy_applied']);

        app(DiniyyahKkmPolicyRollout::class)->initializeExisting();
        (require database_path('migrations/2026_11_12_120000_apply_banded_kkm_policy.php'))->down();
        $this->assertDatabaseCount('diniyyah_kkm_revisions', 2);
        $this->assertSame(1, $snapshot->fresh()->snapshot_data['summary']['blocking_issues']);
    }

    public function test_policy_rollout_recalculates_pending_work_preserving_submission_and_rejecting_stale_saves(): void
    {
        $c = $this->context();
        $old = $this->legacyApproved($c);
        $working = $this->submitted($c, 74);
        $working->update(['criteria' => $this->input(74), 'final_kkm' => 74]);
        $before = $working->getAttributes();
        $counts = app(DiniyyahKkmPolicyRollout::class)->initializeExisting();
        $this->assertSame(1, $counts['updated_working']);
        $this->assertSame(1, $counts['adjusted_active']);
        $this->assertSame($working->id, $c['scope']->fresh()->working_revision_id);
        $this->assertSame(70, $working->fresh()->final_kkm);
        $this->assertSame(74.0, $working->fresh()->average);
        $this->assertSame($before['lock_version'] + 1, $working->fresh()->lock_version);
        foreach (['status', 'submitted_by', 'submitted_at'] as $key) {
            $this->assertSame($before[$key], $working->fresh()->getAttributes()[$key]);
        }
        $this->assertSame(74, $working->fresh()->criteria['support']['score']);
        $this->assertSame($this->input(74)['support']['reason'], $working->fresh()->criteria['support']['reason']);
        $this->assertSame(3, $c['scope']->fresh()->activeRevision->version);
        $this->assertSame($old->id, $c['scope']->fresh()->activeRevision->criteria['policy_source_revision_id']);
        $this->expectException(ValidationException::class);
        app(DiniyyahKkmWorkflow::class)->review($working, $c['kabag'], $before['lock_version'], true);
    }

    public static function frozenPolicyDocuments(): array
    {
        return [['ledger', 'locked'], ['ledger', 'published'], ['report', 'locked'], ['report', 'published']];
    }

    #[DataProvider('frozenPolicyDocuments')]
    public function test_policy_rollout_preserves_frozen_documents_and_kkm(string $type, string $status): void
    {
        $c = $this->context();
        $old = $this->legacyApproved($c);
        if ($type === 'ledger') {
            $document = DiniyyahLedgerSnapshot::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['subjects']['male']->classroom_term_id, 'title' => 'Dokumen historis', 'status' => $status, 'snapshot_data' => ['columns' => [['kkm' => 78, 'kkm_revision_id' => $old->id]]]]);
        } else {
            $enrollment = $this->enrollment($c);
            $document = ReportCard::withoutEvents(fn () => ReportCard::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $enrollment->classroom_term_id, 'class_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id, 'report_type' => 'diniyyah', 'status' => $status]));
        }
        $before = [$old->getAttributes(), $document->fresh()->getAttributes(), $c['subjects']['male']->fresh()->getAttributes()];
        $counts = app(DiniyyahKkmPolicyRollout::class)->initializeExisting();
        $this->assertSame(1, $counts['skipped_frozen']);
        $this->assertSame($before, [$old->fresh()->getAttributes(), $document->fresh()->getAttributes(), $c['subjects']['male']->fresh()->getAttributes()]);
        $this->assertSame($old->id, $c['scope']->fresh()->active_revision_id);
        $this->assertDatabaseCount('diniyyah_kkm_revisions', 1);
    }

    public function test_policy_rollout_leaves_closed_semesters_unchanged(): void
    {
        $c = $this->context();
        $old = $this->legacyApproved($c);
        $c['term']->update(['is_active' => false, 'ends_at' => today()->subDay()]);
        $before = $old->getAttributes();
        app(DiniyyahKkmPolicyRollout::class)->initializeExisting();
        $this->assertSame($before, $old->fresh()->getAttributes());
        $this->assertSame($old->id, $c['scope']->fresh()->active_revision_id);
        $this->assertDatabaseCount('diniyyah_kkm_revisions', 1);
    }

    public function test_policy_rollout_does_not_invalidate_documents_when_legacy_kkm_already_matches(): void
    {
        $c = $this->context();
        $old = $this->legacyApproved($c, 70);
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['male']->id, 'title' => 'Akidah', 'assessment_method' => 'direct_final', 'status' => 'validated']);
        $counts = app(DiniyyahKkmPolicyRollout::class)->initializeExisting();
        $this->assertSame(0, $counts['adjusted_active']);
        $this->assertSame('validated', $set->fresh()->status);
        $this->assertSame($old->id, $c['scope']->fresh()->active_revision_id);
    }

    public function test_policy_rollout_preserves_invalid_legacy_input_for_manual_review(): void
    {
        $c = $this->context();
        $old = $this->legacyApproved($c);
        $old->update(['criteria' => ['complexity' => ['score' => 78, 'reason' => 'Isian historis tidak lengkap']]]);
        $before = $old->getAttributes();
        $counts = app(DiniyyahKkmPolicyRollout::class)->initializeExisting();
        $this->assertSame(1, $counts['skipped_invalid']);
        $this->assertSame($before, $old->fresh()->getAttributes());
        $this->assertDatabaseCount('diniyyah_kkm_revisions', 1);
    }

    public function test_policy_rollout_keeps_incomplete_drafts_incomplete(): void
    {
        $c = $this->context();
        $working = $c['scope']->revisions()->create(['version' => 1, 'criteria' => ['complexity' => ['score' => 69, 'reason' => 'Alasan kompleksitas']]]);
        $c['scope']->update(['working_revision_id' => $working->id]);
        $counts = app(DiniyyahKkmPolicyRollout::class)->initializeExisting();
        $this->assertSame(1, $counts['updated_working']);
        $this->assertSame('draft', $working->fresh()->status);
        $this->assertNull($working->fresh()->average);
        $this->assertNull($working->fresh()->final_kkm);
        $this->assertSame('Alasan kompleksitas', $working->fresh()->criteria['complexity']['reason']);
        $this->assertNull($c['scope']->fresh()->active_revision_id);
    }

    public function test_legacy_exports_describe_the_original_rule_and_new_exports_describe_the_bands(): void
    {
        $c = $this->context();
        $old = $this->legacyApproved($c);
        app(DiniyyahKkmPolicyRollout::class)->initializeExisting();
        $active = $c['scope']->fresh()->activeRevision;
        $oldHtml = view('kkm.pdf', ['revisions' => collect([$old->fresh()]), 'criteriaLabels' => DiniyyahKkmCalculator::CRITERIA])->render();
        $newHtml = view('kkm.pdf', ['revisions' => collect([$active]), 'criteriaLabels' => DiniyyahKkmCalculator::CRITERIA])->render();
        $this->assertStringContainsString('Versi aturan lama', $oldHtml);
        $this->assertStringContainsString('Ketentuan KKM:', $newHtml);
        $this->assertStringContainsString('Sekolah (penyesuaian aturan KKM)', $newHtml);
        $this->assertSame(75, $this->readRecapKkm(app(DiniyyahKkmExportService::class)->xlsx(collect([$active]))));
        $this->assertSame(78, $this->readRecapKkm(app(DiniyyahKkmExportService::class)->xlsx(collect([$old]))));
    }

    private function deletionToken(array $c): array
    {
        $scope = $c['scope']->fresh();

        return ['confirmation_token' => app(DiniyyahKkmDeletion::class)->token($scope, $scope->revisions()->get())];
    }

    public function test_only_admin_can_see_and_use_kkm_deletion(): void
    {
        $c = $this->context();
        $revision = $this->approved($c);
        $this->actingAs($c['users']['female'], 'web')->get(route('guru.kkm.show', $c['scope']))->assertOk()->assertDontSee('Hapus KKM')->assertDontSee('Hapus versi');
        $this->actingAs($c['kabag'], 'web')->get(route('kabag.kkm.show', $c['scope']))->assertOk()->assertDontSee('Hapus KKM')->assertDontSee('Hapus versi');
        foreach ([$c['kabag'], $c['users']['female']] as $user) {
            $this->actingAs($user, 'admin')->delete(route('admin.kkm.destroy', $c['scope']), $this->deletionToken($c))->assertForbidden();
            $this->delete(route('admin.kkm.revision.destroy', $revision), $this->deletionToken($c))->assertForbidden();
        }
        $page = $this->actingAs($c['admin'], 'admin')->get(route('admin.kkm.show', $c['scope']))->assertOk()->assertSee('Hapus KKM &amp; seluruh riwayat', false)->assertSee('Hapus versi 1');
        $this->qa('admin-cleanup.html', $page->getContent());
        $this->assertSame($revision->id, $c['scope']->fresh()->active_revision_id);
    }

    public function test_admin_can_clear_test_kkm_and_restart_without_removing_assignments_or_scores(): void
    {
        $c = $this->context();
        $old = $this->approved($c, 70);
        $active = $this->approved($c, 75);
        $working = $this->submitted($c, 80);
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['male']->id, 'title' => 'Nilai asli tetap disimpan', 'assessment_method' => 'direct_final', 'status' => 'validated']);
        $draftSet = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['female']->id, 'title' => 'Penilaian draf', 'assessment_method' => 'direct_final', 'status' => 'draft']);
        $enrollment = $this->enrollment($c);
        $result = DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $set->id, 'class_enrollment_id' => $enrollment->id, 'final_score' => 80, 'daily_raw_score' => 81, 'exam_raw_score' => 79, 'kkm' => 75, 'kkm_revision_id' => $active->id, 'is_complete' => true, 'is_passed' => true]);
        $snapshot = DiniyyahLedgerSnapshot::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $enrollment->classroom_term_id, 'title' => 'Leger terbuka', 'status' => 'validated', 'snapshot_data' => ['columns' => [['kkm' => 75, 'kkm_revision_id' => $active->id, 'assessment_set_id' => $set->id]], 'summary' => ['blocking_issues' => 0]]]);
        $report = ReportCard::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $enrollment->classroom_term_id, 'class_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id, 'report_type' => 'diniyyah', 'status' => 'draft']);
        $line = $report->lines()->create(['line_type' => 'subject', 'source_type' => 'diniyyah_assessment_set', 'source_id' => $set->id, 'subject_name' => 'Akidah', 'kkm' => 75, 'kkm_revision_id' => $active->id, 'score_numeric' => 80, 'is_passed' => true]);
        $otherSubject = DiniyyahSubject::create(['code' => 'fiqih_reset', 'name' => 'Fiqih']);
        $otherScope = DiniyyahKkmScope::create(['academic_term_id' => $c['term']->id, 'subject_id' => $otherSubject->id, 'mustawa' => 1]);
        $otherRevision = $otherScope->revisions()->create(['version' => 1, 'status' => 'approved', 'final_kkm' => 70]);
        $otherScope->update(['active_revision_id' => $otherRevision->id]);
        $otherClassSubject = DiniyyahClassSubject::create(['classroom_term_id' => $enrollment->classroom_term_id, 'subject_id' => $otherSubject->id, 'assessment_method' => 'direct_final']);
        $otherBefore = $otherClassSubject->fresh()->getAttributes();

        $this->actingAs($c['admin'], 'admin')->delete(route('admin.kkm.destroy', $c['scope']), $this->deletionToken($c))->assertRedirect(route('admin.kkm.show', $c['scope']))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('diniyyah_kkm_revisions', ['id' => $old->id]);
        $this->assertDatabaseMissing('diniyyah_kkm_revisions', ['id' => $active->id]);
        $this->assertDatabaseMissing('diniyyah_kkm_revisions', ['id' => $working->id]);
        $scope = $c['scope']->fresh();
        $this->assertNull($scope->active_revision_id);
        $this->assertNull($scope->working_revision_id);
        $this->assertSame($c['teachers']['female']->id, $scope->assigned_teacher_id);
        $this->assertDatabaseCount('diniyyah_teacher_assignments', 2);
        $this->assertSame($otherBefore, $otherClassSubject->fresh()->getAttributes());
        $this->assertSame($otherRevision->id, $otherScope->fresh()->active_revision_id);
        foreach ($c['subjects'] as $subject) {
            $this->assertNull($subject->fresh()->kkm);
            $this->assertNull($subject->fresh()->kkm_revision_id);
        }
        $this->assertSame('submitted', $set->fresh()->status);
        $this->assertSame('draft', $draftSet->fresh()->status);
        $this->assertSame('80.00', $result->fresh()->final_score);
        $this->assertSame('81.00', $result->fresh()->daily_raw_score);
        $this->assertSame('79.00', $result->fresh()->exam_raw_score);
        $this->assertTrue($result->fresh()->is_complete);
        $this->assertNull($result->fresh()->kkm);
        $this->assertNull($result->fresh()->kkm_revision_id);
        $this->assertFalse($result->fresh()->is_passed);
        $this->assertSame('80.00', $line->fresh()->score_numeric);
        $this->assertNull($line->fresh()->kkm_revision_id);
        $this->assertSame('draft', $snapshot->fresh()->status);
        $this->assertTrue($snapshot->fresh()->snapshot_data['kkm_stale']);
        $this->assertNull($snapshot->fresh()->snapshot_data['columns'][0]['kkm_revision_id']);
        $this->assertSame(0, PanelNotification::whereIn('notification_type', ['kkm_submitted', 'kkm_approved'])->whereNull('archived_at')->count());
        $this->assertGreaterThan(0, PanelNotification::where('notification_type', 'kkm_assigned')->whereNull('archived_at')->count());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'kkm', 'event' => 'history_deleted', 'causer_id' => $c['admin']->id]);
        $audit = DB::table('activity_log')->where('event', 'history_deleted')->first();
        $this->assertCount(3, json_decode($audit->properties, true)['deleted_revisions']);
        $this->get(route('admin.kkm.export', [$active->id, 'xlsx']))->assertNotFound();

        $this->actingAs($c['users']['female'], 'web')->get(route('guru.kkm.show', $scope))->assertOk()->assertSee('Mulai menyusun KKM')->assertSee('Belum ada riwayat KKM.');
        $this->post(route('guru.kkm.start', $scope))->assertRedirect()->assertSessionHasNoErrors();
        $fresh = $scope->fresh()->workingRevision;
        $this->put(route('guru.kkm.save', $fresh), ['action' => 'submit', 'lock_version' => $fresh->lock_version, 'criteria' => $this->input(70)])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, PanelNotification::where('notification_type', 'kkm_submitted')->whereNull('archived_at')->count());
    }

    public function test_deleting_only_a_submission_preserves_official_kkm(): void
    {
        $c = $this->context();
        $active = $this->approved($c);
        $working = $this->submitted($c, 70);
        $before = $c['subjects']['male']->fresh()->getAttributes();
        $this->actingAs($c['admin'], 'admin')->delete(route('admin.kkm.revision.destroy', $working), $this->deletionToken($c))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('diniyyah_kkm_revisions', ['id' => $working->id]);
        $this->assertSame($active->id, $c['scope']->fresh()->active_revision_id);
        $this->assertNull($c['scope']->fresh()->working_revision_id);
        $this->assertSame($before, $c['subjects']['male']->fresh()->getAttributes());
        $this->assertGreaterThan(0, PanelNotification::where('notification_type', 'kkm_approved')->whereNull('archived_at')->count());
        $this->assertDatabaseHas('activity_log', ['event' => 'revision_deleted', 'causer_id' => $c['admin']->id]);
    }

    public function test_deleting_active_kkm_does_not_reactivate_test_history_or_delete_pending_work(): void
    {
        $c = $this->context();
        $old = $this->approved($c, 70);
        $active = $this->approved($c, 75);
        $working = $this->submitted($c, 70);
        $this->actingAs($c['admin'], 'admin')->delete(route('admin.kkm.revision.destroy', $active), $this->deletionToken($c))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($c['scope']->fresh()->active_revision_id);
        $this->assertSame($working->id, $c['scope']->fresh()->working_revision_id);
        $this->assertSame('superseded', $old->fresh()->status);
        $this->assertSame('submitted', $working->fresh()->status);
        $this->assertNull($c['subjects']['male']->fresh()->kkm);
        $this->assertDatabaseMissing('diniyyah_kkm_revisions', ['id' => $active->id]);
    }

    public function test_deleting_old_history_preserves_current_kkm_and_other_subjects(): void
    {
        $c = $this->context();
        $old = $this->approved($c, 70);
        $active = $this->approved($c, 75);
        $otherSubject = DiniyyahSubject::create(['code' => 'fiqih_cleanup', 'name' => 'Fiqih']);
        $otherScope = DiniyyahKkmScope::create(['academic_term_id' => $c['term']->id, 'subject_id' => $otherSubject->id, 'mustawa' => 1]);
        $other = $otherScope->revisions()->create(['version' => 1, 'status' => 'approved', 'final_kkm' => 70]);
        $otherScope->update(['active_revision_id' => $other->id]);
        $this->actingAs($c['admin'], 'admin')->delete(route('admin.kkm.revision.destroy', $old), $this->deletionToken($c))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('diniyyah_kkm_revisions', ['id' => $old->id]);
        $this->assertSame($active->id, $c['scope']->fresh()->active_revision_id);
        $this->assertSame('75.00', $c['subjects']['male']->fresh()->kkm);
        $this->assertSame($other->id, $otherScope->fresh()->active_revision_id);
        $this->assertSame('approved', $other->fresh()->status);
    }

    public function test_stale_or_missing_confirmation_cannot_delete_newer_kkm_work(): void
    {
        $c = $this->context();
        $working = $this->submitted($c);
        $stale = $this->deletionToken($c);
        app(DiniyyahKkmWorkflow::class)->review($working, $c['kabag'], $working->lock_version, true);
        $this->actingAs($c['admin'], 'admin')->delete(route('admin.kkm.destroy', $c['scope']), $stale)->assertSessionHasErrors('kkm');
        $this->delete(route('admin.kkm.revision.destroy', $working), $stale)->assertSessionHasErrors('kkm');
        $this->delete(route('admin.kkm.destroy', $c['scope']))->assertSessionHasErrors('confirmation_token');
        $this->assertSame($working->id, $c['scope']->fresh()->active_revision_id);
        $this->assertDatabaseCount('diniyyah_kkm_revisions', 1);
    }

    #[DataProvider('frozenPolicyDocuments')]
    public function test_kkm_deletion_is_blocked_by_locked_or_published_documents(string $type, string $status): void
    {
        $c = $this->context();
        $active = $this->approved($c);
        if ($type === 'ledger') {
            $document = DiniyyahLedgerSnapshot::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['subjects']['male']->classroom_term_id, 'title' => 'Dokumen resmi', 'status' => $status]);
        } else {
            $enrollment = $this->enrollment($c);
            $document = ReportCard::withoutEvents(fn () => ReportCard::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $enrollment->classroom_term_id, 'class_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id, 'report_type' => 'diniyyah', 'status' => $status]));
        }
        $before = $document->fresh()->getAttributes();
        $this->actingAs($c['admin'], 'admin')->delete(route('admin.kkm.destroy', $c['scope']), $this->deletionToken($c))->assertSessionHasErrors('kkm');
        $this->delete(route('admin.kkm.revision.destroy', $active), $this->deletionToken($c))->assertSessionHasErrors('kkm');
        $this->assertSame($before, $document->fresh()->getAttributes());
        $this->assertSame($active->id, $c['scope']->fresh()->active_revision_id);
        $this->assertSame('75.00', $c['subjects']['male']->fresh()->kkm);
    }

    public function test_cleanup_detaches_references_in_archived_classes_and_assessments(): void
    {
        $c = $this->context();
        $active = $this->approved($c);
        $subject = $c['subjects']['male'];
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $subject->id, 'title' => 'Arsip', 'assessment_method' => 'direct_final', 'status' => 'draft']);
        $set->delete();
        $subject->delete();
        $this->actingAs($c['admin'], 'admin')->delete(route('admin.kkm.destroy', $c['scope']), $this->deletionToken($c))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(DiniyyahClassSubject::withTrashed()->findOrFail($subject->id)->kkm_revision_id);
        $this->assertNull(DiniyyahAssessmentSet::withTrashed()->findOrFail($set->id)->kkm_revision_id);
        $this->assertDatabaseMissing('diniyyah_kkm_revisions', ['id' => $active->id]);
    }

    public function test_cleanup_failure_rolls_back_removed_pointers_references_and_audit(): void
    {
        $c = $this->context();
        $active = $this->approved($c);
        $snapshot = DiniyyahLedgerSnapshot::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['subjects']['male']->classroom_term_id, 'title' => 'Leger terbuka', 'status' => 'validated']);
        DiniyyahLedgerSnapshot::updating(function ($updated) use ($snapshot): void {
            if ($updated->id === $snapshot->id) {
                throw new RuntimeException('Simulasi kegagalan penyimpanan leger');
            }
        });
        try {
            app(DiniyyahKkmDeletion::class)->deleteScope($c['scope'], $c['admin'], $this->deletionToken($c)['confirmation_token']);
            $this->fail('Kegagalan penyimpanan harus membatalkan transaksi.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulasi kegagalan penyimpanan leger', $exception->getMessage());
        }
        $this->assertSame($active->id, $c['scope']->fresh()->active_revision_id);
        $this->assertSame('75.00', $c['subjects']['male']->fresh()->kkm);
        $this->assertSame('validated', $snapshot->fresh()->status);
        $this->assertDatabaseHas('diniyyah_kkm_revisions', ['id' => $active->id]);
        $this->assertDatabaseMissing('activity_log', ['event' => 'history_deleted']);
    }

    public static function stringIdDeletionModes(): array
    {
        return [['all'], ['active'], ['working']];
    }

    #[DataProvider('stringIdDeletionModes')]
    public function test_admin_deletion_with_database_ids_returned_as_strings_removes_approved_and_pending_versions(string $mode): void
    {
        $c = $this->context();
        $active = $this->approved($c);
        $working = $this->submitted($c, 70);
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['male']->id, 'title' => 'Nilai asli', 'assessment_method' => 'direct_final', 'status' => 'validated']);
        $result = DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $set->id, 'class_enrollment_id' => $this->enrollment($c)->id, 'final_score' => 83.25, 'daily_raw_score' => 81, 'exam_raw_score' => 85.5, 'kkm' => 75, 'kkm_revision_id' => $active->id, 'is_complete' => true, 'is_passed' => true]);
        DB::connection()->getPdo()->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);
        try {
            $page = $this->actingAs($c['admin'], 'admin')->get(route('admin.kkm.show', $c['scope']))->assertOk();
            $url = $mode === 'all' ? route('admin.kkm.destroy', $c['scope']) : route('admin.kkm.revision.destroy', $mode === 'active' ? $active : $working);
            $this->delete($url, ['confirmation_token' => $page->viewData('deleteToken')])->assertRedirect()->assertSessionHasNoErrors();
            if ($mode !== 'working') {
                $this->assertDatabaseMissing('diniyyah_kkm_revisions', ['id' => $active->id]);
                $this->assertNull($c['scope']->fresh()->active_revision_id);
                $this->assertNull($result->fresh()->kkm_revision_id);
            } else {
                $this->assertSame($active->id, $c['scope']->fresh()->active_revision_id);
                $this->assertSame('75.00', $c['subjects']['male']->fresh()->kkm);
            }
            if ($mode !== 'active') {
                $this->assertDatabaseMissing('diniyyah_kkm_revisions', ['id' => $working->id]);
                $this->assertNull($c['scope']->fresh()->working_revision_id);
            } else {
                $this->assertSame($working->id, $c['scope']->fresh()->working_revision_id);
            }
            $this->assertSame('83.25', $result->fresh()->final_score);
            $this->assertSame('81.00', $result->fresh()->daily_raw_score);
            $this->assertSame('85.50', $result->fresh()->exam_raw_score);
            $this->assertTrue($result->fresh()->is_complete);
            $this->assertDatabaseCount('diniyyah_teacher_assignments', 2);
            $this->assertSame($c['teachers']['female']->id, $c['scope']->fresh()->assigned_teacher_id);
            if ($mode === 'all') {
                $teacherPage = $this->actingAs($c['users']['female'], 'web')->get(route('guru.kkm.show', $c['scope']))->assertOk()->assertSee('Belum ada riwayat KKM.')->assertSee('Mulai menyusun KKM')->assertDontSee('Pertimbangan guru berdasarkan kondisi pembelajaran.');
                $this->assertStringContainsString('no-store', $teacherPage->headers->get('Cache-Control'));
                $this->get(route('guru.kkm.export', [$active, 'pdf']))->assertNotFound();
                $this->put(route('guru.kkm.save', $working), ['action' => 'save', 'lock_version' => $working->lock_version, 'criteria' => $this->input()])->assertNotFound();
                $this->assertDatabaseCount('diniyyah_kkm_revisions', 0);
            }
        } finally {
            DB::connection()->getPdo()->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, false);
        }
    }

    public static function missingReasonInputs(): array
    {
        return [['save', null], ['save', ''], ['save', '   '], ['submit', null], ['submit', ''], ['submit', '   ']];
    }

    #[DataProvider('missingReasonInputs')]
    public function test_save_and_submit_require_reasons_without_overwriting_saved_data(string $action, ?string $reason): void
    {
        $c = $this->context();
        $active = $this->approved($c, 70);
        $revision = app(DiniyyahKkmWorkflow::class)->startRevision($c['scope']->fresh(), $c['users']['female']);
        $before = $revision->fresh()->getAttributes();
        $input = $this->input(80);
        foreach ($input as &$criterion) {
            $criterion['reason'] = $reason;
        }
        unset($criterion);
        $url = route('guru.kkm.show', $c['scope']);
        $this->actingAs($c['users']['female'], 'web')->from($url)->put(route('guru.kkm.save', $revision), ['action' => $action, 'lock_version' => $revision->lock_version, 'criteria' => $input])
            ->assertRedirect($url)->assertSessionHasErrors([
                'criteria.complexity.reason' => 'Alasan Kompleksitas wajib diisi.',
                'criteria.support.reason' => 'Alasan Daya Dukung wajib diisi.',
                'criteria.intake.reason' => 'Alasan Intake Peserta Didik wajib diisi.',
            ]);
        $this->assertSame($before, $revision->fresh()->getAttributes());
        $this->assertSame($active->id, $c['scope']->fresh()->active_revision_id);
        $this->assertSame('70.00', $c['subjects']['male']->fresh()->kkm);
        // Session assertions reopen Laravel's JSON session. Persist its error bag
        // again before simulating the browser's next request.
        session()->reflash();
        session()->save();
        $page = $this->get($url)->assertOk()->assertSee('Wajib diisi')->assertSee('Alasan Kompleksitas wajib diisi.');
        $this->qa('reason-required-errors.html', $page->getContent());
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $this->assertSame(3, (new \DOMXPath($document))->query('//textarea[@required and @aria-required="true" and @aria-invalid="true"]')->length);
    }

    public function test_draft_save_with_valid_reasons_still_allows_incomplete_scores(): void
    {
        $c = $this->context();
        $revision = app(DiniyyahKkmWorkflow::class)->startRevision($c['scope'], $c['users']['female']);
        $input = $this->input(80);
        $input['intake']['score'] = null;
        $this->actingAs($c['users']['female'], 'web')->put(route('guru.kkm.save', $revision), ['action' => 'save', 'lock_version' => $revision->lock_version, 'criteria' => $input])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('draft', $revision->fresh()->status);
        $this->assertSame(80, $revision->fresh()->criteria['complexity']['score']);
        $this->assertSame($input['intake']['reason'], $revision->fresh()->criteria['intake']['reason']);
        $this->assertNull($revision->fresh()->final_kkm);
    }

    public function test_old_validation_input_from_a_deleted_version_is_not_shown_in_a_new_draft(): void
    {
        $c = $this->context();
        $old = $this->submitted($c);
        app(DiniyyahKkmDeletion::class)->deleteScope($c['scope'], $c['admin'], $this->deletionToken($c)['confirmation_token']);
        $fresh = app(DiniyyahKkmWorkflow::class)->startRevision($c['scope']->fresh(), $c['users']['female']);
        $input = $this->input(100);
        $input['complexity']['reason'] = 'ALASAN_VERSI_YANG_SUDAH_DIHAPUS';
        $page = $this->actingAs($c['users']['female'], 'web')->withSession(['_old_input' => ['revision_id' => $old->id, 'criteria' => $input]])->get(route('guru.kkm.show', $c['scope']))->assertOk()->assertDontSee('ALASAN_VERSI_YANG_SUDAH_DIHAPUS');
        $this->assertNotSame($old->id, $fresh->id);
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        foreach ((new \DOMXPath($document))->query('//textarea[@required]') as $textarea) {
            $this->assertSame('', $textarea->textContent);
        }
        $this->assertDatabaseCount('diniyyah_kkm_revisions', 1);
        $this->assertNull($fresh->fresh()->final_kkm);
    }

    public function test_admin_video_setting_is_shared_with_assigned_unassigned_and_other_teachers_without_changing_kkm_or_scores(): void
    {
        $c = $this->context();
        $active = $this->approved($c);
        app(DiniyyahKkmWorkflow::class)->startRevision($c['scope']->fresh(), $c['users']['female']);
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $c['subjects']['male']->id, 'title' => 'Nilai tersimpan', 'assessment_method' => 'direct_final', 'status' => 'validated']);
        $result = DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $set->id, 'class_enrollment_id' => $this->enrollment($c)->id, 'final_score' => 83.25, 'kkm' => 75, 'kkm_revision_id' => $active->id, 'is_complete' => true, 'is_passed' => true]);
        $before = [DB::table('diniyyah_kkm_scopes')->get()->toArray(), DB::table('diniyyah_kkm_revisions')->get()->toArray(), $result->fresh()->getAttributes()];
        $this->actingAs($c['admin'], 'admin')->get(route('admin.kkm.index'))->assertOk()->assertSee('Link video YouTube');
        $this->put(route('admin.kkm.video.update'), ['youtube_url' => 'https://youtu.be/AbCdEf12_-3?si=sharing'])
            ->assertRedirect(route('admin.kkm.index'))->assertSessionHasNoErrors();
        $canonical = 'https://www.youtube.com/watch?v=AbCdEf12_-3';
        $this->assertDatabaseHas('diniyyah_kkm_settings', ['id' => 1, 'youtube_url' => $canonical]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'kkm', 'event' => 'video_updated', 'causer_id' => $c['admin']->id]);
        $this->qa('video-admin.html', $this->get(route('admin.kkm.index'))->assertOk()->getContent());
        foreach ($c['users'] as $gender => $user) {
            $this->actingAs($user, 'web')->get(route('guru.kkm.index'))->assertOk()->assertSee('Lihat Panduan')->assertSee($canonical, false)->assertDontSee('name="youtube_url"', false);
            $page = $this->get(route('guru.kkm.show', $c['scope']))->assertOk()->assertSee('Lihat Video');
            $document = new \DOMDocument;
            @$document->loadHTML($page->getContent());
            $xpath = new \DOMXPath($document);
            $this->assertSame(1, $xpath->query('//button[@aria-controls="kkm-guide-dialog"]/following-sibling::a[@target="_blank" and @rel="noopener noreferrer" and @href="'.$canonical.'"]')->length);
            $this->qa('video-'.$gender.'.html', $page->getContent());
        }
        $other = User::factory()->create();
        $other->assignRole('guru');
        $this->actingAs($other, 'web')->get(route('guru.kkm.index'))->assertOk()->assertSee('Lihat Panduan')->assertSee($canonical, false)->assertDontSee('name="youtube_url"', false);
        $this->get(route('guru.kkm.show', $c['scope']))->assertForbidden();
        $this->assertEquals($before, [DB::table('diniyyah_kkm_scopes')->get()->toArray(), DB::table('diniyyah_kkm_revisions')->get()->toArray(), $result->fresh()->getAttributes()]);
    }

    public static function youtubeVideoLinks(): array
    {
        return [
            ['https://www.youtube.com/watch?v=AbCdEf12_-3&list=PLAYLIST'],
            ['https://youtu.be/AbCdEf12_-3?si=sharing'],
            ['https://m.youtube.com/watch?v=AbCdEf12_-3&t=10s'],
            ['https://www.youtube.com/shorts/AbCdEf12_-3'],
            ['https://www.youtube.com/live/AbCdEf12_-3'],
            ['https://www.youtube.com/embed/AbCdEf12_-3'],
        ];
    }

    #[DataProvider('youtubeVideoLinks')]
    public function test_admin_can_replace_video_using_supported_youtube_link_formats(string $url): void
    {
        $c = $this->context();
        DiniyyahKkmSetting::create(['id' => 1, 'youtube_url' => 'https://www.youtube.com/watch?v=OldVideo123']);
        $this->actingAs($c['admin'], 'admin')->put(route('admin.kkm.video.update'), ['youtube_url' => $url])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('diniyyah_kkm_settings', 1);
        $this->assertSame('https://www.youtube.com/watch?v=AbCdEf12_-3', DiniyyahKkmSetting::find(1)->youtube_url);
    }

    public static function invalidYoutubeVideoLinks(): array
    {
        return [
            ['javascript:alert(1)'], ['https://example.com/watch?v=AbCdEf12_-3'],
            ['https://youtube.com.evil.example/watch?v=AbCdEf12_-3'], ['https://youtube.com@evil.example/watch?v=AbCdEf12_-3'],
            ['https://www.youtube.com/playlist?list=PLAYLIST'], ['https://www.youtube.com/watch?v[]=AbCdEf12_-3'],
            ['https://youtu.be/short'], [['url' => 'https://youtu.be/AbCdEf12_-3']],
        ];
    }

    #[DataProvider('invalidYoutubeVideoLinks')]
    public function test_invalid_video_link_cannot_overwrite_saved_setting(mixed $url): void
    {
        $c = $this->context();
        $old = 'https://www.youtube.com/watch?v=AbCdEf12_-3';
        DiniyyahKkmSetting::create(['id' => 1, 'youtube_url' => $old]);
        $this->actingAs($c['admin'], 'admin')->from(route('admin.kkm.index'))->put(route('admin.kkm.video.update'), ['youtube_url' => $url])
            ->assertRedirect(route('admin.kkm.index'))->assertSessionHasErrors('youtube_url');
        $this->assertSame($old, DiniyyahKkmSetting::find(1)->youtube_url);
        $this->assertDatabaseMissing('activity_log', ['event' => 'video_updated']);
        session()->reflash();
        session()->save();
        $this->get(route('admin.kkm.index'))->assertOk()->assertSee('aria-invalid="true"', false);
    }

    public function test_only_admin_can_configure_video_and_clearing_the_link_hides_it_for_teachers(): void
    {
        $c = $this->context();
        $url = 'https://www.youtube.com/watch?v=AbCdEf12_-3';
        DiniyyahKkmSetting::create(['id' => 1, 'youtube_url' => $url]);
        $this->actingAs($c['kabag'], 'web')->get(route('kabag.kkm.index'))->assertOk()->assertDontSee('name="youtube_url"', false);
        foreach ([$c['kabag'], $c['users']['female'], $c['users']['male']] as $user) {
            $this->actingAs($user, 'admin')->put(route('admin.kkm.video.update'), ['youtube_url' => ''])->assertForbidden();
            $this->assertSame($url, DiniyyahKkmSetting::find(1)->youtube_url);
        }
        $this->actingAs($c['admin'], 'admin')->put(route('admin.kkm.video.update'), ['youtube_url' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(DiniyyahKkmSetting::find(1)->youtube_url);
        $this->actingAs($c['users']['male'], 'web')->get(route('guru.kkm.index'))->assertOk()->assertSee('Lihat Panduan')->assertDontSee('Lihat Video');
    }

    private function qa(string $name, string $content): void
    {
        if (getenv('KKM_QA') !== '1') {
            return;
        }
        $directory = storage_path('app/kkm-qa');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        file_put_contents($directory.'/'.$name, $content);
    }
}
