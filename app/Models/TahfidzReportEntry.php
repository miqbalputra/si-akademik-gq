<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;

/** Append-only revisions. Legacy Tahfidz tables are never written by this flow. */
class TahfidzReportEntry extends Model
{
    public const STATUS_CLEARED = 'cleared';

    public const NOT_ASSESSED = '-';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['uas_score' => 'decimal:2', 'sabaq_score' => 'decimal:2', 'sabqi_score' => 'decimal:2', 'manzil_score' => 'decimal:2',
            'not_assessed_components' => 'array', 'reviewed_at' => 'datetime'];
    }

    public function reportValue(string $field): ?string
    {
        return in_array($field, $this->not_assessed_components ?? [], true) ? self::NOT_ASSESSED : $this->$field;
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Riwayat nilai final tidak boleh ditimpa. Simpan versi baru.'));
        static::deleting(fn () => throw new DomainException('Riwayat nilai final tidak boleh dihapus.'));
    }
}
