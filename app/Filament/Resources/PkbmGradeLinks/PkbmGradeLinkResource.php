<?php

namespace App\Filament\Resources\PkbmGradeLinks;

use App\Filament\Concerns\HasRoleBasedResourceAccess;
use App\Filament\Resources\PkbmGradeLinks\Pages\CreatePkbmGradeLink;
use App\Filament\Resources\PkbmGradeLinks\Pages\EditPkbmGradeLink;
use App\Filament\Resources\PkbmGradeLinks\Pages\ListPkbmGradeLinks;
use App\Models\ClassroomTerm;
use App\Models\DiniyyahClassSubject;
use App\Models\PkbmGradeLink;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;

class PkbmGradeLinkResource extends Resource
{
    use HasRoleBasedResourceAccess;

    protected const NAVIGATION_GROUP = 'Khusus Admin';

    protected static ?string $model = PkbmGradeLink::class;

    protected static ?string $slug = 'akses-nilai-pkbm';

    protected static ?string $modelLabel = 'Akses Nilai PKBM';

    protected static ?string $pluralModelLabel = 'Akses Nilai PKBM';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('classroom_term_id')
                ->label('Kelas dan semester')
                ->options(fn (): array => ClassroomTerm::query()
                    ->with('academicTerm.academicYear')
                    ->orderByDesc('academic_term_id')
                    ->orderBy('name')
                    ->get()
                    ->mapWithKeys(fn (ClassroomTerm $classroom) => [$classroom->id => $classroom->name.' · '.$classroom->academicTerm->kkm_label])
                    ->all())
                ->searchable()
                ->exists('classroom_terms', 'id')
                ->unique(ignoreRecord: true)
                ->validationMessages(['unique' => 'Kelas pada semester ini sudah memiliki tautan. Edit tautan yang ada.'])
                ->required()
                ->disabledOn('edit')
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('class_subject_ids', [])),
            Select::make('class_subject_ids')
                ->label('Mapel yang boleh dilihat tutor')
                ->multiple()
                ->searchable()
                ->options(fn (Get $get, ?PkbmGradeLink $record): array => self::subjectOptions($record?->classroom_term_id ?? $get('classroom_term_id')))
                ->rules(['array'])
                ->in(fn (Get $get, ?PkbmGradeLink $record): array => array_keys(self::subjectOptions($record?->classroom_term_id ?? $get('classroom_term_id'))))
                ->dehydrateStateUsing(fn (array $state): array => array_values(array_map('intval', $state)))
                ->required(),
            TextInput::make('pin_hash')
                ->label('PIN tutor')
                ->password()
                ->revealable()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->regex('/\A[0-9]{8}\z/')
                ->validationMessages(['regex' => 'PIN harus terdiri dari 8 angka.'])
                ->inputMode('numeric')
                ->autocomplete('new-password')
                ->formatStateUsing(fn () => null)
                ->saved(fn (?string $state): bool => filled($state))
                ->dehydrateStateUsing(fn (string $state): string => Hash::make($state))
                ->helperText(fn (string $operation): string => $operation === 'create'
                    ? 'Salin 8 angka PIN sebelum menyimpan untuk dibagikan ke tutor.'
                    : 'Kosongkan untuk memakai PIN yang sama. PIN baru perlu dibagikan ulang.')
                ->suffixAction(Action::make('generatePin')
                    ->label('Buat PIN acak')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->action(fn (Set $set) => $set('pin_hash', (string) random_int(10000000, 99999999)))),
            Toggle::make('enabled')->label('Aktifkan tautan')->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('classroomTerm.academicTerm.academicYear'))
            ->columns([
                TextColumn::make('classroomTerm.name')->label('Kelas')->searchable(),
                TextColumn::make('classroomTerm.academicTerm.kkm_label')->label('Semester'),
                IconColumn::make('enabled')->label('Aktif')->boolean(),
                TextColumn::make('public_url')->label('Tautan tutor')
                    ->state(fn (): string => 'Salin tautan')
                    ->copyable()
                    ->copyableState(fn (PkbmGradeLink $record): string => $record->publicUrl())
                    ->copyMessage('Tautan tutor disalin'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPkbmGradeLinks::route('/'),
            'create' => CreatePkbmGradeLink::route('/create'),
            'edit' => EditPkbmGradeLink::route('/{record}/edit'),
        ];
    }

    private static function subjectOptions(int|string|null $classroomTermId): array
    {
        return PkbmGradeLink::availableSubjects($classroomTermId)
            ->with('subject')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (DiniyyahClassSubject $subject) => [$subject->id => $subject->subject->name])
            ->all();
    }
}
