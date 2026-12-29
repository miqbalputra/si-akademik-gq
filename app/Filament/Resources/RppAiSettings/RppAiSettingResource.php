<?php

namespace App\Filament\Resources\RppAiSettings;

use App\Filament\Resources\RppAiSettings\Pages\CreateRppAiSetting;
use App\Filament\Resources\RppAiSettings\Pages\EditRppAiSetting;
use App\Filament\Resources\RppAiSettings\Pages\ListRppAiSettings;
use App\Models\RppAiSetting;
use App\Services\RppAiService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Validation\ValidationException;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RppAiSettingResource extends Resource
{
    protected static ?string $model = RppAiSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|\UnitEnum|null $navigationGroup = 'Kurikulum & RPP';

    protected static ?string $navigationLabel = 'Konfigurasi AI RPP';

    protected static ?string $modelLabel = 'Konfigurasi AI RPP';

    protected static ?string $pluralModelLabel = 'Konfigurasi AI RPP';

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny() && ! RppAiSetting::query()->exists();
    }

    public static function canView($record): bool
    {
        return static::canViewAny();
    }

    private static function keyFor(string $endpoint, ?string $key, ?RppAiSetting $record): string
    {
        if (filled($key)) {
            return trim($key);
        }
        return $record && $endpoint === rtrim((string) $record->endpoint, '/') ? (string) $record->api_key : '';
    }

    public static function verifiedData(array $data, ?RppAiSetting $record = null): array
    {
        abort_unless(static::canViewAny(), 403);
        $url = rtrim(trim($data['endpoint']), '/');
        $key = static::keyFor($url, $data['api_key'] ?? null, $record);
        $unchanged = $record && $url === rtrim($record->endpoint, '/') && blank($data['api_key'] ?? null)
            && $data['model'] === $record->model && (! $data['enabled'] || $record->enabled);
        if (! $unchanged && ! isset(app(RppAiService::class)->discover($url, $key)[$data['model']])) {
            throw ValidationException::withMessages(['data.model' => 'Pilih model yang tersedia di endpoint ini.']);
        }
        $data['endpoint'] = $url;
        $data['updated_by'] = auth()->id();
        if (filled($data['api_key'] ?? null)) {
            $data['api_key'] = $key;
        } else {
            unset($data['api_key']);
        }
        return $data;
    }

    public static function canEdit($record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('endpoint')->label('URL endpoint')->url()->required()->maxLength(255)
                ->placeholder('https://ollama.com/v1')->helperText('Gunakan URL dasar API yang kompatibel dengan OpenAI.'),
            TextInput::make('api_key')->label('API key')->password()->autocomplete('new-password')
                ->required(fn (?RppAiSetting $record) => ! $record)->dehydrated(fn ($state) => filled($state))
                ->helperText('Jika URL berubah, masukkan kunci baru. Kosongkan untuk mempertahankan kunci pada URL yang sama.')
                ->suffixAction(Action::make('detectModels')->label('Deteksi model')->button()
                    ->action(function (Get $get, Set $set, ?RppAiSetting $record) {
                        abort_unless(static::canViewAny(), 403);
                        $url = rtrim(trim((string) $get('endpoint')), '/');
                        $key = static::keyFor($url, $get('api_key'), $record);
                        $set('detected_models', []);
                        $set('model', null);
                        $set('detected_models', app(RppAiService::class)->discover($url, $key));
                    })),
            Select::make('model')->label('Model terdeteksi')->required()->searchable()
                ->placeholder('Klik Deteksi model, lalu pilih model')
                ->helperText('Pilih model yang dapat membaca gambar materi. Daftar dari penyedia bisa mencakup model teks.')
                ->options(fn (Get $get, ?RppAiSetting $record) => $get('detected_models') ?? ($record ? [$record->model => $record->model] : [])),
            Toggle::make('enabled')->label('Aktifkan asisten AI untuk guru')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([IconColumn::make('enabled')->label('Aktif')->boolean(), TextColumn::make('endpoint')->label('Endpoint'), TextColumn::make('model')->label('Model'), TextColumn::make('updated_at')->label('Diperbarui')->since()])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRppAiSettings::route('/'), 'create' => CreateRppAiSetting::route('/create'), 'edit' => EditRppAiSetting::route('/{record}/edit')];
    }
}
