<x-layouts.portal title="Input Nilai Diniyyah" portalLabel="Portal Guru" breadcrumb="Input Nilai">
    <header class="portal-page-header animate-fade-in-up">
        <div>
            <h1 class="mt-2 text-heading ui-page-title">Input Nilai Diniyyah</h1>
            @if ($gradeInputOpen)
                <p class="mt-2 text-theme-sm text-body">Nilai tersimpan otomatis dan langsung terlihat oleh wali kelas.</p>
            @endif
        </div>
        <a class="btn btn-outline" href="{{ route('guru.report-workflow', ['classroom_term_id' => $classroomId]) }}">Alur Nilai &amp; Rapor</a>
    </header>

    @if ($gradeInputOpen)
        @include('partials.diniyyah-grade-flow', ['steps' => ['Isi atau perbaiki nilai', 'Nilai otomatis tersimpan', 'Wali kelas kunci leger']])
    @endif

    @include('guru.partials.grade-input-closed')

    @if (session('status'))
        <div class="inline-feedback inline-feedback-success mb-4" role="status">{{ session('status') }}</div>
    @endif

    @php
        $tasks = $assessmentSets->mapWithKeys(function ($set) use ($summaries, $frozenClassrooms, $editableSets) {
            $summary = $summaries[$set->id] ?? [];
            $isComplete = ($summary['total_students'] ?? 0) > 0 && ($summary['incomplete_students'] ?? 1) === 0 && ! $set->missingExamName();
            $isFrozen = $frozenClassrooms[$set->classSubject->classroom_term_id] ?? false;
            $canEdit = in_array($set->id, $editableSets, true);
            $needsExamName = $canEdit && $set->missingExamName();
            $needsAction = $canEdit && (! $isComplete || $isFrozen);

            [$label, $action] = match (true) {
                $canEdit && $isFrozen => ['Akses revisi dibuka', 'Perbaiki Nilai'],
                $isFrozen => ['Leger terkunci', 'Lihat Nilai'],
                $needsExamName => ['Nama ujian belum diisi', 'Isi Nama Ujian'],
                $canEdit && $isComplete => ['Lengkap', 'Tinjau Nilai'],
                $canEdit => ['Perlu isi nilai', 'Isi Nilai'],
                default => [\App\Support\UiLabel::statusLabel($set->status), 'Lihat Nilai'],
            };

            return [$set->id => compact('label', 'action', 'needsAction', 'needsExamName', 'isComplete')];
        });
    @endphp

    <!-- Stats Overview -->
    <section class="mb-8 grid grid-cols-3 gap-3 animate-fade-in-up" style="animation-delay:100ms;">
        <div class="metric-card text-center transition-transform hover:scale-[1.02]">
            <p class="metric-label ui-metric-label">Penilaian</p>
            <p class="metric-value">{{ $assessmentSets->count() }}</p>
        </div>
        <div class="metric-card border-warning-line bg-warning-soft/70 text-center transition-transform hover:scale-[1.02]">
            <p class="metric-label text-warning-ink ui-metric-label">Perlu Tindakan</p>
            <p class="metric-value text-warning-ink">{{ $tasks->where('needsAction', true)->count() }}</p>
        </div>
        <div class="metric-card border-brand-line bg-brand-soft/70 text-center transition-transform hover:scale-[1.02]">
            <p class="metric-label text-brand-ink ui-metric-label">Lengkap</p>
            <p class="metric-value text-brand-ink">{{ $tasks->where('isComplete', true)->count() }}</p>
        </div>
    </section>

    @include('partials.upcoming-school-alerts', [
        'upcomingAlerts' => $upcomingAlerts ?? collect(),
        'heading' => 'Pengingat 7 Hari ke Depan',
        'subheading' => 'Libur sekolah dan event yang perlu diperhatikan guru minggu ini.',
    ])

    @include('partials.upcoming-school-events', [
        'schoolEvents' => $schoolEvents ?? collect(),
        'heading' => 'Agenda Sekolah untuk Guru',
        'subheading' => 'Agenda sekolah dan kegiatan yang dibagikan admin untuk guru.',
    ])

    <!-- Active Tasks Header -->
    <div class="section-title mt-8 animate-fade-in-up" style="animation-delay:200ms;">
        <h2>Daftar Mata Pelajaran</h2>
    </div>

    <!-- Task List -->
    <section class="space-y-4 animate-fade-in-up" style="animation-delay:250ms;" data-revision-access="{{ route('guru.diniyyah-scores.revision-access') }}">
        @forelse ($assessmentSets as $assessmentSet)
            @php
                $summary = $summaries[$assessmentSet->id] ?? null;
                $progress = $summary['progress_percentage'] ?? 0;
                $task = $tasks[$assessmentSet->id];
                $badgeClass = match (true) {
                    $task['needsAction'] => 'border-warning-line bg-warning-soft text-warning-ink',
                    $task['isComplete'] => 'border-success-line bg-success-soft text-success-ink',
                    default => 'border-brand-line bg-brand-soft text-brand-ink',
                };
            @endphp

            <article class="action-card group rounded-2xl p-5 sm:p-6" @if(!in_array($assessmentSet->id, $editableSets, true)) data-locked-set="{{ $assessmentSet->id }}" @endif>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-heading group-hover:text-school-700 transition-colors ui-card-title">
                            {{ $assessmentSet->classSubject?->subject?->name ?? $assessmentSet->title }}
                        </h2>
                        <p class="mt-1 text-theme-sm font-normal text-muted">
                            {{ $assessmentSet->classSubject?->classroomTerm?->name }}
                            · {{ $assessmentSet->classSubject?->classroomTerm?->academicTerm?->kkm_label }}
                            @if ($ledgerId = $assessmentSet->classSubject?->classroomTerm?->diniyyahLedgerSnapshots->first()?->id)
                                · Leger #{{ $ledgerId }}
                            @endif
                        </p>
                        @if ($task['needsExamName'] && $assessmentSet->status === 'needs_revision')
                            <p class="mt-1 text-theme-sm font-medium text-warning-ink">Nama ujian wajib diisi</p>
                        @elseif ($assessmentSet->classSubject?->subject?->isPraktikIbadah() && filled($assessmentSet->tested_material) && !$assessmentSet->missingExamName())
                            <p class="mt-1 text-theme-sm text-body">{{ $assessmentSet->tested_material }}</p>
                        @endif
                    </div>
                    <span class="rounded-full border px-3 py-1 {{ $badgeClass }} text-theme-xs font-medium">
                        {{ $task['label'] }}
                    </span>
                </div>

                <div class="mt-5">
                    <div class="mb-2 flex justify-between text-theme-xs font-normal text-muted">
                        <span>{{ $summary['complete_students'] ?? 0 }} dari {{ $summary['total_students'] ?? 0 }} santri dinilai</span>
                        <span class="{{ $task['isComplete'] ? 'text-success-ink' : 'text-school-600' }}">{{ $progress }}%</span>
                    </div>
                    <div class="h-2.5 overflow-hidden rounded-full bg-surface-muted">
                        <div class="h-full rounded-full {{ $task['isComplete'] ? 'bg-success-500' : 'bg-neon' }}" style="width: {{ $progress }}%"></div>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap gap-2 text-theme-xs font-normal uppercase text-muted">
                    <span class="badge text-theme-xs font-medium">{{ $assessmentSet->components->count() }} komponen nilai</span>
                    <span class="badge text-theme-xs font-medium">KKM {{ $assessmentSet->kkm ?? 'menunggu ACC' }}</span>
                </div>
                
                <div class="mt-5 flex gap-3">
                    <a href="{{ route('guru.diniyyah-scores.edit', $assessmentSet) }}" class="btn {{ $task['needsAction'] ? 'btn-primary' : 'btn-outline' }} flex-1 text-theme-sm font-medium">
                        {{ $task['action'] }}
                    </a>
                </div>
            </article>
        @empty
            <div class="empty-state p-10">
                <svg class="mx-auto h-12 w-12 text-soft mb-3" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                </svg>
                <p class="text-theme-sm font-normal">Belum ada mata pelajaran yang ditugaskan kepada Anda.</p>
            </div>
        @endforelse
    </section>
</x-layouts.portal>
