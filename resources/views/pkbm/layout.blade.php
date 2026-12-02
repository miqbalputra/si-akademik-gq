<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · PKBM Tunas Ilmu</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('fonts/outfit/outfit.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pkbm-grade-portal.css') }}">
    @isset($classroom)
        <script src="{{ asset('js/pkbm-grade-portal.js') }}" defer></script>
    @endisset
</head>
<body>
    <header class="site-header">
        <div class="shell header-inner">
            <div class="brand">
                <strong>PKBM Tunas Ilmu</strong>
                <span>Portal Nilai Paket A</span>
            </div>
            @isset($classroom)
                <form method="POST" action="{{ route('pkbm.lock', $link) }}">
                    @csrf
                    <button class="button button-quiet" type="submit">Tutup akses</button>
                </form>
            @endisset
        </div>
    </header>
    <main class="shell @yield('main-class')">
        @yield('content')
        @isset($classroom)
            <p class="update-status" data-pkbm-status role="status"></p>
        @endisset
    </main>
</body>
</html>
