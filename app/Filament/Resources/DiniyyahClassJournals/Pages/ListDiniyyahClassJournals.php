<?php

namespace App\Filament\Resources\DiniyyahClassJournals\Pages;

use App\Filament\Resources\DiniyyahClassJournals\DiniyyahClassJournalResource;
use App\Support\JournalSettings;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListDiniyyahClassJournals extends ListRecords
{
    protected static string $resource = DiniyyahClassJournalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('journalRpp')
                ->label('Pengaturan RPP')
                ->color('gray')
                ->visible(fn () => auth()->user()?->hasRole('admin') ?? false)
                ->schema([
                    Toggle::make('required')
                        ->label('Wajibkan RPP di jurnal')
                        ->default(fn () => JournalSettings::requiresRpp())
                        ->helperText('Saat aktif, guru dan pengganti wajib memilih RPP sesuai pekan Promes saat membuat atau mengedit jurnal. Saat nonaktif, pilihan RPP disembunyikan.'),
                ])
                ->modalSubmitActionLabel('Simpan')
                ->action(function (array $data): void {
                    abort_unless(auth()->user()?->hasRole('admin'), 403);
                    JournalSettings::setRppRequired($data['required']);
                    Notification::make()->success()->title($data['required']
                        ? 'RPP sekarang wajib dipilih di jurnal.'
                        : 'Pilihan RPP disembunyikan dari jurnal.')->send();
                }),
            CreateAction::make(),
        ];
    }
}
