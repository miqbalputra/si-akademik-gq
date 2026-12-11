<?php

namespace App\Services;

use App\Models\GuruJournalReminderSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class GuruJournalReminderSettingService
{
    public function isEnabled(): bool
    {
        try {
            return (bool) (GuruJournalReminderSetting::query()->find(1)?->enabled ?? false);
        } catch (QueryException) {
            // Keep the reminder off if its setting table is not available yet.
            return false;
        }
    }

    public function setEnabled(bool $enabled, User $actor): void
    {
        abort_unless($actor->hasRole('admin'), 403);

        DB::transaction(function () use ($enabled, $actor): void {
            $setting = GuruJournalReminderSetting::query()->firstOrNew(['id' => 1]);
            $before = (bool) $setting->enabled;
            $setting->enabled = $enabled;
            $setting->save();

            activity('settings')
                ->performedOn($setting)
                ->causedBy($actor)
                ->withProperties(['before' => $before, 'after' => $enabled])
                ->log('Admin mengubah status pengingat jurnal guru');
        });
    }
}
