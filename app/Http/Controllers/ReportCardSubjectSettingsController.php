<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahSubject;
use App\Services\ReportCardSubjectLayout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        $order = $term ? $layout->termOrder($term->id) : [];
        $termSubjects = $term ? $layout->termOptions($term->id, $order) : [];
        $subjects = $classroom ? $layout->options($classroom) : [];

        return view('admin.report-card-subjects.index', ['namesVersion' => $layout->namesVersion($termSubjects)] + compact('terms', 'term', 'classrooms', 'classroom', 'subjects', 'order', 'termSubjects'));
    }

    public function updateOrder(Request $request, AcademicTerm $term, ReportCardSubjectLayout $layout): RedirectResponse
    {
        if (! Schema::hasTable('report_card_subject_orders')) {
            return back()->withErrors(['positions' => 'Tabel urutan bersama belum tersedia. Jalankan migrasi pengaturan urutan rapor terlebih dahulu.']);
        }
        if ($request->has('arabic_names') && !Schema::hasTable('report_card_subject_names')) {
            return back()->withInput()->withErrors(['arabic_names' => 'Tabel nama Arab rapor belum tersedia. Jalankan migrasi nama mapel terlebih dahulu.']);
        }
        $input = $request->validate([
            'arabic_names' => ['sometimes', 'array'],
            'arabic_names.*' => ['nullable', 'string', 'max:255'],
            'names_version' => ['required_with:arabic_names', 'string', 'size:64'],
            'positions' => ['required', 'array'],
            'positions.*' => ['required', 'integer', 'between:1,9999', 'distinct'],
        ], ['positions.*.distinct' => 'Gunakan nomor urut yang berbeda untuk setiap mapel.'],
            ['positions.*' => 'nomor urut mapel']);

        DB::transaction(function () use ($term, $layout, $input, $request): void {
            AcademicTerm::whereKey($term->id)->lockForUpdate()->firstOrFail();
            if (isset($input['arabic_names'])) {
                DiniyyahSubject::whereKey(array_keys($input['arabic_names']))->orderBy('id')->lockForUpdate()->get();
            }
            $before = $layout->termOrder($term->id);
            $options = $layout->termOptions($term->id, $before);
            $positions = array_map('intval', $input['positions']);
            if (array_diff_key($options, $positions) || array_diff_key($positions, $options)) {
                throw ValidationException::withMessages(['positions' => 'Daftar mapel berubah. Muat ulang lalu periksa urutannya.']);
            }
            if (isset($input['arabic_names'])) {
                $names = $input['arabic_names'];
                if (array_diff_key($options, $names) || array_diff_key($names, $options)
                    || !hash_equals($layout->namesVersion($options), $input['names_version'])) {
                    throw ValidationException::withMessages(['arabic_names' => 'Nama atau daftar mapel berubah. Muat ulang halaman sebelum menyimpan.']);
                }
                foreach ($names as $id => $name) {
                    $previous = $options[$id]['arabic_name'];
                    if ($previous === $name) {
                        continue;
                    }
                    if ($name === null) {
                        DB::table('report_card_subject_names')->where('subject_id', $id)->delete();
                    } else {
                        DB::table('report_card_subject_names')->upsert([[
                            'subject_id' => $id, 'arabic_name' => $name,
                            'created_at' => now(), 'updated_at' => now(),
                        ]], ['subject_id'], ['arabic_name', 'updated_at']);
                    }
                    activity('report_cards')->performedOn($term)->causedBy($request->user('admin'))
                        ->withProperties(['subject_id' => $id, 'before' => $previous, 'after' => $name])
                        ->log('report_card_arabic_name_updated');
                }
            }
            DB::table('report_card_subject_orders')->upsert([[
                'academic_term_id' => $term->id,
                'positions' => json_encode($positions, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]], ['academic_term_id'], ['positions', 'updated_at']);
            activity('report_cards')->performedOn($term)->causedBy($request->user('admin'))
                ->withProperties(['before' => $before, 'after' => $positions])->log('report_card_subject_order_updated');
        }, 3);

        return to_route('admin.report-card-subjects.index', ['academic_term_id' => $term->id])
            ->with('status', 'Pengaturan mapel rapor untuk semua kelas berhasil disimpan.');
    }

    public function update(Request $request, ClassroomTerm $classroom, ReportCardSubjectLayout $layout): RedirectResponse
    {
        $data = $request->validate([
            'subjects' => ['required', 'array'],
            'subjects.*' => ['required', 'array:visible,sort_order'],
            'subjects.*.visible' => ['required', 'boolean'],
            'subjects.*.sort_order' => ['sometimes', 'integer', 'between:1,9999'],
        ], attributes: [
            'subjects.*.visible' => 'tampilan mata pelajaran',
            'subjects.*.sort_order' => 'urutan mata pelajaran',
        ]);

        DB::transaction(function () use ($classroom, $layout, $data, $request): void {
            ClassroomTerm::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            $options = collect($layout->options($classroom))->where('available', true);
            $submitted = collect($data['subjects']);
            if ($options->pluck('id')->sort()->values()->all() !== $submitted->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages(['subjects' => 'Daftar mata pelajaran berubah. Muat ulang halaman, lalu periksa pengaturannya.']);
            }
            $before = $layout->settings($classroom);
            $shared = $layout->termOrder($classroom->academic_term_id) !== [];
            $settings = array_replace($before, $submitted->map(fn (array $subject, $id): array => [
                'visible' => (bool) $subject['visible'],
                'sort_order' => $shared ? ($before[$id]['sort_order'] ?? null) : (int) ($subject['sort_order'] ?? $options->firstWhere('id', $id)['sort_order']),
                'arabic_name' => $before[$id]['arabic_name'] ?? null,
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
