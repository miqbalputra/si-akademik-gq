<x-layouts.portal :title="'Alur Nilai & Rapor'" portalLabel="Portal Guru" :breadcrumb="'Rapor / Alur Nilai & Rapor'">
    <div class="space-y-5">
        <header>
            @if ($classroom)
                <h1 class="ui-page-title text-heading">{{ $classroom->name }}</h1>
                <p class="mt-2 text-muted">{{ $classroom->academicTerm?->kkm_label }}</p>
            @else
                <h1 class="ui-page-title text-heading">Pilih kelas</h1>
            @endif
        </header>

        @if (session('status'))<div class="inline-feedback inline-feedback-success" role="status">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="inline-feedback inline-feedback-error" role="alert">{{ $errors->first() }}</div>@endif

        @if (!$classroom || $classrooms->count() > 1)
        <section class="card-lg p-4 sm:p-5">
            @if ($classrooms->isNotEmpty())
                @if ($classroom)
                    <details>
                        <summary class="font-medium text-brand-ink">Ganti kelas atau semester</summary>
                @endif
                <form action="{{ route('guru.report-workflow') }}" method="GET" class="flex flex-wrap items-end gap-3 {{ $classroom ? 'mt-3' : '' }}">
                    <label class="ui-field min-w-0 w-full sm:w-auto sm:flex-1">
                        <span>Kelas dan semester</span>
                        <select class="form-input" name="classroom_term_id" required>
                            <option value="">Pilih kelas</option>
                            @foreach ($classrooms as $option)
                                <option value="{{ $option->id }}" @selected($classroom?->id === $option->id)>{{ $option->name }} · {{ $option->academicTerm?->kkm_label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn {{ $classroom ? 'btn-outline' : 'btn-primary' }}" type="submit">{{ $classroom ? 'Lihat kelas' : 'Tampilkan alur' }}</button>
                </form>
                @if ($classroom)
                    </details>
                @endif
            @else
                <p class="text-muted">Belum ada kelas dengan penugasan Diniyyah atau wali kelas yang aktif.</p>
            @endif
        </section>
        @endif

        @if ($classroom)
            @if ($details['isHomeroom'])
                <div data-diniyyah-live-url="{{ route('guru.report-workflow.diniyyah', $classroom) }}">
                    @include('guru.report-workflow.diniyyah-live', $details)
                </div>
                @if ($details['frozen'])
                    <div data-diniyyah-report-actions @if($details['revisions']->isNotEmpty()) hidden @endif class="space-y-5">
                        @include('guru.report-workflow.reports', $details)
                    </div>
                @else
                    @include('guru.report-workflow.class-progress', $details)
                @endif
            @endif

            @if ($details['ownSubjects']->isNotEmpty())
                <section class="card-lg space-y-3 p-4 sm:p-5" aria-labelledby="my-assessments">
                    <h2 id="my-assessments" class="ui-card-title text-heading">Penilaian yang Anda isi</h2>
                    <ul class="divide-y divide-line">
                        @foreach ($details['ownSubjects'] as $subject)
                            @forelse ($subject->assessmentSets as $set)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <a class="font-medium text-brand-ink hover:underline" href="{{ route('guru.diniyyah-scores.edit', $set) }}">{{ $subject->subject?->name ?? $set->title }}@if(filled($set->tested_material) && $set->tested_material !== '-' && ! $set->missingExamName()) · {{ $set->tested_material }}@endif</a>
                                    @if($set->missingExamName())<span class="text-theme-sm text-warning-ink">Nama ujian belum diisi</span>@endif
                                </li>
                            @empty
                                <li class="py-2 text-muted">{{ $subject->subject?->name }} · Set penilaian belum dibuat</li>
                            @endforelse
                        @endforeach
                    </ul>
                    <p class="text-theme-sm text-muted">Nilai tersimpan otomatis dan dapat diedit sampai wali kelas mengunci leger Diniyyah.</p>
                    <div class="flex flex-wrap gap-2">
                        <a class="btn {{ $details['isHomeroom'] ? 'btn-outline' : 'btn-primary' }}" href="{{ route('guru.diniyyah-scores.index', ['classroom_term_id' => $classroom->id]) }}">Buka input nilai kelas</a>
                        <a class="btn btn-outline" href="{{ route('guru.kkm.index') }}">Lihat KKM</a>
                    </div>
                </section>
            @endif
        @endif
    </div>
</x-layouts.portal>
