<?php

namespace App\Filament\Resources\AcademicTerms\Tables;

use App\Filament\Resources\ReportCards\ReportCardResource;
use App\Models\AcademicTerm;
use App\Models\ReportCard;
use App\Services\ReportCardTemplateData;
use App\Services\SemesterRollover;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class AcademicTermsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('academicYear.name')->label('Tahun Ajaran')
                    ->searchable(),
                TextColumn::make('name')->label('Nama')
                    ->searchable(),
                TextColumn::make('semester')->label('Semester')
                    ->searchable(),
                TextColumn::make('tahfidz_report_mode')->label('Pengisian Tahfidz')
                    ->formatStateUsing(fn (string $state): string => AcademicTerm::TAHFIDZ_REPORT_MODES[$state]),
                TextColumn::make('starts_at')->label('Dimulai Pada')
                    ->date()
                    ->sortable(),
                TextColumn::make('ends_at')->label('Selesai Pada')
                    ->date()
                    ->sortable(),
                TextColumn::make('archived_at')->label('Diarsipkan')->dateTime()->placeholder('—'),
                IconColumn::make('is_active')->label('Status Aktif')
                    ->boolean(),
                TextColumn::make('created_at')->label('Dibuat Pada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label('Diperbarui Pada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('rollover')
                    ->label('Pergantian Semester')
                    ->visible(fn (AcademicTerm $record) => auth()->user()->hasRole('admin') && $record->is_active && ReportCardTemplateData::semester($record->semester) === 'ganjil')
                    ->modalHeading(fn (AcademicTerm $record) => $record->kkm_label.' → Semester Genap')
                    ->modalDescription(fn (AcademicTerm $record) => 'Genap langsung aktif pada saat disimpan. Pastikan rapor sudah lengkap. Jumlah rapor Ganjil saat ini '.ReportCard::where('academic_term_id', $record->id)->count().'. '.$record->classroomTerms()->count().' kelas dan '.$record->classEnrollments()->count().' penempatan tercatat di Ganjil. Hanya data aktif yang disalin. Nilai, absensi, jurnal, Promes dan rapor Genap mulai kosong.')
                    ->schema([
                        DatePicker::make('starts_at')->label('Awal Genap')->required()
                            ->default(fn (AcademicTerm $record) => $record->ends_at?->copy()->addDay()),
                        DatePicker::make('ends_at')->label('Akhir Genap')->required()->after('starts_at'),
                        CheckboxList::make('copy')->label('Salin ke Genap')->options(SemesterRollover::OPTIONS)
                            ->default(array_diff(array_keys(SemesterRollover::OPTIONS), ['calendar']))
                            ->helperText('Penugasan mengikuti hari terakhir Ganjil. Jadwal mengajar perlu disiapkan kembali. Jika menyalin kalender, periksa ulang tanggal libur dan kegiatan.'),
                        Checkbox::make('confirm')->label('Saya sudah memeriksa rapor dan siap mengunci Ganjil secara permanen. Rapor tetap bisa dicetak.')->accepted()->required(),
                    ])
                    ->modalSubmitActionLabel('Arsipkan Ganjil dan aktifkan Genap')
                    ->action(function (AcademicTerm $record, array $data, Action $action) {
                        abort_unless($data['confirm'] ?? false, 403);
                        try {
                            app(SemesterRollover::class)->run(auth()->user(), $record->id, $data);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Pergantian dibatalkan')->body($e->getMessage())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('Genap aktif. Ganjil sudah diarsipkan.')
                            ->body('Tugaskan penyusun KKM semester Genap melalui Diniyyah → Penetapan KKM.')->send();
                    }),
                Action::make('reports')->label('Rapor arsip')
                    ->visible(fn (AcademicTerm $record) => (bool) $record->archived_at)
                    ->url(fn (AcademicTerm $record) => ReportCardResource::getUrl('index', ['filters' => ['academic_term_id' => ['value' => $record->id]]])),
                EditAction::make(),
            ]);
    }
}
