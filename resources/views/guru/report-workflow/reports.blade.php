@php
    $actionableReport = $reportIssues->first(fn ($issue) => $issue['card']->status === 'draft' && array_diff($issue['reasons'], ['Tanggal rapor']));
    $waitingForDate = $reportIssues->contains(fn ($issue) => in_array('Tanggal rapor', $issue['reasons'], true));
    $totalF4 = $readyCount + $reportIssues->count();
@endphp

<section class="card-lg space-y-3 border-brand-line p-4 sm:p-5" aria-labelledby="next-report-action">
    <p class="text-theme-sm font-medium text-brand-ink">Langkah berikutnya</p>
    @if ($missingReports->isNotEmpty())
        <h2 id="next-report-action" class="ui-card-title text-heading">Buat rapor yang belum ada</h2>
        <p class="text-theme-sm text-muted">{{ $missingReports->count() }} santri belum memiliki rapor. Buka daftar rapor kelas untuk membuatnya.</p>
        <a class="btn btn-primary w-full sm:w-auto" href="{{ route('report-cards.classroom', $snapshot) }}">Buka rapor kelas</a>
    @elseif ($canDownloadClass)
        <h2 id="next-report-action" class="ui-card-title text-heading">Rapor kelas siap cetak</h2>
        <p class="text-theme-sm text-muted">{{ $readyCount }} rapor siap dicetak pada kertas F4. Untuk menyimpan satu file, klik <strong>Cetak / Simpan PDF</strong> di pratinjau, lalu pilih <strong>Simpan sebagai PDF</strong>.</p>
        <a class="btn btn-primary w-full sm:w-auto" href="{{ route('report-cards.classroom.print', $snapshot) }}" target="_blank" rel="noopener">Cetak seluruh kelas</a>
    @elseif ($actionableReport)
        <h2 id="next-report-action" class="ui-card-title text-heading">Lengkapi rapor</h2>
        <p class="text-theme-sm text-muted">{{ $reportIssues->count() }} rapor F4 masih perlu dilengkapi. Lihat nama santri dan alasan di bawah.</p>
        <a class="btn btn-primary w-full sm:w-auto" href="{{ route('report-cards.show', $actionableReport['card']) }}">Tinjau rapor {{ $actionableReport['card']->student?->name }}</a>
    @elseif ($waitingForDate)
        <h2 id="next-report-action" class="ui-card-title text-heading">Menunggu tanggal rapor</h2>
        <p class="text-theme-sm text-muted">Hubungi Admin untuk memeriksa tanggal rapor periode ini.</p>
    @elseif ($reportIssues->isNotEmpty())
        <h2 id="next-report-action" class="ui-card-title text-heading">Periksa kendala cetak</h2>
        <p class="text-theme-sm text-muted">Hubungi Admin atau Kabag Diniyyah jika rapor yang perlu dilengkapi sudah terkunci.</p>
        <a class="btn btn-primary w-full sm:w-auto" href="{{ route('report-cards.classroom', $snapshot) }}">Buka rapor kelas</a>
    @elseif ($archiveReports->isNotEmpty())
        <h2 id="next-report-action" class="ui-card-title text-heading">Buka rapor arsip</h2>
        <p class="text-theme-sm text-muted">Rapor arsip dapat dibuka dan dicetak per santri dari daftar rapor kelas.</p>
        <a class="btn btn-primary w-full sm:w-auto" href="{{ route('report-cards.classroom', $snapshot) }}">Buka daftar rapor</a>
    @else
        <h2 id="next-report-action" class="ui-card-title text-heading">Belum ada rapor yang bisa dicetak</h2>
        <p class="text-theme-sm text-muted">Minta Admin memeriksa daftar santri dan rekap kelas ini.</p>
    @endif
    @if ($cards->isNotEmpty() || $missingReports->isNotEmpty())
        @include('report-cards.labels-link')
    @endif
</section>

<section class="card-lg space-y-3 p-4 sm:p-5" aria-labelledby="print-progress">
    <h2 id="print-progress" class="ui-card-title text-heading">Kesiapan cetak</h2>
    @if ($totalF4 > 0)
        <p class="text-theme-sm text-muted">{{ $readyCount }} dari {{ $totalF4 }} rapor F4 siap cetak.</p>
    @endif
    @if ($missingReports->isNotEmpty())
        <details class="text-theme-sm">
            <summary class="font-medium text-brand-ink">{{ $missingReports->count() }} santri belum memiliki rapor</summary>
            <p class="mt-1 text-muted">{{ $missingReports->join(', ') }}</p>
        </details>
    @endif
    @if ($reportIssues->isNotEmpty())
        <ul class="divide-y divide-line text-theme-sm">
            @foreach ($reportIssues as $issue)
                <li class="space-y-1 py-2">
                    <a class="font-medium text-brand-ink underline" href="{{ route('report-cards.show', $issue['card']) }}">{{ $issue['card']->student?->name }}</a>
                    <p class="text-muted">{{ implode(' · ', $issue['reasons']) }}</p>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($archiveReports->isNotEmpty())
        <details class="text-theme-sm">
            <summary class="font-medium text-brand-ink">{{ $archiveReports->count() }} rapor arsip</summary>
            <ul class="mt-2 space-y-2">
                @foreach ($archiveReports as $card)
                    <li><a class="text-brand-ink underline" href="{{ route('report-cards.show', $card) }}">{{ $card->student?->name }}</a></li>
                @endforeach
            </ul>
        </details>
    @endif
    @if ($totalF4 === 0 && $missingReports->isEmpty() && $archiveReports->isEmpty())
        <p class="text-theme-sm text-muted">Belum ada rapor santri aktif pada rekap kelas ini.</p>
    @endif
</section>

@if ($cards->isNotEmpty())
    <p class="text-theme-sm text-muted">Penerbitan ke wali santri · {{ $unpublished ? $unpublished.' rapor belum terbit. Penerbitan dilakukan Admin atau Kabag Diniyyah.' : 'Semua rapor kelas sudah terbit.' }}</p>
@endif
<div class="flex flex-wrap gap-2">
    @if ($canDownloadClass)
        <a class="btn btn-outline" href="{{ route('report-cards.classroom', $snapshot) }}">Lihat daftar rapor</a>
    @endif
    <a class="btn btn-outline" href="{{ route('diniyyah.ledger.show', $snapshot) }}">Lihat rekap final</a>
</div>
