<x-layouts.portal title="{{ $rpp ? 'Edit RPP' : 'Buat RPP' }}" portalLabel="Portal Guru" breadcrumb="RPP">
    @php
        $key = 'edu:rpp:'.auth()->id().':'.($rpp ? 'edit:'.$rpp->id.':'.$rpp->updated_at?->timestamp : 'new:'.request()->integer('plan'));
        $maxMeetings = \App\Models\Rpp::MAX_MEETINGS;
        $initial = [
            'method' => $rpp?->input_method ?? old('input_method', $draft ? 'ai' : 'manual'),
            'subject' => (string) old('diniyyah_class_subject_id', $rpp?->diniyyah_class_subject_id ?? ''),
            'week' => old('promes_slot', $rpp?->promes_slot ?? ''),
            'no_rpp' => old('no_rpp', $rpp?->no_rpp ?? ''),
            'tanggal_pengesahan' => old('tanggal_pengesahan', $rpp?->tanggal_pengesahan?->toDateString() ?? today()->toDateString()),
            'meetingCountChosen' => old('meeting_count') !== null,
            'meetings' => old('meetings', $rpp?->meetings->map(fn($m) => [
                'isi_kegiatan' => $m->isi_kegiatan, 'tanggal_kbm' => $m->tanggal_kbm?->toDateString() ?? '',
            ])->all() ?? $draft['meetings'] ?? array_fill(0, min($maxMeetings, max(1, (int) old('meeting_count', 1))), ['isi_kegiatan' => '', 'tanggal_kbm' => ''])) ?: [['isi_kegiatan' => '', 'tanggal_kbm' => '']],
        ];
        foreach (['materi','alokasi_waktu','tujuan_pembelajaran','pengetahuan','keterampilan','sikap'] as $field) {
            $initial[$field] = old($field, $rpp?->$field ?? $rpp?->assessment?->$field ?? $draft[$field] ?? '');
        }
    @endphp
    <style>
        .rpp-methods {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
        .rpp-methods .btn {display:grid;gap:4px;text-align:left;justify-content:start;padding:14px}
        .rpp-methods small {font-size:13px;font-weight:400}
        .rpp-methods .btn[aria-pressed="true"] {background:var(--ui-brand-soft);color:var(--ui-brand-ink);border-color:var(--ui-brand-ink)}
        .rpp-methods .btn[aria-pressed="true"] strong::before {content:"✓ ";font-weight:700}
        .rpp-save span {flex:1 1 140px}
        .rpp-save button {background:var(--ui-brand-ink);color:var(--ui-surface);border-color:transparent}
        .rpp-editor :is(input,select,textarea) {scroll-margin-block:150px;min-width:0;max-width:100%}
        @media(max-width:700px){
            .rpp-methods {grid-template-columns:1fr}
            .rpp-methods .btn {gap:0;padding:9px 12px}
            .rpp-editor .form-input {font-size:16px}
            .rpp-save {padding:10px;gap:6px}
            .rpp-save span {font-size:12px}
        }
    </style>
    <header class="portal-page-header">
        <h1 class="text-heading ui-page-title">{{ $rpp ? 'Edit RPP' : 'Buat RPP Baru' }}</h1>
        <a href="{{ route('guru.rpp.index') }}" class="btn btn-outline">Kembali ke RPP Saya</a>
    </header>
    @if($errors->any())
        <ul role="alert" class="mb-4 rounded-xl bg-danger-soft p-4 text-danger-ink">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    @if($assignments->isEmpty())
        <p class="ui-card p-5">Belum ada penugasan yang tersedia. Periksa semester dan penugasan Anda bersama Kabag Diniyyah.</p>
    @endif
    <div class="rpp-editor mx-auto max-w-4xl space-y-5" x-data="rppForm(@js($initial), @js($key), @js($errors->any()), {{ $maxMeetings }})">
        <div x-show="saved" x-cloak class="ui-card space-y-3 p-5">
            <h2 class="ui-form-title">Lanjutkan draf terakhir?</h2>
            <p class="text-muted" x-text="(saved?.fields.materi || 'RPP tanpa judul') + ' · ' + saved?.time"></p>
            <button type="button" class="btn btn-primary" @click="resume()">Lanjutkan draf</button>
            <button type="button" class="btn btn-outline" @click="discard()">Hapus draf</button>
        </div>
        <div x-show="!saved" class="space-y-5">
            @if(!$rpp)
                <section class="ui-card rounded-2xl p-5">
                    <h2 class="ui-form-title mb-3">Cara membuat RPP</h2>
                    <p class="mb-3 text-theme-sm text-muted">Pilih satu cara untuk memulai. Periksa kembali materi sebelum menyimpan RPP.</p>
                    <div class="rpp-methods" role="group" aria-label="Cara membuat RPP">
                        @foreach(['manual'=>'Tulis manual','ai'=>'Bantu dengan AI','upload'=>'Unggah PDF'] as $method=>$label)
                            <button type="button" class="btn" :class="fields.method === '{{ $method }}' ? 'btn-primary' : 'btn-outline'"
                                :aria-pressed="fields.method === '{{ $method }}'" @click="fields.method = '{{ $method }}'" :disabled="busy">
                                <strong>{{ $label }}</strong>
                                <small>{{ ['manual'=>'Isi materi dan kegiatan sendiri.', 'ai'=>'Buat draf dari foto materi.', 'upload'=>'Gunakan berkas RPP yang sudah jadi.'][$method] }}</small>
                            </button>
                        @endforeach
                    </div>
                    <form x-show="fields.method === 'ai'" x-cloak class="mt-4 space-y-3" method="POST"
                        action="{{ route('guru.rpp.ai-draft') }}" enctype="multipart/form-data" @submit.prevent="generate($el)">
                        @csrf
                        <label class="block ui-form-label">Foto materi (JPG, PNG atau WebP, maksimal 5 MB)
                            <input class="form-input mt-2" type="file" name="foto_materi" accept="image/jpeg,image/png,image/webp" required>
                        </label>
                        <button class="btn btn-outline" :disabled="busy" x-text="busy ? 'Membaca foto…' : 'Isi bagian kosong dengan AI'"></button>
                        <p class="text-theme-sm text-muted">Periksa hasil AI sebelum menyimpan RPP.</p>
                        <p role="alert" class="text-danger-ink" x-text="error"></p>
                    </form>
                </section>
            @endif
            <form class="space-y-5" method="POST" action="{{ $rpp ? route('guru.rpp.update', $rpp) : route('guru.rpp.store') }}" enctype="multipart/form-data">
                @csrf
                @if($rpp) @method('PUT') @endif
                <input type="hidden" name="draft_key" value="{{ $key }}">
                <input type="hidden" name="draft_revision" :value="revision">
                <input type="hidden" name="input_method" :value="fields.method">
                <section class="ui-card grid gap-4 rounded-2xl p-5 sm:grid-cols-2">
                    <h2 class="ui-form-title sm:col-span-2">Kelas dan materi</h2>
                    <label class="ui-form-label sm:col-span-2">Mapel dan kelas *
                        <select class="form-input mt-1" name="diniyyah_class_subject_id" x-model="fields.subject" @change="fields.week = ''" required>
                            <option value="">Pilih penugasan</option>
                            @foreach($assignments as $task)
                                <option value="{{ $task->diniyyah_class_subject_id }}">{{ $task->classSubject->subject->name }} — {{ $task->classSubject->classroomTerm->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    @foreach($assignments as $task)
                        @php($weeks = \App\Models\DiniyyahPromes::options($task))
                        @if($weeks !== null)
                            <label x-cloak x-show="fields.subject == {{ $task->diniyyah_class_subject_id }}" class="ui-form-label sm:col-span-2">
                                Pekan dan materi Promes yang disetujui *
                                <select class="form-input mt-1" required name="promes_slot" x-model="fields.week"
                                    :disabled="fields.subject != {{ $task->diniyyah_class_subject_id }}" @change="setWeek($el.selectedOptions[0])">
                                    <option value="">{{ $weeks ? 'Pilih pekan Promes' : 'Menunggu persetujuan Promes dari Kabag Diniyyah' }}</option>
                                    @foreach($weeks as $slot=>$label)
                                        <option value="{{ $slot }}" data-material="{{ preg_replace('/ \(\d+x terlaksana\)$/u', '', Illuminate\Support\Str::afterLast($label, ' · ')) }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                    @endforeach
                    <div class="sm:col-span-2 rounded-xl border border-line bg-surface-subtle p-4">
                        <label class="block ui-form-label" for="meeting-count">Jumlah pertemuan * <span class="text-muted">(maksimal {{ $maxMeetings }})</span></label>
                        <select id="meeting-count" name="meeting_count" class="form-input mt-2" required
                            aria-describedby="meeting-help" :value="fields.meetings.length" @change="resizeMeetings($event.target)">
                            @for($count = 1; $count <= $maxMeetings; $count++)
                                <option value="{{ $count }}" @selected(count($initial['meetings']) === $count)>{{ $count }} pertemuan</option>
                            @endfor
                        </select>
                        <p x-cloak x-show="fields.meetings.length > maxMeetings" role="alert" class="mt-2 text-danger-ink">Isian lama masih lengkap. Pilih maksimal {{ $maxMeetings }} pertemuan sebelum menyimpan. Salin kegiatan lainnya ke RPP terpisah terlebih dahulu.</p>
                        <p class="mt-2 text-theme-sm text-muted" id="meeting-help" aria-live="polite"
                            x-text="fields.method === 'upload' ? 'Pilih berapa kali RPP ini akan digunakan sesuai isi PDF.' : 'Lengkapi kegiatan untuk ' + fields.meetings.length + ' pertemuan di bawah.'"></p>
                    </div>
                    <label class="ui-form-label">Nomor RPP (opsional)
                        <input class="form-input mt-1" name="no_rpp" x-model="fields.no_rpp" maxlength="50">
                    </label>
                    <label class="ui-form-label">Tanggal pengesahan
                        <input class="form-input mt-1" name="tanggal_pengesahan" x-model="fields.tanggal_pengesahan" type="date">
                    </label>
                    <label x-show="fields.method === 'upload'" x-cloak class="ui-form-label sm:col-span-2">PDF RPP (maksimal 10 MB) *
                        <input class="form-input mt-1" type="file" name="file" accept="application/pdf" :disabled="fields.method !== 'upload'" :required="fields.method === 'upload'">
                        <span class="text-muted text-theme-sm">Pilih ulang berkas saat melanjutkan draf.</span>
                    </label>
                    @foreach(['materi'=>['Materi','Contoh: Surat Al-Fatihah',255], 'alokasi_waktu'=>['Alokasi waktu','Contoh: 2 × 35 menit',100]] as $field=>[$label,$example,$limit])
                        <label class="ui-form-label" x-show="fields.method !== 'upload'">{{ $label }} *
                            <input class="form-input mt-1" name="{{ $field }}" x-model="fields.{{ $field }}" maxlength="{{ $limit }}"
                                placeholder="{{ $example }}" required :disabled="fields.method === 'upload'">
                        </label>
                    @endforeach
                </section>
                <fieldset x-show="fields.method !== 'upload'" :disabled="fields.method === 'upload'" class="min-w-0 space-y-5">
                    <section class="ui-card space-y-4 rounded-2xl p-5">
                        <label class="block ui-form-label">Tujuan pembelajaran *
                            <textarea class="form-input mt-1" rows="3" name="tujuan_pembelajaran" x-model="fields.tujuan_pembelajaran" required
                                placeholder="Setelah belajar, santri mampu membaca Al-Fatihah dengan tajwid yang benar."></textarea>
                        </label>
                        <h2 class="ui-form-title">Kegiatan pembelajaran</h2>
                        <template x-for="(meeting, i) in fields.meetings" :key="i">
                            <div class="space-y-3 rounded-xl border border-line p-4">
                                <div class="flex items-center justify-between">
                                    <h3 class="font-semibold" x-text="'Pertemuan ' + (i + 1)"></h3>
                                    <button type="button" class="text-danger-ink" x-show="fields.meetings.length > 1" @click="removeMeeting(i)">Hapus pertemuan</button>
                                </div>
                                <label class="block ui-form-label">Tanggal KBM (opsional)
                                    <input class="form-input mt-1" type="date" :name="'meetings['+i+'][tanggal_kbm]'" x-model="meeting.tanggal_kbm">
                                </label>
                                <label class="block ui-form-label">Langkah kegiatan *
                                    <textarea class="form-input mt-1" rows="4" required :name="'meetings['+i+'][isi_kegiatan]'" x-model="meeting.isi_kegiatan"
                                        placeholder="Contoh: Guru mencontohkan bacaan, santri menirukan per ayat, lalu berlatih berpasangan."></textarea>
                                </label>
                            </div>
                        </template>
                        <button type="button" class="btn btn-outline" @click="addMeeting()" x-show="fields.meetings.length < maxMeetings">+ Tambah pertemuan</button>
                    </section>
                    <section class="ui-card space-y-4 rounded-2xl p-5">
                        <h2 class="ui-form-title">Penilaian</h2>
                        @foreach(['pengetahuan'=>'Tes lisan tentang hukum bacaan','keterampilan'=>'Praktik membaca di depan kelas','sikap'=>'Observasi adab saat menyimak'] as $field=>$example)
                            <label class="block ui-form-label">{{ ucfirst($field) }} *
                                <textarea class="form-input mt-1" rows="2" name="{{ $field }}" x-model="fields.{{ $field }}" placeholder="Contoh: {{ $example }}" required></textarea>
                            </label>
                        @endforeach
                    </section>
                </fieldset>
                <div class="rpp-save ui-card sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl p-4">
                    <span class="text-theme-sm text-muted" role="status" x-text="status"></span>
                    <button class="btn btn-primary" type="submit" :disabled="busy || saved !== null">{{ $rpp ? 'Simpan perubahan' : 'Simpan RPP' }}</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.portal>
