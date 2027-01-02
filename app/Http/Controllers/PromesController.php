<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\DiniyyahClassJournal;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahPromes as Plan;
use App\Models\Teacher;
use App\Services\DiniyyahKkmAssignmentRoster;
use App\Services\PromesWorkbook;
use App\Services\PromesMatrix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PromesController extends Controller
{
    public function index(Request $request, DiniyyahKkmAssignmentRoster $roster)
    {
        $manager = ! $request->routeIs('guru.*');
        $portal = $request->routeIs('admin.*') ? 'Portal Manajemen' : ($manager ? 'Portal Kabag Diniyyah' : 'Portal Guru');
        $terms = AcademicTerm::with('academicYear')->whereDate('starts_at', '>=', '2027-01-01')->orderByDesc('is_active')->orderByDesc('starts_at')->get();
        $term = $terms->firstWhere('id', $request->integer('term')) ?? $terms->first();
        $rows = [];
        $classes = $subjects = collect();
        if ($term) {
            $classes = DiniyyahClassSubject::with(['subject', 'classroomTerm.classroom', 'classroomTerm.academicTerm'])
                ->whereHas('classroomTerm', fn ($q) => $q->where('academic_term_id', $term->id))->where('is_active', true)->get()
                ->filter(fn ($cs) => Plan::scopeKey($cs));
            $subjects = $classes->pluck('subject.name', 'subject_id')->sort();
            $assignments = $roster->assignments($term)->whereIn('diniyyah_class_subject_id', $classes->modelKeys())->get();
            $teachers = Teacher::whereIn('id', $assignments->pluck('teacher_id'))->where('status', 'active')->whereHas('user', fn ($q) => $q->role('guru'))->orderBy('name')->pluck('name', 'id');
            $plans = Plan::where('academic_term_id', $term->id)->get()->keyBy(fn ($p) => "$p->mustawa:$p->subject_id");
            $logs = $manager ? DiniyyahClassJournal::with('teacherAssignment')->whereNotNull('promes_slot')->whereHas('teacherAssignment', fn ($q) => $q->whereIn('diniyyah_class_subject_id', $classes->modelKeys()))->get()->groupBy('teacherAssignment.diniyyah_class_subject_id') : collect();
            foreach ($classes->groupBy(fn ($cs) => Plan::scopeKey($cs)['mustawa'].':'.$cs->subject_id)->sortKeys() as $key => $group) {
                $cs = $group->first();
                $level = Plan::scopeKey($cs)['mustawa'];
                $plan = $plans->get($key);
                $eligible = $teachers->only($assignments->whereIn('diniyyah_class_subject_id', $group->modelKeys())->pluck('teacher_id')->all());
                $writer = ! $manager && $plan && $eligible->has($plan->teacher_id) && $request->user()->teacher?->id === $plan->teacher_id;
                if (! $manager && ! $writer && ! ($plan?->status === 'approved' && $eligible->has($request->user()->teacher?->id))) {
                    continue;
                }
                if (($request->integer('level') && $request->integer('level') !== $level) || ($request->integer('subject') && $request->integer('subject') !== $cs->subject_id)) {
                    continue;
                }
                if ($manager && $request->filled('state') && ($plan?->status ?? 'unassigned') !== $request->input('state')) {
                    continue;
                }
                if ($request->integer('room')) {
                    $group = $group->where('classroom_term_id', $request->integer('room'));
                }
                if (! $group->count()) {
                    continue;
                }
                $stats = [];
                if ($manager && $plan?->status === 'approved') {
                    foreach ($group->sortByDesc('classroomTerm.classroom.gender_group') as $class) {
                        $entries = $logs->get($class->id, collect())->groupBy('promes_slot');
                        $detail = [];
                        $covered = $jp = $total = $validated = 0;
                        $effective = $plan->slots();
                        $weekCount = count($effective);
                        foreach ($plan->slots(true) as $slot => $label) {
                            $hits = $entries->get($slot, collect());
                            $count = $hits->count();
                            $hours = $hits->sum('jp_count');
                            if (isset($effective[$slot])) {
                                $covered += (int) ($count > 0);
                                $jp += min($plan->jp, $hours);
                            }
                            $total += $hours;
                            $validated += $hits->where('status', 'validated')->count();
                            $dates = $hits->sortBy('date')->map(fn ($j) => $j->date->format('d/m'))->implode(', ');
                            $detail[] = compact('label', 'count', 'hours', 'dates');
                        }
                        $target = $weekCount * $plan->jp;
                        $room = $class->classroomTerm;
                        $stats[] = compact('room', 'weekCount', 'detail', 'covered', 'jp', 'total', 'target', 'validated');
                    }
                }
                $rows[] = compact('cs', 'level', 'plan', 'eligible', 'writer', 'stats');
            }
        }

        return view('promes.index', compact('terms', 'term', 'rows', 'manager', 'portal', 'subjects', 'classes'));
    }

    private function writerPlan(Request $request, DiniyyahClassSubject $cs, DiniyyahKkmAssignmentRoster $roster): Plan
    {
        $key = Plan::scopeKey($cs);
        abort_unless($key && $cs->is_active && $request->routeIs('guru.*'), 403);
        $id = $request->user()->teacher?->id;
        abort_unless($id, 403);
        $plan = Plan::where($key)->where('teacher_id', $id)->whereIn('status', ['draft','returned'])->first();
        abort_unless($plan, 403);
        $this->checkAssignment($id, $key, $cs->classroomTerm->academicTerm, $roster);
        return $plan;
    }

    private function checkAssignment($id, array $key, AcademicTerm $term, DiniyyahKkmAssignmentRoster $roster): void
    {
        $ids = DiniyyahClassSubject::where('subject_id', $key['subject_id'])->where('is_active', true)
            ->whereHas('classroomTerm', fn ($q) => $q->where('academic_term_id', $term->id))
            ->with('classroomTerm.classroom')->get()
            ->filter(fn ($c) => $c->classroomTerm->classroom?->mustawaLevel() === $key['mustawa'])->modelKeys();
        abort_unless($id && Teacher::whereKey($id)->where('status', 'active')->whereHas('user', fn ($q) => $q->role('guru'))->exists()
            && $roster->assignments($term)->whereIn('diniyyah_class_subject_id', $ids)->where('teacher_id', $id)->exists(), 403);
    }

    public function template(Request $request, DiniyyahClassSubject $cs, DiniyyahKkmAssignmentRoster $roster, PromesWorkbook $excel)
    {
        $plan = $this->writerPlan($request, $cs, $roster);
        $term = $cs->classroomTerm->academicTerm;
        $book = $excel->create($plan, $cs->subject->name, $term->name.' '.$term->academicYear->name);
        $name = 'Promes-M'.$plan->mustawa.'-'.\Illuminate\Support\Str::slug($cs->subject->name).'-'.$plan->id.'.xlsx';
        return response()->streamDownload(function () use ($book) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        }, $name, ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Cache-Control'=>'private, no-store']);
    }

    public function preview(Request $request, DiniyyahClassSubject $cs, DiniyyahKkmAssignmentRoster $roster, PromesWorkbook $excel)
    {
        $plan = $this->writerPlan($request, $cs, $roster);
        $request->validate(['template'=>'required|file|extensions:xlsx|max:2048'], [
            'template.required'=>'Pilih template yang sudah diisi.',
            'template.extensions'=>'Gunakan berkas Excel .xlsx.',
            'template.max'=>'Ukuran Excel maksimal 2 MB.',
        ]);
        $preview = $excel->preview($plan, $request->file('template')->getRealPath());
        return redirect(route('guru.promes.index', ['term'=>$plan->academic_term_id,'level'=>$plan->mustawa,'subject'=>$plan->subject_id]).'#mapel-'.$cs->id)
            ->with('promesPreview', $preview + ['id'=>$plan->id,'version'=>$plan->version,'teacher'=>$plan->teacher_id]);
    }

    public function update(Request $request, DiniyyahClassSubject $cs, DiniyyahKkmAssignmentRoster $roster)
    {
        $key = Plan::scopeKey($cs);
        abort_unless($key && $cs->is_active, 404);
        $request->validate(['version' => 'required|integer', 'action' => 'required|in:assign,save,submit,approve,return']);
        $action = $request->input('action');
        $teacher = $request->routeIs('guru.*');
        abort_unless($teacher === in_array($action, ['save', 'submit']), 403);
        DB::transaction(function () use ($key, $request, $action, $teacher, $cs, $roster) {
            $term = AcademicTerm::lockForUpdate()->findOrFail($key['academic_term_id']);
            $plan = Plan::where($key)->lockForUpdate()->first() ?? new Plan($key);
            if (($plan->version ?? 0) !== $request->integer('version')) {
                throw ValidationException::withMessages(['version' => 'Promes berubah. Muat ulang sebelum menyimpan.']);
            }
            $editable = ! $plan->exists || in_array($plan->status, ['draft', 'returned']);
            if ($action === 'assign' || $teacher) {
                abort_unless($editable, 403);
                $id = $teacher ? $request->user()->teacher?->id : $request->integer('teacher_id');
                $this->checkAssignment($id, $key, $term, $roster);
                if (! $teacher) {
                    $plan->calendar ??= Plan::calendar($key['mustawa'], $term);
                    if (! $plan->calendar) {
                        throw ValidationException::withMessages(['term' => 'Periksa tanggal mulai dan akhir semester.']);
                    }
                    $plan->teacher_id = $id;
                    $plan->status = 'draft';
                } else {
                    abort_unless($plan->teacher_id === $id, 403);
                    $required = $action === 'submit' ? 'required' : 'nullable';
                    $rules = ['jp' => 'required|integer|in:1,2', 'goal' => "$required|string|max:3000"];
                    // One JSON field prevents PHP max_input_vars from dropping late checkboxes.
                    if ($request->has('matrix_json')) {
                        $request->validate(['matrix_json'=>'required|string|json']);
                        $request->merge(['matrix'=>json_decode($request->input('matrix_json'), true)]);
                        $request->request->remove('matrix_json');
                    }
                    if ($request->has('matrix')) {
                        $input = $request->validate($rules + [
                            'matrix_end' => 'required|in:1',
                            'matrix' => 'required|array|list|min:1',
                            'matrix.*' => 'array:start,chapter,material,slots',
                            'matrix.*.start' => 'sometimes|boolean',
                            'matrix.*.chapter' => 'nullable|string|max:1000',
                            'matrix.*.material' => 'present|nullable|string|max:1000',
                            'matrix.*.slots' => 'sometimes|array|list',
                            'matrix.*.slots.*' => 'integer|min:0',
                        ], ['goal.required'=>'Isi tujuan pembelajaran.', 'matrix_end.required'=>'Formulir tidak lengkap. Muat ulang halaman.']);
                        $matrix = [];
                        foreach ($input['matrix'] as $line) {
                            $matrix[] = (isset($line['start']) ? ['start'=>(bool)$line['start']] : []) + [
                                'chapter' => trim($line['chapter'] ?? ''),
                                'material' => trim($line['material'] ?? ''),
                                'slots' => array_values(array_unique(array_map('intval', $line['slots'] ?? []))),
                            ];
                        }
                        if (count(array_column($matrix, 'start')) > 0 && (empty($matrix[0]['start']) || count(array_column($matrix, 'start')) !== count($matrix))) {
                            throw ValidationException::withMessages(['matrix'=>'Susunan BAB tidak lengkap. Muat ulang halaman.']);
                        }
                        if (!isset($matrix[0]['start']) && count($matrix) !== count(PromesMatrix::rows($plan))) {
                            throw ValidationException::withMessages(['matrix'=>'Formulir lama tidak lengkap. Muat ulang halaman.']);
                        }
                        $plan->weeks = PromesMatrix::project($plan->calendar, $matrix, $action === 'submit') + ['_matrix'=>$matrix];
                    } else {
                        // A pre-upgrade tab must never overwrite a saved matrix.
                        if (isset($plan->weeks['_matrix'])) {
                            throw ValidationException::withMessages(['weeks'=>'Muat ulang untuk menggunakan format matriks terbaru.']);
                        }
                        $rules = ['jp' => 'required|integer|in:1,2', 'goal' => "$required|string|max:3000", 'weeks' => 'required|array'];
                        $weeks = [];
                        foreach ($plan->calendar as $i => $week) {
                            if ($week['event']) {
                                continue;
                            }
                            $rules["weeks.$i"] = 'required|array:chapter,material';
                            foreach (['chapter', 'material'] as $field) {
                                $rules["weeks.$i.$field"] = "$required|string|max:1000";
                            }
                            $weeks[] = $i;
                        }
                        $input = $request->validate($rules, ['required' => 'Lengkapi tujuan, bab, dan materi setiap pekan efektif sebelum mengajukan.']);
                        $plan->weeks = array_intersect_key($input['weeks'], array_flip($weeks));
                    }
                    $plan->jp = $input['jp'];
                    $plan->goal = $input['goal'] ?? null;
                    if ($action === 'submit') {
                        $plan->status = 'submitted';
                    }
                }
            } else {
                abort_unless($plan->status === 'submitted', 403);
                $request->validate(['note' => ($action === 'return' ? 'required' : 'nullable').'|string|max:2000']);
                $plan->status = $action === 'approve' ? 'approved' : 'returned';
                $plan->note = $request->input('note');
                $plan->reviewer_id = $request->user()->id;
                $plan->reviewed_at = now();
            }
            $plan->version = $request->integer('version') + 1;
            $plan->save();
        });

        return back()->with('status', 'Promes berhasil diperbarui.');
    }
}
