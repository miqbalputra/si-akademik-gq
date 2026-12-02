@extends('pkbm.layout')

@section('title', 'Rincian nilai')

@section('content')
    <div data-pkbm-content>
        <a class="back-link" href="{{ route('pkbm.entry', $link) }}">← Daftar mata pelajaran</a>
        <section class="page-intro" aria-labelledby="grade-title">
            <div class="scope">{{ $classroom->name }} · {{ $classroom->academicTerm->kkm_label }}</div>
            <h1 id="grade-title">{{ $classSubject->subject->name }}</h1>
            <p>Akses hanya baca. Nilai dicek otomatis setiap 30 detik saat halaman terbuka.</p>
        </section>

        @if ($enrollments->isEmpty())
            <p class="empty">Belum ada santri aktif di kelas ini.</p>
        @elseif ($assessments->isEmpty())
            <p class="empty">Belum ada penilaian untuk mata pelajaran ini.</p>
        @else
            @foreach ($assessments as $assessment)
                <section class="assessment">
                    <div class="assessment-heading">
                        <div>
                            <h2 id="assessment-{{ $loop->index }}">{{ $assessment['title'] }}</h2>
                            @if ($assessment['testedMaterial'])
                                <p>{{ $assessment['testedMaterial'] }}</p>
                            @endif
                        </div>
                        <span class="assessment-status {{ $assessment['validated'] ? 'validated' : '' }}">
                            {{ $assessment['validated'] ? 'Tervalidasi' : 'Belum tervalidasi' }}
                        </span>
                    </div>
                    <div class="table-scroll" tabindex="0" role="region" aria-labelledby="assessment-{{ $loop->index }}">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">No. absen</th>
                                    <th scope="col">Nama santri</th>
                                    <th class="final-score" scope="col">Nilai akhir</th>
                                    @foreach ($assessment['components'] as $component)
                                        <th scope="col">{{ $component->inputLabel() }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($enrollments as $enrollment)
                                    @php
                                        $scores = $assessment['scores']->get($enrollment->id);
                                        $result = $assessment['results']->get($enrollment->id);
                                    @endphp
                                    <tr>
                                        <td>{{ $enrollment->roll_number ?? '—' }}</td>
                                        <th scope="row">{{ $enrollment->student->name }}</th>
                                        <td class="final-score">{{ str_replace('.', ',', $result?->final_score ?? '—') }}</td>
                                        @foreach ($assessment['components'] as $component)
                                            <td>{{ str_replace('.', ',', $scores?->get($component->id)?->score ?? '—') }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
            <p class="table-note">Tanda — berarti nilai belum tersedia.</p>
        @endif
    </div>
@endsection
