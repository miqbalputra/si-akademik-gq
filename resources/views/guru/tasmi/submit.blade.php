<x-layouts.portal title="Pengajuan Tasmi'" portalLabel="Portal Guru" breadcrumb="Pengajuan Tasmi'">
    <h1 class="ui-card-title text-heading mb-4">Pengajuan Tasmi'</h1>
    <div class="grid gap-6 lg:grid-cols-2">
        <form id="submission" class="card p-6 space-y-4" method="POST" action="{{ route('guru.pengajuan-tasmi.store') }}">
            @csrf
            <h2 class="font-semibold">Ajukan santri halaqah saya</h2>
            @if(session('status')) <p role="status" class="text-success-ink">{{ session('status') }}</p> @endif
            @foreach($errors->all() as $error) <p role="alert" class="text-danger-ink">{{ $error }}</p> @endforeach
            <label class="block">Nama santri
                <select class="form-input" name="student_id" required>
                    <option value="">Pilih santri</option>
                    @foreach($students as $e)
                        <option value="{{ $e->student_id }}" @selected(old('student_id') == $e->student_id)>{{ $e->student->name }} · {{ $e->classroomTerm->name }} · {{ $e->student->nis }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">Jenis ujian
                <select class="form-input" name="exam_type" required>
                    <option value="1_juz">1 Juz</option>
                    <option value="5_juz" @selected(old('exam_type') === '5_juz')>5 Juz</option>
                </select>
            </label>
            <div class="flex gap-4">
                @foreach(['juz_start','juz_end'] as $field)
                    <label class="flex-1"><span>{{ $loop->first ? 'Juz yang diuji' : 'Sampai juz' }}</span>
                        <select class="form-input" name="{{ $field }}" required>
                            <option value="">Pilih juz</option>
                            @foreach(range(1,30) as $j)
                                <option @selected(old($field) == $j)>{{ $j }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
            <p role="status" class="text-theme-sm"></p>
            <button class="rounded-xl bg-success-700 text-white px-4 py-3 disabled:opacity-50">Kirim Pengajuan</button>
        </form>
        <section class="card p-6 space-y-4">
            <h2 class="font-semibold">Menunggu ujian ({{ $pending->count() }})</h2>
            @forelse($pending as $item)
                <div class="border-b border-line pb-3">{{ $item->enrollment->student->name }} · {{ $item->range_label }}
                    <p class="text-theme-sm text-muted">{{ $item->created_at->format('d/m/Y H:i') }}</p>
                </div>
            @empty
                <p class="text-muted">Belum ada pengajuan yang menunggu ujian.</p>
            @endforelse
        </section>
    </div>
    <script>
    (() => {
        const form = document.getElementById('submission');
        const {exam_type: type, juz_start: start, juz_end: end} = form.elements;
        const hint = form.querySelector('p:last-of-type');
        function check() {
            const five = type.value === '5_juz';
            start.previousElementSibling.textContent = five ? 'Dari juz' : 'Juz yang diuji';
            end.disabled = end.parentElement.hidden = !five;
            const count = start.value && end.value ? Math.abs(start.value - end.value) + 1 : 0;
            const invalid = five && count > 0 && count !== 5;
            hint.textContent = !five ? '' : !count ? 'Pilih 5 juz berurutan, naik atau turun.' :
                invalid ? 'Rentang berisi ' + count + ' juz. Ubah menjadi tepat 5 juz.' : 'Rentang tepat 5 juz.';
            hint.style.color = invalid ? 'var(--ui-danger-ink)' : 'var(--ui-muted)';
            end.setCustomValidity(invalid ? hint.textContent : '');
            form.querySelector('button').disabled = five && count !== 5;
        }
        form.addEventListener('change', check);
        check();
    })();
    </script>
</x-layouts.portal>
