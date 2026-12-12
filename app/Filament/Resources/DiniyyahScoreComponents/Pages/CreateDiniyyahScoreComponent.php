<?php

namespace App\Filament\Resources\DiniyyahScoreComponents\Pages;

use App\Filament\Concerns\RequiresOpenGradeInput;
use App\Filament\Resources\DiniyyahScoreComponents\DiniyyahScoreComponentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDiniyyahScoreComponent extends CreateRecord
{
    use RequiresOpenGradeInput;

    protected static string $resource = DiniyyahScoreComponentResource::class;
}
