<?php

namespace App\Filament\Resources\DiniyyahAssessmentSets\Pages;

use App\Filament\Concerns\RequiresOpenGradeInput;
use App\Filament\Resources\DiniyyahAssessmentSets\DiniyyahAssessmentSetResource;
use App\Services\GradeInputAccess;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditDiniyyahAssessmentSet extends EditRecord
{
    use RequiresOpenGradeInput;

    protected static string $resource = DiniyyahAssessmentSetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->databaseTransaction()->before(fn (GradeInputAccess $access) => $access->ensureOpenForWrite()),
            RestoreAction::make()->databaseTransaction()->before(fn (GradeInputAccess $access) => $access->ensureOpenForWrite()),
        ];
    }
}
