<?php

namespace App\Filament\Resources\AcademicTerms\Schemas;

use App\Models\AcademicTerm;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class AcademicTermForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Hidden::make('kkm_workflow_enabled')->default(true),
                Select::make('academic_year_id')->label('Tahun Ajaran')
                    ->relationship('academicYear', 'name')
                    ->required(),
                TextInput::make('name')->label('Nama')
                    ->required(),
                TextInput::make('semester')->label('Semester')
                    ->required(),
                DatePicker::make('starts_at')->label('Dimulai Pada')
                    ->helperText('Promes wajib untuk Mustawa 1–6 jika periode dimulai sejak 1 Januari 2027. Isi tanggal mulai agar Promes aktif.'),
                DatePicker::make('ends_at')->label('Selesai Pada'),
                DatePicker::make('report_issue_date')->label('Tanggal Rapor')->helperText('Berlaku untuk semua kelas pada periode ini, termasuk saat mencetak ulang rapor yang sudah dikunci atau diterbitkan.'),
                Select::make('tahfidz_report_mode')->label('Cara mengisi nilai Tahfidz')
                    ->options(AcademicTerm::TAHFIDZ_REPORT_MODES)
                    ->default(AcademicTerm::TAHFIDZ_HALAQAH)
                    ->required()
                    ->helperText('Pilih cara guru mendapat daftar santri untuk semester ini. Nilai Tahfidz yang sudah disimpan tetap tersedia.'),
                Toggle::make('is_active')->label('Status Aktif')
                    ->helperText('Untuk beralih dari Ganjil ke Genap, gunakan Pergantian Semester di daftar Periode.')
                    ->rules([fn (?AcademicTerm $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record) {
                        if ($value && AcademicTerm::where('is_active', true)->when($record, fn ($query) => $query->whereKeyNot($record->id))->exists()) {
                            $fail('Masih ada periode aktif. Gunakan Pergantian Semester untuk beralih ke Genap.');
                        }
                    }])
                    ->required(),
            ]);
    }
}
