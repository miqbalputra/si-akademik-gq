<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahSubject;
use App\Models\DiniyyahTeacherAssignment;
use App\Models\Rpp;
use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use App\Services\RppSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RppSourceSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_webhook_preserves_meeting_id_with_millisecond_timestamp(): void
    {
        $payload = $this->payload($this->context(), null);
        $payload['updatedAt'] = '2026-12-29T10:00:00.731Z';
        config()->set(['rpp_sync.enabled' => true, 'rpp_sync.source' => 'https://rpp.test', 'rpp_sync.token' => 'test']);
        Http::fake(['rpp.test/api/integrations/v1/rpp/source-rpp-1' => Http::response(['data' => $payload])]);

        $service = app(RppSyncService::class);
        $this->assertTrue($service->syncEntity('rpp', 'source-rpp-1'));
        $rpp = Rpp::where('legacy_source_id', 'source-rpp-1')->firstOrFail();
        $id = $rpp->meetings()->sole()->id;
        $this->assertTrue($service->syncEntity('rpp', 'source-rpp-1'));
        $this->assertSame($id, $rpp->meetings()->sole()->id);
    }

    public function test_source_rpp_is_created_then_archived_when_source_soft_deletes_it(): void
    {
        $context = $this->context();
        config()->set('rpp_sync.enabled', true);
        config()->set('rpp_sync.source', 'https://rpp.test');
        config()->set('rpp_sync.token', 'source-token');
        $active = $this->payload($context, null);
        $deleted = $this->payload($context, now()->addSecond()->toIso8601String());
        Http::fake(['rpp.test/api/integrations/v1/rpp/source-rpp-1' => Http::sequence()->push(['data' => $active])->push(['data' => $deleted])]);

        app(RppSyncService::class)->syncEntity('rpp', 'source-rpp-1');
        $rpp = Rpp::where('legacy_source_id', 'source-rpp-1')->firstOrFail();
        $this->assertSame('Fiqih Sinkron', $rpp->materi);
        $this->assertDatabaseCount('rpp_meetings', 1);

        app(RppSyncService::class)->syncEntity('rpp', 'source-rpp-1');
        $this->assertSoftDeleted('rpps', ['id' => $rpp->id]);
    }

    public function test_skipped_pdf_is_not_recreated_by_sync(): void
    {
        $data = $this->payload($this->context(), null);
        $data['metodeInput'] = 'UPLOAD';
        config()->set(['rpp_sync.enabled' => true, 'rpp_sync.source' => 'https://rpp.test', 'rpp_sync.token' => 'source-token']);
        Http::fake(['rpp.test/*' => Http::response(['data' => $data])]);
        \App\Models\RppImportRecord::create(['source' => 'rpp-next', 'source_type' => 'rpp',
            'source_id' => $data['id'], 'status' => 'skipped_pdf']);

        app(RppSyncService::class)->syncEntity('rpp', $data['id']);

        $this->assertDatabaseCount('rpps', 0);
        $this->assertDatabaseHas('rpp_import_records', ['source_id' => $data['id'], 'status' => 'skipped_pdf']);
    }

    public function test_redirect_or_invalid_page_never_advances_sync_state(): void
    {
        config()->set(['rpp_sync.enabled' => true, 'rpp_sync.source' => 'https://rpp.test', 'rpp_sync.token' => 'fixture']);
        Http::preventStrayRequests();
        Http::fake(['rpp.test/api/integrations/v1/changes*' => Http::sequence()
            ->push('', 307, ['Location' => 'https://rpp.test/login'])
            ->push('<html>Login</html>')
            ->push(['changes' => [], 'hasMore' => true, 'nextCursor' => null])
            ->push(['changes' => [], 'hasMore' => false, 'nextCursor' => null])]);
        $service = app(RppSyncService::class);
        for ($i = 0; $i < 3; $i++) {
            try {
                $service->reconcile();
                $this->fail('Respons salah dianggap berhasil.');
            } catch (\RuntimeException $e) {
                $state = \App\Models\RppSyncState::sole();
                $this->assertNull($state->cursor);
                $this->assertNull($state->last_synced_at);
                $this->assertSame($e->getMessage(), $state->last_error);
            }
        }
        $this->assertSame(['processed' => 0, 'conflicts' => 0], $service->reconcile());
        $this->assertNotNull(\App\Models\RppSyncState::sole()->last_synced_at);
        Http::assertSentCount(4);
    }

    public function test_replaying_imported_rpp_preserves_meeting_ids_and_archived_metadata(): void
    {
        $context = $this->context();
        config()->set(['rpp_sync.enabled' => true, 'rpp_sync.source' => 'https://rpp.test', 'rpp_sync.token' => 'test']);
        $data = $this->payload($context, null);
        $data['updatedAt'] = '2026-09-01T12:01:02.123Z';
        Http::fake(['rpp.test/*' => Http::response(['data' => $data])]);
        $sync = app(RppSyncService::class);
        $this->assertTrue($sync->syncEntity('rpp', $data['id']));
        $rpp = Rpp::sole();
        $rpp->update(['source_payload_hash' => null, 'legacy_metadata' => ['original' => $data + [
            'guruId' => $data['guru']['id'], 'kelasId' => $data['kelas']['id'], 'mapelId' => $data['mapel']['id'],
        ]]]);
        $before = $rpp->fresh()->getAttributes();
        $meeting = $rpp->meetings()->sole()->id;
        $this->assertTrue($sync->syncEntity('rpp', $data['id']));
        $this->assertSame($before, $rpp->fresh()->getAttributes());
        $this->assertSame($meeting, $rpp->meetings()->sole()->id);
    }

    public function test_conflict_never_marks_a_failed_event_as_processed(): void
    {
        $data = $this->payload($this->context(), null);
        $data['guru'] = ['id' => 'unknown', 'namaTampil' => 'Unknown', 'user' => ['username' => 'unknown', 'email' => null]];
        config()->set(['rpp_sync.enabled' => true, 'rpp_sync.source' => 'https://rpp.test', 'rpp_sync.token' => 'test']);
        Http::fake(['rpp.test/*' => Http::response(['data' => $data])]);
        $event = \App\Models\RppSyncEvent::create(['event_id' => (string) \Illuminate\Support\Str::uuid(),
            'event_type' => 'rpp.upsert', 'entity_id' => $data['id'], 'occurred_at' => now(),
            'payload_hash' => str_repeat('a', 64), 'status' => 'failed']);
        try {
            (new \App\Jobs\SyncRppSourceEntity('rpp', $data['id'], $event->id))->handle(app(RppSyncService::class));
            $this->fail('Konflik tidak boleh dianggap selesai.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('failed', $event->refresh()->status);
            $this->assertSame($exception->getMessage(), $event->error);
        }
        $this->assertDatabaseCount('rpps', 0);
    }

    private function payload(array $context, ?string $deletedAt): array
    {
        return [
            'id' => 'source-rpp-1', 'noRpp' => 'SRC-01', 'materi' => 'Fiqih Sinkron', 'alokasiWaktu' => '2 JP', 'tujuanPembelajaran' => 'Tujuan sinkron.',
            'status' => 'DRAFT', 'tanggalPengesahan' => '2026-09-04T00:00:00.000Z', 'dibuatDenganAI' => false, 'metodeInput' => 'MANUAL',
            'createdAt' => '2026-09-04T00:00:00.000Z', 'updatedAt' => now()->toIso8601String(), 'deletedAt' => $deletedAt,
            'guru' => ['id' => 'source-teacher-1', 'namaTampil' => $context['teacher']->name, 'user' => ['username' => $context['user']->username, 'email' => $context['user']->email]],
            'mapel' => ['id' => 'source-subject-1', 'namaMapel' => $context['subject']->name],
            'kelas' => ['id' => 'source-class-1', 'namaKelas' => $context['termClass']->name, 'semester' => 'ganjil', 'tahunAjaran' => '2026/2027'],
            'pertemuan' => [['urutan' => 1, 'isiKegiatan' => 'Kegiatan sinkron.', 'tanggal' => '2026-09-04T00:00:00.000Z']],
            'penilaian' => ['pengetahuan' => 'Tes', 'keterampilan' => 'Praktik', 'sikap' => 'Observasi'], 'file' => null,
        ];
    }

    private function context(): array
    {
        Role::firstOrCreate(['name' => 'guru', 'guard_name' => 'web']);
        $user = User::factory()->create(['username' => 'guru-sync']);
        $user->assignRole('guru');
        $teacher = Teacher::create(['user_id' => $user->id, 'name' => 'Guru Sinkron']);
        $school = School::firstOrCreate(['name' => 'Sekolah Uji']);
        $year = AcademicYear::firstOrCreate(['school_id' => $school->id, 'name' => '2026/2027']);
        $term = AcademicTerm::firstOrCreate(['academic_year_id' => $year->id, 'name' => 'Ganjil'], ['semester' => 'ganjil']);
        $classroom = Classroom::create(['name' => 'Kelas Sinkron']);
        $termClass = ClassroomTerm::create(['academic_term_id' => $term->id, 'classroom_id' => $classroom->id, 'name' => 'Kelas Sinkron']);
        $subject = DiniyyahSubject::create(['code' => 'fiqih-sync', 'name' => 'Fiqih Sinkron', 'default_assessment_method' => 'weighted']);
        $classSubject = DiniyyahClassSubject::create(['classroom_term_id' => $termClass->id, 'subject_id' => $subject->id, 'assessment_method' => 'weighted', 'kkm' => 70, 'daily_weight' => 40, 'exam_weight' => 60, 'is_active' => true]);
        DiniyyahTeacherAssignment::create(['diniyyah_class_subject_id' => $classSubject->id, 'teacher_id' => $teacher->id, 'assignment_role' => 'primary']);
        return compact('user', 'teacher', 'termClass', 'subject');
    }
}
