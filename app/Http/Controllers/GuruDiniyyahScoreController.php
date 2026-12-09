<?php

namespace App\Http\Controllers;

use App\Models\ClassEnrollment;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\DiniyyahScore;
use App\Models\ReportCard;
use App\Models\SchoolEvent;
use App\Models\SchoolHoliday;
use App\Services\DiniyyahAssessmentAccess;
use App\Services\DiniyyahAssessmentComponentBuilder;
use App\Services\DiniyyahAssessmentWorkflow;
use App\Services\DiniyyahInputProgressService;
use App\Services\DiniyyahKkmResolver;
use App\Services\DiniyyahPracticeScoreSetup;
use App\Services\DiniyyahScoreCalculator;
use App\Services\DiniyyahTeacherScoreEditor;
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
    public function index(Request $request, DiniyyahInputProgressService $progressService): View
    {
        $teacher = $request->user()->teacher;

        // Auto-create assessment sets for assignments that don't have one yet
        $ownedSubjects = app(DiniyyahAssessmentAccess::class)->classSubjects($request->user());
        $classroomId = $request->validate(['classroom_term_id' => ['nullable', 'integer', 'min:1']])['classroom_term_id'] ?? null;
        if ($classroomId !== null) {
            $ownedSubjects->where('classroom_term_id', $classroomId);
            abort_unless((clone $ownedSubjects)->exists(), 403);
        }
        $frozenClassrooms = [];
        if ($teacher) {
            $subjects = (clone $ownedSubjects)->with('subject')->get();

            $builder = new DiniyyahAssessmentComponentBuilder;

            foreach ($subjects as $classSubject) {
                $classroomTermId = $classSubject->classroom_term_id;
                $frozenClassrooms[$classroomTermId] = $this->frozen($classroomTermId);
                if (! $frozenClassrooms[$classroomTermId]) {
                    DB::transaction(function () use ($classSubject, $request, $builder): void {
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
                'classSubject.subject',
                'components',
                'results',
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

        return view('guru.diniyyah-scores.index', compact('assessmentSets', 'summaries', 'schoolEvents', 'upcomingAlerts', 'classroomId', 'frozenClassrooms'));
    }

    public function edit(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahTeacherScoreEditor $editor): View
    {
        Gate::authorize('inputScores', $assessmentSet);
        $legacyMethodPreserved = ! app(DiniyyahPracticeScoreSetup::class)->synchronize($assessmentSet);
        $assessmentSet->forceFill(app(DiniyyahKkmResolver::class)->resolve($assessmentSet->classSubject, $assessmentSet->kkm === null ? null : (float) $assessmentSet->kkm));

        $assessmentSet->load(['classSubject.classroomTerm', 'classSubject.subject']);
        $assessmentSet->setRelation('components', $assessmentSet->gradingComponents()->get());
        $builder = app(DiniyyahAssessmentComponentBuilder::class);
        $assessmentSet->setRelation('components', $builder->ordered($assessmentSet));
        $canEdit = $editor->editable($assessmentSet);
        $canEditExamName = $editor->canEditExamName($assessmentSet);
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
        $completeStudents = $results->where('is_complete', true)->count();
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
            'changes.*.original' => ['present', 'nullable', 'numeric', 'min:0', 'max:100'],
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
            }

            return $redirect->with('status', 'Nama ujian praktik berhasil disimpan.');
        });
    }

    public function update(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahScoreCalculator $calculator): RedirectResponse
    {
        Gate::authorize('inputScores', $assessmentSet);
        abort_unless(in_array($assessmentSet->status, ['active', 'needs_revision'], true), 403);

        // Cegah mengubah nilai setelah leger kelas dikunci/dipublikasikan —
        // nilai sumber sudah dibekukan ke snapshot leger, mengubahnya akan
        // mendesinkronisasi rapor yang sudah terbit.
        $ledgerFrozen = DiniyyahLedgerSnapshot::query()
            ->where('classroom_term_id', $assessmentSet->classSubject->classroom_term_id)
            ->whereIn('status', ['locked', 'published'])
            ->exists();
        abort_if($ledgerFrozen, 403, 'Nilai tidak dapat diubah karena leger kelas sudah dikunci atau dipublikasikan.');

        $validated = $request->validate([
            'scores' => ['array'],
            'scores.*' => ['array'],
            'scores.*.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $enrollmentIds = ClassEnrollment::query()
            ->where('classroom_term_id', $assessmentSet->classSubject->classroom_term_id)
            ->where('status', 'active')
            ->forVisibleStudents()
            ->pluck('id')
            ->all();

        app(DiniyyahKkmResolver::class)->withClassLocks($assessmentSet->classSubject->classroomTerm, function () use ($assessmentSet, $validated, $enrollmentIds, $request, $calculator): void {
            $assessmentSet->refresh();
            Gate::authorize('inputScores', $assessmentSet);
            abort_unless(in_array($assessmentSet->status, ['active', 'needs_revision'], true), 403);
            abort_if($this->frozen($assessmentSet->classSubject->classroom_term_id), 403, 'Leger atau rapor kelas sudah terkunci.');
            app(DiniyyahPracticeScoreSetup::class)->synchronize($assessmentSet);
            $components = $assessmentSet->gradingComponents()->get()->keyBy('id');
            foreach ($validated['scores'] ?? [] as $enrollmentId => $componentScores) {
                if (! in_array((int) $enrollmentId, $enrollmentIds, true)) {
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

                    DiniyyahScore::updateOrCreate(
                        [
                            'diniyyah_score_component_id' => $componentId,
                            'class_enrollment_id' => $enrollmentId,
                        ],
                        [
                            'diniyyah_assessment_set_id' => $assessmentSet->id,
                            'score' => $score,
                            'input_by' => $request->user()->id,
                            'input_at' => now(),
                            'status' => 'draft',
                        ],
                    );
                }

                $calculator->calculate($assessmentSet, ClassEnrollment::findOrFail($enrollmentId));
            }

        });

        return redirect()
            ->route('guru.diniyyah-scores.edit', $assessmentSet)
            ->with('status', 'Nilai berhasil disimpan dan dihitung ulang.');
    }

    public function submit(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahAssessmentWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('inputScores', $assessmentSet);
        abort_unless(in_array($assessmentSet->status, ['active', 'needs_revision'], true), 403);

        try {
            app(DiniyyahKkmResolver::class)->withClassLocks($assessmentSet->classSubject->classroomTerm, function () use ($assessmentSet, $workflow): void {
                $assessmentSet->refresh();
                Gate::authorize('inputScores', $assessmentSet);
                abort_unless(in_array($assessmentSet->status, ['active', 'needs_revision'], true), 403);
                abort_if($this->frozen($assessmentSet->classSubject->classroom_term_id), 403, 'Leger atau rapor kelas sudah terkunci.');
                $workflow->submit($assessmentSet);
            });
        } catch (ValidationException $exception) {
            return redirect()->route('guru.diniyyah-scores.edit', $assessmentSet)->withErrors($exception->errors());
        }

        return redirect()->route('guru.diniyyah-scores.index')->with('status', 'Nilai diajukan ke Kabag Diniyyah.');
    }

    private function frozen(int $classroomTermId): bool
    {
        return DiniyyahLedgerSnapshot::where('classroom_term_id', $classroomTermId)->whereIn('status', ['locked', 'published'])->exists()
            || ReportCard::where('classroom_term_id', $classroomTermId)->whereIn('status', ['locked', 'published'])->exists();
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
