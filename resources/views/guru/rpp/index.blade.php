<x-layouts.portal title="RPP Saya" portalLabel="Portal Guru" breadcrumb="RPP Saya">
    <x-teaching-space title="Rencana pembelajaran" hint="Buat RPP untuk pertemuan berikutnya atau buka kembali materi yang sudah Anda siapkan.">
        <x-slot:actions>
            <a href="{{ route('guru.rpp.create') }}" class="btn btn-primary"><svg aria-hidden="true" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M12 4v16M4 12h16"/></svg>Buat RPP</a>
        </x-slot:actions>

    @if(session('success'))<div role="status" class="mb-5 rounded-xl border border-success-line bg-success-soft p-4 text-theme-sm font-medium text-success-ink">{{ session('success') }}</div>@endif
    <div class="teach-box">
        <form class="teach-filter teach-search" method="GET" role="search">
            <label>Cari RPP
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Materi, nomor, mapel">
            </label>
            <button class="btn btn-primary" type="submit">Cari</button>
        </form>
        <div class="teach-tools mt-2">
            @if(request()->filled('q'))<a class="teach-link" href="{{ route('guru.rpp.index') }}">Hapus pencarian</a>@endif
            <a class="teach-link" href="{{ route('guru.rpp.references') }}">Referensi RPP</a>
            <a class="teach-link" href="{{ route('guru.rpp.trash') }}">Sampah</a>
        </div>
    </div>
    @if($rpps->isEmpty())
        <section class="teach-box teach-empty">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M5 3h10l4 4v14H5zM9 11h6m-6 4h5"/></svg>
            @if(request()->filled('q'))
                <strong>RPP tidak ditemukan</strong><p>Coba kata lain atau hapus pencarian untuk melihat semua RPP.</p>
            @else
                <strong>Belum ada RPP</strong><p>Pilih “Buat RPP” untuk mulai. Anda juga bisa memilih materi dari Promes yang sudah disetujui.</p>
            @endif
        </section>
    @else

    <section class="teach-list ui-card overflow-hidden rounded-2xl">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-theme-sm">
                <thead class="border-b border-line bg-surface-subtle text-body text-theme-xs font-medium"><tr><th class="p-4 text-theme-xs font-medium">Materi</th><th class="p-4 text-theme-xs font-medium">Mapel / Kelas</th><th class="p-4 text-theme-xs font-medium">Metode</th><th class="p-4 text-theme-xs font-medium">Diperbarui</th><th class="p-4 text-right text-theme-xs font-medium">Aksi</th></tr></thead>
                <tbody>
                @foreach($rpps as $rpp)
                    <tr class="border-b border-line">
                        <td class="p-4 font-medium text-heading">{{ $rpp->materi }} @if($rpp->no_rpp)<span class="block text-theme-xs font-normal text-muted">No. {{ $rpp->no_rpp }}</span>@endif</td>
                        <td class="p-4">{{ $rpp->classSubject?->subject?->name }}<span class="block text-theme-xs text-muted font-normal">{{ $rpp->classSubject?->classroomTerm?->name }}</span></td>
                        <td data-label="Metode" class="p-4"><span class="rounded-full bg-success-soft px-2 py-1 text-success-ink text-theme-xs font-medium">{{ ['manual'=>'Isi sendiri','upload'=>'Unggah berkas','ai'=>'Bantuan AI'][$rpp->input_method] ?? $rpp->input_method }}</span></td>
                        <td data-label="Diperbarui" class="p-4 text-muted">{{ $rpp->updated_at->diffForHumans() }}</td>
                        <td class="p-4 text-right"><a class="btn btn-outline" aria-label="Buka RPP {{ $rpp->materi }}" href="{{ route('guru.rpp.show', $rpp) }}">Buka RPP</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if($rpps->hasPages())<div class="p-4">{{ $rpps->withQueryString()->links() }}</div>@endif
    </section>
    @endif
    <details class="ui-card mt-6 rounded-2xl p-5"><summary class="cursor-pointer text-heading ui-card-title">Butuh bantuan RPP?</summary><p class="mt-1 text-theme-sm text-muted">Kirim pesan ke Admin dan Kabag Diniyyah melalui pusat notifikasi.</p><form class="mt-3 flex flex-col gap-3 sm:flex-row" method="POST" action="{{ route('guru.rpp.help') }}">@csrf <input class="form-input flex-1 text-theme-sm font-normal" aria-label="Pesan bantuan" name="message" maxlength="2000" placeholder="Tulis kendala Anda" required><button class="btn btn-outline text-theme-sm font-medium" type="submit">Kirim pesan</button></form></details>
    </x-teaching-space>
</x-layouts.portal>
