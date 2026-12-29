<?php

namespace App\Filament\Resources\RppAiSettings\Pages;

use App\Filament\Resources\RppAiSettings\RppAiSettingResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRppAiSetting extends CreateRecord
{
    protected static string $resource = RppAiSettingResource::class;
    protected static bool $canCreateAnother = false;

    protected function getCreateFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateFormAction()->label('OK');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return RppAiSettingResource::verifiedData($data);
    }
}
