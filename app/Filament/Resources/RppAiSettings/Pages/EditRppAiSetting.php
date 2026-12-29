<?php

namespace App\Filament\Resources\RppAiSettings\Pages;

use App\Filament\Resources\RppAiSettings\RppAiSettingResource;
use Filament\Resources\Pages\EditRecord;

class EditRppAiSetting extends EditRecord
{
    protected static string $resource = RppAiSettingResource::class;
    protected function getSaveFormAction(): \Filament\Actions\Action
    {
        return parent::getSaveFormAction()->label('OK');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['api_key']);
        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return RppAiSettingResource::verifiedData($data, $this->getRecord());
    }
}
