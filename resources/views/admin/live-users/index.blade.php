<x-layouts.portal title="Live User" portalLabel="Portal Manajemen" breadcrumb="Khusus Admin / Live User">
    <div class="space-y-5" x-data="liveUsers(@js(route('admin.live-users.feed')), @js($snapshot), {{ $refreshSeconds }})">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="ui-page-title">Live User</h1>
                <p class="mt-2 text-muted">Akun dengan sinyal dari aplikasi dalam {{ $onlineSeconds }} detik terakhir.</p>
            </div>
            <button type="button" class="btn btn-outline" x-on:click="refresh" x-bind:disabled="refreshing" x-show="snapshot.enabled" x-cloak>Perbarui sekarang</button>
        </header>

        @if (session('status'))
            <div class="inline-feedback inline-feedback-success" role="status">{{ session('status') }}</div>
        @endif

        <section class="card-lg flex flex-wrap items-center justify-between gap-4 p-5" aria-labelledby="live-user-setting">
            <div>
                <h2 id="live-user-setting" class="ui-card-title">Pemantauan pengguna</h2>
                <p class="mt-1 text-sm text-muted" id="live-user-setting-help"
                   x-text="snapshot.enabled ? 'Akun muncul saat aplikasi menerima sinyal berikutnya.' : 'Pencatatan aktivitas dan pembaruan daftar berhenti.'">
                    {{ $snapshot['enabled'] ? 'Akun muncul saat aplikasi menerima sinyal berikutnya.' : 'Pencatatan aktivitas dan pembaruan daftar berhenti.' }}
                </p>
            </div>
            <form method="POST" action="{{ route('admin.live-users.update') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="enabled" value="{{ $snapshot['enabled'] ? '0' : '1' }}" x-bind:value="snapshot.enabled ? '0' : '1'">
                <button type="submit" role="switch" class="btn btn-outline gap-2"
                        aria-labelledby="live-user-setting" aria-describedby="live-user-setting-help"
                        aria-checked="{{ $snapshot['enabled'] ? 'true' : 'false' }}" x-bind:aria-checked="String(snapshot.enabled)">
                    <span class="inline-flex h-6 w-10 items-center rounded-full border border-line px-1" aria-hidden="true"
                          x-bind:class="snapshot.enabled ? 'justify-end bg-success-soft-strong' : 'justify-start bg-surface-muted'">
                        <span class="h-4 w-4 rounded-full" x-bind:class="snapshot.enabled ? 'bg-success-ink' : 'bg-line-strong'"></span>
                    </span>
                    <span x-text="snapshot.enabled ? 'Aktif' : 'Nonaktif'">{{ $snapshot['enabled'] ? 'Aktif' : 'Nonaktif' }}</span>
                </button>
            </form>
        </section>

        <div class="grid grid-cols-2 gap-3" x-show="snapshot.enabled" x-cloak>
            <div class="metric-card">
                <p class="metric-label ui-metric-label">Pengguna lain aktif</p>
                <p class="metric-value" x-text="snapshot.other_count">{{ $snapshot['other_count'] }}</p>
            </div>
            <div class="metric-card">
                <p class="metric-label ui-metric-label">Guru lain aktif</p>
                <p class="metric-value" x-text="snapshot.teacher_count">{{ $snapshot['teacher_count'] }}</p>
            </div>
        </div>

        <p class="inline-feedback inline-feedback-error" role="alert" x-show="failed" x-cloak>
            Pembaruan terputus. Daftar menampilkan hasil pemeriksaan terakhir.
        </p>

        <section class="card-lg overflow-hidden" aria-labelledby="live-user-list" x-show="snapshot.enabled" x-cloak>
            <header class="flex flex-wrap items-end justify-between gap-3 p-5">
                <div>
                    <h2 id="live-user-list" class="ui-card-title">Akun terdeteksi</h2>
                    <p class="mt-1 text-sm text-muted">Diperiksa pukul <span x-text="snapshot.checked_at">{{ $snapshot['checked_at'] }}</span> WIB</p>
                </div>
                <label class="ui-field" x-cloak>
                    <span>Tampilkan</span>
                    <select x-model="filter" class="form-input">
                        <option value="all">Semua peran</option>
                        <option value="teachers">Guru</option>
                    </select>
                </label>
            </header>
            <div class="overflow-x-auto" x-show="visibleUsers.length > 0" x-cloak>
                <table class="w-full text-left text-sm">
                    <thead class="border-y border-line bg-surface-subtle text-muted">
                        <tr>
                            <th scope="col" class="px-5 py-3">Akun</th>
                            <th scope="col" class="px-5 py-3">Peran</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Sinyal terakhir (WIB)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <template x-for="user in visibleUsers" :key="user.id">
                            <tr>
                                <td class="px-5 py-3">
                                    <span class="font-semibold text-heading" x-text="user.name"></span>
                                    <span class="ml-1 text-xs text-muted" x-show="user.is_viewer">(Anda)</span>
                                    <span class="block text-xs text-muted" x-show="user.username" x-text="user.username"></span>
                                </td>
                                <td class="px-5 py-3 text-muted" x-text="user.roles.join(', ') || '—'"></td>
                                <td class="whitespace-nowrap px-5 py-3 tabular-nums" x-text="user.last_seen"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <p class="border-t border-line p-5 text-muted" x-show="visibleUsers.length === 0" x-cloak
               x-text="filter === 'teachers' ? 'Belum ada akun guru yang terdeteksi.' : 'Belum ada akun yang terdeteksi.'"></p>
            <noscript><p class="border-t border-line p-5 text-muted">Aktifkan JavaScript untuk melihat daftar akun secara langsung.</p></noscript>
        </section>
    </div>
</x-layouts.portal>
