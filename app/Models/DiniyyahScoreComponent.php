<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['diniyyah_assessment_set_id', 'code', 'name', 'component_group', 'sort_order', 'is_required'])]
class DiniyyahScoreComponent extends Model
{
    use HasFactory;

    public const SECOND_DAILY_TEST_CODE = 'ulangan_harian_2';

    protected static function booted(): void
    {
        static::saving(function (self $component): void {
            if ($component->isSecondDailyTest()) {
                $component->is_required = false;
            }
        });
    }

    public function inputLabel(): string
    {
        return $this->code === 'nilai_tugas' && $this->name === 'Nilai Tugas' ? 'Nilai Tugas 1' : $this->name;
    }

    public function isDefaultInputColumn(): bool
    {
        return in_array($this->code, ['ulangan_harian_1', self::SECOND_DAILY_TEST_CODE, 'nilai_tugas', 'nilai_tugas_1'], true);
    }

    public function isSecondDailyTest(): bool
    {
        return $this->code === self::SECOND_DAILY_TEST_CODE && $this->component_group === 'daily';
    }

    public function isOptionalInputColumn(): bool
    {
        if ($this->is_required || $this->component_group !== 'daily'
            || ! preg_match('/^(ulangan_harian|nilai_tugas)_(\d+)$/D', $this->code, $matches)) {
            return false;
        }

        return (int) $matches[2] > ($matches[1] === 'ulangan_harian' ? 2 : 1);
    }

    protected function casts(): array
    {
        return ['is_required' => 'boolean'];
    }

    public function assessmentSet(): BelongsTo
    {
        return $this->belongsTo(DiniyyahAssessmentSet::class, 'diniyyah_assessment_set_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(DiniyyahScore::class);
    }
}
