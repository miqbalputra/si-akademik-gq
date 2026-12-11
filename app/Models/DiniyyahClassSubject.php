<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'classroom_term_id',
    'subject_id',
    'assessment_method',
    'kkm',
    'daily_weight',
    'exam_weight',
    'appears_on_ledger',
    'appears_on_report',
    'sort_order',
    'is_active',
    'created_by',
    'updated_by',
])]
class DiniyyahClassSubject extends Model
{
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::saving(fn (self $subject) => app(\App\Services\DiniyyahKkmResolver::class)->apply($subject));
    }

    protected function casts(): array
    {
        return [
            'kkm' => 'decimal:2',
            'appears_on_ledger' => 'boolean',
            'appears_on_report' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function classroomTerm(): BelongsTo
    {
        return $this->belongsTo(ClassroomTerm::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(DiniyyahSubject::class, 'subject_id');
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(DiniyyahTeacherAssignment::class);
    }

    public function assessmentSets(): HasMany
    {
        return $this->hasMany(DiniyyahAssessmentSet::class);
    }

    public function scopeAssessed(Builder $query): Builder
    {
        $upperClassIds = Classroom::withTrashed()->get(['id', 'name', 'level_name'])
            ->filter(fn (Classroom $classroom) => $classroom->mustawaLevel() > 1)->modelKeys();

        if ($upperClassIds === []) {
            return $query;
        }

        return $query->whereNot(fn ($excluded) => $excluded
            ->whereHas('subject', fn ($subject) => $subject->withTrashed()->where(fn ($tafsir) => $tafsir
                ->whereRaw('LOWER(TRIM(code)) = ?', ['tafsir'])
                ->orWhereRaw('LOWER(TRIM(name)) = ?', ['tafsir'])
                ->orWhereRaw('LOWER(TRIM(name)) LIKE ?', ['tafsir %'])
                ->orWhereRaw('LOWER(TRIM(name)) LIKE ?', ['% tafsir'])
                ->orWhereRaw('LOWER(TRIM(name)) LIKE ?', ['% tafsir %'])))
            ->whereHas('classroomTerm', fn ($classroom) => $classroom->whereIn('classroom_id', $upperClassIds)));
    }

    public function rpps(): HasMany
    {
        return $this->hasMany(Rpp::class, 'diniyyah_class_subject_id');
    }

    public function rppPromes(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(RppPromes::class, 'diniyyah_class_subject_id');
    }

    /**
     * Opsi pencarian untuk Select Filament "Mapel Kelas": cocokkan nama kelas
     * (classroomTerm) atau nama mapel (subject), atau id eksak. Kembali array
     * [id => "Kelas - Mapel"].
     */
    public static function searchOptions(string $search): array
    {
        if (! filled($search)) {
            return [];
        }

        return static::query()
            ->where(function (\Illuminate\Database\Eloquent\Builder $q) use ($search): void {
                $q->whereHas('classroomTerm', fn ($qq) => $qq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('subject', fn ($qq) => $qq->where('name', 'like', "%{$search}%"))
                    ->orWhere('id', $search);
            })
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (self $r) => [$r->id => "{$r->classroomTerm?->name} - {$r->subject?->name}"])
            ->all();
    }
}
