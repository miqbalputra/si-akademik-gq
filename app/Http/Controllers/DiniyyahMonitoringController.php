<?php

namespace App\Http\Controllers;

use App\Models\DiniyyahAssessmentSet;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\DiniyyahLedgerRevision;
use App\Services\DiniyyahAssessmentWorkflow;
use App\Services\DiniyyahGradeLock;
use App\Services\DiniyyahInputProgressService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DiniyyahMonitoringController extends Controller
{
    public function index(Request $request, DiniyyahInputProgressService $progressService): View
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'kabag_diniyyah', 'kepala_sekolah']), 403);

        $summaries = $progressService->summaries();
        $classrooms = $summaries->pluck('classroom_name')->filter()->unique()->sort()->values();
        $subjects = $summaries->pluck('subject_name')->filter()->unique()->sort()->values();
        $statuses = $summaries->pluck('status')->filter()->unique()->sort()->values();
        $lockedClasses = DiniyyahLedgerSnapshot::whereIn('classroom_term_id', $summaries->map(fn ($item) => $item['assessment_set']->classSubject->classroom_term_id))
            ->where(fn ($query) => $query->whereNotNull('diniyyah_locked_at')->orWhereIn('status', ['locked', 'published']))
            ->pluck('classroom_term_id');
        $openRevisions = DiniyyahLedgerRevision::whereNull('closed_at')->pluck('assessment_set_id');

        $summaries = $summaries
            ->when($request->filled('classroom'), fn ($items) => $items->where('classroom_name', $request->string('classroom')->toString()))
            ->when($request->filled('subject'), fn ($items) => $items->where('subject_name', $request->string('subject')->toString()))
            ->when($request->filled('status'), fn ($items) => $items->where('status', $request->string('status')->toString()))
            ->when($request->boolean('needs_attention'), fn ($items) => $items->filter(
                fn (array $summary): bool => $summary['incomplete_students'] > 0 || $summary['assessment_set']->missingExamName()
                    || $openRevisions->contains($summary['assessment_set']->id)
            ))
            ->values();

        return view('diniyyah.monitoring.index', [
            'summaries' => $summaries,
            'classrooms' => $classrooms,
            'subjects' => $subjects,
            'statuses' => $statuses,
            'lockedClasses' => $lockedClasses,
            'openRevisions' => $openRevisions,
        ]);
    }

    public function approve(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahAssessmentWorkflow $workflow): RedirectResponse
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'kabag_diniyyah']), 403);
        abort_unless($assessmentSet->status === 'submitted', 403);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $workflow->approve($assessmentSet, $request->user(), $validated['notes'] ?? null);

        return redirect()
            ->route('diniyyah.monitoring.index')
            ->with('status', 'Nilai berhasil divalidasi.');
    }

    public function requestRevision(Request $request, DiniyyahAssessmentSet $assessmentSet, DiniyyahAssessmentWorkflow $workflow, DiniyyahGradeLock $lock): RedirectResponse
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'kabag_diniyyah']), 403);
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($lock->isLocked($assessmentSet->classSubject->classroom_term_id)) {
            $lock->openRevision($assessmentSet, $request->user(), $validated['notes'] ?? null);

            return redirect()->route('diniyyah.monitoring.index')->with('status', 'Akses revisi nilai mapel dibuka untuk guru pengampu.');
        }

        abort_unless(in_array($assessmentSet->status, ['submitted', 'validated'], true), 403);
        $workflow->requestRevision($assessmentSet, $request->user(), $validated['notes'] ?? null);

        return redirect()
            ->route('diniyyah.monitoring.index')
            ->with('status', 'Nilai dikembalikan untuk revisi.');
    }
}
