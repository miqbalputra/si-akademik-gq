@foreach($items as $task)
    @php($choices = \App\Models\DiniyyahPromes::options($task, $mode==='edit' ? $journal->id : null))
    @if($choices !== null)
        <div class="my-3 rounded-xl border border-line p-3"
            @if($mode==='single') data-promes="{{ $task->id }}" hidden
            @elseif($mode==='multi') x-show="selectedAssignments.map(String).includes('{{ $task->id }}')" @endif>
            <label class="block text-theme-sm font-medium">
                Promes · {{ $task->classSubject->classroomTerm->name }} · {{ $task->classSubject->subject->name }} *
                <select name="promes[{{ $task->id }}]" required class="mt-2 block w-full rounded-xl border-line-strong"
                    @if($mode==='single') disabled
                    @elseif($mode==='multi') :disabled="!selectedAssignments.map(String).includes('{{ $task->id }}')" @endif>
                    <option value="">{{ $choices ? 'Pilih pekan dan materi' : 'Belum ada Promes yang disetujui' }}</option>
                    @foreach($choices as $key=>$label)
                        <option value="{{ $key }}" @selected(old('promes.'.$task->id, $mode==='edit' ? $journal->promes_slot : null)===$key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @if(!$choices)<p class="text-danger-ink">Hubungi Kabag Diniyyah untuk penugasan atau ACC sebelum mengisi jurnal.</p>@endif
        </div>
    @endif
@endforeach
