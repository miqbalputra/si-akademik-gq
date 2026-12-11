<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\ClassroomTerm;
use App\Services\ReportCardSubjectLayout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportCardSubjectSettingsController extends Controller
{
    public function index(Request $request, ReportCardSubjectLayout $layout): View
    {
        $filters = $request->validate([
            'academic_term_id' => ['nullable', 'integer', 'exists:academic_terms,id'],
            'classroom_term_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $terms = AcademicTerm::with('academicYear')->orderByDesc('is_active')->orderByDesc('id')->get();
        $term = isset($filters['academic_term_id']) ? $terms->find($filters['academic_term_id']) : $terms->first();
        $classrooms = $term ? ClassroomTerm::where('academic_term_id', $term->id)->orderBy('name')->get() : collect();
        $classroom = isset($filters['classroom_term_id']) ? $classrooms->find($filters['classroom_term_id']) : null;
        abort_if(isset($filters['classroom_term_id']) && ! $classroom, 404);
        $subjects = $classroom ? $layout->options($classroom) : [];

        return view('admin.report-card-subjects.index', compact('terms', 'term', 'classrooms', 'classroom', 'subjects'));
    }

    public function update(Request $request, ClassroomTerm $classroom, ReportCardSubjectLayout $layout): RedirectResponse
    {
        $data = $request->validate([
            'subjects' => ['required', 'array'],
            'subjects.*' => ['required', 'array:visible,sort_order,arabic_name'],
            'subjects.*.visible' => ['required', 'boolean'],
            'subjects.*.sort_order' => ['required', 'integer', 'between:1,9999'],
            'subjects.*.arabic_name' => ['nullable', 'string', 'max:255'],
        ], attributes: [
            'subjects.*.visible' => 'tampilan mata pelajaran',
            'subjects.*.sort_order' => 'urutan mata pelajaran',
            'subjects.*.arabic_name' => 'nama Arab mata pelajaran',
        ]);

        DB::transaction(function () use ($classroom, $layout, $data, $request): void {
            ClassroomTerm::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            $options = collect($layout->options($classroom))->where('available', true);
            $submitted = collect($data['subjects']);
            if ($options->pluck('id')->sort()->values()->all() !== $submitted->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages(['subjects' => 'Daftar mata pelajaran berubah. Muat ulang halaman, lalu periksa pengaturannya.']);
            }
            $before = $layout->settings($classroom);
            $settings = array_replace($before, $submitted->map(fn (array $subject): array => [
                'visible' => (bool) $subject['visible'],
                'sort_order' => (int) $subject['sort_order'],
                'arabic_name' => $subject['arabic_name'] ?? null,
            ])->all());
            $layout->save($classroom, $settings);
            activity('report_cards')->performedOn($classroom)->causedBy($request->user('admin'))
                ->withProperties(['before' => $before, 'after' => $settings])->log('report_card_subject_settings_updated');
        }, 3);

        return to_route('admin.report-card-subjects.index', [
            'academic_term_id' => $classroom->academic_term_id,
            'classroom_term_id' => $classroom->id,
        ])->with('status', 'Pengaturan mata pelajaran rapor disimpan.');
    }
}
