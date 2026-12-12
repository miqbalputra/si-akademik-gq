<?php

namespace App\Http\Controllers;

use App\Models\TahfidzHalaqah;
use App\Models\TahfidzUasCategory;
use App\Models\TahfidzUasDay;
use App\Models\TahfidzUasScore;
use App\Models\TahfidzWeek;
use App\Models\TahfidzWeeklyScore;
use App\Services\GradeInputAccess;
use App\Services\TahfidzSabaqParser;
use App\Services\SurahAyatReference;
use App\Services\TahfidzScoreCalculator;
use App\Services\TahfidzUasCalculator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GuruTahfidzController extends Controller
{
    private function authorizeHalaqahAccess(Request $request, TahfidzHalaqah $halaqah): void
    {
        $user = $request->user();
        if ($user->hasRole('admin') || $user->hasRole('kabag_tahfidz')) {
            return;
        }

        $teacher = $user->teacher;
        if (! $teacher || ($halaqah->teacher_id !== $teacher->id && $halaqah->assistant_teacher_id !== $teacher->id)) {
            abort(403, 'Unauthorized access to this Halaqah.');
        }
    }

    public function index(Request $request, GradeInputAccess $access): View
    {
        $user = $request->user();
        $teacher = $user->teacher;

        $query = TahfidzHalaqah::query()
            ->with(['academicTerm.academicYear', 'activeMembers.student', 'teacher']);

        if (! $user->hasRole('admin') && ! $user->hasRole('kabag_tahfidz')) {
            $query->where(function ($q) use ($teacher) {
                $q->where('teacher_id', $teacher?->id ?? 0)
                  ->orWhere('assistant_teacher_id', $teacher?->id ?? 0);
            });
        }

        $halaqahs = $query->latest()->get();

        return view('guru.tahfidz.index', ['halaqahs' => $halaqahs, 'gradeInputOpen' => $access->isOpen()]);
    }

    public function show(Request $request, TahfidzHalaqah $halaqah, GradeInputAccess $access): View
    {
        $this->authorizeHalaqahAccess($request, $halaqah);

        $halaqah->load(['academicTerm.academicYear', 'activeMembers.student', 'teacher']);

        $weeks = TahfidzWeek::where('academic_term_id', $halaqah->academic_term_id)
            ->where('is_active', true)
            ->orderBy('week_number')
            ->get();

        $selectedMonth = (int) $request->query('month', $weeks->first()?->month_number ?? 0);

        $monthWeeks = $weeks->where('month_number', $selectedMonth);
        $members = $halaqah->activeMembers()->with('student')->orderBy('sort_order')->orderBy('student_id')->get();

        $scores = TahfidzWeeklyScore::query()
            ->whereIn('tahfidz_halaqah_member_id', $members->pluck('id'))
            ->whereIn('tahfidz_week_id', $monthWeeks->pluck('id'))
            ->get()
            ->keyBy(fn ($s) => $s->tahfidz_halaqah_member_id.'-'.$s->tahfidz_week_id);

        $monthlyRecaps = \App\Models\TahfidzMonthlyRecap::query()
            ->whereIn('tahfidz_halaqah_member_id', $members->pluck('id'))
            ->where('month_number', $selectedMonth)
            ->get()
            ->keyBy('tahfidz_halaqah_member_id');

        $availableMonths = $weeks->groupBy('month_number')->map(fn ($w) => [
            'number' => $w->first()->month_number,
            'label' => $w->first()->month_label ?? 'Bulan '.$w->first()->month_number,
        ])->sortBy('number')->values();

        $gradeInputOpen = $access->isOpen();

        return view('guru.tahfidz.show', compact('halaqah', 'weeks', 'monthWeeks', 'members', 'scores', 'availableMonths', 'selectedMonth', 'monthlyRecaps', 'gradeInputOpen'));
    }

    public function update(Request $request, TahfidzHalaqah $halaqah, TahfidzSabaqParser $parser, TahfidzScoreCalculator $calculator): RedirectResponse
    {
        $this->authorizeHalaqahAccess($request, $halaqah);

        $validated = $request->validate([
            'scores' => ['array'],
            'scores.*' => ['array'],
            'scores.*.*' => ['array'],
            'scores.*.*.surah_ayat' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! app(SurahAyatReference::class)->isValid($value)) {
                    $fail('Format surah dan ayat tidak valid atau rentang ayat melewati jumlah ayat surah.');
                }
            }],
            'scores.*.*.sabaq_amount' => ['nullable', 'string', 'max:255'],
            'scores.*.*.score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'scores.*.*.category' => ['nullable', 'string'],
            'scores.*.*.notes' => ['nullable', 'string'],
        ]);

        $members = $halaqah->activeMembers()->get()->keyBy('id');

        foreach ($validated['scores'] ?? [] as $memberId => $weeksData) {
            if (! $members->has($memberId)) {
                continue;
            }

            $member = $members->get($memberId);

            foreach ($weeksData as $weekId => $data) {
                $sabaqBaris = $parser->parseToBaris($data['sabaq_amount'] ?? null);

                if (blank($data['surah_ayat'] ?? null) && blank($data['sabaq_amount'] ?? null) && blank($data['score'] ?? null) && blank($data['notes'] ?? null)) {
                    TahfidzWeeklyScore::where([
                        'tahfidz_halaqah_member_id' => $memberId,
                        'tahfidz_week_id' => $weekId,
                    ])->delete();
                } else {
                    TahfidzWeeklyScore::withTrashed()->updateOrCreate(
                        [
                            'tahfidz_halaqah_member_id' => $memberId,
                            'tahfidz_week_id' => $weekId,
                        ],
                        [
                            'tahfidz_halaqah_id' => $halaqah->id,
                            'student_id' => $member->student_id,
                            'surah_ayat' => $data['surah_ayat'] ?? null,
                            'sabaq_amount' => $data['sabaq_amount'] ?? null,
                            'sabaq_baris' => $sabaqBaris,
                            'score' => $data['score'] ?? null,
                            'category' => $data['category'] ?? 'sabaq',
                            'notes' => $data['notes'] ?? null,
                            'input_by' => $request->user()->id,
                            'input_at' => now(),
                            'status' => 'draft',
                            'deleted_at' => null, // Restore if deleted
                        ]
                    );
                }
            }
        }

        foreach ($members as $member) {
            $calculator->recalculateMonthlyRecaps($member);
            $calculator->calculateSemesterRecap($member);
        }

        return redirect()->back()->with('status', 'Data pekanan berhasil disimpan.');
    }

    public function updateSingle(Request $request, TahfidzHalaqah $halaqah, TahfidzSabaqParser $parser, TahfidzScoreCalculator $calculator)
    {
        $this->authorizeHalaqahAccess($request, $halaqah);

        $validated = $request->validate([
            'week_id' => ['required', 'exists:tahfidz_weeks,id'],
            'member_id' => ['required', 'exists:tahfidz_halaqah_members,id'],
            'surah_ayat' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! app(SurahAyatReference::class)->isValid($value)) {
                    $fail('Format surah dan ayat tidak valid atau rentang ayat melewati jumlah ayat surah.');
                }
            }],
            'sabaq_amount' => ['nullable', 'string', 'max:255'],
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'category' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $member = $halaqah->activeMembers()->where('id', $validated['member_id'])->firstOrFail();
        
        $sabaqBaris = $parser->parseToBaris($validated['sabaq_amount'] ?? null);

        if (blank($validated['surah_ayat']) && blank($validated['sabaq_amount']) && blank($validated['score']) && blank($validated['notes'])) {
            TahfidzWeeklyScore::where([
                'tahfidz_halaqah_member_id' => $member->id,
                'tahfidz_week_id' => $validated['week_id'],
            ])->delete();
        } else {
            TahfidzWeeklyScore::withTrashed()->updateOrCreate(
                [
                    'tahfidz_halaqah_member_id' => $member->id,
                    'tahfidz_week_id' => $validated['week_id'],
                ],
                [
                    'tahfidz_halaqah_id' => $halaqah->id,
                    'student_id' => $member->student_id,
                    'surah_ayat' => $validated['surah_ayat'] ?? null,
                    'sabaq_amount' => $validated['sabaq_amount'] ?? null,
                    'sabaq_baris' => $sabaqBaris,
                    'score' => $validated['score'] ?? null,
                    'category' => $validated['category'] ?? 'sabaq',
                    'notes' => $validated['notes'] ?? null,
                    'input_by' => $request->user()->id,
                    'input_at' => now(),
                    'status' => 'draft',
                    'deleted_at' => null, // Restore if deleted
                ]
            );
        }

        $calculator->recalculateMonthlyRecaps($member);
        $calculator->calculateSemesterRecap($member);

        return response()->json(['success' => true]);
    }

    public function uasIndex(Request $request, TahfidzHalaqah $halaqah, GradeInputAccess $access): View
    {
        $this->authorizeHalaqahAccess($request, $halaqah);

        $halaqah->load(['academicTerm.academicYear', 'activeMembers.student']);

        $categories = TahfidzUasCategory::where('academic_term_id', $halaqah->academic_term_id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $days = TahfidzUasDay::where('academic_term_id', $halaqah->academic_term_id)
            ->where('is_active', true)
            ->orderBy('day_number')
            ->get();

        $members = $halaqah->activeMembers()->with('student')->orderBy('sort_order')->orderBy('student_id')->get();

        $scores = TahfidzUasScore::where('academic_term_id', $halaqah->academic_term_id)
            ->whereIn('student_id', $members->pluck('student_id'))
            ->get()
            ->keyBy(fn ($s) => $s->student_id.'-'.$s->tahfidz_uas_day_id.'-'.$s->tahfidz_uas_category_id);

        $gradeInputOpen = $access->isOpen();

        return view('guru.tahfidz.uas', compact('halaqah', 'categories', 'days', 'members', 'scores', 'gradeInputOpen'));
    }

    public function uasUpdate(Request $request, TahfidzHalaqah $halaqah, TahfidzUasCalculator $calculator): RedirectResponse
    {
        $this->authorizeHalaqahAccess($request, $halaqah);

        $validated = $request->validate([
            'scores' => ['array'],
            'scores.*' => ['array'],
            'scores.*.*' => ['array'],
            'scores.*.*.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $categories = TahfidzUasCategory::where('academic_term_id', $halaqah->academic_term_id)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $days = TahfidzUasDay::where('academic_term_id', $halaqah->academic_term_id)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $members = $halaqah->activeMembers()->with('student')->get()->keyBy('student_id');

        foreach ($validated['scores'] ?? [] as $studentId => $dayScores) {
            if (! $members->has($studentId)) {
                continue;
            }

            foreach ($dayScores as $dayId => $categoryScores) {
                if (! $days->has($dayId)) {
                    continue;
                }

                foreach ($categoryScores as $categoryId => $score) {
                    if (! $categories->has($categoryId)) {
                        continue;
                    }

                    TahfidzUasScore::updateOrCreate(
                        [
                            'tahfidz_uas_day_id' => $dayId,
                            'tahfidz_uas_category_id' => $categoryId,
                            'student_id' => $studentId,
                        ],
                        [
                            'academic_term_id' => $halaqah->academic_term_id,
                            'tahfidz_halaqah_id' => $halaqah->id,
                            'score' => $score,
                            'input_by' => $request->user()->id,
                        ]
                    );
                }
            }

            // Recalculate UAS result for this student
            $calculator->calculateForStudent($halaqah->academic_term_id, (int) $studentId);
        }

        return redirect()->back()->with('status', 'Nilai UAS berhasil disimpan dan dihitung ulang.');
    }
}
