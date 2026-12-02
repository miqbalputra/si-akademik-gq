@extends('pkbm.layout')

@section('title', 'Akses tutor')
@section('main-class', 'access-main')

@section('content')
    <section class="access-card" aria-labelledby="access-title">
        <h1 id="access-title">Akses tutor</h1>
        <p>Masukkan PIN yang diberikan admin sekolah untuk melihat nilai kelas pada tautan ini.</p>

        <form method="POST" action="{{ route('pkbm.unlock', $link) }}">
            @csrf
            <label for="pin">PIN akses</label>
            <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{8}"
                minlength="8" maxlength="8" autocomplete="off" required
                aria-describedby="pin-help{{ isset($pinError) ? ' pin-error' : '' }}"
                @if (isset($pinError)) aria-invalid="true" @endif>
            <p class="input-help" id="pin-help">8 angka</p>
            @isset($pinError)
                <p class="input-error" id="pin-error" role="alert">{{ $pinError }}</p>
            @endisset
            <button class="button button-primary" type="submit">Lihat mata pelajaran</button>
        </form>
    </section>
@endsection
