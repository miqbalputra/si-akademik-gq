<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;

/** Append-only revisions. Legacy Tahfidz tables are never written by this flow. */
class TahfidzReportEntry extends Model
{
    public const STATUS_CLEARED = 'cleared';

    public const NOT_ASSESSED = '-';

    public const DAILY_KEYS = ['tahfidz_sabaq', 'tahfidz_sabqi', 'tahfidz_manzil'];

    public static function dailyZero(string $key, mixed $value): bool
    {
        return in_array($key, self::DAILY_KEYS, true)
            && (is_numeric($value) && (float) $value === 0.0
                || is_string($value) && preg_match('/^0+,0+$/', trim($value)));
    }

    public static function normalizeDaily(array $values): array
    {
        foreach (self::DAILY_KEYS as $key) {
            if (self::dailyZero($key, $values[$key] ?? null)) {
                $values[$key] = self::NOT_ASSESSED;
            }
        }

        return $values;
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['uas_score' => 'decimal:2', 'sabaq_score' => 'decimal:2', 'sabqi_score' => 'decimal:2', 'manzil_score' => 'decimal:2',
            'not_assessed_components' => 'array', 'reviewed_at' => 'datetime'];
    }

    public function reportValue(string $field): ?string
    {
        $key = 'tahfidz_'.str_replace('_score', '', $field);
        if (in_array($field, $this->not_assessed_components ?? [], true) || self::dailyZero($key, $this->$field)) {
            return self::NOT_ASSESSED;
        }

        return $this->$field;
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Riwayat nilai final tidak boleh ditimpa. Simpan versi baru.'));
        static::deleting(fn () => throw new DomainException('Riwayat nilai final tidak boleh dihapus.'));
    }
}
