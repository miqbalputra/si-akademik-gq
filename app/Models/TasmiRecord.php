<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TasmiRecord extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'academic_term_id',
        'classroom_term_id',
        'class_enrollment_id',
        'student_id',
        'examiner_teacher_id',
        'tasmi_examiner_assignment_id',
        'exam_type',
        'juz_start',
        'juz_end',
        'exam_day_label',
        'exam_date',
        'hijri_date',
        'predicate',
        'notes',
        'input_by',
        'input_at',
        'last_updated_by',
    ];

    protected $casts = [
        'exam_date' => 'date',
        'input_at' => 'datetime',
        'juz_start' => 'integer',
        'juz_end' => 'integer',
        'review_version' => 'integer',
        'reviewed_at' => 'datetime',
    ];

    public const REVIEW_PENDING = 'pending';

    public const REVIEW_APPROVED = 'approved';

    public const REVIEW_CORRECTION = 'correction_requested';

    public const RESULT_FIELDS = [
        'academic_term_id', 'classroom_term_id', 'class_enrollment_id', 'student_id',
        'examiner_teacher_id', 'exam_type', 'juz_start', 'juz_end',
        'exam_day_label', 'exam_date', 'hijri_date', 'predicate', 'notes',
    ];

    public function canPrintCertificate(): bool
    {
        return $this->review_status === self::REVIEW_APPROVED
            && isset(self::passingOptions()[$this->predicate])
            && in_array($this->student?->gender, ['male', 'female'], true)
            && isset(self::examTypeOptions()[$this->exam_type])
            && min($this->juz_start, $this->juz_end) >= 1
            && max($this->juz_start, $this->juz_end) <= 30
            && abs($this->juz_end - $this->juz_start) === ($this->exam_type === self::EXAM_TYPE_ONE_JUZ ? 0 : 4);
    }

    public static function reviewStatusOptions(): array
    {
        return [
            self::REVIEW_PENDING => 'Menunggu persetujuan wali kelas',
            self::REVIEW_APPROVED => 'Disetujui wali kelas',
            self::REVIEW_CORRECTION => 'Perlu perbaikan PJ Tasmi\'',
        ];
    }

    public function getReviewStatusLabelAttribute(): string
    {
        return self::reviewStatusOptions()[$this->review_status ?? ''] ?? 'Data lama — belum diverifikasi';
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public const EXAM_TYPE_ONE_JUZ = '1_juz';

    public const EXAM_TYPE_FIVE_JUZ = '5_juz';

    // Existing reports and review history use the non-null result column.
    public const FAILED = 'tidak_lulus';

    public const PREDICATE_MAQBUL = 'maqbul';

    public const PREDICATE_JAYYID = 'jayyid';

    public const PREDICATE_JAYYID_JIDDAN = 'jayyid_jiddan';

    public const PREDICATE_MUMTAZ = 'mumtaz';

    public static function examTypeOptions(): array
    {
        return [
            self::EXAM_TYPE_ONE_JUZ => 'Tasmi\' 1 Juz',
            self::EXAM_TYPE_FIVE_JUZ => 'Tasmi\' 5 Juz',
        ];
    }

    /** @return array<string, string> */
    public static function examDayOptions(): array
    {
        return [
            'Senin' => 'Senin',
            'Selasa' => 'Selasa',
            'Rabu' => 'Rabu',
            'Kamis' => 'Kamis',
            "Jum'at" => "Jum'at",
            'Sabtu' => 'Sabtu',
            'Ahad' => 'Ahad',
        ];
    }

    public static function predicateOptions(): array
    {
        return self::passingOptions() + [self::FAILED => 'Tidak Lulus'];
    }

    public static function passingOptions(): array
    {
        return [
            self::PREDICATE_MAQBUL => 'Maqbul',
            self::PREDICATE_JAYYID => 'Jayyid',
            self::PREDICATE_JAYYID_JIDDAN => 'Jayyid Jiddan',
            self::PREDICATE_MUMTAZ => 'Mumtaz',
        ];
    }

    public static function predicateLabel(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::predicateOptions()[$value] ?? $value;
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    public function classroomTerm(): BelongsTo
    {
        return $this->belongsTo(ClassroomTerm::class);
    }

    public function classEnrollment(): BelongsTo
    {
        return $this->belongsTo(ClassEnrollment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function examinerTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'examiner_teacher_id');
    }

    public function examinerAssignment(): BelongsTo
    {
        return $this->belongsTo(TasmiExaminerAssignment::class, 'tasmi_examiner_assignment_id');
    }

    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }

    public function lastUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_updated_by');
    }

    public function getJuzRangeLabelAttribute(): string
    {
        if ($this->juz_start === $this->juz_end) {
            return "Juz {$this->juz_start}";
        }

        return "Juz {$this->juz_start} - {$this->juz_end}";
    }

    public function getHijriDateAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $monthAliases = [
            'Rabi al-Akhir' => "Rabi'ul Akhir",
            'Rabi al-Awwal' => "Rabi'ul Awwal",
            'Jumada al-Akhirah' => 'Jumadal Akhirah',
            'Jumada al-Akhir' => 'Jumadal Akhirah',
            'Jumada al-Ula' => 'Jumadal Ula',
            'Dzulqo dah' => "Dzulqo'dah",
            'Dzulqa dah' => "Dzulqo'dah",
            'Zulqa dah' => "Dzulqo'dah",
            'Dhul Hijjah' => 'Dzulhijjah',
            'Dhul Qadah' => "Dzulqo'dah",
            'Rabiulakhir' => "Rabi'ul Akhir",
            'Rabiulawal' => "Rabi'ul Awwal",
            'Jumadilakhir' => 'Jumadal Akhirah',
            'Jumadilawal' => 'Jumadal Ula',
            'Dzulqa\'dah' => "Dzulqo'dah",
            'Dzulqaidah' => "Dzulqo'dah",
            'Zulkaidah' => "Dzulqo'dah",
            'Zulhijah' => 'Dzulhijjah',
            'Dzulhijjah' => 'Dzulhijjah',
            'Syakban' => "Sya'ban",
            'Sha\'ban' => "Sya'ban",
            'Shaban' => "Sya'ban",
            'Ramadan' => 'Ramadhan',
            'Shafar' => 'Shafar',
            'Safar' => 'Shafar',
            'Muharam' => 'Muharram',
            'Muharram' => 'Muharram',
            'Rajab' => 'Rajab',
            'Syawwal' => 'Syawwal',
            'Shawwal' => 'Syawwal',
            'Syawal' => 'Syawwal',
            'Jumadal Ula' => 'Jumadal Ula',
            'Jumadal Akhirah' => 'Jumadal Akhirah',
            "Rabi'ul Awwal" => "Rabi'ul Awwal",
            "Rabi'ul Akhir" => "Rabi'ul Akhir",
            "Sya'ban" => "Sya'ban",
            "Dzulqo'dah" => "Dzulqo'dah",
        ];

        uksort($monthAliases, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($monthAliases as $alias => $month) {
            $value = preg_replace(
                '/(?<![\p{L}])'.preg_quote($alias, '/').'(?![\p{L}])/iu',
                $month,
                $value,
            ) ?? $value;
        }

        return $value;
    }
}
