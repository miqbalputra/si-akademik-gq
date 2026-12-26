@use('App\Services\TahfidzReportSources')
@use('App\Services\TahfidzReportWorkflow')

@php
    $fields = TahfidzReportWorkflow::FIELDS;
@endphp

<x-layouts.portal title="Nilai Tahfidz Rapor" portalLabel="Portal Guru" breadcrumb="Nilai Tahfidz Rapor">
    <div class="space-y-5">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="ui-page-title text-heading">Isi nilai Tahfidz</h1>
                <p class="mt-2 text-muted">{{ $selfSelection ? 'Pilih kelas, lalu nama santri untuk mulai mengisi nilai.' : 'Pilih kelas dan santri halaqoh Anda untuk mengisi nilainya.' }}</p>
            </div>
            @if ($canDownloadReport || $readyToSend->isNotEmpty())
                <div class="flex flex-wrap gap-2">
                    @if ($readyToSend->isNotEmpty())
                        <a class="btn btn-outline" href="#kirim-nilai">Siap dikirim ({{ $readyToSend->count() }})</a>
                    @endif
                    @if ($canDownloadReport)
                        <a class="btn btn-outline" href="#unduh-laporan-nilai">Unduh laporan nilai</a>
                    @endif
                </div>
            @endif
        </header>

        @include('guru.partials.grade-input-closed')

        @if (session('status'))
            <div class="inline-feedback inline-feedback-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="inline-feedback inline-feedback-error" role="alert">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        @if ($term)
            <section class="card-lg grid gap-4 p-4 sm:p-5 lg:grid-cols-2" aria-label="Semester dan kelas">
                <form method="GET" action="{{ route('guru.tahfidz-report.index') }}" class="flex flex-wrap items-end gap-2">
                    <label class="ui-field min-w-0 flex-1">
                        <span>Semester</span>
                        <select class="form-input" name="academic_term_id" required>
                            @foreach ($terms as $option)
                                <option value="{{ $option->id }}" @selected($term->is($option))>{{ $option->academicYear?->name }} · {{ $option->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn btn-outline" type="submit">Ganti semester</button>
                </form>
                @if ($classrooms->isNotEmpty())
                    <form method="GET" action="{{ route('guru.tahfidz-report.index').'#pilih-santri' }}" class="flex flex-wrap items-end gap-2">
                        <input type="hidden" name="academic_term_id" value="{{ $term->id }}">
                        <label class="ui-field min-w-0 flex-1">
                            <span>Kelas santri</span>
                            <select class="form-input" name="classroom_term_id" onchange="this.form.requestSubmit()">
                                <option value="">Semua kelas</option>
                                @foreach ($classrooms as $option)
                                    <option value="{{ $option->id }}" @selected($classroom?->is($option))>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <noscript><button class="btn btn-outline" type="submit">Tampilkan kelas</button></noscript>
                    </form>
                @endif
            </section>
        @endif

        @if ($classroom)
            @php
                $classLocked = $lockedClasses[$classroom->id];
                $ownedEnrollments = $enrollments->keyBy('id');
                $canChoose = $gradeInputOpen && !$classLocked && ($enrollments->isNotEmpty()
                    || ($selfSelection && $candidates->contains(fn ($candidate) => !$candidateTeachers->get($candidate->student_id))));
                $otherTeachers = $candidates->filter(fn ($candidate) => !$ownedEnrollments->has($candidate->id)
                    && $candidateTeachers->get($candidate->student_id));
            @endphp
            <section id="pilih-santri" class="card-lg scroll-mt-36 space-y-3 p-4 sm:scroll-mt-24 sm:p-5" aria-labelledby="pilih-santri-heading">
                <h2 id="pilih-santri-heading" class="ui-card-title text-heading">Pilih santri dari {{ $classroom->name }}</h2>
                @if ($gradeInputOpen && $revisionClasses->contains($classroom->id))
                    <p class="inline-feedback inline-feedback-warning">Revisi Tahfidz dibuka. Perbaiki nilai santri yang perlu dikoreksi, simpan, lalu kirim ke wali kelas untuk diperiksa.</p>
                @endif
                @if ($classLocked)
                    <p class="text-theme-sm text-muted">Rekap nilai atau rapor kelas ini sudah dikunci. Nilai yang tersimpan dapat dilihat dari daftar Anda.</p>
                @elseif ($gradeInputOpen)
                    <p class="text-theme-sm text-muted">Pilihan bertanda “Terkunci” menampilkan nama guru pengampu. Hubungi guru tersebut jika ada santri yang keliru dipilih.</p>
                @endif
                @if ($gradeInputOpen)
                <form method="{{ $selfSelection ? 'POST' : 'GET' }}" action="{{ $selfSelection ? route('guru.tahfidz-report.claim', $classroom) : route('guru.tahfidz-report.index').'#isi-nilai' }}" class="flex flex-wrap items-end gap-3">
                    @if ($selfSelection)
                        @csrf
                    @else
                        <input type="hidden" name="academic_term_id" value="{{ $term->id }}">
                        <input type="hidden" name="classroom_term_id" value="{{ $classroom->id }}">
                    @endif
                    <label class="ui-field min-w-0 w-full sm:flex-1">
                        <span>Nama dan NIS santri</span>
                        <select name="enrollment_id" class="form-input" required>
                            <option value="">Pilih nama santri</option>
                            @foreach ($candidates as $candidate)
                                @php
                                    $mine = $ownedEnrollments->has($candidate->id);
                                    $owner = $candidateTeachers->get($candidate->student_id);
                                    $unavailable = $classLocked || !($mine || ($selfSelection && !$owner));
                                    $label = match (true) {
                                        $mine => $selfSelection ? ' · Pilihan Anda' : ' · Halaqoh Anda',
                                        $owner !== null => ' · Terkunci · Pengampu: '.$owner->name,
                                        !$selfSelection => ' · Pengampu belum ditetapkan',
                                        default => '',
                                    };
                                @endphp
                                <option value="{{ $candidate->id }}" @disabled($unavailable) @selected(!$unavailable && old('enrollment_id', $selectedEnrollment?->id) == $candidate->id)>
                                    {{ $candidate->student->name }} · NIS {{ $candidate->student->nis ?? '—' }}{{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn btn-primary" type="submit" @disabled(!$canChoose)>{{ $selfSelection ? 'Pilih santri dan isi nilai' : 'Buka form nilai' }}</button>
                </form>
                @endif
                @if ($otherTeachers->isNotEmpty())
                    <details class="text-theme-sm text-muted">
                        <summary class="w-fit cursor-pointer rounded-sm font-medium text-brand-ink focus-visible:outline-2">Lihat guru pengampu · {{ $otherTeachers->count() }} santri</summary>
                        <dl class="mt-2 divide-y divide-line rounded-lg bg-surface-subtle px-3">
                            @foreach ($otherTeachers as $candidate)
                                <div class="flex flex-wrap justify-between gap-x-3 gap-y-1 py-2">
                                    <dt>{{ $candidate->student->name }} · NIS {{ $candidate->student->nis ?? '—' }}</dt>
                                    <dd class="font-medium text-heading">{{ $candidateTeachers[$candidate->student_id]->name }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </details>
                @endif
            </section>
        @endif

        @if ($enrollments->isEmpty())
            <section class="card-lg p-5">
                @if ($selfSelection)
                    <h2 class="ui-card-title text-heading">Belum ada santri pilihan Anda{{ $classroom ? ' di kelas ini' : '' }}</h2>
                    <p class="mt-2 text-muted">{{ $classrooms->isEmpty() ? 'Minta Admin memeriksa profil guru dan daftar santri semester ini.' : 'Santri yang Anda pilih akan tampil di sini.' }}</p>
                @else
                    <h2 class="ui-card-title text-heading">{{ $term ? 'Belum ada anggota halaqoh' : 'Belum ada semester' }}</h2>
                    <p class="mt-2 text-muted">{{ $term ? 'Jika Anda mengampu halaqoh semester ini, minta Kabag Tahfidz memeriksa daftar anggotanya.' : 'Minta Admin memilih semester untuk pengisian nilai.' }}</p>
                @endif
            </section>
        @else
            @php
                $classFilters = array_filter(['academic_term_id' => $term->id, 'classroom_term_id' => $classroom?->id]);
                $fieldLabels = array_values($fields);
                $readyEnrollmentIds = $readyToSend->keyBy('id');
                $statusLabels = TahfidzReportSources::STATUS_LABELS;
            @endphp

            @if ($selectedEnrollment)
                @php $entry = $states[$selectedEnrollment->id]['entry']; @endphp
                <section id="isi-nilai" class="card-lg scroll-mt-36 space-y-4 border-brand-line p-4 sm:scroll-mt-24 sm:p-5" aria-labelledby="isi-nilai-heading">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h2 class="ui-card-title text-heading" id="isi-nilai-heading">Nilai {{ $selectedEnrollment->student->name }}</h2>
                            <p class="mt-1 text-theme-sm text-muted">{{ $selectedEnrollment->classroomTerm->name }} · NIS {{ $selectedEnrollment->student->nis ?? '—' }}</p>
                        </div>
                        <a class="btn btn-outline" href="{{ route('guru.tahfidz-report.index', $classFilters).'#daftar-santri' }}">Kembali ke daftar</a>
                    </div>
                    @if (!$gradeInputOpen || $lockedClasses[$selectedEnrollment->classroom_term_id])
                        @if ($lockedClasses[$selectedEnrollment->classroom_term_id])
                            <p class="text-theme-sm text-warning-ink">Rekap nilai atau rapor kelas ini sudah dikunci.</p>
                        @endif
                        <dl class="grid grid-cols-2 gap-3 md:grid-cols-5">
                            @foreach ($fields as $field => $label)
                                <div class="rounded-lg bg-surface-subtle p-3">
                                    <dt class="text-theme-xs text-muted">{{ $label }}</dt>
                                    <dd class="mt-1 font-medium">{{ filled($values[$field]) ? $values[$field] : 'Belum diisi' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @else
                        @php
                            $juzValue = old('juz_tested', $values['juz_tested']);
                            $juzValue = is_string($juzValue) ? $juzValue : '';
                            $juzInvalid = $errors->has('juz_tested') || TahfidzReportWorkflow::hasInvalidJuzFormat($juzValue);
                        @endphp
                        <form class="space-y-4" method="POST" action="{{ route('guru.tahfidz-report.save', $selectedEnrollment) }}"
                            x-data="{ juzInvalid: @js($juzInvalid), invalidScores: {} }">
                            @csrf
                            <input type="hidden" name="version" value="{{ old('version', $entry?->version ?? 0) }}">
                            <div class="grid items-start gap-3 lg:grid-cols-2">
                                <div class="min-w-0 space-y-2">
                                    <label class="ui-field" for="juz-tested">
                                        <span>{{ $fields['juz_tested'] }}</span>
                                        <input class="form-input" id="juz-tested" name="juz_tested" type="text" maxlength="255"
                                            value="{{ $juzValue }}" placeholder="Juz 30 &amp; 29" pattern="{{ TahfidzReportWorkflow::JUZ_PATTERN }}"
                                            aria-invalid="{{ $juzInvalid ? 'true' : 'false' }}" x-bind:aria-invalid="juzInvalid.toString()"
                                            aria-describedby="juz-guide{{ $juzInvalid ? ' juz-format-error' : '' }}"
                                            x-bind:aria-describedby="juzInvalid ? 'juz-guide juz-format-error' : 'juz-guide'"
                                            x-on:input="juzInvalid = !$el.validity.valid" x-on:invalid="juzInvalid = true">
                                    </label>
                                    <p id="juz-format-error" class="inline-feedback inline-feedback-error" role="alert"
                                        x-bind:hidden="juzInvalid ? null : ''" @unless($juzInvalid) hidden @endunless>
                                        {{ $errors->first('juz_tested') ?: TahfidzReportWorkflow::JUZ_FORMAT_ERROR }}
                                    </p>
                                </div>
                                <div id="juz-guide" class="rounded-lg border border-brand-line bg-surface-subtle p-3 text-theme-sm">
                                    <p class="font-semibold text-heading">Panduan format Juz yang diujikan</p>
                                    <ul class="mt-1 space-y-1 text-muted">
                                        <li>1 juz <span class="font-medium text-heading">· Juz 30</span></li>
                                        <li>2 juz <span class="font-medium text-heading">· Juz 30 &amp; 29</span></li>
                                        <li>3 juz atau lebih <span class="font-medium text-heading">· Juz 30, 29 &amp; 28</span></li>
                                        <li>Dengan surat <span class="font-medium text-heading">· Juz 30, 29, 28 &amp; 27 (Al Hadid - Al Waqi&#039;ah)</span></li>
                                    </ul>
                                </div>
                            </div>
                            <p class="text-theme-sm text-muted">Gunakan nilai 0–100. Isi tanda <strong>-</strong> pada Sabaq, Sabqi, atau Manzil jika ujiannya tidak diadakan. Simpan dulu, lalu periksa draf yang sudah lengkap di bagian bawah daftar sebelum dikirim ke wali kelas.</p>
                            <div class="grid items-start gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                @foreach (\Illuminate\Support\Arr::except($fields, ['juz_tested']) as $field => $label)
                                    @php
                                        $score = old($field, $values[$field]);
                                        $scoreInvalid = $errors->has($field);
                                        $allowsDash = in_array($field, TahfidzReportWorkflow::OPTIONAL_EXAMS, true);
                                    @endphp
                                    <div class="min-w-0 space-y-2">
                                        <label class="ui-field" for="{{ $field }}">
                                            <span>{{ $label }}</span>
                                            <input class="form-input aria-invalid:border-danger-500" id="{{ $field }}" name="{{ $field }}"
                                                value="{{ is_scalar($score) ? $score : '' }}"
                                                @if($allowsDash)
                                                    type="text" pattern="{{ TahfidzReportWorkflow::OPTIONAL_SCORE_PATTERN }}" autocomplete="off"
                                                @else
                                                    type="number" min="0" max="100" step="0.01" inputmode="decimal"
                                                @endif
                                                aria-invalid="{{ $scoreInvalid ? 'true' : 'false' }}" @if($scoreInvalid) aria-describedby="{{ $field }}-error" @endif
                                                x-bind:aria-invalid="String(Boolean(invalidScores[$el.name]))"
                                                x-bind:aria-describedby="invalidScores[$el.name] ? $el.name + '-error' : null"
                                                x-init="invalidScores[$el.name] = @js($scoreInvalid) || !$el.validity.valid"
                                                x-on:input="invalidScores[$el.name] = !$el.validity.valid"
                                                x-on:invalid="invalidScores[$el.name] = true">
                                        </label>
                                        <p id="{{ $field }}-error" class="text-theme-xs text-danger-ink" role="alert"
                                            x-bind:hidden="invalidScores['{{ $field }}'] ? null : ''" @unless($scoreInvalid) hidden @endunless>
                                            {{ $allowsDash ? TahfidzReportWorkflow::OPTIONAL_SCORE_ERROR : 'Masukkan nilai 0–100, maksimal 2 angka desimal.' }}
                                        </p>
                                    </div>
                                @endforeach
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button class="btn btn-primary" type="submit" x-bind:disabled="juzInvalid || Object.values(invalidScores).some(Boolean)">Simpan sementara</button>
                            </div>
                        </form>
                    @endif
                </section>
            @endif

            <section id="daftar-santri" class="card-lg scroll-mt-36 sm:scroll-mt-24" aria-labelledby="class-heading">
                <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-line p-4 sm:p-5">
                    <h2 class="ui-card-title text-heading" id="class-heading">{{ $selfSelection ? 'Santri pilihan Anda'.($classroom ? ' · '.$classroom->name : '') : ($classroom?->name ?? 'Santri halaqoh Anda') }}</h2>
                    <p class="text-theme-sm text-muted">{{ $enrollments->count() }} santri</p>
                </div>
                <ul class="divide-y divide-line">
                    @foreach ($enrollments as $enrollment)
                        @php
                            $state = $states[$enrollment->id];
                            $filled = collect($state['values'])->filter(fn ($value) => filled($value))->count();
                            $locked = !$gradeInputOpen || $lockedClasses[$enrollment->classroom_term_id];
                            $status = $readyEnrollmentIds->has($enrollment->id) ? 'Siap dikirim' : ($statusLabels[$state['status']] ?? ($filled ? 'Belum lengkap' : 'Belum diisi'));
                            $rowUrl = route('guru.tahfidz-report.index', $classFilters + ['enrollment_id' => $enrollment->id]).'#isi-nilai';
                        @endphp
                        <li class="grid items-start gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_minmax(10rem,0.6fr)_auto] sm:px-5">
                            <div class="min-w-0">
                                <p class="font-semibold text-heading">{{ $enrollment->student->name }}</p>
                                <p class="mt-1 text-theme-xs text-muted">{{ $enrollment->classroomTerm->name }} · NIS {{ $enrollment->student->nis ?? '—' }}</p>
                            </div>
                            <div>
                                <p class="text-theme-sm font-medium {{ $state['ready'] ? 'text-success-ink' : 'text-heading' }}">{{ $status }}</p>
                                <p class="text-theme-xs text-muted">{{ $filled }} dari {{ count($fields) }} kolom terisi</p>
                                @if (!$locked && $state['status'] === 'draft' && TahfidzReportWorkflow::hasInvalidJuzFormat($state['values']['tahfidz_juz']))
                                    <p class="mt-1 text-theme-xs text-danger-ink">Perbaiki format juz sebelum dikirim.</p>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-start gap-2 sm:justify-end">
                                <a class="btn {{ $locked || $state['entry'] ? 'btn-outline' : 'btn-primary' }} min-w-28"
                                    aria-label="Buka nilai {{ $enrollment->student->name }}" href="{{ $rowUrl }}">
                                    {{ $locked ? 'Lihat nilai' : ($state['status'] === 'draft' ? 'Lanjutkan isi' : ($filled ? 'Lihat / ubah' : 'Isi nilai')) }}
                                </a>
                                @if ($selfSelection && !$locked && !$revisionClasses->contains($enrollment->classroom_term_id))
                                    <div x-data>
                                        <button class="btn btn-outline" type="button" aria-haspopup="dialog" aria-controls="lepas-pilihan-{{ $enrollment->id }}"
                                            aria-label="Lepas pilihan {{ $enrollment->student->name }}" x-on:click="$refs.releaseDialog.showModal()">Lepas pilihan</button>
                                        <dialog id="lepas-pilihan-{{ $enrollment->id }}" x-ref="releaseDialog"
                                            class="m-auto w-11/12 max-w-md space-y-4 rounded-2xl border border-line bg-surface p-5 text-body shadow-2xl backdrop:bg-gray-950/55 sm:p-6"
                                            aria-labelledby="lepas-pilihan-judul-{{ $enrollment->id }}" aria-describedby="lepas-pilihan-info-{{ $enrollment->id }}">
                                            <h3 id="lepas-pilihan-judul-{{ $enrollment->id }}" class="ui-card-title text-heading">Lepas pilihan {{ $enrollment->student->name }}?</h3>
                                            <p id="lepas-pilihan-info-{{ $enrollment->id }}" class="text-theme-sm text-muted"><strong>Semua isian Nilai Tahfidz Rapor santri ini akan dikosongkan.</strong> Jika santri dipilih kembali, nilainya harus diisi dari awal.</p>
                                            <form method="POST" action="{{ route('guru.tahfidz-report.release', $enrollment) }}" class="flex flex-wrap justify-end gap-2">
                                                @csrf
                                                <input type="hidden" name="release_version" value="{{ $state['entry']?->version ?? 0 }}">
                                                <button class="btn btn-outline" type="button" x-on:click="$refs.releaseDialog.close()" autofocus>Batal</button>
                                                <button class="btn btn-danger" type="submit">Lepas dan kosongkan nilai</button>
                                            </form>
                                        </dialog>
                                    </div>
                                @endif
                            </div>
                            @if ($filled)
                                <details class="text-theme-sm text-muted sm:col-span-3">
                                    <summary class="w-fit cursor-pointer rounded-sm font-medium text-brand-ink focus-visible:outline-2">Lihat nilai tersimpan</summary>
                                    <dl class="mt-2 grid grid-cols-2 gap-2 rounded-lg bg-surface-subtle p-3 md:grid-cols-5">
                                        @foreach ($state['values'] as $value)
                                            <div>
                                                <dt class="text-theme-xs">{{ $fieldLabels[$loop->index] }}</dt>
                                                <dd class="font-medium text-heading">{{ filled($value) ? $value : 'Belum diisi' }}</dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($readyToSend->isNotEmpty())
            <section id="kirim-nilai" class="card-lg scroll-mt-36 space-y-3 p-4 sm:scroll-mt-24 sm:p-5" aria-labelledby="kirim-nilai-heading">
                <h2 id="kirim-nilai-heading" class="ui-card-title text-heading">Periksa nilai sebelum dikirim</h2>
                <p class="text-theme-sm text-muted">Draf yang siap dikirim dari semua kelas pada semester ini. Periksa kelima isian setiap santri, lalu centang <strong>Sudah benar</strong> satu per satu.</p>
                <form method="POST" action="{{ route('guru.tahfidz-report.send', $term) }}" class="space-y-4" x-data="{ selected: [] }">
                    @csrf
                    <fieldset class="divide-y divide-line rounded-xl border border-line">
                        <legend class="sr-only">Santri dengan nilai lengkap</legend>
                        @foreach ($readyToSend as $enrollment)
                            @php $entry = $states[$enrollment->id]['entry']; @endphp
                            <div class="space-y-3 px-4 py-3">
                                <div>
                                    <h3 class="font-medium text-heading">{{ $enrollment->student->name }}</h3>
                                    <p class="text-theme-xs text-muted">{{ $enrollment->classroomTerm->name }} · NIS {{ $enrollment->student->nis ?? '—' }}</p>
                                </div>
                                <dl class="grid grid-cols-2 gap-2 rounded-lg bg-surface-subtle p-3 sm:grid-cols-3 xl:grid-cols-5">
                                    @foreach ($fields as $field => $label)
                                        <div class="min-w-0">
                                            <dt class="text-theme-xs text-muted">{{ $label }}</dt>
                                            <dd class="break-words text-theme-sm font-medium text-heading">{{ $entry->reportValue($field) }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                                <label class="inline-flex cursor-pointer items-center gap-2 py-1 text-theme-sm font-medium text-heading">
                                    <input type="checkbox" name="drafts[]" value="{{ $entry->id }}" x-model="selected" required class="h-4 w-4 shrink-0 accent-brand-600">
                                    <span>Sudah benar<span class="sr-only"> untuk {{ $enrollment->student->name }}</span></span>
                                </label>
                            </div>
                        @endforeach
                    </fieldset>
                    <div class="flex flex-wrap items-center gap-3">
                        <button class="btn btn-primary" type="submit" x-bind:disabled="selected.length !== {{ $readyToSend->count() }}">Kirim ke Wali Kelas</button>
                        <p class="text-theme-sm text-muted" x-cloak aria-live="polite"><span x-text="selected.length">0</span> dari {{ $readyToSend->count() }} sudah benar</p>
                    </div>
                </form>
            </section>
        @endif

        @if ($canDownloadReport || $enrollments->isNotEmpty())
            <section id="unduh-laporan-nilai" class="card-lg scroll-mt-36 space-y-3 p-4 sm:scroll-mt-24 sm:p-5" aria-labelledby="unduh-laporan-heading">
                <h2 id="unduh-laporan-heading" class="ui-card-title text-heading">Unduh laporan nilai Tahfidz</h2>
                @if ($canDownloadReport)
                    <p class="text-theme-sm text-muted">File Excel berisi santri yang sudah punya nilai tersimpan, termasuk draf. Bisa diunduh sebelum dikirim ke wali kelas.</p>
                    @if ($classroom && !$canDownloadClassReport)
                        <p class="text-theme-sm text-muted">Belum ada nilai tersimpan untuk {{ $classroom->name }}.</p>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        @if ($canDownloadClassReport)
                            <a class="btn btn-outline" href="{{ route('guru.tahfidz-report.template', ['term' => $term, 'classroom_term_id' => $classroom->id]) }}">Unduh {{ $classroom->name }}</a>
                        @endif
                        <a class="btn btn-outline" href="{{ route('guru.tahfidz-report.template', $term) }}">Unduh semua kelas</a>
                    </div>
                @else
                    <p class="text-theme-sm text-muted">Laporan Excel tersedia setelah Anda menyimpan nilai Tahfidz.</p>
                @endif
            </section>
        @endif
    </div>
</x-layouts.portal>
