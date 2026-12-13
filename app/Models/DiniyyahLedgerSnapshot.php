<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'academic_term_id',
    'classroom_term_id',
    'title',
    'status',
    'generated_at',
    'generated_by',
    'validated_at',
    'validated_by',
    'locked_at',
    'locked_by',
    'published_at',
    'published_by',
    'snapshot_data',
    'diniyyah_locked_at',
])]
class DiniyyahLedgerSnapshot extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'validated_at' => 'datetime',
            'locked_at' => 'datetime',
            'published_at' => 'datetime',
            'snapshot_data' => 'array',
            'diniyyah_locked_at' => 'datetime',
        ];
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    public function classroomTerm(): BelongsTo
    {
        return $this->belongsTo(ClassroomTerm::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(DiniyyahLedgerRow::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(DiniyyahLedgerRevision::class, 'ledger_id');
    }

    public function supportsDraftSync(): bool
    {
        $data = $this->snapshot_data;

        return $this->status === 'draft' && ($data['layout_version'] ?? '') === 'combined-v1'
            && isset($data['attendance_fingerprint'], $data['diniyyah_fingerprint'])
            && (! $this->diniyyahIsLocked() || ! empty($data['diniyyah_sealed_scores']));
    }

    public function reviewVersion(): string
    {
        return hash('sha256', $this->status.'|'.$this->getRawOriginal('snapshot_data').'|'.$this->getRawOriginal('diniyyah_locked_at'));
    }

    public function diniyyahIsLocked(): bool
    {
        return $this->diniyyah_locked_at !== null || in_array($this->status, ['locked', 'published'], true);
    }
}
