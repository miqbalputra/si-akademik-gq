<style>
    .report-path {display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1.6rem;list-style:none;padding:0}
    .report-path li {position:relative;display:flex;align-items:center;gap:.65rem;border:1px solid var(--ui-line);border-radius:.85rem;padding:.85rem;line-height:1.4;font-size:.9rem}
    .report-path li:not(:last-child)::after {content:"→";position:absolute;left:100%;width:1.6rem;text-align:center;color:var(--ui-muted);font-size:1.2rem}
    .report-path b {display:grid;place-items:center;width:2rem;height:2rem;flex:none;background:var(--ui-surface-muted);border-radius:50%}
    .report-path small {display:block;font-size:.78rem;color:var(--ui-muted)}
    .report-path .passed b {background:var(--ui-success-soft);color:var(--ui-success-ink)}
    .report-path [aria-current] {border-color:var(--ui-brand-ink);background:var(--ui-brand-soft)}
    .report-path [aria-current] b {background:#166534;color:white}
    .report-path [aria-current] small {color:var(--ui-brand-ink);font-weight:600}
    @media(max-width:1100px) {
        .report-path {grid-template-columns:1fr;gap:1.2rem}
        .report-path li {padding:.45rem .75rem}
        .report-path li:not(:last-child)::after {content:"↓";top:100%;left:.95rem;line-height:1.2rem}
        .report-path small {display:inline;margin-left:.6rem}
    }
</style>
<ol class="report-path" aria-label="Empat langkah cetak rapor">
    @foreach (['Cek nilai & presensi', 'Kunci rekap', 'Tinjau rapor', 'Cetak atau simpan PDF'] as $label)
        <li @class(['passed' => $loop->iteration < $step]) @if($loop->iteration === $step) aria-current="step" @endif>
            <b aria-hidden="true">{{ $loop->iteration < $step ? '✓' : $loop->iteration }}</b>
            <div><strong>{{ $label }}</strong><small>{{ $loop->iteration < $step ? 'Selesai' : ($loop->iteration === $step ? 'Anda di sini' : 'Berikutnya') }}</small></div>
        </li>
    @endforeach
</ol>
