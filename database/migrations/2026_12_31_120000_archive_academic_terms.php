<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Each child follows its owner to the semester, including writes outside Eloquent.
    private function owners(): array
    {
        $owners = ['academic_terms' => null];
        foreach ([
            'academic_terms:academic_term_id' => 'classroom_terms class_enrollments diniyyah_ledger_snapshots report_cards school_events school_holidays student_attendances tahfidz_halaqahs tahfidz_weeks tahfidz_monthly_recaps tahfidz_semester_recaps tahfidz_uas_categories tahfidz_uas_days tahfidz_uas_scores tahfidz_uas_results tahfidz_report_entries tahfidz_report_claims tasmi_examiner_assignments tasmi_records diniyyah_kkm_scopes diniyyah_promes report_card_subject_orders',
            'classroom_terms:classroom_term_id' => 'homeroom_assignments diniyyah_class_subjects homeroom_monthly_jp_confirmations',
            'report_cards:report_card_id' => 'report_card_attendances report_card_lines report_card_signatures report_card_snapshots report_card_revision_logs',
            'school_events:school_event_id' => 'school_event_targets school_event_responses',
            'student_attendances:student_attendance_id' => 'student_attendance_change_logs',
            'class_enrollments:class_enrollment_id' => 'tasmi_submissions',
            'tahfidz_halaqahs:tahfidz_halaqah_id' => 'tahfidz_halaqah_members tahfidz_validations',
            'tahfidz_weeks:tahfidz_week_id' => 'tahfidz_weekly_scores',
            'diniyyah_ledger_snapshots:ledger_id' => 'diniyyah_ledger_revisions diniyyah_ledger_versions',
            'diniyyah_ledger_snapshots:diniyyah_ledger_snapshot_id' => 'diniyyah_ledger_rows',
            'diniyyah_ledger_rows:diniyyah_ledger_row_id' => 'diniyyah_ledger_cells',
            'diniyyah_kkm_scopes:diniyyah_kkm_scope_id' => 'diniyyah_kkm_revisions',
            'diniyyah_class_subjects:diniyyah_class_subject_id' => 'diniyyah_teacher_assignments diniyyah_assessment_sets diniyyah_student_attendances rpps rpp_promes',
            'rpps:rpp_id' => 'rpp_meetings rpp_assessments rpp_files',
            'diniyyah_assessment_sets:diniyyah_assessment_set_id' => 'diniyyah_scores diniyyah_score_components diniyyah_score_validations diniyyah_assessment_results',
            'diniyyah_teacher_assignments:diniyyah_teacher_assignment_id' => 'diniyyah_teaching_schedules diniyyah_class_journals',
            'diniyyah_class_journals:diniyyah_class_journal_id' => 'diniyyah_class_journal_absences diniyyah_class_journal_validation_logs',
        ] as $path => $tables) {
            foreach (explode(' ', $tables) as $table) {
                $owners[$table] = explode(':', $path);
            }
        }

        return $owners;
    }

    public function up(): void
    {
        Schema::table('academic_terms', fn (Blueprint $t) => $t->timestamp('archived_at')->nullable());
        $driver = DB::getDriverName();
        $owners = $this->owners();
        foreach ($owners as $table => $parent) {
            $row = 'ROWREF';
            $from = '';
            for ($link = $parent; $link; $link = $owners[$owner]) {
                [$owner, $key] = $link;
                $from .= $from ? " JOIN $owner ON $owner.id = $row.$key" : " FROM $owner";
                $row = $owner;
            }
            $condition = $parent
                ? "EXISTS (SELECT 1 $from WHERE {$parent[0]}.id = ROWREF.{$parent[1]} AND academic_terms.archived_at IS NOT NULL)"
                : 'ROWREF.archived_at IS NOT NULL';
            // Serialize PostgreSQL writes with the rollover's FOR UPDATE lock.
            if ($parent && $driver === 'pgsql') {
                $condition = "(SELECT academic_terms.archived_at $from WHERE {$parent[0]}.id = ROWREF.{$parent[1]} FOR SHARE OF academic_terms) IS NOT NULL";
            }
            $old = str_replace('ROWREF', 'OLD', $condition);
            $new = str_replace('ROWREF', 'NEW', $condition);
            $message = 'Semester sudah diarsipkan. Data hanya dapat dibaca.';
            $checks = $parent ? ['insert' => $new, 'update' => "$old OR $new", 'delete' => $old]
                : ['update' => "$old OR (NEW.archived_at IS NOT NULL AND NEW.is_active)", 'delete' => $old];
            $name = "archive_$table";
            if ($driver === 'pgsql') {
                $body = '';
                foreach ($checks as $op => $test) {
                    $event = strtoupper($op);
                    $body .= "IF TG_OP = '$event' THEN IF $test THEN RAISE EXCEPTION '$message'; END IF; END IF; ";
                }
                DB::unprepared("CREATE FUNCTION $name() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN $body IF TG_OP = 'DELETE' THEN RETURN OLD; END IF; RETURN NEW; END; $$");
                DB::unprepared("CREATE TRIGGER $name BEFORE INSERT OR UPDATE OR DELETE ON $table FOR EACH ROW EXECUTE FUNCTION $name()");
            } else {
                foreach ($checks as $op => $test) {
                    $body = $driver === 'sqlite' ? "WHEN $test BEGIN SELECT RAISE(ABORT, '$message'); END"
                        : "BEGIN IF $test THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '$message'; END IF; END";
                    DB::unprepared("CREATE TRIGGER {$name}_$op BEFORE $op ON $table FOR EACH ROW $body");
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->owners() as $table => $_) {
            $name = "archive_$table";
            if (DB::getDriverName() === 'pgsql') {
                DB::unprepared("DROP TRIGGER IF EXISTS $name ON $table");
                DB::unprepared("DROP FUNCTION IF EXISTS $name()");
            } else {
                foreach (['insert', 'update', 'delete'] as $op) {
                    DB::unprepared("DROP TRIGGER IF EXISTS {$name}_$op");
                }
            }
        }
        Schema::table('academic_terms', fn (Blueprint $t) => $t->dropColumn('archived_at'));
    }
};
