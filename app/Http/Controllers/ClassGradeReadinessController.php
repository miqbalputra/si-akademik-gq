<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\ClassroomTerm;
use App\Services\ClassGradeReadinessReport;
use App\Services\GradeReadinessExport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class ClassGradeReadinessController extends Controller
{
    public function index(Request $request, ClassGradeReadinessReport $reports, GradeReadinessExport $exports): Response
    {
        $data = $request->validate([
            'academic_term_id' => ['nullable', 'integer', 'min:1'],
            'classroom_term_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $terms = AcademicTerm::with('academicYear')->orderByDesc('is_active')->orderByDesc('id')->get();
        $classroom = isset($data['classroom_term_id']) ? ClassroomTerm::findOrFail($data['classroom_term_id']) : null;
        $termId = $data['academic_term_id'] ?? $classroom?->academic_term_id;
        $term = $termId ? $terms->find($termId) : $terms->first();
        abort_if($termId && ! $term, 404);
        abort_if($classroom && (int) $classroom->academic_term_id !== (int) $term?->id, 404);
        $classes = $term ? ClassroomTerm::where('academic_term_id', $term->id)->orderBy('name')->get() : collect();
        $report = $classroom ? $reports->build($classroom) : null;
        $tables = $report ? $exports->tables($report) : [];
        $jpgPageCount = count($exports->jpgPages($tables));

        return response()->view('admin.class-grade-readiness.index', compact('terms', 'term', 'classes', 'classroom', 'report', 'tables', 'jpgPageCount'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, ClassroomTerm $classroom, string $format, ClassGradeReadinessReport $reports, GradeReadinessExport $exports): Response
    {
        $report = $reports->build($classroom);
        $tables = $exports->tables($report);
        $filename = 'rekap-kelengkapan-'.Str::slug($classroom->name).'-'.$classroom->id;
        if ($format === 'pdf') {
            return $exports->pdf($report, $tables)->download($filename.'.pdf')->header('Cache-Control', 'private, no-store');
        }

        abort_unless($exports->supportsJpg(), 503, 'Server perlu dukungan GD dan font laporan untuk membuat JPG.');
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1']])['page'] ?? 1);
        $pages = $exports->jpgPages($tables);
        abort_unless(isset($pages[$page - 1]), 404);

        return response($exports->jpg($report, $pages, $page), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'attachment; filename="'.$filename.'-'.$page.'.jpg"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
