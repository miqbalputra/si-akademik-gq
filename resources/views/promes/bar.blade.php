@php($pct=round(100*$done/$max,1))
<div style="margin:8px 0;min-width:115px">
    {{ $title }} <strong>{{ $pct }}%</strong> · {{ $done }}/{{ $max }}
    <div class="track {{ $color }}"><i style="width:{{ $pct }}%"></i></div>
</div>
