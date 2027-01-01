@props(['title', 'hint', 'enabled' => true])
@if($enabled)
<style>
.teach {min-width:0;container-type:inline-size;color:var(--ui-text);font-size:14px}
.teach :is(a,button,summary,input,textarea,select):focus-visible {outline:3px solid var(--ui-brand-ink);outline-offset:3px}
.teach-nav {display:grid;grid-template-columns:repeat(3,1fr);gap:4px;background:var(--ui-surface-muted);padding:5px;border:1px solid var(--ui-line);border-radius:15px;margin-bottom:22px}
.teach-nav a {display:flex;align-items:center;justify-content:center;gap:8px;color:var(--ui-text);min-height:44px;border-radius:10px;font-weight:500}
.teach-nav a:hover {background:var(--ui-surface-subtle)}
.teach-nav [aria-current] {background:var(--ui-surface);color:var(--ui-brand-ink);font-weight:600;box-shadow:0 1px 4px #10182820,inset 0 0 0 1px var(--ui-brand-line)}
.teach-nav svg,.teach .btn svg {width:19px;height:19px;flex:none}
.teach-top,.teach-tools {display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.teach-top {justify-content:space-between;margin-bottom:20px}
.teach-top>div:first-child {flex:1 1 210px}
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
.teach .teach-search {--fields:1;flex:1 1 300px;gap:8px}
.teach .library-tools {display:flex;gap:8px 20px;flex-wrap:wrap;align-items:center;padding:14px 16px}
.teach .library-tools .teach-tools {flex-wrap:wrap;gap:12px}
.teach .library-tools a {gap:6px;font-weight:500;color:var(--ui-brand-ink)}
.teach .library-tools a:hover {text-decoration:underline}
.teach .library-tools svg,.teach .day-step svg {width:18px;height:18px}
.teach .library-tools input {padding-left:40px}
.teach .library-tools label {position:relative}
.teach .library-tools label svg {position:absolute;top:14px;left:12px;color:var(--ui-muted)}
.teach .library-title {display:flex;align-items:center;gap:10px;font-size:16px;font-weight:600;color:var(--ui-heading);margin-bottom:12px}
.teach .library-title span {background:var(--ui-brand-soft);color:var(--ui-brand-ink);font-size:13px;padding:3px 10px;border-radius:18px}
.teach .class-options {display:flex;flex-wrap:wrap;gap:8px}
.teach .class-options legend {margin-bottom:7px;font-weight:500}
.teach .teach-filter .class-choice {display:flex;align-items:center;padding:10px 12px;min-height:46px;border:1px solid var(--ui-line-strong);border-radius:10px;cursor:pointer;overflow-wrap:anywhere}
.teach .class-choice:has(:checked) {border-color:var(--ui-brand-ink);color:var(--ui-brand-ink);background:var(--ui-brand-soft)}
.teach .teach-filter .class-choice input {appearance:auto;min-height:0;width:17px;height:17px;padding:0;accent-color:var(--ui-brand-ink);flex:none}
.teach .day-step {display:grid;grid-template-columns:44px minmax(0,1fr) 44px;gap:6px}
.teach .day-step button {padding:0}
.teach .day-field {display:grid;gap:7px;min-width:0}
.teach .day-field label {display:flex;justify-content:space-between}
.teach .day-field label span {color:var(--ui-brand-ink)}
.teach .journal-filter {grid-template-columns:minmax(0,1fr) minmax(275px,.8fr) auto}
.teach .journal-guide {display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;color:var(--ui-muted);padding:8px 0}
.teach .journal-guide span {display:flex;align-items:center;gap:7px}
.teach .journal-guide b {display:grid;place-items:center;width:26px;height:26px;background:var(--ui-surface-muted);border-radius:50%;font-size:13px}
.teach .journal-guide span:first-child b {background:var(--ui-brand-soft);color:var(--ui-brand-ink)}
.teach .pm .week-progress {display:flex;align-items:center;flex-wrap:wrap;gap:8px 14px;padding:10px 14px;background:var(--ui-surface-subtle);border-radius:12px;margin-bottom:16px}
.teach .week-progress progress {flex:1;min-width:80px;height:8px;appearance:none;background:var(--ui-line);border:0;border-radius:8px;overflow:hidden}
.teach .week-progress progress::-webkit-progress-bar {background:var(--ui-line)}
.teach .week-progress progress::-webkit-progress-value {background:var(--ui-brand-ink);border-radius:8px}
.teach .week-progress progress::-moz-progress-bar {background:var(--ui-brand-ink);border-radius:8px}
.teach .pm .week-progress[hidden] {display:none}
.teach .pm .week-progress button.secondary {background:transparent;border:0;color:var(--ui-brand-ink);padding:4px 0}
.teach .pm .week-progress button[hidden] {display:none}
.teach .pm .week.complete strong {color:var(--ui-success-ink)}
.teach .pm .week.complete strong::before {content:'✓ '}
.teach .pm .teach-save {box-shadow:0 -6px 14px -12px #10182850}
.teach .pm .teach-save button {line-height:1.3}
.teach .pm summary {list-style:none;display:flex;align-items:center;justify-content:space-between;gap:8px}
.teach .pm summary::-webkit-details-marker {display:none}
.teach .pm summary::after {content:'';width:8px;height:8px;border:solid currentColor;border-width:0 2px 2px 0;transform:rotate(45deg);margin:0 5px 3px;flex:none}
.teach .pm details[open]>summary::after {transform:rotate(225deg);margin-bottom:-3px}
@container (max-width:520px) {
    .teach .journal-guide {align-items:start;flex-direction:column;gap:15px;padding:12px 6px}
    .teach .library-tools .teach-tools {width:100%;justify-content:space-between}
    .teach .library-tools {padding-bottom:6px}
    .teach .week-progress button {width:100%;text-align:left}
    .teach .teach-top {display:grid;grid-template-columns:1fr auto;gap:10px;align-items:center}
    .teach .teach-top>div:first-child {display:contents}
    .teach .teach-top p {grid-row:2;grid-column:1/-1}
    .teach .teach-top .btn {padding:8px 12px}
    .teach .teach-top h2.teach-title {margin:0;font-size:19px;grid-column:1/-1}
    .teach .teach-top:has(.btn) h2.teach-title {grid-column:1}
    .teach .long-action {display:none}
    .teach .class-choice {flex:1 1 140px}
}
@container (max-width:360px) {
    .teach .day-step {grid-template-columns:44px minmax(0,1fr) 44px;gap:4px}
    .teach .teach-filter .day-step input {padding-inline:4px;font-size:14px}
    .teach .teach-top .btn {font-size:13px;padding:8px}
}
.teach .teach-filter .btn {align-self:end}
.teach .teach-list td {overflow-wrap:anywhere}
.teach .teach-list tr:hover {background:var(--ui-surface-subtle)}
@container (max-width:760px) {
    .teach .teach-filter,.teach .pm .week {grid-template-columns:1fr;gap:12px}
    .teach .teach-filter :is(input,select),.teach .pm :is(textarea,select),.teach .form-input {font-size:16px}
    .teach .teach-box,.teach .pm article,.teach .pm section {padding:16px}
    .teach .teach-list :is(table,tbody,tr,td) {display:block;width:100%;min-width:0}
    .teach .teach-list thead {position:absolute;clip-path:inset(50%);width:1px;height:1px;overflow:hidden}
    .teach .teach-list tr {display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:2px 8px;padding:16px}
    .teach .teach-list td:nth-child(2) {grid-column:1/-1}
    .teach .teach-list td:nth-child(2) span {display:inline;font-size:13px}
    .teach .teach-list td:nth-child(2) span::before {content:' · '}
    .teach .teach-list td:nth-child(3) {grid-row:1;grid-column:2;justify-self:end}
    .teach .teach-list td:nth-child(4) {font-size:12px;color:var(--ui-muted)}
    .teach .teach-list td:nth-child(5) {justify-self:end;min-width:96px}
    .teach .teach-list td {padding:4px 0}
    .teach .teach-list td[data-label] {display:flex;flex-wrap:wrap;gap:4px}
    .teach .teach-list td[data-label="Diperbarui"]::before {content:attr(data-label);color:var(--ui-muted)}
    .teach .teach-list td .btn {width:100%;padding:8px 12px;color:var(--ui-brand-ink);border-color:var(--ui-brand-line)}
    .teach .teach-list td:first-child {font-size:17px}
}
@container (max-width:520px) {
    .teach-nav {gap:2px;margin-bottom:16px}
    .teach-nav a {flex:1;padding-inline:0;gap:5px}
    .teach .pm .line :is(button,a.btn) {width:100%}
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
