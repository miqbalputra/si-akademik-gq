<x-layouts.portal title="Akses Input Nilai" portalLabel="Portal Manajemen" breadcrumb="Rapor / Akses Input Nilai">
    <div class="space-y-5">
        <header>
            <h1 class="ui-page-title">Akses Input Nilai</h1>
            <p class="mt-2 text-muted">Atur akses input dan edit nilai Diniyyah dan Tahfidz untuk semua kelas dan periode.</p>
        </header>

        @if (session('status'))
            <div class="inline-feedback inline-feedback-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="inline-feedback inline-feedback-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <section class="card-lg flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between" aria-labelledby="grade-input-status">
            <div>
                <h2 id="grade-input-status" class="ui-card-title">Input dan edit nilai {{ $enabled ? 'terbuka' : 'ditutup' }}</h2>
                <p class="mt-1 text-sm text-muted">Guru tetap bisa melihat nilai yang sudah tersimpan saat akses ditutup.</p>
            </div>
            <form method="POST" action="{{ route('admin.grade-input-access.update') }}"
                  @if ($enabled) onsubmit="return window.confirm('Tutup input dan edit nilai Diniyyah dan Tahfidz sekarang?');" @endif>
                @csrf
                @method('PUT')
                <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                <button type="submit" class="btn {{ $enabled ? 'btn-outline' : 'btn-primary' }}">
                    {{ $enabled ? 'Tutup Akses Input' : 'Buka Kembali Akses Input' }}
                </button>
            </form>
        </section>

        <section class="card-lg overflow-hidden" aria-labelledby="grade-input-history">
            <h2 id="grade-input-history" class="ui-card-title p-5">Riwayat Akses Input Nilai</h2>
            @if ($changes->isEmpty())
                <p class="px-5 pb-5 text-muted">Belum ada perubahan akses.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full whitespace-nowrap text-left text-sm">
                        <thead class="border-y border-line bg-surface-muted text-muted">
                            <tr><th scope="col" class="px-5 py-3">Waktu (WIB)</th><th scope="col" class="px-5 py-3">Perubahan</th><th scope="col" class="px-5 py-3">Admin</th></tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($changes as $change)
                                <tr>
                                    <td class="px-5 py-3">{{ \Illuminate\Support\Carbon::parse($change->changed_at)->locale('id')->translatedFormat('d M Y, H:i:s') }}</td>
                                    <td class="px-5 py-3">{{ $change->enabled ? 'Dibuka kembali' : 'Ditutup' }}</td>
                                    <td class="px-5 py-3">{{ $change->actor_name }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($changes->hasPages())
                    <div class="border-t border-line p-5">{{ $changes->links() }}</div>
                @endif
            @endif
        </section>
    </div>
</x-layouts.portal>
