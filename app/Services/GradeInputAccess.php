<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GradeInputAccess
{
    public const CLOSED_MESSAGE = 'Input dan edit nilai Diniyyah dan Tahfidz sedang ditutup oleh Admin. Nilai yang tersimpan tetap bisa dilihat.';

    public function isOpen(): bool
    {
        return (bool) DB::table('grade_input_access')->where('id', 1)->sole()->enabled;
    }

    /** Hold the shared lock until the surrounding grade write transaction commits. */
    public function lockIsOpen(): bool
    {
        return (bool) DB::table('grade_input_access')->where('id', 1)->sharedLock()->sole()->enabled;
    }

    public function ensureOpenForWrite(): void
    {
        if (! $this->lockIsOpen()) {
            throw ValidationException::withMessages(['grade_input' => self::CLOSED_MESSAGE]);
        }
    }

    public function change(bool $enabled, User $actor): bool
    {
        abort_unless($actor->hasRole('admin'), 403);

        return DB::transaction(function () use ($enabled, $actor): bool {
            $access = DB::table('grade_input_access')->where('id', 1);
            if ((bool) (clone $access)->lockForUpdate()->sole()->enabled === $enabled) {
                return false;
            }

            $access->update(['enabled' => $enabled]);
            DB::table('grade_input_access_changes')->insert([
                'enabled' => $enabled,
                'changed_by' => $actor->id,
                'actor_name' => $actor->name,
                'changed_at' => now(),
            ]);

            return true;
        }, 3);
    }
}
