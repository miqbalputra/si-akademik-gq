<?php

use App\Models\DiniyyahScoreComponent;
use App\Services\DiniyyahScoreCalculator;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DiniyyahScoreComponent::query()
            ->where('code', DiniyyahScoreComponent::SECOND_DAILY_TEST_CODE)
            ->where('component_group', 'daily')->where('is_required', true)
            ->whereHas('assessmentSet', fn ($set) => $set->whereIn('assessment_method', ['weighted', 'practical'])->whereHas('classSubject'))
            ->with('assessmentSet.classSubject')
            ->eachById(fn (DiniyyahScoreComponent $component) => app(DiniyyahScoreCalculator::class)->updateLegacySecondDailyTest($component));
    }

    public function down(): void
    {
        // Optional settings and completed grades must survive an application rollback.
    }
};
