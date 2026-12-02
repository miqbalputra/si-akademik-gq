@extends('pkbm.layout')

@section('title', 'Mata pelajaran')

@section('content')
    <div data-pkbm-content>
        <section class="page-intro" aria-labelledby="subject-list-title">
            <div class="scope">{{ $classroom->name }} · {{ $classroom->academicTerm->kkm_label }}</div>
            <h1 id="subject-list-title">Pilih mata pelajaran</h1>
            <p>Buka mata pelajaran untuk melihat rincian nilai santri.</p>
        </section>

        @if ($subjects->isEmpty())
            <p class="empty">Belum ada mata pelajaran yang tersedia untuk tautan ini.</p>
        @else
            <ul class="subject-list">
                @foreach ($subjects as $subject)
                    <li>
                        <a class="subject-link" href="{{ route('pkbm.grades', [$link, $subject->id]) }}">
                            {{ $subject->subject->name }}
                            <span aria-hidden="true">→</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
