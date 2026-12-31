<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class JournalSettings
{
    public static function requiresRpp(): bool
    {
        return DB::table('diniyyah_journal_settings')->where('id', 1)->value('rpp_required')
            ?? config('rpp.journal_required', false);
    }

    public static function setRppRequired(bool $required): void
    {
        DB::table('diniyyah_journal_settings')->upsert(
            [['id' => 1, 'rpp_required' => $required]], ['id'], ['rpp_required']
        );
    }
}
