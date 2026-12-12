<?php

namespace App\Filament\Resources\DiniyyahAssessmentResults\Pages;

use App\Filament\Concerns\RequiresOpenGradeInput;
use App\Filament\Resources\DiniyyahAssessmentResults\DiniyyahAssessmentResultResource;
use App\Services\GradeInputAccess;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDiniyyahAssessmentResult extends EditRecord
{
    use RequiresOpenGradeInput;

    protected static string $resource = DiniyyahAssessmentResultResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->databaseTransaction()->before(fn (GradeInputAccess $access) => $access->ensureOpenForWrite()),
        ];
    }
}
