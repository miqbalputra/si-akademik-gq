<?php

namespace App\Filament\Resources\DiniyyahAssessmentResults\Pages;

use App\Filament\Concerns\RequiresOpenGradeInput;
use App\Filament\Resources\DiniyyahAssessmentResults\DiniyyahAssessmentResultResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDiniyyahAssessmentResult extends CreateRecord
{
    use RequiresOpenGradeInput;

    protected static string $resource = DiniyyahAssessmentResultResource::class;
}
