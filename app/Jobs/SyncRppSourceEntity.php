<?php

namespace App\Jobs;

use App\Models\RppImportRecord;
use App\Models\RppSyncEvent;
use App\Services\RppSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncRppSourceEntity implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly string $entity, public readonly string $entityId, public readonly int $eventId) {}

    public function handle(RppSyncService $sync): void
    {
        $event = RppSyncEvent::findOrFail($this->eventId);
        if ($event->entity_id !== $this->entityId || ! str_starts_with($event->event_type, $this->entity.'.')) {
            throw new \RuntimeException('Pekerjaan tidak sesuai dengan peristiwa RPP.');
        }
        if (in_array($event->status, ['processed', 'skipped_pdf'], true)) {
            return;
        }
        try {
            if (! config('rpp_sync.enabled') || ! $sync->syncEntity($this->entity, $this->entityId)) {
                throw new \RuntimeException('Sinkronisasi nonaktif atau pemetaan RPP masih berkonflik.');
            }
            $excluded = $this->entity === 'rpp' && RppImportRecord::where([
                'source' => 'rpp-next', 'source_type' => 'rpp', 'source_id' => $this->entityId, 'status' => 'skipped_pdf',
            ])->exists();
            RppSyncEvent::whereKey($this->eventId)->update(['status' => $excluded ? 'skipped_pdf' : 'processed', 'processed_at' => now(), 'error' => null]);
        } catch (\Throwable $exception) {
            RppSyncEvent::whereKey($this->eventId)->update(['status' => 'failed', 'error' => (string) str($exception->getMessage())->limit(4000), 'processed_at' => now()]);
            throw $exception;
        }
    }
}
