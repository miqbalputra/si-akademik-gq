<?php

namespace Tests\Feature;

use App\Jobs\ExportDiniyyahLedgerExcel;
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassEnrollment;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentResult;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahClassJournal;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\DiniyyahScore;
use App\Models\DiniyyahSubject;
use App\Models\DiniyyahTeacherAssignment;
use App\Models\HomeroomAssignment;
use App\Models\ReportCard;
use App\Models\ReportExportRequest;
use App\Models\School;
use App\Models\Student;
use App\Models\TahfidzHalaqah;
use App\Models\TahfidzHalaqahMember;
use App\Models\TahfidzReportEntry;
use App\Models\TahfidzSemesterRecap;
use App\Models\TahfidzUasResult;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ClassGradeReadinessReport;
use App\Services\DiniyyahAssessmentComponentBuilder;
use App\Services\DiniyyahLedgerGenerator;
use App\Services\DiniyyahLedgerWorkflow;
use App\Services\DiniyyahScoreCalculator;
use App\Services\ReportCardGenerator;
use App\Services\ReportCardPrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DiniyyahWorkbookWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function context(string $practiceMethod = 'direct_final'): array
    {
        foreach (['guru', 'admin', 'kabag_diniyyah', 'kepala_sekolah'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $teachers = [];
        foreach (['wali', 'mapel', 'other'] as $key) {
            $user = User::factory()->create();
            $user->assignRole('guru');
            $teachers[$key] = Teacher::create(['user_id' => $user->id, 'name' => 'Guru '.$key, 'status' => 'active']);
        }
        $school = School::create(['name' => 'Sekolah uji workbook']);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2026/2027']);
        $term = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => 'Genap', 'semester' => 'genap']);
        $classroom = Classroom::create(['name' => 'M5 Akhwat Uji', 'level_name' => 'M5']);
        $ct = ClassroomTerm::create(['academic_term_id' => $term->id, 'classroom_id' => $classroom->id, 'name' => $classroom->name]);
        $homeroom = HomeroomAssignment::create(['classroom_term_id' => $ct->id, 'teacher_id' => $teachers['wali']->id]);
        $student = Student::create(['name' => 'Santri Uji', 'nis' => 'GAB-001', 'gender' => 'female', 'status' => 'active']);
        $enrollment = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $ct->id, 'student_id' => $student->id, 'status' => 'active']);
        $sets = [];
        foreach (['fiqih', 'suluk', 'praktik_ibadah'] as $code) {
            $subject = DiniyyahSubject::create(['code' => $code, 'name' => ucfirst($code)]);
            $cs = DiniyyahClassSubject::create(['classroom_term_id' => $ct->id, 'subject_id' => $subject->id, 'assessment_method' => 'direct_final', 'is_active' => true, 'appears_on_ledger' => true]);
            DiniyyahTeacherAssignment::create(['diniyyah_class_subject_id' => $cs->id, 'teacher_id' => $teachers['mapel']->id]);
            $method = $code === 'praktik_ibadah' ? $practiceMethod : 'direct_final';
            $sets[$code] = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $cs->id, 'title' => ucfirst($code), 'assessment_method' => $method,
                'status' => $method === 'direct_final' ? 'validated' : 'active', 'appears_on_ledger' => true, 'tested_material' => $code === 'praktik_ibadah' ? 'Wudhu' : null]);
            app(DiniyyahAssessmentComponentBuilder::class)->createDefaults($sets[$code]);
            if ($method === 'direct_final') {
                DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $sets[$code]->id, 'class_enrollment_id' => $enrollment->id, 'final_score' => 80, 'is_complete' => true]);
            }
        }
        $halaqah = TahfidzHalaqah::create(['academic_term_id' => $term->id, 'teacher_id' => $teachers['other']->id, 'name' => 'Halaqah Uji']);
        $member = TahfidzHalaqahMember::create(['tahfidz_halaqah_id' => $halaqah->id, 'student_id' => $student->id, 'class_enrollment_id' => $enrollment->id]);
        $recap = TahfidzSemesterRecap::create(['academic_term_id' => $term->id, 'student_id' => $student->id, 'tahfidz_halaqah_id' => $halaqah->id, 'tahfidz_halaqah_member_id' => $member->id, 'sabaq_semester_score' => 75, 'sabqi_score' => 85, 'manzil_average_score' => 90, 'status' => 'locked']);
        $uas = TahfidzUasResult::create(['academic_term_id' => $term->id, 'student_id' => $student->id, 'tahfidz_halaqah_id' => $halaqah->id, 'juz_tested' => 'Juz 28–30', 'final_score' => 70, 'is_complete' => true, 'status' => 'validated']);

        return compact('teachers', 'ct', 'term', 'student', 'enrollment', 'sets', 'homeroom', 'recap', 'uas');
    }

    public function test_suluk_is_only_editable_by_the_class_homeroom_even_if_a_subject_teacher_is_assigned(): void
    {
        $c = $this->context();
        $set = $c['sets']['suluk'];
        $set->update(['status' => 'active']);
        $this->actingAs($c['teachers']['mapel']->user)->get(route('guru.diniyyah-scores.edit', $set))->assertForbidden();
        $c['teachers']['mapel']->user->assignRole('admin');
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertForbidden();
        $this->actingAs($c['teachers']['wali']->user)->get(route('guru.diniyyah-scores.edit', $set))->assertOk()->assertSee('Suluk diisi wali kelas');
        $this->put(route('guru.diniyyah-scores.update', $set), ['scores' => [$c['enrollment']->id => [$set->components->sole()->id => 88]]])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('88.00', $set->results()->sole()->final_score);
        $this->get(route('guru.diniyyah-scores.index'))->assertOk()->assertSee('Suluk')->assertDontSee('Fiqih');
        $this->actingAs($c['teachers']['mapel']->user)->get(route('guru.diniyyah-scores.index'))->assertOk()->assertSee('Fiqih')->assertDontSee('Suluk diisi');
    }

    public function test_admin_can_read_and_export_class_readiness_without_editing_the_sources(): void
    {
        $c = $this->context('weighted');
        $admin = User::factory()->create()->assignRole('admin');
        $c['teachers']['wali']->update(['whatsapp' => '0812-3456-7890']);
        $practice = $c['sets']['praktik_ibadah'];
        $practice->update(['tested_material' => '-']);
        $presensi = $practice->components()->where('code', 'keaktifan_presensi')->sole();
        DiniyyahScore::create(['diniyyah_assessment_set_id' => $practice->id, 'diniyyah_score_component_id' => $presensi->id,
            'class_enrollment_id' => $c['enrollment']->id, 'score' => 0, 'status' => 'draft']);
        TahfidzReportEntry::create(['academic_term_id' => $c['term']->id, 'student_id' => $c['student']->id,
            'status' => 'draft', 'version' => 1, 'input_by' => $c['teachers']['other']->user_id, 'recorded_by' => $c['teachers']['other']->user_id,
            'juz_tested' => 'Juz 30', 'uas_score' => 0, 'sabaq_score' => 80, 'not_assessed_components' => ['manzil_score']]);
        $complete = Student::create(['name' => 'Santri Sudah Lengkap', 'nis' => 'GAB-100', 'gender' => 'female', 'status' => 'active']);
        $completeEnrollment = ClassEnrollment::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['ct']->id,
            'student_id' => $complete->id, 'status' => 'active']);
        foreach ($c['sets'] as $set) {
            DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $set->id, 'class_enrollment_id' => $completeEnrollment->id,
                'final_score' => 0, 'is_complete' => true]);
        }
        TahfidzReportEntry::create(['academic_term_id' => $c['term']->id, 'student_id' => $complete->id,
            'status' => 'reviewed', 'version' => 1, 'input_by' => $c['teachers']['other']->user_id, 'recorded_by' => $c['teachers']['other']->user_id,
            'juz_tested' => 'Juz 30', 'uas_score' => 0, 'sabaq_score' => 0, 'sabqi_score' => 80, 'not_assessed_components' => ['manzil_score']]);

        $index = route('admin.class-grade-readiness.index', ['classroom_term_id' => $c['ct']->id]);
        $pdfUrl = route('admin.class-grade-readiness.export', [$c['ct'], 'pdf']);
        $jpgUrl = route('admin.class-grade-readiness.export', [$c['ct'], 'jpg']);
        $this->actingAs($c['teachers']['wali']->user, 'admin')->get($index)->assertForbidden();
        $this->get($pdfUrl)->assertForbidden();
        $this->actingAs($admin, 'admin')->get($index)->assertOk()
            ->assertSee('Per nama santri')->assertSee('Per mapel Diniyyah')->assertSee('Per komponen Tahfidz')
            ->assertSee('Santri Uji')->assertSee('Santri Sudah Lengkap')
            ->assertSee('✓')->assertSee('×')
            ->assertViewHas('tables', function (array $tables): bool {
                $students = collect($tables[0]['rows'])->keyBy(0);
                $tahfidz = collect($tables[2]['rows'])->keyBy(0);

                return array_slice($students['Santri Sudah Lengkap'], 1, 3) === [true, true, false]
                    && array_slice($students['Santri Uji'], 1, 3) === [false, false, false]
                    && $tahfidz['Nilai Manzil'][1] === true
                    && $tahfidz['Nilai Sabqi'][1] === false;
            })
            ->assertSee('Isi Nilai Ujian.')->assertSee('Isi nama ujian Praktik Ibadah.')
            ->assertSee('Nilai Sabqi')->assertSee('Nilai Manzil')->assertDontSee('Ulangan Harian 2')
            ->assertDontSee('Periksa jurnal dan presensi untuk nilai Keaktifan/Presensi.')
            ->assertSee('Tanggal rapor')->assertSee('https://wa.me/6281234567890?text=', false)
            ->assertHeaderContains('Cache-Control', 'no-store');
        $pdf = $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $jpg = $this->get($jpgUrl)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($jpg->getContent())[2]);
        $this->get($jpgUrl.'?page=999')->assertNotFound();
        $this->assertDatabaseCount('diniyyah_ledger_snapshots', 0);
        $this->assertDatabaseCount('report_cards', 0);
        $this->assertDatabaseCount('tahfidz_report_entries', 2);
        $this->assertDatabaseHas('diniyyah_scores', ['diniyyah_assessment_set_id' => $practice->id, 'score' => 0]);
    }

    public function test_class_readiness_separates_tahfidz_review_from_missing_input(): void
    {
        $c = $this->context();
        TahfidzReportEntry::create(['academic_term_id' => $c['term']->id, 'student_id' => $c['student']->id, 'version' => 1,
            'status' => 'final', 'input_by' => $c['teachers']['other']->user_id, 'recorded_by' => $c['teachers']['other']->user_id,
            'juz_tested' => 'Juz 30', 'uas_score' => 0, 'sabaq_score' => 81, 'sabqi_score' => 82, 'manzil_score' => 83]);
        $report = app(ClassGradeReadinessReport::class)->build($c['ct']);
        $this->assertSame(['Tahfidz / Pemeriksaan nilai' => 'Periksa nilai Tahfidz yang sudah dikirim.'], $report['byStudent']->sole()['items']->all());
        $this->assertSame('Wali kelas', $report['byTopic']['Tahfidz']->sole()['owner']);
        $this->assertDatabaseCount('diniyyah_ledger_snapshots', 0);
    }

    public function test_admin_dashboard_checks_complete_reports_and_links_to_class_details_without_writing(): void
    {
        $c = $this->context();
        $this->actingAs($c['teachers']['wali']->user, 'admin');
        $this->assertFalse(\App\Filament\Widgets\ReportReadiness::canView());
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'admin');
        $c['term']->update(['is_active' => true, 'report_issue_date' => '2026-06-20']);
        $c['ct']->diniyyahClassSubjects()->update(['kkm' => 70]);
        $url = route('admin.class-grade-readiness.index', ['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['ct']->id]);
        \Livewire\Livewire::test(\App\Filament\Widgets\ReportReadiness::class)
            ->assertSee('0 dari 1 kelas siap cetak')->assertSee($url)->assertSee($c['ct']->name);
        $this->assertDatabaseCount('diniyyah_ledger_snapshots', 0);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['teachers']['wali']->user);
        $card = ReportCard::sole();
        $this->get($url)->assertOk()->assertSee('Belum siap cetak')->assertSee('Keputusan kenaikan kelas');
        app(\App\Services\ReportCardPrintOptions::class)->save($card, ['promotion_status' => 'promoted', 'next_class' => 'M6'], $admin);
        $this->assertSame([], app(\App\Services\ReportCardPrintService::class)->readiness($card));
        $before = $card->snapshots()->count();
        \Livewire\Livewire::test(\App\Filament\Widgets\ReportReadiness::class)
            ->assertSee('1 dari 1 kelas siap cetak')->assertSee('Siap cetak');
        $this->get($url)->assertOk()->assertSee('Siap cetak');
        $cells = $snapshot->rows()->sole()->cells();
        $this->assertSame(1, (clone $cells)->where('column_key', 'tahfidz_uas')->update(['value_numeric' => null, 'value_text' => null]));
        $key = collect($snapshot->snapshot_data['columns'])->firstWhere('source_type', 'diniyyah_assessment_set')['key'];
        $this->assertSame(1, (clone $cells)->where('column_key', $key)->update(['value_numeric' => null]));
        \Livewire\Livewire::test(\App\Filament\Widgets\ReportReadiness::class)
            ->assertSee('0 dari 1 kelas siap cetak')->assertSee('Diniyyah, Tahfidz');
        $this->assertSame($before, $card->snapshots()->count());
        $this->assertSame('draft', $card->fresh()->status);
    }

    public function test_class_readiness_shows_print_blockers_after_the_ledger_is_locked(): void
    {
        $c = $this->context();
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['teachers']['wali']->user);
        $card = ReportCard::sole();

        $report = app(ClassGradeReadinessReport::class)->build($c['ct']);
        $this->assertSame('Peringkat pada leger terkunci', $report['ranking']);
        $this->assertTrue($report['byTopic']->has('Rapor'));
        $this->assertFalse($report['byTopic']->has('Tahfidz'));
        $student = $report['byStudent']->sole();
        $this->assertSame($c['student']->name, $student['name']);
        $this->assertStringContainsString('Lengkapi Keputusan kenaikan kelas.', $student['items']['Rapor / Kelengkapan cetak F4']);
        $this->assertSame('draft', $card->refresh()->status);
    }

    public function test_report_guide_is_read_only_scoped_by_assignment_and_uses_actual_ledger_readiness(): void
    {
        $c = $this->context();
        $guide = route('guru.report-workflow', ['classroom_term_id' => $c['ct']->id]);
        $wali = $c['teachers']['wali']->user;
        $pengampu = $c['teachers']['mapel']->user;
        $this->actingAs($c['teachers']['other']->user)->get($guide)->assertForbidden();
        $this->actingAs($pengampu)->get($guide)->assertOk()
            ->assertSee('Penilaian yang Anda isi')->assertDontSee('Segarkan draf leger')->assertDontSee('Periksa presensi');
        $this->get(route('guru.diniyyah-scores.index', ['classroom_term_id' => $c['ct']->id + 100]))->assertForbidden();

        $this->actingAs($wali)->get($guide)->assertOk()
            ->assertSee('Buat dan tinjau rekap')->assertSee('Periksa presensi');
        $this->assertDatabaseCount('diniyyah_ledger_snapshots', 0);
        $this->assertDatabaseCount('report_cards', 0);
        $this->post(route('diniyyah.ledger.generate', $c['ct']))->assertRedirect();
        $snapshot = DiniyyahLedgerSnapshot::sole();
        $this->get($guide)->assertOk()->assertSee('Tinjau rekap sebelum dikunci')->assertDontSee('Perbarui dan tinjau rekap');
        $c['uas']->update(['final_score' => 71]);
        $savedSnapshot = $snapshot->fresh(['rows.cells'])->toArray();
        $this->get($guide)->assertOk()->assertSee('Data Tahfidz berubah')->assertSee('Buka dan tinjau rekap terbaru');
        $this->assertSame($savedSnapshot, $snapshot->fresh(['rows.cells'])->toArray());

        $subject = DiniyyahSubject::create(['code' => 'adab', 'name' => 'Adab']);
        $c['ct']->diniyyahClassSubjects()->create(['subject_id' => $subject->id, 'assessment_method' => 'direct_final']);
        $this->get($guide)->assertOk()->assertSee('Mata pelajaran Adab belum selesai input nilai Diniyyah.');
        $this->from(route('diniyyah.ledger.show', $snapshot))->post(route('diniyyah.ledger.lock', $snapshot))
            ->assertSessionHasErrors('ledger');
        $this->assertSame('draft', $snapshot->fresh()->status);
        $this->assertDatabaseCount('report_cards', 0);
        $this->assertSame('80.00', $c['sets']['suluk']->results()->sole()->final_score);
    }

    public function test_daily_zeros_in_legacy_recap_and_saved_ledger_do_not_count_toward_average(): void
    {
        $c = $this->context();
        $c['recap']->update(['sabaq_semester_score' => 0, 'sabqi_score' => 0, 'manzil_average_score' => 0]);
        $ledger = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        $cells = $ledger->rows()->sole()->cells()->get()->keyBy('column_key');
        $this->assertSame('77.50', $cells['combined_average']->value_numeric);
        foreach (['tahfidz_sabaq', 'tahfidz_sabqi', 'tahfidz_manzil'] as $key) {
            $this->assertSame('-', $cells[$key]->scoreValue());
            $cells[$key]->update(['value_numeric' => 0, 'value_text' => '0']);
        }
        $cells['combined_average']->update(['value_numeric' => 44.29]);
        $view = app(\App\Services\DiniyyahLedgerPresentation::class)->build($ledger->fresh());
        $values = $view['rows'][0]['values'];
        $this->assertSame('77.50', $values['combined_average']['raw']);
        $this->assertSame('-', $values['tahfidz_sabaq']['display']);
        $this->assertSame('0.00', $cells['tahfidz_sabaq']->fresh()->value_numeric);
        $this->assertSame('44.29', $cells['combined_average']->fresh()->value_numeric);
    }

    public function test_homeroom_lock_sends_integer_rank_to_the_report_card_database(): void
    {
        $c = $this->context();
        $wali = $c['teachers']['wali']->user;
        $ledger = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], $wali->id, true);
        $rank = $ledger->rows()->sole()->cells()->where('column_key', 'combined_rank')->sole();
        $this->assertSame('1.00', $rank->value_numeric);

        // SQLite silently converts decimal strings on insert, unlike PostgreSQL.
        $ranks = [];
        ReportCard::creating(function (ReportCard $card) use (&$ranks) {
            $ranks[] = $card->getAttributes()['rank_in_class'];
        });
        $this->actingAs($wali)->from(route('diniyyah.ledger.show', $ledger))
            ->post(route('diniyyah.ledger.lock', $ledger), ['review_version' => $ledger->reviewVersion()])
            ->assertSessionHasNoErrors();

        $this->assertSame([1], $ranks);
        $this->assertSame('locked', $ledger->refresh()->status);
        $this->assertSame('1.00', $rank->refresh()->value_numeric);
    }

    public function test_homeroom_can_correct_juz_without_changing_sources_or_scores_and_print_it(): void
    {
        $c = $this->context();
        $wali = $c['teachers']['wali']->user;
        $ledger = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], $wali->id, true);
        $show = route('diniyyah.ledger.show', $ledger);
        $edit = route('diniyyah.ledger.juz', $ledger);
        $text = 'Juz 30, 29 & 28 (Al Hadid - An Najm)';
        $input = ['text' => $text, 'review_version' => $ledger->reviewVersion(), 'enrollment_id' => $c['enrollment']->id];
        $cells = fn () => $ledger->rows()->sole()->cells()->orderBy('column_key')->pluck('value_numeric', 'column_key')->all();
        $scores = $cells();
        $this->actingAs($c['teachers']['mapel']->user)->putJson($edit, $input)->assertForbidden();
        $this->actingAs($wali)->get($show)->assertOk()->assertSee('Edit Juz UAS Tahfidz');
        $this->putJson($edit, ['enrollment_id' => 99999] + $input)->assertNotFound();
        $this->putJson($edit, ['text' => 'Juz 31'] + $input)->assertJsonValidationErrors('text');
        $this->putJson($edit, $input)->assertOk()->assertJsonPath('text', $text);
        $this->putJson($edit, $input)->assertStatus(409);
        $this->assertSame($scores, $cells());
        $this->assertSame('Juz 28–30', $c['uas']->fresh()->juz_tested);
        $this->assertNotSame($input['review_version'], $ledger->refresh()->reviewVersion());
        $c['sets']['fiqih']->update(['kkm' => 73]);
        $this->get($show)->assertOk()->assertSee($text);
        $this->assertSame($scores, $cells());
        $this->putJson($edit, ['restore' => '1', 'review_version' => $ledger->refresh()->reviewVersion()] + $input)
            ->assertOk()->assertJsonPath('text', 'Juz 28–30');
        $this->putJson($edit, ['review_version' => $ledger->refresh()->reviewVersion()] + $input)->assertOk();
        $c['uas']->update(['juz_tested' => 'Juz 30 & 29']);
        $this->get($show)->assertOk()->assertSee('Juz 30 & 29')->assertDontSee($text);
        $this->putJson($edit, ['review_version' => $ledger->refresh()->reviewVersion()] + $input)->assertOk();
        $this->from($show)->post(route('diniyyah.ledger.lock', $ledger), ['review_version' => $ledger->refresh()->reviewVersion()])->assertSessionHasNoErrors();
        $card = ReportCard::sole();
        $this->assertSame($text, app(ReportCardPrintService::class)->data($card)['tahfidz']['tahfidz_juz']);
        $this->get(route('report-cards.print', $card))->assertOk()->assertSee($text);
        $this->get($show)->assertOk()->assertDontSee('data-juz-edit');
        $this->putJson($edit, ['review_version' => $ledger->refresh()->reviewVersion()] + $input)->assertStatus(409);
    }

    public function test_draft_auto_sync_archives_only_changed_versions_and_blocks_stale_confirmation(): void
    {
        $c = $this->context();
        $wali = $c['teachers']['wali']->user;
        $ledger = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], $wali->id, true);
        $show = route('diniyyah.ledger.show', $ledger);
        $poll = fn () => route('diniyyah.ledger.changes', ['snapshot' => $ledger, 'version' => $ledger->reviewVersion()]);
        $lock = route('diniyyah.ledger.lock', $ledger);
        $old = $ledger->reviewVersion();
        $this->actingAs($c['teachers']['other']->user)->getJson($poll())->assertForbidden();
        $this->actingAs($wali)->get($show)->assertOk()->assertSee('Draf diperbarui otomatis')->assertSee($old);
        $this->getJson($poll())->assertJson(['changed' => false]);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 0);

        $c['uas']->update(['final_score' => 91]);
        $this->getJson($poll())->assertJson(['changed' => true]);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 0);
        $this->get($show)->assertOk();
        $this->assertEquals(91, $ledger->refresh()->rows()->sole()->cells()->where('column_key', 'tahfidz_uas')->sole()->value_numeric);
        $this->getJson($poll())->assertJson(['changed' => false]);
        $this->from($show)->post($lock, ['review_version' => $old])->assertSessionHasErrors('ledger');
        $this->assertDatabaseCount('report_cards', 0);
        $this->get($show)->assertOk();
        $this->assertDatabaseCount('diniyyah_ledger_versions', 1);

        \App\Models\StudentAttendance::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['ct']->id,
            'class_enrollment_id' => $c['enrollment']->id, 'student_id' => $c['student']->id, 'attendance_date' => '2026-05-10', 'status' => 'permission']);
        $this->get($show)->assertOk();
        $this->assertEquals(1, $ledger->rows()->sole()->cells()->where('column_key', 'attendance_permission')->sole()->value_numeric);
        $c['sets']['fiqih']->update(['kkm' => 74]);
        $this->get($show)->assertOk();
        $this->assertEquals(74, collect($ledger->refresh()->snapshot_data['columns'])->firstWhere('assessment_set_id', $c['sets']['fiqih']->id)['kkm']);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 3);
        $this->post($lock, ['review_version' => $ledger->reviewVersion()])->assertSessionHasNoErrors();
        $this->assertSame('locked', $ledger->refresh()->status);
        $final = $ledger->snapshot_data;
        $c['uas']->update(['final_score' => 99]);
        $this->get($show)->assertOk()->assertDontSee('data-draft-changes');
        $this->assertSame($final, $ledger->fresh()->snapshot_data);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 3);
    }

    public function test_draft_auto_sync_tracks_roster_and_class_kkm_without_rebuilding_unchanged_rows(): void
    {
        $c = $this->context();
        $wali = $c['teachers']['wali']->user;
        $ledger = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], $wali->id, true);
        $show = route('diniyyah.ledger.show', $ledger);
        $c['sets']['fiqih']->classSubject->update(['kkm' => 71]);
        $student = Student::create(['name' => 'Santri Baru', 'nis' => 'GAB-002', 'gender' => 'female', 'status' => 'active']);
        ClassEnrollment::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['ct']->id,
            'student_id' => $student->id, 'status' => 'active']);
        $this->actingAs($wali)->get($show)->assertOk()->assertSee('Santri Baru')->assertDontSee('Kunci rekap dan buat rapor');
        $this->assertSame(2, $ledger->rows()->count());
        $this->get($show)->assertOk();
        $this->assertDatabaseCount('diniyyah_ledger_versions', 1);
        $c['sets']['fiqih']->classSubject->update(['kkm' => 72]);
        $this->get($show)->assertOk();
        $this->assertEquals(72, collect($ledger->refresh()->snapshot_data['columns'])->firstWhere('assessment_set_id', $c['sets']['fiqih']->id)['kkm']);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 2);
    }

    public function test_homeroom_guide_prioritizes_available_tahfidz_review_while_other_scores_wait(): void
    {
        $c = $this->context();
        $c['term']->update(['is_active' => true]);
        $c['sets']['fiqih']->update(['status' => 'submitted']);
        $second = Student::create(['name' => 'Santri Belum Dikirim', 'nis' => 'GAB-002', 'gender' => 'female', 'status' => 'active']);
        ClassEnrollment::create(['academic_term_id' => $c['term']->id, 'classroom_term_id' => $c['ct']->id,
            'student_id' => $second->id, 'status' => 'active']);
        $first = TahfidzReportEntry::create(['academic_term_id' => $c['term']->id, 'student_id' => $c['student']->id,
            'status' => 'final', 'version' => 1, 'input_by' => $c['teachers']['other']->user_id, 'recorded_by' => $c['teachers']['other']->user_id,
            'juz_tested' => 'Juz 30', 'uas_score' => 80, 'sabaq_score' => 80, 'sabqi_score' => 80, 'manzil_score' => 80]);

        $this->actingAs($c['teachers']['wali']->user)->get(route('guru.report-workflow'))->assertOk()
            ->assertViewHas('classroom', fn ($class) => $class->is($c['ct']))
            ->assertSee('Mata pelajaran Fiqih belum selesai input nilai Diniyyah.')
            ->assertSee('Santri Belum Dikirim')->assertSee('Periksa Tahfidz 1 santri')
            ->assertSee(route('guru.tahfidz-report.monitor', ['classroom' => $c['ct'], 'status' => 'review']))
            ->assertDontSee('Buat dan tinjau rekap');
        $this->assertSame('final', $first->fresh()->status);
        $this->assertDatabaseCount('tahfidz_report_entries', 1);
        $this->assertDatabaseCount('diniyyah_ledger_snapshots', 0);
        $this->assertDatabaseCount('report_cards', 0);
    }

    public function test_only_the_homeroom_can_generate_read_and_export_the_combined_ledger(): void
    {
        $c = $this->context();
        $this->actingAs($c['teachers']['wali']->user)->post(route('diniyyah.ledger.generate', $c['ct']))->assertRedirect();
        $snapshot = DiniyyahLedgerSnapshot::sole();
        $this->get(route('diniyyah.ledger.show', $snapshot))->assertOk()->assertSee('UAS Tahfidz')->assertSee('Juz 28–30')->assertSee('>560</td>', false);
        $row = $snapshot->rows()->with('cells')->sole();
        $this->assertSame('240.00', $row->total_diniyyah_score);
        $this->assertSame('560.00', $row->cells->firstWhere('column_key', 'combined_total')->value_numeric);
        $this->get(route('diniyyah.ledger.export-excel', $snapshot))->assertOk();
        $pdf = $this->get(route('diniyyah.ledger.export-pdf', $snapshot))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        if (getenv('WORKBOOK_LEDGER_QA') === '1') {
            Storage::disk('local')->put('ledger-qa/combined.pdf', $pdf->getContent());
            Storage::disk('local')->put('ledger-qa/combined.xlsx', $this->get(route('diniyyah.ledger.export-excel', $snapshot))->streamedContent());
            Storage::disk('local')->put('ledger-qa/combined.html', $this->get(route('diniyyah.ledger.show', $snapshot))->getContent());
        }
        foreach (['mapel', 'other'] as $key) {
            $user = $c['teachers'][$key]->user;
            $user->assignRole(['admin', 'kabag_diniyyah', 'kepala_sekolah']);
            $this->actingAs($user)->get(route('diniyyah.ledger.show', $snapshot))->assertForbidden();
            $this->post(route('diniyyah.ledger.generate', $c['ct']))->assertForbidden();
            $this->get(route('diniyyah.ledger.export-excel', $snapshot))->assertForbidden();
            $this->get(route('diniyyah.ledger.export-pdf', $snapshot))->assertForbidden();
            $this->post(route('diniyyah.ledger.lock', $snapshot))->assertForbidden();
        }
    }

    public function test_optional_daily_columns_are_averaged_and_journal_attendance_cannot_be_forged(): void
    {
        $c = $this->context();
        $set = $c['sets']['fiqih'];
        $set->components()->delete();
        $set->update(['assessment_method' => 'weighted', 'daily_weight' => 40, 'exam_weight' => 60, 'status' => 'active']);
        app(DiniyyahAssessmentComponentBuilder::class)->createDefaults($set);
        $components = $set->components()->get()->keyBy('code');
        DiniyyahScore::create(['diniyyah_assessment_set_id' => $set->id, 'diniyyah_score_component_id' => $components['keaktifan_presensi']->id, 'class_enrollment_id' => $c['enrollment']->id, 'score' => 60]);
        $this->actingAs($c['teachers']['mapel']->user)->put(route('guru.diniyyah-scores.update', $set), ['scores' => [$c['enrollment']->id => [
            $components['keaktifan_presensi']->id => 100,
            $components['ulangan_harian_1']->id => 80,
            $components['ulangan_harian_2']->id => null,
            $components['nilai_tugas']->id => null,
            $components['nilai_ujian_mentah']->id => 90,
        ]]])->assertRedirect()->assertSessionHasNoErrors();
        $result = $set->results()->sole();
        $this->assertSame('70.00', $result->daily_raw_score);
        $this->assertSame('82.00', $result->final_score);
        $this->assertTrue($result->is_complete);
        $this->assertSame('60.00', $components['keaktifan_presensi']->scores()->sole()->score);
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertOk()
            ->assertSee('>(opsional)</span>', false)
            ->assertSee('>(bawaan)</span>', false)
            ->assertSee('>Wajib diisi</span>', false)
            ->assertSee('>Otomatis</span>', false)
            ->assertSee('data-label="Nilai Ujian (wajib diisi)"', false)
            ->assertSee('data-label="Ulangan Harian 2 (opsional)"', false)
            ->assertSee('data-label="Keaktifan/Presensi"', false)
            ->assertSee('aria-required="true"', false);

        $this->actingAs($c['teachers']['wali']->user)->post(route('diniyyah.ledger.seal-diniyyah', $c['ct']))->assertSessionHasNoErrors();
        DiniyyahClassJournal::create(['diniyyah_teacher_assignment_id' => $set->classSubject->teacherAssignments()->sole()->id,
            'date' => '2027-03-10', 'session_hour' => '1', 'material' => 'Fiqih', 'jp_count' => 1]);
        $this->assertSame('active', $set->fresh()->status);
        $this->assertSame('60.00', $components['keaktifan_presensi']->scores()->sole()->score);
        $this->assertSame('82.00', $result->fresh()->final_score);
    }

    public function test_expired_homeroom_assignment_revokes_detail_and_queued_download_access(): void
    {
        $c = $this->context();
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        $request = ReportExportRequest::create(['requested_by' => $c['teachers']['wali']->user_id, 'export_type' => 'diniyyah_ledger_excel', 'filters' => ['snapshot_id' => $snapshot->id], 'status' => 'completed', 'file_path' => 'ledger-qa/test.xlsx']);
        $c['homeroom']->update(['ends_at' => today()->subDay()]);
        $this->actingAs($c['teachers']['wali']->user)->get(route('diniyyah.ledger.show', $snapshot))->assertForbidden();
        $this->get(route('diniyyah.ledger.download', $request))->assertForbidden();
        $this->get(route('guru.diniyyah-scores.edit', $c['sets']['suluk']))->assertForbidden();
    }

    public function test_weighted_final_score_uses_the_unrounded_average_like_the_workbook(): void
    {
        $c = $this->context();
        $set = $c['sets']['fiqih'];
        $set->components()->delete();
        $set->update(['assessment_method' => 'weighted', 'daily_weight' => 40, 'exam_weight' => 60, 'status' => 'active']);
        app(DiniyyahAssessmentComponentBuilder::class)->createDefaults($set);
        foreach ($set->components()->get() as $component) {
            if ($component->code === 'nilai_tugas') {
                continue;
            }
            DiniyyahScore::create(['diniyyah_assessment_set_id' => $set->id, 'diniyyah_score_component_id' => $component->id, 'class_enrollment_id' => $c['enrollment']->id, 'score' => $component->code === 'ulangan_harian_2' ? 60.02 : 60.01]);
        }
        $result = app(DiniyyahScoreCalculator::class)->calculate($set, $c['enrollment']);
        $this->assertSame('60.01', $result->final_score);
    }

    public function test_missing_unvalidated_or_ambiguous_tahfidz_does_not_become_zero_or_a_final_total(): void
    {
        $c = $this->context();
        $c['uas']->update(['status' => 'draft']);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        $this->assertNull($snapshot->rows()->sole()->cells()->where('column_key', 'combined_total')->sole()->value_numeric);
        $this->assertGreaterThan(0, $snapshot->snapshot_data['summary']['blocking_issues']);
        $this->expectException(\DomainException::class);
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['teachers']['wali']->user);
    }

    public function test_autosave_is_visible_to_homeroom_and_incomplete_subjects_block_lock(): void
    {
        $c = $this->context();
        $set = $c['sets']['fiqih'];
        $set->results()->delete();
        $c['sets']['praktik_ibadah']->results()->delete();
        $live = route('guru.report-workflow.diniyyah', $c['ct']);
        $seal = route('diniyyah.ledger.seal-diniyyah', $c['ct']);
        $teacher = $c['teachers']['mapel']->user;
        $wali = $c['teachers']['wali']->user;
        $this->actingAs($teacher)->get($live)->assertForbidden();
        $this->post($seal)->assertForbidden();
        $this->actingAs($wali)->get($live)->assertOk()->assertSee('Mata pelajaran Fiqih belum selesai input nilai Diniyyah.')
            ->assertSee($c['teachers']['mapel']->name)->assertSee('Kunci Leger Diniyyah');
        $this->post($seal)->assertSessionHasErrors('ledger');
        $this->assertDatabaseCount('diniyyah_ledger_snapshots', 0);

        $this->actingAs($teacher)->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => [[
            'enrollment_id' => $c['enrollment']->id, 'component_id' => $set->components()->sole()->id, 'score' => 0, 'original' => null,
        ]]])->assertOk()->assertJsonPath('rows.0.final_score', '0.00');
        $this->actingAs($wali)->get($live)->assertOk()->assertSee('0.00')
            ->assertDontSee('Mata pelajaran Fiqih belum selesai input nilai Diniyyah.')
            ->assertSee('Mata pelajaran Praktik_ibadah belum selesai input nilai Diniyyah.');
        $this->post($seal)->assertSessionHasErrors('ledger');
        $this->assertDatabaseCount('report_cards', 0);
    }

    public function test_homeroom_can_lock_diniyyah_while_tahfidz_is_incomplete(): void
    {
        $c = $this->context();
        $c['uas']->update(['status' => 'draft']);
        $this->actingAs($c['teachers']['wali']->user)->post(route('diniyyah.ledger.seal-diniyyah', $c['ct']))->assertSessionHasNoErrors();
        $snapshot = DiniyyahLedgerSnapshot::sole();
        $this->assertTrue($snapshot->diniyyahIsLocked());
        $this->assertSame('draft', $snapshot->status);
        $this->assertDatabaseCount('report_cards', 0);
        $sealed = $snapshot->snapshot_data['diniyyah_sealed_scores'];
        $c['uas']->update(['status' => 'validated']);
        $show = route('diniyyah.ledger.show', $snapshot);
        $this->get($show)->assertOk()->assertSee('Rekap gabungan siap dikunci')->assertSee('Nilai Diniyyah sudah terkunci');
        $this->assertSame($sealed, $snapshot->refresh()->snapshot_data['diniyyah_sealed_scores']);
        $this->assertTrue($snapshot->diniyyahIsLocked());
        $this->assertSame('draft', $snapshot->status);
        $this->assertDatabaseCount('report_cards', 0);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 1);
        $before = $snapshot->snapshot_data;
        $c['sets']['fiqih']->results()->update(['final_score' => 10]);
        $this->get($show)->assertOk()->assertSee('Sinkronisasi gagal')->assertDontSee('Kunci rekap dan buat rapor');
        $this->assertDatabaseCount('diniyyah_ledger_versions', 1);
        $this->assertSame($before, $snapshot->fresh()->snapshot_data);
        $this->actingAs($c['teachers']['mapel']->user)->get(route('guru.diniyyah-scores.edit', $c['sets']['fiqih']))
            ->assertSee('Wali kelas sudah mengunci leger Diniyyah');
    }

    public function test_homeroom_can_stage_juz_during_tahfidz_revision_and_relock_without_changing_scores(): void
    {
        $c = $this->context();
        $wali = $c['teachers']['wali']->user;
        $admin = User::factory()->create()->assignRole('admin');
        $workflow = app(DiniyyahLedgerWorkflow::class);
        $ledger = $workflow->sealDiniyyah($c['ct'], $wali);
        $card = ReportCard::sole();
        $old = $card->snapshots()->sole();
        ReportCard::whereKey($card->id)->update(['status' => 'published', 'published_at' => now()]);
        $show = route('diniyyah.ledger.show', $ledger);
        $edit = route('diniyyah.ledger.juz', $ledger);
        $values = fn () => $ledger->rows()->sole()->cells()->orderBy('column_key')->pluck('value_numeric', 'column_key')->all();
        $before = $values();
        $input = ['enrollment_id' => $c['enrollment']->id, 'review_version' => $ledger->reviewVersion(), 'text' => 'Juz 29 & 30'];
        $lock = app(\App\Services\DiniyyahGradeLock::class);
        $lock->openClassRevision($ledger, $admin, 'diniyyah', null);
        $this->actingAs($wali)->get($show)->assertOk()->assertDontSee('data-juz-edit');
        $this->putJson($edit, $input)->assertStatus(409);
        $lock->openClassRevision($ledger, $admin, 'all', null);
        app(\App\Services\GradeInputAccess::class)->change(false, $admin);
        $this->get($show)->assertOk()->assertDontSee('data-juz-edit')->assertSee('Admin masih menutup input nilai');
        $this->putJson($edit, $input)->assertJsonValidationErrors('grade_input');
        app(\App\Services\GradeInputAccess::class)->change(true, $admin);
        $this->actingAs($c['teachers']['mapel']->user)->putJson($edit, $input)->assertForbidden();
        $this->actingAs($wali)->get($show)->assertOk()->assertSee('data-juz-edit');
        $this->putJson($edit, $input)->assertOk();
        $this->putJson($edit, $input)->assertStatus(409);
        $this->get($show)->assertOk()->assertSee($input['text']);
        $this->assertSame('published', $card->fresh()->status);
        $this->assertSame('Juz 28–30', $ledger->rows()->sole()->cells()->where('column_key', 'tahfidz_juz')->sole()->value_text);
        $this->assertSame(1, $card->snapshots()->count());
        $workflow->sealDiniyyah($c['ct'], $wali);
        $archive = json_decode(\Illuminate\Support\Facades\DB::table('diniyyah_ledger_versions')->sole()->ledger_data, true);
        $this->assertSame('Juz 28–30', collect($archive['rows'][0]['cells'])->firstWhere('column_key', 'tahfidz_juz')['value_text']);
        $this->assertArrayNotHasKey('pending_juz', $archive['snapshot_data']);
        $this->assertSame($old->snapshot_data, $old->fresh()->snapshot_data);
        $expected = $old->snapshot_data;
        $expected['print']['tahfidz']['tahfidz_juz'] = $input['text'];
        $this->assertSame($expected, $card->snapshots()->latest('id')->first()->snapshot_data);
        $this->assertSame('published', $card->revisionLogs()->sole()->before_data['status']);
        $this->assertSame($before, $values());
        $this->assertSame('Juz 28–30', $c['uas']->fresh()->juz_tested);
        $this->get($show)->assertOk()->assertDontSee('data-juz-edit')->assertSee($input['text']);
        $this->putJson($edit, ['review_version' => $ledger->refresh()->reviewVersion()] + $input)->assertStatus(409);

        $lock->openClassRevision($ledger, $admin, 'tahfidz', null);
        $this->putJson($edit, ['restore' => '1', 'review_version' => $ledger->reviewVersion()] + $input)->assertOk();
        $workflow->sealDiniyyah($c['ct'], $wali);
        $this->assertSame('Juz 28–30', app(ReportCardPrintService::class)->data($card)['tahfidz']['tahfidz_juz']);
    }

    public function test_conflicting_juz_edits_roll_back_relock_until_homeroom_resolves_them(): void
    {
        $c = $this->context();
        $c['teachers']['other']->update(['gender' => 'female']);
        $wali = $c['teachers']['wali']->user;
        $admin = User::factory()->create()->assignRole('admin');
        $ledger = app(DiniyyahLedgerWorkflow::class)->sealDiniyyah($c['ct'], $wali);
        app(\App\Services\DiniyyahGradeLock::class)->openClassRevision($ledger, $admin, 'tahfidz', null);
        $edit = route('diniyyah.ledger.juz', $ledger);
        $seal = route('diniyyah.ledger.seal-diniyyah', $c['ct']);
        $input = ['enrollment_id' => $c['enrollment']->id, 'review_version' => $ledger->reviewVersion(), 'text' => 'Juz 30'];
        $this->actingAs($wali)->putJson($edit, $input)->assertOk();
        $flow = app(\App\Services\TahfidzReportWorkflow::class);
        $flow->save($c['teachers']['other']->user, $c['enrollment'], [
            'juz_tested' => 'Juz 29', 'uas_score' => 95, 'sabaq_score' => 80, 'sabqi_score' => 0, 'manzil_score' => 90,
        ], true, 0);
        $flow->review($wali, $c['enrollment'], 1);
        $this->post($seal)->assertSessionHasErrors('ledger');
        $this->assertDatabaseCount('diniyyah_ledger_versions', 0);
        $this->assertDatabaseCount('report_card_revision_logs', 0);
        $this->assertNull($ledger->revisions()->sole()->closed_at);
        $this->assertSame('Juz 28–30', $ledger->rows()->sole()->cells()->where('column_key', 'tahfidz_juz')->sole()->value_text);
        $this->putJson($edit, ['restore' => '1', 'review_version' => $ledger->refresh()->reviewVersion()] + $input)->assertOk();
        $this->post($seal)->assertSessionHasNoErrors();
        $this->assertSame('Juz 29', app(ReportCardPrintService::class)->data(ReportCard::sole())['tahfidz']['tahfidz_juz']);
    }

    public function test_admin_tahfidz_revision_requires_review_and_archives_published_report(): void
    {
        $c = $this->context();
        $wali = $c['teachers']['wali']->user;
        $c['teachers']['other']->update(['gender' => 'female']);
        $teacher = $c['teachers']['other']->user;
        $admin = User::factory()->create()->assignRole('admin');
        $flow = app(\App\Services\TahfidzReportWorkflow::class);
        $workflow = app(DiniyyahLedgerWorkflow::class);
        $ledger = $workflow->sealDiniyyah($c['ct'], $wali);
        $this->assertTrue($flow->isLocked($c['ct']));
        $card = ReportCard::sole();
        $before = $card->snapshots()->sole();
        ReportCard::whereKey($card->id)->update(['status' => 'published', 'published_at' => now()]);
        $open = route('admin.ledger-revisions.store', $ledger);
        $this->actingAs($teacher, 'admin')->post($open, ['scope' => 'tahfidz'])->assertForbidden();
        $this->actingAs($admin, 'admin')->get(route('admin.ledger-revisions.index'))->assertOk()
            ->assertSee('Buka Revisi Tahfidz')->assertSee('Buka Revisi Diniyyah')->assertSee('Buka Revisi Semua');
        $this->post($open, ['scope' => 'tahfidz'])->assertSessionHasNoErrors();
        $this->post($open, ['scope' => 'tahfidz'])->assertSessionHasNoErrors();
        $this->assertSame(1, $ledger->revisions()->count());
        $this->assertFalse($flow->isLocked($c['ct']));
        $this->assertFalse(app(\App\Services\DiniyyahGradeLock::class)->allowsInput($c['sets']['fiqih']));
        $this->actingAs($wali, 'web')->get(route('guru.report-workflow', ['classroom_term_id' => $c['ct']->id]))
            ->assertOk()->assertSee('Revisi terbuka untuk Tahfidz');
        $values = ['juz_tested' => 'Juz 30', 'uas_score' => 95, 'sabaq_score' => 80, 'sabqi_score' => '-', 'manzil_score' => 90];
        $seal = route('diniyyah.ledger.seal-diniyyah', $c['ct']);
        $this->actingAs($teacher)->get(route('guru.tahfidz-report.index', ['classroom_term_id' => $c['ct']->id]))
            ->assertOk()->assertSee('Revisi Tahfidz dibuka');
        $this->post(route('guru.tahfidz-report.save', $c['enrollment']), $values + ['version' => 0])->assertSessionHasNoErrors();
        $this->actingAs($wali);
        $this->post($seal)->assertSessionHasErrors('ledger');
        $this->actingAs($teacher)->post(route('guru.tahfidz-report.send', $c['term']), [
            'classroom_term_id' => $c['ct']->id, 'drafts' => [TahfidzReportEntry::sole()->id],
        ])->assertSessionHasNoErrors();
        $this->actingAs($wali)->get(route('guru.tahfidz-report.monitor', $c['ct']))->assertOk()->assertSee('Revisi Tahfidz sedang dibuka');
        $this->post($seal)->assertSessionHasErrors('ledger');
        $this->assertSame('published', $card->fresh()->status);
        $this->assertNull($ledger->revisions()->sole()->closed_at);
        $flow->review($wali, $c['enrollment'], 2);
        $workflow->sealDiniyyah($c['ct'], $wali);
        $this->assertTrue($flow->isLocked($c['ct']));
        $this->assertSame('draft', $card->refresh()->status);
        $this->assertSame('505.00', $card->total_score);
        $this->assertSame('published', $card->revisionLogs()->sole()->before_data['status']);
        $this->assertSame($before->snapshot_data, $before->fresh()->snapshot_data);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 1);
        $this->assertSame('Juz 30', app(ReportCardPrintService::class)->data($card)['tahfidz']['tahfidz_juz']);
    }

    public function test_both_revisions_are_applied_together_after_review(): void
    {
        $c = $this->context();
        $c['teachers']['other']->update(['gender' => 'female']);
        $wali = $c['teachers']['wali']->user;
        $admin = User::factory()->create()->assignRole('admin');
        $set = $c['sets']['fiqih'];
        $workflow = app(DiniyyahLedgerWorkflow::class);
        $ledger = $workflow->sealDiniyyah($c['ct'], $wali);
        app(\App\Services\DiniyyahGradeLock::class)->openClassRevision($ledger, $admin, 'all', 'Koreksi nilai');
        $this->actingAs($c['teachers']['mapel']->user)->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => [[
            'enrollment_id' => $c['enrollment']->id, 'component_id' => $set->components()->sole()->id,
            'score' => 88, 'original' => null,
        ]]])->assertOk();
        $flow = app(\App\Services\TahfidzReportWorkflow::class);
        $flow->save($c['teachers']['other']->user, $c['enrollment'], [
            'juz_tested' => 'Juz 29', 'uas_score' => 95, 'sabaq_score' => 80, 'sabqi_score' => 0, 'manzil_score' => 90,
        ], true, 0);
        $this->actingAs($wali)->post(route('diniyyah.ledger.seal-diniyyah', $c['ct']))->assertSessionHasErrors('ledger');
        $this->assertSame('560.00', ReportCard::sole()->total_score);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 0);
        $flow->review($wali, $c['enrollment'], 1);
        $workflow->sealDiniyyah($c['ct'], $wali);
        $this->assertSame('513.00', ReportCard::sole()->total_score);
        $this->assertSame('248.00', $ledger->rows()->sole()->total_diniyyah_score);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 1);
        $this->assertFalse($ledger->revisions()->whereNull('closed_at')->exists());
    }

    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_admin_opens_all_then_subject_teacher_can_correct_tajwid_until_relocked(bool $partial): void
    {
        $c = $this->context();
        $admin = User::factory()->create()->assignRole('admin');
        $teacher = $c['teachers']['mapel']->user;
        $wali = $c['teachers']['wali']->user;
        $set = $c['sets']['fiqih'];
        $set->classSubject->subject->update(['name' => 'Tajwid']);
        if ($partial) {
            $c['uas']->update(['status' => 'draft']);
        }
        $workflow = app(DiniyyahLedgerWorkflow::class);
        $ledger = $workflow->sealDiniyyah($c['ct'], $wali);
        if ($partial) {
            $c['uas']->update(['status' => 'validated']);
            $this->actingAs($wali)->get(route('diniyyah.ledger.show', $ledger))->assertSee('Rekap gabungan siap dikunci');
            $this->actingAs($admin, 'admin')->get(route('admin.ledger-revisions.index'))->assertOk()
                ->assertSee('Buka Revisi Diniyyah')->assertDontSee('Buka Revisi Tahfidz');
        }
        $probe = route('guru.diniyyah-scores.revision-access');
        $this->actingAs($teacher)->getJson($probe)->assertExactJson(['editable' => []]);
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertSee('data-locked-set="'.$set->id.'"', false);
        $this->actingAs($admin, 'admin')->post(route('admin.ledger-revisions.store', $ledger), ['scope' => $partial ? 'diniyyah' : 'all'])
            ->assertSessionHasNoErrors();
        $edit = route('guru.diniyyah-scores.edit', $set);
        $this->get(route('admin.ledger-revisions.index'))->assertOk()->assertSee('Tajwid')->assertSee($edit);
        $save = route('guru.diniyyah-scores.autosave', $set);
        $payload = ['changes' => [['enrollment_id' => $c['enrollment']->id,
            'component_id' => $set->components()->sole()->id, 'score' => 89, 'original' => null]]];
        $this->actingAs($c['teachers']['other']->user, 'web')->putJson($save, $payload)->assertForbidden();
        $this->getJson($probe)->assertExactJson(['editable' => []]);
        $this->assertEqualsCanonicalizing([$set->id, $c['sets']['praktik_ibadah']->id],
            $this->actingAs($teacher, 'web')->getJson($probe)->assertOk()->json('editable'));
        $this->actingAs($teacher, 'web')->get(route('guru.diniyyah-scores.index'))->assertOk()
            ->assertSee('Tajwid')->assertSee('Leger #'.$ledger->id)->assertSee('Perbaiki Nilai')->assertDontSee('Leger terkunci');
        $this->get($edit)->assertOk()->assertSee('data-can-edit="1"', false)->assertDontSee('sedang ditutup oleh Admin');
        $this->putJson($save, $payload)->assertOk();
        $this->assertSame('89.00', $set->scores()->sole()->score);
        $workflow->sealDiniyyah($c['ct'], $wali);
        $this->assertSame('249.00', $ledger->rows()->sole()->total_diniyyah_score);
        if ($partial) {
            $this->assertSame('draft', $ledger->fresh()->status);
            $this->assertDatabaseCount('report_cards', 0);
        }
        $this->putJson($save, $payload)->assertForbidden();
        $this->getJson($probe)->assertExactJson(['editable' => []]);
        $this->get($edit)->assertSee('data-can-edit="0"', false);
    }

    public function test_admin_class_revision_scopes_do_not_unlock_other_classes(): void
    {
        $c = $this->context();
        $admin = User::factory()->create()->assignRole('admin');
        $workflow = app(DiniyyahLedgerWorkflow::class);
        $ledger = $workflow->sealDiniyyah($c['ct'], $c['teachers']['wali']->user);
        $other = $c['ct']->replicate();
        $other->classroom_id = Classroom::create(['name' => 'Other class'])->id;
        $other->save();
        $copy = $ledger->replicate();
        $copy->classroom_term_id = $other->id;
        $copy->save();
        $lock = app(\App\Services\DiniyyahGradeLock::class);
        $flow = app(\App\Services\TahfidzReportWorkflow::class);
        $lock->openClassRevision($ledger, $admin, 'diniyyah', null);
        $this->assertTrue($flow->isLocked($c['ct']));
        foreach ($c['sets'] as $set) {
            $this->assertTrue($lock->allowsInput($set));
        }
        $lock->openClassRevision($ledger, $admin, 'all', 'Koreksi');
        $this->assertFalse($flow->isLocked($c['ct']));
        $this->assertTrue($flow->isLocked($other));
        $this->assertSame(4, $ledger->revisions()->count());
        $this->assertSame(0, $copy->revisions()->count());
        $workflow->sealDiniyyah($c['ct'], $c['teachers']['wali']->user);
        $this->assertFalse($lock->hasPendingRevision($c['ct']->id));
        $this->assertDatabaseCount('report_card_revision_logs', 0);
    }

    public function test_scoped_revision_relocks_and_archives_the_old_ledger_and_published_report(): void
    {
        $c = $this->context();
        $set = $c['sets']['fiqih'];
        $teacher = $c['teachers']['mapel']->user;
        $wali = $c['teachers']['wali']->user;
        $admin = User::factory()->create()->assignRole('admin');
        $seal = route('diniyyah.ledger.seal-diniyyah', $c['ct']);
        $guide = route('guru.report-workflow', ['classroom_term_id' => $c['ct']->id]);
        $revision = route('diniyyah.assessment-sets.revision', $set);
        $save = fn ($score, $original) => $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => [[
            'enrollment_id' => $c['enrollment']->id, 'component_id' => $set->components()->sole()->id,
            'score' => $score, 'original' => $original,
        ]]]);

        $this->actingAs($teacher);
        $save(85, null)->assertOk();
        $save(86, 85)->assertOk();
        // The second autosave already archives the original draft before any revision.
        $this->assertDatabaseCount('diniyyah_ledger_versions', 1);
        $this->actingAs($wali)->post($seal)->assertSessionHasNoErrors();
        $ledger = DiniyyahLedgerSnapshot::sole();
        $this->assertSame('locked', $ledger->status);
        $score = fn () => $ledger->rows()->sole()->cells()->where('column_key', 'assessment_'.$set->id)->sole()->value_numeric;
        $this->assertSame('86.00', $score());
        $card = ReportCard::sole();
        $oldReport = $card->snapshots()->latest('id')->firstOrFail();
        ReportCard::whereKey($card->id)->update(['status' => 'published', 'published_at' => now()]);
        $c['uas']->update(['final_score' => 99]);

        $this->actingAs($teacher)->post($revision)->assertForbidden();
        $save(95, 86)->assertForbidden();
        $this->actingAs($admin)->post($revision, ['notes' => 'Koreksi Fiqih'])->assertSessionHasNoErrors();
        $this->actingAs($teacher)->get(route('guru.diniyyah-scores.edit', $set))->assertSee('Akses revisi untuk mapel ini dibuka');
        $this->putJson(route('guru.diniyyah-scores.autosave', $c['sets']['praktik_ibadah']), ['changes' => [[
            'enrollment_id' => $c['enrollment']->id, 'component_id' => $c['sets']['praktik_ibadah']->components()->sole()->id,
            'score' => 91, 'original' => null,
        ]]])->assertForbidden();
        $save(null, 86)->assertOk();
        $this->actingAs($wali)->get($guide)->assertSee($teacher->name.' melakukan revisi nilai. Silakan kunci ulang leger rapor.');
        $this->get(route('report-cards.print', $card))->assertStatus(409);
        $this->post($seal)->assertSessionHasErrors('ledger');
        $this->assertSame('86.00', $score());
        $this->assertSame('published', $card->fresh()->status);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 1);

        $this->actingAs($teacher);
        $save(95, null)->assertOk();

        $generator = app(ReportCardGenerator::class);
        $this->mock(ReportCardGenerator::class, fn ($mock) => $mock->shouldReceive('generateFromLedgerRow')
            ->once()->andThrow(new \DomainException('Gagal menyimpan draf rapor.')));
        $this->actingAs($wali)->post($seal)->assertSessionHasErrors('ledger');
        $this->assertSame('86.00', $score());
        $this->assertSame('published', $card->fresh()->status);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 1);
        $this->assertDatabaseCount('report_card_revision_logs', 0);
        $this->assertNull($ledger->revisions()->sole()->closed_at);
        $this->app->instance(ReportCardGenerator::class, $generator);

        $this->actingAs($wali)->post($seal)->assertSessionHasNoErrors();
        $this->assertSame('95.00', $score());
        $this->assertSame('70.00', $ledger->rows()->sole()->cells()->where('column_key', 'tahfidz_uas')->sole()->value_numeric);
        $this->assertSame('95.00', $card->lines()->where('source_id', $set->id)->where('source_type', 'diniyyah_assessment_set')->sole()->score_numeric);
        $this->assertSame($oldReport->snapshot_data, $oldReport->fresh()->snapshot_data);
        $this->assertSame('published', $card->revisionLogs()->sole()->before_data['status']);
        $this->assertSame('draft', $card->fresh()->status);
        $this->assertDatabaseCount('diniyyah_ledger_versions', 2);
        $this->assertDatabaseHas('panel_notifications', ['user_id' => $wali->id, 'notification_type' => 'diniyyah_ledger_revision']);
        $this->actingAs($teacher);
        $save(96, 95)->assertForbidden();
    }

    public function test_practice_name_popup_and_required_before_lock(): void
    {
        $c = $this->context();
        $set = $c['sets']['praktik_ibadah'];
        $set->update(['status' => 'active', 'tested_material' => '—']);
        $teacher = $c['teachers']['mapel']->user;
        $edit = route('guru.diniyyah-scores.edit', $set);
        $seal = route('diniyyah.ledger.seal-diniyyah', $c['ct']);
        $name = route('guru.diniyyah-scores.exam-name.update', $set);

        $this->actingAs($c['teachers']['wali']->user)->get($edit)->assertForbidden();
        $this->actingAs($teacher)->get($edit)->assertOk()
            ->assertSee('data-exam-name-dialog', false)->assertSee('Nama Ujian Praktik wajib diisi')
            ->assertSee('data-label="Nilai Akhir (wajib diisi)"', false);
        $this->put(route('guru.diniyyah-scores.update', $set), [
            'scores' => [$c['enrollment']->id => [$set->components()->sole()->id => 80]],
        ])->assertSessionHasNoErrors();
        $this->actingAs($c['teachers']['wali']->user)->post($seal)->assertSessionHasErrors('ledger');
        $this->actingAs($teacher);
        $this->assertSame('active', $set->fresh()->status);
        $this->assertSame('draft', $set->scores()->sole()->status);
        $this->put($name, ['tested_material' => '–', 'original_material_hash' => hash('sha256', '—')])->assertSessionHasErrors('tested_material');
        $this->put($name, ['tested_material' => 'Shalat Jenazah', 'original_material_hash' => hash('sha256', '—')])->assertSessionHasNoErrors();
        $this->get($edit)->assertOk()->assertSee('Shalat Jenazah')->assertDontSee('data-exam-name-dialog', false);
        $this->actingAs($c['teachers']['wali']->user)->post($seal)->assertSessionHasNoErrors();
    }

    public function test_homeroom_cannot_progress_until_ledger_rows_are_complete_and_existing_practice_is_named(): void
    {
        $c = $this->context();
        $set = $c['sets']['praktik_ibadah'];
        $set->update(['tested_material' => '-']);
        $wali = $c['teachers']['wali']->user;
        $generate = route('diniyyah.ledger.generate', $c['ct']);
        $this->actingAs($wali)->post($generate)->assertRedirect();
        $snapshot = DiniyyahLedgerSnapshot::sole();
        $ledger = route('diniyyah.ledger.show', $snapshot);
        $lock = route('diniyyah.ledger.lock', $snapshot);
        $this->get($ledger)->assertOk()->assertSee('Nama ujian Praktik Ibadah belum diisi');
        $this->from($ledger)->post($lock)->assertSessionHasErrors('ledger');

        $this->actingAs($c['teachers']['mapel']->user)->get(route('guru.diniyyah-scores.edit', $set))
            ->assertOk()->assertSee('data-exam-name-dialog', false)->assertSee('data-can-edit="1"', false);
        $this->put(route('guru.diniyyah-scores.exam-name.update', $set), [
            'tested_material' => 'Wudhu', 'original_material_hash' => hash('sha256', '-'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('validated', $set->fresh()->status);
        $this->assertSame('80.00', $set->results()->sole()->final_score);

        // Saving the exam name synchronizes the draft before the homeroom opens it.
        $this->actingAs($wali);
        $this->assertSame('draft', $snapshot->fresh()->status);
        $this->assertDatabaseCount('report_cards', 0);
        $this->get($ledger)->assertOk()->assertSee('Leger siap dikunci');
        $this->assertSame(0, $snapshot->fresh()->snapshot_data['summary']['blocking_issues']);
        $snapshot->rows()->sole()->cells()->where('column_key', 'attendance_permission')->delete();
        $this->get($ledger)->assertOk()->assertSee('Kelengkapan nilai santri 0%')
            ->assertSee('Periksa rekap sebelum mengunci')->assertDontSee('Kunci rekap dan buat rapor');
        $this->from($ledger)->post($lock)->assertSessionHasErrors('ledger');
        $this->assertDatabaseCount('report_cards', 0);
        $this->assertSame('draft', $snapshot->fresh()->status);
        $this->post($generate)->assertRedirect($ledger);
        $this->get($ledger)->assertOk()->assertSee('Kelengkapan nilai santri 100%')->assertSee('Leger siap dikunci')
            ->assertSee('Anda di sini')->assertSee('Kunci rekap dan buat rapor')->assertSee('Unduh PDF leger')
            ->assertDontSee('Guru isi nilai');
        $this->get(route('guru.report-workflow.diniyyah', ['classroom' => $c['ct'], 'ledger' => 1]))
            ->assertOk()->assertSee('Nilai Diniyyah lengkap')->assertDontSee('Kunci Leger Diniyyah')->assertDontSee('Guru isi nilai');
        $this->from($ledger)->post($lock)->assertSessionHasNoErrors();
        $this->assertSame('locked', $snapshot->fresh()->status);
        $this->get($ledger)->assertOk()->assertSee('Lanjut ke rapor kelas')->assertDontSee('Kunci rekap dan buat rapor');
        $this->assertSame('Wudhu', app(ReportCardPrintService::class)->data(ReportCard::sole())['practice'][0]['material']);
    }

    public function test_assigned_teacher_names_practice_exams_per_class_and_the_name_reaches_the_printed_report(): void
    {
        $c = $this->context();
        $practice = $c['sets']['praktik_ibadah'];
        $practice->update(['status' => 'active', 'tested_material' => '-', 'kkm' => 70]);
        $otherRoom = Classroom::create(['name' => 'M5 Ikhwan Uji', 'level_name' => 'M5']);
        $otherClass = $c['term']->classroomTerms()->create(['classroom_id' => $otherRoom->id, 'name' => $otherRoom->name]);
        $otherSubject = $practice->classSubject->replicate()->fill(['classroom_term_id' => $otherClass->id]);
        $otherSubject->save();
        $otherPractice = $otherSubject->assessmentSets()->create(['title' => $practice->title, 'assessment_method' => 'direct_final', 'status' => 'active']);
        $examUrl = route('guru.diniyyah-scores.exam-name.update', $practice);
        $otherUrl = route('guru.diniyyah-scores.exam-name.update', $otherPractice);
        $name = ['tested_material' => 'Shalat Jenazah', 'original_material_hash' => hash('sha256', '-')];
        $otherName = ['tested_material' => 'Wudhu', 'original_material_hash' => hash('sha256', '')];

        $this->actingAs($c['teachers']['wali']->user)->put($examUrl, $name)->assertForbidden();
        $teacher = $c['teachers']['mapel'];
        $this->actingAs($teacher->user)->get(route('guru.diniyyah-scores.edit', $practice))
            ->assertOk()->assertSee('Nama Ujian Praktik');
        $this->put($otherUrl, $otherName)->assertForbidden();
        $otherSubject->teacherAssignments()->create(['teacher_id' => $teacher->id]);
        $this->put($otherUrl, $otherName)->assertSessionHasNoErrors()->assertRedirect();
        $this->put($examUrl, array_replace($name, ['tested_material' => '-']))->assertSessionHasErrors('tested_material');
        $this->put($examUrl, $name)->assertSessionHasNoErrors()->assertRedirect();
        $this->put($examUrl, array_replace($name, ['tested_material' => 'Tayamum']))->assertSessionHasErrors('tested_material');
        $this->assertSame('Shalat Jenazah', $practice->fresh()->tested_material);
        $this->assertSame('Wudhu', $otherPractice->fresh()->tested_material);
        $this->assertSame('70.00', $practice->fresh()->kkm);
        $this->assertSame('80.00', $practice->results()->sole()->final_score);

        $practice->update(['status' => 'validated']);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['teachers']['wali']->user);
        $card = ReportCard::sole();
        $print = app(ReportCardPrintService::class);
        $this->assertSame('Shalat Jenazah', $print->data($card)['practice'][0]['material']);
        $this->assertTrue(collect($print->page($card)['cells'])->contains('text', 'Shalat Jenazah'));
        $this->assertFalse(collect($print->page($card)['cells'])->contains('text', 'Wudhu'));
        $this->put($examUrl, $name)->assertForbidden();
    }

    public function test_legacy_practice_uses_the_class_direct_method_and_keeps_its_attendance_history(): void
    {
        $c = $this->context('weighted');
        $set = $c['sets']['praktik_ibadah'];
        $enrollmentId = $c['enrollment']->id;
        $components = $set->components()->orderBy('id')->get();
        $attendance = $set->scores()->create([
            'class_enrollment_id' => $enrollmentId,
            'diniyyah_score_component_id' => $components->firstWhere('code', 'keaktifan_presensi')->id,
            'score' => 94.12,
            'status' => 'draft',
        ])->fresh();
        $partial = $set->results()->create([
            'class_enrollment_id' => $enrollmentId, 'daily_raw_score' => 94.12, 'daily_weighted_score' => 37.65,
        ])->fresh();
        $edit = route('guru.diniyyah-scores.edit', $set);
        $autosave = route('guru.diniyyah-scores.autosave', $set);
        $oldExamId = $components->firstWhere('code', 'nilai_ujian_mentah')->id;
        $this->actingAs($c['teachers']['wali']->user)->get($edit)->assertForbidden();
        $this->assertSame('weighted', $set->fresh()->assessment_method);

        $this->actingAs($c['teachers']['mapel']->user);
        $this->putJson($autosave, ['changes' => [
            ['enrollment_id' => $enrollmentId, 'component_id' => $oldExamId, 'score' => 74, 'original' => null],
        ]])->assertUnprocessable();
        $this->get($edit)->assertOk()->assertSee('Isi satu Nilai Akhir per santri')
            ->assertDontSee('Ulangan Harian')->assertDontSee('Nilai Tugas')->assertDontSee('Keaktifan/Presensi')
            ->assertDontSee('Nilai akhir =')->assertViewHas('filledCells', 0)->assertViewHas('totalCells', 1);
        $this->get($edit)->assertOk();
        $set->refresh();
        $this->assertSame('direct_final', $set->assessment_method);
        $this->assertSame('Wudhu', $set->tested_material);
        $this->assertSame($components->toArray(), $set->components()->whereIn('id', $components->modelKeys())->orderBy('id')->get()->toArray());
        $this->assertSame($partial->toArray(), $set->results()->sole()->toArray());
        $this->assertSame($attendance->toArray(), $set->scores()->sole()->toArray());
        DiniyyahClassJournal::create(['diniyyah_teacher_assignment_id' => $set->classSubject->teacherAssignments()->sole()->id,
            'date' => '2027-03-10', 'session_hour' => '1', 'material' => 'Wudhu', 'jp_count' => 1]);
        $this->assertSame($attendance->toArray(), $attendance->fresh()->toArray());
        $this->assertSame($partial->toArray(), $partial->fresh()->toArray());

        $this->from($edit)->put(route('guru.diniyyah-scores.update', $set), ['scores' => [$enrollmentId => [$oldExamId => 75]]])
            ->assertSessionHasErrors('scores')->assertRedirect($edit);
        $this->postJson(route('guru.diniyyah-scores.components.store', $set), ['type' => 'ulangan', 'expected_code' => 'ulangan_harian_3'])
            ->assertUnprocessable();
        $final = $set->gradingComponents()->sole();
        $this->assertSame('nilai_akhir', $final->code);
        $this->putJson($autosave, ['changes' => [
            ['enrollment_id' => $enrollmentId, 'component_id' => $final->id, 'score' => 81.35, 'original' => null],
        ]])->assertOk()->assertJsonPath('rows.0.final_score', '81.35')
            ->assertJsonPath('progress.total_cells', 1)->assertJsonPath('progress.filled_cells', 1);
        $this->assertSame($attendance->toArray(), $attendance->fresh()->toArray());
        $this->assertSame('draft', $set->gradingScores()->sole()->status);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['teachers']['wali']->user);
        $practice = app(ReportCardPrintService::class)->data(ReportCard::sole())['practice'][0];
        $this->assertSame('Wudhu', $practice['material']);
        $this->assertSame(81.35, $practice['score_raw']);
    }

    public function test_multiple_practical_materials_are_separate_columns_and_draft_material_can_be_excluded(): void
    {
        $c = $this->context();
        $practice = $c['sets']['praktik_ibadah'];
        $second = DiniyyahAssessmentSet::create(['diniyyah_class_subject_id' => $practice->diniyyah_class_subject_id, 'title' => 'Praktik Ibadah 2', 'tested_material' => 'Wudhu', 'assessment_method' => 'direct_final', 'status' => 'validated', 'appears_on_ledger' => true]);
        DiniyyahAssessmentResult::create(['diniyyah_assessment_set_id' => $second->id, 'class_enrollment_id' => $c['enrollment']->id, 'final_score' => 90, 'is_complete' => true]);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        $this->assertContains('Praktik Ibadah 2', collect($snapshot->snapshot_data['columns'])->pluck('label'));
        $this->assertSame('650.00', $snapshot->rows()->sole()->cells()->where('column_key', 'combined_total')->sole()->value_numeric);
        $second->update(['appears_on_ledger' => false]);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct']);
        $this->assertSame('560.00', $snapshot->rows()->sole()->cells()->where('column_key', 'combined_total')->sole()->value_numeric);
    }

    public function test_tahfidz_for_another_term_is_not_used_and_duplicate_recaps_require_resolution(): void
    {
        $c = $this->context();
        $term = AcademicTerm::create(['academic_year_id' => $c['term']->academic_year_id, 'name' => 'Ganjil', 'semester' => 'ganjil']);
        $c['uas']->update(['academic_term_id' => $term->id]);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        $this->assertNull($snapshot->rows()->sole()->cells()->where('column_key', 'tahfidz_uas')->sole()->value_numeric);
        $c['uas']->update(['academic_term_id' => $c['term']->id]);
        $otherHalaqah = TahfidzHalaqah::create(['academic_term_id' => $c['term']->id, 'teacher_id' => $c['teachers']['other']->id, 'name' => 'Halaqah kedua']);
        $otherMember = TahfidzHalaqahMember::create(['tahfidz_halaqah_id' => $otherHalaqah->id, 'student_id' => $c['student']->id, 'class_enrollment_id' => $c['enrollment']->id]);
        TahfidzSemesterRecap::create(['tahfidz_halaqah_id' => $otherHalaqah->id, 'tahfidz_halaqah_member_id' => $otherMember->id, 'student_id' => $c['student']->id, 'academic_term_id' => $c['term']->id, 'sabaq_semester_score' => 100, 'sabqi_score' => 100, 'manzil_average_score' => 100, 'status' => 'locked']);
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct']);
        $this->assertNull($snapshot->rows()->sole()->cells()->where('column_key', 'combined_total')->sole()->value_numeric);
        $this->assertContains('tahfidz_incomplete', array_column($snapshot->snapshot_data['issues'], 'code'));
    }

    public function test_queued_exports_recheck_the_homeroom_assignment_before_writing_a_file(): void
    {
        $c = $this->context();
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        $export = ReportExportRequest::create(['requested_by' => $c['teachers']['wali']->user_id, 'export_type' => 'diniyyah_ledger_excel', 'filters' => ['snapshot_id' => $snapshot->id], 'status' => 'queued']);
        $c['homeroom']->update(['ends_at' => today()->subDay()]);
        try {
            (new ExportDiniyyahLedgerExcel($export->id))->handle();
            $this->fail('Ekspor guru yang tidak lagi menjadi wali kelas harus ditolak.');
        } catch (\DomainException) {
            $this->assertSame('failed', $export->fresh()->status);
            $this->assertNull($export->fresh()->file_path);
        }
    }

    public function test_tahfidz_changes_require_refresh_and_locked_snapshot_keeps_its_source_values(): void
    {
        $c = $this->context();
        $generator = app(DiniyyahLedgerGenerator::class);
        $snapshot = $generator->generate($c['ct'], null, true);
        $c['uas']->update(['final_score' => 80]);
        try {
            app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['teachers']['wali']->user);
            $this->fail('Leger usang tidak boleh dikunci.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('Tahfidz berubah', $exception->getMessage());
        }
        $snapshot = $generator->generate($c['ct']); // Refresh preserves the combined layout.
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['teachers']['wali']->user);
        $c['uas']->update(['final_score' => 95]);
        $this->assertSame('80.00', $snapshot->rows()->sole()->cells()->where('column_key', 'tahfidz_uas')->sole()->value_numeric);
        $this->expectException(\DomainException::class);
        $generator->generate($c['ct'], null, true);
    }

    public function test_diniyyah_changes_after_generation_also_block_finalization_until_refreshed(): void
    {
        $c = $this->context();
        $snapshot = app(DiniyyahLedgerGenerator::class)->generate($c['ct'], null, true);
        $c['sets']['fiqih']->results()->update(['final_score' => 85]);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Nilai Diniyyah berubah');
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $c['teachers']['wali']->user);
    }
}
