<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'level_name', 'gender_group', 'sort_order', 'is_active'])]
class Classroom extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function mustawaLevel(): ?int
    {
        $level = strtolower(str_replace(' ', '', trim($this->level_name ?? '')));
        if (preg_match('/^(?:mustawa|kelas|m)?([1-6])$/', $level, $matches)) {
            return (int) $matches[1];
        }

        return $level === '' && preg_match('/^(?:mustawa|kelas|m)\s*([1-6])(?:\s|$)/i', trim($this->name), $matches)
            ? (int) $matches[1] : null;
    }

    public function classroomTerms(): HasMany
    {
        return $this->hasMany(ClassroomTerm::class);
    }
}
