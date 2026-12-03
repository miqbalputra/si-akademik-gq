<x-filament-panels::page>
    @php
        $fieldClass = 'flex min-w-0 flex-col gap-1.5 text-theme-sm font-medium text-body';
        $inputClass = 'block w-full rounded-lg border border-line bg-surface px-3 py-2 text-theme-sm font-normal text-heading focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current disabled:cursor-not-allowed disabled:opacity-60';
    @endphp
    <x-filament::section>
        <div class="flex flex-wrap items-end gap-4">
            <label class="{{ $fieldClass }} w-full sm:w-56">
                <span>Semester</span>
                <select class="{{ $inputClass }}" wire:model.live="academicTermId">
                    @forelse ($academicTerms as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @empty
                        <option value="">Belum ada periode</option>
                    @endforelse
                </select>
            </label>
            @if ($hasTerm)
                <div class="flex flex-wrap gap-2" aria-label="Cara penempatan">
                    <x-filament::button type="button" :color="$mode === 'dropdown' ? 'primary' : 'gray'"
                        wire:click="$set('mode', 'dropdown')" aria-pressed="{{ $mode === 'dropdown' ? 'true' : 'false' }}">Pilih santri</x-filament::button>
                    <x-filament::button type="button" :color="$mode === 'drag' ? 'primary' : 'gray'"
                        wire:click="$set('mode', 'drag')" aria-pressed="{{ $mode === 'drag' ? 'true' : 'false' }}">Tarik kartu</x-filament::button>
                </div>
            @endif
        </div>
        @if ($hasTerm && $selfSelection)
            <p class="mt-3 text-theme-sm text-muted">Guru memilih sendiri santri untuk nilai rapor semester ini. Daftar di halaman ini dipakai untuk kegiatan halaqoh.</p>
        @endif
    </x-filament::section>

    @if (!$hasTerm)
        <p class="text-muted">Buat semester di menu Data Sekolah untuk mulai menempatkan santri.</p>
    @elseif ($halaqahs->isEmpty())
        <x-filament::section>
            <p class="text-muted">Belum ada halaqoh yang siap diisi. Buka daftar halaqoh, lalu pilih guru pengampu yang profilnya sudah lengkap.</p>
            @if (\App\Filament\Resources\TahfidzHalaqahs\TahfidzHalaqahResource::canAccess())
                <x-filament::button tag="a" color="gray" class="mt-3"
                    :href="\App\Filament\Resources\TahfidzHalaqahs\TahfidzHalaqahResource::getUrl()">Kelola halaqoh</x-filament::button>
            @else
                <p class="mt-2 text-theme-sm text-muted">Minta Admin atau Kabag Tahfidz menyiapkan halaqoh dan guru pengampunya.</p>
            @endif
        </x-filament::section>
    @elseif ($mode === 'dropdown')
        @php
            $selectedStudent = $studentOptions->get($studentId)?->student;
            $previousHalaqah = $selectedStudent ? $assignedNames->get($selectedStudent->id) : null;
        @endphp
        <div class="grid gap-4 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <x-filament::section>
                <x-slot name="heading">Tempatkan santri</x-slot>
                <x-slot name="description">Pilih guru dan kelas untuk mencari santri yang akan masuk halaqohnya.</x-slot>
                <form class="space-y-4" wire:submit="assignDropdown">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="{{ $fieldClass }}">
                            <span>Guru halaqoh</span>
                            <select class="{{ $inputClass }}" wire:model.live="teacherId">
                                <option value="0">Pilih guru</option>
                                @foreach ($teachers as $teacher)
                                    <option value="{{ $teacher->id }}">{{ $teacher->name }}</option>
                                @endforeach
                            </select>
                            @error('teacherId') <span class="text-danger-ink">{{ $message }}</span> @enderror
                        </label>
                        <label class="{{ $fieldClass }}">
                            <span>Masuk ke halaqoh</span>
                            <select class="{{ $inputClass }}" wire:model.live="halaqahId" wire:key="halaqoh-options-{{ $academicTermId }}-{{ $teacherId }}" @disabled(!$teacherId)>
                                <option value="0">{{ $teacherId ? 'Pilih halaqoh' : 'Pilih guru dulu' }}</option>
                                @foreach ($teacherHalaqahs as $halaqah)
                                    <option value="{{ $halaqah->id }}">{{ $halaqah->name }}</option>
                                @endforeach
                            </select>
                            @error('halaqahId') <span class="text-danger-ink">{{ $message }}</span> @enderror
                        </label>
                        <label class="{{ $fieldClass }}">
                            <span>Kelas santri</span>
                            <select class="{{ $inputClass }}" wire:model.live="classroomTermId" wire:key="placement-class-{{ $academicTermId }}-{{ $halaqahId }}" @disabled(!$target)>
                                <option value="0">{{ $target ? 'Pilih kelas' : 'Pilih halaqoh dulu' }}</option>
                                @foreach ($classrooms as $classroom)
                                    <option value="{{ $classroom->id }}">{{ $classroom->name }}</option>
                                @endforeach
                            </select>
                            @error('classroomTermId') <span class="text-danger-ink">{{ $message }}</span> @enderror
                        </label>
                        <label class="{{ $fieldClass }}">
                            <span>Santri</span>
                            <select class="{{ $inputClass }}" wire:model.live="studentId" wire:key="placement-student-{{ $academicTermId }}-{{ $halaqahId }}-{{ $classroomTermId }}" @disabled($studentOptions->isEmpty())>
                                <option value="0">{{ $classroomTermId ? 'Pilih santri' : 'Pilih kelas dulu' }}</option>
                                @foreach ($studentOptions as $enrollment)
                                    <option value="{{ $enrollment->student_id }}">{{ $enrollment->student->name }} · {{ $enrollment->student->nis }}{{ $assignedNames->has($enrollment->student_id) ? ' · '.$assignedNames->get($enrollment->student_id) : '' }}</option>
                                @endforeach
                            </select>
                            @error('studentId') <span class="text-danger-ink">{{ $message }}</span> @enderror
                        </label>
                    </div>
                    <div aria-live="polite">
                        @if ($selectedStudent)
                            <div class="rounded-lg border border-line bg-surface-subtle px-3 py-2 text-theme-sm text-body">
                                <strong>{{ $selectedStudent->name }}</strong> akan masuk ke <strong>{{ $target->name }}</strong>.
                                @if ($previousHalaqah)
                                    <span class="block text-muted">Saat ini di {{ $previousHalaqah }}.</span>
                                @endif
                            </div>
                        @elseif ($target && $classroomTermId && $studentOptions->isEmpty())
                            <p class="text-theme-sm text-muted">
                                {{ $classCandidates->isEmpty() ? 'Di kelas ini belum ada santri dengan jenis kelamin yang sama dengan guru.' : 'Semua santri yang sesuai di kelas ini sudah masuk halaqoh tujuan.' }}
                            </p>
                        @endif
                    </div>
                    <x-filament::button type="submit" :disabled="!$selectedStudent" wire:loading.attr="disabled">
                        {{ $previousHalaqah ? 'Pindahkan santri' : 'Tambahkan santri' }}
                    </x-filament::button>
                </form>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Daftar anggota</x-slot>
                @if ($target)
                    <p class="mb-2 text-theme-sm text-muted">{{ $target->name }} · {{ $target->teacher->name }} · {{ $targetMembers->count() }} santri</p>
                    <ul class="divide-y divide-line">
                        @forelse ($targetMembers->sortBy('student.name') as $member)
                            <li class="py-2" wire:key="halaqah-member-{{ $member->id }}">
                                <span class="block font-medium text-heading">{{ $member->student?->name }}</span>
                                <span class="text-theme-sm text-muted">{{ $studentClasses->get($member->student_id) ?? 'Kelas belum terdaftar' }} · NIS {{ $member->student?->nis ?: '—' }}</span>
                            </li>
                        @empty
                            <li class="text-muted">Belum ada anggota aktif.</li>
                        @endforelse
                    </ul>
                @else
                    <p class="text-theme-sm text-muted">{{ $teacherId ? 'Pilih halaqoh untuk melihat anggotanya.' : 'Pilih guru untuk melihat siapa saja anggotanya.' }}</p>
                @endif
            </x-filament::section>
        </div>
    @else
        <x-filament::section>
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="{{ $fieldClass }}">
                    <span>Kelas santri</span>
                    <select class="{{ $inputClass }}" wire:model.live="classroomTermId" wire:key="drag-class-{{ $academicTermId }}">
                        <option value="0">Semua kelas</option>
                        @foreach ($classrooms as $classroom)
                            <option value="{{ $classroom->id }}">{{ $classroom->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="{{ $fieldClass }}">
                    <span>Nama atau NIS</span>
                    <input class="{{ $inputClass }}" type="search" wire:model.live.debounce.300ms="search">
                </label>
                <label class="{{ $fieldClass }}">
                    <span>Jenis kelamin</span>
                    <select class="{{ $inputClass }}" wire:model.live="gender">
                        <option value="">Semua</option>
                        <option value="male">Laki-laki</option>
                        <option value="female">Perempuan</option>
                    </select>
                </label>
            </div>
            <p class="mt-3 text-theme-sm text-muted">Pilih kelas, lalu tarik kartu santri ke kolom guru tujuan. Di HP, gunakan tombol Pilih santri.</p>
            @if ($errors->any()) <p class="mt-3 text-theme-sm text-danger-ink" role="alert">{{ $errors->first() }}</p> @endif
        </x-filament::section>

        <div x-data="{
                drag: null, over: null, moving: false,
                canDrop(gender) {
                    return Boolean(this.drag && (!gender || this.drag.gender === gender));
                },
                async place(target, gender) {
                    if (!this.canDrop(gender) || this.moving) return;
                    const student = this.drag.id;
                    this.drag = null;
                    this.over = null;
                    this.moving = true;
                    try { await this.$wire.assignToHalaqah(student, target); }
                    finally { this.moving = false; }
                }
            }" class="overflow-x-auto pb-3">
            <div class="flex min-h-72 items-start gap-3">
                @php
                    $columns = collect([['id' => null, 'name' => 'Belum masuk halaqoh', 'teacher' => null, 'cards' => $unassigned]])
                        ->concat($halaqahs->filter(fn ($halaqah) => !$gender || $halaqah->teacher->gender === $gender)
                            ->map(fn ($halaqah) => ['id' => $halaqah->id, 'name' => $halaqah->name, 'teacher' => $halaqah->teacher, 'cards' => $placed->get($halaqah->id, collect())]));
                @endphp
                @foreach ($columns as $column)
                    <section wire:key="placement-column-{{ $column['id'] ?? 0 }}" class="w-64 shrink-0 rounded-xl border border-line bg-surface-subtle p-3"
                        x-bind:class="{ 'ring-2 ring-brand-line': over === {{ $column['id'] ?? 0 }}, 'opacity-50': drag && !canDrop(@js($column['teacher']?->gender)) }"
                        x-on:dragover.prevent="over = canDrop(@js($column['teacher']?->gender)) ? {{ $column['id'] ?? 0 }} : null; $event.dataTransfer.dropEffect = over === null ? 'none' : 'move'"
                        x-on:drop.prevent="place({{ $column['id'] ?? 'null' }}, @js($column['teacher']?->gender))">
                        <h3 class="font-semibold text-heading">{{ $column['teacher']?->name ?? $column['name'] }}</h3>
                        @if ($column['teacher'])<p class="text-theme-sm text-muted">{{ $column['name'] }}</p>@endif
                        <p class="mb-2 text-theme-xs text-muted">{{ $column['cards']->count() }} santri</p>
                        <div class="min-h-24 space-y-2">
                            @forelse ($column['cards'] as $card)
                                @include('filament.pages.partials.placement-card', ['card' => $card, 'key' => 'hp-'.($column['id'] ?? 0).'-'.$card['id'], 'canDrag' => true])
                            @empty
                                <p class="text-theme-xs text-muted">{{ $column['id'] ? 'Tarik santri ke sini' : 'Belum ada santri di kolom ini' }}</p>
                            @endforelse
                        </div>
                    </section>
                @endforeach
            </div>
        </div>
    @endif
</x-filament-panels::page>
