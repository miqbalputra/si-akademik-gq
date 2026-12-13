<x-layouts.portal title="Pengaturan Mapel Rapor" portalLabel="Portal Manajemen" breadcrumb="Rapor / Pengaturan Mapel">
    <div class="space-y-5">
        <header>
            <h1 class="ui-page-title">Pengaturan Mapel Rapor</h1>
            <p class="mt-2 text-muted">Isi nama Arab satu kali untuk semua kelas dan semester. Pilih kelas tertentu untuk mengatur mapel yang tampil.</p>
        </header>

        @if (session('status'))
            <div class="inline-feedback inline-feedback-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="inline-feedback inline-feedback-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="GET" action="{{ route('admin.report-card-subjects.index') }}" class="card-lg grid gap-4 p-5 md:grid-cols-[1fr_1fr_auto] md:items-end">
            <label class="ui-field min-w-0">
                <span>Periode</span>
                <select class="form-input" name="academic_term_id" onchange="this.form.elements['classroom_term_id'].value=''; this.form.submit()">
                    @forelse ($terms as $option)
                        <option value="{{ $option->id }}" @selected($option->id === $term?->id)>{{ $option->academicYear?->name }} · {{ $option->name }}</option>
                    @empty
                        <option value="">Belum ada periode</option>
                    @endforelse
                </select>
            </label>
            <label class="ui-field min-w-0">
                <span>Kelas</span>
                <select class="form-input" name="classroom_term_id">
                    <option value="">{{ $classrooms->isEmpty() ? 'Belum ada kelas' : 'Semua kelas' }}</option>
                    @foreach ($classrooms as $option)
                        <option value="{{ $option->id }}" @selected($option->id === $classroom?->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="btn btn-outline" @disabled($classrooms->isEmpty())>Tampilkan</button>
        </form>

        @if ($term && $termSubjects)
            <details class="card-lg p-5" @if (!$classroom || $errors->hasAny(['positions', 'positions.*', 'arabic_names', 'arabic_names.*'])) open @endif>
                <summary class="cursor-pointer ui-card-title">Urutan semua kelas dan nama Arab · {{ $term->name }}
                    <span class="badge {{ $order ? 'badge-green' : 'badge-blue' }}">{{ $order ? 'Aktif' : 'Belum diterapkan' }}</span>
                </summary>
                <p class="mt-3 text-sm text-muted"><strong>Nama Arab</strong> berlaku di semua draf rapor yang memuat mapel tersebut, termasuk semester berikutnya. Kosongkan untuk memakai nama lama dari kelas atau data mapel.</p>
                <p class="mt-3 text-sm text-muted"><strong>Urutan</strong> berlaku untuk semester yang dipilih. Nomor kecil tampil lebih dulu. Jika urutannya Fiqih → Akhlak → Hadis dan kelas tidak memiliki Akhlak, rapor menampilkan Fiqih → Hadis.</p>
                <p class="mt-2 text-sm text-muted">Setelah disimpan, semua draf rapor F4 periode ini mengikuti urutan bersama. Praktik Ibadah tetap di bagian tersendiri. Rapor terkunci dan terbit tetap seperti semula.</p>
                @php($useInput = old('names_version') === $namesVersion)
                <form method="POST" action="{{ route('admin.report-card-subjects.order', $term) }}" class="mt-4 space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="names_version" value="{{ $namesVersion }}">
                    <div class="divide-y divide-line">
                        @foreach ($termSubjects as $id => $item)
                            <div class="grid gap-3 py-3 sm:grid-cols-2 sm:items-center">
                                <div class="flex items-center gap-3">
                                    @php($position = $useInput ? old("positions.$id", $item['position']) : $item['position'])
                                    <input class="form-input w-24" type="number" name="positions[{{ $id }}]" min="1" max="9999" required
                                        aria-label="Urutan bersama {{ $item['name'] }}" value="{{ is_scalar($position) ? $position : '' }}">
                                    <span>{{ $item['name'] }}</span>
                                    @if ($order && !isset($order[$id]))<span class="badge badge-amber">Baru · tampil di akhir sampai disimpan</span>@endif
                                </div>
                                <label class="ui-field min-w-0">
                                    <span>Nama Arab · {{ $item['name'] }}</span>
                                    @php($name = $useInput ? old("arabic_names.$id", $item['arabic_name']) : $item['arabic_name'])
                                    <input class="form-input w-full" type="text" dir="rtl" lang="ar" maxlength="255"
                                        name="arabic_names[{{ $id }}]" value="{{ is_string($name) ? $name : '' }}" placeholder="{{ $item['default_arabic_name'] }}">
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <button class="btn btn-primary">Simpan urutan dan nama Arab</button>
                </form>
            </details>
        @elseif ($term && !$classroom)
            <p class="card-lg p-5">Belum ada mapel aktif yang masuk leger pada periode ini.</p>
        @endif

        @if ($classroom)
            <section class="card-lg overflow-hidden">
                <header class="space-y-2 p-5">
                    <h2 class="ui-card-title">{{ $classroom->name }}</h2>
                    @if ($subjects)
                        <p class="text-sm text-muted">{{ $order ? 'Urutan mengikuti pengaturan semua kelas.' : 'Nomor terkecil tampil lebih dulu dalam setiap bagian.' }} Nama Arab diatur di bagian Semua kelas.</p>
                    @endif
                </header>
                @if ($subjects)
                    <form method="POST" action="{{ route('admin.report-card-subjects.update', $classroom) }}">
                        @csrf
                        @method('PUT')
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="border-y border-line bg-surface-subtle">
                                    <tr>
                                        <th scope="col" class="p-3">Mata pelajaran</th>
                                        <th scope="col" class="p-3">Tampilkan</th>
                                        <th scope="col" class="p-3">Urutan</th>
                                        <th scope="col" class="p-3">Nama Arab</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($subjects as $subject)
                                        @php($id = $subject['id'])
                                        <tr class="border-b border-line">
                                            <th scope="row" class="p-3 font-semibold">{{ $subject['name'] }}</th>
                                            @if ($subject['available'])
                                                <td class="p-3">
                                                    <input type="hidden" name="subjects[{{ $id }}][visible]" value="0">
                                                    <input type="checkbox" name="subjects[{{ $id }}][visible]" value="1" aria-label="Tampilkan {{ $subject['name'] }}" @checked(old("subjects.$id.visible", $subject['visible']))>
                                                </td>
                                                <td class="p-3">
                                                    @if ($order)
                                                        {{ $order[$id] ?? 'Di akhir' }}
                                                    @else
                                                    @php($classPosition = old("subjects.$id.sort_order", $subject['sort_order']))
                                                    <input class="form-input w-24" type="number" min="1" max="9999" required name="subjects[{{ $id }}][sort_order]" aria-label="Urutan {{ $subject['name'] }}" value="{{ is_scalar($classPosition) ? $classPosition : '' }}">
                                                    @endif
                                                </td>
                                                <td class="p-3">
                                                    <span dir="rtl" lang="ar">{{ $subject['arabic_name'] ?: '—' }}</span>
                                                </td>
                                            @else
                                                <td class="p-3 text-muted" colspan="3">Tafsir tampil di rapor kelas 1.</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if (collect($subjects)->contains('available', true))
                            <div class="p-5"><button class="btn btn-primary">Simpan pengaturan</button></div>
                        @endif
                    </form>
                @else
                    <p class="px-5 pb-5 text-muted">Belum ada mata pelajaran aktif yang masuk leger kelas ini.</p>
                @endif
            </section>
        @endif
    </div>
</x-layouts.portal>
