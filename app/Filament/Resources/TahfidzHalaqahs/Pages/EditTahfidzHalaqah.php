<?php

namespace App\Filament\Resources\TahfidzHalaqahs\Pages;

use App\Filament\Resources\TahfidzHalaqahs\TahfidzHalaqahResource;
use App\Models\Teacher;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditTahfidzHalaqah extends EditRecord
{
    protected static string $resource = TahfidzHalaqahResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            $current = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $teacherId = $data['teacher_id'] ?? null;
            if ((int) $current->teacher_id !== (int) $teacherId && $current->activeMembers()->exists()) {
                $teacher = Teacher::find($teacherId);
                if (! $teacher || $teacher->status !== 'active' || ! in_array($teacher->gender, ['male', 'female'], true)
                    || $current->activeMembers()->whereHas('student', fn ($student) => $student
                        ->where('gender', '!=', $teacher->gender)->orWhereNull('gender'))->exists()) {
                    throw ValidationException::withMessages(['data.teacher_id' => 'Guru pengampu harus aktif dan memiliki jenis kelamin yang sama dengan semua anggota aktif.']);
                }
            }

            return parent::handleRecordUpdate($current, $data);
        }, 3);
    }
}
