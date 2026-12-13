@php
    $checkTahfidz = route('guru.tahfidz-report.monitor', $classroom);
    $ledgerIssue = $ledgerReadiness['blocking_reason'] ?? null;
    $ledgerReady = $snapshot && ($snapshot->snapshot_data['layout_version'] ?? '') === 'combined-v1' && !$ledgerIssue;
@endphp

<section class="card-lg space-y-3 p-4 sm:p-5" aria-labelledby="tahfidz-progress">
    <h2 id="tahfidz-progress" class="ui-card-title text-heading">Tahfidz dan persiapan rapor</h2>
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
    <div class="flex flex-wrap items-center gap-3">
        @if ($forReview->isNotEmpty())
            <a class="btn btn-primary" href="{{ route('guru.tahfidz-report.monitor', ['classroom' => $classroom, 'status' => 'review']) }}">Periksa Tahfidz {{ $forReview->count() }} santri</a>
        @else
            <a class="btn btn-outline" href="{{ $checkTahfidz }}">Lihat semua nilai Tahfidz</a>
        @endif
        <a class="btn btn-outline" href="{{ route('attendance.edit', $classroom) }}">Periksa presensi</a>
    </div>
    @if ($revisions->isEmpty() && $inputsReady)
        @if($ledgerIssue)<p class="text-theme-sm text-muted">{{ $ledgerIssue }}</p>@endif
        @if($ledgerReady)
            <a class="btn btn-outline" href="{{ route('diniyyah.ledger.show', $snapshot) }}">Tinjau rekap sebelum dikunci</a>
        @elseif ($snapshot?->supportsDraftSync())
            <a class="btn btn-outline" href="{{ route('diniyyah.ledger.show', $snapshot) }}">Buka dan tinjau rekap terbaru</a>
        @else
            <form method="POST" action="{{ route('diniyyah.ledger.generate', $classroom) }}">
                @csrf
                <button type="submit" class="btn btn-outline">{{ $snapshot ? 'Perbarui dan tinjau rekap' : 'Buat dan tinjau rekap' }}</button>
            </form>
        @endif
    @elseif($snapshot && $revisions->isEmpty())
        <a class="btn btn-outline" href="{{ route('diniyyah.ledger.show', $snapshot) }}">Lihat draf rekap</a>
    @endif
</section>
