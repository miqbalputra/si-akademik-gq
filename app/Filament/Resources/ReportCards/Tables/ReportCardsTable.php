<?php

namespace App\Filament\Resources\ReportCards\Tables;

use App\Models\AcademicTerm;
use App\Services\ReportCardAutomation;
use App\Services\ReportCardBulkWorkflow;
use App\Services\ReportCardWorkflow;
use App\Support\UiLabel;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ReportCardsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.name')->label('Santri')->searchable()->sortable(),
                TextColumn::make('classroomTerm.name')->label('Kelas')->searchable(),
                TextColumn::make('academicTerm.name')->label('Periode')->searchable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state): string => UiLabel::statusLabel($state))
                    ->color(fn ($state): string => UiLabel::statusColor($state)),
                TextColumn::make('total_score')->label('Total Nilai')->numeric(),
                TextColumn::make('average_score')->label('Nilai Rata-rata')->numeric(),
                TextColumn::make('rank_in_class')->label('Peringkat Kelas')->numeric(),
            ])
            ->filters([
                SelectFilter::make('academic_term_id')->label('Periode')
                    ->options(fn () => AcademicTerm::with('academicYear')->get()->pluck('kkm_label', 'id')),
            ])
            ->checkIfRecordIsSelectableUsing(fn ($record) => ! $record->academicTerm?->archived_at)
            ->recordActions([
                Action::make('printArchive')->label('Cetak ulang')
                    ->visible(fn ($record) => (bool) $record->academicTerm?->archived_at)
                    ->url(fn ($record) => route('admin.archive.print', $record))->openUrlInNewTab(),
                Action::make('correctArchive')->label('Revisi arsip')
                    ->visible(fn ($record) => auth()->user()->hasRole('admin') && $record->academicTerm?->archived_at && $record->status === 'locked' && ! $record->published_at)
                    ->url(fn ($record) => route('admin.archive.edit', $record))->openUrlInNewTab(),
                Action::make('preview')
                    ->label('Preview')
                    ->url(fn ($record): string => route('report-cards.show', $record))
                    ->openUrlInNewTab(),
                Action::make('lock')
                    ->label('Lock')
                    ->authorize(fn (): bool => self::canManageReportCards())
                    ->requiresConfirmation()
                    ->visible(fn ($record): bool => ! $record->academicTerm?->archived_at && self::canManageReportCards() && $record->status === 'draft')
                    ->action(function ($record): void {
                        try {
                            app(ReportCardWorkflow::class)->lock($record, auth()->user());

                            Notification::make()->title('Rapor berhasil dikunci')->success()->send();
                        } catch (DomainException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();
                        }
                    }),
                Action::make('publish')
                    ->label('Publish')
                    ->authorize(fn (): bool => self::canManageReportCards())
                    ->requiresConfirmation()
                    ->visible(fn ($record): bool => ! $record->academicTerm?->archived_at && self::canManageReportCards() && $record->status === 'locked')
                    ->action(function ($record): void {
                        try {
                            app(ReportCardWorkflow::class)->publish($record, auth()->user());
                            Notification::make()->title('Rapor berhasil dipublish')->success()->send();
                        } catch (DomainException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();
                        }
                    }),
                Action::make('revise')
                    ->label('Buka revisi')
                    ->color('warning')
                    ->authorize(fn (): bool => self::canManageReportCards())
                    ->visible(fn ($record): bool => ! $record->academicTerm?->archived_at && self::canManageReportCards() && app(ReportCardWorkflow::class)->canOpenRevision($record))
                    ->requiresConfirmation()
                    ->form([
                        Textarea::make('reason')->label('Alasan revisi')->required()->minLength(10)->maxLength(1000),
                    ])
                    ->action(function ($record, array $data): void {
                        try {
                            app(ReportCardWorkflow::class)->openRevision($record, auth()->user(), $data['reason']);
                            Notification::make()->title('Revisi dibuka dan tercatat')->success()->send();
                        } catch (DomainException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();
                        }
                    }),
                Action::make('revisionHistory')
                    ->label('Riwayat revisi')
                    ->icon('heroicon-o-clock')
                    ->visible(fn ($record): bool => $record->revisionLogs()->exists())
                    ->modalHeading('Riwayat revisi rapor')
                    ->modalContent(fn ($record) => view('filament.resources.report-cards.revision-history', [
                        'logs' => $record->revisionLogs()->with('performer')->get(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
                Action::make('refreshRevision')
                    ->label('Perbarui Nilai Revisi dari Leger')
                    ->authorize(fn (): bool => self::canManageReportCards())
                    ->visible(fn ($record): bool => ! $record->academicTerm?->archived_at && self::canManageReportCards() && $record->status === 'draft' && $record->revisionLogs()->latest('id')->first()?->action === 'opened')
                    ->requiresConfirmation()
                    ->action(function ($record): void {
                        try {
                            app(ReportCardAutomation::class)->refreshRevision($record, auth()->user());
                            Notification::make()->title('Nilai revisi diperbarui dari leger; riwayat tersimpan')->success()->send();
                        } catch (DomainException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();
                        }
                    }),
                EditAction::make()->visible(fn ($record): bool => ! $record->academicTerm?->archived_at && $record->status === 'draft'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('lockSelected')
                        ->label('Lock Terpilih')
                        ->authorize(fn (): bool => self::canManageReportCards())
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            try {
                                $result = app(ReportCardBulkWorkflow::class)->lockMany($records, auth()->user());
                            } catch (DomainException $exception) {
                                Notification::make()->title('Rapor belum dapat dikunci')->body($exception->getMessage())->warning()->send();

                                return;
                            }

                            Notification::make()
                                ->title("{$result['locked']} rapor dikunci, {$result['skipped']} dilewati")
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('publishSelected')
                        ->label('Publish Terpilih')
                        ->authorize(fn (): bool => self::canManageReportCards())
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            try {
                                $result = app(ReportCardBulkWorkflow::class)->publishMany($records, auth()->user());
                            } catch (DomainException $exception) {
                                Notification::make()->title('Rapor belum dapat diterbitkan')->body($exception->getMessage())->warning()->send();

                                return;
                            }

                            Notification::make()
                                ->title("{$result['published']} rapor dipublish, {$result['skipped']} dilewati")
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make()->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }

    private static function canManageReportCards(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'kabag_diniyyah']) ?? false;
    }
}
