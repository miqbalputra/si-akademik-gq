<x-layouts.portal title="Kelengkapan Nilai Kelas" portalLabel="Portal Manajemen" breadcrumb="Rapor / Kelengkapan Nilai Kelas">
    <div class="space-y-5">
        <header>
            <h1 class="ui-page-title">Kelengkapan Nilai Kelas</h1>
            <p class="mt-2 text-muted">Lihat data yang perlu dilengkapi sebelum peringkat ditetapkan dan rapor dapat dicetak.</p>
        </header>

        @if ($errors->any())
            <div class="inline-feedback inline-feedback-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="GET" action="{{ route('admin.class-grade-readiness.index') }}" class="card-lg grid items-end gap-4 p-5 md:grid-cols-[1fr_1fr_auto]">
            <label class="ui-field">
                <span>Periode</span>
                <select class="form-input" name="academic_term_id" onchange="this.form.elements.classroom_term_id.value = ''; this.form.submit();">
                    @forelse ($terms as $option)
                        <option value="{{ $option->id }}" @selected($term?->id === $option->id)>{{ $option->academicYear?->name }} · {{ $option->name }}</option>
                    @empty
                        <option value="">Belum ada periode</option>
                    @endforelse
                </select>
            </label>
            <label class="ui-field">
                <span>Kelas</span>
                <select class="form-input" name="classroom_term_id">
                    <option value="">{{ $classes->isEmpty() ? 'Belum ada kelas' : 'Pilih kelas' }}</option>
                    @foreach ($classes as $option)
                        <option value="{{ $option->id }}" @selected($classroom?->id === $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn btn-primary" @disabled($terms->isEmpty())>Tampilkan rekap</button>
        </form>

        @if ($report)
            <section class="card-lg p-5">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="ui-card-title">{{ $report['classroomName'] }}</h2>
                        <p class="mt-1 text-sm text-muted">Wali kelas · {{ $report['homeroomNames'] }}</p>
                        <p class="mt-1 text-sm text-muted">{{ $report['ranking'] }} · {{ $report['generatedAt'] }}</p>
                    </div>
                    <div class="flex flex-wrap items-start gap-2">
                        <a class="btn btn-outline" href="{{ route('admin.class-grade-readiness.export', [$classroom, 'pdf']) }}">Unduh PDF</a>
                        @if ($jpgPageCount === 1)
                            <a class="btn btn-outline" href="{{ route('admin.class-grade-readiness.export', [$classroom, 'jpg']) }}">Unduh JPG</a>
                        @elseif ($jpgPageCount > 1)
                            <details class="rounded-lg border border-line p-2">
                                <summary class="cursor-pointer px-2 text-sm font-medium">Unduh JPG · {{ $jpgPageCount }} halaman</summary>
                                <ul class="mt-1 space-y-1 px-2 pb-1">
                                    @foreach (range(1, $jpgPageCount) as $page)
                                        <li><a class="text-sm underline" href="{{ route('admin.class-grade-readiness.export', [$classroom, 'jpg', 'page' => $page]) }}">JPG halaman {{ $page }}</a></li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                </div>
                <div class="mt-4 space-y-2">
                    @if ($report['readyToPrint'])
                        <span class="badge badge-green">Siap cetak</span>
                    @else
                        <h3 class="font-semibold">Belum siap cetak</h3>
                        @foreach ($report['byTopic'] as $topic => $issues)
                            <details class="rounded-lg border border-line p-3 text-sm">
                                <summary class="cursor-pointer font-semibold">{{ $topic }} · {{ $issues->count() }} kendala</summary>
                                @foreach ($issues as $issue)
                                    <p class="mt-2"><strong>{{ $issue['item'] }}</strong> · {{ $issue['action'] }}
                                        @if ($issue['owner']) ({{ $issue['owner'] }}) @endif
                                    </p>
                                    @if ($issue['students'])
                                        <p class="text-muted">{{ implode(', ', $issue['students']) }}</p>
                                    @endif
                                @endforeach
                            </details>
                        @endforeach
                    @endif
                </div>
                @if ($jpgPageCount === 0)
                    <p class="mt-3 text-sm text-warning-ink">Unduhan JPG memerlukan GD dan font laporan di server.</p>
                @endif
                <p class="mt-4 text-sm text-muted"><strong class="text-success-ink" aria-hidden="true">✓</strong> Lengkap
                    <strong class="ml-4 text-danger-ink" aria-hidden="true">×</strong> Perlu ditindaklanjuti</p>
            </section>

            @foreach ($tables as $table)
                <section class="card-lg overflow-hidden" aria-labelledby="checklist-{{ $loop->index }}">
                    <h2 id="checklist-{{ $loop->index }}" class="ui-card-title p-5">{{ $table['title'] }}</h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-y border-line bg-surface-subtle">
                                <tr>@foreach ($table['headings'] as $heading)<th scope="col" class="px-4 py-2">{{ $heading }}</th>@endforeach</tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($table['rows'] as $row)
                                    <tr>
                                        <th scope="row" class="px-4 py-3 align-top">{{ $row[0] }}</th>
                                        @foreach (array_slice($row, 1) as $value)
                                            @if (is_bool($value))
                                                <td class="px-4 py-3 text-center align-top">
                                                    <span class="text-lg font-bold {{ $value ? 'text-success-ink' : 'text-danger-ink' }}" aria-hidden="true">{{ $value ? '✓' : '×' }}</span>
                                                    <span class="sr-only">{{ $value ? 'Lengkap' : 'Perlu ditindaklanjuti' }}</span>
                                                </td>
                                            @else
                                                <td class="px-4 py-3 align-top">
                                                    @forelse ($value as $detail)
                                                        <div>{{ $detail }}</div>
                                                    @empty
                                                        <span class="text-muted">—</span>
                                                    @endforelse
                                                </td>
                                            @endif
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach

            <section class="card-lg space-y-3 p-5"
                     x-data="{ copied: false, async copy() { try { await navigator.clipboard.writeText(this.$refs.message.value); this.copied = true } catch { this.$refs.message.select() } } }"
                     aria-labelledby="whatsapp-draft">
                <h2 id="whatsapp-draft" class="ui-card-title">Draf pesan WhatsApp</h2>
                <p class="text-sm text-muted">Lampirkan PDF atau JPG saat mengirim agar wali kelas mendapat daftar nama dan rincian isian.</p>
                <textarea class="form-input w-full" rows="7" readonly x-ref="message" aria-labelledby="whatsapp-draft">{{ $report['message'] }}</textarea>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="btn btn-outline" x-on:click="copy">Salin pesan</button>
                    @forelse ($report['recipients'] as $recipient)
                        <a class="btn btn-primary" target="_blank" rel="noopener noreferrer"
                           href="{{ 'https://wa.me/'.$recipient['phone'].'?text='.rawurlencode($report['message']) }}">Buka WhatsApp · {{ $recipient['name'] }}</a>
                    @empty
                        <a class="btn btn-primary" target="_blank" rel="noopener noreferrer"
                           href="{{ 'https://wa.me/?text='.rawurlencode($report['message']) }}">Buka WhatsApp dan pilih penerima</a>
                    @endforelse
                    <span role="status" class="text-sm text-success-ink" x-show="copied" x-cloak>Pesan disalin.</span>
                </div>
            </section>

        @else
            <p class="text-muted">Pilih kelas untuk melihat, mengunduh, dan menyiapkan pesan rekap.</p>
        @endif
    </div>
</x-layouts.portal>
