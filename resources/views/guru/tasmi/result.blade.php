<x-layouts.portal title="Hasil Tasmi'" portalLabel="Portal Guru" breadcrumb="Isi hasil">
    <a class="text-success-ink" href="{{ route('guru.tasmi.index') }}">← Kembali ke antrean</a>
    <form id="result-form" class="card mt-4 p-6 space-y-4 max-w-2xl" method="POST" action="{{ route('guru.tasmi.finish', $item) }}">
        @csrf
        <h1 class="ui-card-title">{{ $item->enrollment->student->name }} · {{ $item->range_label }}</h1>
        <p class="text-muted">{{ $item->enrollment->classroomTerm->name }} · Pengaju {{ $item->teacher->name }}</p>
        @foreach($errors->all() as $error) <p role="alert" class="text-danger-ink">{{ $error }}</p> @endforeach
        <label class="block">Tanggal Tasmi' (Masehi)
            <input class="form-input" type="date" name="exam_date" value="{{ old('exam_date', now()->toDateString()) }}" required>
        </label>
        <p class="text-muted">Hijriyah · <output aria-live="polite"></output></p>
        <label class="block">Hasil
            <select class="form-input" name="result" required>
                <option value="">Pilih hasil</option>
                <option value="pass" @selected(old('result') === 'pass')>Lulus</option>
                <option value="fail" @selected(old('result') === 'fail')>Tidak Lulus</option>
            </select>
        </label>
        <label hidden>Predikat
            <select class="form-input" name="predicate" required disabled>
                <option value="">Pilih predikat</option>
                @foreach(\App\Models\TasmiRecord::passingOptions() as $key => $label)
                    <option value="{{ $key }}" @selected(old('predicate') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="block">Catatan tambahan (opsional)
            <textarea class="form-input" name="notes" maxlength="1000">{{ old('notes') }}</textarea>
        </label>
        <button class="rounded-xl bg-success-700 text-white px-4 py-3">Simpan hasil</button>
    </form>
    <script>
    (() => {
        const form = document.getElementById('result-form');
        const {exam_date: date, result, predicate} = form.elements;
        const output = form.querySelector('output');
        function toggle() {
            predicate.disabled = predicate.parentElement.hidden = result.value !== 'pass';
        }
        async function convert() {
            const value = date.value;
            output.value = value ? 'Menghitung…' : '—';
            if (!value) return;
            let label;
            try {
                const response = await fetch(@json(route('guru.tasmi.hijri-date')) + '?date=' + encodeURIComponent(value));
                if (response.ok) label = (await response.json()).hijri_date;
            } catch {}
            if (value === date.value) output.value = label || 'Tanggal Hijriyah belum tersedia.';
        }
        result.addEventListener('change', toggle);
        date.addEventListener('change', convert);
        toggle();
        convert();
    })();
    </script>
</x-layouts.portal>
