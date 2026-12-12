<?php

namespace App\Filament\Resources\DiniyyahAssessmentSets\Pages;

use App\Filament\Concerns\RequiresOpenGradeInput;
use App\Filament\Resources\DiniyyahAssessmentSets\DiniyyahAssessmentSetResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDiniyyahAssessmentSet extends CreateRecord
{
    use RequiresOpenGradeInput;

    protected static string $resource = DiniyyahAssessmentSetResource::class;
}
