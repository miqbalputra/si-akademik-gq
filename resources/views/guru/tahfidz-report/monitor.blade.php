@use('App\Models\TahfidzReportEntry')

<x-layouts.portal title="Pemeriksaan Tahfidz Kelas" portalLabel="Portal Guru" breadcrumb="Wali Kelas / Pemeriksaan Tahfidz">
    @php
        $needsReview = $states->where('status', 'final')->count();
        $reviewed = $states->where('ready', true)->count();
        $incomplete = $enrollments->count() - $needsReview - $reviewed;
        $labels = ['tahfidz_juz' => 'Juz yang diujikan', 'tahfidz_uas' => 'Ujian Tahfidz', 'tahfidz_sabaq' => 'Sabaq', 'tahfidz_sabqi' => 'Sabqi', 'tahfidz_manzil' => 'Manzil'];
        $teacherLabel = $selfSelection ? 'Guru pengisi' : 'Guru halaqoh';
    @endphp
    <div class="space-y-5">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="ui-page-title text-heading">Periksa nilai Tahfidz · {{ $classroom->name }}</h1>
                <p class="mt-1 text-muted">{{ $classroom->academicTerm->academicYear?->name }} · {{ $classroom->academicTerm->name }}</p>
            </div>
            <a class="btn btn-outline" href="{{ route('guru.report-workflow', ['classroom_term_id' => $classroom->id]) }}">Buka Alur Nilai &amp; Rapor</a>
        </header>

        @if (session('status'))<div class="inline-feedback inline-feedback-success" role="status">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="inline-feedback inline-feedback-error" role="alert">{{ $errors->first() }}</div>@endif

        @if ($locked)
            <p class="rounded-xl border border-line bg-surface p-4 text-theme-sm text-muted">Rekap nilai atau rapor kelas ini sudah dikunci. Anda masih bisa melihat semua nilai di bawah.</p>
        @elseif ($revising)
            <p class="inline-feedback inline-feedback-warning">Revisi Tahfidz sedang dibuka. Periksa nilai yang dikirim guru di <strong>Siap diperiksa</strong>. Klik <strong>Tandai sudah diperiksa</strong>, lalu buka <strong>Alur Nilai &amp; Rapor</strong> untuk mengunci ulang leger setelah semua koreksi selesai.</p>
        @elseif ($enrollments->isNotEmpty())
            <p class="rounded-xl border border-brand-line bg-brand-soft/50 p-4 text-theme-sm text-body">
                Buka daftar <strong>Siap diperiksa</strong>, lalu tandai tiap santri setelah nilainya diperiksa. Untuk memasukkan nilai ke rapor, buka <strong>Alur Nilai &amp; Rapor</strong> dan buat atau segarkan rekap nilai kelas (leger).
            </p>
        @endif

        @if ($enrollments->isEmpty())
            <p class="card-lg p-5 text-muted">Belum ada santri aktif di kelas ini.</p>
        @else
            <section class="space-y-4" aria-label="Daftar nilai Tahfidz"
                x-data="{
                    status: 'all',
                    search: '',
                    init() {
                        this.$nextTick(() => {
                            const saved = new URL(window.location.href).searchParams.get('status');
                            if (['incomplete', 'review', 'ready'].includes(saved)) this.status = saved;
                        });
                    },
                    setStatus(next) {
                        this.status = next;
                        const url = new URL(window.location.href);
                        if (next === 'all') url.searchParams.delete('status');
                        else url.searchParams.set('status', next);
                        history.replaceState(history.state, '', url);
                    },
                    matches(row) {
                        return (this.status === 'all' || row.dataset.status === this.status)
                            && row.dataset.search.toLocaleLowerCase('id').includes(this.search.trim().toLocaleLowerCase('id'));
                    },
                    get shown() {
                        if (this.status === 'all' && !this.search.trim()) return {{ $enrollments->count() }};
                        return [...(this.$refs.rows?.querySelectorAll('[data-status]') ?? [])].filter(row => this.matches(row)).length;
                    }
                }">
                <div class="grid grid-cols-3 gap-2 sm:gap-3" aria-label="Saring berdasarkan status nilai">
                    @foreach ([
                        ['incomplete', 'Belum lengkap', $incomplete],
                        ['review', 'Siap diperiksa', $needsReview],
                        ['ready', 'Sudah diperiksa', $reviewed],
                    ] as [$filter, $label, $count])
                        <button type="button" class="min-w-0 rounded-xl border bg-surface p-3 text-left shadow-sm sm:p-4"
                            x-bind:class="status === '{{ $filter }}' ? 'border-brand-line ring-2 ring-brand-line' : 'border-line'"
                            x-bind:aria-pressed="status === '{{ $filter }}'"
                            x-on:click="setStatus(status === '{{ $filter }}' ? 'all' : '{{ $filter }}')">
                            <span class="block text-theme-xs font-medium text-muted sm:text-theme-sm">{{ $label }}</span>
                            <strong class="mt-1 block text-xl leading-tight text-heading">{{ $count }}</strong>
                        </button>
                    @endforeach
                </div>

                <div class="card-lg space-y-3 p-4 xl:p-0">
                    <div class="flex flex-wrap items-end gap-2 xl:px-5 xl:pt-4">
                        <label class="ui-field w-full sm:max-w-xs">
                            <span>Cari santri</span>
                            <input class="form-input" type="search" placeholder="Nama atau NIS" x-model="search">
                        </label>
                        <button type="button" class="btn btn-outline" x-on:click="setStatus('all'); search = ''">Lihat semua</button>
                        <p class="pb-2 text-theme-xs text-muted" aria-live="polite">
                            <span x-text="shown">{{ $enrollments->count() }}</span> dari {{ $enrollments->count() }} santri
                        </p>
                    </div>

                    <div class="xl:overflow-x-auto">
                        <table class="block w-full text-left text-theme-sm xl:table xl:min-w-[860px]" role="table" aria-label="Nilai dan guru tiap santri">
                            <thead class="sr-only bg-surface-subtle text-muted xl:not-sr-only xl:table-header-group" role="rowgroup">
                                <tr role="row">
                                    @foreach (['Santri / NIS', $teacherLabel, ...array_values($labels), 'Status', 'Tindakan'] as $heading)
                                        <th scope="col" class="p-3" role="columnheader">{{ $heading }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody x-ref="rows" class="block space-y-3 xl:table-row-group xl:divide-y xl:divide-line xl:space-y-0" role="rowgroup">
                                @foreach ($enrollments as $enrollment)
                                    @php
                                        $state = $states[$enrollment->id];
                                        $entry = $state['entry'];
                                        $members = $memberships->get($enrollment->student_id, collect());
                                        $halaqah = $members->count() === 1 ? $members->first()->halaqah : null;
                                        $claimTeacher = $claims->get($enrollment->student_id)?->teacher;
                                        $hasValues = collect($state['values'])->contains(fn ($value) => filled($value));
                                        $filter = $state['ready'] ? 'ready' : ($state['status'] === 'final' ? 'review' : 'incomplete');
                                        [$status, $tone] = match ($state['status']) {
                                            'draft' => ['Disimpan sementara', 'bg-warning-soft text-warning-ink'],
                                            'final' => ['Siap diperiksa', 'bg-brand-soft text-brand-ink'],
                                            'reviewed' => ['Sudah diperiksa', 'bg-success-soft text-success-ink'],
                                            'legacy_validated' => ['Nilai lama sudah diperiksa', 'bg-success-soft text-success-ink'],
                                            default => [$hasValues ? 'Belum lengkap' : 'Belum ada nilai', 'bg-surface-muted text-body'],
                                        };
                                    @endphp
                                    <tr class="grid grid-cols-2 gap-3 rounded-xl border border-line p-3 xl:table-row xl:rounded-none xl:border-0 xl:p-0"
                                        role="row" data-status="{{ $filter }}" data-search="{{ $enrollment->student->name }} {{ $enrollment->student->nis }}" x-show="matches($el)">
                                        <th scope="row" role="rowheader" class="col-span-2 block text-heading xl:table-cell xl:p-3">
                                            {{ $enrollment->student->name }}
                                            <span class="block text-theme-xs font-normal text-muted">NIS {{ $enrollment->student->nis ?? '—' }}</span>
                                        </th>
                                        <td role="cell" class="col-span-2 block border-b border-line pb-3 xl:table-cell xl:border-0 xl:p-3">
                                            <span class="block text-theme-xs text-muted xl:hidden">{{ $teacherLabel }}</span>
                                            @if ($selfSelection)
                                                @if ($claimTeacher)
                                                    <span class="block font-medium">{{ $claimTeacher->name }}</span>
                                                    @if ($claimTeacher->trashed() || $claimTeacher->status !== 'active')
                                                        <span class="block text-theme-xs text-warning-ink">Guru nonaktif</span>
                                                    @endif
                                                @else
                                                    <span class="text-muted">Belum dipilih guru</span>
                                                @endif
                                            @elseif ($halaqah)
                                                <span class="block font-medium">{{ $halaqah->teacher?->name ?? 'Guru belum ditetapkan' }}</span>
                                                <span class="block text-theme-xs text-muted">{{ $halaqah->name }}</span>
                                                @if ($halaqah->teacher && ($halaqah->teacher->gender !== $enrollment->student->gender || $halaqah->teacher->status !== 'active'))
                                                    <span class="block text-theme-xs text-warning-ink">Minta Kabag Tahfidz memeriksa penempatan.</span>
                                                @endif
                                            @elseif ($members->isNotEmpty())
                                                <span class="text-warning-ink">Terdaftar di lebih dari satu halaqoh</span>
                                            @else
                                                <span class="text-muted">Belum masuk halaqoh</span>
                                            @endif
                                        </td>
                                        @foreach ($labels as $key => $label)
                                            @php $value = $state['values'][$key]; @endphp
                                            <td role="cell" class="block break-words xl:table-cell xl:p-3">
                                                <span class="block text-theme-xs text-muted xl:hidden">{{ $label }}</span>
                                                <span class="{{ filled($value) ? 'font-medium text-heading' : 'text-muted' }}">{{ filled($value) ? $value : 'Belum diisi' }}</span>
                                            </td>
                                        @endforeach
                                        <td role="cell" class="col-span-2 block border-t border-line pt-3 xl:table-cell xl:border-0 xl:p-3">
                                            <span class="inline-block rounded-md px-2 py-1 text-theme-xs font-medium {{ $tone }}">{{ $status }}</span>
                                            @if (!$filledByInstructor[$enrollment->id] && $entry?->status !== TahfidzReportEntry::STATUS_CLEARED && ($entry || $hasValues))
                                                <span class="mt-1 block text-theme-xs text-muted">Isian sebelumnya{{ $entry && $users->get($entry->input_by) ? ' · '.$users->get($entry->input_by) : '' }}</span>
                                            @endif
                                        </td>
                                        <td role="cell" class="col-span-2 xl:table-cell xl:p-3 {{ !$locked && $filter === 'review' ? 'block' : 'hidden' }}">
                                            @if (!$locked && $filter === 'review')
                                                <form method="POST" action="{{ route('guru.tahfidz-report.review', $enrollment) }}">
                                                    @csrf
                                                    <input type="hidden" name="version" value="{{ $entry->version }}">
                                                    <button type="submit" class="btn btn-primary" aria-label="Tandai nilai {{ $enrollment->student->name }} sudah diperiksa">Tandai sudah diperiksa</button>
                                                </form>
                                            @else
                                                <span class="hidden text-muted xl:inline">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="p-4 text-center text-muted" x-cloak x-show="shown === 0">Tidak ada santri pada pilihan ini. Pilih Lihat semua untuk mengulang pencarian.</p>
                    </div>
                </div>
            </section>
        @endif
    </div>
</x-layouts.portal>
