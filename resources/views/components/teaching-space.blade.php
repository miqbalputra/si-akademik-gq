@props(['title', 'hint', 'enabled' => true])
@if($enabled)
<style>
.teach {min-width:0;container-type:inline-size;color:var(--ui-text);font-size:14px}
.teach :is(a,button,summary,input,textarea,select):focus-visible {outline:3px solid var(--ui-brand-ink);outline-offset:3px}
.teach-nav {display:flex;gap:24px;border-bottom:1px solid var(--ui-line);margin-bottom:22px}
.teach-nav a {display:flex;align-items:center;justify-content:center;gap:8px;color:var(--ui-muted);padding:10px 6px 14px;border-bottom:3px solid transparent;font-weight:500}
.teach-nav a:hover,.teach-nav [aria-current] {color:var(--ui-brand-ink);border-color:var(--color-brand-500)}
.teach-nav svg,.teach .btn svg {width:19px;height:19px;flex:none}
.teach-top,.teach-tools {display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.teach-top {justify-content:space-between;margin-bottom:20px}
.teach-top>div:first-child {flex:1 1 320px}
.teach h2.teach-title {font-size:21px;line-height:1.35;font-weight:600;color:var(--ui-heading);margin-bottom:5px}
.teach-top p,.teach-empty p {color:var(--ui-muted);line-height:1.6}
.teach .btn,.teach .pm button {min-height:44px;font-weight:600;cursor:pointer;text-align:center}
.teach :is(button,input,select):disabled {cursor:not-allowed}
.teach .btn-primary,.teach .pm button:not(.secondary) {background:var(--ui-brand-ink);border-color:transparent;color:var(--ui-surface)}
.teach .btn-primary:hover,.teach .pm button:not(.secondary):hover {filter:brightness(.9)}
.teach .teach-filter {display:grid;grid-template-columns:repeat(var(--fields,2),minmax(0,1fr)) auto;gap:16px;align-items:end}
.teach .teach-filter label {display:grid;gap:7px;font-weight:500;color:var(--ui-heading);min-width:0}
.teach .teach-filter :is(input,select),.teach .pm :is(textarea,select,input) {min-width:0;max-width:100%;width:100%;border:1px solid var(--ui-line-strong);background-color:var(--ui-surface);color:var(--ui-text);border-radius:10px;padding:10px 12px;font:inherit;font-weight:400;min-height:46px}
.teach .teach-filter select,.teach .pm select {padding-right:34px}
.teach .teach-filter .btn,.teach .teach-filter button {min-height:46px}
.teach .teach-box {background:var(--ui-surface);border:1px solid var(--ui-line);border-radius:16px;padding:20px;margin-bottom:20px}
.teach .teach-empty {text-align:center;padding:36px 18px}
.teach-empty strong {display:block;color:var(--ui-heading);font-size:17px;margin-bottom:6px}
.teach-empty svg {margin:0 auto 16px;width:56px;height:56px;padding:14px;border-radius:18px;background:var(--ui-brand-soft);color:var(--ui-brand-ink)}
.teach .teach-link {color:var(--ui-brand-ink);font-weight:600;text-decoration:underline;text-underline-offset:4px}
.teach .teach-tools a {display:inline-flex;align-items:center;min-height:44px}
.teach .teach-tools {gap:18px}
.teach .pm article {display:grid;grid-template-columns:minmax(0,1fr);gap:14px;padding:22px}
.teach .pm h2 {font-size:17px;color:var(--ui-heading)}
.teach .pm small {line-height:1.6;margin-top:5px}
.teach .pm summary {background:var(--ui-brand-soft);color:var(--ui-brand-ink);border-radius:10px;padding:13px 16px}
.teach .pm details[open]>summary {margin-bottom:16px}
.teach .pm .tag {background:var(--ui-brand-soft);color:var(--ui-brand-ink)}
.teach .pm button.secondary {color:var(--ui-text);background:var(--ui-surface);border:1px solid var(--ui-line-strong)}
.teach .pm .week {white-space:normal;gap:14px;padding:16px 0}
.teach .pm .week span {white-space:pre-line}
.teach .pm .week label {display:grid;gap:6px;font-weight:500}
.teach .pm .event {border-radius:9px;margin:6px 0;padding:12px}
.teach .pm .line {gap:12px}
.teach .pm .track i {background:var(--ui-brand-ink)}
.teach .pm .teach-import summary {background:var(--ui-surface-subtle);color:var(--ui-text);border:1px solid var(--ui-line)}
.teach .pm .teach-import label {flex:1 1 200px;min-width:0}
.teach .pm .teach-import input {margin-top:6px}
.teach .pm .teach-import input::file-selector-button {cursor:pointer;color:var(--ui-brand-ink);font-weight:600;margin-right:10px}
.teach .pm .teach-actions {padding-top:14px;border-top:1px solid var(--ui-line)}
.teach .pm .teach-actions .btn {margin:0}
.teach .pm .teach-filters summary {padding:10px 0;background:transparent;color:var(--ui-brand-ink)}
.teach .pm section:has(.teach-filters) {padding-block:5px}
.teach .pm .teach-filters[open] {padding-bottom:12px}
.teach .pm .teach-save {position:sticky;bottom:0;background:var(--ui-surface);border-top:1px solid var(--ui-line);padding:12px 0;z-index:2}
.teach .pm textarea {scroll-margin-block:150px}
.teach .pm .teach-filter {--fields:3}
.teach .pm .teach-filter select {width:100%}
.teach .teach-search {--fields:1}
.teach .teach-filter .btn {align-self:end}
.teach .teach-list td {overflow-wrap:anywhere}
.teach .teach-list tr:hover {background:var(--ui-surface-subtle)}
@container (max-width:760px) {
    .teach .teach-filter,.teach .pm .week {grid-template-columns:1fr;gap:12px}
    .teach .teach-filter :is(input,select),.teach .pm :is(textarea,select),.teach .form-input {font-size:16px}
    .teach .teach-box,.teach .pm article,.teach .pm section {padding:16px}
    .teach .teach-list :is(table,tbody,tr,td) {display:block;width:100%;min-width:0}
    .teach .teach-list thead {position:absolute;clip-path:inset(50%);width:1px;height:1px;overflow:hidden}
    .teach .teach-list tr {padding:16px}
    .teach .teach-list td {padding:4px 0}
    .teach .teach-list td[data-label] {display:flex;justify-content:space-between;gap:12px}
    .teach .teach-list td[data-label]::before {content:attr(data-label);color:var(--ui-muted)}
    .teach .teach-list td .btn {width:100%;margin-top:10px}
    .teach .teach-list td:first-child {font-size:17px}
}
@container (max-width:520px) {
    .teach-nav {gap:0;margin-bottom:18px}
    .teach-nav a {flex:1;padding-inline:0;gap:5px}
    .teach-top>.btn,.teach .pm .line :is(button,a.btn) {width:100%}
    .teach .teach-tools {justify-content:space-between}
    .teach .teach-empty {padding:26px 14px}
    .teach .pm .line.teach-save {gap:8px}
    .teach .pm .line.teach-save button {flex:1;padding:8px;font-size:13px}
    .teach .teach-search {grid-template-columns:minmax(0,1fr) auto;gap:8px}
}
</style>
<div class="teach">
    <nav class="teach-nav" aria-label="Perangkat pembelajaran">
        @foreach([
            ['guru.promes.index','Promes','M5 5h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM7 3v4m10-4v4M3 10h18M7 14h2m4 0h3m-9 3h2'],
            ['guru.rpp.index','RPP','M6 3h8l5 5v13H5V3h1Zm8 0v6h5M9 13h6m-6 4h4'],
            ['guru.diniyyah-journals.index','Jurnal','M12 6Q8 3 2 5v14q6-2 10 1 4-3 10-1V5q-6-2-10 1Zm0 0v14'],
        ] as [$route,$label,$path])
            <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}"/></svg>{{ $label }}
            </a>
        @endforeach
    </nav>
    <header class="teach-top">
        <div><h2 class="teach-title">{{ $title }}</h2><p>{{ $hint }}</p></div>
        {{ $actions ?? '' }}
    </header>
    {{ $slot }}
</div>
@else
    {{ $slot }}
@endif
