@php
    $columns = \App\Services\PromesMatrix::columns($p->calendar);
    $matrix = \App\Services\PromesMatrix::editorRows(\App\Services\PromesMatrix::rows($p));
    if ($review && isset($preview['matrix'])) {
        $matrix = \App\Services\PromesMatrix::editorRows($preview['matrix'], true);
    }
    if ($retry && is_array(old('matrix')) && old('matrix') && array_is_list(old('matrix'))) {
        $retryRows = [];
        foreach (old('matrix') as $line) {
            if (!is_array($line)) continue;
            $retryRows[] = (isset($line['start']) ? ['start'=>(bool)$line['start']] : []) + [
                'chapter'=>is_string($line['chapter'] ?? null) ? $line['chapter'] : '',
                'material'=>is_string($line['material'] ?? null) ? $line['material'] : '',
                'slots'=>is_array($line['slots'] ?? null) ? $line['slots'] : [],
            ];
        }
        if ($retryRows) $matrix = \App\Services\PromesMatrix::editorRows($retryRows);
    }
    $spans = \App\Services\PromesMatrix::spans($matrix);
@endphp
@once
<style>
.pm article,.pm article form,.pm article details{min-width:0;max-width:100%}
.pm .mx-scroll{max-height:64vh;overflow:auto;margin:12px 0 18px;border:1px solid #86a9ab;border-radius:10px;isolation:isolate}
.pm table.mx-grid{width:max-content;min-width:100%;border-collapse:separate;border-spacing:0;color:#19383a;background:white}
.pm .mx-grid :is(th,td){padding:0;border:0;border-bottom:1px solid #b6cccb;border-right:1px solid #b6cccb;vertical-align:middle;text-align:center}
.pm .mx-grid thead{position:sticky;top:0;z-index:4}
.pm .mx-grid th{background:#89ebda;color:#0b413e;height:32px;min-width:32px;font-weight:650}
.pm .mx-grid thead tr:first-child th{background:#1edac0}
.pm .mx-grid .mx-text{width:222px;min-width:222px;max-width:222px;position:sticky;left:144px;background:#fff;z-index:1;border-right:2px solid #709b98}
.pm .mx-grid .mx-bab{width:144px;min-width:144px;max-width:144px;position:sticky;left:0;background:#f2faf8;z-index:1}
.pm .mx-grid td:is(.mx-bab,.mx-text){text-align:left;white-space:pre-wrap;overflow-wrap:anywhere;padding:5px 7px}
.pm .mx-grid .mx-bab textarea{min-height:120px}
.pm .mx-grid td textarea{display:block;width:100%;background:#fff9d9;padding:6px;color:#173e40;border:1px solid #e5dba0;border-radius:5px;resize:vertical;line-height:1.4}
.pm .mx-grid .mx-special{background:#dfe5e6;vertical-align:top}
.pm .mx-grid .mx-exam{background:#fff179}
.pm .mx-grid td.mx-mark{height:42px;min-width:32px}
.pm .mx-grid td.mx-mark label{display:grid;place-items:center;position:relative;cursor:pointer;min-height:52px;height:100%}
.pm .mx-grid td.mx-mark input{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%;min-height:0;margin:0}
.pm .mx-grid td.mx-mark:focus-within{outline:3px solid #dd7100;outline-offset:-3px}
.pm .mx-grid .mx-mark:has(:checked),.pm .mx-grid .mx-on{background:#00685c;color:white;font-weight:bold}
.pm .mx-grid input:checked+span:after{content:"X"}
.pm .mx-grid tbody tr:hover .mx-mark:not(:has(:checked),.mx-on){background:#e1faf4}
.pm .mx-grid tr.mx-start td{border-top:2px solid #759c98}
.pm .mx-grid th.mx-covered{background:#00685c;color:white}
.pm .mx-grid th.mx-needed{background:#fbd899;color:#673500}

.pm .mx-months{display:flex;flex-wrap:wrap;gap:5px;margin-top:10px}
.pm .mx-months button{font-size:13px;padding:6px 10px;background:#e0f5f0;color:#06564b;border:1px solid #a5d8ce}
.pm .mx-months button:focus-visible{outline:2px solid #dd7100}
.pm .mx-grid td.mx-bab{vertical-align:top}
.pm .mx-grid .mx-bab textarea{position:sticky;top:72px}
@media(max-width:760px){
.pm .mx-grid .mx-bab{position:static;min-width:106px;width:106px}
.pm .mx-grid .mx-text{left:0;width:36vw;min-width:36vw;max-width:36vw}
.pm .mx-grid th,.pm .mx-grid td.mx-mark{min-width:44px}
}

.pm .mx-tools,.pm .mx-actions{display:flex;flex-wrap:wrap;gap:4px;align-items:center;justify-content:space-between;margin:5px 0}
.pm .mx-grid button[data-action]{background:transparent;color:#006257;font-weight:600;padding:5px 3px;font-size:12px;min-height:32px}
.pm .mx-grid button[data-action^="remove"]{color:#9d3126;margin-left:auto}
.pm .mx-grid button[data-action]:hover{background:#e3efed}
.pm .mx-grid .mx-bab textarea{min-height:60px;position:static}
.pm .mx-notice{margin:12px 0;padding:12px;border-radius:10px;background:#fff3d7;color:#744309;line-height:1.6}
.pm .mx-notice[hidden]{display:none}
.pm .mx-grid .mx-special span{writing-mode:horizontal-tb;text-orientation:mixed;display:block;white-space:normal;overflow-wrap:anywhere;max-width:34px;font-size:10px;position:sticky;top:70px;padding:6px 1px;line-height:1.25}
</style>
@endonce
@if($write)
    <p>Gunakan <b>＋ Tambah materi</b> untuk baris berikutnya atau <b>＋ Tambah BAB</b> untuk kelompok baru. Tandai <b>X</b> pada satu atau beberapa pekan untuk setiap materi. Klik kembali untuk menghapus tanda.</p>
    <small>Angka menunjukkan pekan dalam bulan. Geser tabel untuk melihat bulan berikutnya. Hapus baris yang tidak dipakai. Setiap pekan efektif perlu materi sebelum pengajuan.</small>
@endif
<div class="mx-months" aria-label="Lompat ke bulan">
    @foreach(array_unique(array_column($columns, 'month')) as $month)
        <button type="button">{{ $month }}</button>
    @endforeach
</div>
<div class="mx-scroll" role="region" aria-label="Kalender materi {{ $cs->subject->name }} Mustawa {{ $level }}" tabindex="0">
<table class="mx-grid">
    <thead>
        <tr>
            <th rowspan="2" class="mx-bab">Pokok materi / BAB</th>
            <th rowspan="2" class="mx-text">Materi</th>
            @foreach(array_count_values(array_column($columns,'month')) as $month=>$width)
                <th colspan="{{ $width }}" scope="colgroup">{{ $month }}</th>
            @endforeach
        </tr>
        <tr>
            @foreach($columns as $i=>$col)
                <th scope="col" title="{{ $p->calendar[$i]['label'] }}" @if(!$col['event']) data-week="{{ $i }}" @endif>{{ $col['number'] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
    @foreach($matrix as $j=>$line)
        <tr @class(['mx-start'=>isset($spans[$j])])>
            @if(isset($spans[$j]))
                <td class="mx-bab" rowspan="{{ $spans[$j] }}">@if($write)<textarea name="matrix[{{ $j }}][chapter]" maxlength="1000" placeholder="Nama BAB" aria-label="BAB mulai materi {{ $j+1 }}">{{ $line['chapter'] }}</textarea>@else{{ $line['chapter'] }}@endif</td>
            @endif
            <td class="mx-text">@if($write)<input type="hidden" name="matrix[{{ $j }}][start]" value="{{ isset($spans[$j]) ? 1 : 0 }}"><textarea name="matrix[{{ $j }}][material]" maxlength="1000" rows="2" placeholder="Materi {{ $j+1 }}" aria-label="Materi {{ $j+1 }}">{{ $line['material'] }}</textarea>@else{{ $line['material'] }}@endif</td>
            @foreach($columns as $i=>$col)
                @if($col['event'])
                    @if($j===0)
                        <td rowspan="{{ count($matrix) }}" @class(['mx-special','mx-exam'=>$col['exam']])><span>{{ $col['event'] }}</span></td>
                    @endif
                @else
                    @php($marked=in_array($i,$line['slots'] ?? []))
                    <td @class(['mx-mark','mx-on'=>!$write && $marked]) title="{{ $p->calendar[$i]['label'] }}">
                        @if($write)
                            <label><input type="checkbox" name="matrix[{{ $j }}][slots][]" value="{{ $i }}" aria-label="Materi {{ $j+1 }} · {{ $p->calendar[$i]['label'] }}" @checked($marked)><span aria-hidden="true"></span></label>
                        @elseif($marked)
                            X
                        @endif
                    </td>
                @endif
            @endforeach
        </tr>
    @endforeach
    </tbody>
</table>
</div>
<script>
(() => {
    const pane = document.currentScript.previousElementSibling;
    const headers = pane.querySelectorAll('[scope=colgroup]');
    const sticky = pane.querySelector('th.mx-text');
    pane.previousElementSibling.querySelectorAll('button').forEach((button, i) => {
        button.addEventListener('click', () => {
            const offset = sticky.offsetWidth + (getComputedStyle(sticky.previousElementSibling).position === 'sticky' ? sticky.previousElementSibling.offsetWidth : 0);
            pane.scrollLeft += headers[i].getBoundingClientRect().left - pane.getBoundingClientRect().left - offset - 1;
        });
    });
})();
</script>
@if($write)
<div class="mx-tools">
    <button type="button" data-add-chapter>＋ Tambah BAB</button>
</div>
<div class="mx-notice" role="status" aria-live="polite"></div>
<input type="hidden" name="matrix_end" value="1">
<script>
(() => {
    const editor = document.currentScript.closest('details');
    const form = editor.closest('form');
    const grid = editor.querySelector('.mx-grid');
    const body = grid.tBodies[0];
    const panel = editor.querySelector('.week-progress');
    const heads = [...grid.querySelectorAll('th[data-week]')];
    const progress = panel.querySelector('progress');
    const jump = panel.querySelector('button');
    const status = panel.querySelector('[role=status]');
    const notice = editor.querySelector('.mx-notice');
    const goal = editor.querySelector('[name=goal]');
    const addChapter = editor.querySelector('[data-add-chapter]');
    const prototype = body.rows[0].cloneNode(true);
    const material = row => row.querySelector('.mx-text textarea');
    const chapter = row => row.querySelector('.mx-bab textarea');
    const marks = row => [...row.querySelectorAll('input:checked')].map(el => Number(el.value));
    const groups = () => [...body.querySelectorAll('.mx-start')];
    const groupOf = row => groups().filter(r => r.sectionRowIndex <= row.sectionRowIndex).pop();
    const groupRows = first => [...body.rows].slice(first.sectionRowIndex, first.sectionRowIndex + first.cells[0].rowSpan);
    const special = [...body.rows[0].querySelectorAll('.mx-special')];
    const button = (label, action) => {
        const el = document.createElement('button');
        el.type = 'button';
        el.dataset.action = action;
        el.textContent = label;
        return el;
    };
    function renumber() {
        // The locked event columns belong to the first visible row, even after its removal.
        special.forEach(cell => cell.remove());
        const first = body.rows[0];
        special.forEach((cell,i) => {
            const index = [...prototype.cells].indexOf(prototype.querySelectorAll('.mx-special')[i]);
            cell.rowSpan = body.rows.length;
            first.insertBefore(cell,first.cells[index] || null);
        });
        let head, count = 0;
        for (const [i,row] of [...body.rows].entries()) {
            const bab = chapter(row);
            if (bab) {
                head = row;
                head.cells[0].rowSpan = 1;
                bab.placeholder = 'Nama BAB ' + (++count);
                bab.setAttribute('aria-label',bab.placeholder);
                bab.name = 'matrix['+i+'][chapter]';
                row.querySelector('[data-action="remove-bab"]')?.remove();
                const remove = button('Hapus BAB','remove-bab');
                remove.setAttribute('aria-label','Hapus BAB '+count);
                head.cells[0].append(remove);
            } else head.cells[0].rowSpan++;
            const field = material(row);
            const boundary = row.querySelector('input[type=hidden]');
            boundary.name = 'matrix['+i+'][start]';
            boundary.value = bab ? '1' : '0';
            field.name = 'matrix['+i+'][material]';
            field.placeholder = 'Materi '+(i+1);
            field.setAttribute('aria-label',field.placeholder);
            row.querySelectorAll('.mx-mark input').forEach(el => {
                el.name = 'matrix['+i+'][slots][]';
                el.setAttribute('aria-label',field.placeholder+' · '+el.closest('td').title);
            });
            row.querySelector('.mx-actions')?.remove();
            const actions = document.createElement('div');
            actions.className = 'mx-actions';
            const remove = button('Hapus','remove');
            remove.setAttribute('aria-label','Hapus materi '+(i+1));
            actions.append(remove);
            if (!row.nextElementSibling || chapter(row.nextElementSibling)) {
                actions.prepend(button('＋ Tambah materi','add'));
            }
            field.after(actions);
        }
        update();
    }
    function insert(after, newGroup) {
        const row = prototype.cloneNode(true);
        row.querySelectorAll('.mx-special').forEach(el => el.remove());
        if (!newGroup) {
            row.cells[0].remove();
            row.classList.remove('mx-start');
        }
        row.querySelectorAll('textarea').forEach(el => { el.defaultValue = el.value = ''; });
        row.querySelectorAll('.mx-mark input').forEach(el => { el.defaultChecked = el.checked = false; });
        after.after(row);
        renumber();
        const field = newGroup ? chapter(row) : material(row);
        grid.parentElement.scrollLeft = 0;
        field.focus({preventScroll:true});
        field.scrollIntoView({block:'center',inline:'nearest'});
    }
    addChapter.onclick = () => insert(body.lastElementChild,true);
    body.addEventListener('click',event => {
        const control = event.target.closest('button[data-action]');
        if (!control) return;
        const row = control.closest('tr');
        if (control.dataset.action === 'add') return insert(row,false);
        const head = groupOf(row);
        const whole = control.dataset.action === 'remove-bab';
        const members = groupRows(head);
        const deleting = whole ? members : [row];
        const hasData = deleting.some(r => material(r).value.trim() || marks(r).length)
            || (whole && chapter(head).value.trim());
        if (hasData && !confirm(whole ? 'Hapus BAB ini beserta semua materi dan tanda X di dalamnya?' : 'Hapus materi ini beserta tanda X miliknya?')) return;
        if ((whole && groups().length === 1) || (!whole && members.length === 1)) {
            if (whole) {
                chapter(head).value = '';
                members.slice(1).forEach(r => r.remove());
            }
            material(head).value = '';
            head.querySelectorAll('.mx-mark input').forEach(el => el.checked = false);
        } else {
            if (!whole && row === head) {
                members[1].prepend(head.cells[0]);
                members[1].classList.add('mx-start');
            }
            deleting.forEach(r => r.remove());
        }
        renumber();
    });
    progress.max = heads.length;
    panel.hidden = false;
    let target;
    function update() {
        const covered = new Set();
        const issues = [];
        let bab, group = 0;
        target = null;
        if (!goal.value.trim()) {
            issues.push('Isi tujuan pembelajaran.');
            target = goal;
        }
        for (const [i,row] of [...body.rows].entries()) {
            if (chapter(row)) {
                bab = chapter(row);
                group++;
                if (!bab.value.trim()) {
                    issues.push('Isi nama BAB '+group+'.');
                    target ||= bab;
                }
            }
            const field = material(row);
            const slots = marks(row);
            if (!field.value.trim()) {
                issues.push('Isi materi '+(i+1)+' atau hapus barisnya.');
                target ||= field;
            } else if (!slots.length) {
                issues.push('Pilih pekan untuk materi '+(i+1)+'.');
                target ||= row.querySelector('.mx-mark input');
            } else if (bab.value.trim()) slots.forEach(i => covered.add(String(i)));
        }
        const missing = heads.filter(th => !covered.has(th.dataset.week));
        heads.forEach(th => {
            th.classList.toggle('mx-covered',covered.has(th.dataset.week));
            th.classList.toggle('mx-needed',!covered.has(th.dataset.week));
        });
        progress.value = covered.size;
        status.textContent = covered.size + ' dari ' + heads.length + ' pekan lengkap';
        if (missing.length) {
            issues.push('Pekan yang perlu dilengkapi — '+missing.map(th => th.title).join(', ')+'.');
            target ||= grid.querySelector('.mx-mark input[value="'+missing[0].dataset.week+'"]');
        }
        notice.textContent = issues.join(' ');
        notice.hidden = !issues.length;
        jump.hidden = !target;
        return !issues.length;
    }
    function showIssue() {
        if (!target) return;
        target.focus({preventScroll:true});
        target.scrollIntoView({block:'center',inline:'center'});
    }
    jump.onclick = showIssue;
    editor.addEventListener('input',update);
    form.addEventListener('submit',event => {
        if (event.submitter?.value === 'submit' && !update()) {
            event.preventDefault();
            notice.setAttribute('role','alert');
            showIssue();
        }
    });
    form.addEventListener('formdata',event => {
        const data = event.formData;
        const payload = [...body.rows].map(row => ({
            start: !!chapter(row), chapter: chapter(row)?.value ?? '',
            material: material(row).value, slots: marks(row)
        }));
        for (const name of new Set(data.keys())) if (name.startsWith('matrix[')) data.delete(name);
        data.set('matrix_json',JSON.stringify(payload));
    });
    renumber();
})();
</script>
@endif
