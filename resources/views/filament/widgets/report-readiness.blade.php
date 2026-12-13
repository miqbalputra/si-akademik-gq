<x-filament-widgets::widget>
    <x-filament::section heading="Kesiapan Cetak Rapor" icon="heroicon-o-printer">
        @if (!$term)
            <p>Belum ada periode aktif. Periksa pengaturan di Data Sekolah → Periode.</p>
        @elseif ($rows->isEmpty())
            <p>Belum ada kelas pada periode {{ $term->name }} {{ $term->academicYear?->name }}.</p>
        @else
            <style>
                .gq-print-summary, .gq-print-row { display:flex; gap:.75rem; align-items:center; flex-wrap:wrap; font-size:.875rem; }
                .gq-print-summary { justify-content:space-between; margin-bottom:.75rem }
                .gq-print-list { max-height:22rem; overflow:auto }
                .gq-print-row { border-top:1px solid #94a3b840; padding:.8rem .25rem }
                .gq-print-row div { flex:1 1 10rem; overflow-wrap:anywhere }
                .gq-print-row small { display:block; font-size:.8rem; opacity:.8; margin-top:.2rem }
                .gq-print-row span { border-radius:1rem; padding:.25rem .65rem; font-weight:600; font-size:.78rem }
                .gq-print-ok {background:#dcfce7;color:#166534}
                .gq-print-wait {background:#fef3c7;color:#92400e}
                .gq-print-row a { padding:.5rem; font-weight:600; text-decoration:underline; text-underline-offset:3px }
            </style>
            <div class="gq-print-summary">
                <strong>{{ $readyCount }} dari {{ $rows->count() }} kelas siap cetak · {{ $rows->count() - $readyCount }} belum siap</strong>
                <span>{{ $term->name }} · {{ $term->academicYear?->name }}</span>
            </div>
            <progress value="{{ $readyCount }}" max="{{ $rows->count() }}" aria-label="Jumlah kelas siap cetak" style="width:100%;height:.6rem;accent-color:#15803d"></progress>
            <p style="font-size:.85rem;margin:.5rem 0 1rem">Siap cetak berarti nilai Tahfidz dan Diniyyah lengkap, leger terkunci, dan rapor seluruh santri siap dicetak.</p>
            <ul class="gq-print-list">
                @foreach ($rows as $row)
                    <li class="gq-print-row">
                        <div>
                            <strong>{{ $row['name'] }}</strong>
                            <small>{{ $row['count'] }} santri @if (!$row['ready']) · Periksa {{ $row['topics'] }} @endif</small>
                        </div>
                        <span class="{{ $row['ready'] ? 'gq-print-ok' : 'gq-print-wait' }}">{{ $row['ready'] ? 'Siap cetak' : 'Belum siap' }}</span>
                        <a href="{{ route('admin.class-grade-readiness.index', ['academic_term_id' => $term->id, 'classroom_term_id' => $row['id']]) }}" aria-label="Detail {{ $row['name'] }}">Detail</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
