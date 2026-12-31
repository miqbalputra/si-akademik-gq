<x-layouts.portal title="{{ $rpp ? 'Edit RPP' : 'Buat RPP' }}" portalLabel="Portal Guru" breadcrumb="RPP">
    @php
        $key = 'edu:rpp:'.auth()->id().':'.($rpp ? 'edit:'.$rpp->id.':'.$rpp->updated_at?->timestamp : 'new:'.request()->integer('plan'));
        $initial = [
            'method' => $rpp?->input_method ?? old('input_method', $draft ? 'ai' : 'manual'),
            'subject' => (string) old('diniyyah_class_subject_id', $rpp?->diniyyah_class_subject_id ?? ''),
            'week' => old('promes_slot', $rpp?->promes_slot ?? ''),
            'no_rpp' => old('no_rpp', $rpp?->no_rpp ?? ''),
            'tanggal_pengesahan' => old('tanggal_pengesahan', $rpp?->tanggal_pengesahan?->toDateString() ?? today()->toDateString()),
            'meetings' => old('meetings', $rpp?->meetings->map(fn($m) => [
                'isi_kegiatan' => $m->isi_kegiatan, 'tanggal_kbm' => $m->tanggal_kbm?->toDateString() ?? '',
            ])->all() ?? $draft['meetings'] ?? []) ?: [['isi_kegiatan' => '', 'tanggal_kbm' => '']],
        ];
        foreach (['materi','alokasi_waktu','tujuan_pembelajaran','pengetahuan','keterampilan','sikap'] as $field) {
            $initial[$field] = old($field, $rpp?->$field ?? $rpp?->assessment?->$field ?? $draft[$field] ?? '');
        }
    @endphp
    <header class="portal-page-header">
        <h1 class="text-heading ui-page-title">{{ $rpp ? 'Edit RPP' : 'Buat RPP Baru' }}</h1>
        <a href="{{ route('guru.rpp.index') }}" class="btn btn-outline">Kembali</a>
    </header>
    @if($errors->any())
        <ul role="alert" class="mb-4 rounded-xl bg-danger-soft p-4 text-danger-ink">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    @if($assignments->isEmpty())
        <p class="ui-card p-5">Belum ada penugasan yang tersedia. Periksa semester dan penugasan Anda bersama Kabag Diniyyah.</p>
    @endif
    <div class="mx-auto max-w-4xl space-y-5" x-data="rppForm(@js($initial), @js($key), @js($errors->any()))">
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
                    <div class="flex flex-wrap gap-2">
                        @foreach(['manual'=>'Tulis manual','ai'=>'Bantu dengan AI','upload'=>'Unggah PDF'] as $method=>$label)
                            <button type="button" class="btn" :class="fields.method === '{{ $method }}' ? 'btn-primary' : 'btn-outline'"
                                :aria-pressed="fields.method === '{{ $method }}'" @click="fields.method = '{{ $method }}'" :disabled="busy">{{ $label }}</button>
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
                                    <button type="button" class="text-danger-ink" x-show="fields.meetings.length > 1" @click="removeMeeting(i)">Hapus</button>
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
                        <button type="button" class="btn btn-outline" @click="addMeeting()" x-show="fields.meetings.length < 12">+ Tambah pertemuan</button>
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
                <div class="ui-card sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl p-4">
                    <span class="text-theme-sm text-muted" role="status" x-text="status"></span>
                    <button class="btn btn-primary" type="submit" :disabled="busy || saved !== null">{{ $rpp ? 'Simpan perubahan' : 'Simpan RPP' }}</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.portal>
