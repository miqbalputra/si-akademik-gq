<x-layouts.portal title="Monitoring Input Diniyyah" portalLabel="Portal Manajemen" breadcrumb="Monitoring Diniyyah">
    <div class="space-y-6">
        <header class="school-dashboard-hero p-6 sm:p-8">
            <div class="relative z-10">
                <h1 class="mt-3 text-on-primary ui-page-title">Monitoring Input Nilai Diniyyah</h1>
                <p class="mt-2 max-w-2xl text-theme-sm font-normal text-on-primary/80">Pantau kelengkapan per mapel dan buka akses revisi setelah wali kelas mengunci leger.</p>
            </div>
        </header>

        @if (session('status'))
            <div class="inline-feedback inline-feedback-success" role="status" aria-live="polite">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="inline-feedback inline-feedback-error" role="alert">
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        @php
            $totalSets = $summaries->count();
            $completeSets = $summaries->filter(fn ($summary) => $summary['progress_percentage'] >= 100 && ! $summary['assessment_set']->missingExamName())->count();
            $incompleteStudents = $summaries->sum('incomplete_students');
            $revisionCount = $summaries->filter(fn ($summary) => $openRevisions->contains($summary['assessment_set']->id))->count();
        @endphp

        <section class="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Ringkasan monitoring">
            <div class="metric-card"><p class="metric-label ui-metric-label">Set ditampilkan</p><p class="metric-value">{{ $totalSets }}</p></div>
            <div class="metric-card border-success-line bg-success-soft"><p class="metric-label text-success-ink ui-metric-label">Set lengkap</p><p class="metric-value text-success-ink">{{ $completeSets }}</p></div>
            <div class="metric-card border-danger-line bg-danger-soft"><p class="metric-label text-danger-ink ui-metric-label">Santri kurang nilai</p><p class="metric-value text-danger-ink">{{ $incompleteStudents }}</p></div>
            <div class="metric-card border-warning-line bg-warning-soft"><p class="metric-label text-warning-ink ui-metric-label">Akses revisi dibuka</p><p class="metric-value text-warning-ink">{{ $revisionCount }}</p></div>
        </section>

        <section class="card-lg p-5 sm:p-6" aria-labelledby="monitoring-filter-heading">
            <div class="mb-4">
                <p class="text-theme-xs font-normal uppercase text-warning-ink">Filter data</p>
                <h2 id="monitoring-filter-heading" class="mt-1 text-heading ui-form-title">Temukan set penilaian</h2>
            </div>
            <form method="GET" class="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label for="monitoring-classroom" class="mb-1.5 block text-body ui-form-label">Kelas</label>
                    <select id="monitoring-classroom" name="classroom" class="form-input min-h-11 text-theme-sm font-normal">
                        <option value="">Semua kelas</option>
                        @foreach ($classrooms as $classroom)
                            <option value="{{ $classroom }}" @selected(request('classroom') === $classroom)>{{ $classroom }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="monitoring-subject" class="mb-1.5 block text-body ui-form-label">Mapel</label>
                    <select id="monitoring-subject" name="subject" class="form-input min-h-11 text-theme-sm font-normal">
                        <option value="">Semua mapel</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject }}" @selected(request('subject') === $subject)>{{ $subject }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="monitoring-status" class="mb-1.5 block text-body ui-form-label">Status</label>
                    <select id="monitoring-status" name="status" class="form-input min-h-11 text-theme-sm font-normal">
                        <option value="">Semua status</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ \App\Support\UiLabel::statusLabel($status) }}</option>
                        @endforeach
                    </select>
                </div>
                <label for="monitoring-attention" class="flex min-h-11 items-center gap-2.5 rounded-xl border border-line bg-surface-subtle px-4 ui-form-label">
                    <input id="monitoring-attention" type="checkbox" name="needs_attention" value="1" @checked(request()->boolean('needs_attention')) class="h-4 w-4 rounded border-line-strong text-warning-ink focus:ring-warning-500">
                    <span class="text-theme-xs font-normal text-body">Perlu perhatian</span>
                </label>
                <div class="flex gap-2">
                    <button type="submit" class="btn btn-primary min-h-11 flex-1 text-theme-sm font-medium">Filter</button>
                    <a href="{{ route('diniyyah.monitoring.index') }}" class="btn btn-outline min-h-11 flex-1 text-theme-sm font-medium">Reset</a>
                </div>
            </form>
        </section>

        <section class="grid gap-5 md:grid-cols-2 xl:grid-cols-3" aria-label="Daftar set penilaian">
            @forelse ($summaries as $summary)
                @php
                    $assessmentSet = $summary['assessment_set'];
                    $progress = $summary['progress_percentage'];
                    $isComplete = $progress >= 100;
                @endphp
                <article class="action-card flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="truncate text-heading ui-card-title">{{ $assessmentSet->title }}</h2>
                                <p class="mt-1 text-theme-xs font-normal text-muted">{{ $summary['classroom_name'] }} &middot; {{ $summary['subject_name'] }}</p>
                                <p class="mt-1 truncate text-theme-xs font-normal text-soft">{{ implode(', ', $summary['teacher_names']) ?: 'Guru belum ditentukan' }}</p>
                            </div>
                            <span class="status-badge status-badge-{{ $isComplete && !$assessmentSet->missingExamName() ? 'success' : 'warning' }} shrink-0 text-theme-xs font-medium">
                                {{ $openRevisions->contains($assessmentSet->id) ? 'Revisi dibuka' : ($isComplete && !$assessmentSet->missingExamName() ? 'Lengkap' : 'Belum lengkap') }}
                            </span>
                        </div>

                        <div class="mt-5" aria-label="Progress {{ $progress }} persen">
                            <div class="mb-1 flex justify-between text-theme-xs font-normal text-muted">
                                <span>{{ $summary['complete_students'] }} lengkap</span><span>{{ $progress }}%</span>
                            </div>
                            <div class="h-2.5 overflow-hidden rounded-full bg-surface-muted">
                                <div class="h-full rounded-full {{ $isComplete ? 'bg-success-500' : 'bg-warning-500' }}" style="width: {{ $progress }}%"></div>
                            </div>
                        </div>

                        <dl class="mt-5 grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-xl bg-surface-subtle p-2"><dt class="metric-label">Santri</dt><dd class="mt-1 text-theme-sm font-medium text-heading">{{ $summary['total_students'] }}</dd></div>
                            <div class="rounded-xl border border-success-line bg-success-soft p-2"><dt class="metric-label text-success-ink">Lengkap</dt><dd class="mt-1 text-theme-sm font-medium text-success-ink">{{ $summary['complete_students'] }}</dd></div>
                            <div class="rounded-xl border border-danger-line bg-danger-soft p-2"><dt class="metric-label text-danger-ink">Kurang</dt><dd class="mt-1 text-theme-sm font-medium text-danger-ink">{{ $summary['incomplete_students'] }}</dd></div>
                        </dl>
                    </div>

                    <div class="mt-5 border-t border-line pt-4">
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('guru.diniyyah-scores.edit', $assessmentSet) }}" class="btn btn-outline min-h-11 text-theme-sm font-medium">Cek Nilai</a>
                            @can('update', $assessmentSet)
                                <a href="{{ url('/admin/diniyyah-assessment-sets/'.$assessmentSet->id.'/edit') }}" class="btn btn-secondary min-h-11 text-theme-sm font-medium">Edit Set</a>
                            @endcan
                        </div>

                        @if (auth()->user()?->hasAnyRole(['admin', 'kabag_diniyyah']) && $lockedClasses->contains($assessmentSet->classSubject->classroom_term_id) && !$openRevisions->contains($assessmentSet->id))
                            <form method="POST" action="{{ route('diniyyah.assessment-sets.revision', $assessmentSet) }}" class="mt-4 space-y-2 border-t border-line pt-4">
                                @csrf
                                <label class="ui-field" for="grant-notes-{{ $assessmentSet->id }}">Catatan revisi (opsional)</label>
                                <textarea id="grant-notes-{{ $assessmentSet->id }}" name="notes" rows="2" maxlength="1000" class="form-input text-theme-sm"></textarea>
                                <button type="submit" class="btn btn-outline w-full">Buka Akses Revisi Nilai</button>
                            </form>
                        @elseif (auth()->user()?->hasAnyRole(['admin', 'kabag_diniyyah']) && !$lockedClasses->contains($assessmentSet->classSubject->classroom_term_id) && $summary['status'] === 'submitted')
                            <div class="mt-4 space-y-3 border-t border-line pt-4">
                                <form method="POST" action="{{ route('diniyyah.assessment-sets.approve', $assessmentSet) }}" class="space-y-2">
                                    @csrf
                                    <label class="sr-only ui-form-label" for="approve-notes-{{ $assessmentSet->id }}">Catatan persetujuan</label>
                                    <textarea id="approve-notes-{{ $assessmentSet->id }}" name="notes" rows="2" class="form-input text-theme-sm font-normal" placeholder="Catatan persetujuan..."></textarea>
                                    <button type="submit" class="btn min-h-11 w-full bg-success-600 text-white hover:bg-success-700 text-theme-sm font-medium">Validasi</button>
                                </form>
                                <form method="POST" action="{{ route('diniyyah.assessment-sets.revision', $assessmentSet) }}" class="space-y-2">
                                    @csrf
                                    <label class="sr-only ui-form-label" for="revision-notes-{{ $assessmentSet->id }}">Catatan perbaikan</label>
                                    <textarea id="revision-notes-{{ $assessmentSet->id }}" name="notes" rows="2" class="form-input text-theme-sm font-normal" placeholder="Catatan perbaikan..."></textarea>
                                    <button type="submit" class="btn min-h-11 w-full border border-warning-line bg-warning-soft text-warning-ink hover:bg-warning-soft-strong text-theme-sm font-medium">Kembalikan untuk revisi</button>
                                </form>
                            </div>
                        @elseif (auth()->user()?->hasAnyRole(['admin', 'kabag_diniyyah']) && !$lockedClasses->contains($assessmentSet->classSubject->classroom_term_id) && $summary['status'] === 'validated')
                            <form method="POST" action="{{ route('diniyyah.assessment-sets.revision', $assessmentSet) }}" class="mt-4 space-y-2 border-t border-line pt-4">
                                @csrf
                                <label class="sr-only ui-form-label" for="reopen-notes-{{ $assessmentSet->id }}">Alasan pembukaan revisi</label>
                                <textarea id="reopen-notes-{{ $assessmentSet->id }}" name="notes" rows="2" class="form-input text-theme-sm font-normal" placeholder="Alasan pembukaan revisi..." @required($assessmentSet->sent_to_homeroom_at !== null)></textarea>
                                <button type="submit" class="btn min-h-11 w-full border border-warning-line bg-warning-soft text-warning-ink hover:bg-warning-soft-strong text-theme-sm font-medium">Buka ulang untuk revisi</button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <div class="empty-state md:col-span-2 xl:col-span-3">
                    <p class="text-theme-sm font-normal text-body">Belum ada set penilaian yang sesuai filter.</p>
                    <p>Ubah filter atau periksa kembali periode input nilai.</p>
                </div>
            @endforelse
        </section>
    </div>
</x-layouts.portal>
