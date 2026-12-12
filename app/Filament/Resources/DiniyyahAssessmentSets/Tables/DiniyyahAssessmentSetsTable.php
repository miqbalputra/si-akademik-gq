<?php

namespace App\Filament\Resources\DiniyyahAssessmentSets\Tables;

use App\Services\DiniyyahAssessmentComponentBuilder;
use App\Services\DiniyyahAssessmentWorkflow;
use App\Services\DiniyyahGradeLock;
use App\Services\DiniyyahScoreCalculator;
use App\Services\GradeInputAccess;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class DiniyyahAssessmentSetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('classSubject.classroomTerm.name')->label('Kelas')->searchable(),
                TextColumn::make('classSubject.subject.name')->label('Mapel')->searchable(),
                TextColumn::make('title')->label('Judul')->searchable()->sortable(),
                TextColumn::make('assessment_method')->label('Metode Penilaian')->badge(),
                TextColumn::make('kkm')->label('KKM')->state(fn ($record) => app(\App\Services\DiniyyahKkmResolver::class)->resolve($record->classSubject, $record->kkm === null ? null : (float) $record->kkm)['kkm'])->placeholder('Menunggu ACC'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state): string => \App\Support\UiLabel::statusLabel($state))
                    ->color(fn ($state): string => \App\Support\UiLabel::statusColor($state)),
                IconColumn::make('appears_on_report')->label('Tampil di Rapor')->boolean(),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('generate_components')
                    ->label('Generate Komponen')
                    ->authorize(fn (GradeInputAccess $access): bool => self::canManageDiniyyah() && $access->isOpen())
                    ->databaseTransaction()
                    ->before(fn (GradeInputAccess $access) => $access->ensureOpenForWrite())
                    ->requiresConfirmation()
                    ->action(function ($record): void {
                        app(DiniyyahAssessmentComponentBuilder::class)->createDefaults($record);

                        Notification::make()
                            ->title('Komponen default dibuat')
                            ->success()
                            ->send();
                    }),
                Action::make('recalculate_scores')
                    ->label('Hitung Ulang')
                    ->authorize(fn (GradeInputAccess $access): bool => self::canManageDiniyyah() && $access->isOpen())
                    ->databaseTransaction()
                    ->before(fn (GradeInputAccess $access) => $access->ensureOpenForWrite())
                    ->requiresConfirmation()
                    ->visible(fn ($record): bool => ! app(DiniyyahGradeLock::class)->isLocked($record->classSubject->classroom_term_id))
                    ->action(function ($record): void {
                        $count = app(DiniyyahScoreCalculator::class)->calculateAssessmentSet($record);

                        Notification::make()
                            ->title('Nilai berhasil dihitung ulang')
                            ->body("{$count} santri diproses.")
                            ->success()
                            ->send();
                    }),
                Action::make('grant_score_revision')
                    ->label('Buka Akses Revisi Nilai')
                    ->authorize(fn (): bool => self::canManageDiniyyah())
                    ->visible(fn ($record): bool => self::canManageDiniyyah() && app(DiniyyahGradeLock::class)->lockedLedger($record->classSubject->classroom_term_id) !== null)
                    ->schema([Textarea::make('notes')->label('Catatan revisi (opsional)')->maxLength(1000)])
                    ->action(function ($record, array $data): void {
                        app(DiniyyahGradeLock::class)->openRevision($record, auth()->user(), $data['notes'] ?? null);
                        Notification::make()->title('Akses revisi nilai dibuka untuk guru pengampu')->success()->send();
                    }),
                Action::make('approve_scores')
                    ->label('Validasi')
                    ->authorize(fn (): bool => self::canManageDiniyyah())
                    ->requiresConfirmation()
                    ->visible(fn ($record): bool => self::canManageDiniyyah() && $record->status === 'submitted'
                        && ! app(DiniyyahGradeLock::class)->isLocked($record->classSubject->classroom_term_id))
                    ->action(function ($record): void {
                        app(DiniyyahAssessmentWorkflow::class)->approve($record, auth()->user());

                        Notification::make()
                            ->title('Nilai berhasil divalidasi')
                            ->success()
                            ->send();
                    }),
                Action::make('request_revision')
                    ->label('Perlu Revisi')
                    ->authorize(fn (): bool => self::canManageDiniyyah())
                    ->requiresConfirmation()
                    ->visible(fn ($record): bool => self::canManageDiniyyah() && in_array($record->status, ['submitted', 'validated'], true)
                        && ! app(DiniyyahGradeLock::class)->isLocked($record->classSubject->classroom_term_id))
                    ->schema([
                        Textarea::make('notes')->label('Alasan pembukaan revisi')->required()->maxLength(1000),
                    ])
                    ->action(function ($record, array $data): void {
                        app(DiniyyahAssessmentWorkflow::class)->requestRevision($record, auth()->user(), $data['notes']);

                        Notification::make()
                            ->title('Nilai dikembalikan untuk revisi')
                            ->warning()
                            ->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords('delete')
                        ->databaseTransaction()->before(fn (GradeInputAccess $access) => $access->ensureOpenForWrite()),
                    RestoreBulkAction::make()->authorizeIndividualRecords('restore')
                        ->databaseTransaction()->before(fn (GradeInputAccess $access) => $access->ensureOpenForWrite()),
                ]),
            ]);
    }

    private static function canManageDiniyyah(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'kabag_diniyyah']) ?? false;
    }
}
