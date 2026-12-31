@if($row['previous_term'] && ! $row['school_managed'])
    <p class="mb-2 text-theme-sm text-muted">
        {{ $row['previous_term'] }} · {{ $row['previous_role'] }}:
        <strong>{{ $row['previous_name'] ?? 'Belum tercatat' }}</strong>
        @if($row['previous_name'] && ! collect($row['teachers'])->contains('id', $row['previous_id']))
            <span> · Tidak tersedia untuk semester ini</span>
        @endif
    </p>
@endif
