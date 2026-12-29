<?php

namespace App\Console\Commands;

use App\Jobs\SyncRppSourceEntity;
use App\Models\RppImportRecord;
use App\Models\RppSyncEvent;
use App\Services\RppSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReplayRppEvents extends Command
{
    protected $signature = 'rpp:replay-reviewed {--database=} {--apply}';

    protected $description = 'Periksa pekerjaan gagal batch impor terverifikasi. Jalankan hanya dengan --apply.';

    public function handle(RppSyncService $sync): int
    {
        if (! config('rpp_sync.enabled') || DB::connection()->getDriverName() !== 'pgsql'
            || DB::selectOne('select current_database() as db')->db !== $this->option('database')) {
            throw new RuntimeException('Pastikan sinkronisasi aktif dan nama database PostgreSQL sesuai.');
        }
        $events = RppSyncEvent::whereIn('event_type', ['rpp.upsert', 'rpp.deleted'])->orderBy('id')->get();
        $jobs = [];
        foreach ($events as $event) {
            $job = new SyncRppSourceEntity('rpp', $event->entity_id, $event->id);
            $jobs[serialize($job)] = $job;
        }
        $batch = [];
        // Compare with locally constructed jobs. Never unserialize a stored queue payload.
        foreach (DB::table('failed_jobs')->select('payload')->orderBy('id')->cursor() as $failure) {
            $payload = json_decode($failure->payload, true, flags: JSON_THROW_ON_ERROR);
            if (($payload['displayName'] ?? null) !== SyncRppSourceEntity::class) {
                continue;
            }
            $job = $jobs[$payload['data']['command'] ?? ''] ?? null;
            if (! $job || isset($batch[$job->eventId])) {
                throw new RuntimeException('Riwayat pekerjaan tidak sesuai atau duplikat.');
            }
            $batch[$job->eventId] = $job;
        }
        $ids = collect($batch)->pluck('entityId')->unique();
        $records = RppImportRecord::where(['source' => 'rpp-next', 'source_type' => 'rpp'])->whereIn('source_id', $ids)->get();
        $fingerprint = hash('sha256', $events->whereIn('id', array_keys($batch))->pluck('event_id')->sort(SORT_STRING)->implode(','));
        if ($fingerprint !== '49ee72fed5490ffb51ef2db764c8f61b80724823ff1fbdae3415953c2663cfb7'
            || count($batch) !== 48 || $ids->count() !== 38 || $records->where('status', 'imported')->count() !== 36
            || $records->where('status', 'skipped_pdf')->count() !== 2) {
            throw new RuntimeException('Batch berbeda dari verifikasi 48 pekerjaan. Hentikan dan tinjau ulang.');
        }
        $pending = 0;
        foreach ($batch as $job) {
            if ($events->find($job->eventId)->status === 'failed') {
                $pending++;
                if ($this->option('apply')) {
                    DB::transaction(function () use ($job, $sync) {
                        if (RppSyncEvent::lockForUpdate()->findOrFail($job->eventId)->status === 'failed') {
                            $job->handle($sync);
                        }
                    });
                }
            }
        }
        $this->line(json_encode(['matched' => count($batch), 'distinct' => $ids->count(), 'pending_before' => $pending,
            'apply' => (bool) $this->option('apply'), 'after' => RppSyncEvent::whereIn('id', array_keys($batch))->get()->countBy('status')], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
