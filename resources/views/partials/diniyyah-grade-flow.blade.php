<ol aria-label="Alur nilai Diniyyah" class="flex flex-col gap-2 sm:flex-row sm:items-center">
    @foreach ($steps as $step)
        <li class="flex items-center gap-2">
            @unless ($loop->first)<span aria-hidden="true" class="text-brand-ink">→</span>@endunless
            <span class="rounded-lg border border-line bg-surface-subtle px-3 py-2 text-theme-sm font-medium text-heading">{{ $step }}</span>
        </li>
    @endforeach
</ol>
