<?php

namespace App\Filament\Pages;

use App\Models\DiniyyahPromes;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Promes extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Diniyyah';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Program Semester';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'promes-menu';

    protected string $view = 'filament.pages.promes';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'kabag_diniyyah']) ?? false;
    }

    public static function getNavigationUrl(): string
    {
        return route('admin.promes.index');
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) DiniyyahPromes::where('status', 'submitted')->count();
    }
}
