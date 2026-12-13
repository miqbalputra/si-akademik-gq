<section class="card-lg space-y-3 p-4 sm:p-5" aria-labelledby="print-guide">
    <h2 id="print-guide" class="ui-card-title">Cara cetak rapor F4</h2>
    <ol class="grid gap-4 md:grid-cols-3">
        @foreach ([
            ['Periksa kelas', 'Pastikan kelas dan semester sesuai. Rapor dibuat otomatis setelah leger final dikunci.', 'M5 3h14v18H5z M8 8h8 M8 12h5 M8 16h3'],
            ['Tinjau rapor', 'Buka rapor santri, cek pelengkap, lalu pilih Simpan draf rapor jika ada perubahan.', 'M4 12l5 5L20 6'],
            ['Pilih cara cetak', 'Pilih Cetak F4 untuk satu santri atau Cetak seluruh kelas jika semua rapor F4 siap dan tidak ada arsip.', 'M6 9V3h12v6 M6 17H3V9h18v8h-3 M6 14h12v7H6z M17 11.5h1'],
        ] as [$title, $hint, $path])
            <li class="flex items-start gap-3">
                <span class="badge badge-blue shrink-0" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="{{ $path }}"/></svg>
                </span>
                <div>
                    <p class="font-semibold text-heading">{{ $loop->iteration }}. {{ $title }}</p>
                    <p class="mt-1 text-theme-sm text-muted">{{ $hint }}</p>
                </div>
            </li>
        @endforeach
    </ol>
    <p class="border-t border-line pt-3 text-theme-sm text-muted">Di tab pratinjau, pilih <strong>Cetak / Simpan PDF</strong>. Gunakan F4 / Folio (216 × 330 mm), skala 100%, dan matikan header serta footer browser.</p>
</section>
