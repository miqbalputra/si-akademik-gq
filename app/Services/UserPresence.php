<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserPresence
{
    public const HEARTBEAT_SECONDS = 25;

    public const ONLINE_SECONDS = 90;

    public const REFRESH_SECONDS = 10;

    private const ENABLED_CACHE_KEY = 'live-user.enabled';

    private const ROLE_LABELS = [
        'admin' => 'Admin',
        'guru' => 'Guru',
        'kabag_diniyyah' => 'Kabag Diniyyah',
        'kabag_tahfidz' => 'Kabag Tahfidz',
        'kepala_sekolah' => 'Kepala Sekolah',
        'wali_santri' => 'Wali Santri',
    ];

    public function isEnabled(): bool
    {
        return Cache::remember(self::ENABLED_CACHE_KEY, 15, fn (): bool => (bool) $this->setting()->value('enabled'));
    }

    public function setEnabled(bool $enabled, User $actor): void
    {
        abort_unless($actor->hasRole('admin'), 403);

        DB::transaction(function () use ($enabled): void {
            $setting = $this->setting();
            if ((bool) (clone $setting)->lockForUpdate()->value('enabled') === $enabled) {
                return;
            }

            $setting->update(['enabled' => $enabled]);
            if (! $enabled) {
                DB::table('user_presence')->delete();
            }
        }, 3);

        Cache::forget(self::ENABLED_CACHE_KEY);
    }

    public function markSeen(User $user, string $sessionId): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        return DB::transaction(function () use ($user, $sessionId): bool {
            if (! $this->setting()->sharedLock()->value('enabled')) {
                return false;
            }

            DB::table('user_presence')->upsert([
                $this->sessionKey($user, $sessionId) + ['last_seen_at' => now()],
            ], ['user_id', 'session_hash'], ['last_seen_at']);

            return true;
        }, 3);
    }

    public function forget(User $user, string $sessionId): void
    {
        if ($this->isEnabled()) {
            DB::table('user_presence')->where($this->sessionKey($user, $sessionId))->delete();
        }
    }

    public function snapshot(User $viewer): array
    {
        $now = now();
        if (! $this->setting()->value('enabled')) {
            return [
                'enabled' => false,
                'users' => [],
                'other_count' => 0,
                'teacher_count' => 0,
                'checked_at' => null,
            ];
        }

        $latestByUser = DB::table('user_presence')
            ->select('user_id', DB::raw('MAX(last_seen_at) as last_seen_at'))
            ->where('last_seen_at', '>', $now->copy()->subSeconds(self::ONLINE_SECONDS))
            ->groupBy('user_id');

        $users = User::query()
            ->joinSub($latestByUser, 'presence', fn ($join) => $join->on('users.id', '=', 'presence.user_id'))
            ->select('users.id', 'users.name', 'users.username', 'presence.last_seen_at')
            ->with('roles')
            ->orderByDesc('presence.last_seen_at')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'roles' => $user->roles->pluck('name')->map(fn (string $role): string => self::ROLE_LABELS[$role] ?? Str::headline($role))->values()->all(),
                'is_teacher' => $user->hasRole('guru'),
                'is_viewer' => $user->id === $viewer->id,
                'last_seen' => Carbon::parse($user->last_seen_at)->format('H:i:s'),
            ]);

        return [
            'enabled' => true,
            'users' => $users->all(),
            'other_count' => $users->where('is_viewer', false)->count(),
            'teacher_count' => $users->where('is_viewer', false)->where('is_teacher', true)->count(),
            'checked_at' => $now->format('H:i:s'),
        ];
    }

    public function prune(): void
    {
        if ($this->isEnabled()) {
            DB::table('user_presence')->where('last_seen_at', '<=', now()->subSeconds(self::ONLINE_SECONDS))->delete();
        }
    }

    private function setting(): Builder
    {
        return DB::table('user_presence_settings')->where('id', 1);
    }

    private function sessionKey(User $user, string $sessionId): array
    {
        return [
            'user_id' => $user->id,
            'session_hash' => hash_hmac('sha256', $sessionId, config('app.key')),
        ];
    }
}
