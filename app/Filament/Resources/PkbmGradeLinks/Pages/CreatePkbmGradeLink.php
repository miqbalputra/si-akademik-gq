<?php

namespace App\Filament\Resources\PkbmGradeLinks\Pages;

use App\Filament\Resources\PkbmGradeLinks\PkbmGradeLinkResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreatePkbmGradeLink extends CreateRecord
{
    protected static string $resource = PkbmGradeLinkResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return DB::transaction(fn (): Model => parent::handleRecordCreation($data));
        } catch (UniqueConstraintViolationException $exception) {
            if (! static::getModel()::where('classroom_term_id', $data['classroom_term_id'])->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['data.classroom_term_id' => 'Kelas pada semester ini sudah memiliki tautan. Edit tautan yang ada.']);
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
