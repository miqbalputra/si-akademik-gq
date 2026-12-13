<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rapor {{ $pages[0]['student_name'] }}</title>
    <style>
        {{-- Fontsource 5.3.1, OFL fallbacks for systems without the workbook fonts. --}}
        @foreach(['ReportLatin' => 'carlito/files/carlito-latin', 'ReportArabic' => 'noto-sans-arabic/files/noto-sans-arabic-arabic'] as $family => $font)
            @foreach([400, 700] as $weight)
                @font-face {
                    font-family: '{{ $family }}';
                    font-weight: {{ $weight }};
                    src: url("data:font/woff2;base64,{{ base64_encode(file_get_contents(resource_path("fonts/{$font}-{$weight}-normal.woff2"))) }}") format('woff2');
                }
            @endforeach
        @endforeach
        @page { size: {{ $pages[0]['paper']['width_mm'] }}mm {{ $pages[0]['paper']['height_mm'] }}mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e5e7eb; font-family: Arial, sans-serif; }
        .toolbar { padding: 16px; background: white; color: #24354a; text-align: center; line-height: 1.5; font-size: 14px; }
        .toolbar button { padding: 12px 20px; cursor: pointer; background: #1554b7; color: white; border: none; border-radius: 8px; font-weight: bold; }
        .toolbar button:disabled { background: #58677a; cursor: default; }
        .toolbar span { display: block; margin-top: 8px; }
        .page { width: {{ $pages[0]['paper']['width_mm'] }}mm; height: {{ $pages[0]['paper']['height_mm'] }}mm; padding: {{ $pages[0]['paper']['top_mm'] }}mm {{ $pages[0]['paper']['margin_mm'] }}mm {{ $pages[0]['paper']['bottom_mm'] }}mm; background: white; margin: 16px auto; break-after: page; overflow: hidden; }
        .page:last-of-type { break-after: auto; }
        .canvas-frame { position: relative; margin: 0 auto; }
        .canvas { position: relative; transform-origin: top left; }
        .cell { position: absolute; display: flex; padding: 0 2px; line-height: 1.12; overflow: visible; }
        .cell.advice { line-height: 16px; }
        .cell.issue-date { padding-right: 0; }
        .cell > span { max-width: 100%; overflow-wrap: anywhere; }
        .cell.fit-width > span { max-width: none; flex: none; transform-origin: right center; }
        .cell.fit-width.center-label > span { transform-origin: center; }
        .picture { position: absolute; }
        @php
            $pictures = [];
            foreach ($pages as $reportPage) {
                foreach ($reportPage['images'] as $image) {
                    $pictures[$image['signature'] ? 'signature' : 'logo'] = $image['src'];
                }
            }
        @endphp
        @foreach($pictures as $type => $source)
            .picture-{{ $type }} { content: url("{{ $source }}"); }
        @endforeach
        @media print { body { background: white; print-color-adjust: exact; -webkit-print-color-adjust: exact; } .toolbar { display: none; } .page { margin: 0; } }
    </style>
</head>
<body>
    @unless($isPdf ?? false)
        <div class="toolbar">
            @php
                $missing = collect($pages)->flatMap(fn ($page) => $page['missing'])->unique();
            @endphp
            <p><strong>Pratinjau rapor F4</strong> · Periksa nama santri dan pastikan isi rapor tidak terpotong.</p>
            @if($missing->isNotEmpty())<p role="alert">Belum siap cetak: {{ $missing->join(', ') }}. Lengkapi di halaman rapor.</p>@endif
            <button onclick="window.print()" @disabled($missing->isNotEmpty())>Cetak / Simpan PDF</button>
            <span>F4 / Folio 8,5 × 13 inci (216 × 330 mm) · skala 100% · tanpa header/footer browser</span>
        </div>
    @endunless
    @foreach($pages as $page)
    <section class="page" aria-label="{{ $page['sheet'] }} — {{ $page['student_name'] }}">
        <div class="canvas-frame" style="width:{{ $page['width'] * $page['scale'] }}px;height:{{ $page['height'] * $page['scale'] }}px">
        <div class="canvas" style="width:{{ $page['width'] }}px;height:{{ $page['height'] }}px;transform:scale({{ $page['scale'] }})">
            @foreach($page['cells'] as $cell)
                @php
                    $justify = match($cell['align']) { 'center' => 'center', 'right' => 'flex-end', default => 'flex-start' };
                    $align = match($cell['vertical']) { 'center' => 'center', 'top' => 'flex-start', default => 'flex-end' };
                @endphp
                <div @class(['cell', 'fit-width' => $cell['fit_width'] ?? false, 'center-label' => $cell['align'] === 'center', 'advice' => $cell['is_advice'] ?? false, 'issue-date' => $cell['is_issue_date'] ?? false]) style="left:{{ $cell['x'] }}px;top:{{ $cell['y'] }}px;width:{{ $cell['width'] }}px;height:{{ $cell['height'] }}px;font-family:'{{ $cell['font'] }}',ReportLatin,ReportArabic,sans-serif;font-size:{{ $cell['size'] }}pt;font-weight:{{ $cell['bold'] ? 700 : 400 }};font-style:{{ $cell['italic'] ? 'italic' : 'normal' }};color:#{{ $cell['color'] }};justify-content:{{ $justify }};align-items:{{ $align }};text-align:{{ $cell['align'] === 'general' ? 'left' : $cell['align'] }};white-space:{{ $cell['wrap'] ? 'pre-line' : 'nowrap' }};{{ $cell['fill'] ? 'background:#'.$cell['fill'].';' : '' }}@foreach($cell['borders'] as $side => $thickness){{ $thickness ? 'border-'.$side.':'.$thickness.'px '.($thickness === 3 ? 'double' : 'solid').' #000;' : '' }}@endforeach"><span>{{ $cell['text'] }}</span></div>
            @endforeach
            @foreach($page['images'] as $img)
                <img class="picture picture-{{ $img['signature'] ? 'signature' : 'logo' }}" alt="" style="left:{{ $img['x'] }}px;top:{{ $img['y'] }}px;width:{{ $img['width'] }}px;height:{{ $img['height'] }}px;object-fit:contain">
            @endforeach
        </div>
        </div>
    </section>
    @endforeach
    <script>
        // Keep the Excel point size. Only compress text that exceeds its own column.
        function fitReportLabels() {
            const labels = document.querySelectorAll('.fit-width > span');
            const ratios = Array.from(labels, label => {
                const cell = label.parentElement;
                const padding = cell.classList.contains('center-label') ? 30 : 4;
                return Math.min(1, (cell.clientWidth - padding) / Math.max(1, label.offsetWidth));
            });
            labels.forEach((label, index) => label.style.transform = 'scaleX(' + ratios[index] + ')');
        }
        document.fonts.ready.then(fitReportLabels);
        window.addEventListener('beforeprint', fitReportLabels);
    </script>
</body>
</html>
