<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassEnrollment;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\DiniyyahScoreComponent;
use App\Models\DiniyyahSubject;
use App\Models\DiniyyahTeacherAssignment;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\ScoreChangeLog;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DiniyyahAssessmentComponentBuilder;
use App\Services\DiniyyahTeacherScoreEditor;
use App\Services\GradeInputAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GuruDiniyyahScoreInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_teacher_can_open_score_input_page(): void
    {
        [$assessmentSet, $teacher] = $this->makeInputContext();

        $this->actingAs($teacher->user)
            ->get(route('guru.diniyyah-scores.edit', $assessmentSet))
            ->assertOk()
            ->assertSee('Fiqih')
            ->assertSee('Santri 1');
    }

    public function test_unassigned_teacher_cannot_open_score_input_page(): void
    {
        [$assessmentSet] = $this->makeInputContext();
        $otherTeacher = $this->makeTeacher('Guru Lain');

        $this->actingAs($otherTeacher->user)
            ->get(route('guru.diniyyah-scores.edit', $assessmentSet))
            ->assertForbidden();
    }

    public function test_assigned_teacher_can_store_scores(): void
    {
        [$assessmentSet, $teacher, $enrollment, $dailyComponent, $examComponent] = $this->makeInputContext();

        $this->actingAs($teacher->user)
            ->put(route('guru.diniyyah-scores.update', $assessmentSet), [
                'scores' => [
                    $enrollment->id => [
                        $dailyComponent->id => '80,25',
                        $examComponent->id => 90,
                    ],
                ],
            ])
            ->assertRedirect(route('guru.diniyyah-scores.edit', $assessmentSet));

        $this->assertDatabaseHas('diniyyah_scores', [
            'diniyyah_assessment_set_id' => $assessmentSet->id,
            'diniyyah_score_component_id' => $dailyComponent->id,
            'class_enrollment_id' => $enrollment->id,
            'score' => 80.25,
        ]);
        $this->assertDatabaseHas('diniyyah_assessment_results', [
            'diniyyah_assessment_set_id' => $assessmentSet->id,
            'class_enrollment_id' => $enrollment->id,
            'final_score' => 86.1,
            'is_complete' => true,
        ]);
    }

    public function test_legacy_submitted_scores_remain_editable_until_the_ledger_is_locked(): void
    {
        [$set, $teacher, $enrollment, $daily, $exam] = $this->makeInputContext();
        $set->update(['status' => 'submitted']);
        $index = route('guru.diniyyah-scores.index', ['classroom_term_id' => $enrollment->classroom_term_id]);
        $this->actingAs($teacher->user)->get($index)->assertOk()->assertSee('Perlu isi nilai');
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => [
            ['enrollment_id' => $enrollment->id, 'component_id' => $daily->id, 'score' => 0, 'original' => null],
            ['enrollment_id' => $enrollment->id, 'component_id' => $exam->id, 'score' => 90, 'original' => null],
        ]])->assertOk()->assertJsonPath('progress.complete_students', 1);
        $before = $set->fresh(['results', 'scores'])->toArray();
        $page = $this->get($index)->assertOk()->assertSee('100%')->assertSee('Lengkap')->assertSee('Tinjau Nilai');
        $listed = $page->viewData('assessmentSets')->firstWhere('id', $set->id);
        $this->assertSame(1, (int) $listed->complete_students_count);
        $this->assertFalse($listed->relationLoaded('results'));
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertOk()->assertDontSee('Kirim ke Wali Kelas');
        $this->assertSame($before, $set->fresh(['results', 'scores'])->toArray());
        $this->assertSame('submitted', $set->fresh()->status);
        $this->assertSame('0.00', $set->scores()->where('diniyyah_score_component_id', $daily->id)->sole()->score);
    }

    public function test_closed_input_blocks_diniyyah_writes_and_reopening_preserves_saved_grades(): void
    {
        [$set, $teacher, $enrollment, $daily, $exam] = $this->makeInputContext();
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $edit = route('guru.diniyyah-scores.edit', $set);
        $autosave = route('guru.diniyyah-scores.autosave', $set);

        $this->actingAs($teacher->user)->put(route('guru.diniyyah-scores.update', $set), [
            'scores' => [$enrollment->id => [$daily->id => 80, $exam->id => 90]],
        ])->assertSessionHasNoErrors();
        $before = $set->fresh(['components', 'scores', 'results'])->toArray();
        $changes = ['changes' => [[
            'enrollment_id' => $enrollment->id, 'component_id' => $daily->id, 'original' => 80, 'score' => 81,
        ]]];

        app(GradeInputAccess::class)->change(false, $admin);
        $this->get($edit)->assertOk()->assertSee('data-can-edit="0"', false)->assertSee('sedang ditutup oleh Admin');
        $this->putJson($autosave, $changes)->assertUnprocessable()->assertJsonValidationErrors('grade_input');
        $this->postJson(route('guru.diniyyah-scores.components.store', $set))->assertUnprocessable()->assertJsonValidationErrors('grade_input');
        $this->putJson(route('guru.diniyyah-scores.exam-name.update', $set))->assertUnprocessable()->assertJsonValidationErrors('grade_input');
        $this->assertSame($before, $set->fresh(['components', 'scores', 'results'])->toArray());

        app(GradeInputAccess::class)->change(true, $admin);
        $this->putJson($autosave, $changes)->assertOk();
        $this->assertSame('81.00', $set->scores()->where('diniyyah_score_component_id', $daily->id)->sole()->score);
    }

    public function test_complete_practice_scores_still_require_an_exam_name_for_completion(): void
    {
        [$set, $teacher, $enrollment, $daily, $exam] = $this->makeInputContext();
        $set->classSubject->subject->update(['code' => 'praktik_ibadah', 'name' => 'Praktik Ibadah']);
        $this->actingAs($teacher->user)->put(route('guru.diniyyah-scores.update', $set), [
            'scores' => [$enrollment->id => [$daily->id => 80, $exam->id => 90]],
        ])->assertRedirect();

        $this->get(route('guru.diniyyah-scores.index'))->assertOk()->assertSee('100%')
            ->assertSee('Nama ujian belum diisi')->assertSee('Isi Nama Ujian')->assertDontSee('Tinjau dan Kirim');
    }

    public function test_extra_columns_are_optional_numbered_and_keep_all_original_components_and_scores(): void
    {
        [$set, $teacher, $enrollment, $daily, $exam] = $this->makeInputContext();
        app(DiniyyahAssessmentComponentBuilder::class)->createDefaults($set);
        $legacyTask = $set->components()->where('code', 'nilai_tugas')->sole();
        $legacyTask->update(['name' => 'Nilai Tugas', 'is_required' => true]);
        $this->actingAs($teacher->user)->put(route('guru.diniyyah-scores.update', $set), ['scores' => [$enrollment->id => [$daily->id => 80, $exam->id => 90, $legacyTask->id => 75]]]);
        $oldComponents = $set->components()->orderBy('id')->get()->toArray();
        $oldScores = $set->scores()->orderBy('id')->get()->toArray();

        foreach (['ulangan_harian_3', 'ulangan_harian_4', 'nilai_tugas_2', 'nilai_tugas_3'] as $code) {
            $type = str_starts_with($code, 'ulangan') ? 'ulangan' : 'tugas';
            $this->postJson(route('guru.diniyyah-scores.components.store', $set), ['type' => $type, 'expected_code' => $code])
                ->assertOk()->assertJsonPath('component.name', ($type === 'ulangan' ? 'Ulangan Harian ' : 'Nilai Tugas ').substr($code, -1));
            $this->assertDatabaseHas('diniyyah_score_components', ['diniyyah_assessment_set_id' => $set->id, 'code' => $code, 'is_required' => false, 'component_group' => 'daily']);
        }
        $this->postJson(route('guru.diniyyah-scores.components.store', $set), ['type' => 'ulangan', 'expected_code' => 'ulangan_harian_3'])->assertOk();
        $this->assertSame(count($oldComponents) + 4, $set->components()->count());
        $this->assertSame($oldComponents, $set->components()->whereIn('id', collect($oldComponents)->pluck('id'))->orderBy('id')->get()->toArray());
        $this->assertSame($oldScores, $set->scores()->orderBy('id')->get()->toArray());
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertOk()
            ->assertSee('Nilai Tugas 1')->assertSee('Ulangan Harian 4')->assertSee('(bawaan)')->assertSee('(tambahan opsional)');
        $this->assertSame($oldComponents, $set->components()->whereIn('id', collect($oldComponents)->pluck('id'))->orderBy('id')->get()->toArray());
        $this->assertSame($oldScores, $set->scores()->orderBy('id')->get()->toArray());
    }

    public function test_autosave_changes_only_sent_cells_and_recalculates_using_optional_scores(): void
    {
        [$set, $teacher, $enrollment, $daily, $exam] = $this->makeInputContext();
        $this->actingAs($teacher->user)->put(route('guru.diniyyah-scores.update', $set), ['scores' => [$enrollment->id => [$daily->id => 80, $exam->id => 90]]]);
        $oldDaily = $set->scores()->where('diniyyah_score_component_id', $daily->id)->sole()->toArray();
        $id = $this->postJson(route('guru.diniyyah-scores.components.store', $set), ['type' => 'ulangan', 'expected_code' => 'ulangan_harian_3'])->assertOk()->json('component.id');
        // Empty extra columns never become zero scores or change the prior result.
        $taskId = $this->postJson(route('guru.diniyyah-scores.components.store', $set), ['type' => 'tugas', 'expected_code' => 'nilai_tugas_2'])->assertOk()->json('component.id');
        $removeDaily = route('guru.diniyyah-scores.components.destroy', [$set, $id]);
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertOk()
            ->assertSee('Hapus Ulangan Harian 3')->assertSee('Hapus Nilai Tugas 2');
        $this->assertSame('86.00', $set->results()->sole()->final_score);
        $changes = [['enrollment_id' => $enrollment->id, 'component_id' => $id, 'score' => 60, 'original' => null]];
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => $changes])->assertOk()
            ->assertJsonPath('rows.0.final_score', '82.00')->assertJsonPath('progress.complete_students', 1);
        $this->assertSame($oldDaily, $set->scores()->where('diniyyah_score_component_id', $daily->id)->sole()->toArray());
        $logCount = ScoreChangeLog::count();
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => $changes])->assertOk();
        $this->assertSame($logCount, ScoreChangeLog::count());
        $this->deleteJson($removeDaily)->assertUnprocessable()
            ->assertJsonPath('message', 'Kolom hanya bisa dihapus jika semua nilainya kosong.');
        $this->assertSame('82.00', $set->results()->sole()->final_score);

        $changes[0]['original'] = 60;
        $changes[0]['score'] = null;
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => $changes])->assertOk()->assertJsonPath('rows.0.final_score', '86.00');
        $this->deleteJson($removeDaily)->assertOk()
            ->assertJsonPath('next.ulangan', 'ulangan_harian_3')->assertJsonPath('progress.total_cells', 3);
        $this->deleteJson(route('guru.diniyyah-scores.components.destroy', [$set, $taskId]))->assertOk()
            ->assertJsonPath('next.tugas', 'nilai_tugas_2')->assertJsonPath('progress.total_cells', 2);
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertOk()
            ->assertDontSee('Hapus Ulangan Harian 3')->assertDontSee('Hapus Nilai Tugas 2');
        $this->assertDatabaseMissing('diniyyah_score_components', ['id' => $id]);
        $this->assertDatabaseMissing('diniyyah_score_components', ['id' => $taskId]);
        $this->assertSame('86.00', $set->results()->sole()->final_score);
        $this->assertSame($oldDaily, $set->scores()->where('diniyyah_score_component_id', $daily->id)->sole()->toArray());
    }

    public function test_optional_column_deletion_protects_default_columns_and_archived_zero_scores(): void
    {
        [$set, $teacher, $enrollment] = $this->makeInputContext();
        app(DiniyyahAssessmentComponentBuilder::class)->createDefaults($set);
        $this->actingAs($teacher->user);

        foreach (['ulangan_harian_1', 'ulangan_harian_2', 'nilai_tugas'] as $code) {
            $default = $set->components()->where('code', $code)->sole();
            $this->deleteJson(route('guru.diniyyah-scores.components.destroy', [$set, $default]))->assertUnprocessable();
            $this->assertModelExists($default);
        }

        $id = $this->postJson(route('guru.diniyyah-scores.components.store', $set), ['type' => 'tugas', 'expected_code' => 'nilai_tugas_2'])->assertOk()->json('component.id');
        $score = $set->scores()->create(['diniyyah_score_component_id' => $id, 'class_enrollment_id' => $enrollment->id, 'score' => 0]);
        $remove = route('guru.diniyyah-scores.components.destroy', [$set, $id]);
        $this->deleteJson($remove)->assertUnprocessable();
        $score->delete();
        $this->deleteJson($remove)->assertUnprocessable();
        $this->assertSoftDeleted($score);
        $this->assertDatabaseHas('diniyyah_scores', ['id' => $score->id, 'score' => 0]);
    }

    public function test_stale_autosave_rolls_back_the_whole_batch(): void
    {
        [$set, $teacher, $enrollment, $daily, $exam] = $this->makeInputContext();
        $this->actingAs($teacher->user)->put(route('guru.diniyyah-scores.update', $set), ['scores' => [$enrollment->id => [$daily->id => 80, $exam->id => 90]]]);
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => [
            ['enrollment_id' => $enrollment->id, 'component_id' => $exam->id, 'score' => 95, 'original' => 90],
            ['enrollment_id' => $enrollment->id, 'component_id' => $daily->id, 'score' => 50, 'original' => null],
        ]])->assertConflict();
        $this->assertSame('90.00', $set->scores()->where('diniyyah_score_component_id', $exam->id)->sole()->score);
        $this->assertSame('80.00', $set->scores()->where('diniyyah_score_component_id', $daily->id)->sole()->score);
    }

    public function test_final_below_kkm_shows_warning_but_preserves_input_and_disappears_at_the_threshold(): void
    {
        [$set, $teacher, $enrollment, $daily, $exam] = $this->makeInputContext();
        $this->actingAs($teacher->user);
        $url = route('guru.diniyyah-scores.autosave', $set);
        $this->putJson($url, ['changes' => [
            ['enrollment_id' => $enrollment->id, 'component_id' => $daily->id, 'score' => 50, 'original' => null],
            ['enrollment_id' => $enrollment->id, 'component_id' => $exam->id, 'score' => 75, 'original' => null],
        ]])->assertOk()->assertJsonPath('rows.0.final_score', '65.00')
            ->assertJsonPath('progress.kkm', 70)->assertJsonPath('progress.below_kkm_students', 1)
            ->assertJsonPath('progress.below_kkm_enrollment_ids', [$enrollment->id]);
        $this->assertSame('50.00', $set->scores()->where('diniyyah_score_component_id', $daily->id)->sole()->score);
        $this->assertSame('65.00', $set->results()->sole()->final_score);
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertOk()
            ->assertViewHas('kkmFeedback', fn ($feedback) => $feedback['below_kkm_students'] === 1)
            ->assertSee('Nilai akhir perlu mencapai KKM.');
        $this->putJson($url, ['changes' => [
            ['enrollment_id' => $enrollment->id, 'component_id' => $daily->id, 'score' => 62.5, 'original' => 50],
        ]])->assertOk()->assertJsonPath('rows.0.final_score', '70.00')->assertJsonPath('progress.below_kkm_students', 0);
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertOk()
            ->assertViewHas('kkmFeedback', fn ($feedback) => $feedback['below_kkm_students'] === 0);
    }

    public function test_kkm_feedback_uses_the_actual_kkm_and_never_guesses_unapproved_or_incomplete_results(): void
    {
        [$set, , $enrollment] = $this->makeInputContext();
        $set->update(['kkm' => 80]);
        $result = $set->results()->create(['class_enrollment_id' => $enrollment->id, 'is_complete' => true, 'final_score' => 75]);
        $editor = app(DiniyyahTeacherScoreEditor::class);
        $this->assertSame(1, $editor->kkmFeedback($set, collect([$result]))['below_kkm_students']);
        $result->update(['is_complete' => false]);
        $this->assertSame(0, $editor->kkmFeedback($set, collect([$result]))['below_kkm_students']);
        $result->update(['is_complete' => true, 'final_score' => null]);
        $this->assertSame(0, $editor->kkmFeedback($set, collect([$result]))['below_kkm_students']);
        $result->update(['final_score' => 65]);
        $set->classSubject->classroomTerm->classroom->update(['level_name' => 'Mustawa 1']);
        $set->classSubject->classroomTerm->academicTerm->update(['kkm_workflow_enabled' => true]);
        $feedback = $editor->kkmFeedback($set->fresh(), collect([$result]));
        $this->assertNull($feedback['kkm']);
        $this->assertSame(0, $feedback['below_kkm_students']);
    }

    public function test_autosave_rejects_invalid_scores_and_foreign_cells_and_automatic_attendance(): void
    {
        [$set, $teacher, $enrollment, $daily] = $this->makeInputContext();
        $this->actingAs($teacher->user);
        foreach ([-1, 101, 'abc', 80.123] as $value) {
            $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => [
                ['enrollment_id' => $enrollment->id, 'component_id' => $daily->id, 'score' => $value, 'original' => null],
            ]])->assertUnprocessable();
        }
        $attendance = $set->components()->create(['code' => 'keaktifan_presensi', 'name' => 'Presensi', 'component_group' => 'daily']);
        foreach ([[$enrollment->id, 999999], [999999, $daily->id], [$enrollment->id, $attendance->id]] as [$enrollmentId, $componentId]) {
            $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => [
                ['enrollment_id' => $enrollmentId, 'component_id' => $componentId, 'score' => 80, 'original' => null],
            ]])->assertUnprocessable();
        }
        $this->assertSame(0, $set->scores()->count());
        foreach ([0, 100, 80.25] as $value) {
            $original = $set->scores()->where('diniyyah_score_component_id', $daily->id)->first()?->score;
            $this->putJson(route('guru.diniyyah-scores.autosave', $set), ['changes' => [
                ['enrollment_id' => $enrollment->id, 'component_id' => $daily->id, 'score' => $value, 'original' => $original],
            ]])->assertOk();
        }
    }

    public function test_legacy_score_over_100_is_preserved_until_explicitly_corrected(): void
    {
        [$set, $teacher, $enrollment, $daily, $exam] = $this->makeInputContext();
        $legacyScore = $set->scores()->create([
            'diniyyah_score_component_id' => $daily->id,
            'class_enrollment_id' => $enrollment->id,
            'score' => 105,
        ])->fresh();
        $examChange = ['enrollment_id' => $enrollment->id, 'component_id' => $exam->id, 'score' => 100, 'original' => null];
        $legacyChange = ['enrollment_id' => $enrollment->id, 'component_id' => $daily->id, 'score' => 100.01, 'original' => 105];
        $url = route('guru.diniyyah-scores.autosave', $set);

        $this->actingAs($teacher->user)->get(route('guru.diniyyah-scores.edit', $set))
            ->assertOk()->assertSee('value="105.00"', false);
        $this->putJson($url, ['changes' => [$legacyChange, $examChange]])
            ->assertUnprocessable()->assertJsonValidationErrors('changes.0.score');
        $this->assertSame(1, $set->scores()->count());

        $this->putJson($url, ['changes' => [$examChange]])->assertOk()->assertJsonPath('saved.0.score', '100.00');
        $this->assertSame($legacyScore->toArray(), $legacyScore->fresh()->toArray());

        $legacyChange['score'] = 100;
        $this->putJson($url, ['changes' => [$legacyChange]])->assertOk()->assertJsonPath('saved.0.score', '100.00');
        $this->assertSame('100.00', $legacyScore->fresh()->score);
    }

    public function test_second_daily_test_rollout_completes_only_unblocked_results_and_preserves_saved_scores(): void
    {
        [$set, $teacher, $enrollment, $daily, $exam] = $this->makeInputContext();
        $secondTest = $set->components()->create([
            'code' => 'ulangan_harian_2', 'name' => 'Ulangan Harian 2', 'component_group' => 'daily', 'is_required' => true,
        ])->fresh();
        $this->assertFalse($secondTest->is_required);
        DB::table('diniyyah_score_components')->where('id', $secondTest->id)->update(['is_required' => true]);

        $otherEnrollments = [];
        foreach (['already_complete' => '002', 'missing_exam' => '003'] as $case => $nis) {
            $student = Student::create(['name' => 'Santri '.$nis, 'nis' => $nis, 'gender' => 'male', 'status' => 'active']);
            $otherEnrollments[$case] = ClassEnrollment::create([
                'academic_term_id' => $enrollment->academic_term_id, 'classroom_term_id' => $enrollment->classroom_term_id,
                'student_id' => $student->id, 'status' => 'active',
            ]);
        }
        $completeId = $otherEnrollments['already_complete']->id;
        $missingExamId = $otherEnrollments['missing_exam']->id;

        $gradesByEnrollment = [
            $enrollment->id => [$daily->id => 80, $exam->id => 90],
            $completeId => [$daily->id => 80, $secondTest->id => 75.25, $exam->id => 90],
            $missingExamId => [$daily->id => 80],
        ];
        foreach ($gradesByEnrollment as $enrollmentId => $grades) {
            foreach ($grades as $componentId => $score) {
                $set->scores()->create(['class_enrollment_id' => $enrollmentId, 'diniyyah_score_component_id' => $componentId, 'score' => $score]);
            }
        }
        $pending = $set->results()->create(['class_enrollment_id' => $enrollment->id, 'kkm' => 70])->fresh();
        $complete = $set->results()->create(['class_enrollment_id' => $completeId, 'final_score' => 85.05, 'is_complete' => true])->fresh();
        $missingExam = $set->results()->create(['class_enrollment_id' => $missingExamId])->fresh();
        $snapshot = DiniyyahLedgerSnapshot::create([
            'academic_term_id' => $enrollment->academic_term_id, 'classroom_term_id' => $enrollment->classroom_term_id,
            'title' => 'Leger Diniyyah terkunci', 'status' => 'draft', 'diniyyah_locked_at' => now(),
        ])->fresh();
        $migration = require database_path('migrations/2026_12_10_140000_make_second_daily_test_optional.php');
        $migration->up();
        $this->assertTrue($secondTest->fresh()->is_required);
        $this->assertSame($pending->toArray(), $pending->fresh()->toArray());
        $this->assertSame($snapshot->toArray(), $snapshot->fresh()->toArray());

        $snapshot->update(['diniyyah_locked_at' => null]);
        $scores = $set->scores()->orderBy('id')->get()->toArray();
        $migration->up();
        $migration->up();

        $this->assertFalse($secondTest->fresh()->is_required);
        $this->assertSame($scores, $set->scores()->orderBy('id')->get()->toArray());
        $this->assertSame($complete->toArray(), $complete->fresh()->toArray());
        $this->assertSame($missingExam->toArray(), $missingExam->fresh()->toArray());
        $pending->refresh();
        $this->assertSame('86.00', $pending->final_score);
        $this->assertTrue($pending->is_complete);
        $this->assertTrue($pending->is_passed);
        $this->actingAs($teacher->user)->get(route('guru.diniyyah-scores.edit', $set))
            ->assertOk()->assertViewHas('completeStudents', 2)
            ->assertSee('>(opsional)</span>', false)->assertSee('value="75.25"', false);
    }

    public function test_editing_endpoints_enforce_assignment_and_frozen_documents(): void
    {
        [$set, $teacher, $enrollment, $daily] = $this->makeInputContext();
        $changes = ['changes' => [['enrollment_id' => $enrollment->id, 'component_id' => $daily->id, 'score' => 80, 'original' => null]]];
        $component = ['type' => 'ulangan', 'expected_code' => 'ulangan_harian_3'];
        $optional = $set->components()->create(['code' => 'ulangan_harian_3', 'name' => 'Ulangan Harian 3', 'component_group' => 'daily', 'is_required' => false]);
        $remove = route('guru.diniyyah-scores.components.destroy', [$set, $optional]);
        $this->actingAs($this->makeTeacher('Guru lain')->user);
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), $changes)->assertForbidden();
        $this->postJson(route('guru.diniyyah-scores.components.store', $set), $component)->assertForbidden();
        $this->deleteJson($remove)->assertForbidden();
        $this->actingAs($teacher->user);
        $set->update(['status' => 'validated']);
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), $changes)->assertOk();
        $snapshot = DiniyyahLedgerSnapshot::where('classroom_term_id', $enrollment->classroom_term_id)->sole();
        $snapshot->update(['title' => 'Leger final', 'status' => 'locked']);
        $this->get(route('guru.diniyyah-scores.index'))->assertOk()
            ->assertSee('Leger terkunci')->assertSee('Lihat Nilai')->assertDontSee('Perlu isi nilai');
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), $changes)->assertForbidden();
        $this->postJson(route('guru.diniyyah-scores.components.store', $set), $component)->assertForbidden();
        $this->deleteJson($remove)->assertForbidden();
        $this->get(route('guru.diniyyah-scores.edit', $set))->assertOk()->assertSee('Nilai hanya dapat dibaca.')->assertDontSee('data-add-component=', false);
        $snapshot->update(['status' => 'draft']);
        ReportCard::withoutEvents(fn () => ReportCard::create(['academic_term_id' => $enrollment->academic_term_id, 'classroom_term_id' => $enrollment->classroom_term_id, 'class_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id, 'report_type' => 'diniyyah', 'status' => 'published']));
        $this->putJson(route('guru.diniyyah-scores.autosave', $set), $changes)->assertForbidden();
        $this->postJson(route('guru.diniyyah-scores.components.store', $set), $component)->assertForbidden();
        $this->deleteJson($remove)->assertForbidden();
    }

    public function test_direct_practice_setup_leaves_a_legacy_zero_grade_and_locked_ledger_unchanged(): void
    {
        [$set, $teacher, $enrollment, $daily] = $this->makeInputContext();
        $set->classSubject->subject->update(['code' => 'praktik_ibadah', 'name' => 'Praktik Ibadah']);
        $score = $set->scores()->create(['diniyyah_score_component_id' => $daily->id, 'class_enrollment_id' => $enrollment->id,
            'score' => 0, 'input_by' => $teacher->user_id, 'status' => 'draft'])->fresh();
        $set->classSubject->update(['assessment_method' => 'direct_final']);
        $edit = route('guru.diniyyah-scores.edit', $set);
        $before = $set->fresh()->toArray();
        $components = $set->components()->orderBy('id')->get()->toArray();
        $this->actingAs($teacher->user)->get($edit)->assertOk()->assertSee('tetap memakai metode lama');
        $this->assertSame($before, $set->fresh()->toArray());
        $this->assertSame($components, $set->components()->orderBy('id')->get()->toArray());
        $this->assertSame($score->toArray(), $score->fresh()->toArray());

        $emptySet = $set->replicate();
        $emptySet->title = 'Praktik arsip';
        $emptySet->save();
        $snapshot = DiniyyahLedgerSnapshot::create(['academic_term_id' => $enrollment->academic_term_id,
            'classroom_term_id' => $enrollment->classroom_term_id, 'title' => 'Leger final', 'status' => 'locked'])->fresh();
        $this->get(route('guru.diniyyah-scores.edit', $emptySet))->assertOk()->assertSee('Nilai hanya dapat dibaca.');
        $this->assertSame('weighted', $emptySet->fresh()->assessment_method);
        $this->assertSame(0, $emptySet->components()->count());
        $this->assertSame($snapshot->toArray(), $snapshot->fresh()->toArray());
    }

    private function makeTeacher(string $name): Teacher
    {
        Role::firstOrCreate(['name' => 'guru', 'guard_name' => 'web']);

        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('guru');

        return Teacher::create(['user_id' => $user->id, 'name' => $name]);
    }

    /** @return array{DiniyyahAssessmentSet, Teacher, ClassEnrollment, DiniyyahScoreComponent, DiniyyahScoreComponent} */
    private function makeInputContext(): array
    {
        $teacher = $this->makeTeacher('Guru Fiqih');
        $school = School::create(['name' => 'Griya Quran']);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2025/2026']);
        $term = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => 'Semester Genap', 'semester' => 'genap']);
        $classroom = Classroom::create(['name' => 'Mustawa 1 Ikhwan']);
        $classroomTerm = ClassroomTerm::create([
            'academic_term_id' => $term->id,
            'classroom_id' => $classroom->id,
            'name' => 'Mustawa 1 Ikhwan',
        ]);
        $student = Student::create(['name' => 'Santri 1', 'gender' => 'male', 'nis' => '001']);
        $enrollment = ClassEnrollment::create([
            'academic_term_id' => $term->id,
            'classroom_term_id' => $classroomTerm->id,
            'student_id' => $student->id,
        ]);
        $subject = DiniyyahSubject::create([
            'code' => 'fiqih',
            'name' => 'Fiqih',
            'default_assessment_method' => 'weighted',
        ]);
        $classSubject = DiniyyahClassSubject::create([
            'classroom_term_id' => $classroomTerm->id,
            'subject_id' => $subject->id,
            'assessment_method' => 'weighted',
            'kkm' => 70,
            'daily_weight' => 40,
            'exam_weight' => 60,
        ]);
        DiniyyahTeacherAssignment::create([
            'diniyyah_class_subject_id' => $classSubject->id,
            'teacher_id' => $teacher->id,
            'assignment_role' => 'primary',
        ]);
        $assessmentSet = DiniyyahAssessmentSet::create([
            'diniyyah_class_subject_id' => $classSubject->id,
            'title' => 'Fiqih',
            'assessment_method' => 'weighted',
            'kkm' => 70,
            'daily_weight' => 40,
            'exam_weight' => 60,
            'status' => 'active',
        ]);
        $dailyComponent = DiniyyahScoreComponent::create([
            'diniyyah_assessment_set_id' => $assessmentSet->id,
            'code' => 'harian',
            'name' => 'Harian',
            'component_group' => 'daily',
            'is_required' => true,
        ]);
        $examComponent = DiniyyahScoreComponent::create([
            'diniyyah_assessment_set_id' => $assessmentSet->id,
            'code' => 'ujian',
            'name' => 'Ujian',
            'component_group' => 'exam',
            'is_required' => true,
        ]);

        return [$assessmentSet, $teacher, $enrollment, $dailyComponent, $examComponent];
    }
}
