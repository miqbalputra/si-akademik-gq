@php
    $ledgerPage = $ledgerPage ?? request()->boolean('ledger');
    $edited = $revisions->filter(fn ($revision) => $revision->edited_at !== null);
    $tahfidzOpen = $revisions->whereNull('assessment_set_id')->isNotEmpty();
    $locked = $snapshot?->diniyyahIsLocked();
    $ready = $live['incomplete']->isEmpty() && $live['columns']->isNotEmpty() && $live['enrollments']->isNotEmpty();
    $lockLabel = $revisions->isNotEmpty() ? 'Kunci Ulang Leger Diniyyah' : 'Kunci Leger Diniyyah';
@endphp
<section class="card-lg space-y-4 p-4 sm:p-5" aria-labelledby="diniyyah-live-title"
    @if ($ledgerPage) data-ledger-state="{{ $snapshot?->status }}-{{ (int) $locked }}-{{ (int) $ready }}-{{ $revisions->count() }}" @endif
    data-diniyyah-live-panel data-revision="{{ $edited->map(fn ($revision) => $revision->id.'-'.$revision->edited_by)->join(',') }}"
    @if($revisions->isNotEmpty()) data-revision-pending @endif
    @if(session('show_diniyyah_lock_issue')) data-show-lock-issue @endif>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 id="diniyyah-live-title" class="ui-card-title text-heading">{{ $ledgerPage ? 'Cek nilai Diniyyah' : 'Leger Diniyyah' }}</h2>
            <p class="mt-1 text-theme-sm text-muted">Nilai yang tersimpan otomatis tampil di sini.</p>
        </div>
        @if ($ledgerPage && !$locked && $revisions->isEmpty())
            @if ($ready)
                <span class="badge badge-green">Nilai Diniyyah lengkap</span>
            @else
                <button class="btn btn-outline" type="button" data-diniyyah-lock-issue aria-haspopup="dialog">Lihat kendala Diniyyah</button>
            @endif
        @elseif (!$locked || $revisions->isNotEmpty())
            @if ($ready)
                <form method="POST" action="{{ route('diniyyah.ledger.seal-diniyyah', $classroom) }}">
                    @csrf
                    <button class="btn btn-primary" type="submit">{{ $lockLabel }}</button>
                </form>
            @else
                <button class="btn btn-outline" type="button" data-diniyyah-lock-issue aria-haspopup="dialog">{{ $lockLabel }}</button>
            @endif
        @else
            <span class="badge text-success-ink">Nilai Diniyyah terkunci</span>
        @endif
    </div>

    @unless ($ledgerPage)
        @include('partials.diniyyah-grade-flow', ['steps' => ['Guru isi nilai', 'Wali kelas cek kelengkapan', 'Kunci leger', 'Siapkan rapor']])
    @endunless

    @if ($tahfidzOpen)
        <div class="inline-feedback inline-feedback-warning">
            <p>Revisi terbuka untuk {{ $revisions->map->label()->unique()->join(', ') }}. Jika guru mengubah nilai Tahfidz, periksa dahulu kirimannya. Jika hanya mengoreksi teks juz di leger, langsung pilih <strong>Kunci Ulang Leger Diniyyah</strong> setelah semua koreksi tersimpan.</p>
            <a class="btn btn-outline mt-2" href="{{ route('guru.tahfidz-report.monitor', $classroom) }}">Periksa nilai Tahfidz</a>
        </div>
    @elseif ($edited->isNotEmpty())
        <div class="inline-feedback inline-feedback-warning" role="status">
            {{ $edited->map(fn ($revision) => $revision->editor?->name ?? 'Guru pengampu')->unique()->join(', ') }} melakukan revisi nilai. Silakan kunci ulang leger rapor.
        </div>
        <dialog data-diniyyah-revision-dialog aria-labelledby="diniyyah-revision-title" class="m-auto max-h-[85vh] w-11/12 max-w-md overflow-y-auto rounded-2xl border border-line bg-surface p-5 text-heading shadow-xl backdrop:bg-black/50">
            <h3 id="diniyyah-revision-title" class="ui-card-title">Guru melakukan revisi nilai</h3>
            <ul class="my-3 list-disc space-y-1 pl-5 text-theme-sm">
                @foreach ($edited as $revision)
                    <li>{{ $revision->editor?->name ?? 'Guru pengampu' }} · {{ $revision->assessmentSet?->classSubject?->subject?->name ?? 'Diniyyah' }}</li>
                @endforeach
            </ul>
            <p class="text-theme-sm">Silakan kunci ulang leger rapor untuk memakai nilai terbaru.</p>
            <form method="dialog" class="mt-4"><button class="btn btn-primary" type="submit">Mengerti</button></form>
        </dialog>
    @elseif ($revisions->isNotEmpty())
        <p class="text-theme-sm text-warning-ink">Akses revisi dibuka untuk {{ $revisions->map(fn ($revision) => $revision->assessmentSet?->classSubject?->subject?->name ?? 'Diniyyah')->join(', ') }}. Kunci ulang setelah guru selesai.</p>
    @endif

    <dialog data-diniyyah-lock-dialog aria-labelledby="diniyyah-lock-dialog-title" class="m-auto max-h-[85vh] w-11/12 max-w-lg overflow-y-auto rounded-2xl border border-line bg-surface p-5 text-heading shadow-xl backdrop:bg-black/50">
        <h3 id="diniyyah-lock-dialog-title" class="ui-card-title">{{ $ready ? 'Leger belum bisa dikunci' : 'Nilai Diniyyah belum lengkap' }}</h3>
        @if ($live['incomplete']->isNotEmpty())
            <ul class="mt-3 space-y-3">
                @foreach ($live['incomplete'] as $column)
                    <li>
                        <p class="font-semibold">Mata pelajaran {{ $column['name'] }} belum selesai input nilai Diniyyah.</p>
                        <p class="text-theme-sm text-muted">{{ $column['teachers'] }} · {{ $column['reason'] }}</p>
                    </li>
                @endforeach
            </ul>
        @elseif ($errors->has('ledger'))
            <p class="mt-3 text-theme-sm">{{ $errors->first('ledger') }}</p>
        @else
            <p class="mt-3 text-theme-sm">Kelas perlu memiliki santri aktif dan mata pelajaran Diniyyah.</p>
        @endif
        <form method="dialog" class="mt-4"><button class="btn btn-primary" type="submit">Tutup</button></form>
    </dialog>

    @if ($live['columns']->isNotEmpty())
        <details data-diniyyah-live-scores>
            <summary class="cursor-pointer font-medium text-brand-ink">Lihat nilai dan kelengkapan per mapel</summary>
            <div class="mt-3 overflow-x-auto" tabindex="0" aria-label="Daftar nilai Diniyyah">
                <table class="min-w-full text-left text-theme-sm">
                    <thead><tr class="border-b border-line align-top">
                        <th scope="col" class="p-2">Santri</th>
                        @foreach ($live['columns'] as $column)
                            <th scope="col" class="min-w-36 p-2">
                                {{ $column['name'] }}
                                <span class="block font-normal text-muted">{{ $column['teachers'] }}</span>
                                <span class="block {{ $column['reason'] ? 'text-warning-ink' : 'text-success-ink' }}">{{ $column['reason'] ? 'Belum lengkap' : 'Lengkap' }}</span>
                            </th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($live['enrollments'] as $enrollment)
                            <tr class="border-b border-line">
                                <th scope="row" class="whitespace-nowrap p-2 font-medium">{{ $enrollment->student?->name }}</th>
                                @foreach ($live['columns'] as $column)
                                    <td class="p-2 tabular-nums">{{ $column['scores']->get($enrollment->id) ?? '—' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</section>
