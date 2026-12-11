<x-layouts.portal title="Pengaturan Mapel Rapor" portalLabel="Portal Manajemen" breadcrumb="Rapor / Pengaturan Mapel">
    <div class="space-y-5">
        <header>
            <h1 class="ui-page-title">Pengaturan Mapel Rapor</h1>
            <p class="mt-2 text-muted">Pilih mata pelajaran Diniyyah, urutan, dan nama Arabnya untuk rapor F4 per kelas dan semester. Rapor yang masih draf langsung mengikuti pengaturan ini.</p>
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
                    <option value="">{{ $classrooms->isEmpty() ? 'Belum ada kelas' : 'Pilih kelas' }}</option>
                    @foreach ($classrooms as $option)
                        <option value="{{ $option->id }}" @selected($option->id === $classroom?->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="btn btn-outline" @disabled($classrooms->isEmpty())>Tampilkan</button>
        </form>

        @if ($classroom)
            <section class="card-lg overflow-hidden">
                <header class="space-y-2 p-5">
                    <h2 class="ui-card-title">{{ $classroom->name }}</h2>
                    @if ($subjects)
                        <p class="text-sm text-muted">Nomor terkecil tampil lebih dulu dalam bagian Diniyyah dan bagian Praktik Ibadah. Kosongkan nama Arab untuk memakai nama dari data mata pelajaran.</p>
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
                                                    @php($order = old("subjects.$id.sort_order", $subject['sort_order']))
                                                    <input class="form-input w-24" type="number" min="1" max="9999" required name="subjects[{{ $id }}][sort_order]" aria-label="Urutan {{ $subject['name'] }}" value="{{ is_scalar($order) ? $order : '' }}">
                                                </td>
                                                <td class="p-3">
                                                    @php($arabic = old("subjects.$id.arabic_name", $subject['arabic_name']))
                                                    <input class="form-input min-w-40" dir="rtl" lang="ar" type="text" maxlength="255" name="subjects[{{ $id }}][arabic_name]" aria-label="Nama Arab {{ $subject['name'] }}" placeholder="{{ $subject['default_arabic_name'] }}" value="{{ is_string($arabic) ? $arabic : '' }}">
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
