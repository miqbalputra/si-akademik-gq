<?php

namespace App\Filament\Resources\PkbmGradeLinks\Pages;

use App\Filament\Resources\PkbmGradeLinks\PkbmGradeLinkResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPkbmGradeLinks extends ListRecords
{
    protected static string $resource = PkbmGradeLinkResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Buat tautan kelas')];
    }
}
