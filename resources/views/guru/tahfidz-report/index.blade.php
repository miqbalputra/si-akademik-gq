<x-layouts.portal title="Nilai Tahfidz Rapor" portalLabel="Portal Guru" breadcrumb="Nilai Tahfidz Rapor">
    <div class="space-y-5">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="ui-page-title text-heading">Isi nilai Tahfidz</h1>
                <p class="mt-2 text-muted">{{ $selfSelection ? 'Pilih kelas dan nama santri. Santri yang Anda pilih akan masuk ke daftar pengisian nilai Anda.' : 'Pilih santri halaqoh untuk mengisi nilainya. Jika ingin mengisi banyak santri sekaligus, gunakan Excel.' }}</p>
            </div>
            @if ($enrollments->isNotEmpty())
                <a class="btn btn-outline" href="#isi-lewat-excel">Isi lewat Excel</a>
            @endif
        </header>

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
                    <form method="GET" action="{{ route('guru.tahfidz-report.index') }}" class="flex flex-wrap items-end gap-2">
                        <input type="hidden" name="academic_term_id" value="{{ $term->id }}">
                        <label class="ui-field min-w-0 flex-1">
                            <span>Kelas santri</span>
                            <select class="form-input" name="classroom_term_id">
                                <option value="">{{ $selfSelection ? 'Pilih kelas' : 'Semua kelas' }}</option>
                                @foreach ($classrooms as $option)
                                    <option value="{{ $option->id }}" @selected($classroom?->is($option))>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="btn btn-outline" type="submit">Tampilkan</button>
                    </form>
                @endif
            </section>
        @endif

        @if ($selfSelection && $classroom)
            @php
                $teacherId = auth()->user()->teacher?->id;
                $canChoose = $candidates->contains(fn ($candidate) => ! $candidateClaims->has($candidate->student_id)
                    || $candidateClaims[$candidate->student_id]->teacher_id === $teacherId);
            @endphp
            <section class="card-lg space-y-3 p-4 sm:p-5" aria-labelledby="pilih-santri-heading">
                <h2 id="pilih-santri-heading" class="ui-card-title text-heading">Pilih santri dari {{ $classroom->name }}</h2>
                @if ($lockedClasses[$classroom->id])
                    <p class="text-theme-sm text-muted">Rekap nilai atau rapor kelas ini sudah dikunci. Nilai yang tersimpan dapat dilihat dari daftar Anda.</p>
                @else
                    <p class="text-theme-sm text-muted">Nama guru tercantum di samping santri yang sudah dipilih. Hubungi guru tersebut jika pilihannya perlu dikoreksi.</p>
                    <form method="POST" action="{{ route('guru.tahfidz-report.claim', $classroom) }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <label class="ui-field min-w-0 w-full sm:flex-1">
                            <span>Nama dan NIS santri</span>
                            <select name="enrollment_id" class="form-input" required>
                                <option value="">Pilih nama santri</option>
                                @foreach ($candidates as $candidate)
                                    @php
                                        $claim = $candidateClaims->get($candidate->student_id);
                                        $taken = $claim && $claim->teacher_id !== $teacherId;
                                    @endphp
                                    <option value="{{ $candidate->id }}" @disabled($taken) @selected(!$taken && old('enrollment_id') == $candidate->id)>
                                        {{ $candidate->student->name }} · NIS {{ $candidate->student->nis ?? '—' }}{{ $taken ? ' · Dipilih '.$claim->teacher->name : ($claim ? ' · Pilihan Anda' : '') }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <button class="btn btn-primary" type="submit" @disabled(!$canChoose)>Pilih santri dan isi nilai</button>
                    </form>
                    @if (!$canChoose)
                        <p class="text-theme-sm text-muted">Semua santri yang sesuai di kelas ini sudah dipilih guru lain.</p>
                    @endif
                @endif
            </section>
        @endif

        @if ($enrollments->isEmpty())
            <section class="card-lg p-5">
                @if ($selfSelection)
                    <h2 class="ui-card-title text-heading">Belum ada santri pilihan Anda{{ $classroom ? ' di kelas ini' : '' }}</h2>
                    <p class="mt-2 text-muted">{{ $classrooms->isEmpty() ? 'Minta Admin memeriksa profil guru dan daftar santri semester ini.' : 'Santri yang Anda pilih akan tampil di sini. Daftar ini juga dipakai untuk membuat template Excel.' }}</p>
                @else
                    <h2 class="ui-card-title text-heading">{{ $term ? 'Belum ada anggota halaqoh' : 'Belum ada semester' }}</h2>
                    <p class="mt-2 text-muted">{{ $term ? 'Jika Anda mengampu halaqoh semester ini, minta Kabag Tahfidz memeriksa daftar anggotanya.' : 'Minta Admin memilih semester untuk pengisian nilai.' }}</p>
                @endif
            </section>
        @else
            @php
                $classFilters = array_filter(['academic_term_id' => $term->id, 'classroom_term_id' => $classroom?->id]);
                $fields = \App\Services\TahfidzReportWorkflow::FIELDS;
                $fieldLabels = array_values($fields);
                $statusLabels = [
                    'draft' => 'Disimpan sementara', 'final' => 'Dikirim ke wali kelas',
                    'reviewed' => 'Sudah diperiksa', 'legacy_validated' => 'Nilai lama sudah diperiksa',
                ];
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
                    @if ($lockedClasses[$selectedEnrollment->classroom_term_id])
                        <p class="text-theme-sm text-warning-ink">Rekap nilai atau rapor kelas ini sudah dikunci.</p>
                        <dl class="grid grid-cols-2 gap-3 md:grid-cols-5">
                            @foreach ($fields as $field => $label)
                                <div class="rounded-lg bg-surface-subtle p-3">
                                    <dt class="text-theme-xs text-muted">{{ $label }}</dt>
                                    <dd class="mt-1 font-medium">{{ filled($values[$field]) ? $values[$field] : 'Belum diisi' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @else
                        <form class="space-y-4" method="POST" action="{{ route('guru.tahfidz-report.save', $selectedEnrollment) }}">
                            @csrf
                            <input type="hidden" name="version" value="{{ old('version', $entry?->version ?? 0) }}">
                            <p class="text-theme-sm text-muted">Gunakan nilai 0–100. Isi kelima kolom saat siap mengirim ke wali kelas.</p>
                            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                                @foreach ($fields as $field => $label)
                                    <label class="ui-field">
                                        <span>{{ $label }}</span>
                                        <input class="form-input" name="{{ $field }}" value="{{ old($field, $values[$field]) }}"
                                            @if ($field === 'juz_tested') type="text" maxlength="255" placeholder="Contoh Juz 29 dan 30"
                                            @else type="number" min="0" max="100" step="0.01" inputmode="decimal" @endif>
                                    </label>
                                @endforeach
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button class="btn btn-outline" type="submit" name="action" value="draft">Simpan sementara</button>
                                <button class="btn btn-primary" type="submit" name="action" value="final">Kirim ke wali kelas</button>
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
                            $locked = $lockedClasses[$enrollment->classroom_term_id];
                            $status = $statusLabels[$state['status']] ?? ($filled ? 'Belum lengkap' : 'Belum diisi');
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
                            </div>
                            <div class="flex flex-wrap items-start gap-2 sm:justify-end">
                                <a class="btn {{ $locked || $state['entry'] ? 'btn-outline' : 'btn-primary' }} min-w-28"
                                    aria-label="Buka nilai {{ $enrollment->student->name }}" href="{{ $rowUrl }}">
                                    {{ $locked ? 'Lihat nilai' : ($state['status'] === 'draft' ? 'Lanjutkan isi' : ($filled ? 'Lihat / ubah' : 'Isi nilai')) }}
                                </a>
                                @if ($selfSelection && !$locked)
                                    <form method="POST" action="{{ route('guru.tahfidz-report.release', $enrollment) }}">
                                        @csrf
                                        <button class="btn btn-outline" type="submit" aria-label="Lepas pilihan {{ $enrollment->student->name }}">Lepas pilihan</button>
                                    </form>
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

            <section id="isi-lewat-excel" class="card-lg scroll-mt-36 space-y-4 p-4 sm:scroll-mt-24 sm:p-5" aria-labelledby="excel-heading">
                <h2 id="excel-heading" class="ui-card-title text-heading">Isi nilai lewat Excel</h2>
                <ol class="space-y-4">
                    <li class="space-y-2 rounded-xl border border-line bg-surface-subtle p-4">
                        <p class="font-semibold text-heading">1. Unduh file daftar santri</p>
                        <div class="flex flex-wrap gap-2">
                            @if ($classroom)
                                <a class="btn btn-outline" href="{{ route('guru.tahfidz-report.template', ['term' => $term, 'classroom_term_id' => $classroom->id]) }}">Unduh {{ $classroom->name }}</a>
                            @endif
                            <a class="btn btn-outline" href="{{ route('guru.tahfidz-report.template', $term) }}">{{ $selfSelection ? 'Unduh semua santri pilihan' : 'Unduh semua anggota' }}</a>
                        </div>
                        @unless ($classroom)<p class="text-theme-xs text-muted">Untuk mengunduh satu kelas, pilih kelas di bagian atas halaman.</p>@endunless
                    </li>
                    <li class="rounded-xl border border-line bg-surface-subtle p-4">
                        <p class="font-semibold text-heading">2. Isi dan simpan file Excel</p>
                        <p class="mt-1 text-theme-sm text-muted">Isi juz dan nilai. Kolom yang dikosongkan akan memakai nilai yang sudah tersimpan, jika ada.</p>
                    </li>
                    <li class="space-y-2 rounded-xl border border-line bg-surface-subtle p-4">
                        <p class="font-semibold text-heading">3. Unggah file yang sudah diisi</p>
                        <p class="text-theme-sm text-muted">Isian lengkap langsung dikirim ke wali kelas. Isian yang belum lengkap disimpan sementara.</p>
                        <form method="POST" action="{{ route('guru.tahfidz-report.import', $term) }}" enctype="multipart/form-data"
                            class="space-y-3" x-data="{ fileName: '' }">
                            @csrf
                            <div class="flex min-w-0 flex-wrap items-center gap-2">
                                <input id="file-nilai-tahfidz" type="file" name="file" accept=".xlsx" class="peer sr-only"
                                    x-on:change="fileName = $event.target.files[0]?.name ?? ''" required>
                                <label for="file-nilai-tahfidz" class="btn btn-outline cursor-pointer peer-focus-visible:ring-2 peer-focus-visible:ring-brand-line">Pilih file Excel</label>
                                <span aria-live="polite" class="min-w-0 break-all text-theme-sm text-muted"
                                    x-text="fileName || 'Belum ada file dipilih'">Belum ada file dipilih</span>
                            </div>
                            <button class="btn btn-primary" type="submit" x-bind:disabled="!fileName">Unggah nilai</button>
                        </form>
                    </li>
                </ol>
            </section>
        @endif
    </div>
</x-layouts.portal>
