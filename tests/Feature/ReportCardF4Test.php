<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassEnrollment;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\DiniyyahSubject;
use App\Models\HomeroomAssignment;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DiniyyahCombinedLedger;
use App\Services\DiniyyahLedgerWorkflow;
use App\Services\ReportCardAutomation;
use App\Services\ReportCardPrintOptions;
use App\Services\ReportCardPrintService;
use App\Services\ReportCardTemplateData;
use App\Services\ReportCardTemplateRenderer;
use App\Services\ReportCardWorkflow;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportCardF4Test extends TestCase
{
    use RefreshDatabase;

    public function test_folder_labels_download_without_waiting_for_grades_and_exclude_inactive_students(): void
    {
        [$snapshot, $user] = $this->context();
        $url = route('report-cards.classroom.labels', $snapshot);
        $this->actingAs($user)->get(route('report-cards.classroom', $snapshot))->assertOk()->assertSee($url);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('Label-Map-Rapor-Kelas-'.$snapshot->classroom_term_id.'.pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        Student::sole()->delete();
        $this->get($url)->assertRedirect()->assertSessionHasErrors('print');
    }

    public function test_locking_combined_ledger_automatically_creates_a_complete_frozen_report(): void
    {
        [$snapshot, $user] = $this->context();
        $snapshot->update(['status' => 'draft']);
        $this->mock(DiniyyahCombinedLedger::class)->shouldReceive('ensureCurrent')->once();
        app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $user);
        $this->assertSame('locked', $snapshot->fresh()->status);
        $card = ReportCard::firstOrFail();
        $data = app(ReportCardPrintService::class)->data($card);
        $this->assertSame('590.25', $card->total_score);
        $this->assertSame(2, $card->rank_in_class);
        $this->assertCount(2, $data['subjects']);
        $this->assertCount(1, $data['practice']);
        $this->assertSame(85.13, $data['subject_average']);
        $this->assertSame(70, (int) $data['subjects'][0]['kkm']);
        $this->assertSame(80.3, $data['subjects'][0]['class_average']);
        $this->assertSame('00123', $data['student_nis']);
        $this->assertSame(0, $data['attendance']['permission_count']);
        $this->assertSame([], app(ReportCardTemplateData::class)->missing($data));

        // Mutating source data after capture cannot affect printable data.
        $snapshot->rows()->first()->cells()->where('column_key', 'assessment_1001')->update(['value_numeric' => 1]);
        $this->assertSame($data, app(ReportCardPrintService::class)->data($card->fresh()));
        $this->actingAs($user)->get(route('report-cards.classroom', $snapshot))->assertOk()
            ->assertSee('Cara cetak rapor F4')
            ->assertSee('Seluruh kelas siap cetak')
            ->assertSee('Siap cetak F4')
            ->assertSee(route('report-cards.classroom.print', $snapshot));
        $this->actingAs($user)->get(route('report-cards.show', $card))->assertOk()->assertSee('Pelengkap rapor');
        $this->actingAs($user)->get(route('report-cards.print', $card))->assertOk()->assertSee('CETAK SMT1')->assertSee('215.9mm 330.2mm', false);
    }

    public function test_automatic_retry_preserves_existing_draft_locked_and_published_reports(): void
    {
        [$snapshot, $user] = $this->context();
        $automation = app(ReportCardAutomation::class);
        $this->assertSame(1, $automation->createMissing($snapshot, $user->id));
        $card = ReportCard::firstOrFail();
        foreach (['draft', 'locked', 'published'] as $status) {
            if ($status === 'locked') {
                app(ReportCardWorkflow::class)->lock($card, $user);
            }
            if ($status === 'published') {
                app(ReportCardWorkflow::class)->publish($card, $user);
            }
            $before = $card->fresh(['lines', 'attendance', 'snapshots'])->toArray();
            $this->actingAs($user)->get(route('guru.report-workflow', ['classroom_term_id' => $snapshot->classroom_term_id]))
                ->assertOk()->assertSee('Rapor kelas siap cetak')->assertSee('Cetak seluruh kelas')
                ->assertSee(route('report-cards.classroom.labels', $snapshot))
                ->assertSee(route('report-cards.classroom.print', $snapshot))->assertDontSee('Unduh PDF seluruh kelas');
            $this->get(route('report-cards.classroom', $snapshot))->assertOk()
                ->assertSee('Simpan sebagai PDF')->assertSee(route('report-cards.classroom.print', $snapshot))
                ->assertDontSee(route('report-cards.classroom.pdf', $snapshot))->assertDontSee('Unduh PDF seluruh kelas');
            $this->assertSame($before, $card->fresh(['lines', 'attendance', 'snapshots'])->toArray());
            $this->assertSame(0, $automation->createMissing($snapshot->fresh(), $user->id));
            $this->assertSame($before, $card->fresh(['lines', 'attendance', 'snapshots'])->toArray());
        }
    }

    public function test_scheduled_rollover_and_admin_only_corrections_preserve_original(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-31 21:00:00', 'Asia/Jakarta'));
        [$ledger, $wali] = $this->context('Ganjil');
        $term = $ledger->academicTerm;
        $term->update(['is_active'=>true]);
        app(ReportCardAutomation::class)->createMissing($ledger, $wali->id);
        $card = ReportCard::sole();
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $cmd = "semester:prepare {$term->id} {$admin->id} 2027-01-01 2027-06-30 1";
        $this->artisan($cmd)->assertSuccessful();
        $this->assertSame('draft',$card->fresh()->status);
        $this->assertDatabaseCount('semester_transitions',0);
        $this->artisan($cmd.' --commit')->assertSuccessful();
        $this->assertSame('locked',$card->refresh()->status);
        $this->assertNull($card->published_at);
        $snapshot = $card->snapshots()->latest('id')->firstOrFail();
        $service = app(\App\Services\ScheduledSemesterTransition::class);
        $this->assertNull($service->activate($term->id));
        $this->assertTrue($term->fresh()->is_active);
        $this->travelTo(\Carbon\Carbon::parse('2027-01-01 00:00:00', 'Asia/Jakarta'));
        $this->assertNotNull($service->activate($term->id));
        $this->assertNull($service->activate($term->id));
        $this->assertNotNull($term->fresh()->archived_at);
        $printer = app(ReportCardPrintService::class);
        $data = $printer->data($card->fresh());
        $values = [];
        foreach (app(\App\Services\ArchiveReportCorrection::class)->fields($data) as $key=>$_) {
            data_set($values,$key,(string)data_get($data,$key));
        }
        $values['student_name']='Nama Revisi';
        $values['subjects'][0]['score']='89';
        $payload = ['version'=>0,'reason'=>'Koreksi nama dan nilai','values'=>$values];
        $url = route('admin.archive.update',$card);
        $this->actingAs($wali,'admin')->put($url,$payload)->assertForbidden();
        $this->actingAs($admin,'admin')->get(route('admin.archive.edit',$card))->assertOk();
        $this->actingAs($admin,'admin')->put($url,$payload)->assertSessionHasNoErrors()->assertRedirect(route('admin.archive.edit',$card));
        $this->assertSame(89,$printer->data($card->fresh())['subjects'][0]['score']);
        $this->actingAs($admin,'admin')->get(route('admin.archive.print',$card))->assertOk()->assertSee('Nama Revisi');
        $this->actingAs($admin,'admin')->put($url,$payload)->assertSessionHasErrors('reason');
        $this->assertSame($snapshot->snapshot_data,$snapshot->fresh()->snapshot_data);
        $this->assertSame('locked',$card->fresh()->status);
        $this->assertDatabaseCount('archive_report_corrections',1);
    }

    public function test_rollover_preserves_the_published_f4_page_and_snapshot(): void
    {
        [$ledger, $wali] = $this->context('Ganjil');
        $ledger->academicTerm->update(['is_active' => true]);
        app(ReportCardAutomation::class)->createMissing($ledger, $wali->id);
        $card = ReportCard::sole();
        app(ReportCardWorkflow::class)->lock($card, $wali);
        app(ReportCardWorkflow::class)->publish($card, $wali);
        $print = app(ReportCardPrintService::class);
        $before = $print->page($card->fresh());
        $snapshot = $card->snapshots()->latest('id')->firstOrFail();
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        app(\App\Services\SemesterRollover::class)->run($admin, $ledger->academic_term_id, [
            'starts_at' => '2027-01-01', 'ends_at' => '2027-06-30', 'copy' => ['classes', 'students'],
        ]);
        $this->actingAs($admin, 'admin')->get(route('admin.archive.print', $card))->assertOk();
        $this->assertSame($before, $print->page($card->fresh()));
        $this->assertSame($snapshot->snapshot_data, $snapshot->fresh()->snapshot_data);
        $this->expectException(\Illuminate\Database\QueryException::class);
        $snapshot->update(['snapshot_data' => []]);
    }

    public function test_archived_semester_variants_drive_readiness_and_print_without_rewriting_the_snapshot(): void
    {
        [$ledger, $wali] = $this->context('Ganjil');
        app(ReportCardAutomation::class)->createMissing($ledger, $wali->id);
        $card = ReportCard::sole();
        $print = app(ReportCardPrintService::class);
        $this->assertSame([], $print->readiness($card));
        app(ReportCardWorkflow::class)->lock($card, $wali);
        app(ReportCardWorkflow::class)->publish($card, $wali);
        $snapshot = $card->snapshots()->latest('id')->firstOrFail();
        $saved = $snapshot->snapshot_data;
        foreach ([' Ganjil ', '1', 1, 'Semester I', null, 'Genap', '2', 2, 'Semester II'] as $value) {
            $saved['print']['semester'] = $value;
            $snapshot->update(['snapshot_data' => $saved]);
            $second = in_array($value, ['Genap', '2', 2, 'Semester II'], true);
            $page = $print->page($card);
            $this->assertSame($second ? '2 (Dua)' : '1 (Satu)', collect($page['cells'])->firstWhere('address', 'Q8')['text']);
            $this->assertSame($second ? ['Keputusan kenaikan kelas'] : [], $page['missing']);
            $this->assertSame($saved, $snapshot->fresh()->snapshot_data);
        }
        $ledger->academicTerm->update(['semester' => '3']);
        $saved['print']['semester'] = '3';
        $snapshot->update(['snapshot_data' => $saved]);
        $this->assertStringContainsString('admin', implode(' ', $print->readiness($card->fresh())));
    }

    public function test_print_shows_only_years_and_wraps_long_practice_material_without_arabic(): void
    {
        [$ledger, $wali] = $this->context();
        app(ReportCardAutomation::class)->createMissing($ledger, $wali->id);
        $data = app(ReportCardPrintService::class)->data(ReportCard::sole());
        $material = 'Tata cara tayamum, mengusap khuf, shalat dengan duduk dan berbaring';
        $data['practice'][0]['material'] = $material;
        unset($data['practice'][0]['show_practice_arabic']);
        foreach (['ganjil' => 'Tahun Ajaran 2026/2027', 'genap' => '2026 - 2027'] as $semester => $year) {
            $data['semester'] = $semester;
            $data['academic_year'] = $year;
            $cells = collect(app(ReportCardTemplateRenderer::class)->page($data)['cells'])->keyBy('address');
            $this->assertSame('2026/2027', $cells['Q9']['text']);
            $this->assertSame($material, $cells['A33']['text']);
            $this->assertTrue($cells['A33']['wrap']);
            $this->assertSame($cells['A33']['height'], $cells['J33']['height']);
            $this->assertEqualsWithDelta($cells['A32']['y'] + $cells['A32']['height'], $cells['A33']['y'], 0.001);

            $multiple = $data;
            $multiple['practice'][] = array_replace($data['practice'][0], ['material' => 'Doa harian']);
            $multiple['student_name'] = 'Santri kedua';
            $rows = collect(app(ReportCardTemplateRenderer::class)->page($multiple)['cells']);
            $again = app(ReportCardTemplateRenderer::class)->page($data);
            $this->assertSame($cells->all(), collect($again['cells'])->keyBy('address')->all());
            $header = $rows->firstWhere('address', 'A32');
            $bottom = $header['y'] + $header['height'];
            $practice = $rows->where('row', 33)->chunk(2);
            $this->assertCount(2, $practice);
            foreach ($practice as $pair) {
                foreach ($pair as $cell) {
                    $this->assertEqualsWithDelta($bottom, $cell['y'], 0.001);
                    $this->assertSame($pair->first()['height'], $cell['height']);
                }
                $bottom += $pair->first()['height'];
            }
            $this->assertEqualsWithDelta($bottom, $rows->firstWhere('address', 'A34')['y'], 0.001);
        }
    }

    public function test_homeroom_title_is_rendered_from_teacher_gender_without_rewriting_the_report(): void
    {
        [$ledger, $wali] = $this->context();
        $teacher = $wali->teacher;
        $teacher->update(['name' => 'Dani Prayitno', 'gender' => 'male']);
        app(ReportCardAutomation::class)->createMissing($ledger, $wali->id);
        $card = ReportCard::sole();
        $print = route('report-cards.print', $card);
        $this->actingAs($wali)->get($print)->assertOk()->assertSee('Ustadz Dani Prayitno');
        $this->get(route('report-cards.show', $card))->assertOk()->assertSee('Ustadz Dani Prayitno');
        $this->get(route('report-cards.classroom.print', $ledger))->assertOk()->assertSee('Ustadz Dani Prayitno');
        $this->assertSame('Dani Prayitno', $teacher->fresh()->name);
        $this->assertSame('Dani Prayitno', app(ReportCardPrintService::class)->data($card)['options']['homeroom_name']);
        app(ReportCardWorkflow::class)->lock($card, $wali);
        app(ReportCardWorkflow::class)->publish($card, $wali);
        $snapshot = $card->snapshots()->latest('id')->firstOrFail();
        $old = $snapshot->snapshot_data;
        unset($old['print']['homeroom_teacher_id']);
        $snapshot->update(['snapshot_data' => $old]);
        $this->get($print)->assertOk()->assertSee('Ustadz Dani Prayitno');
        $this->assertSame($old, $snapshot->fresh()->snapshot_data);
        $teacher->update(['name' => 'Dani Prayitno, S.Pd.']);
        $this->get($print)->assertOk()->assertSee('Ustadz Dani Prayitno, S.Pd.');
        $this->assertSame($old, $snapshot->fresh()->snapshot_data);
        $teacher->update(['name' => 'Guru Lain', 'gender' => 'female']);
        $this->get($print)->assertOk()->assertDontSee('Ustadzah Dani Prayitno')->assertSee('Dani Prayitno');
    }

    public function test_daily_zeros_render_as_dashes_without_rewriting_archived_reports(): void
    {
        [$ledger, $wali] = $this->context();
        app(ReportCardAutomation::class)->createMissing($ledger, $wali->id);
        $card = ReportCard::sole();
        $snapshot = $card->snapshots()->latest('id')->firstOrFail();
        $old = $snapshot->snapshot_data;
        $old['print']['tahfidz'] = array_replace($old['print']['tahfidz'], [
            'tahfidz_sabaq' => 0, 'tahfidz_sabqi' => '0.00', 'tahfidz_manzil' => '0,00', 'tahfidz_uas' => 0,
        ]);
        $snapshot->update(['snapshot_data' => $old]);
        foreach (['lock', 'publish'] as $action) {
            app(ReportCardWorkflow::class)->$action($card, $wali);
            $cells = collect(app(ReportCardPrintService::class)->page($card->fresh())['cells'])->keyBy('address');
            foreach (['J28', 'J29', 'J30'] as $address) {
                $this->assertSame('-', $cells[$address]['text']);
            }
            $this->assertSame('0', $cells['J26']['text']);
            $this->assertSame($old, $snapshot->fresh()->snapshot_data);
        }
    }

    public function test_locked_and_published_reports_follow_original_teacher_profile_without_writing_history(): void
    {
        [$ledger, $wali] = $this->context();
        $teacher = $wali->teacher;
        $teacher->update(['name' => 'Dani Prayitno', 'gender' => 'male']);
        app(ReportCardAutomation::class)->createMissing($ledger, $wali->id);
        $card = ReportCard::sole();
        $print = route('report-cards.print', $card);
        $this->actingAs($wali)->get(route('report-cards.show', $card))->assertDontSee('name="homeroom_name"', false);
        app(ReportCardWorkflow::class)->lock($card, $wali);
        $teacher->update(['name' => 'Dani Prayitno, S.Pd.']);
        $this->get($print)->assertOk()->assertSee('Ustadz Dani Prayitno, S.Pd.');
        app(ReportCardWorkflow::class)->publish($card, $wali);
        $before = $card->fresh(['snapshots', 'lines', 'attendance'])->toArray();
        $teacher->update(['name' => 'Ustadz Dani Prayatno, S.Pd., M.Pd.']);
        foreach ([$print, route('report-cards.classroom.print', $ledger), route('report-cards.show', $card)] as $url) {
            $this->get($url)->assertOk()->assertSee('Ustadz Dani Prayatno, S.Pd., M.Pd.')->assertDontSee('Ustadz Ustadz');
        }
        $this->assertSame($before, $card->fresh(['snapshots', 'lines', 'attendance'])->toArray());
        $signature = new \App\Models\ReportCardSignature(['role_label' => 'Wali Kelas', 'teacher_id' => $teacher->id, 'person_name' => 'Dani Prayitno']);
        $this->assertSame('Ustadz Dani Prayatno, S.Pd., M.Pd.', $signature->displayName($card));
        $signature->role_label = 'Kepala Sekolah';
        $this->assertSame('Dani Prayitno', $signature->displayName($card));
    }

    public function test_legacy_report_keeps_original_name_when_two_profiles_match(): void
    {
        [$ledger, $wali] = $this->context();
        $wali->teacher->update(['name' => 'Inas Zafirah, S.Pd.', 'gender' => 'female']);
        $other = Teacher::create(['user_id' => User::factory()->create()->id, 'name' => 'Inas Zafirah, M.Pd.', 'gender' => 'female', 'status' => 'active']);
        HomeroomAssignment::create(['classroom_term_id' => $ledger->classroom_term_id, 'teacher_id' => $other->id]);
        $card = new ReportCard(['classroom_term_id' => $ledger->classroom_term_id]);
        $this->assertSame('Inas Zafirah', \App\Support\ReportHomeroomName::format($card, 'Inas Zafirah'));
        $this->assertSame('Ustadzah Inas Zafirah, S.Pd.', \App\Support\ReportHomeroomName::format($card, 'Inas Zafirah', $wali->teacher->id));
    }

    public function test_female_homeroom_title_is_not_duplicated_on_second_semester_prints(): void
    {
        [$ledger, $wali] = $this->context('genap');
        $wali->teacher->update(['name' => 'Inas Zafirah', 'gender' => 'female']);
        app(ReportCardAutomation::class)->createMissing($ledger, $wali->id);
        $card = ReportCard::sole();
        $url = route('report-cards.print', $card);
        $this->actingAs($wali)->get($url)->assertOk()->assertSee('Ustadzah Inas Zafirah');
        app(ReportCardPrintOptions::class)->save($card, ['homeroom_name' => 'Ustadzah Inas Zafirah'], $wali);
        $this->get($url)->assertOk()->assertSee('Ustadzah Inas Zafirah')->assertDontSee('Ustadzah Ustadzah');
    }

    public function test_term_order_skips_absent_subjects_and_preserves_class_visibility_and_frozen_reports(): void
    {
        [$ledger, $wali] = $this->context();
        $class = $ledger->classroomTerm;
        $other = ClassroomTerm::create(['academic_term_id' => $class->academic_term_id,
            'classroom_id' => Classroom::create(['name' => 'Kelas B'])->id, 'name' => 'Kelas B']);
        $data = $ledger->snapshot_data;
        $ids = [];
        foreach (['Fiqih', 'Suluk', 'Hadis'] as $i => $name) {
            $id = DiniyyahSubject::create(['name' => $name, 'code' => 'test-order-'.$i])->id;
            $ids[] = $id;
            $other->diniyyahClassSubjects()->create(['subject_id' => $id, 'assessment_method' => 'weighted']);
            if ($i < 2) {
                $class->diniyyahClassSubjects()->create(['subject_id' => $id, 'assessment_method' => 'weighted']);
                $data['columns'][$i]['subject_id'] = $id;
            }
        }
        $ledger->update(['snapshot_data' => $data]);
        app(ReportCardAutomation::class)->createMissing($ledger, $wali->id);
        $card = ReportCard::sole();
        $before = $card->snapshots()->sole()->snapshot_data;
        $url = route('admin.report-card-subjects.order', $class->academic_term_id);
        $positions = [$ids[1] => 1, $ids[2] => 2, $ids[0] => 3];
        $this->actingAs($wali, 'admin')->put($url, ['positions' => $positions])->assertForbidden();
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin, 'admin')->get(route('admin.report-card-subjects.index', ['academic_term_id' => $class->academic_term_id]))
            ->assertOk()->assertSee('Urutan semua kelas')->assertSee('Hadis');
        $this->put($url, ['positions' => array_fill_keys($ids, 1)])->assertSessionHasErrors();
        $layout = app(\App\Services\ReportCardSubjectLayout::class);
        $names = [$ids[0] => 'الفقه', $ids[1] => 'السلوك', $ids[2] => 'الحديث'];
        $payload = ['positions' => $positions, 'arabic_names' => $names,
            'names_version' => $layout->namesVersion($layout->termOptions($class->academic_term_id, []))];
        $this->actingAs($wali, 'admin')->put($url, $payload)->assertForbidden();
        $this->actingAs($admin, 'admin')->put($url, $payload)->assertSessionHasNoErrors();
        $this->put($url, $payload)->assertSessionHasErrors('arabic_names');
        $this->assertSame(['السلوك', 'الحديث', 'الفقه'], array_column($layout->options($other), 'arabic_name'));
        $this->assertSame(['السلوك', 'الفقه'], array_column($layout->options($class), 'arabic_name'));
        $next = AcademicTerm::create(['academic_year_id' => $ledger->academicTerm->academic_year_id, 'name' => 'Genap', 'semester' => 'genap']);
        $nextClass = ClassroomTerm::create(['academic_term_id' => $next->id, 'classroom_id' => $class->classroom_id, 'name' => 'Kelas semester baru']);
        $nextClass->diniyyahClassSubjects()->create(['subject_id' => $ids[0], 'assessment_method' => 'weighted']);
        $this->assertSame([], $layout->termOrder($next->id));
        $this->assertSame(['الفقه'], array_column($layout->options($nextClass), 'arabic_name'));
        $this->assertSame(['السلوك', 'الفقه'], array_column(app(ReportCardPrintService::class)->data($card)['subjects'], 'arabic_name'));
        $this->assertSame(['Suluk', 'Hadis', 'Fiqih'], array_column($layout->options($other), 'name'));
        $this->assertSame(['Suluk', 'Fiqih'], array_column($layout->options($class), 'name'));
        $this->get(route('admin.report-card-subjects.index', ['academic_term_id' => $class->academic_term_id, 'classroom_term_id' => $class->id]))
            ->assertOk()->assertSee('Urutan mengikuti pengaturan semua kelas');
        $this->actingAs($wali)->get(route('report-cards.print', $card))->assertOk()
            ->assertSeeInOrder(['Suluk', 'السلوك', 'Fiqih', 'الفقه'])->assertDontSee('Hadis')->assertDontSee('الحديث');
        $this->assertSame($before, $card->snapshots()->sole()->snapshot_data);
        $classUrl = route('admin.report-card-subjects.update', $class);
        $fields = [
            $ids[0] => ['visible' => 0],
            $ids[1] => ['visible' => 1],
        ];
        $this->actingAs($admin, 'admin')->put($classUrl, ['subjects' => $fields])->assertSessionHasNoErrors();
        $visible = app(ReportCardPrintService::class)->data($card)['subjects'];
        $this->assertSame(['Suluk'], array_column($visible, 'name'));
        $this->assertSame('السلوك', $visible[0]['arabic_name']);
        $fields[$ids[0]]['visible'] = 1;
        $this->put($classUrl, ['subjects' => $fields])->assertSessionHasNoErrors();
        $this->actingAs($wali);
        app(ReportCardWorkflow::class)->lock($card, $wali);
        $names[$ids[1]] = 'السلوك الجديد';
        $this->actingAs($admin, 'admin')->put($url, ['positions' => array_combine($ids, [1, 2, 3]), 'arabic_names' => $names,
            'names_version' => $layout->namesVersion($layout->termOptions($class->academic_term_id, $positions))])->assertSessionHasNoErrors();
        $this->assertSame('السلوك', app(ReportCardPrintService::class)->data($card->fresh())['subjects'][0]['arabic_name']);
        $this->assertSame(['Suluk', 'Fiqih'], array_column(app(ReportCardPrintService::class)->data($card->fresh())['subjects'], 'name'));
    }

    public function test_admin_subject_settings_apply_to_existing_drafts_and_freeze_at_lock(): void
    {
        [$snapshot, $homeroom] = $this->context();
        $classroom = $snapshot->classroomTerm;
        $ledgerData = $snapshot->snapshot_data;
        $fields = [];
        foreach ($ledgerData['columns'] as $index => &$column) {
            $code = 'report-test-'.($index + 1);
            $subject = DiniyyahSubject::create(['code' => $code, 'name' => $column['subject_name']]);
            $classroom->diniyyahClassSubjects()->create(['subject_id' => $subject->id, 'assessment_method' => 'weighted', 'sort_order' => $index + 1]);
            $column['subject_id'] = $subject->id;
            $fields[$subject->id] = [
                'visible' => $index === 0 ? '0' : '1',
                'sort_order' => $index === 1 ? 1 : 2,
                'arabic_name' => [1 => 'السلوك', 2 => 'الصلاة'][$index] ?? null,
            ];
        }
        unset($column);
        $snapshot->update(['snapshot_data' => $ledgerData]);
        app(ReportCardAutomation::class)->createMissing($snapshot, $homeroom->id);
        $card = ReportCard::sole();
        $archive = $card->snapshots()->sole();
        $archivedPrint = $archive->snapshot_data;
        unset($archivedPrint['print']['subject_catalog']);
        $archive->update(['snapshot_data' => $archivedPrint]);
        $before = $card->fresh(['lines', 'snapshots'])->toArray();
        $ledgerBefore = $snapshot->fresh(['rows.cells'])->toArray();
        $indexUrl = route('admin.report-card-subjects.index', ['academic_term_id' => $classroom->academic_term_id, 'classroom_term_id' => $classroom->id]);
        $updateUrl = route('admin.report-card-subjects.update', $classroom);

        Role::findOrCreate('kabag_diniyyah', 'web');
        $kabag = User::factory()->create()->assignRole('kabag_diniyyah');
        $this->actingAs($kabag, 'admin')->get($indexUrl)->assertForbidden();
        $this->put($updateUrl, ['subjects' => $fields])->assertForbidden();
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin, 'admin')->get($indexUrl)->assertOk()->assertSee('Pengaturan Mapel Rapor')->assertSee('Fiqih');

        // Legacy class labels stay available until an admin sets shared labels.
        app(\App\Services\ReportCardSubjectLayout::class)->save($classroom, $fields);
        $fields = array_map(fn ($field) => array_diff_key($field, ['arabic_name' => true]), $fields);
        $this->from($indexUrl)->put($updateUrl, ['subjects' => $fields])->assertRedirect($indexUrl)->assertSessionHasNoErrors();
        $data = app(ReportCardPrintService::class)->data($card);
        $this->assertSame(['Suluk'], array_column($data['subjects'], 'name'));
        $this->assertSame('السلوك', $data['subjects'][0]['arabic_name']);
        $this->assertSame(90.0, $data['subject_average']);
        $this->assertSame($before, $card->fresh(['lines', 'snapshots'])->toArray());
        $this->assertSame($ledgerBefore, $snapshot->fresh(['rows.cells'])->toArray());

        $fields[array_key_first($fields)]['visible'] = '1';
        $this->from($indexUrl)->put($updateUrl, ['subjects' => $fields])->assertSessionHasNoErrors();
        $this->assertSame(['Suluk', 'Fiqih'], array_column(app(ReportCardPrintService::class)->data($card)['subjects'], 'name'));
        $this->actingAs($homeroom, 'web')->get(route('report-cards.show', $card))->assertOk()->assertSeeInOrder(['Suluk', 'السلوك', 'Fiqih']);
        $this->get(route('report-cards.print', $card))->assertOk()->assertSeeInOrder(['Suluk', 'السلوك', 'Fiqih', 'الصلاة']);

        app(ReportCardWorkflow::class)->lock($card, $homeroom);
        app(ReportCardWorkflow::class)->publish($card, $homeroom);
        $locked = $card->fresh(['lines', 'snapshots'])->toArray();
        $lockedData = app(ReportCardPrintService::class)->data($card);
        $fields[array_key_first($fields)]['visible'] = '0';
        $this->actingAs($admin, 'admin')->from($indexUrl)->put($updateUrl, ['subjects' => $fields])->assertSessionHasNoErrors();
        $this->assertSame($locked, $card->fresh(['lines', 'snapshots'])->toArray());
        $this->assertSame($lockedData, app(ReportCardPrintService::class)->data($card));
    }

    public function test_tafsir_from_old_ledgers_is_printed_only_for_mustawa_one(): void
    {
        [$snapshot, $homeroom] = $this->context();
        $ledgerData = $snapshot->snapshot_data;
        $ledgerData['columns'][0]['subject_name'] = 'Tafsir Al Quran';
        $ledgerData['columns'][0]['subject_code'] = 'tafsir';
        $snapshot->update(['snapshot_data' => $ledgerData]);
        app(ReportCardAutomation::class)->createMissing($snapshot, $homeroom->id);
        $card = ReportCard::sole();
        $print = app(ReportCardPrintService::class);
        foreach (range(1, 6) as $level) {
            $snapshot->classroomTerm->classroom()->update(['level_name' => "Mustawa $level"]);
            $data = $print->data($card->fresh());
            $this->assertSame($level === 1, in_array('Tafsir Al Quran', array_column($data['subjects'], 'name'), true));
        }
        $this->assertDatabaseHas('report_card_lines', ['report_card_id' => $card->id, 'source_id' => 1001, 'score_numeric' => 80.25]);
    }

    public function test_homeroom_guide_keeps_legacy_reports_on_their_original_print_path(): void
    {
        [$snapshot, $user] = $this->context();
        $snapshot->update(['snapshot_data' => array_replace($snapshot->snapshot_data, ['layout_version' => 'legacy'])]);
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $card = ReportCard::sole();
        $archive = $card->snapshots()->sole();
        $archiveData = $archive->snapshot_data;
        unset($archiveData['print']);
        $archive->update(['layout_version' => 'legacy', 'snapshot_data' => $archiveData]);
        $workflow = app(ReportCardWorkflow::class);
        $workflow->lock($card, $user);
        $workflow->publish($card, $user);
        $reportBefore = $card->fresh(['lines', 'attendance', 'snapshots'])->toArray();
        $ledgerBefore = $snapshot->fresh(['rows.cells'])->toArray();

        $this->actingAs($user)->get(route('guru.report-workflow', ['classroom_term_id' => $snapshot->classroom_term_id]))
            ->assertOk()->assertSee('Buka rapor arsip')->assertSee('1 rapor arsip')->assertDontSee('Unduh PDF seluruh kelas');
        $this->get(route('report-cards.classroom', $snapshot))->assertOk()->assertSee('Rapor arsip · cetak per santri')
            ->assertDontSee('Unduh PDF seluruh kelas');
        $this->get(route('report-cards.show', $card))->assertOk()->assertViewIs('report-cards.show')->assertSee('Kembali ke Alur Nilai & Rapor');
        $this->get(route('report-cards.print', $card))->assertOk()->assertViewIs('report-cards.print')->assertSee('Santri Test');
        $this->assertSame($reportBefore, $card->fresh(['lines', 'attendance', 'snapshots'])->toArray());
        $this->assertSame($ledgerBefore, $snapshot->fresh(['rows.cells'])->toArray());
    }

    public function test_homeroom_guide_points_to_admin_when_the_report_date_is_missing(): void
    {
        [$snapshot, $user] = $this->context();
        $snapshot->academicTerm->update(['report_issue_date' => null]);
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);

        $this->actingAs($user)->get(route('guru.report-workflow', ['classroom_term_id' => $snapshot->classroom_term_id]))
            ->assertOk()->assertSee('Menunggu tanggal rapor')->assertSee('Hubungi Admin')->assertSee('Santri Test')
            ->assertDontSee('Unduh PDF seluruh kelas');
    }

    public function test_wali_kelas_can_only_access_the_assigned_class_and_cannot_edit_scores(): void
    {
        [$snapshot, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $card = ReportCard::firstOrFail();
        $other = User::factory()->create();
        $other->assignRole('guru');
        Teacher::create(['name' => 'Guru lain', 'user_id' => $other->id, 'status' => 'active']);
        $this->actingAs($other)->get(route('report-cards.classroom', $snapshot))->assertForbidden();
        $this->actingAs($other)->get(route('report-cards.show', $card))->assertForbidden();
        $this->actingAs($other)->get(route('report-cards.download-pdf', $card))->assertForbidden();
        $this->actingAs($other)->get(route('report-cards.classroom.pdf', $snapshot))->assertForbidden();
        $this->get(route('report-cards.classroom.labels', $snapshot))->assertForbidden();
        $this->actingAs($other)->put(route('report-cards.print-options', $card), [])->assertForbidden();
        $this->actingAs($other)->post(route('report-cards.generate', $snapshot))->assertForbidden();

        $oldSnapshot = $card->snapshots()->first()->toArray();
        $data = app(ReportCardPrintService::class)->data($card);
        $options = array_replace($data['options'], ['issue_date' => '2026-12-20', 'note' => 'Semangat belajar.', 'total_score' => 1]);
        $this->actingAs($user)->put(route('report-cards.print-options', $card), $options)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('590.25', $card->fresh()->total_score);
        $this->assertSame($oldSnapshot, $card->snapshots()->oldest('id')->first()->toArray());
        $this->assertSame('Semangat belajar.', app(ReportCardPrintService::class)->data($card)['options']['note']);
        $this->assertSame(2, $card->snapshots()->count());

        HomeroomAssignment::query()->update(['ends_at' => today()->subDay()]);
        $this->actingAs($user)->get(route('report-cards.show', $card))->assertForbidden();
    }

    public function test_genap_requires_a_decision_and_uses_the_correct_sheet(): void
    {
        [$snapshot, $user] = $this->context('genap');
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $card = ReportCard::firstOrFail();
        $data = app(ReportCardPrintService::class)->data($card);
        $this->assertContains('Keputusan kenaikan kelas', app(ReportCardTemplateData::class)->missing($data));
        $this->actingAs($user)->from(route('report-cards.show', $card))->get(route('report-cards.download-pdf', $card))->assertRedirect()->assertSessionHasErrors('print');
        $this->actingAs($user)->put(route('report-cards.print-options', $card), array_replace($data['options'], ['promotion_status' => 'promoted', 'next_class' => null]))->assertSessionHasNoErrors();
        $this->assertContains('Kelas tujuan', app(ReportCardPrintService::class)->readiness($card));
        $beforeLock = $card->fresh()->getAttributes();
        try {
            app(ReportCardWorkflow::class)->lock($card, $user);
            $this->fail('Rapor dengan kelas tujuan kosong seharusnya tidak bisa dikunci.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('Kelas tujuan', $exception->getMessage());
        }
        $this->assertSame($beforeLock, $card->fresh()->getAttributes());
        app(ReportCardPrintOptions::class)->save($card, array_replace($data['options'], ['promotion_status' => 'promoted', 'next_class' => 'Mustawa 6']), $user);
        $page = app(ReportCardPrintService::class)->page($card);
        $this->assertSame('CETAK SMT2', $page['sheet']);
        $this->assertSame([], $page['missing']);
        $this->assertSame('Mustawa 6', collect($page['cells'])->firstWhere('address', 'N42')['text']);
        app(ReportCardWorkflow::class)->lock($card, $user);
        $this->actingAs($user)->put(route('report-cards.print-options', $card), $data['options'])->assertForbidden();
    }

    public function test_preexisting_locked_incomplete_f4_can_only_be_reopened_with_an_audited_revision(): void
    {
        [$snapshot, $homeroom] = $this->context('genap');
        app(ReportCardAutomation::class)->createMissing($snapshot, $homeroom->id);
        $card = ReportCard::firstOrFail();
        $card->update(['status' => 'locked']);
        $original = $card->snapshots()->latest('id')->firstOrFail();
        $data = $original->snapshot_data;
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));
        $workflow = app(ReportCardWorkflow::class);

        try {
            $workflow->publish($card, $admin);
            $this->fail('Rapor terkunci yang belum lengkap seharusnya tidak terbit.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('Keputusan kenaikan kelas', $exception->getMessage());
        }
        $this->assertSame('locked', $card->fresh()->status);
        $workflow->openRevision($card, $admin, 'Melengkapi keputusan kenaikan kelas.');
        $this->assertSame('draft', $card->fresh()->status);
        $this->assertSame($data, $original->fresh()->snapshot_data);
        $this->assertSame('locked', $card->revisionLogs()->sole()->before_data['status']);
    }

    public function test_failed_automatic_generation_rolls_back_all_cards_and_does_not_change_the_ledger(): void
    {
        [$snapshot, $user] = $this->context();
        $snapshot->update(['status' => 'draft']);
        $snapshot->rows()->first()->cells()->where('column_key', 'attendance_permission')->delete();
        $this->mock(DiniyyahCombinedLedger::class)->shouldReceive('ensureCurrent')->once();
        try {
            app(DiniyyahLedgerWorkflow::class)->lock($snapshot, $user);
            $this->fail('Missing ledger attendance must block generation.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('100%', $e->getMessage());
        }
        $this->assertSame('draft', $snapshot->fresh()->status);
        $this->assertDatabaseCount('report_cards', 0);
        $this->assertDatabaseCount('report_card_lines', 0);
    }

    public function test_the_template_expands_for_additional_assigned_subjects_and_practice_rows(): void
    {
        [$snapshot, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $data = app(ReportCardPrintService::class)->data(ReportCard::firstOrFail());
        $data['subjects'] = array_fill(0, 10, $data['subjects'][0]);
        $data['subjects'][9]['name'] = 'Mapel tambahan';
        $data['practice'] = array_fill(0, 3, $data['practice'][0]);
        $data['practice'][2]['material'] = 'Praktik ketiga';
        $page = app(ReportCardTemplateRenderer::class)->page($data);
        $this->assertTrue(collect($page['cells'])->contains('text', 'Mapel tambahan'));
        $this->assertTrue(collect($page['cells'])->contains('text', 'Praktik ketiga'));
        $this->assertLessThanOrEqual(($page['paper']['height_mm'] - 9) * 96 / 25.4, $page['height'] * $page['scale']);
        $this->assertSame('Nol', app(ReportCardTemplateData::class)->words(0));
        $this->assertSame('Seratus', app(ReportCardTemplateData::class)->words(99.96));
        $this->assertSame('Delapan Puluh Lima Koma Tujuh', app(ReportCardTemplateData::class)->words(85.65));
    }

    public function test_first_semester_uses_cetak_smt1_typography_and_keeps_arabic_subjects_in_their_row(): void
    {
        [$ledger, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($ledger, $user->id);
        $data = app(ReportCardPrintService::class)->data(ReportCard::sole());
        $data['subjects'][0]['arabic_name'] = 'العقيدة والأخلاق';
        $page = app(ReportCardTemplateRenderer::class)->page($data);
        $cells = collect($page['cells'])->keyBy('address');
        foreach ([
            'D4' => ['Calibri', 24, true], 'D5' => ['Ebrima', 14, true],
            'D6' => ['Arial', 9.5, false], 'A12' => ['Calibri', 12, true],
            'E16' => ['Calibri', 11, false],
        ] as $address => $expected) {
            $cell = $cells[$address];
            $this->assertSame($expected, [$cell['font'], $cell['size'], $cell['bold']]);
        }
        $this->assertFalse($cells['E16']['wrap']);
        $this->assertTrue($cells['E16']['fit_width']);
        foreach ([false, true] as $isPdf) {
            $html = view('report-cards.template-print', ['pages' => [$page], 'isPdf' => $isPdf])->render();
            $this->assertStringContainsString("font-family:'Calibri',ReportLatin,ReportArabic,sans-serif;font-size:24pt", $html);
        }
    }

    public function test_juz_and_score_fit_between_the_tahfidz_headers_in_both_semesters(): void
    {
        [$snapshot, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $data = app(ReportCardPrintService::class)->data(ReportCard::sole());
        foreach (['ganjil', 'genap'] as $semester) {
            $data['semester'] = $semester;
            foreach (['Juz 28, 27, 26, 25 & 24', 'Juz 30, 29, 28, 27 & 26 (Adz Dzariyat - Al Fath)'] as $index => $juz) {
                $data['tahfidz']['tahfidz_juz'] = $juz;
                $cells = collect(app(ReportCardTemplateRenderer::class)->page($data)['cells'])->keyBy('address');
                foreach (['A', 'J'] as $column) {
                    $header = $cells[$column.'25'];
                    $row = $cells[$column.'26'];
                    $this->assertEqualsWithDelta($header['y'] + $header['height'], $row['y'], 0.001);
                    $this->assertEqualsWithDelta($cells['A27']['y'], $row['y'] + $row['height'], 0.001);
                }
                $this->assertSame($juz, $cells['A26']['text']);
                $this->assertTrue($cells['A26']['wrap']);
                $this->assertSame($index === 1, $cells['A26']['height'] > 20);
            }
        }
    }

    public function test_f4_total_adds_the_printed_scores_in_both_semesters(): void
    {
        [$snapshot, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $card = ReportCard::firstOrFail();
        $data = app(ReportCardPrintService::class)->data($card);
        $data['subjects'][0]['score'] = 80.04;
        $data['subjects'][1]['score'] = 80.04;
        foreach (range(3, 7) as $number) {
            $data['subjects'][] = array_replace($data['subjects'][0], ['name' => 'Mapel '.$number, 'score' => 10.04]);
        }
        $data['practice'][0]['score'] = 72.05;
        $data['practice'][] = array_replace($data['practice'][0], ['material' => 'Praktik kedua', 'score' => 12.25]);
        $data['tahfidz'] = array_replace($data['tahfidz'], [
            'tahfidz_uas' => 0, 'tahfidz_sabaq' => 81.55, 'tahfidz_sabqi' => 79.94, 'tahfidz_manzil' => 83.04,
        ]);

        $renderer = app(ReportCardTemplateRenderer::class);
        foreach (['ganjil', 'genap'] as $semester) {
            $data['semester'] = $semester;
            $cells = collect($renderer->page($data)['cells']);
            $this->assertSame('80', $cells->firstWhere('address', 'I16')['text']);
            $this->assertSame('80', $cells->firstWhere('address', 'I17')['text']);
            $this->assertSame(['10', '10'], $cells->where('address', 'I21')->pluck('text')->all());
            $this->assertSame('0', $cells->firstWhere('address', 'J26')['text']);
            $this->assertSame('81,6', $cells->firstWhere('address', 'J28')['text']);
            $this->assertSame('79,9', $cells->firstWhere('address', 'J29')['text']);
            $this->assertSame('83', $cells->firstWhere('address', 'J30')['text']);
            $this->assertSame(['72,1', '12,3'], $cells->where('address', 'J33')->pluck('text')->all());
            $this->assertSame('538,9', $cells->firstWhere('address', 'J35')['text']);
        }

        $data['tahfidz']['tahfidz_manzil'] = null;
        $cells = collect($renderer->page($data)['cells']);
        $this->assertSame('—', $cells->firstWhere('address', 'J35')['text']);
        $this->assertSame('590.25', $card->fresh()->total_score);
        $this->assertSame(2, $card->fresh()->rank_in_class);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_pdf_contains_one_f4_page_per_student_without_blank_pages(): void
    {
        [$snapshot, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $card = ReportCard::firstOrFail();
        $service = app(ReportCardPrintService::class);
        $limit = ini_set('memory_limit', '128M');
        try {
            $pdf = $service->pdf(array_fill(0, 21, $card));
        } finally {
            ini_set('memory_limit', $limit);
        }
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertMatchesRegularExpression('/\/Count 21\b/', $pdf);
        $this->assertMatchesRegularExpression('/Calibri|Carlito/', $pdf);
        $this->assertMatchesRegularExpression('/NotoSansArabic|Calibri/', $pdf);
        foreach (['logo_file', 'principal_signature_file'] as $asset) {
            [$width] = getimagesize(resource_path('report-cards/'.config('report-cards.'.$asset)));
            $this->assertMatchesRegularExpression('/\/Width\s+'.$width.'\b/', $pdf);
        }
        $this->assertMatchesRegularExpression('/\/MediaBox\s*\[0 0 612(?:\.0+)? 936(?:\.0+)?\]/', $pdf);
    }

    public function test_revision_refresh_requires_an_audited_revision_and_keeps_manual_options_and_old_snapshots(): void
    {
        [$snapshot, $user] = $this->context();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user->assignRole('admin');
        $automation = app(ReportCardAutomation::class);
        $automation->createMissing($snapshot, $user->id);
        $card = ReportCard::firstOrFail();
        try {
            $automation->refreshRevision($card, $user);
            $this->fail('A normal draft must not be overwritten.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('alasan tercatat', $exception->getMessage());
        }
        $options = app(ReportCardPrintService::class)->data($card)['options'];
        $options['note'] = 'Catatan yang harus tetap tersimpan.';
        app(ReportCardPrintOptions::class)->save($card, $options, $user);
        $old = $card->snapshots()->orderBy('id')->get()->toArray();
        $workflow = app(ReportCardWorkflow::class);
        $workflow->lock($card, $user);
        $workflow->publish($card, $user);
        $workflow->openRevision($card, $user, 'Koreksi berdasarkan leger final yang diverifikasi');
        $automation->refreshRevision($card->fresh(), $user);
        $this->assertSame($options['note'], app(ReportCardPrintService::class)->data($card)['options']['note']);
        $this->assertSame($old, $card->snapshots()->orderBy('id')->limit(2)->get()->toArray());
        $this->assertSame(3, $card->snapshots()->count());
    }

    public function test_class_pdf_refuses_to_silently_omit_a_student_without_a_report(): void
    {
        [$snapshot, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $student = Student::create(['name' => 'Santri Kedua', 'nis' => '00234', 'gender' => 'female', 'status' => 'active']);
        $enrollment = ClassEnrollment::create(['academic_term_id' => $snapshot->academic_term_id, 'classroom_term_id' => $snapshot->classroom_term_id, 'student_id' => $student->id, 'status' => 'active']);
        $row = $snapshot->rows()->first()->replicate();
        $row->class_enrollment_id = $enrollment->id;
        $row->student_name = $student->name;
        $row->student_nis = $student->nis;
        $row->save();
        $this->actingAs($user)->from(route('report-cards.classroom', $snapshot))->get(route('report-cards.classroom.pdf', $snapshot))->assertRedirect()->assertSessionHasErrors('print');
        $this->actingAs($user)->get(route('report-cards.classroom', $snapshot))->assertOk()->assertSee('1 santri belum memiliki rapor');
        $this->get(route('guru.report-workflow', ['classroom_term_id' => $snapshot->classroom_term_id]))->assertOk()
            ->assertSee('Buat rapor yang belum ada')->assertSee('Santri Kedua')->assertDontSee('Unduh PDF seluruh kelas');
    }

    public function test_new_notes_cover_top_three_in_both_semesters_and_period_format_is_automatic(): void
    {
        [$snapshot, $user] = $this->context();
        $snapshot->academicTerm->academicYear->update(['name' => '2026-2027']);
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $data = app(ReportCardPrintService::class)->data(ReportCard::firstOrFail());
        $this->assertSame('2026/2027', $data['academic_year']);
        foreach (['ganjil' => '1 (Satu)', 'genap' => '2 (Dua)'] as $semester => $label) {
            foreach ([1, 2, 3, 4] as $rank) {
                $data['semester'] = $semester;
                $data['rank'] = $rank;
                $page = app(ReportCardTemplateRenderer::class)->page($data);
                $note = collect($page['cells'])->firstWhere('address', 'A36')['text'];
                $this->assertStringContainsString($rank <= 3 ? 'mendapat peringkat ke '.$rank : 'telah menyelesaikan KBM', $note);
                $this->assertSame($label, collect($page['cells'])->firstWhere('address', 'Q8')['text']);
                $this->assertSame('2026/2027', collect($page['cells'])->firstWhere('address', 'Q9')['text']);
            }
        }
        // Historical payloads retain the original semester-1 top-two rule.
        unset($data['note_policy']);
        $data['semester'] = 'ganjil';
        $data['rank'] = 3;
        $page = app(ReportCardTemplateRenderer::class)->page($data);
        $this->assertStringContainsString('telah menyelesaikan KBM', collect($page['cells'])->firstWhere('address', 'A36')['text']);
    }

    public function test_principal_name_is_fixed_in_form_and_cannot_be_changed_by_submissions(): void
    {
        [$snapshot, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $card = ReportCard::firstOrFail();
        $original = $card->snapshots()->first()->toArray();
        $options = app(ReportCardPrintService::class)->data($card)['options'];
        $this->assertSame('Ustadz Ahmad Nurul Huda', $options['principal_name']);
        $this->actingAs($user)->get(route('report-cards.show', $card))
            ->assertOk()->assertSee('Nama kepala sekolah (tetap)')
            ->assertDontSee('name="principal_name"', false);
        unset($options['principal_name']);
        $this->put(route('report-cards.print-options', $card), $options)->assertSessionHasNoErrors()->assertRedirect();
        $options['principal_name'] = 'Nama yang tidak diizinkan';
        $this->put(route('report-cards.print-options', $card), $options)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Ustadz Ahmad Nurul Huda', $card->snapshots()->latest('id')->first()->snapshot_data['print']['options']['principal_name']);
        $this->assertSame($original, $card->snapshots()->oldest('id')->first()->toArray());
        $this->assertSame('590.25', $card->fresh()->total_score);
    }

    public function test_supplied_signature_fits_between_title_and_name_in_both_semesters_and_expanded_layouts(): void
    {
        [$snapshot, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $data = app(ReportCardPrintService::class)->data(ReportCard::firstOrFail());
        $asset = resource_path('report-cards/'.config('report-cards.principal_signature_file'));
        $this->assertSame('bd472c6bed34293dd00d331921608a3273829f39d1acfea3cf9e2aaeffe82257', hash_file('sha256', $asset));
        [$width, $height] = getimagesize($asset);
        foreach (['ganjil' => ['H52', 'H56'], 'genap' => ['H54', 'H58']] as $semester => [$titleAddress, $nameAddress]) {
            foreach ([false, true] as $expanded) {
                $renderData = $data;
                $renderData['semester'] = $semester;
                if ($expanded) {
                    $renderData['subjects'] = array_fill(0, 8, $data['subjects'][0]);
                    $renderData['practice'] = array_fill(0, 2, $data['practice'][0]);
                }
                $page = app(ReportCardTemplateRenderer::class)->page($renderData);
                $signature = collect($page['images'])->firstWhere('signature', true);
                $title = collect($page['cells'])->firstWhere('address', $titleAddress);
                $name = collect($page['cells'])->firstWhere('address', $nameAddress);
                $this->assertSame('Ustadz Ahmad Nurul Huda', $name['text']);
                $this->assertSame(file_get_contents($asset), base64_decode(explode(',', $signature['src'], 2)[1]));
                $this->assertEqualsWithDelta($width / $height, $signature['width'] / $signature['height'], .001);
                $this->assertEqualsWithDelta($name['x'] + $name['width'] / 2, $signature['x'] + $signature['width'] / 2, .001);
                $titleTextBottom = $title['y'] + ($title['height'] + $title['size'] * 4 / 3 * 1.12) / 2;
                $nameTextTop = $name['y'] + ($name['height'] - $name['size'] * 4 / 3 * 1.12) / 2;
                $this->assertGreaterThan(56, $signature['height']);
                $this->assertGreaterThanOrEqual($titleTextBottom + 1, $signature['y']);
                $this->assertLessThanOrEqual($nameTextTop - 1, $signature['y'] + $signature['height']);
            }
        }
    }

    public function test_viewing_existing_reports_never_rewrites_snapshots_or_signs_for_a_different_archived_principal(): void
    {
        [$snapshot, $user] = $this->context();
        app(ReportCardAutomation::class)->createMissing($snapshot, $user->id);
        $card = ReportCard::firstOrFail();
        $stored = $card->snapshots()->first();
        $payload = $stored->snapshot_data;
        $payload['print']['options']['principal_name'] = 'Kepala pada arsip lama';
        $stored->update(['snapshot_data' => $payload]);
        foreach (['draft', 'locked', 'published'] as $status) {
            $card->update(['status' => $status]);
            $before = $card->fresh(['snapshots', 'lines', 'attendance'])->toArray();
            $print = app(ReportCardPrintService::class)->data($card);
            $page = app(ReportCardPrintService::class)->page($card);
            $this->assertSame($status === 'draft' ? 'Ustadz Ahmad Nurul Huda' : 'Kepala pada arsip lama', $print['options']['principal_name']);
            $this->assertSame($status === 'draft', collect($page['images'])->contains('signature', true));
            $this->assertSame($before, $card->fresh(['snapshots', 'lines', 'attendance'])->toArray());
        }
    }

    private function context(string $semester = 'ganjil'): array
    {
        Role::firstOrCreate(['name' => 'guru', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('guru');
        $teacher = Teacher::create(['user_id' => $user->id, 'name' => 'Ustadzah Test', 'status' => 'active']);
        $school = School::create(['name' => 'Griya Quran']);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2026/2027']);
        $term = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => ucfirst($semester), 'semester' => $semester, 'ends_at' => '2026-12-20', 'report_issue_date' => '2026-12-20']);
        $class = Classroom::create(['name' => 'Mustawa 5 Akhwat']);
        $classroom = ClassroomTerm::create(['academic_term_id' => $term->id, 'classroom_id' => $class->id, 'name' => $class->name]);
        HomeroomAssignment::create(['classroom_term_id' => $classroom->id, 'teacher_id' => $teacher->id]);
        $student = Student::create(['name' => 'Santri Test', 'gender' => 'female', 'nis' => '00123', 'status' => 'active']);
        $enrollment = ClassEnrollment::create(['academic_term_id' => $term->id, 'classroom_term_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);
        $columns = [];
        foreach ([1001 => ['Fiqih', 'weighted'], 1002 => ['Suluk', 'direct'], 1003 => ['Praktik Ibadah', 'practical']] as $id => [$name, $method]) {
            $columns[] = ['key' => 'assessment_'.$id, 'label' => $name, 'subject_name' => $name, 'subject_arabic_name' => $id === 1001 ? 'الفقه' : null, 'assessment_set_id' => $id,
                'source_type' => 'diniyyah_assessment_set', 'assessment_method' => $method, 'kkm' => 70, 'tested_material' => $id === 1003 ? 'Shalat Jenazah' : null, 'appears_on_report' => true];
        }
        $snapshot = DiniyyahLedgerSnapshot::create(['academic_term_id' => $term->id, 'classroom_term_id' => $classroom->id, 'title' => 'Leger Test', 'status' => 'locked',
            'snapshot_data' => ['layout_version' => 'combined-v1', 'columns' => $columns, 'summary' => ['blocking_issues' => 0]]]);
        $row = $snapshot->rows()->create(['class_enrollment_id' => $enrollment->id, 'row_number' => 1, 'student_name' => $student->name, 'student_nis' => $student->nis, 'total_diniyyah_score' => 270.25, 'average_diniyyah_score' => 90.08, 'rank_in_class' => 1]);
        foreach ([1001 => 80.25, 1002 => 90, 1003 => 100] as $id => $score) {
            $row->cells()->create(['column_key' => 'assessment_'.$id, 'source_id' => $id, 'source_type' => 'diniyyah_assessment_set', 'label' => $columns[$id - 1001]['label'], 'value_numeric' => $score, 'sort_order' => $id]);
        }
        foreach (['tahfidz_uas' => 80, 'tahfidz_sabaq' => 80, 'tahfidz_sabqi' => 80, 'tahfidz_manzil' => 80, 'combined_total' => 590.25, 'combined_average' => 84.32, 'combined_rank' => 2, 'attendance_sick' => 2, 'attendance_permission' => 0, 'attendance_absent' => 1] as $key => $value) {
            $row->cells()->create(['column_key' => $key, 'source_type' => str_starts_with($key, 'tahfidz') ? 'tahfidz_snapshot' : 'combined_summary', 'label' => $key, 'value_numeric' => $value]);
        }
        $row->cells()->create(['column_key' => 'tahfidz_juz', 'source_type' => 'tahfidz_snapshot', 'label' => 'Juz UAS', 'value_text' => 'Juz 30']);

        return [$snapshot, $user];
    }
}
