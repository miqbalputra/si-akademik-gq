@if ($commit = config('release.commit'))
    <footer class="shrink-0 border-t border-gray-200 px-6 py-3 text-xs text-gray-600 dark:border-gray-800 dark:text-gray-400">
        <div class="flex items-center justify-between gap-2">
            <span>Versi #{{ config('release.version') }}</span>
            <a href="https://github.com/miqbalputra/si-akademik-gq/commit/{{ $commit }}"
               target="_blank" rel="noopener noreferrer" title="Lihat commit {{ $commit }} di GitHub"
               class="font-mono text-primary-700 underline underline-offset-2 dark:text-primary-400">
                {{ substr($commit, 0, 7) }}
            </a>
        </div>
        <time class="mt-1 block" datetime="{{ config('release.built_at') }}">
            Build {{ \Illuminate\Support\Carbon::parse(config('release.built_at'))->setTimezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH:mm') }} WIB
        </time>
    </footer>
@endif
