<?php

namespace App\Filament\Resources\TahfidzHalaqahs\RelationManagers;

use App\Filament\Pages\HalaqahPlacementBoard;
use App\Models\TahfidzHalaqahMember;
use App\Services\PlacementService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $title = 'Santri Halaqah';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('sort_order')->label('Urutan')->numeric()->minValue(0),
            TextInput::make('joined_at')->label('Tanggal Bergabung')->type('date'),
            TextInput::make('left_at')->label('Tanggal Keluar')->type('date')
                ->visible(fn (TahfidzHalaqahMember $record): bool => $record->status !== 'active'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('sort_order')
                    ->label('Urutan')
                    ->width('80px'),
                TextColumn::make('student.name')
                    ->label('Nama Santri')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('student.nis')
                    ->label('NIS'),
                TextColumn::make('student.gender')
                    ->label('L/P')
                    ->formatStateUsing(fn ($state) => $state === 'male' ? 'L' : 'P')
                    ->width('50px'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'active' => 'success',
                        'moved' => 'warning',
                        'inactive' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('joined_at')
                    ->date('d M Y')
                    ->label('Bergabung')
                    ->toggleable(),
                TextColumn::make('left_at')
                    ->date('d M Y')
                    ->label('Keluar Pada')
                    ->toggleable(),
            ])
            ->headerActions([
                Action::make('penempatan')
                    ->label('Tambah atau pindahkan santri')
                    ->visible(fn (): bool => HalaqahPlacementBoard::canAccess())
                    ->url(fn (): string => HalaqahPlacementBoard::getUrl()),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('keluarkan')
                    ->label('Keluarkan')
                    ->icon('heroicon-o-arrow-right-start-on-rectangle')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (TahfidzHalaqahMember $record): bool => $record->status === 'active' && HalaqahPlacementBoard::canAccess())
                    ->action(function (TahfidzHalaqahMember $record): void {
                        abort_unless(HalaqahPlacementBoard::canAccess(), 403);
                        app(PlacementService::class)->assignHalaqah(
                            $this->getOwnerRecord()->academic_term_id, $record->student_id, null, fromHalaqahId: $record->tahfidz_halaqah_id
                        );
                    }),
            ]);
    }
}
