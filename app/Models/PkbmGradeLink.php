<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['classroom_term_id', 'class_subject_ids', 'pin_hash', 'enabled'])]
class PkbmGradeLink extends Model
{
    protected $hidden = ['pin_hash', 'access_version'];

    protected static function booted(): void
    {
        static::creating(function (self $link): void {
            $link->token = Str::random(32);
            $link->access_version = Str::random(32);
        });

        static::updating(function (self $link): void {
            if ($link->isDirty(['classroom_term_id', 'class_subject_ids', 'pin_hash', 'enabled'])) {
                $link->access_version = Str::random(32);
            }
        });
    }

    protected function casts(): array
    {
        return ['class_subject_ids' => 'array', 'enabled' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function classroomTerm(): BelongsTo
    {
        return $this->belongsTo(ClassroomTerm::class);
    }

    public function publicUrl(): string
    {
        return route('pkbm.entry', $this);
    }

    public static function availableSubjects(int|string|null $classroomTermId): Builder
    {
        return DiniyyahClassSubject::query()
            ->where('classroom_term_id', $classroomTermId)
            ->where('is_active', true)
            ->whereHas('subject', fn (Builder $subject) => $subject->where('is_active', true));
    }

    public function allowedSubjects(): Builder
    {
        return static::availableSubjects($this->classroom_term_id)->whereKey($this->class_subject_ids);
    }
}
