@php($requireRpp = \App\Support\JournalSettings::requiresRpp())
@foreach($items as $task)
    @php($choices = \App\Models\DiniyyahPromes::options($task, $mode==='edit' ? $journal->id : null))
    @if($choices !== null)
        <div x-data="{ week: @js(old('promes.'.$task->id, $mode==='edit' ? $journal->promes_slot : '')) }" class="my-3 rounded-xl border border-line p-3"
            @if($mode==='single') data-promes="{{ $task->id }}" hidden
            @elseif($mode==='multi') x-show="selectedAssignments.map(String).includes('{{ $task->id }}')" @endif>
            <label class="block text-theme-sm font-medium">
                Promes · {{ $task->classSubject->classroomTerm->name }} · {{ $task->classSubject->subject->name }} *
                <select x-model="week" @if($requireRpp) @change="$refs.plan.value = ''" @endif name="promes[{{ $task->id }}]" required class="mt-2 block w-full rounded-xl border-line-strong"
                    @if($mode==='single') disabled
                    @elseif($mode==='multi') :disabled="!selectedAssignments.map(String).includes('{{ $task->id }}')" @endif>
                    <option value="">{{ $choices ? 'Pilih pekan dan materi' : 'Belum ada Promes yang disetujui' }}</option>
                    @foreach($choices as $key=>$label)
                        <option value="{{ $key }}" @selected(old('promes.'.$task->id, $mode==='edit' ? $journal->promes_slot : null)===$key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @if($requireRpp)
                @php($plans = \App\Models\Rpp::journalChoices($task->id)->select(['id','no_rpp','materi','promes_slot'])->withCount('meetings')->get())
                <label class="mt-3 block text-theme-sm font-medium">
                    RPP guru pengampu *
                    <select x-ref="plan" name="rpp[{{ $task->id }}]" required class="mt-2 block w-full rounded-xl border-line-strong"
                        @if($mode==='single') disabled
                        @elseif($mode==='multi') :disabled="!selectedAssignments.map(String).includes('{{ $task->id }}')" @endif>
                        <option value="">Pilih RPP sesuai pekan Promes</option>
                        @foreach($plans as $plan)
                            <option value="{{ $plan->id }}" :hidden="week !== @js($plan->promes_slot)" :disabled="week !== @js($plan->promes_slot)"
                                @selected(old('rpp.'.$task->id, $mode==='edit' ? $journal->rpp_id : null) == $plan->id)>
                                #{{ $plan->id }} · {{ $plan->no_rpp }} {{ $plan->materi }} @if($plan->meetings_count) · {{ $plan->meetings_count }} pertemuan @endif
                            </option>
                        @endforeach
                    </select>
                </label>
                <p class="mt-2 text-theme-sm" x-show="week && !@js($plans->pluck('promes_slot')).includes(week)">
                    Belum ada RPP untuk pekan ini. Guru pengampu perlu membuat atau menautkan RPP di
                    <a class="underline" target="_blank" href="{{ route('guru.rpp.index') }}">RPP Saya</a>.
                </p>
            @endif
            @if(!$choices)<p class="text-danger-ink">Hubungi Kabag Diniyyah untuk penugasan atau ACC sebelum mengisi jurnal.</p>@endif
        </div>
    @endif
@endforeach
