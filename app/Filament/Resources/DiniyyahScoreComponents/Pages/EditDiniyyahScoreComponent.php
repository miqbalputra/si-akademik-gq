<?php

namespace App\Filament\Resources\DiniyyahScoreComponents\Pages;

use App\Filament\Concerns\RequiresOpenGradeInput;
use App\Filament\Resources\DiniyyahScoreComponents\DiniyyahScoreComponentResource;
use App\Services\GradeInputAccess;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDiniyyahScoreComponent extends EditRecord
{
    use RequiresOpenGradeInput;

    protected static string $resource = DiniyyahScoreComponentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->databaseTransaction()->before(fn (GradeInputAccess $access) => $access->ensureOpenForWrite()),
        ];
    }
}
