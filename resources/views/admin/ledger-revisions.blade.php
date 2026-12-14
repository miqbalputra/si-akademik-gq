<x-layouts.portal title="Leger Diniyyah" portalLabel="Portal Manajemen" breadcrumb="Rapor / Leger Diniyyah">
    <div class="space-y-5">
        <header>
            <h1 class="ui-page-title">Leger Diniyyah</h1>
            <p class="mt-2 text-muted">Pilih periode dan kelas. Guru hanya bisa mengubah nilai yang diampunya. Semua mencakup Diniyyah dan Tahfidz di kelas yang dipilih.</p>
        </header>
        @if(session('status')) <div class="inline-feedback inline-feedback-success" role="status">{{ session('status') }}</div> @endif
        @if($errors->any()) <div class="inline-feedback inline-feedback-error" role="alert">{{ $errors->first() }}</div> @endif
        <form class="flex flex-wrap items-center gap-3" method="get">
            <label for="term">Periode</label>
            <select class="ui-input" id="term" name="term">
                @foreach($terms as $period)
                    <option value="{{ $period->id }}" @selected($period->is($term))>{{ $period->academicYear?->name }} · {{ $period->name }}</option>
                @endforeach
            </select>
            <button class="btn btn-outline">Tampilkan</button>
        </form>
        @unless($enabled)
            <p class="inline-feedback inline-feedback-warning">Input nilai sedang ditutup. Guru baru bisa mengedit setelah <a class="underline" href="{{ route('admin.grade-input-access.index') }}">Akses Input Nilai</a> dibuka untuk semua kelas.</p>
        @endunless
        <p class="text-theme-sm text-muted">Cetak kelas ditunda selama revisi. Setelah guru selesai, wali kelas memeriksa nilai dan mengunci ulang leger. Jika nilai berubah, rapor kelas kembali menjadi draf dan perlu diterbitkan ulang. Versi lama diarsipkan.</p>
        @forelse($ledgers as $ledger)
            @php
                $diniyyah = $ledger->revisions->whereNotNull('assessment_set_id')->count();
                $tahfidz = $ledger->revisions->whereNull('assessment_set_id')->isNotEmpty();
                $allSubjects = $diniyyah > 0 && $diniyyah === collect($ledger->snapshot_data['columns'])->where('source_type', 'diniyyah_assessment_set')->count();
            @endphp
            <section class="card-lg space-y-3 p-5">
                <h2 class="ui-card-title">{{ $ledger->classroomTerm->name }}</h2>
                @if($diniyyah || $tahfidz)
                    <p class="text-warning-ink">Revisi terbuka · {{ collect([$diniyyah ? "Diniyyah ($diniyyah mapel)" : null, $tahfidz ? 'Tahfidz' : null])->filter()->join(' dan ') }}</p>
                @else
                    <span class="badge badge-green">Terkunci</span>
                @endif
                @unless($allSubjects && $tahfidz)
                    <form class="space-y-3" method="post" action="{{ route('admin.ledger-revisions.store', $ledger) }}"
                          data-class="{{ $ledger->classroomTerm->name }} · {{ $term->name }}"
                          onsubmit="return confirm(event.submitter.textContent.trim() + ' untuk ' + this.dataset.class + '?')">
                        @csrf
                        <input name="reason" class="ui-input w-full" maxlength="1000" placeholder="Catatan revisi (opsional)" aria-label="Catatan revisi">
                        <div class="flex flex-wrap gap-2">
                            @unless($allSubjects)<button name="scope" value="diniyyah" class="btn btn-outline">Buka Revisi Diniyyah</button>@endunless
                            @unless($tahfidz)<button name="scope" value="tahfidz" class="btn btn-outline">Buka Revisi Tahfidz</button>@endunless
                            @if(!$allSubjects && !$tahfidz)<button name="scope" value="all" class="btn btn-outline">Buka Revisi Semua</button>@endif
                        </div>
                    </form>
                @endunless
            </section>
        @empty
            <p class="text-muted">Belum ada leger gabungan yang dikunci pada periode ini.</p>
        @endforelse
    </div>
</x-layouts.portal>
