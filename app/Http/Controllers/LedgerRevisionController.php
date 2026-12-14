<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\DiniyyahLedgerSnapshot;
use App\Services\DiniyyahGradeLock;
use App\Services\GradeInputAccess;
use Illuminate\Http\Request;

class LedgerRevisionController extends Controller
{
    public function index(Request $request, GradeInputAccess $access)
    {
        $terms = AcademicTerm::with('academicYear')->orderByDesc('is_active')->orderByDesc('id')->get();
        $term = $terms->find($request->integer('term')) ?? $terms->first();
        $ledgers = DiniyyahLedgerSnapshot::where('academic_term_id', $term?->id)
            ->where(fn ($q) => $q->whereIn('status', ['locked', 'published'])
                ->orWhere(fn ($q) => $q->where('status', 'draft')->whereNotNull('diniyyah_locked_at')))
            ->where('snapshot_data->layout_version', 'combined-v1')
            ->with(['classroomTerm', 'revisions' => fn ($q) => $q->whereNull('closed_at')])
            ->get()->sortBy('classroomTerm.name', SORT_NATURAL);

        return view('admin.ledger-revisions', compact('terms', 'term', 'ledgers') + ['enabled' => $access->isOpen()]);
    }

    public function store(Request $request, DiniyyahLedgerSnapshot $snapshot, DiniyyahGradeLock $lock)
    {
        $data = $request->validate(['scope' => 'required|in:diniyyah,tahfidz,all', 'reason' => 'nullable|string|max:1000']);
        $lock->openClassRevision($snapshot, $request->user('admin'), $data['scope'], $data['reason'] ?? null);

        return redirect()->route('admin.ledger-revisions.index', ['term' => $snapshot->academic_term_id])
            ->with('status', 'Akses revisi dibuka untuk '.$snapshot->classroomTerm->name.'. Beri tahu guru pengampu dan wali kelas.');
    }
}
