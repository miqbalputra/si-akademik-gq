<?php

namespace App\Http\Controllers;

use App\Models\DiniyyahLedgerRevision;
use App\Models\DiniyyahLedgerSnapshot;
use App\Models\DiniyyahTeacherAssignment;
use App\Models\Rpp;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class KabagDiniyyahDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'kabag_diniyyah']), 403);

        return view('kabag.diniyyah.dashboard', [
            'summary' => [
                'submitted_kkms' => \App\Models\DiniyyahKkmRevision::where('status', 'submitted')->count(),
                'locked_ledgers' => DiniyyahLedgerSnapshot::query()->whereNotNull('diniyyah_locked_at')->orWhereIn('status', ['locked', 'published'])->count(),
            'revision_assessments' => DiniyyahLedgerRevision::whereNotNull('assessment_set_id')->whereNull('closed_at')->count(),
                'active_assignments' => DiniyyahTeacherAssignment::query()->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()->toDateString()))->count(),
                'rpps' => Rpp::query()->count(),
            ],
        ]);
    }
}
