<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['academic_term_id', 'student_id', 'teacher_id', 'released_at'])]
class TahfidzReportClaim extends Model
{
    protected function casts(): array
    {
        return ['released_at' => 'datetime'];
    }

    public function scopeActiveInTerm(Builder $query, int $termId): Builder
    {
        return $query->where('academic_term_id', $termId)->whereNull('released_at');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }
}
