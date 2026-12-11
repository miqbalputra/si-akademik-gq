<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['code', 'name', 'arabic_name', 'default_assessment_method', 'sort_order', 'is_active'])]
class DiniyyahSubject extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function classSubjects(): HasMany
    {
        return $this->hasMany(DiniyyahClassSubject::class, 'subject_id');
    }

    public function schoolKkm(): ?int
    {
        return $this->isSuluk() || $this->isPraktikIbadah() ? 70 : null;
    }

    public function isPraktikIbadah(): bool
    {
        foreach ([$this->code, $this->name] as $identifier) {
            $key = preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($identifier ?? '')));
            if (in_array($key, ['praktik_ibadah', 'praktek_ibadah'], true)) {
                return true;
            }
        }

        return false;
    }

    public function isSuluk(): bool
    {
        return strtolower(trim($this->code ?? '')) === 'suluk' || strtolower(trim($this->name ?? '')) === 'suluk';
    }

    public static function isTafsir(?string $code, ?string $name = null): bool
    {
        return strtolower(trim($code ?? '')) === 'tafsir' || preg_match('/\btafsir\b/i', $name ?? '') === 1;
    }
}
