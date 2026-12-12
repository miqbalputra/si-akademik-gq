<?php

namespace App\Filament\Concerns;

use App\Services\GradeInputAccess;

trait RequiresOpenGradeInput
{
    public function hasDatabaseTransactions(): bool
    {
        return true;
    }

    protected function beforeCreate(): void
    {
        app(GradeInputAccess::class)->ensureOpenForWrite();
    }

    protected function beforeSave(): void
    {
        app(GradeInputAccess::class)->ensureOpenForWrite();
    }
}
