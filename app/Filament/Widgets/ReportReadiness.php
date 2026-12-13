<?php

namespace App\Filament\Widgets;

use App\Models\AcademicTerm;
use App\Models\ClassroomTerm;
use App\Services\ClassGradeReadinessReport;
use Filament\Widgets\Widget;

class ReportReadiness extends Widget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.report-readiness';

    public static function canView(): bool
    {
        return auth('admin')->user()?->hasRole('admin') ?? false;
    }

    protected function getViewData(): array
    {
        abort_unless(static::canView(), 403);

        $term = AcademicTerm::with('academicYear')->where('is_active', true)->latest('id')->first();
        $rows = collect();
        if ($term) {
            $reports = app(ClassGradeReadinessReport::class);
            $classes = ClassroomTerm::where('academic_term_id', $term->id)->orderBy('name')->get();
            foreach ($classes as $classroom) {
                $classroom->setRelation('academicTerm', $term);
                $report = $reports->build($classroom);
                $rows->push([
                    'id' => $classroom->id,
                    'name' => $classroom->name,
                    'count' => $report['studentCount'],
                    'ready' => $report['readyToPrint'],
                    'topics' => $report['byTopic']->keys()->join(', '),
                ]);
            }
        }

        return ['term' => $term, 'rows' => $rows->sortByDesc('ready'), 'readyCount' => $rows->where('ready', true)->count()];
    }
}
