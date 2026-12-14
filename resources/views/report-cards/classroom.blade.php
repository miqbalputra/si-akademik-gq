@php
    $isHomeroom = app(\App\Services\DiniyyahLedgerAccess::class)->allows(auth()->user(), $snapshot->classroom_term_id);
    $canGenerate = $isHomeroom || auth()->user()->hasAnyRole(['admin', 'kabag_diniyyah']);
    $readyF4 = $readiness->filter(fn ($items) => count($items) === 0)->count();
    $incompleteF4 = $readiness->count() - $readyF4;
    $ledgerReady = !$ledgerRevisionPending && in_array($snapshot->status, ['locked', 'published'], true);
    $canPrintClass = $ledgerReady
        && $cards->isNotEmpty() && $missingCount === 0 && !$archiveIds && $incompleteF4 === 0;
@endphp
<x-layouts.portal title="Rapor {{ $snapshot->classroomTerm?->name }}" :portalLabel="$isHomeroom ? 'Portal Guru' : 'Portal Manajemen'" breadcrumb="Rapor / Daftar kelas">
    <div class="space-y-5">
        <header><h1 class="ui-page-title text-heading">Rapor {{ $snapshot->classroomTerm?->name }}</h1><p class="mt-2 text-muted">{{ $snapshot->academicTerm?->academicYear?->name }} · {{ $snapshot->academicTerm?->name }} · F4 / Folio 216 × 330 mm</p></header>
        @if(session('status'))<div class="inline-feedback inline-feedback-success" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="inline-feedback inline-feedback-error" role="alert">{{ $errors->first() }}</div>@endif
        @if($isHomeroom)
            <section class="card-lg space-y-3 p-4 sm:p-5">
                <h2 class="ui-card-title">Cara cetak rapor F4</h2>
                @include('partials.report-print-steps', ['step' => $ledgerRevisionPending ? 1 : (!$ledgerReady ? 2 : ($canPrintClass ? 4 : 3))])
                <p class="text-theme-sm text-muted">Untuk satu santri, pilih <strong>Tinjau rapor</strong> lalu <strong>Cetak F4</strong>. Untuk satu kelas, pilih <strong>Cetak seluruh kelas</strong> setelah semua rapor F4 siap.</p>
                <p class="text-theme-sm text-muted">Di pratinjau, klik <strong>Cetak / Simpan PDF</strong>. Pilih tujuan <strong>Simpan sebagai PDF</strong> atau pilih printer. Gunakan F4 (216 × 330 mm), skala 100%, tanpa header dan footer.</p>
            </section>
        @endif
        <section class="card-lg space-y-3 p-5" aria-labelledby="class-print">
            <h2 id="class-print" class="ui-card-title">{{ $canPrintClass ? 'Seluruh kelas siap cetak' : 'Kesiapan cetak kelas' }}</h2>
            <div class="flex flex-wrap gap-2">
                <span class="badge badge-green">{{ $readyF4 }} siap cetak F4</span>
                @if($incompleteF4)<span class="badge badge-amber">{{ $incompleteF4 }} perlu dilengkapi</span>@endif
                @if($missingCount)<span class="badge badge-amber">{{ $missingCount }} santri belum memiliki rapor</span>@endif
                @if($archiveIds)<span class="badge badge-blue">{{ count($archiveIds) }} arsip</span>@endif
            </div>
            @if($archiveIds)
                <p class="text-theme-sm text-muted">Karena ada rapor arsip, cetak seluruh kelas tidak tersedia. Buka setiap rapor untuk mencetaknya satu per satu.</p>
            @endif
            @if($incompleteF4)
                <p class="text-theme-sm text-muted">Pilih <strong>Tinjau rapor</strong> pada baris yang belum lengkap. Jika rapor terkunci atau tanggal rapor belum tersedia, hubungi Admin.</p>
            @endif
            <div class="flex flex-wrap gap-2">
                @if($isHomeroom)
                    <a class="btn btn-outline" href="{{ route('guru.report-workflow', ['classroom_term_id' => $snapshot->classroom_term_id]) }}">Alur Nilai &amp; Rapor</a>
                    <a class="btn btn-outline" href="{{ route('diniyyah.ledger.show', $snapshot) }}">Lihat leger</a>
                @endif
                @if($ledgerRevisionPending)
                    <p class="text-warning-ink">Ada revisi nilai. Kunci ulang leger Diniyyah sebelum mencetak rapor.</p>
                @elseif($ledgerReady)
                    @if($canGenerate && $missingCount > 0)
                    <form method="POST" action="{{ route('report-cards.generate', $snapshot) }}">@csrf<button class="btn btn-outline">Buat rapor yang belum ada</button></form>
                    @endif
                    @if($canPrintClass)
                        <a class="btn btn-primary" href="{{ route('report-cards.classroom.print', $snapshot) }}" target="_blank" rel="noopener">Cetak seluruh kelas</a>
                    @endif
                @else<p class="text-warning-ink">Kunci leger final untuk membuat rapor otomatis.</p>@endif
            </div>
            @if($cards->isNotEmpty() || $missingCount > 0)
                @include('report-cards.labels-link')
            @endif
            @if($canGenerate && $missingCount > 0 && $ledgerReady)
                <p class="text-theme-sm text-muted">Pilih <strong>Buat rapor yang belum ada</strong>. Rapor yang sudah ada tetap tersimpan tanpa perubahan.</p>
            @endif
        </section>
        @if($isHomeroom && $cards->contains(fn ($card) => $card->status !== 'published'))
            <p class="text-theme-sm text-muted">Admin atau Kabag Diniyyah mengunci dan menerbitkan rapor agar dapat dilihat wali santri.</p>
        @endif
        <div class="card-lg overflow-x-auto">
            <table class="w-full text-left"><thead><tr class="border-b border-line"><th class="p-4">Santri / NIS</th><th class="p-4">Status</th><th class="p-4">Kesiapan cetak</th><th class="p-4">Tindakan</th></tr></thead>
            <tbody>@forelse($cards as $card)
            @php $isArchive = in_array($card->id, $archiveIds, true); @endphp
            <tr class="border-b border-line">
                <td class="p-4 font-semibold">{{ $card->student?->name }}<span class="block text-muted text-sm">{{ $card->student?->nis }}</span></td>
                <td class="p-4">{{ \App\Support\UiLabel::statusLabel($card->status) }}</td>
                <td class="p-4">
                    @if($isArchive) <span class="badge badge-blue">Rapor arsip · cetak per santri</span>
                    @elseif($readiness[$card->id]) <span class="badge badge-amber">Belum lengkap</span><p class="mt-1 text-theme-sm">Lengkapi {{ implode(', ', $readiness[$card->id]) }}</p>
                    @else <span class="badge badge-green">Siap cetak F4</span>
                    @endif
                </td>
                <td class="p-4"><a class="btn btn-outline" href="{{ route('report-cards.show', $card) }}">{{ $isArchive ? 'Buka arsip' : 'Tinjau rapor' }}</a></td>
            </tr>@empty<tr><td colspan="4" class="p-6 text-muted">Belum ada rapor untuk kelas ini.</td></tr>@endforelse</tbody></table>
        </div>
    </div>
</x-layouts.portal>
