<?php

namespace App\Http\Controllers;

use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahClassSubject;
use App\Models\DiniyyahScore;
use App\Models\SchoolEvent;
use App\Models\SchoolHoliday;
use App\Services\DiniyyahAssessmentAccess;
use App\Services\DiniyyahAssessmentComponentBuilder;
use App\Services\DiniyyahGradeLock;
use App\Services\DiniyyahInputProgressService;
use App\Services\DiniyyahKkmResolver;
use App\Services\DiniyyahPracticeScoreSetup;
use App\Services\DiniyyahScoreCalculator;
use App\Services\DiniyyahTeacherScoreEditor;
use App\Services\GradeInputAccess;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GuruDiniyyahScoreController extends Controller
{
    public function index(Request $request, DiniyyahInputProgressService $progressService, DiniyyahTeacherScoreEditor $editor, GradeInputAccess $access): View
    {
        $teacher = $request->user()->teacher;
        $gradeInputOpen = $access->isOpen();

        // Auto-create assessment sets for assignments that don't have one yet
        $ownedSubjects = app(DiniyyahAssessmentAccess::class)->classSubjects($request->user());
        $classroomId = $request->validate(['classroom_term_id' => ['nullable', 'integer', 'min:1']])['classroom_term_id'] ?? null;
        if ($classroomId !== null) {
            $ownedSubjects->where('classroom_term_id', $classroomId);
            abort_unless((clone $ownedSubjects)->exists(), 403);
        }
        $frozenClassrooms = [];
        if ($teacher) {
            $subjects = (clone $ownedSubjects)->with('subject')->withExists('assessmentSets')->get();

            $builder = new DiniyyahAssessmentComponentBuilder;

            foreach ($subjects as $classSubject) {
                $classroomTermId = $classSubject->classroom_term_id;
                $frozenClassrooms[$classroomTermId] ??= $this->frozen($classroomTermId);
                // Only missing sets need a transaction. Recheck locks and existence inside it.
                if (! $classSubject->assessment_sets_exists && $gradeInputOpen && ! $frozenClassrooms[$classroomTermId]) {
                    DB::transaction(function () use ($classSubject, $request, $builder, $access): void {
                        if (! $access->lockIsOpen()) {
                            return;
                        }
                        $classSubject->classroomTerm->academicTerm()->lockForUpdate()->firstOrFail();
                        if ($this->frozen($classSubject->classroom_term_id)) {
                            return;
                        }
                        $exists = DiniyyahAssessmentSet::where('diniyyah_class_subject_id', $classSubject->id)->exists();
                        if (! $exists) {
                            $newSet = DiniyyahAssessmentSet::create([
                                'diniyyah_class_subject_id' => $classSubject->id,
                                'title' => 'Penilaian '.$classSubject->subject?->name,
                                'tested_material' => '-',
                                'assessment_method' => $classSubject->subject?->isSuluk() ? 'direct_final' : ($classSubject->assessment_method ?? 'weighted'),
                                'kkm' => $classSubject->kkm,
                                'daily_weight' => $classSubject->daily_weight ?? 40,
                                'exam_weight' => $classSubject->exam_weight ?? 60,
                                'appears_on_ledger' => $classSubject->appears_on_ledger ?? true,
                                'appears_on_report' => $classSubject->appears_on_report ?? true,
                                'sort_order' => $classSubject->sort_order ?? 10,
                                'status' => 'active',
                                'created_by' => $request->user()->id,
                                'updated_by' => $request->user()->id,
                            ]);
                            $builder->createDefaults($newSet);
                        }
                    });
                }
            }
        }

        $assessmentSets = DiniyyahAssessmentSet::query()
            ->whereIn('diniyyah_class_subject_id', (clone $ownedSubjects)->select('id'))
            ->with([
                'classSubject.classroomTerm' => function ($query) {
                    $query->withCount(['enrollments as active_enrollments_count' => function ($q) {
                        $q->where('status', 'active')->forVisibleStudents();
                    }]);
                },
                'classSubject.classroomTerm.academicTerm.academicYear',
                'classSubject.classroomTerm.diniyyahLedgerSnapshots:id,classroom_term_id',
                'classSubject.subject',
                'classSubject.teacherAssignments.teacher',
                'components',
            ])
            ->withCount([
                'results as complete_students_count' => fn ($results) => $results
                    ->where('is_complete', true)->whereNotNull('final_score')
                    ->whereHas('classEnrollment', fn ($enrollment) => $enrollment
                        ->where('status', 'active')->forVisibleStudents()
                        ->whereIn('classroom_term_id', DiniyyahClassSubject::select('classroom_term_id')
                            ->whereColumn('id', 'diniyyah_assessment_sets.diniyyah_class_subject_id'))),
            ])
            ->latest()
            ->get();

        $summaries = $assessmentSets->mapWithKeys(fn (DiniyyahAssessmentSet $assessmentSet) => [
            $assessmentSet->id => $progressService->summary($assessmentSet),
        ]);

        $termIds = $assessmentSets
            ->pluck('classSubject.classroomTerm.academic_term_id')
            ->filter()
            ->unique()
            ->values();
        $classroomTermIds = $assessmentSets
            ->pluck('classSubject.classroom_term_id')
            ->filter()
            ->unique();
        $classroomTerms = ClassroomTerm::query()
            ->with('classroom')
            ->whereIn('id', $classroomTermIds)
            ->get()
            ->unique('id')
            ->values();

        $schoolEvents = SchoolEvent::query()
            ->with('targetClassroomTerms.classroom')
            ->when($termIds->isNotEmpty(), fn ($query) => $query->whereIn('academic_term_id', $termIds))
            ->when($termIds->isEmpty(), fn ($query) => $query->whereRaw('1 = 0'))
            ->visibleToTeachers()
            ->relevantToClassroomTerms($classroomTerms)
            ->overlapping(today(), today()->addDays(21))
            ->orderBy('starts_on')
            ->orderBy('title')
            ->get();

        $schoolHolidays = SchoolHoliday::query()
            ->when($termIds->isNotEmpty(), fn ($query) => $query->whereIn('academic_term_id', $termIds))
            ->when($termIds->isEmpty(), fn ($query) => $query->whereRaw('1 = 0'))
            ->whereBetween('holiday_date', [today()->toDateString(), today()->addDays(7)->toDateString()])
            ->orderBy('holiday_date')
            ->get();

        $upcomingAlerts = $this->buildUpcomingAlerts($schoolEvents, $schoolHolidays);

        foreach ($assessmentSets as $set) {
            $set->forceFill(app(DiniyyahKkmResolver::class)->resolve($set->classSubject, $set->kkm === null ? null : (float) $set->kkm));
        }

        $editableSets = $gradeInputOpen ? $assessmentSets->filter(fn ($set) => $editor->editable($set))->modelKeys() : [];
        $assessmentSets = $assessmentSets->sortByDesc(fn ($set) => in_array($set->id, $editableSets, true)
            && ($frozenClassrooms[$set->classSubject->classroom_term_id] ?? false))->values();

        return view('guru.diniyyah-scores.index', compact('assessmentSets', 'summaries', 'schoolEvents', 'upcomingAlerts', 'classroomId', 'frozenClassrooms', 'editableSets', 'gradeInputOpen'));
    }

    public function revisionAccess(Request $request, GradeInputAccess $access): JsonResponse
    {
        $owned = app(DiniyyahAssessmentAccess::class)->classSubjects($request->user());
        $ids = $access->isOpen() ? DiniyyahAssessmentSet::query()
            ->whereIn('diniyyah_class_subject_id', $owned->select('id'))
            ->whereIn('id', \App\Models\DiniyyahLedgerRevision::query()
                ->whereNull('closed_at')->whereNotNull('assessment_set_id')->select('assessment_set_id'))
            ->with('classSubject')->get()
            ->filter(fn ($set) => app(DiniyyahGradeLock::class)->allowsInput($set)
                && $this->frozen($set->classSubject->classroom_term_id))
            ->modelKeys() : [];

        return response()->json(['editable' => $ids])->header('Cache-Control', 'private, no-store');
    }

    public function edit(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahTeacherScoreEditor $editor, GradeInputAccess $access): View
    {
        Gate::authorize('inputScores', $assessmentSet);
        [$gradeInputOpen, $legacyMethodPreserved] = DB::transaction(function () use ($access, $assessmentSet): array {
            $open = $access->lockIsOpen();

            return [$open, $open && ! app(DiniyyahPracticeScoreSetup::class)->synchronize($assessmentSet)];
        });
        $assessmentSet->forceFill(app(DiniyyahKkmResolver::class)->resolve($assessmentSet->classSubject, $assessmentSet->kkm === null ? null : (float) $assessmentSet->kkm));

        $assessmentSet->load(['classSubject.classroomTerm', 'classSubject.subject']);
        $assessmentSet->setRelation('components', $assessmentSet->gradingComponents()->get());
        $builder = app(DiniyyahAssessmentComponentBuilder::class);
        $assessmentSet->setRelation('components', $builder->ordered($assessmentSet));
        $canEdit = $gradeInputOpen && $editor->editable($assessmentSet);
        $classLocked = $this->frozen($assessmentSet->classSubject->classroom_term_id);
        $canEditExamName = $gradeInputOpen && $editor->canEditExamName($assessmentSet);
        $examNameMissing = $assessmentSet->missingExamName();
        $nextComponents = ['ulangan' => $builder->nextCode($assessmentSet, 'ulangan'), 'tugas' => $builder->nextCode($assessmentSet, 'tugas')];

        $enrollments = ClassEnrollment::query()
            ->with('student')
            ->where('classroom_term_id', $assessmentSet->classSubject->classroom_term_id)
            ->where('status', 'active')
            ->forVisibleStudents()
            ->orderBy('roll_number')
            ->orderBy('student_id')
            ->get();

        $scores = $assessmentSet->gradingScores()
            ->whereIn('class_enrollment_id', $enrollments->pluck('id'))
            ->get()
            ->keyBy(fn (DiniyyahScore $score) => $score->class_enrollment_id.'-'.$score->diniyyah_score_component_id);

        $results = $assessmentSet->results()
            ->whereIn('class_enrollment_id', $enrollments->pluck('id'))
            ->get()
            ->keyBy('class_enrollment_id');

        $totalCells = $enrollments->count() * $assessmentSet->components->count();
        $filledCells = $scores->filter(fn (DiniyyahScore $score): bool => $score->score !== null)->count();
        $completeStudents = $assessmentSet->usesTafsirUas()
            ? $results->filter(fn ($result) => $assessmentSet->savedTafsirUas($result) !== null)->count()
            : $results->where('is_complete', true)->count();
        $completionPercentage = $enrollments->isNotEmpty() ? round($completeStudents / $enrollments->count() * 100, 2) : 0.0;
        $kkmFeedback = app(DiniyyahTeacherScoreEditor::class)->kkmFeedback($assessmentSet, $results);

        return view('guru.diniyyah-scores.edit', compact(
            'assessmentSet',
            'enrollments',
            'scores',
            'results',
            'totalCells',
            'filledCells',
            'completeStudents',
            'completionPercentage',
            'canEdit',
            'gradeInputOpen',
            'classLocked',
            'canEditExamName',
            'examNameMissing',
            'legacyMethodPreserved',
            'nextComponents',
            'kkmFeedback',
        ));
    }

    public function autosave(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahTeacherScoreEditor $editor): JsonResponse
    {
        Gate::authorize('inputScores', $assessmentSet);
        $data = $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:100'],
            'changes.*' => ['required', 'array:enrollment_id,component_id,score,original'],
            'changes.*.enrollment_id' => ['required', 'integer', 'min:1'],
            'changes.*.component_id' => ['required', 'integer', 'min:1'],
            'changes.*.score' => ['present', 'nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            // The original is a concurrency check and can be outside the range in legacy records.
            'changes.*.original' => ['present', 'nullable', 'numeric'],
        ]);

        return response()->json($editor->save($assessmentSet, $request->user(), $data['changes']))->header('Cache-Control', 'private, no-store');
    }

    public function addComponent(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahTeacherScoreEditor $editor): JsonResponse
    {
        Gate::authorize('inputScores', $assessmentSet);
        $data = $request->validate(['type' => ['required', 'in:ulangan,tugas'], 'expected_code' => ['required', 'string', 'max:64', 'regex:/^(ulangan_harian|nilai_tugas)_[0-9]+$/']]);

        return response()->json($editor->add($assessmentSet, $request->user(), $data['type'], $data['expected_code']))->header('Cache-Control', 'private, no-store');
    }

    public function removeComponent(Request $request, DiniyyahAssessmentSet $assessmentSet, int $componentId, DiniyyahTeacherScoreEditor $editor): JsonResponse
    {
        Gate::authorize('inputScores', $assessmentSet);

        return response()->json($editor->remove($assessmentSet, $request->user(), $componentId))->header('Cache-Control', 'private, no-store');
    }

    public function updateExamName(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahTeacherScoreEditor $editor): RedirectResponse
    {
        Gate::authorize('inputScores', $assessmentSet);
        abort_unless($editor->canEditExamName($assessmentSet), 403);

        $data = $request->validate([
            'tested_material' => ['required', 'string', 'max:255', Rule::notIn(DiniyyahAssessmentSet::EMPTY_EXAM_NAMES)],
            'original_material_hash' => ['required', 'string', 'size:64'],
        ], attributes: ['tested_material' => 'nama ujian praktik']);

        return app(DiniyyahKkmResolver::class)->withClassLocks($assessmentSet->classSubject->classroomTerm, function () use ($request, $assessmentSet, $editor, $data): RedirectResponse {
            $assessmentSet->refresh();
            Gate::authorize('inputScores', $assessmentSet);
            abort_unless($editor->canEditExamName($assessmentSet), 403);

            $redirect = redirect()->route('guru.diniyyah-scores.edit', $assessmentSet);
            if ($assessmentSet->tested_material !== $data['tested_material']) {
                if (hash('sha256', $assessmentSet->tested_material ?? '') !== $data['original_material_hash']) {
                    return $redirect->withErrors(['tested_material' => 'Nama ujian sudah berubah. Periksa nama yang tersimpan sebelum mengeditnya lagi.']);
                }
                $assessmentSet->update([
                    'tested_material' => $data['tested_material'],
                    'updated_by' => $request->user()->id,
                ]);
                app(DiniyyahGradeLock::class)->recordChange($assessmentSet, $request->user());
            }

            return $redirect->with('status', 'Nama ujian praktik berhasil disimpan.');
        });
    }

    public function update(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahScoreCalculator $calculator, DiniyyahTeacherScoreEditor $editor): RedirectResponse
    {
        Gate::authorize('inputScores', $assessmentSet);
        abort_unless($editor->editable($assessmentSet), 403);

        $scores = $request->input('scores');
        if (is_array($scores)) {
            $request->merge(['scores' => array_map(
                fn ($row) => is_array($row)
                    ? array_map(fn ($score) => is_string($score) ? str_replace(',', '.', $score) : $score, $row)
                    : $row,
                $scores,
            )]);
        }

        $validated = $request->validate([
            'scores' => ['array'],
            'scores.*' => ['array'],
            'scores.*.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        app(DiniyyahKkmResolver::class)->withClassLocks($assessmentSet->classSubject->classroomTerm, function () use ($assessmentSet, $validated, $request, $calculator, $editor): void {
            $assessmentSet->refresh();
            Gate::authorize('inputScores', $assessmentSet);
            abort_unless($editor->editable($assessmentSet), 403, 'Leger Diniyyah terkunci. Hubungi Admin atau Kabag Diniyyah untuk revisi.');
            app(DiniyyahPracticeScoreSetup::class)->synchronize($assessmentSet);
            $components = $assessmentSet->gradingComponents()->get()->keyBy('id');
            $enrollments = $assessmentSet->classSubject->classroomTerm->enrollments()->where('status', 'active')->forVisibleStudents()->get()->keyBy('id');
            $changed = false;
            foreach ($validated['scores'] ?? [] as $enrollmentId => $componentScores) {
                if (! $enrollments->has($enrollmentId)) {
                    continue;
                }

                foreach ($componentScores as $componentId => $score) {
                    $component = $components->get($componentId);
                    if (! $component) {
                        if ($assessmentSet->usesDirectPracticeScore()) {
                            throw ValidationException::withMessages(['scores' => 'Kolom nilai sudah berubah. Muat ulang halaman untuk mengisi Nilai Akhir.']);
                        }

                        continue;
                    }
                    if ($component->code === 'keaktifan_presensi') {
                        continue; // Browser input may never replace the journal-derived score.
                    }

                    $record = $assessmentSet->scores()->withTrashed()->firstOrNew([
                        'diniyyah_score_component_id' => $componentId, 'class_enrollment_id' => $enrollmentId,
                    ]);
                    abort_if($record->trashed(), 409, 'Nilai diarsipkan. Muat ulang halaman.');
                    $record->fill(['score' => $score]);
                    if ($record->isDirty('score') && ($record->exists || $record->score !== null)) {
                        $assessmentSet->scores()->save($record->fill([
                            'input_by' => $request->user()->id, 'input_at' => now(), 'status' => 'draft',
                        ]));
                        $changed = true;
                    }
                }

                $calculator->calculate($assessmentSet, $enrollments[$enrollmentId]);
            }
            if ($changed) {
                app(DiniyyahGradeLock::class)->recordChange($assessmentSet, $request->user());
            }
        });

        return redirect()
            ->route('guru.diniyyah-scores.edit', $assessmentSet)
            ->with('status', 'Nilai berhasil disimpan dan dihitung ulang.');
    }

    private function frozen(int $classroomTermId): bool
    {
        return app(DiniyyahGradeLock::class)->isLocked($classroomTermId);
    }

    /** @param Collection<int, SchoolEvent> $events
     * @param  Collection<int, SchoolHoliday>  $holidays
     * @return Collection<int, array<string, mixed>>
     */
    private function buildUpcomingAlerts(Collection $events, Collection $holidays): Collection
    {
        $eventAlerts = $events
            ->filter(fn (SchoolEvent $event) => $event->starts_on->lessThanOrEqualTo(today()->addDays(7)))
            ->map(function (SchoolEvent $event): array {
                return [
                    'kind' => 'event',
                    'kind_label' => $event->typeLabel(),
                    'priority_key' => $event->priorityKey(),
                    'priority_label' => $event->priorityLabel(),
                    'title' => $event->title,
                    'date_label' => $event->starts_on->equalTo($event->ends_on)
                        ? $event->starts_on->locale('id')->translatedFormat('l, d F Y')
                        : $event->starts_on->locale('id')->translatedFormat('l, d F Y').' s.d. '.$event->ends_on->locale('id')->translatedFormat('l, d F Y'),
                    'meta' => collect([$event->location, 'Target: '.$event->targetSummary()])->filter()->implode(' · '),
                    'description' => $event->description,
                    'countdown_label' => $this->countdownLabel($event->starts_on),
                    'sort_date' => $event->starts_on->toDateString(),
                ];
            });

        $holidayAlerts = $holidays->map(function (SchoolHoliday $holiday): array {
            return [
                'kind' => 'holiday',
                'kind_label' => 'Libur Sekolah',
                'priority_key' => 'medium',
                'priority_label' => 'Perlu Perhatian',
                'title' => $holiday->title,
                'date_label' => $holiday->holiday_date->locale('id')->translatedFormat('l, d F Y'),
                'meta' => null,
                'description' => $holiday->description,
                'countdown_label' => $this->countdownLabel($holiday->holiday_date),
                'sort_date' => $holiday->holiday_date->toDateString(),
            ];
        });

        return $eventAlerts
            ->concat($holidayAlerts)
            ->sortBy('sort_date')
            ->values()
            ->take(5);
    }

    private function countdownLabel(CarbonInterface $date): string
    {
        $days = today()->diffInDays($date, false);

        return match (true) {
            $days < 0 => 'Sudah lewat',
            $days === 0 => 'Hari ini',
            $days === 1 => 'Besok',
            default => $days.' hari lagi',
        };
    }
}
