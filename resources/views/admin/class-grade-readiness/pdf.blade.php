<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Checklist Kelengkapan Nilai dan Rapor - {{ $report['classroomName'] }}</title>
    <style>
        @page { margin: 32pt 37pt 45pt; }
        body { color: #112922; font: 10pt/1.42 "DejaVu Sans", sans-serif; }
        h1 { color: #104d3b; font-size: 22pt; line-height: 1.15; margin: 0 0 9pt; }
        .report-header { background: #ebf7f1; border-top: 5pt solid #196651; margin-bottom: 16pt; padding: 16pt 17pt; }
        .report-header p { margin: 2pt 0; }
        h2 { background: #ebf7f1; color: #104d3b; font-size: 12pt; margin: 14pt 0 8pt; padding: 5pt 8pt; page-break-after: avoid; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9pt; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border: 0.5pt solid #cbded6; padding: 5pt 6pt; vertical-align: top; overflow-wrap: break-word; }
        th { background: #f0f7f4; text-align: left; }
        thead th { padding-left: 4pt; padding-right: 4pt; white-space: nowrap; }
        tbody th { background: white; }
        .yes { color: #0a7243; }
        .no { color: #b7202a; }
        .mark { text-align: center; font-size: 14pt; font-weight: bold; }
        td div { margin: 0 0 3pt; }
    </style>
</head>
<body>
    <header class="report-header">
        <h1>Checklist Kelengkapan Nilai dan Rapor</h1>
        <p><strong>{{ $report['classroomName'] }} / {{ $report['term']->name }} {{ $report['term']->academicYear?->name }}</strong></p>
        <p>Wali kelas: {{ $report['homeroomNames'] }}</p>
        <p>Data per {{ $report['generatedAt'] }}</p>
    </header>
    <p><strong class="yes">✓</strong> Lengkap &nbsp;&nbsp; <strong class="no">×</strong> Perlu ditindaklanjuti</p>
    @foreach ($tables as $table)
        <h2>{{ $table['title'] }}</h2>
        <table>
            <thead>
                <tr>@foreach ($table['headings'] as $index => $heading)<th style="width: {{ round($table['widths'][$index] / 1084 * 100, 2) }}%">{{ $heading }}</th>@endforeach</tr>
            </thead>
            <tbody>
                @foreach ($table['rows'] as $row)
                    <tr>
                        <th scope="row">{{ $row[0] }}</th>
                        @foreach (array_slice($row, 1) as $value)
                            @if (is_bool($value))
                                <td class="mark {{ $value ? 'yes' : 'no' }}">{{ $value ? '✓' : '×' }}</td>
                            @else
                                <td>@forelse ($value as $detail)<div>{{ $detail }}</div>@empty — @endforelse</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</body>
</html>
