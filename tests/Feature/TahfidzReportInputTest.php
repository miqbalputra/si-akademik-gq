<?php

namespace Tests\Feature;

use App\Filament\Resources\AcademicTerms\Pages\EditAcademicTerm;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassEnrollment;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentResult;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\DiniyyahSubject;
use App\Models\HomeroomAssignment;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\TahfidzHalaqah;
use App\Models\TahfidzHalaqahMember;
use App\Models\TahfidzReportClaim;
use App\Models\TahfidzReportEntry;
use App\Models\TahfidzSemesterRecap;
use App\Models\TahfidzUasResult;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AttendanceRecapService;
use App\Services\DiniyyahAssessmentComponentBuilder;
use App\Services\DiniyyahCombinedLedger;
use App\Services\DiniyyahLedgerWorkflow;
use App\Services\GradeInputAccess;
use App\Services\PlacementService;
use App\Services\ReportCardPrintService;
use App\Services\ReportCardWorkflow;
use App\Services\TahfidzReportSources;
use App\Services\TahfidzReportWorkflow;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TahfidzReportInputTest extends TestCase
{
    use RefreshDatabase;

    private function context(): array
    {
        foreach (['guru', 'admin', 'kabag_tahfidz'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $user = User::factory()->create();
        $user->assignRole('guru');
        $teacher = Teacher::create(['user_id' => $user->id, 'name' => 'Ustadz Pengisi', 'gender' => 'male', 'status' => 'active']);
        $school = School::create(['name' => 'Griya Quran']);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2026-2027']);
        $term = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => 'Ganjil', 'semester' => 'ganjil', 'is_active' => true, 'report_issue_date' => '2026-12-20']);
        $room = Classroom::create(['name' => 'Mustawa 1']);
        $class = ClassroomTerm::create(['classroom_id' => $room->id, 'academic_term_id' => $term->id, 'name' => 'Kelas Ikhwan']);
        HomeroomAssignment::create(['classroom_term_id' => $class->id, 'teacher_id' => $teacher->id]);
        $student = Student::create(['name' => 'Santri Ikhwan', 'nis' => '001', 'gender' => 'male', 'status' => 'active']);
        $enrollment = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'student_id' => $student->id, 'status' => 'active']);

        $this->place($user, $enrollment);

        return [$user, $enrollment, $term, $class];
    }

    private function values(): array
    {
        return ['juz_tested' => 'Juz 30 & 29', 'uas_score' => 0, 'sabaq_score' => 80, 'sabqi_score' => 81.5, 'manzil_score' => 82];
    }

    public function test_closed_input_keeps_tahfidz_versions_and_drafts_until_reopened(): void
    {
        [$user, $enrollment, $term, $class] = $this->context();
        $admin = User::factory()->create()->assignRole('admin');
        $page = route('guru.tahfidz-report.index', [
            'academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'enrollment_id' => $enrollment->id,
        ]);
        $save = route('guru.tahfidz-report.save', $enrollment);
        $this->actingAs($user)->from($page)->post($save, $this->values() + ['version' => 0, 'action' => 'draft'])
            ->assertSessionHasNoErrors();
        $draft = TahfidzReportEntry::sole();

        app(GradeInputAccess::class)->change(false, $admin);
        $this->get($page)->assertOk()->assertSee('Juz 30 &amp; 29', false)->assertSee('sedang ditutup oleh Admin')
            ->assertDontSee('Simpan sementara');
        $this->from($page)->post($save, $this->values() + ['version' => 1, 'action' => 'draft'])->assertSessionHasErrors('grade_input');
        $this->postJson(route('guru.tahfidz-report.send', $term))->assertUnprocessable()->assertJsonValidationErrors('grade_input');
        $this->postJson(route('guru.tahfidz-report.release', $enrollment))->assertUnprocessable()->assertJsonValidationErrors('grade_input');
        $this->assertSame($draft->getAttributes(), TahfidzReportEntry::sole()->getAttributes());

        app(GradeInputAccess::class)->change(true, $admin);
        $values = array_replace($this->values(), ['uas_score' => 89]);
        $this->from($page)->post($save, $values + ['version' => 1, 'action' => 'draft'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tahfidz_report_entries', ['id' => $draft->id, 'version' => 1, 'uas_score' => 0]);
        $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $enrollment->student_id, 'version' => 2, 'uas_score' => 89]);
    }

    public function test_only_the_current_instructor_can_input_or_download_their_members(): void
    {
        [$instructor, $boy, $term, $class] = $this->context();
        $girl = Student::create(['name' => 'Santri Akhwat', 'nis' => '002', 'gender' => 'female', 'status' => 'active']);
        $girlEnrollment = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'student_id' => $girl->id, 'status' => 'active']);
        $ustadzah = $this->instructor('Ustadzah Pengisi', 'female');
        $this->place($ustadzah, $girlEnrollment);

        $assistant = $this->instructor('Guru Pendamping');
        $assistant->assignRole('kabag_tahfidz');
        TahfidzHalaqah::where('teacher_id', $instructor->teacher->id)->update(['assistant_teacher_id' => $assistant->teacher->id]);
        $data = $this->values() + ['version' => 0, 'action' => 'final'];
        $index = route('guru.tahfidz-report.index');

        $this->actingAs($assistant)->get($index)->assertOk()->assertDontSee('Santri Ikhwan');
        $this->post(route('guru.tahfidz-report.save', $boy), $data)->assertForbidden();
        $this->get(route('guru.tahfidz-report.template', $term))->assertForbidden();

        $kabag = User::factory()->create();
        $kabag->assignRole('kabag_tahfidz');
        $this->actingAs($kabag)->get(route('kabag-tahfidz.dashboard'))->assertOk()->assertSee('Penempatan Halaqah');
        $this->get($index)->assertForbidden();

        $this->actingAs($instructor)->get($index)->assertOk()->assertSee('Santri Ikhwan')->assertDontSee('Santri Akhwat');
        $this->post(route('guru.tahfidz-report.save', $girlEnrollment), $data)->assertForbidden();
        $this->actingAs($ustadzah)->get($index)->assertOk()->assertSee('Santri Akhwat')->assertDontSee('Santri Ikhwan');
        $this->post(route('guru.tahfidz-report.save', $girlEnrollment), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $girl->id, 'input_by' => $ustadzah->id, 'input_role' => 'guru_halaqah']);
    }

    public function test_partial_draft_zero_final_review_and_optimistic_concurrency_keep_all_versions(): void
    {
        [$user, $enrollment] = $this->context();
        $workflow = app(TahfidzReportWorkflow::class);
        $first = $workflow->save($user, $enrollment, ['juz_tested' => 'Juz 30'], false, 0);
        $original = $first->fresh()->toArray();
        try {
            $workflow->save($user, $enrollment, $this->values(), true, 0);
            $this->fail('A stale form must be rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Muat ulang', $e->getMessage());
        }
        $final = $workflow->save($user, $enrollment, $this->values(), true, 1);
        $this->assertSame('0.00', $final->uas_score);
        $this->assertSame('final', $final->status);
        $reviewed = $workflow->review($user, $enrollment, 2);
        $this->assertSame('reviewed', $reviewed->status);
        $this->assertSame($user->id, $reviewed->reviewed_by);
        $this->assertSame($original, $first->fresh()->toArray());
        $next = $workflow->save($user, $enrollment, $this->values(), true, 3);
        $this->assertNull($next->reviewed_by);
        $sources = app(\App\Services\TahfidzReportSources::class)
            ->loadForTerm($enrollment->academic_term_id, collect([$enrollment->student_id]));
        $this->assertSame($next->id, $sources['entries']->sole()->id);
        $this->assertSame($original, $first->fresh()->toArray());
        $this->assertDatabaseCount('tahfidz_report_entries', 4);
    }

    public function test_final_requires_all_values_and_score_bounds_are_validated(): void
    {
        [$user, $enrollment, $term] = $this->context();
        $form = route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'enrollment_id' => $enrollment->id]);
        $save = route('guru.tahfidz-report.save', $enrollment);
        $this->actingAs($user)->from($form)->post($save, [
            'version' => 0, 'juz_tested' => 'Juz 30',
            'uas_score' => 101, 'sabaq_score' => 1000, 'sabqi_score' => 100.01, 'manzil_score' => -1,
        ])->assertRedirect($form)->assertSessionHasErrors(['uas_score', 'sabaq_score', 'sabqi_score', 'manzil_score']);
        $this->post($save, array_replace($this->values(), ['version' => 0, 'uas_score' => '-']))
            ->assertSessionHasErrors('uas_score');
        $this->assertDatabaseCount('tahfidz_report_entries', 0);
        $this->get($form)->assertOk()->assertSee('Masukkan nilai 0–100, maksimal 2 angka desimal.');

        $this->post($save, ['juz_tested' => 'Juz 30', 'version' => 0, 'uas_score' => 100, 'sabaq_score' => 0, 'sabqi_score' => 99.99])
            ->assertSessionHasNoErrors();
        $draft = TahfidzReportEntry::sole();
        $this->assertSame(['100.00', '0.00', '99.99'], [$draft->uas_score, $draft->sabaq_score, $draft->sabqi_score]);
        $this->post(route('guru.tahfidz-report.send', $term), ['drafts' => [$draft->id]])->assertSessionHasErrors('drafts');
        $this->assertDatabaseCount('tahfidz_report_entries', 1);
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_juz_format_guide_is_visible_and_saving_requires_valid_format(): void
    {
        [$user, $enrollment, $term] = $this->context();
        $form = route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'enrollment_id' => $enrollment->id]);
        $save = route('guru.tahfidz-report.save', $enrollment);

        $this->actingAs($user)->get($form)->assertOk()
            ->assertSee('Panduan format Juz yang diujikan')
            ->assertSee('Juz 30 & 29')->assertSee('Juz 30, 29 & 28')
            ->assertSee("Juz 30, 29, 28 & 27 (Al Hadid - Al Waqi'ah)");

        foreach (['30', 'Juz 29 dan 30', 'Juz 30, 29', 'Juz 30 & Juz 29', 'Juz 30 & 29 & 28', 'Juz 31', 'Juz 0',
            'Juz 30 (Al Hadid - )', 'Juz 27 Al Hadid'] as $invalid) {
            $this->from($form)->post($save, ['juz_tested' => $invalid, 'version' => 0])
                ->assertRedirect($form)->assertSessionHasErrors('juz_tested');
        }
        $this->assertDatabaseCount('tahfidz_report_entries', 0);

        $valid = [
            'Juz 30', 'Juz 30 & 29', 'Juz 30, 29 & 28', "Juz 30, 29, 28 & 27 (Al Hadid - Al Waqi'ah)", 'Juz 1 (Al-Baqarah)',
            'Juz 30, 29 & 28 (Al Mumtahanah - At Tahrim)',
            "Juz 30,\u{00A0}29 & 28 (Al Mumtahanah - At Tahrim)",
            "Juz 30, 29 & 28 (Al Mumtahanah \u{2013} At Tahrim)",
            "Juz  30, 29\u{202F}&\u{202F}28 (Al Mumtahanah  \u{2014}  At Tahrim)",
        ];
        foreach ($valid as $version => $juz) {
            $this->post($save, ['juz_tested' => $juz, 'version' => $version])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $enrollment->student_id,
                'juz_tested' => $juz, 'version' => $version + 1]);
        }
    }

    public function test_existing_draft_with_mobile_spacing_and_dash_can_be_sent_without_changing_its_values(): void
    {
        [$user, $enrollment, $term] = $this->context();
        $values = array_replace($this->values(), ['juz_tested' => "Juz 30,\u{00A0}29 & 28 (Al Mumtahanah \u{2013} At Tahrim)"]);
        $draft = TahfidzReportEntry::create($values + [
            'academic_term_id' => $term->id, 'student_id' => $enrollment->student_id, 'version' => 1,
            'status' => 'draft', 'input_role' => TahfidzReportWorkflow::INPUT_ROLE,
            'input_by' => $user->id, 'recorded_by' => $user->id,
        ]);
        $before = $draft->fresh()->toArray();
        $form = route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'enrollment_id' => $enrollment->id]);

        $this->actingAs($user)->get($form)->assertOk()->assertDontSee('Perbaiki format juz sebelum dikirim.');
        $this->post(route('guru.tahfidz-report.send', $term), ['drafts' => [$draft->id]])->assertSessionHasNoErrors();

        $this->assertSame($before, $draft->fresh()->toArray());
        $this->assertDatabaseHas('tahfidz_report_entries', $values + [
            'student_id' => $enrollment->student_id, 'version' => 2, 'status' => 'final',
        ]);
    }

    public function test_existing_draft_with_invalid_juz_format_must_be_corrected_before_sending(): void
    {
        [$user, $enrollment, $term] = $this->context();
        $draft = TahfidzReportEntry::create(array_replace($this->values(), [
            'academic_term_id' => $term->id, 'student_id' => $enrollment->student_id, 'version' => 1,
            'status' => 'draft', 'juz_tested' => 'Juz 29 dan 30', 'input_role' => TahfidzReportWorkflow::INPUT_ROLE,
            'input_by' => $user->id, 'recorded_by' => $user->id,
        ]));
        $form = route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'enrollment_id' => $enrollment->id]);
        $send = route('guru.tahfidz-report.send', $term);

        $this->actingAs($user)->get($form)->assertOk()->assertSee('Perbaiki format juz sebelum dikirim.')
            ->assertViewHas('readyToSend', fn ($ready) => $ready->isEmpty());
        $this->post($send, ['drafts' => [$draft->id]])->assertSessionHasErrors('drafts');
        $this->assertDatabaseCount('tahfidz_report_entries', 1);

        $this->post(route('guru.tahfidz-report.save', $enrollment), $this->values() + ['version' => 1])->assertSessionHasNoErrors();
        $correctedDraft = TahfidzReportEntry::where('version', 2)->sole();
        $this->post($send, ['drafts' => [$correctedDraft->id]])->assertSessionHasNoErrors();
        $this->assertSame('Juz 29 dan 30', $draft->fresh()->juz_tested);
        $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $enrollment->student_id,
            'version' => 3, 'status' => 'final', 'juz_tested' => 'Juz 30 & 29']);
    }

    public function test_only_class_homeroom_can_review_and_monitor_shows_missing_children(): void
    {
        [$wali, $enrollment, $term, $class] = $this->context();
        $other = $this->instructor('Guru lainnya');
        $this->place($other, $enrollment);
        app(TahfidzReportWorkflow::class)->save($other, $enrollment, $this->values(), true, 0);
        $this->actingAs($other)->get(route('guru.tahfidz-report.monitor', $class))->assertForbidden();
        $this->actingAs($other)->post(route('guru.tahfidz-report.review', $enrollment), ['version' => 1])->assertForbidden();
        $missing = Student::create(['name' => 'Anak Belum Diisi', 'nis' => '003', 'gender' => 'male', 'status' => 'active']);
        ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'student_id' => $missing->id, 'status' => 'active']);
        $this->actingAs($wali)->get(route('guru.tahfidz-report.monitor', $class))->assertOk()->assertSee('Anak Belum Diisi')
            ->assertSee('Belum masuk halaqoh')->assertSee('Belum diisi')->assertSee('Guru lainnya')->assertSee('Halaqoh Guru lainnya');
        $this->actingAs($wali)->post(route('guru.tahfidz-report.review', $enrollment), ['version' => 1])->assertSessionHasNoErrors();
        HomeroomAssignment::query()->update(['ends_at' => today()->subDay()]);
        $this->actingAs($wali)->get(route('guru.tahfidz-report.monitor', $class))->assertForbidden();
    }

    public function test_reviewed_manual_values_feed_ledger_without_modifying_legacy_tahfidz(): void
    {
        [$user, $enrollment, $term, $class] = $this->context();
        $legacy = TahfidzUasResult::create(['academic_term_id' => $term->id, 'student_id' => $enrollment->student_id, 'juz_tested' => 'Juz lama', 'final_score' => 77, 'is_complete' => true, 'status' => 'validated']);
        $before = $legacy->fresh()->toArray();
        $workflow = app(TahfidzReportWorkflow::class);
        $workflow->save($user, $enrollment, $this->values(), true, 0);
        $sources = app(TahfidzReportSources::class);
        $this->assertFalse($sources->resolve($sources->load($class, collect([$enrollment->student_id])), $enrollment->student_id)['ready']);
        $workflow->review($user, $enrollment, 1);
        $snapshot = DiniyyahLedgerSnapshot::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'title' => 'Test', 'status' => 'draft', 'snapshot_data' => ['columns' => [], 'issues' => [], 'summary' => ['score_columns' => 2]]]);
        $row = $snapshot->rows()->create(['class_enrollment_id' => $enrollment->id, 'row_number' => 1, 'student_name' => 'Santri', 'total_diniyyah_score' => 170]);
        app(DiniyyahCombinedLedger::class)->append($snapshot);
        $this->assertSame('0.00', $row->cells()->where('column_key', 'tahfidz_uas')->first()->value_numeric);
        $this->assertSame('413.50', $row->cells()->where('column_key', 'combined_total')->first()->value_numeric);
        $this->assertSame($before, $legacy->fresh()->toArray());
        $snapshot->update(['status' => 'locked']);
        $this->actingAs($user)->post(route('guru.tahfidz-report.save', $enrollment), $this->values() + ['version' => 2, 'action' => 'final'])->assertSessionHasErrors('tahfidz');
        $this->assertDatabaseCount('tahfidz_report_entries', 2);
    }

    public function test_previous_kabag_values_remain_visible_and_reviewable(): void
    {
        [$wali, $enrollment, $term, $class] = $this->context();
        $kabag = User::factory()->create(['name' => 'Kabag Pengisi Lama']);
        $old = TahfidzReportEntry::create($this->values() + [
            'academic_term_id' => $term->id, 'student_id' => $enrollment->student_id,
            'version' => 1, 'status' => 'final', 'input_by' => $kabag->id, 'input_role' => 'kabag_tahfidz', 'recorded_by' => $kabag->id,
        ]);
        $before = $old->fresh()->toArray();
        $this->actingAs($wali)->get(route('guru.tahfidz-report.monitor', $class))->assertOk()
            ->assertSee('Kabag Pengisi Lama')->assertSee('Isian sebelumnya')->assertSee('0.00')
            ->assertViewHas('filledByInstructor', fn ($filled) => ! $filled[$enrollment->id]);
        $this->post(route('guru.tahfidz-report.review', $enrollment), ['version' => 1])->assertSessionHasNoErrors();
        $this->assertSame($before, $old->fresh()->toArray());
        $this->assertDatabaseHas('tahfidz_report_entries', ['version' => 2, 'status' => 'reviewed', 'input_role' => 'kabag_tahfidz']);
        $report = $this->downloadReport($term, $class);
        $this->assertSame('Sudah diperiksa', $report->getActiveSheet()->getCell('I5')->getValue());
        $report->disconnectWorksheets();
    }

    public function test_download_report_includes_validated_legacy_scores(): void
    {
        [$teacher, $enrollment, $term] = $this->context();
        $member = TahfidzHalaqahMember::activeInTerm($term->id)->where('student_id', $enrollment->student_id)->sole();
        $legacyUas = TahfidzUasResult::create(['academic_term_id' => $term->id, 'student_id' => $enrollment->student_id,
            'juz_tested' => 'Juz 29 dan 30', 'final_score' => 77, 'is_complete' => true, 'status' => 'validated']);
        $legacyRecap = TahfidzSemesterRecap::create(['academic_term_id' => $term->id, 'student_id' => $enrollment->student_id,
            'tahfidz_halaqah_id' => $member->tahfidz_halaqah_id, 'tahfidz_halaqah_member_id' => $member->id,
            'sabaq_semester_score' => 80, 'sabqi_score' => 81.5, 'manzil_average_score' => 82, 'status' => 'validated']);
        $original = [$legacyUas->fresh()->toArray(), $legacyRecap->fresh()->toArray()];

        $this->actingAs($teacher);
        $report = $this->downloadReport($term);
        $this->assertSame(['Juz 29 dan 30', 77.0, 80.0, 81.5, 82.0, 'Nilai lama sudah diperiksa'],
            $report->getActiveSheet()->rangeToArray('D5:I5', null, false, false)[0]);
        $report->disconnectWorksheets();
        $this->assertSame($original, [$legacyUas->fresh()->toArray(), $legacyRecap->fresh()->toArray()]);
        $this->assertDatabaseCount('tahfidz_report_entries', 0);
    }

    public function test_attendance_is_from_original_student_attendance_and_stale_ledger_cannot_be_locked(): void
    {
        [$user, $enrollment, $term, $class] = $this->context();
        $attendance = StudentAttendance::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'class_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id, 'attendance_date' => '2026-11-16', 'status' => 'sick']);
        $recap = app(AttendanceRecapService::class);
        $this->assertSame(['sick_count' => 1, 'permission_count' => 0, 'absent_count' => 0], $recap->recapForEnrollment($term->id, $enrollment->id));
        $snapshot = DiniyyahLedgerSnapshot::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'title' => 'Test', 'status' => 'draft']);
        $snapshot->rows()->create(['class_enrollment_id' => $enrollment->id, 'row_number' => 1, 'student_name' => 'Santri']);
        $snapshot->update(['snapshot_data' => ['attendance_fingerprint' => $recap->ledgerFingerprint($snapshot)]]);
        $attendance->update(['status' => 'permission']);
        try {
            app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $user);
            $this->fail('Changed attendance must block stale ledger lock.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Presensi peserta didik berubah', $e->getMessage());
        }
        $this->assertSame('draft', $snapshot->fresh()->status);
    }

    public function test_admin_date_applies_to_final_reports_without_rewriting_snapshots(): void
    {
        [$user, $enrollment, $term, $class] = $this->context();
        $card = ReportCard::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'class_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id, 'report_type' => 'diniyyah', 'status' => 'draft']);
        $old = $card->snapshots()->create(['generated_at' => now(), 'layout_version' => 'diniyyah-f4-v1', 'snapshot_data' => ['print' => ['options' => ['issue_date' => '2025-12-16']]]]);
        $service = app(ReportCardPrintService::class);
        $this->assertSame('2025-12-16', $service->data($card)['options']['issue_date']);
        $card->snapshots()->create(['generated_at' => now(), 'layout_version' => 'diniyyah-f4-v1', 'snapshot_data' => ['print' => ['date_policy' => 'admin-period-v1', 'options' => ['issue_date' => null]]]]);
        $this->assertSame('2026-12-20', $service->data($card)['options']['issue_date']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $term->update(['report_issue_date' => '2026-12-21']);
        $this->assertSame('2026-12-21', $service->data($card)['options']['issue_date']);
        app(ReportCardWorkflow::class)->lock($card, $admin);
        $term->update(['report_issue_date' => '2026-12-22']);
        $this->assertSame('2026-12-22', $service->data($card)['options']['issue_date']);
        $this->assertSame('2026-12-21', $card->fresh()->issue_date->format('Y-m-d'));
        $card->update(['status' => 'published', 'published_at' => now(), 'published_by' => $admin->id]);
        $term->update(['report_issue_date' => '2026-12-24']);
        $this->assertSame('2026-12-24', $service->data($card)['options']['issue_date']);
        $term->update(['report_issue_date' => null]);
        $this->assertSame('2026-12-21', $service->data($card)['options']['issue_date']);
        $this->assertSame('2025-12-16', $old->fresh()->snapshot_data['print']['options']['issue_date']);
        $this->actingAs($user);
        $this->expectException(AuthorizationException::class);
        $term->update(['report_issue_date' => '2026-12-23']);
    }

    public function test_rollback_refuses_to_delete_populated_report_input_data(): void
    {
        [$user, $enrollment, $term] = $this->context();
        $entry = app(TahfidzReportWorkflow::class)->save($user, $enrollment, $this->values(), true, 0);
        $migration = require database_path('migrations/2026_11_17_120000_add_report_input_settings.php');
        try {
            $migration->down();
            $this->fail('Rollback must refuse to drop populated tables.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Rollback dibatalkan', $exception->getMessage());
        }
        $this->assertSame('final', $entry->fresh()->status);
        $this->assertSame('2026-12-20', $term->fresh()->report_issue_date->format('Y-m-d'));
    }

    public function test_class_then_student_selection_only_opens_one_form_and_rejects_mismatched_children(): void
    {
        [$user, $enrollment, $term, $class] = $this->context();
        $this->actingAs($user)->get(route('guru.tahfidz-report.index'))->assertOk()
            ->assertSee('onchange="this.form.requestSubmit()"', false)
            ->assertViewHas('selectedEnrollment', null)->assertDontSee('name="uas_score"', false);
        $this->get(route('guru.tahfidz-report.index', ['classroom_term_id' => $class->id]))->assertOk()
            ->assertSee('Santri Ikhwan')->assertDontSee('name="uas_score"', false);
        $url = route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'enrollment_id' => $enrollment->id]);
        $response = $this->get($url)->assertOk()->assertSee('name="uas_score"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'name="uas_score"'));
        $otherRoom = Classroom::create(['name' => 'Kelas Lain']);
        $otherClass = ClassroomTerm::create(['academic_term_id' => $term->id, 'classroom_id' => $otherRoom->id, 'name' => 'Kelas Lain']);
        $otherChild = Student::create(['name' => 'Santri Kelas Lain', 'nis' => '009', 'gender' => 'male', 'status' => 'active']);
        $other = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $otherClass->id, 'student_id' => $otherChild->id, 'status' => 'active']);
        $this->get(route('guru.tahfidz-report.index', ['classroom_term_id' => $class->id, 'enrollment_id' => $other->id]))->assertForbidden();
        $this->get(route('guru.tahfidz-report.index', ['enrollment_id' => $enrollment->id]))->assertOk()->assertSee('name="uas_score"', false);
        $this->get(route('guru.tahfidz-report.index', ['enrollment_id' => $other->id]))->assertForbidden();
        $this->post(route('guru.tahfidz-report.save', $enrollment), $this->values() + ['version' => 0, 'action' => 'final'])
            ->assertRedirect(route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'classroom_term_id' => $class->id]));
        $this->get(route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'classroom_term_id' => $class->id]))
            ->assertOk()->assertViewHas('selectedEnrollment', null)->assertSee('Juz 30 & 29')->assertDontSee('name="uas_score"', false);
    }

    public function test_transfer_revokes_the_previous_instructor_and_preserves_their_existing_values(): void
    {
        [$user, $enrollment, $term, $class] = $this->context();
        $workflow = app(TahfidzReportWorkflow::class);
        $first = $workflow->save($user, $enrollment, $this->values(), true, 0);
        $before = $first->fresh()->toArray();
        $this->actingAs($user);
        $other = $this->instructor('Guru Baru');
        $this->place($other, $enrollment);
        $this->post(route('guru.tahfidz-report.save', $enrollment), $this->values() + ['version' => 1, 'action' => 'final'])->assertForbidden();
        $this->get(route('guru.tahfidz-report.monitor', $class))->assertOk()->assertSee('Guru Baru')->assertSee('Isian sebelumnya');
        $workflow->save($other, $enrollment, array_replace($this->values(), ['uas_score' => 55]), true, 1);

        $this->actingAs($other)->get(route('guru.tahfidz-report.index', ['classroom_term_id' => $class->id, 'enrollment_id' => $enrollment->id]))
            ->assertOk()->assertSee('value="55.00"', false);
        $this->assertSame($before, $first->fresh()->toArray());
        $this->assertDatabaseCount('tahfidz_report_entries', 2);
    }

    public function test_admin_can_change_the_mode_for_one_semester(): void
    {
        [$guru, , $term] = $this->context();
        $otherTerm = AcademicTerm::create(['academic_year_id' => $term->academic_year_id, 'name' => 'Genap', 'semester' => 'genap']);
        $this->assertSame(AcademicTerm::TAHFIDZ_HALAQAH, $term->fresh()->tahfidz_report_mode);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Livewire::actingAs($admin, 'admin')->test(EditAcademicTerm::class, ['record' => $term->getRouteKey()])
            ->assertSee('Cara mengisi nilai Tahfidz')
            ->fillForm(['tahfidz_report_mode' => AcademicTerm::TAHFIDZ_TEACHER_SELECTION])
            ->call('save')->assertHasNoFormErrors();
        $this->assertTrue($term->fresh()->usesTeacherTahfidzSelection());
        $this->assertFalse($otherTerm->fresh()->usesTeacherTahfidzSelection());

        $this->actingAs($guru);
        $this->expectException(AuthorizationException::class);
        $term->fresh()->update(['tahfidz_report_mode' => AcademicTerm::TAHFIDZ_HALAQAH]);
    }

    public function test_teacher_selection_blocks_other_teachers_and_clears_scores_when_released(): void
    {
        [$wali, $enrollment, $term, $class] = $this->context();
        $other = $this->instructor('Ustadz Pemilih');
        $girl = Student::create(['name' => 'Santriwati', 'nis' => '004', 'gender' => 'female', 'status' => 'active']);
        $girlEnrollment = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id,
            'student_id' => $girl->id, 'status' => 'active']);
        $claim = route('guru.tahfidz-report.claim', $class);
        $release = route('guru.tahfidz-report.release', $enrollment);
        $save = route('guru.tahfidz-report.save', $enrollment);
        $list = route('guru.tahfidz-report.index', ['classroom_term_id' => $class->id]);
        $data = $this->values() + ['version' => 0, 'action' => 'final'];

        $this->actingAs($other)->post($claim, ['enrollment_id' => $enrollment->id])->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $term->update(['tahfidz_report_mode' => AcademicTerm::TAHFIDZ_TEACHER_SELECTION]);

        $this->actingAs($wali)->post($save, $data)->assertForbidden();
        $this->actingAs($other)->get($list)->assertOk()->assertSee('Santri Ikhwan')->assertDontSee('Santriwati');
        $this->post($claim, ['enrollment_id' => $girlEnrollment->id])->assertForbidden();
        $this->post($claim, ['enrollment_id' => $enrollment->id])->assertSessionHasNoErrors()
            ->assertRedirect(route('guru.tahfidz-report.index', [
                'academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'enrollment_id' => $enrollment->id,
            ]).'#isi-nilai');
        $this->post($save, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $enrollment->student_id, 'input_role' => 'guru_pilih_santri', 'input_by' => $other->id]);
        $oldValues = TahfidzReportEntry::sole()->toArray();

        $this->actingAs($wali)->get($list)->assertOk()->assertSee('Terkunci · Pengampu: Ustadz Pemilih')
            ->assertSee('Lihat guru pengampu')
            ->assertSee('value="'.$enrollment->id.'" disabled', false);
        $this->from($list)->post($claim, ['enrollment_id' => $enrollment->id])
            ->assertSessionHasErrors(['student' => 'Santri ini sudah dipilih oleh Ustadz Pemilih.']);
        $this->post($release, ['release_version' => 1])->assertForbidden();
        $this->post($save, $data)->assertForbidden();
        $this->get(route('guru.tahfidz-report.template', $term))->assertForbidden();
        $this->get(route('guru.tahfidz-report.monitor', $class))->assertOk()->assertSee('Guru pengisi')->assertSee('Ustadz Pemilih')
            ->assertViewHas('filledByInstructor', fn ($filled) => $filled[$enrollment->id]);
        $this->assertDatabaseCount('tahfidz_report_claims', 1);

        $this->actingAs($other)->get($list)->assertOk()
            ->assertSee('Semua isian Nilai Tahfidz Rapor santri ini akan dikosongkan.')
            ->assertSee('Lepas dan kosongkan nilai');
        $this->post($release, ['release_version' => 0])->assertSessionHasErrors('tahfidz');
        $this->assertNull(TahfidzReportClaim::sole()->released_at);
        $this->assertDatabaseCount('tahfidz_report_entries', 1);
        $this->post($release, ['release_version' => 1])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Pilihan untuk Santri Ikhwan dilepas. Semua isian Nilai Tahfidz Rapor dikosongkan.');
        $this->assertNotNull(TahfidzReportClaim::sole()->released_at);
        $this->post($release, ['release_version' => 1])->assertForbidden();
        $this->post($save, $data)->assertForbidden();

        $cleared = TahfidzReportEntry::where('version', 2)->sole();
        $emptyScores = array_fill_keys(array_keys(TahfidzReportWorkflow::FIELDS), null);
        $this->assertSame(TahfidzReportEntry::STATUS_CLEARED, $cleared->status);
        $this->assertSame($emptyScores, $cleared->only(array_keys($emptyScores)));
        $this->assertSame($oldValues, TahfidzReportEntry::findOrFail($oldValues['id'])->toArray());

        $this->actingAs($wali)->post($claim, ['enrollment_id' => $enrollment->id])->assertSessionHasNoErrors();
        $this->get($list)->assertOk()->assertSee('Pilihan Anda')->assertSee('0 dari 5 kolom terisi')->assertDontSee('Juz 30 & 29')
            ->assertViewHas('readyToSend', fn ($ready) => $ready->isEmpty())->assertViewHas('canDownloadReport', false);
        $this->get(route('guru.tahfidz-report.index', ['classroom_term_id' => $class->id, 'enrollment_id' => $enrollment->id]))
            ->assertOk()->assertViewHas('values', $emptyScores);
        $this->get(route('guru.tahfidz-report.monitor', $class))->assertOk()->assertDontSee('Isian sebelumnya')
            ->assertViewHas('filledByInstructor', fn ($filled) => ! $filled[$enrollment->id]);
        $this->post(route('guru.tahfidz-report.send', $term), ['drafts' => [$oldValues['id']]])->assertSessionHasErrors('drafts');
        $this->post($save, $data)->assertSessionHasErrors('tahfidz');
        $this->assertDatabaseCount('tahfidz_report_entries', 2);
        $this->post($save, array_replace($data, ['version' => 2, 'juz_tested' => 'Juz 27']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tahfidz_report_entries', ['version' => 3, 'status' => 'draft', 'input_by' => $wali->id, 'juz_tested' => 'Juz 27']);
        $this->assertDatabaseCount('tahfidz_report_claims', 1);

        $this->actingAs($admin);
        $term->update(['tahfidz_report_mode' => AcademicTerm::TAHFIDZ_HALAQAH]);
        $this->actingAs($other)->post($save, $data)->assertForbidden();
        $this->actingAs($wali)->get($list)->assertOk()->assertSee('Juz 27')->assertDontSee('Pilih santri dan isi nilai');
        $this->assertSame($oldValues, TahfidzReportEntry::findOrFail($oldValues['id'])->toArray());
    }

    public function test_release_clears_reviewed_scores_only_while_the_class_is_open(): void
    {
        [$wali, $enrollment, $term, $class] = $this->context();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $term->update(['tahfidz_report_mode' => AcademicTerm::TAHFIDZ_TEACHER_SELECTION]);

        $workflow = app(TahfidzReportWorkflow::class);
        $this->actingAs($wali);
        $workflow->updateSelection($wali, $enrollment);
        $workflow->save($wali, $enrollment, $this->values(), true, 0);
        $reviewed = $workflow->review($wali, $enrollment, 1);
        $ledger = DiniyyahLedgerSnapshot::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id,
            'title' => 'Leger kelas', 'status' => 'locked']);
        $sources = app(TahfidzReportSources::class);
        $studentIds = collect([$enrollment->student_id]);
        $before = $sources->load($class, $studentIds);
        $release = route('guru.tahfidz-report.release', $enrollment);

        $this->post($release, ['release_version' => $reviewed->version])->assertSessionHasErrors('tahfidz');
        $this->assertNull(TahfidzReportClaim::sole()->released_at);
        $this->assertDatabaseCount('tahfidz_report_entries', 2);
        $this->assertTrue($sources->resolve($before, $enrollment->student_id)['ready']);

        $ledger->update(['status' => 'draft']);
        $this->post($release, ['release_version' => $reviewed->version])->assertSessionHasNoErrors();
        $after = $sources->load($class, $studentIds);
        $this->assertNotSame($before['fingerprint'], $after['fingerprint']);
        $this->assertFalse($sources->resolve($after, $enrollment->student_id)['ready']);
        $this->assertSame('reviewed', $reviewed->fresh()->status);
    }

    public function test_release_keeps_legacy_source_but_clears_its_values_from_the_report(): void
    {
        [$teacher, $enrollment, $term, $class] = $this->context();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $term->update(['tahfidz_report_mode' => AcademicTerm::TAHFIDZ_TEACHER_SELECTION]);
        $legacy = TahfidzUasResult::create(['academic_term_id' => $term->id, 'student_id' => $enrollment->student_id,
            'juz_tested' => 'Juz lama', 'final_score' => 77, 'is_complete' => true, 'status' => 'validated']);
        $claim = route('guru.tahfidz-report.claim', $class);
        $release = route('guru.tahfidz-report.release', $enrollment);
        $form = route('guru.tahfidz-report.index', ['classroom_term_id' => $class->id, 'enrollment_id' => $enrollment->id]);

        $this->actingAs($teacher)->post($claim, ['enrollment_id' => $enrollment->id])->assertSessionHasNoErrors();
        $this->get($form)->assertOk()->assertSee('Juz lama');
        $this->post($release, ['release_version' => 0])->assertSessionHasNoErrors();
        $this->post($claim, ['enrollment_id' => $enrollment->id])->assertSessionHasNoErrors();
        $this->post($release, ['release_version' => 0])->assertSessionHasErrors('tahfidz');
        $this->assertNull(TahfidzReportClaim::sole()->released_at);
        $this->get($form)->assertOk()->assertDontSee('Juz lama');
        $this->assertSame('77.00', $legacy->fresh()->final_score);
    }

    public static function reportModes(): array
    {
        return [
            'halaqoh' => [AcademicTerm::TAHFIDZ_HALAQAH, 'guru_halaqah'],
            'pilih sendiri' => [AcademicTerm::TAHFIDZ_TEACHER_SELECTION, 'guru_pilih_santri'],
        ];
    }

    #[DataProvider('reportModes')]
    public function test_sequential_saves_show_all_complete_drafts_even_with_a_class_selected(string $mode, string $inputRole): void
    {
        [$teacher, $first, $term, $class] = $this->context();
        $term->update(['tahfidz_report_mode' => $mode]);
        $student = Student::create(['name' => 'Santri Kedua', 'nis' => '006', 'gender' => 'male', 'status' => 'active']);
        $second = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id,
            'student_id' => $student->id, 'status' => 'active']);
        $this->place($teacher, $second);
        $third = $this->enrollInSecondClass($term);
        $this->place($teacher, $third);
        $this->actingAs($teacher);

        $draftIds = [];
        foreach ([$first, $second, $third] as $enrollment) {
            $classUrl = route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'classroom_term_id' => $enrollment->classroom_term_id]);
            if ($term->usesTeacherTahfidzSelection()) {
                if ($enrollment->is($third)) {
                    $this->get($classUrl)->assertOk()->assertViewHas('enrollments', fn ($roster) => $roster->isEmpty())
                        ->assertSee('Siap dikirim (2)');
                }
                $this->post(route('guru.tahfidz-report.claim', $enrollment->classroomTerm), ['enrollment_id' => $enrollment->id])
                    ->assertSessionHasNoErrors();
            }
            $this->post(route('guru.tahfidz-report.save', $enrollment), $this->values() + ['version' => 0])
                ->assertSessionHasNoErrors()->assertRedirect($classUrl);
            $draftIds[] = TahfidzReportEntry::where('student_id', $enrollment->student_id)->sole()->id;

            $page = $this->get($classUrl)->assertOk();
            $this->assertSame(count($draftIds), substr_count($page->getContent(), 'name="drafts[]"'));
            $page->assertSee('Siap dikirim ('.count($draftIds).')');
            foreach ($draftIds as $draftId) {
                $page->assertSee('name="drafts[]" value="'.$draftId.'"', false);
            }
        }
        $page->assertViewHas('enrollments', fn ($roster) => $roster->modelKeys() === [$third->id]);
        $sendSection = Str::between($page->getContent(), 'id="kirim-nilai"', '</section>');
        $this->assertStringNotContainsString('name="classroom_term_id"', $sendSection);

        $this->post(route('guru.tahfidz-report.send', $term), ['drafts' => $draftIds])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Nilai 3 santri sudah dikirim ke wali kelas untuk diperiksa.');
        foreach ([$first, $second, $third] as $enrollment) {
            $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $enrollment->student_id,
                'version' => 2, 'status' => 'final', 'input_by' => $teacher->id, 'input_role' => $inputRole]);
        }
    }

    public static function reportModesAndScores(): array
    {
        return self::reportModes() + [
            'tiga ujian tidak diadakan' => [AcademicTerm::TAHFIDZ_HALAQAH, 'guru_halaqah',
                ['sabaq_score' => '-', 'sabqi_score' => '-', 'manzil_score' => '-'], ['-', '-', '-'], '42.50', '85'],
            'ujian campuran' => [AcademicTerm::TAHFIDZ_TEACHER_SELECTION, 'guru_pilih_santri',
                ['sabaq_score' => 0, 'sabqi_score' => '-', 'manzil_score' => '82,5'], ['-', '-', 82.5], '55.83', '167,5'],
        ];
    }

    #[DataProvider('reportModesAndScores')]
    public function test_downloads_class_and_full_excel_and_reviewed_form_reaches_rapor(
        string $mode,
        string $inputRole,
        array $scores = [],
        array $expectedScores = [80.0, 81.5, 82.0],
        string $expectedAverage = '65.70',
        string $expectedPrintedTotal = '328,5',
    ): void {
        [$wali, $enrollment, $term, $class] = $this->context();
        $term->update(['tahfidz_report_mode' => $mode]);
        $instructor = $this->instructor('Guru Lintas Kelas');
        $this->place($instructor, $enrollment);
        $other = $this->enrollInSecondClass($term);
        $this->place($instructor, $other);
        $juzOnlyStudent = Student::create(['name' => 'Santri Baru Isi Juz', 'nis' => '005', 'gender' => 'male', 'status' => 'active']);
        $juzOnly = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $other->classroom_term_id,
            'student_id' => $juzOnlyStudent->id, 'status' => 'active']);
        $this->place($instructor, $juzOnly);
        $unassigned = Student::create(['name' => 'Santri Bukan Anggota', 'nis' => '004', 'gender' => 'male', 'status' => 'active']);
        ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $other->classroom_term_id, 'student_id' => $unassigned->id, 'status' => 'active']);
        TahfidzReportEntry::create($this->values() + ['academic_term_id' => $term->id, 'student_id' => $unassigned->id,
            'version' => 1, 'status' => 'draft', 'input_by' => $wali->id, 'recorded_by' => $wali->id, 'input_role' => $inputRole]);
        $archived = Student::create(['name' => 'Santri Arsip', 'nis' => '003', 'gender' => 'female', 'status' => 'inactive']);
        ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'student_id' => $archived->id, 'status' => 'active']);

        $this->actingAs($instructor);
        if ($term->usesTeacherTahfidzSelection()) {
            foreach ([$enrollment, $other, $juzOnly] as $candidate) {
                $this->post(route('guru.tahfidz-report.claim', $candidate->classroomTerm), ['enrollment_id' => $candidate->id])->assertSessionHasNoErrors();
            }
        }
        $this->actingAs($instructor)->get(route('guru.tahfidz-report.index'))->assertOk()
            ->assertSee('Santri Ikhwan')->assertSee('Santri Kelas Kedua')->assertDontSee('Santri Bukan Anggota')
            ->assertSee('Laporan Excel tersedia setelah Anda menyimpan nilai Tahfidz.')->assertDontSee('Unduh semua kelas');
        $this->get(route('guru.tahfidz-report.template', $term))->assertRedirect()
            ->assertSessionHasErrors('report');

        $this->post(route('guru.tahfidz-report.save', $enrollment), $scores + $this->values() + ['version' => 0, 'action' => 'final'])
            ->assertSessionHasNoErrors();
        $this->post(route('guru.tahfidz-report.save', $other), ['sabaq_score' => 70, 'version' => 0, 'action' => 'draft'])
            ->assertSessionHasNoErrors();
        $this->post(route('guru.tahfidz-report.save', $other), ['sabaq_score' => 76, 'version' => 1])
            ->assertSessionHasNoErrors();
        $this->post(route('guru.tahfidz-report.save', $juzOnly), ['juz_tested' => 'Juz 30', 'version' => 0])
            ->assertSessionHasNoErrors();
        $draft = TahfidzReportEntry::where('student_id', $enrollment->student_id)->sole();
        $this->assertSame('draft', $draft->status);
        if (in_array('-', $expectedScores, true)) {
            $form = route('guru.tahfidz-report.index', ['academic_term_id' => $term->id, 'enrollment_id' => $enrollment->id]);
            $this->get($form)->assertOk()->assertSee('value="-"', false);
        }
        $this->get(route('guru.tahfidz-report.index', ['academic_term_id' => $term->id]))->assertOk()
            ->assertViewHas('readyToSend', fn ($ready) => $ready->modelKeys() === [$enrollment->id])
            ->assertSee('Periksa nilai sebelum dikirim')->assertSee('Sudah benar')->assertSee('Kirim ke Wali Kelas')
            ->assertSee('Unduh laporan nilai Tahfidz')->assertSee('Unduh semua kelas');

        $classWorkbook = $this->downloadReport($term, $class);
        $classSheet = $classWorkbook->getActiveSheet();
        $this->assertSame(['NIS', 'Nama Santri', 'Kelas', 'Juz yang diujikan', 'Nilai Ujian Tahfidz', 'Sabaq', 'Sabqi', 'Manzil', 'Status Nilai'],
            $classSheet->rangeToArray('A4:I4')[0]);
        $this->assertSame(['001', 'Santri Ikhwan', 'Kelas Ikhwan', 'Juz 30 & 29', 0.0, ...$expectedScores, 'Disimpan sementara'],
            $classSheet->rangeToArray('A5:I5', null, false, false)[0]);
        $this->assertSame(5, $classSheet->getHighestDataRow());
        $classWorkbook->disconnectWorksheets();

        $full = $this->downloadReport($term);
        $sheet = $full->getActiveSheet();
        $this->assertSame(6, $sheet->getHighestDataRow());
        $this->assertSame(['002', 'Santri Kelas Kedua', 'Kelas Lanjutan', null, null, 76.0, null, null, 'Disimpan sementara'],
            $sheet->rangeToArray('A6:I6', null, false, false)[0]);
        $full->disconnectWorksheets();
        $this->post(route('guru.tahfidz-report.send', $term), ['drafts' => [$draft->id], 'classroom_term_id' => $class->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Nilai 1 santri sudah dikirim ke wali kelas untuk diperiksa.');
        $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $enrollment->student_id, 'input_by' => $instructor->id, 'input_role' => $inputRole, 'status' => 'final']);
        $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $other->student_id, 'status' => 'draft', 'sabaq_score' => 70]);

        $this->actingAs($wali)->get(route('guru.tahfidz-report.monitor', $class))->assertOk()
            ->assertViewHas('filledByInstructor', fn ($filled) => $filled[$enrollment->id])
            ->assertViewHas('enrollments', fn ($classEnrollments) => $classEnrollments->modelKeys() === [$enrollment->id])
            ->assertSee('Siap diperiksa')->assertSee('Guru Lintas Kelas');
        $this->post(route('guru.tahfidz-report.review', $enrollment), ['version' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $enrollment->student_id, 'status' => 'reviewed', 'input_role' => $inputRole]);

        $subject = DiniyyahSubject::create(['code' => 'fiqih', 'name' => 'Fiqih']);
        $classSubject = DiniyyahClassSubject::create(['classroom_term_id' => $class->id, 'subject_id' => $subject->id,
            'assessment_method' => 'direct_final', 'is_active' => true, 'appears_on_ledger' => true]);
        $set = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $classSubject->id, 'title' => 'Fiqih',
            'assessment_method' => 'direct_final', 'status' => 'validated', 'appears_on_ledger' => true, 'kkm' => 70]);
        app(DiniyyahAssessmentComponentBuilder::class)->createDefaults($set);
        DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $set->id, 'class_enrollment_id' => $enrollment->id,
            'final_score' => 85, 'is_complete' => true]);

        $this->post(route('diniyyah.ledger.generate', $class))->assertSessionHasNoErrors();
        $snapshot = DiniyyahLedgerSnapshot::sole();
        $cells = $snapshot->rows()->sole()->cells()->get()->keyBy('column_key');
        $this->assertSame($expectedAverage, $cells['combined_average']->value_numeric);
        $this->post(route('diniyyah.ledger.lock', $snapshot))->assertSessionHasNoErrors();
        $card = ReportCard::where('class_enrollment_id', $enrollment->id)->firstOrFail();
        $tahfidzKeys = ['tahfidz_sabaq', 'tahfidz_sabqi', 'tahfidz_manzil'];
        $this->assertSame(['tahfidz_juz' => 'Juz 30 & 29', 'tahfidz_uas' => '0.00'] + array_combine($tahfidzKeys,
            array_map(fn ($score) => is_numeric($score) ? number_format($score, 2, '.', '') : $score, $expectedScores)),
            $card->snapshots()->latest('id')->first()->snapshot_data['print']['tahfidz']);
        $page = app(ReportCardPrintService::class)->page($card);
        $this->assertSame([], $page['missing']);
        $printed = collect($page['cells'])->keyBy('address');
        $this->assertSame('0', $printed['J26']['text']);
        $this->assertSame($expectedPrintedTotal, $printed['J35']['text']);
        foreach (['J28', 'J29', 'J30'] as $index => $address) {
            if ($expectedScores[$index] === '-') {
                $this->assertNull($cells[$tahfidzKeys[$index]]->value_numeric);
                $this->assertSame('-', $printed[$address]['text']);
            }
        }
    }

    public function test_send_requires_every_complete_draft_and_preserves_incomplete_drafts_and_prior_versions(): void
    {
        [$teacher, $first, $term, $class] = $this->context();
        $second = $this->enrollInSecondClass($term);
        $this->place($teacher, $second);
        $student = Student::create(['name' => 'Santri Draf Belum Lengkap', 'nis' => '008', 'gender' => 'male', 'status' => 'active']);
        $third = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id,
            'student_id' => $student->id, 'status' => 'active']);
        $this->place($teacher, $third);
        $workflow = app(TahfidzReportWorkflow::class);
        $firstDraft = $workflow->save($teacher, $first, $this->values(), false, 0);
        $secondDraft = $workflow->save($teacher, $second, $this->values(), false, 0);
        $incomplete = $workflow->save($teacher, $third, ['sabaq_score' => 76], false, 0);
        $originals = [$firstDraft->fresh()->toArray(), $secondDraft->fresh()->toArray(), $incomplete->fresh()->toArray()];
        $send = route('guru.tahfidz-report.send', $term);

        $this->actingAs($teacher)->get(route('guru.tahfidz-report.monitor', $class))->assertOk()
            ->assertViewHas('states', fn ($states) => $states[$first->id]['status'] === 'draft');
        $this->post($send, [])->assertSessionHasErrors('drafts');
        $this->post($send, ['drafts' => [$firstDraft->id]])->assertSessionHasErrors('drafts');
        $payload = ['drafts' => [$firstDraft->id, $secondDraft->id]];
        $this->post($send, $payload + ['classroom_term_id' => $class->id])->assertSessionHasErrors('drafts');
        $this->assertDatabaseCount('tahfidz_report_entries', 3);
        $this->post($send, $payload)->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Nilai 2 santri sudah dikirim ke wali kelas untuk diperiksa.');
        $this->assertSame($originals[0], $firstDraft->fresh()->toArray());
        $this->assertSame($originals[1], $secondDraft->fresh()->toArray());
        $this->assertSame($originals[2], TahfidzReportEntry::where('student_id', $third->student_id)->sole()->toArray());
        foreach ([$first, $second] as $enrollment) {
            $this->assertDatabaseHas('tahfidz_report_entries', ['student_id' => $enrollment->student_id,
                'status' => 'final', 'version' => 2, 'input_by' => $teacher->id, 'uas_score' => 0]);
        }
        $this->post($send, $payload)->assertSessionHasErrors('drafts');
        $this->assertDatabaseCount('tahfidz_report_entries', 5);
    }

    public function test_batch_send_rolls_back_when_a_draft_changes_or_its_class_locks(): void
    {
        [$teacher, $first, $term] = $this->context();
        $second = $this->enrollInSecondClass($term);
        $this->place($teacher, $second);
        $workflow = app(TahfidzReportWorkflow::class);
        $firstDraft = $workflow->save($teacher, $first, $this->values(), false, 0);
        $oldSecondDraft = $workflow->save($teacher, $second, $this->values(), false, 0);
        $newSecondDraft = $workflow->save($teacher, $second, array_replace($this->values(), ['sabaq_score' => 95]), false, 1);
        $send = route('guru.tahfidz-report.send', $term);

        $this->actingAs($teacher)->post($send, ['drafts' => [$firstDraft->id, $oldSecondDraft->id]])
            ->assertSessionHasErrors('drafts');
        $this->assertDatabaseCount('tahfidz_report_entries', 3);

        DiniyyahLedgerSnapshot::create(['academic_term_id' => $term->id, 'classroom_term_id' => $second->classroom_term_id,
            'title' => 'Leger terkunci', 'status' => 'locked']);
        $this->post($send, ['drafts' => [$firstDraft->id, $newSecondDraft->id]])->assertSessionHasErrors('drafts');
        $this->assertDatabaseCount('tahfidz_report_entries', 3);
        $this->assertSame('95.00', $newSecondDraft->fresh()->sabaq_score);
        $this->assertSame('draft', $newSecondDraft->fresh()->status);

        $this->place($this->instructor('Pengampu Pengganti'), $first);
        $this->post($send, ['drafts' => [$firstDraft->id]])->assertSessionHasErrors('drafts');
        $this->assertDatabaseCount('tahfidz_report_entries', 3);
    }

    public function test_halaqah_selector_names_the_other_teacher_and_disables_their_student(): void
    {
        [$teacher, $ownEnrollment, $term, $class] = $this->context();
        $otherTeacher = $this->instructor('Ustadz Kelas Sebelah');
        $student = Student::create(['name' => 'Santri Halaqoh Lain', 'nis' => '006', 'gender' => 'male', 'status' => 'active']);
        $otherEnrollment = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id,
            'student_id' => $student->id, 'status' => 'active']);
        $this->place($otherTeacher, $otherEnrollment);
        $filters = ['academic_term_id' => $term->id, 'classroom_term_id' => $class->id];

        $this->actingAs($teacher)->get(route('guru.tahfidz-report.index', $filters))->assertOk()
            ->assertSee('Pilih santri dari Kelas Ikhwan')
            ->assertSee('Santri Ikhwan · NIS 001 · Halaqoh Anda')
            ->assertSee('Santri Halaqoh Lain · NIS 006 · Terkunci · Pengampu: Ustadz Kelas Sebelah')
            ->assertSee('value="'.$otherEnrollment->id.'" disabled', false);
        $this->get(route('guru.tahfidz-report.index', $filters + ['enrollment_id' => $ownEnrollment->id]))->assertOk()
            ->assertSee('Nilai Santri Ikhwan');
        $this->get(route('guru.tahfidz-report.index', $filters + ['enrollment_id' => $otherEnrollment->id]))->assertForbidden();
    }

    public function test_excel_upload_is_unavailable_and_existing_scores_remain_visible(): void
    {
        [$teacher, $enrollment, $term, $class] = $this->context();
        $entry = app(TahfidzReportWorkflow::class)->save($teacher, $enrollment, $this->values(), true, 0);

        $this->actingAs($teacher)->get(route('guru.tahfidz-report.index', ['classroom_term_id' => $class->id]))
            ->assertOk()->assertSee('Unduh laporan nilai Tahfidz')->assertSee('Juz 30 & 29')
            ->assertDontSee('type="file"', false)->assertDontSee('Unggah nilai');
        $report = $this->downloadReport($term, $class);
        $this->assertSame('Dikirim ke wali kelas', $report->getActiveSheet()->getCell('I5')->getValue());
        $report->disconnectWorksheets();
        $this->post("/guru/tahfidz-rapor/impor/{$term->id}", ['file' => UploadedFile::fake()->create('nilai-tahfidz.xlsx')])
            ->assertNotFound();

        $this->assertSame($entry->fresh()->toArray(), TahfidzReportEntry::sole()->toArray());
    }

    private function enrollInSecondClass(AcademicTerm $term): ClassEnrollment
    {
        $room = Classroom::create(['name' => 'Kelas Lanjutan']);
        $class = ClassroomTerm::create(['classroom_id' => $room->id, 'academic_term_id' => $term->id, 'name' => $room->name]);
        $student = Student::create(['name' => 'Santri Kelas Kedua', 'nis' => '002', 'gender' => 'male', 'status' => 'active']);

        return ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $class->id, 'student_id' => $student->id, 'status' => 'active']);
    }

    private function instructor(string $name, string $gender = 'male'): User
    {
        $user = User::factory()->create();
        $user->assignRole('guru');
        Teacher::create(['user_id' => $user->id, 'name' => $name, 'gender' => $gender, 'status' => 'active']);

        return $user;
    }

    private function place(User $user, ClassEnrollment $enrollment): void
    {
        $teacher = $user->teacher;
        $halaqah = TahfidzHalaqah::firstOrCreate([
            'academic_term_id' => $enrollment->academic_term_id, 'teacher_id' => $teacher->id,
        ], ['name' => 'Halaqoh '.$teacher->name]);
        app(PlacementService::class)->assignHalaqah($enrollment->academic_term_id, $enrollment->student_id, $halaqah->id);
    }

    private function downloadReport(AcademicTerm $term, ?ClassroomTerm $class = null): Spreadsheet
    {
        $response = $this->get(route('guru.tahfidz-report.template', ['term' => $term, 'classroom_term_id' => $class?->id]))
            ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(sys_get_temp_dir(), 'tahfidz-');
        try {
            file_put_contents($path, $response->streamedContent());

            return IOFactory::createReader('Xlsx')->load($path);
        } finally {
            unlink($path);
        }
    }
}
