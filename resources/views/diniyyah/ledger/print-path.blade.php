@php
    $revisionPending = $revisions->isNotEmpty();
    $autoSync = !$revisionPending && $snapshot->supportsDraftSync();
    $needsScores = $live && ($live['incomplete']->isNotEmpty() || $live['columns']->isEmpty() || $live['enrollments']->isEmpty());
    $step = $revisionPending ? 1 : ($frozen ? 3 : (($blockingReason !== null || $needsScores) ? 1 : 2));
@endphp
<section class="card-lg space-y-4 p-4 sm:p-5" aria-labelledby="print-path-title">
    <h2 id="print-path-title" class="ui-card-title">Alur cetak rapor</h2>
    @include('partials.report-print-steps')
    @if (!$frozen && !$revisionPending && $snapshot->diniyyahIsLocked())
        <p class="inline-feedback inline-feedback-warning">Nilai Diniyyah sudah terkunci. Jika ada nilai yang salah, minta Admin membuka revisi Diniyyah untuk leger #{{ $snapshot->id }} sebelum mengunci rekap gabungan.</p>
    @endif
    @unless ($frozen || $revisionPending)
        @if ($syncError)
            <p role="alert" class="text-warning-ink">Sinkronisasi gagal. Draf sebelumnya tetap tersimpan. Periksa kendala di bawah.</p>
        @elseif ($autoSync)
            <p class="text-theme-sm text-muted" role="status" data-draft-changes="{{ route('diniyyah.ledger.changes', ['snapshot' => $snapshot, 'version' => $snapshot->reviewVersion()]) }}">Draf diperbarui otomatis. Periksa nilai dan presensi sebelum mengunci.</p>
        @endif
        <div id="ledger-completion">
            <div class="flex flex-wrap justify-between gap-2 text-theme-sm">
                <strong>Kelengkapan nilai santri {{ $readiness['percentage'] }}%</strong>
                <span>{{ $readiness['complete'] }} dari {{ $readiness['total'] }} santri lengkap.</span>
            </div>
            <progress class="mt-2 h-2 w-full accent-brand-600" max="100" value="{{ $readiness['percentage'] }}" aria-label="Kelengkapan nilai santri"></progress>
        </div>
    @endunless
    <div class="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4" id="ledger-next">
        @if ($revisionPending)
            <div><strong>Revisi nilai masih dibuka</strong>
                @if ($canCorrectJuz)
                    <p class="text-theme-sm text-muted">Anda bisa mengedit Juz UAS Tahfidz di tabel santri. Setelah semua revisi selesai, pilih Kunci Ulang Leger Diniyyah.</p>
                @elseif ($frozen && $revisions->whereNull('assessment_set_id')->isNotEmpty() && !app(\App\Services\GradeInputAccess::class)->isOpen())
                    <p class="text-theme-sm text-muted">Revisi Tahfidz sudah dibuka untuk kelas ini. Admin masih menutup input nilai secara umum sehingga Juz UAS Tahfidz belum bisa diedit.</p>
                @else
                    <p class="text-theme-sm text-muted">Tunggu guru selesai memperbaiki nilai. Periksa hasilnya di bawah, lalu pilih Kunci Ulang Leger Diniyyah.</p>
                @endif
            </div>
        @elseif ($frozen)
            <div><strong>Rekap sudah dikunci</strong>
                <p class="text-theme-sm text-muted">Buka daftar rapor. Pilih Tinjau rapor untuk memeriksa pelengkap setiap santri sebelum mencetak.</p>
            </div>
            <a href="{{ route('report-cards.classroom', $snapshot) }}" class="btn btn-primary">Lanjut ke rapor kelas</a>
        @elseif ($step === 2)
            <div><strong>{{ $snapshot->diniyyahIsLocked() ? 'Rekap gabungan siap dikunci' : 'Leger siap dikunci' }}</strong>
                <p class="text-theme-sm text-muted">Cek <a class="underline" href="#ledger-table-heading">nilai dan presensi</a> untuk terakhir kali. Setelah dikunci, perubahan nilai perlu melalui revisi.</p>
                @if ($combined)<p class="text-theme-sm text-muted">Tombol ini mengunci rekap Diniyyah dan Tahfidz sekaligus membuat rapor yang belum ada. Rapor lama tetap tersimpan.</p>@endif
            </div>
            <form method="POST" action="{{ route('diniyyah.ledger.lock', $snapshot) }}"
                onsubmit="return window.confirm('{{ $combined ? 'Nilai dan presensi sudah benar? Rekap akan dikunci dan rapor yang belum ada akan dibuat. Pilih Batal untuk memeriksa kembali.' : 'Kunci leger final kelas ini?' }}')">
                @csrf
                <input type="hidden" name="review_version" value="{{ $snapshot->reviewVersion() }}">
                <button class="btn btn-primary" aria-describedby="ledger-completion">{{ $combined ? 'Kunci rekap dan buat rapor' : 'Kunci leger final' }}</button>
            </form>
        @else
            <div><strong>Periksa rekap sebelum mengunci</strong>
                @if ($needsScores)<p class="text-theme-sm text-warning-ink">Periksa kelengkapan per mapel Diniyyah di bawah dan hubungi guru yang bersangkutan.</p>@endif
                @if ($blockingReason)<p class="text-theme-sm text-warning-ink">{{ $blockingReason }}</p>@endif
            </div>
            @if ($issues->isNotEmpty())
                <a class="btn btn-primary" href="#ledger-issues-heading">Lihat kendala</a>
            @endif
        @endif
    </div>
    @if ($step === 1 && !$revisionPending && $live && !$needsScores)
        <p class="text-theme-sm text-muted">Masih menunggu Tahfidz? Jika perlu mengunci nilai Diniyyah lebih dulu, buka <strong>Alur Nilai &amp; Rapor</strong>. Jika semua data sudah siap saat diperiksa, sistem juga akan membuat rapor.</p>
    @endif
    <div class="flex flex-wrap items-center gap-4 text-theme-sm text-brand-ink">
        @if (!$frozen && !$revisionPending)
            <details>
                <summary class="cursor-pointer">{{ $autoSync ? 'Data belum sesuai?' : 'Perbarui rekap' }}</summary>
                <form method="POST" action="{{ route('diniyyah.ledger.generate', $snapshot->classroom_term_id) }}" class="mt-2">
                    @csrf
                    <button class="btn btn-outline">Segarkan draf leger</button>
                </form>
            </details>
        @endif
        <a class="underline" href="{{ route('guru.tahfidz-report.monitor', $snapshot->classroom_term_id) }}">Periksa nilai Tahfidz</a>
        <a class="underline" href="{{ route('guru.report-workflow', ['classroom_term_id' => $snapshot->classroom_term_id]) }}">Alur Nilai &amp; Rapor</a>
    </div>
</section>
