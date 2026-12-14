<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['assessment_set_id', 'opened_by', 'reason', 'edited_by', 'edited_at', 'closed_at', 'tahfidz_student_ids'])]
class DiniyyahLedgerRevision extends Model
{
    protected function casts(): array
    {
        return ['tahfidz_student_ids' => 'array'];
    }

    public function label(): string
    {
        return $this->assessment_set_id === null ? 'Tahfidz' : ($this->assessmentSet?->classSubject?->subject?->name ?? 'Diniyyah');
    }

    public function assessmentSet(): BelongsTo
    {
        return $this->belongsTo(DiniyyahAssessmentSet::class, 'assessment_set_id')->withTrashed();
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }
}
