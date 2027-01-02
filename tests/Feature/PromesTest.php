<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Services\PromesMatrix;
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

    public function test_template_for_mustawa_six_uses_its_own_calendar_and_rejects_stale_files(): void
    {
        $term = new AcademicTerm;
        $term->starts_at = '2027-01-01';
        $plan = new DiniyyahPromes(['mustawa'=>6, 'calendar'=>DiniyyahPromes::calendar(6, $term),
            'teacher_id'=>1, 'version'=>5, 'subject_id'=>2, 'academic_term_id'=>3, 'jp'=>1,
            'goal'=>'Tujuan lama', 'weeks'=>[7=>['chapter'=>'Bab April', 'material'=>'Pertemuan April']]]);
        $excel = new \App\Services\PromesWorkbook;
        $book = $excel->create($plan, 'Fiqih', 'Genap');
        $s = $book->getActiveSheet();
        $this->assertSame('Pembahasan soal', $s->getCell('R11')->getValue());
        $this->assertSame('Bab April', $s->getCell('A16')->getValue());
        $this->assertSame('X', $s->getCell('J16')->getValue());
        $this->assertSame('April', $s->getCell('J9')->getValue());
        $this->assertSame('UAS Diniyyah', $s->getCell('P11')->getValue());
        $this->assertSame('R', $s->getHighestColumn());
        $file = \Illuminate\Http\UploadedFile::fake()->create('test.xlsx');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file->getRealPath());
        $result = $excel->preview($plan, $file->getRealPath());
        $this->assertCount(10, $result['weeks']);
        $this->assertSame('Pertemuan April', $result['weeks'][7]['material']);
        $plan->goal = implode("\n", array_fill(0, 10, 'Tujuan per pekan'));
        $expanded = $excel->create($plan, 'Fiqih', 'Genap')->getActiveSheet();
        $this->assertGreaterThan($s->getRowDimension(7)->getRowHeight(), $expanded->getRowDimension(7)->getRowHeight());
        $this->assertSame($plan->goal, $expanded->getCell('B7')->getValue());
        $this->assertArrayNotHasKey(13, $result['weeks']);
        $plan->version = 6;
        $this->expectException(ValidationException::class);
        $excel->preview($plan, $file->getRealPath());
    }

    public function test_matrix_import_follows_marks_and_rejects_event_edits(): void
    {
        $term = new AcademicTerm;
        $term->starts_at = '2027-01-01';
        $plan = new DiniyyahPromes(['mustawa'=>1, 'calendar'=>DiniyyahPromes::calendar(1, $term),
            'teacher_id'=>1, 'version'=>2, 'subject_id'=>2, 'academic_term_id'=>3, 'jp'=>2]);
        $excel = new \App\Services\PromesWorkbook;
        $book = $excel->create($plan, 'Fiqih', 'Genap');
        $sheet = $book->getActiveSheet();
        $this->assertSame('T', $sheet->getHighestColumn());
        $this->assertSame('Juni', $sheet->getCell('S9')->getValue());
        $this->assertSame('UAS Diniyyah', $sheet->getCell('T11')->getValue());
        foreach (['A11:A18','A19:A26','A27:A33','A34:A41','H11:H41','Q11:Q41'] as $range) {
            $this->assertContains($range, $sheet->getMergeCells());
        }
        foreach (['A11'=>'Thaharah','B11'=>'Air','B12'=>'Wudu','D11'=>'X','D12'=>'x','J12'=>'X',
            'A34'=>'Salat','B41'=>'Praktik','R41'=>'X'] as $address=>$value) {
            $sheet->setCellValue($address,$value);
        }
        $file = \Illuminate\Http\UploadedFile::fake()->create('matrix.xlsx');
        $preview = function () use ($file,$book,$excel,$plan) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file->getRealPath());
            return $excel->preview($plan,$file->getRealPath());
        };
        $result = $preview();
        $this->assertSame('', $result['weeks'][0]['material']);
        $this->assertSame('Air • Wudu', $result['weeks'][1]['material']);
        $this->assertSame('Thaharah', $result['weeks'][7]['chapter']);
        $this->assertSame('Wudu', $result['weeks'][7]['material']);
        $this->assertSame('Praktik', $result['weeks'][15]['material']);
        $this->assertSame([1,7], $result['matrix'][1]['slots']);
        $plan->weeks = $result['weeks'] + ['_matrix'=>$result['matrix']];
        $again = $excel->create($plan,'Fiqih','Genap')->getActiveSheet();
        $this->assertSame('X', $again->getCell('J12')->getValue());
        $this->assertSame('X', $again->getCell('R41')->getValue());
        $sheet->setCellValue('H11','X');
        $this->expectException(ValidationException::class);
        $preview();
    }

    public function test_dynamic_chapters_grow_and_round_trip_without_changing_week_links(): void
    {
        $term = new AcademicTerm;
        $term->starts_at = '2027-01-01';
        foreach ([1,6] as $level) {
            $calendar = DiniyyahPromes::calendar($level,$term);
            $slots = array_keys(array_filter($calendar,fn ($w) => !$w['event']));
            $plan = new DiniyyahPromes(['mustawa'=>$level,'teacher_id'=>27,'calendar'=>$calendar,'version'=>3]);
            $this->assertCount(1, PromesMatrix::editorRows(PromesMatrix::rows($plan)));
            $rows = [];
            foreach ([12,1,3,1,8,70] as $group=>$length) {
                for ($i=0; $i<$length; $i++) {
                    $rows[] = ['start'=>$i===0, 'chapter'=>$i===0 ? "Bab $group" : '',
                        'material'=>"Materi $group-$i", 'slots'=>$i===0 ? $slots : [0]];
                }
            }
            $weeks = PromesMatrix::project($calendar,$rows,true);
            $plan->weeks = $weeks + ['_matrix'=>$rows];
            $this->assertCount(count($slots), $plan->slots());
            $this->assertSame(27,$plan->teacher_id);
            $excel = new \App\Services\PromesWorkbook;
            $book = $excel->create($plan,'Fiqih','Genap');
            $sheet = $book->getActiveSheet();
            $this->assertContains('A11:A22',$sheet->getMergeCells());
            $this->assertSame('Bab 1',$sheet->getCell('A23')->getValue());
            $this->assertTrue($sheet->getCell('C8')->isFormula());
            $this->assertFalse($sheet->getCell('H8')->isFormula());
            $file = \Illuminate\Http\UploadedFile::fake()->create('matrix.xlsx');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file->getRealPath());
            $preview = $excel->preview($plan,$file->getRealPath());
            $this->assertSame($rows,PromesMatrix::editorRows($preview['matrix'],true));
            $this->assertSame($weeks,$preview['weeks']);
            $incomplete = [['start'=>true,'chapter'=>'Bab','material'=>'Materi','slots'=>[0]]];
            $this->assertNotEmpty(PromesMatrix::project($calendar,$incomplete,false));
            try {
                PromesMatrix::project($calendar,$incomplete,true);
                $this->fail('Pengajuan dengan pekan kosong harus ditolak');
            } catch (ValidationException $e) {
                $message = $e->errors()['matrix'][0];
                foreach ($slots as $slot) {
                    if ($slot !== 0) $this->assertStringContainsString($calendar[$slot]['label'],$message);
                }
                $this->assertStringNotContainsString($calendar[5]['label'],$message);
            }
        }
    }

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
        $matrix = \App\Services\PromesMatrix::rows(DiniyyahPromes::sole());
        $slots = array_keys(array_filter(DiniyyahPromes::sole()->calendar, fn ($w) => !$w['event']));
        $matrix[0] = ['chapter'=>'Bab', 'material'=>'Akidah', 'slots'=>$slots];
        $matrix[1]['material'] = 'Contoh iman';
        $matrix[1]['slots'] = [0, 1];
        $data = ['action'=>'submit', 'version'=>1, 'goal'=>'Tujuan', 'jp'=>2, 'matrix'=>$matrix, 'matrix_end'=>1];
        $this->actingAs($users['female'])->post($edit, $data)->assertForbidden();
        $this->actingAs($users['male'])->get('/guru/promes')->assertOk()->assertSee('Januari');
        $this->actingAs($users['female'])->get($edit.'/template')->assertForbidden();
        $this->post($edit.'/preview')->assertForbidden();
        $download = $this->actingAs($users['male'])->get($edit.'/template')->assertOk();
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('Promes.xlsx', $download->streamedContent());
        $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx)->load($file->getRealPath());
        $sheet = $book->getActiveSheet();
        $this->assertSame('Akidah Akhlak', $sheet->getCell('B4')->getValue());
        $goals = "1. Mengenal\n2. Menjelaskan\n3. Mencontohkan\n4. Menerapkan";
        $this->assertTrue($sheet->getStyle('B7')->getAlignment()->getWrapText());
        $this->assertGreaterThanOrEqual(144, $sheet->getRowDimension(7)->getRowHeight());
        $this->assertFalse($sheet->getProtection()->getFormatRows());
        $sheet->setCellValue('B6', 2)->setCellValue('B7', $goals)->setCellValue('A11','Iman')->setCellValue('B11','Materi pratinjau');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book);
        $writer->save($file->getRealPath());
        $preview = $this->post($edit.'/preview', ['template'=>$file])->assertSessionHasNoErrors()->assertSessionHas('promesPreview');
        $this->get($preview->headers->get('Location'))->assertOk()->assertSee($goals)->assertSee('Materi pratinjau')->assertSee('Belum disimpan');
        $this->assertSame(1, DiniyyahPromes::sole()->version);
        $this->assertNull(DiniyyahPromes::sole()->goal);
        $sheet->setCellValue('B11','=1+1');
        $writer->save($file->getRealPath());
        $this->post($edit.'/preview', ['template'=>$file])->assertSessionHasErrors('template');
        $this->post($edit.'/preview', ['template'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('bad.xlsx','not excel')])->assertSessionHasErrors('template');
        $invalid = $data;
        $invalid['matrix'][0]['slots'] = [5];
        $this->post($edit, $invalid)->assertSessionHasErrors('matrix');
        $invalid['matrix'][0]['slots'] = [0];
        $this->post($edit, $invalid)->assertSessionHasErrors('matrix');
        $invalid = $data;
        $invalid['matrix'][1]['slots'] = [];
        $this->post($edit, $invalid)->assertSessionHasErrors('matrix');
        $matrix = PromesMatrix::editorRows($matrix);
        unset($data['matrix']);
        $data['matrix_json'] = json_encode($matrix);
        $bad = $data;
        $bad['matrix_json'] = json_encode(array_merge($matrix, [['start'=>true,'chapter'=>'Kosong','material'=>'','slots'=>[]]]));
        $this->post($edit,$bad)->assertSessionHasErrors('matrix');
        $this->assertSame('draft', DiniyyahPromes::sole()->status);
        $data['goal'] = "Tujuan setelah diedit\nBaris kedua\nBaris ketiga\nBaris keempat";
        $this->post($edit, $data)->assertSessionHasNoErrors();
        $this->assertSame($data['goal'], DiniyyahPromes::sole()->goal);
        $this->get('/guru/promes')->assertOk()->assertSee('class="mb-3 pm-goal">'.$data['goal'].'</p>', false);
        $saved = DiniyyahPromes::sole();
        $this->assertSame($teachers['male']->id, $saved->teacher_id);
        $this->assertCount(13, $saved->slots());
        $this->assertStringContainsString('Akidah • Contoh iman', $saved->slots()[$saved->id.'-0']);
        $this->assertSame($matrix, $saved->weeks['_matrix']);
        $this->get($edit.'/template')->assertForbidden();
        $this->post($edit.'/preview', ['template'=>$file])->assertForbidden();
        $a = $subjects['female']->teacherAssignments()->first();
        $b = $subjects['male']->teacherAssignments()->first();
        $this->assertSame([], DiniyyahPromes::options($a->id));
        $this->actingAs($kabag)->post($url, ['version' => 2, 'action' => 'return', 'note' => 'Perjelas'])->assertSessionHasNoErrors();
        $this->actingAs($users['male'])->get('/guru/promes')->assertSee('Perjelas');
        $this->post($edit, $data)->assertSessionHasErrors('version');
        $data['version'] = 3;
        $this->post($edit, $data)->assertSessionHasNoErrors();
        $payload = [
            'diniyyah_class_subject_id' => $b->diniyyah_class_subject_id, 'materi' => 'Akidah',
            'alokasi_waktu' => '2 JP', 'tujuan_pembelajaran' => 'Tujuan', 'meetings' => [['isi_kegiatan' => 'Diskusi']],
            'pengetahuan' => 'Tes', 'keterampilan' => 'Latihan', 'sikap' => 'Observasi',
        ];
        $pendingSlot = array_key_first(DiniyyahPromes::sole()->slots());
        $this->assertNotNull($pendingSlot);
        $this->post(route('guru.rpp.store'), $payload + ['promes_slot' => $pendingSlot])->assertSessionHasErrors('promes_slot');
        $this->assertDatabaseMissing('rpps', ['promes_slot' => $pendingSlot]);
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
        $plan = \App\Models\Rpp::create([
            'diniyyah_teacher_assignment_id' => $a->id, 'teacher_id' => $a->teacher_id,
            'diniyyah_class_subject_id' => $a->diniyyah_class_subject_id, 'materi' => 'Akidah',
            'input_method' => 'manual', 'promes_slot' => $slot,
        ]);
        $entry['rpp_id'] = $plan->id;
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
        $this->actingAs($users['male'], 'web')->get(route('guru.diniyyah-journals.index', $query))->assertOk()->assertSee('0x terlaksana')
            ->assertDontSee('RPP guru pengampu')->assertDontSee('Belum ada RPP');
        $post = $query + ['session_hour' => '1', 'material' => 'Akidah', 'diniyyah_teacher_assignment_id' => $b->id];
        $this->post(route('guru.diniyyah-journals.store'), $post)->assertSessionHasErrors('promes_slot');
        $post['promes'] = [$b->id => $slot];
        $this->post(route('guru.diniyyah-journals.store'), $post)->assertSessionHas('success');
        $withoutRpp = DiniyyahClassJournal::where('diniyyah_teacher_assignment_id', $b->id)->firstOrFail();
        $this->assertNull($withoutRpp->rpp_id);
        $withoutRpp->delete();

        \App\Support\JournalSettings::setRppRequired(true);
        $this->post(route('guru.diniyyah-journals.store'), $post)->assertSessionHasErrors('rpp_id');
        $this->post(route('guru.diniyyah-journals.store'), $post + ['rpp' => [$b->id => $plan->id]])->assertSessionHasErrors('rpp_id');
        config()->set('rpp_sync.enabled', true);
        $this->get(route('guru.rpp.create'))->assertOk()->assertSee('Pekan dan materi Promes');
        $this->post(route('guru.rpp.store'), $payload)->assertSessionHasErrors('promes_slot');
        $this->post(route('guru.rpp.store'), $payload + ['promes_slot' => $slot])->assertSessionHasNoErrors();
        $own = \App\Models\Rpp::journalChoices($b->id, $slot)->firstOrFail();
        $legacyRpp = $own->replicate();
        $legacyRpp->legacy_source_id = 'source-123';
        $legacyRpp->promes_slot = null;
        $legacyRpp->save();
        $this->get(route('guru.rpp.show', $legacyRpp))->assertOk()->assertSee('Hubungkan ke Promes');
        $this->get(route('guru.rpp.edit', $legacyRpp))->assertForbidden();
        $this->post(route('guru.rpp.link-promes', $legacyRpp), ['promes_slot' => $slot])->assertSessionHasNoErrors();
        $this->assertSame($slot, $legacyRpp->fresh()->promes_slot);
        $this->assertSame('source-123', $legacyRpp->fresh()->legacy_source_id);
        $this->get(route('guru.diniyyah-journals.index', $query))->assertOk()->assertSee('RPP guru pengampu');
        $post['rpp'] = [$b->id => $own->id];
        $wrong = array_keys(DiniyyahPromes::options($b))[1];
        $this->post(route('guru.diniyyah-journals.store'), array_replace($post, ['promes' => [$b->id => $wrong]]))->assertSessionHasErrors('rpp_id');
        $this->post(route('guru.diniyyah-journals.store'), $post)->assertSessionHas('success');
        $this->assertDatabaseHas('diniyyah_class_journals', ['rpp_id' => $own->id, 'promes_slot' => $slot]);
        $own->update(['legacy_source_id' => 'linked-1']);
        config(['rpp_sync.source' => 'https://rpp.test', 'rpp_sync.token' => 'test']);
        \Illuminate\Support\Facades\Http::fake(['rpp.test/*' => \Illuminate\Support\Facades\Http::response([
            'data' => ['id' => 'linked-1', 'updatedAt' => now()->toIso8601String(), 'deletedAt' => now()->toIso8601String()],
        ])]);
        $this->assertFalse(app(\App\Services\RppSyncService::class)->syncEntity('rpp', 'linked-1'));
        $this->assertFalse($own->fresh()->trashed());
        $this->assertStringContainsString('1x terlaksana', DiniyyahPromes::options($b->id)[$slot]);
        $repeat->delete();
        $j->delete();
        $this->assertStringContainsString('0x terlaksana', DiniyyahPromes::options($a->id)[$slot]);
    }
}
