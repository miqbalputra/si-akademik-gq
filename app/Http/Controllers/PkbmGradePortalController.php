<?php

namespace App\Http\Controllers;

use App\Models\PkbmGradeLink;
use App\Services\PkbmGradeReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class PkbmGradePortalController extends Controller
{
    public function index(Request $request, PkbmGradeLink $link): Response
    {
        if (! $this->authorized($request, $link)) {
            return response()->view('pkbm.access', compact('link'));
        }

        $classroom = $link->classroomTerm()->with('academicTerm.academicYear')->firstOrFail();
        $subjects = $link->allowedSubjects()->with('subject')->orderBy('sort_order')->orderBy('id')->get();

        return response()->view('pkbm.subjects', compact('link', 'classroom', 'subjects'));
    }

    public function unlock(Request $request, PkbmGradeLink $link): RedirectResponse|Response
    {
        abort_unless($link->enabled, 404);
        $pin = $request->input('pin');
        if (! is_string($pin) || ! preg_match('/\A[0-9]{8}\z/', $pin) || ! Hash::check($pin, $link->pin_hash)) {
            return response()->view('pkbm.access', [
                'link' => $link,
                'pinError' => 'PIN belum cocok. Masukkan 8 angka dari admin sekolah.',
            ], 422);
        }

        $request->session()->regenerate(true);
        $request->session()->put($this->sessionKey($link), [
            'version' => $link->access_version,
            'expires_at' => now()->addHours(4)->timestamp,
        ]);

        return to_route('pkbm.entry', $link);
    }

    public function show(Request $request, PkbmGradeLink $link, string $subject, PkbmGradeReader $grades): RedirectResponse|Response
    {
        if (! $this->authorized($request, $link)) {
            return to_route('pkbm.entry', $link);
        }

        $subjectId = filter_var($subject, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($subjectId === false, 404);
        $classSubject = $link->allowedSubjects()->with('subject')->findOrFail($subjectId);
        $classroom = $link->classroomTerm()->with('academicTerm.academicYear')->firstOrFail();

        return response()->view('pkbm.grades', compact('link', 'classroom', 'classSubject') + $grades->read($classroom, $classSubject));
    }

    public function lock(Request $request, PkbmGradeLink $link): RedirectResponse
    {
        $request->session()->forget($this->sessionKey($link));

        return to_route('pkbm.entry', $link);
    }

    private function authorized(Request $request, PkbmGradeLink $link): bool
    {
        abort_unless($link->enabled, 404);
        $key = $this->sessionKey($link);
        $grant = $request->session()->get($key);
        if (($grant['version'] ?? null) === $link->access_version && ($grant['expires_at'] ?? 0) > now()->timestamp) {
            return true;
        }

        $request->session()->forget($key);

        return false;
    }

    private function sessionKey(PkbmGradeLink $link): string
    {
        return 'pkbm.access.'.$link->token;
    }
}
