<?php

namespace App\Filament\Resources\PkbmGradeLinks\Pages;

use App\Filament\Resources\PkbmGradeLinks\PkbmGradeLinkResource;
use Filament\Resources\Pages\EditRecord;

class EditPkbmGradeLink extends EditRecord
{
    protected static string $resource = PkbmGradeLinkResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
