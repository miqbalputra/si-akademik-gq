<?php

namespace App\Models;

use App\Services\DiniyyahKkmResolver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'diniyyah_class_subject_id',
    'title',
    'tested_material',
    'assessment_method',
    'kkm',
    'daily_weight',
    'exam_weight',
    'appears_on_ledger',
    'appears_on_report',
    'sort_order',
    'status',
    'created_by',
    'updated_by',
])]
class DiniyyahAssessmentSet extends Model
{
    use HasFactory, SoftDeletes;

    public const EMPTY_EXAM_NAMES = ['', '-', '–', '—'];

    protected static function booted(): void
    {
        static::saving(fn (self $set) => app(DiniyyahKkmResolver::class)->apply($set));
    }

    protected function casts(): array
    {
        return [
            'kkm' => 'decimal:2',
            'appears_on_ledger' => 'boolean',
            'appears_on_report' => 'boolean',
            'sent_to_homeroom_at' => 'datetime',
        ];
    }

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(DiniyyahClassSubject::class, 'diniyyah_class_subject_id');
    }

    public function missingExamName(): bool
    {
        return $this->classSubject?->subject?->isPraktikIbadah()
            && in_array(trim($this->tested_material ?? ''), self::EMPTY_EXAM_NAMES, true);
    }

    public function components(): HasMany
    {
        return $this->hasMany(DiniyyahScoreComponent::class);
    }

    public function usesDirectPracticeScore(): bool
    {
        return $this->assessment_method === 'direct_final' && $this->classSubject?->subject?->isPraktikIbadah();
    }

    public function usesTafsirUas(): bool
    {
        $subject = $this->classSubject?->subject;

        return DiniyyahSubject::isTafsir($subject?->code, $subject?->name)
            && $this->classSubject?->classroomTerm?->classroom?->mustawaLevel() === 1;
    }

    public function tafsirScoreGroup(): string
    {
        if ($this->assessment_method !== 'direct_final') {
            return 'exam';
        }
        $hasExam = $this->relationLoaded('components')
            ? $this->components->contains('component_group', 'exam')
            : $this->components()->where('component_group', 'exam')->exists();

        return $hasExam ? 'exam' : 'final';
    }

    public function savedTafsirUas(?DiniyyahAssessmentResult $result): ?float
    {
        $score = $result?->exam_raw_score;
        if ($score === null && $result?->is_complete && $this->assessment_method === 'direct_final') {
            $score = $result->final_score;
        }

        return $score === null ? null : (float) $score;
    }

    public function gradingComponents(): HasMany
    {
        $components = $this->components();
        if ($this->usesTafsirUas()) {
            $components->where('component_group', $this->tafsirScoreGroup());
        } elseif ($this->usesDirectPracticeScore()) {
            $components->where('component_group', 'final');
        }

        return $components;
    }

    public function scores(): HasMany
    {
        return $this->hasMany(DiniyyahScore::class);
    }

    public function gradingScores(): HasMany
    {
        $scores = $this->scores();
        if ($this->usesTafsirUas()) {
            $scores->whereHas('component', fn ($component) => $component->where('component_group', $this->tafsirScoreGroup()));
        } elseif ($this->usesDirectPracticeScore()) {
            $scores->whereHas('component', fn ($component) => $component->where('component_group', 'final'));
        }

        return $scores;
    }

    public function results(): HasMany
    {
        return $this->hasMany(DiniyyahAssessmentResult::class);
    }

    public function validations(): HasMany
    {
        return $this->hasMany(DiniyyahScoreValidation::class);
    }
}
