<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['report_card_id', 'role_label', 'person_name', 'teacher_id', 'sort_order'])]
class ReportCardSignature extends Model
{
    use HasFactory;

    public function reportCard(): BelongsTo
    {
        return $this->belongsTo(ReportCard::class);
    }

    public function displayName(ReportCard $card): string
    {
        $name = $this->person_name ?? $this->teacher?->name ?? '-';

        return mb_strtolower(trim($this->role_label)) === 'wali kelas'
            ? \App\Support\ReportHomeroomName::format($card, $name, $this->teacher_id)
            : $name;
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
