@php
    $checkTahfidz = route('guru.tahfidz-report.monitor', $classroom);
    $ledgerIssue = $ledgerReadiness['blocking_reason'] ?? null;
    $ledgerReady = $snapshot && ($snapshot->snapshot_data['layout_version'] ?? '') === 'combined-v1' && !$ledgerIssue;
@endphp

<section class="card-lg space-y-3 border-brand-line p-4 sm:p-5" aria-labelledby="next-report-action">
    <p class="text-theme-sm font-medium text-brand-ink">Langkah berikutnya</p>
    @if ($enrollments->isEmpty())
        <h2 id="next-report-action" class="ui-card-title text-heading">Belum ada santri aktif</h2>
        <p class="text-theme-sm text-muted">Minta Admin memeriksa daftar santri kelas ini.</p>
    @elseif ($forReview->isNotEmpty())
        <h2 id="next-report-action" class="ui-card-title text-heading">Periksa nilai Tahfidz</h2>
        <p class="text-theme-sm text-muted">Nilai {{ $forReview->count() }} santri sudah dikirim. Tandai setiap santri setelah nilainya diperiksa.</p>
        <a class="btn btn-primary w-full sm:w-auto" href="{{ route('guru.tahfidz-report.monitor', ['classroom' => $classroom, 'status' => 'review']) }}">Periksa Tahfidz {{ $forReview->count() }} santri</a>
    @elseif ($editableIssue)
        <h2 id="next-report-action" class="ui-card-title text-heading">Lengkapi penilaian Anda</h2>
        <p class="text-theme-sm text-muted">{{ $editableIssue['set']->title }} · {{ $editableIssue['reason'] }}</p>
        <a class="btn btn-primary w-full sm:w-auto" href="{{ route('guru.diniyyah-scores.edit', $editableIssue['set']) }}">Buka penilaian {{ $editableIssue['set']->title }}</a>
    @elseif ($inputsReady)
        <h2 id="next-report-action" class="ui-card-title text-heading">Tinjau rekap kelas</h2>
        <p class="text-theme-sm text-muted">Nilai Diniyyah dan Tahfidz lengkap. Periksa rekap nilai dan presensi sebelum menguncinya untuk membuat rapor.</p>
        @if ($ledgerReady)
            <a class="btn btn-primary w-full sm:w-auto" href="{{ route('diniyyah.ledger.show', $snapshot) }}">Tinjau rekap sebelum dikunci</a>
        @else
            @if ($ledgerIssue)<p class="text-theme-sm text-warning-ink">{{ $ledgerIssue }}</p>@endif
            <form method="POST" action="{{ route('diniyyah.ledger.generate', $classroom) }}">
                @csrf
                <button type="submit" class="btn btn-primary w-full sm:w-auto">{{ $snapshot ? 'Perbarui dan tinjau rekap' : 'Buat dan tinjau rekap' }}</button>
            </form>
        @endif
    @else
        <h2 id="next-report-action" class="ui-card-title text-heading">Menunggu kelengkapan nilai</h2>
        <p class="text-theme-sm text-muted">Lihat bagian Diniyyah dan Tahfidz di bawah untuk mengetahui apa yang masih perlu dilengkapi dan siapa yang menangani.</p>
    @endif
</section>

<div class="grid items-start gap-4 lg:grid-cols-2">
    <section class="card-lg space-y-3 p-4 sm:p-5" aria-labelledby="diniyyah-progress">
        <h2 id="diniyyah-progress" class="ui-card-title text-heading">Nilai Diniyyah</h2>
        @if ($diniyyahReady)
            <p class="text-theme-sm font-medium text-success-ink">Lengkap dan sudah divalidasi</p>
        @else
            @if ($withoutSet->isNotEmpty())
                <p class="text-theme-sm text-warning-ink">Set penilaian belum dibuat untuk {{ $withoutSet->join(', ') }}. Hubungi guru mapel atau Admin.</p>
            @elseif ($sets->isEmpty())
                <p class="text-theme-sm text-warning-ink">Belum ada penilaian untuk rekap kelas. Minta Admin memeriksa pengaturan mapel.</p>
            @endif
            @if ($diniyyahIssues->isNotEmpty())
                <ul class="divide-y divide-line">
                    @foreach ($diniyyahIssues as $issue)
                        <li class="space-y-1 py-2 text-theme-sm">
                            <p class="font-semibold text-heading">{{ $issue['set']->title }}</p>
                            <p class="text-muted">{{ $issue['reason'] }}</p>
                            @if ($issue['students']->isNotEmpty())
                                <details>
                                    <summary class="text-brand-ink">{{ $issue['students']->count() }} santri nilainya belum lengkap</summary>
                                    <p class="mt-1 text-muted">{{ $issue['students']->join(', ') }}</p>
                                </details>
                            @endif
                            @if ($issue['can_edit'])
                                <a class="font-medium text-brand-ink underline" href="{{ route('guru.diniyyah-scores.edit', $issue['set']) }}">Buka penilaian {{ $issue['set']->title }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($enrollments->isEmpty() && $sets->isNotEmpty() && $diniyyahIssues->isEmpty())
                <p class="text-theme-sm text-muted">Kelengkapan dapat diperiksa setelah ada santri aktif.</p>
            @endif
        @endif
    </section>

    <section class="card-lg space-y-3 p-4 sm:p-5" aria-labelledby="tahfidz-progress">
        <h2 id="tahfidz-progress" class="ui-card-title text-heading">Nilai Tahfidz Rapor</h2>
        <ul class="divide-y divide-line text-theme-sm">
            <li class="flex justify-between gap-3 py-2"><span>Sudah diperiksa</span><strong>{{ $reviewedCount }}</strong></li>
            <li class="flex justify-between gap-3 py-2"><span>Siap diperiksa oleh Anda</span><strong>{{ $forReview->count() }}</strong></li>
            <li class="flex justify-between gap-3 py-2"><span>Menunggu guru Tahfidz</span><strong>{{ $waitingTahfidz->count() }}</strong></li>
        </ul>
        @if ($waitingTahfidz->isNotEmpty())
            <details class="text-theme-sm">
                <summary class="text-brand-ink">Lihat santri yang nilainya belum dikirim</summary>
                <p class="mt-1 text-muted">{{ $waitingTahfidz->join(', ') }}</p>
            </details>
        @endif
        <a class="font-medium text-brand-ink underline" href="{{ $checkTahfidz }}">Lihat semua nilai Tahfidz</a>
    </section>
</div>

<div class="flex flex-wrap gap-2">
    <a class="btn btn-outline" href="{{ route('attendance.edit', $classroom) }}">Periksa presensi</a>
    @if ($snapshot && !$inputsReady)
        <a class="btn btn-outline" href="{{ route('diniyyah.ledger.show', $snapshot) }}">Lihat draf rekap</a>
    @endif
</div>
