<x-layouts.portal title="Program Semester" :portalLabel="$portal" breadcrumb="Promes Diniyyah">
<style>
.pm{display:grid;gap:16px;font-size:14px;min-width:0;grid-template-columns:minmax(0,1fr)}
.pm section,.pm article{background:var(--color-surface,#fff);border:1px solid #94a3b844;border-radius:16px;padding:18px}
.pm h2,.pm summary{font-weight:650}.pm summary{cursor:pointer;padding:10px 0}
.pm small{display:block;font-size:13px;opacity:.8}.pm .line{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between}
.pm select,.pm textarea,.pm input{border:1px solid #94a3b888;border-radius:9px;max-width:100%;font-size:14px}
.pm textarea{width:100%}.pm button{background:#11675e;color:white;border-radius:9px;padding:9px 16px;font-weight:600}
.pm button.secondary{background:#475569}.pm table{width:100%;text-align:left;font-size:13px}
.pm td,.pm th{padding:10px;border-bottom:1px solid #94a3b833;vertical-align:top}
.pm .tag{background:#ccfbf1;color:#115e59;padding:5px 10px;border-radius:16px}
.pm .track{background:#94a3b82b;width:100%;height:9px;border-radius:5px;overflow:hidden;margin-top:5px}
.pm .track i{display:block;height:100%;background:#0d9488}.pm .track.jp i{background:#5266cd}
.pm .week{display:grid;grid-template-columns:155px 1fr 2fr;gap:9px;align-items:center;border-top:1px solid #94a3b833;padding:10px 0;white-space:pre-line}
.pm .week span{overflow-wrap:anywhere}.pm .event{padding:8px;background:#94a3b815}
.pm .pm-goal{white-space:pre-wrap;overflow-wrap:anywhere}
@media(max-width:650px){.pm .week{grid-template-columns:1fr}.pm article{padding:12px}}
</style>
<x-teaching-space :enabled="!$manager" title="Rencana per pekan" hint="Materi yang Anda susun berlaku untuk kelas Ikhwan dan Akhwat pada Mustawa yang sama.">
<div class="pm">
    @if($manager)
    <header>
        <h1 class="ui-page-title">Program Semester</h1>
        <p>Satu rencana per Mustawa dan mapel untuk seluruh kelas Ikhwan dan Akhwat.</p>
    </header>
    @endif
    @if(session('status'))<p role="status" class="text-success-ink">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert" class="text-danger-ink">{{ $errors->first() }}</p>@endif
    @if(!$term)
        <section>Promes tersedia setelah periode dengan tanggal mulai 1 Januari 2027 atau sesudahnya dibuat.</section>
    @else
    <section>
        @unless($manager)
            <details class="teach-filters" @if(request()->filled('level') || request()->filled('subject')) open @endif>
                <summary>Filter Promes · {{ $term->academicYear->name }} {{ $term->name }}</summary>
        @endunless
        <form class="{{ $manager ? 'line' : 'teach-filter' }}">
            @unless($manager)<label>Semester @endunless
            <select name="term" aria-label="Semester" onchange="this.form.elements.room && (this.form.elements.room.value=''); this.form.elements.subject.value=''; this.form.submit()">
                @foreach($terms as $t)<option value="{{ $t->id }}" @selected($term->is($t))>{{ $t->academicYear->name }} · {{ $t->name }}</option>@endforeach
            </select>
            @unless($manager)</label><label>Mustawa @endunless
            <select name="level" aria-label="Mustawa"><option value="">Semua Mustawa</option>
                @foreach(range(1,6) as $l)<option value="{{ $l }}" @selected(request('level')==$l)>Mustawa {{ $l }}</option>@endforeach
            </select>
            @unless($manager)</label><label>Mata pelajaran @endunless
            <select name="subject" aria-label="Mapel"><option value="">Semua mapel</option>
                @foreach($subjects as $id=>$name)<option value="{{ $id }}" @selected(request('subject')==$id)>{{ $name }}</option>@endforeach
            </select>
            @unless($manager)</label>@endunless
            @if($manager)
            <select name="state" aria-label="Status"><option value="">Semua status</option>
                @foreach(['unassigned'=>'Belum ditugaskan'] + \App\Models\DiniyyahPromes::STATUS as $state=>$label)
                    <option value="{{ $state }}" @selected(request('state')===$state)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="room" aria-label="Kelas"><option value="">Semua kelas</option>
                @foreach($classes->pluck('classroomTerm.name','classroom_term_id')->sort() as $id=>$name)<option value="{{ $id }}" @selected(request('room')==$id)>{{ $name }}</option>@endforeach
            </select>
            @endif
            <button type="submit">Tampilkan</button>
        </form>
        @if(!$manager && (request()->filled('level') || request()->filled('subject')))
            <div class="teach-tools"><a class="teach-link" href="{{ route('guru.promes.index') }}">Hapus filter</a></div>
        @endif
        @unless($manager)</details>@endunless
    </section>
    @if($manager && $rows)
        @php
            $all=collect($rows)->pluck('stats')->flatten(1);
            $approved=collect($rows)->where('plan.status','approved')->count();
        @endphp
        <section>
            <div class="line">
                <h2>Ringkasan pelaksanaan</h2>
                <span class="tag">{{ $approved }} / {{ count($rows) }} Promes disetujui</span>
                <span>{{ collect($rows)->where('plan.status','submitted')->count() }} menunggu ACC</span>
            </div>
            @if($all->count())
            @include('promes.bar',['title'=>'KBM · JP terpenuhi','done'=>$all->sum('jp'),'max'=>$all->sum('target'),'color'=>'jp'])
            @include('promes.bar',['title'=>'Promes · pekan terlaksana','done'=>$all->sum('covered'),'max'=>$all->sum('weekCount'),'color'=>''])
            <small>Hanya Promes yang disetujui. Jurnal aktif termasuk draf. JP dihitung maksimal sesuai target tiap pekan. Pekan dihitung sekali meski diulang. JP aktual mencakup kegiatan khusus. Kegiatan khusus dan libur di luar target.</small>
            @endif
        </section>
    @endif
    @forelse($rows as $row)
        @php
            $cs=$row['cs']; $p=$row['plan']; $level=$row['level']; $eligible=$row['eligible'];
            $editable=!$p || in_array($p->status,['draft','returned']);
            $write=$editable && $row['writer'];
            $preview = $write && session('promesPreview.id') === $p->id && session('promesPreview.teacher') === $p->teacher_id ? session('promesPreview') : null;
            $review = $preview && $preview['version'] === $p->version;
            $retry=$errors->any() && old('source')==$cs->id && old('version')==$p?->version;
        @endphp
        <article id="mapel-{{ $cs->id }}">
            <div class="line">
                <div><h2>Mustawa {{ $level }} · {{ $cs->subject->name }}</h2>
                <small>@if(!$manager && $p) Penyusun · @endif{{ $p ? ($eligible[$p->teacher_id]??'Penyusun tidak aktif') : 'Belum ditugaskan' }}</small></div>
                @if($p)<span class="tag">{{ \App\Models\DiniyyahPromes::STATUS[$p->status] }}</span>@endif
            </div>
            @if(!$manager && $p?->status === 'approved')
                <div class="line teach-actions">
                    <a class="btn btn-primary" href="{{ route('guru.rpp.create', ['plan' => $p->id]) }}">Buat RPP dari Promes ini</a>
                    <a class="btn btn-outline" href="{{ route('guru.rpp.index') }}">Tautkan RPP yang sudah ada</a>
                </div>
            @endif
            @if($row['stats'])
                <div style="overflow-x:auto">
                <table style="min-width:570px">
                    <thead><tr><th>Kelas</th><th>KBM · JP</th><th>Promes · pekan</th><th>JP aktual</th><th>Jurnal valid</th></tr></thead>
                    @foreach($row['stats'] as $s)
                    <tr>
                        <td>{{ $s['room']->name }}<small>{{ ['male'=>'Ikhwan','female'=>'Akhwat'][$s['room']->classroom->gender_group]??$s['room']->classroom->gender_group }}</small></td>
                        <td>@include('promes.bar',['title'=>'','done'=>$s['jp'],'max'=>$s['target'],'color'=>'jp'])</td>
                        <td>@include('promes.bar',['title'=>'','done'=>$s['covered'],'max'=>$s['weekCount'],'color'=>''])</td>
                        <td>{{ $s['total'] }}</td><td>{{ $s['validated'] }} / {{ array_sum(array_column($s['detail'],'count')) }}</td>
                    </tr>
                    @endforeach
                </table></div>
                <details><summary>Bandingkan materi per pekan</summary>
                    <div style="overflow-x:auto"><table><tr><th>Pekan · Bab · Materi</th>
                    @foreach($row['stats'] as $s)<th>{{ $s['room']->name }}</th>@endforeach</tr>
                    @foreach($row['stats'][0]['detail'] as $i=>$d)
                        <tr><td>{{ $d['label'] }}</td>
                        @foreach($row['stats'] as $s)
                            @php($hit=$s['detail'][$i])
                            <td><strong @class(['text-success-ink'=>$hit['count']>0,'text-muted'=>!$hit['count']])>{{ $hit['count'] }}x</strong> · {{ $hit['hours'] }} JP<small>{{ $hit['dates'] }}</small></td>
                        @endforeach</tr>
                    @endforeach</table></div>
                </details>
            @endif
            @if($write)
                <details class="teach-import" @if($errors->has('template')) open @endif>
                <summary>Isi dari Excel (opsional)</summary>
                <form class="my-3" method="post" enctype="multipart/form-data" action="{{ route('guru.promes.preview', $cs) }}">
                    @csrf
                    <div class="line">
                        <a class="tag" href="{{ route('guru.promes.template', $cs) }}">↓ Unduh template Excel</a>
                        <label>Pilih Excel (.xlsx, maks. 2 MB)
                            <input class="block" required type="file" name="template" accept=".xlsx">
                        </label>
                        <button type="submit">Unggah dan tinjau</button>
                    </div>
                    <small>Isi sel kuning saja. Draf tersimpan disertakan saat mengunduh. Simpan perubahan di halaman ini sebelum mengunggah agar suntingan Anda tidak hilang.</small>
                </form>
                </details>
                @if($review)
                    <div class="event" role="status"><strong>Tinjau hasil Excel · Belum disimpan</strong>
                        <p>Periksa JP, tujuan, bab dan materi tiap pekan. Sel kosong juga akan mengganti isian lama saat disimpan. Lengkapi atau perbaiki di bawah, lalu simpan draf atau ajukan untuk ACC.</p>
                        <a class="underline" href="{{ request()->fullUrl() }}">Batalkan tinjauan</a>
                    </div>
                @elseif($preview)
                    <p role="alert">Draf sudah berubah. Unduh template terbaru dan ulangi unggahan.</p>
                @endif
            @endif
            <form method="post" action="{{ request()->url() }}/{{ $cs->id }}">
                @csrf
                <input type="hidden" name="source" value="{{ $cs->id }}">
                <input type="hidden" name="version" value="{{ $p?->version??0 }}">
                @if($manager && $editable)
                    <div class="line mt-3">
                    @if($eligible->isEmpty())<small>Belum ada guru aktif untuk mapel ini.</small>
                    @else
                        <select name="teacher_id" required aria-label="Guru penyusun">
                            <option value="">Pilih penyusun</option>
                            @foreach($eligible as $id=>$name)<option value="{{ $id }}" @selected($p?->teacher_id==$id)>{{ $name }}</option>@endforeach
                        </select>
                        <button name="action" value="assign">Tugaskan</button>
                    @endif
                    </div>
                @endif
                @if($p)
                <details @if($review || $retry || ($write && count($rows)===1)) open @endif>
                    <summary>{{ $write?'Isi program semester':'Lihat program semester' }}</summary>
                    @if($p->note)<p class="event">Catatan peninjau · {{ $p->note }}</p>@endif
                    @if($write)
                        <div class="week-progress" hidden>
                            <span role="status"></span>
                            <progress aria-label="Pekan dengan bab dan materi lengkap"></progress>
                            <button class="secondary" type="button">Isi pekan yang belum lengkap ↓</button>
                        </div>
                        <label>Jam efektif per pekan
                        <select style="width:auto" name="jp">@foreach([1,2] as $jp)<option @selected(($retry?old('jp'):($review?$preview['jp']:$p->jp))==$jp)>{{ $jp }}</option>@endforeach</select> JP</label>
                        <label class="block my-3">Tujuan pembelajaran<textarea name="goal" rows="5" maxlength="3000" aria-describedby="goal-help-{{ $cs->id }}">{{ $retry?old('goal'):($review?$preview['goal']:$p->goal) }}</textarea></label>
                        <small id="goal-help-{{ $cs->id }}">Tekan Enter untuk baris baru. Maksimal 3.000 karakter untuk semua tujuan.</small>
                    @else
                        <p>{{ $p->jp }} JP / pekan · Tujuan pembelajaran</p><p class="mb-3 pm-goal">{{ $p->goal }}</p>
                    @endif
                    @foreach($p->calendar as $i=>$week)
                        @if($week['event'])
                            <p class="event">{{ $week['label'] }} · {{ $week['event'] }}</p>
                        @else
                            <div class="week"><strong>{{ $week['label'] }}</strong>
                            @foreach(['chapter'=>'Pokok materi / BAB','material'=>'Materi'] as $field=>$label)
                                @php($value=$retry?old("weeks.$i.$field"):($review?$preview['weeks'][$i][$field]:($p->weeks[$i][$field]??'')))
                                @if($write)
                                    <label>{{ $label }}<textarea name="weeks[{{ $i }}][{{ $field }}]" rows="2" maxlength="1000" aria-label="{{ $label }} {{ $week['label'] }}">{{ $value }}</textarea></label>
                                @else
                                    <span>{{ $value }}</span>
                                @endif
                            @endforeach
                            </div>
                        @endif
                    @endforeach
                    @if($write)
                        <script>
                            (() => {
                                const editor = document.currentScript.closest('details');
                                const weeks = Array.from(editor.querySelectorAll('.week'));
                                const panel = editor.querySelector('.week-progress');
                                if (!weeks.length) return;
                                const progress = panel.querySelector('progress');
                                const jump = panel.querySelector('button');
                                const status = panel.querySelector('[role="status"]');
                                const missing = week => Array.from(week.querySelectorAll('textarea')).find(field => !field.value.trim());
                                progress.max = weeks.length;
                                panel.hidden = false;
                                function updateProgress() {
                                    let count = 0;
                                    weeks.forEach(week => {
                                        const complete = !missing(week);
                                        week.classList.toggle('complete', complete);
                                        if (complete) count++;
                                    });
                                    if (progress.hasAttribute('value') && progress.value === count) return;
                                    progress.value = count;
                                    status.textContent = count + ' dari ' + weeks.length + ' pekan lengkap';
                                    jump.hidden = count === weeks.length;
                                }
                                jump.addEventListener('click', () => {
                                    const field = weeks.map(missing).find(Boolean);
                                    field?.focus({preventScroll:true});
                                    field?.scrollIntoView({block:'center'});
                                });
                                editor.addEventListener('input', updateProgress);
                                updateProgress();
                            })();
                        </script>
                        <div class="line teach-save">
                            <button class="secondary" name="action" value="save">Simpan draf</button>
                            <button name="action" value="submit">Ajukan untuk disetujui</button>
                        </div>
                    @elseif($manager && $p->status==='submitted')
                        <label>Catatan (wajib untuk revisi)<textarea name="note" maxlength="2000"></textarea></label>
                        <div class="line"><button class="secondary" name="action" value="return">Minta revisi</button><button name="action" value="approve">ACC dan kunci Promes</button></div>
                    @endif
                </details>
                @endif
            </form>
        </article>
    @empty
        <section class="teach-empty">
            <strong>Belum ada program atau penugasan yang sesuai.</strong>
            @unless($manager)
                <p>{{ request()->filled('level') || request()->filled('subject') ? 'Hapus filter untuk melihat semua Promes Anda.' : 'Promes muncul setelah Anda ditunjuk sebagai penyusun atau Promes mata pelajaran Anda disetujui.' }}</p>
            @endunless
        </section>
    @endforelse
    @endif
</div>
</x-teaching-space>
</x-layouts.portal>
