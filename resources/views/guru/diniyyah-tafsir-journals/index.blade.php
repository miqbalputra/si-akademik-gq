<x-layouts.portal title="Jurnal Tafsir" portalLabel="Portal Guru" breadcrumb="Jurnal Tafsir">
    <x-slot name="navLinks">
        <a href="{{ route('guru.diniyyah-journals.index') }}" class="btn btn-outline btn-sm {{ request()->routeIs('guru.diniyyah-journals.index') ? 'bg-surface-muted border-line-strong text-heading' : 'text-muted hover:bg-surface-subtle' }} text-theme-sm font-medium">Jurnal Kelas</a>
        <a href="{{ route('guru.diniyyah-substitute-tafsir-journals.index') }}" class="btn btn-outline btn-sm {{ request()->routeIs('guru.diniyyah-substitute-tafsir-journals.index') ? 'bg-surface-muted border-line-strong text-heading' : 'text-muted hover:bg-surface-subtle' }} text-theme-sm font-medium">Pengganti Tafsir</a>
    </x-slot>

    <div class="mb-6 glass-card rounded-2xl p-5">
        <h1 class="text-heading ui-page-title">Jurnal Tafsir Serentak</h1>
        <p class="mt-1 text-theme-xs font-normal text-muted">Sistem hanya menggabungkan kelas Tafsir yang diajar oleh Anda pada hari dan jam yang sama. Tafsir individual tetap diisi melalui Jurnal Kelas.</p>
    </div>

    @if(session('success'))
        <div class="mb-6 rounded-xl border border-success-line bg-success-soft p-4 text-theme-sm font-medium text-success-ink">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="mb-6 rounded-xl border border-danger-line bg-danger-soft p-4 text-theme-sm font-medium text-danger-ink">{{ session('error') }}</div>
    @endif

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-line bg-surface p-4 shadow-sm">
        <div>
            <label for="tafsir-date" class="mb-1 block text-body ui-form-label">Tanggal jadwal</label>
            <input id="tafsir-date" type="date" name="date" value="{{ $selectedDate }}" required class="rounded-xl border-line-strong shadow-sm focus:border-info-500 focus:ring-info-500 text-theme-sm font-normal">
        </div>
        <button type="submit" class="rounded-xl border border-info-600 bg-info-600 px-4 py-2 text-white transition-colors hover:bg-info-700 text-theme-sm font-medium">Tampilkan sesi</button>
    </form>

    @if($tafsirAssignments->isEmpty())
        <div class="glass-card rounded-2xl border border-line p-10 text-center">
            <p class="text-theme-sm font-normal text-body">Anda belum memiliki penugasan Tafsir.</p>
            <p class="mt-1 text-theme-xs text-muted font-normal">Minta admin menambahkan subject Tafsir Al Quran dan penugasan ke kelas Anda.</p>
        </div>
    @elseif($simultaneousGroups->isEmpty())
        <div class="glass-card rounded-2xl border border-info-line bg-info-soft p-8 text-center">
            <p class="text-base font-semibold text-info-ink">Tidak ada sesi Tafsir serentak pada tanggal ini.</p>
            <p class="mx-auto mt-2 max-w-2xl text-theme-sm text-info-ink">Jadwal Tafsir yang hanya berlaku untuk satu kelas, misalnya Mustawa 1 Akhwat pada Jumat, diisi sebagai jurnal individual melalui Jurnal Kelas.</p>
            <a href="{{ route('guru.diniyyah-journals.index', ['date' => $selectedDate]) }}" class="mt-5 inline-flex rounded-xl border border-info-600 bg-surface px-4 py-2 text-info-ink transition-colors hover:bg-info-soft-strong text-theme-sm font-medium">Buka Jurnal Kelas</a>
        </div>
    @else
        <x-journal-attendance-status :eligibility="$attendanceEligibility" />
        @foreach($simultaneousGroups as $group)
            @php
                $selectableAssignmentIds = $group['assignments']
                    ->reject(fn ($assignment) => $group['agenda_assignments']->has($assignment->id))
                    ->map(fn ($assignment) => (string) $assignment->id)
                    ->values()
                    ->all();
                $selectedAssignmentIds = array_values(array_intersect($selectableAssignmentIds, array_map('strval', old('assignments', $group['preselected_assignment_ids']))));
                $retryGroup = old('journal_group') === $group['key'] || (session()->hasOldInput('material') && count($selectedAssignmentIds) > 0);
            @endphp
            <form method="POST" action="{{ route('guru.diniyyah-tafsir-journals.store') }}" x-data="{ attendanceAllowed: @js($attendanceEligibility['allowed']), selectedAssignments: @js($selectedAssignmentIds), selectableAssignments: @js($selectableAssignmentIds) }" @journal-attendance-checked.window="attendanceAllowed = $event.detail.allowed" class="mb-6">
                @csrf
                <input type="hidden" name="journal_group" value="{{ $group['key'] }}">
                <input type="hidden" name="date" value="{{ $selectedDate }}">

                <div class="glass-card rounded-2xl border border-line p-6">
                    <div class="mb-4 flex flex-wrap items-start justify-between gap-3 border-b border-line pb-4">
                        <div>
                            <h2 class="text-heading ui-card-title">Tafsir Serentak · {{ \Carbon\Carbon::parse($group['starts_at'])->format('H:i') }}–{{ \Carbon\Carbon::parse($group['ends_at'])->format('H:i') }}</h2>
                            <p class="mt-1 text-theme-xs text-muted font-normal">{{ \Carbon\Carbon::parse($selectedDate)->locale('id')->translatedFormat('l, d F Y') }} · Centang kelas yang mengikuti sesi ini.</p>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" @click="selectedAssignments = [...selectableAssignments]" class="rounded-lg border border-info-line bg-info-soft px-2 py-1 text-info-ink hover:bg-info-soft-strong text-theme-sm font-medium">Centang Semua</button>
                            <button type="button" @click="selectedAssignments = []" class="rounded-lg border border-line bg-surface-subtle px-2 py-1 text-body hover:bg-surface-muted text-theme-sm font-medium">Kosongkan</button>
                        </div>
                    </div>

                    @if($group['agenda_assignments']->isNotEmpty())
                        <div class="mb-4 rounded-xl border border-info-line bg-info-soft p-3 text-theme-xs font-normal text-info-ink">{{ $group['agenda_assignments']->count() }} kelas dibebaskan oleh agenda tanpa KBM dan tidak perlu dibuatkan jurnal.</div>
                    @endif

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($group['assignments'] as $assignment)
                            <label for="tafsir-{{ $group['key'] }}-{{ $assignment->id }}" class="flex cursor-pointer items-start gap-2 rounded-xl border border-line bg-surface p-3 transition-colors hover:bg-surface-subtle has-[:checked]:border-info-500 has-[:checked]:bg-info-soft ui-form-label">
                                <input type="checkbox" name="assignments[]" value="{{ $assignment->id }}" x-model="selectedAssignments" id="tafsir-{{ $group['key'] }}-{{ $assignment->id }}" class="mt-0.5 rounded border-line-strong text-info-ink focus:ring-info-500" @checked(in_array((string) $assignment->id, $selectedAssignmentIds, true)) @disabled($group['agenda_assignments']->has($assignment->id))>
                                <span>
                                    <span class="block text-theme-sm font-medium text-heading">{{ $assignment->classSubject->classroomTerm->name ?? $assignment->classSubject->classroomTerm->classroom->name }}</span>
                                    <span class="mt-0.5 block text-theme-xs font-normal uppercase text-soft">Tafsir · {{ \Carbon\Carbon::parse($group['starts_at'])->format('H:i') }}–{{ \Carbon\Carbon::parse($group['ends_at'])->format('H:i') }}</span>
                                    @if($group['agenda_assignments']->has($assignment->id))<span class="mt-1 block text-theme-xs font-normal text-info-ink">Agenda tanpa KBM</span>@endif
                                </span>
                            </label>
                        @endforeach
                        @include('promes.fields', ['items'=>$group['assignments'], 'mode'=>'multi'])
                    </div>

                    <div class="mt-6 grid grid-cols-1 gap-4 border-t border-line pt-5 md:grid-cols-[1fr_auto] md:items-end">
                        <div>
                            <label class="mb-1 block text-body ui-form-label">Materi Tafsir</label>
                            <textarea name="material" rows="4" required class="w-full rounded-xl border-line-strong shadow-sm focus:border-info-500 focus:ring-info-500 text-theme-sm font-normal" placeholder="Tuliskan materi yang diajarkan ke kelas tercentang...">{{ $retryGroup ? old('material') : '' }}</textarea>
                            <p class="mt-2 text-theme-xs text-muted font-normal"><span x-text="selectedAssignments.length"></span> dari {{ $group['assignments']->count() }} kelas tercentang.</p>
                        </div>
                        <button type="submit" @disabled(! $attendanceEligibility['allowed']) class="rounded-xl bg-info-600 px-5 py-3 text-white shadow-sm transition-colors hover:bg-info-700 disabled:cursor-not-allowed disabled:opacity-50 text-theme-sm font-medium" :disabled="!attendanceAllowed || selectedAssignments.length === 0">Simpan Jurnal Serentak</button>
                    </div>
                </div>
            </form>
        @endforeach
    @endif
</x-layouts.portal>
