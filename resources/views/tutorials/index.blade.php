<x-layouts.portal title="Pusat Tutorial Guru" :portalLabel="$admin ? 'Portal Manajemen' : 'Portal Guru'" breadcrumb="Tutorial">
    <div class="space-y-4">
        <header>
            <h1 class="ui-page-title text-heading">Pusat Tutorial Guru</h1>
            <p class="mt-2 text-theme-sm text-muted">{{ $admin ? 'Atur siapa yang dapat menonton setiap video di Portal Guru.' : 'Pilih panduan untuk menonton langkah-langkahnya.' }}</p>
        </header>
        @if(session('status'))
            <p role="status" class="rounded-xl bg-success-soft p-4 text-success-ink">{{ session('status') }}</p>
        @endif
        @if($admin)
            @include('tutorials.form', ['editing' => false])
        @endif
        @if($selected)
            <div class="grid items-start gap-4 lg:grid-cols-3">
                <section class="min-w-0 space-y-4 rounded-2xl border border-line bg-surface p-4 lg:col-span-2">
                    <h2 class="break-words text-lg font-semibold text-heading">{{ $selected->title }}</h2>
                    @if($admin)
                        <p class="text-theme-sm text-muted">Hak akses · {{ $audiences[$selected->audience] ?? 'Tidak tersedia' }}</p>
                    @endif
                    @if($preview)
                        <iframe style="width:100%;aspect-ratio:16/9;border:0;background:#111827" class="rounded-xl"
                            src="{{ $preview }}" title="{{ $selected->title }}" allowfullscreen></iframe>
                        <div class="flex flex-wrap items-center gap-3">
                            <a class="btn btn-primary" href="{{ $url }}" target="_blank" rel="noopener noreferrer">Buka di Drive ↗</a>
                            <p class="text-theme-sm text-muted">Video belum terbuka? Gunakan akun Google yang diberi akses.</p>
                        </div>
                    @endif
                    @if($admin)
                        @include('tutorials.form', ['editing' => true])
                    @endif
                </section>
                <nav class="min-w-0 rounded-2xl border border-line bg-surface p-4" aria-label="Daftar tutorial">
                    <h2 class="mb-3 font-semibold text-heading">Daftar tutorial ({{ $videos->count() }})</h2>
                    @foreach($videos as $video)
                        <a href="{{ route($admin ? 'admin.tutorials.index' : 'guru.tutorials.index', ['video' => $video->id]) }}"
                           @if($video->id === $selected->id) aria-current="page" @endif
                           class="flex items-start gap-3 rounded-xl p-3 text-theme-sm {{ $video->id === $selected->id ? 'bg-success-soft font-semibold text-success-ink' : 'text-heading hover:underline' }}">
                            <span aria-hidden="true">{{ $video->id === $selected->id ? '▶' : $loop->iteration }}</span>
                            <span class="min-w-0 break-words">{{ $video->title }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>
        @else
            <p class="rounded-2xl border border-line bg-surface p-5 text-muted">Belum ada video tutorial. {{ $admin ? 'Tambahkan video pertama melalui formulir di atas.' : 'Belum ada tutorial yang tersedia untuk akun Anda.' }}</p>
        @endif
    </div>
</x-layouts.portal>
