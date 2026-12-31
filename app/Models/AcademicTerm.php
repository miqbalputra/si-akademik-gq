<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['academic_year_id', 'name', 'semester', 'starts_at', 'ends_at', 'is_active', 'kkm_workflow_enabled', 'report_issue_date', 'tahfidz_report_mode'])]
class AcademicTerm extends Model
{
    use HasFactory;

    public const TAHFIDZ_HALAQAH = 'halaqah';

    public const TAHFIDZ_TEACHER_SELECTION = 'teacher_selection';

    public const TAHFIDZ_REPORT_MODES = [
        self::TAHFIDZ_HALAQAH => 'Menurut penempatan halaqoh',
        self::TAHFIDZ_TEACHER_SELECTION => 'Guru pilih santri sendiri',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $term): void {
            $actor = auth()->user();
            if ($term->isDirty('report_issue_date') && $actor && ! $actor->hasRole('admin')) {
                throw new AuthorizationException('Tanggal rapor hanya ditentukan admin.');
            }
            if ($term->isDirty('tahfidz_report_mode') && $actor && ! $actor->hasRole('admin')) {
                throw new AuthorizationException('Cara pengisian nilai Tahfidz hanya ditentukan admin.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'report_issue_date' => 'date',
            'is_active' => 'boolean',
            'kkm_workflow_enabled' => 'boolean',
        ];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function usesTeacherTahfidzSelection(): bool
    {
        return $this->tahfidz_report_mode === self::TAHFIDZ_TEACHER_SELECTION;
    }

    public function getKkmLabelAttribute(): string
    {
        $year = trim($this->academicYear?->name ?? '');
        $name = trim($this->name ?? '');

        return $year === '' || str_contains(mb_strtolower($name), mb_strtolower($year))
            ? $name : trim($year.' · '.$name, ' ·');
    }

    public function classroomTerms(): HasMany
    {
        return $this->hasMany(ClassroomTerm::class);
    }

    public function classEnrollments(): HasMany
    {
        return $this->hasMany(ClassEnrollment::class);
    }

    public function diniyyahLedgerSnapshots(): HasMany
    {
        return $this->hasMany(DiniyyahLedgerSnapshot::class);
    }

    public function studentAttendances(): HasMany
    {
        return $this->hasMany(StudentAttendance::class);
    }

    public function schoolHolidays(): HasMany
    {
        return $this->hasMany(SchoolHoliday::class);
    }

    public function schoolEvents(): HasMany
    {
        return $this->hasMany(SchoolEvent::class);
    }

    public function tasmiExaminerAssignments(): HasMany
    {
        return $this->hasMany(TasmiExaminerAssignment::class);
    }

    public function tasmiRecords(): HasMany
    {
        return $this->hasMany(TasmiRecord::class);
    }
}
