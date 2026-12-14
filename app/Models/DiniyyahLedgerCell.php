<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['diniyyah_ledger_row_id', 'column_key', 'label', 'source_type', 'source_id', 'value_numeric', 'value_text', 'sort_order'])]
class DiniyyahLedgerCell extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['value_numeric' => 'decimal:2'];
    }

    public function scoreValue(): ?string
    {
        if ($this->source_type === 'tahfidz_snapshot' && $this->value_text === TahfidzReportEntry::NOT_ASSESSED) {
            return TahfidzReportEntry::NOT_ASSESSED;
        }

        return TahfidzReportEntry::dailyZero($this->column_key, $this->value_numeric)
            ? TahfidzReportEntry::NOT_ASSESSED : $this->value_numeric;
    }

    // Historical ledgers counted daily zeros in the divisor. Keep the archived total intact.
    public static function combinedAverage(\Illuminate\Support\Collection $cells): ?string
    {
        $saved = $cells->get('combined_average')?->value_numeric;
        $total = $cells->get('combined_total')?->value_numeric;
        $keys = TahfidzReportEntry::DAILY_KEYS;
        if ($saved === null || $total === null || ! $cells->has([...$keys, 'tahfidz_uas'])
            || ! collect($keys)->contains(fn ($key) => TahfidzReportEntry::dailyZero($key, $cells->get($key)->value_numeric))) {
            return $saved;
        }

        $subjects = $cells->where('source_type', 'diniyyah_assessment_set')->count();
        $scores = collect([...$keys, 'tahfidz_uas'])->filter(fn ($key) => is_numeric($cells->get($key)->scoreValue()));

        return $subjects ? number_format($total / ($subjects + $scores->count()), 2, '.', '') : $saved;
    }

    public function row(): BelongsTo
    {
        return $this->belongsTo(DiniyyahLedgerRow::class, 'diniyyah_ledger_row_id');
    }
}
