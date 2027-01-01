<x-layouts.portal title="{{ $rpp->materi }}" portalLabel="Portal Guru" breadcrumb="RPP / {{ $rpp->materi }}">
    @if(session('rpp.receipt.draft_revision'))
        <span hidden data-rpp-key="{{ session('rpp.receipt.draft_key') }}" data-rpp-receipt="{{ session('rpp.receipt.draft_revision') }}"></span>
    @endif
    <header class="portal-page-header"><div><p class="school-index">Perangkat Pembelajaran</p><h1 class="text-heading ui-page-title">{{ $rpp->materi }}</h1><p class="mt-2 text-theme-sm text-muted">{{ $rpp->classSubject?->subject?->name }} · {{ $rpp->classSubject?->classroomTerm?->name }}</p>@if($rpp->legacy_source_id)<p class="mt-2 text-theme-xs font-normal text-success-ink">Disinkron dari Project RPP · {{ $rpp->source_synced_at?->diffForHumans() }}</p>@endif</div><a href="{{ route('guru.rpp.index') }}" class="btn btn-outline text-theme-sm font-medium">Kembali</a></header>
    @if($rpp->meetings->isNotEmpty())
        <p class="mb-3 text-theme-sm font-medium text-heading">Rencana penggunaan · {{ $rpp->meetings->count() }} pertemuan</p>
    @endif
    @if($rpp->teacher_id == auth()->user()->teacher?->id && $rpp->teacherAssignment)
        @php($weeks = \App\Models\DiniyyahPromes::options($rpp->teacherAssignment))
        @if($rpp->promes_slot)
            <p class="mb-4">Promes · {{ $weeks[$rpp->promes_slot] ?? $rpp->promes_slot }}</p>
        @elseif($weeks)
            <form class="ui-card mb-4 p-4" method="POST" action="{{ route('guru.rpp.link-promes', $rpp) }}">
                @csrf
                <label>Hubungkan RPP ini ke pekan Promes yang disetujui
                    <select name="promes_slot" required class="form-input my-2">
                        <option value="">Pilih pekan dan materi</option>
                        @foreach($weeks as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <button class="btn btn-outline">Hubungkan ke Promes</button>
            </form>
        @endif
    @endif
    @if(session('success'))<div class="mb-5 rounded-xl border border-success-line bg-success-soft p-4 text-theme-sm text-success-ink">{{ session('success') }}</div>@endif
    <section class="ui-card rounded-2xl p-5 sm:p-6">
        <div class="flex flex-wrap gap-2 border-b border-line pb-5"><a class="btn btn-outline btn-sm text-theme-sm font-medium" href="{{ route('guru.rpp.export', [$rpp, 'pdf']) }}">Unduh PDF</a><a class="btn btn-outline btn-sm text-theme-sm font-medium" href="{{ route('guru.rpp.export', [$rpp, 'png']) }}">Unduh PNG</a><a class="btn btn-outline btn-sm text-theme-sm font-medium" href="{{ route('guru.rpp.export', [$rpp, 'docx']) }}">Unduh DOCX</a><a class="btn btn-primary btn-sm text-theme-sm font-medium" href="{{ route('guru.rpp.share', [$rpp, 'pdf']) }}">Bagikan WhatsApp</a>@if($canManage && $rpp->isStructured())<a class="btn btn-outline btn-sm text-theme-sm font-medium" href="{{ route('guru.rpp.edit', $rpp) }}">Edit</a>@endif</div>
        <dl class="mt-5 grid gap-4 md:grid-cols-2"><div><dt class="text-theme-xs font-normal uppercase text-muted">Nomor RPP</dt><dd>{{ $rpp->no_rpp ?: '—' }}</dd></div><div><dt class="text-theme-xs font-normal uppercase text-muted">Alokasi waktu</dt><dd>{{ $rpp->alokasi_waktu ?: '—' }}</dd></div><div class="md:col-span-2"><dt class="text-theme-xs font-normal uppercase text-muted">Tujuan pembelajaran</dt><dd class="mt-1 whitespace-pre-line">{{ $rpp->tujuan_pembelajaran ?: 'Dokumen PDF unggahan.' }}</dd></div></dl>
        @if($rpp->files->isNotEmpty())<div class="mt-6"><h2 class="ui-card-title">Berkas unggahan</h2>@foreach($rpp->files as $file)<a class="mt-2 inline-block text-success-ink underline" href="{{ route('guru.rpp.file', [$rpp, $file]) }}">{{ $file->nama_file }}</a>@endforeach</div>@endif
        @if($rpp->isStructured())<div class="mt-6"><h2 class="ui-card-title">Kegiatan Pembelajaran</h2>@foreach($rpp->meetings as $meeting)<article class="mt-3 rounded-xl bg-surface-subtle p-4"><p class="font-bold">Pertemuan {{ $meeting->urutan }}</p><p class="mt-1 whitespace-pre-line">{{ $meeting->isi_kegiatan }}</p></article>@endforeach</div><div class="mt-6 grid gap-3 md:grid-cols-3"><div class="rounded-xl border p-4"><strong>Pengetahuan</strong><p class="mt-1 whitespace-pre-line">{{ $rpp->assessment?->pengetahuan }}</p></div><div class="rounded-xl border p-4"><strong>Keterampilan</strong><p class="mt-1 whitespace-pre-line">{{ $rpp->assessment?->keterampilan }}</p></div><div class="rounded-xl border p-4"><strong>Sikap</strong><p class="mt-1 whitespace-pre-line">{{ $rpp->assessment?->sikap }}</p></div></div>@endif
        @if($canManage)<form class="mt-6" method="POST" action="{{ route('guru.rpp.destroy', $rpp) }}" onsubmit="return confirm('Pindahkan RPP ke sampah?')">@csrf @method('DELETE')<button class="btn btn-outline btn-sm text-danger-ink text-theme-sm font-medium" type="submit">Pindahkan ke Sampah</button></form>@endif
    </section>
</x-layouts.portal>
