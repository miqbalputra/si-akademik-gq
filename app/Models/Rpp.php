<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['promes_slot', 'diniyyah_class_subject_id', 'diniyyah_teacher_assignment_id', 'teacher_id', 'created_by', 'no_rpp', 'materi', 'alokasi_waktu', 'tujuan_pembelajaran', 'tanggal_pengesahan', 'input_method', 'ai_assisted', 'legacy_source_id', 'legacy_status', 'legacy_metadata', 'source_updated_at', 'source_payload_hash', 'source_synced_at'])]
class Rpp extends Model
{
    public const MAX_MEETINGS = 4;

    use HasFactory, SoftDeletes;

    public static function journalChoices(?int $assignmentId, ?string $slot = null)
    {
        return self::query()->whereNotNull('promes_slot')
            ->where(fn ($q) => $q->where('input_method', '!=', 'upload')->orWhereHas('files'))
            ->where('diniyyah_teacher_assignment_id', $assignmentId)
            ->whereHas('teacherAssignment', fn ($q) => $q
                ->whereColumn('diniyyah_teacher_assignments.teacher_id', 'rpps.teacher_id')
                ->whereColumn('diniyyah_teacher_assignments.diniyyah_class_subject_id', 'rpps.diniyyah_class_subject_id'))
            ->when($slot !== null, fn ($q) => $q->where('promes_slot', $slot));
    }

    protected static function booted(): void
    {
        static::updating(function (self $rpp): void {
            if ($rpp->isDirty(['promes_slot', 'diniyyah_teacher_assignment_id', 'teacher_id', 'diniyyah_class_subject_id'])
                && DiniyyahClassJournal::withTrashed()->where('rpp_id', $rpp->id)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['promes_slot' => 'RPP sudah digunakan di jurnal. Buat RPP baru untuk penugasan atau pekan lain.']);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'tanggal_pengesahan' => 'date',
            'ai_assisted' => 'boolean',
            'legacy_metadata' => 'array',
            'source_updated_at' => 'datetime',
            'source_synced_at' => 'datetime',
        ];
    }

    public function classSubject(): BelongsTo { return $this->belongsTo(DiniyyahClassSubject::class, 'diniyyah_class_subject_id'); }
    public function teacherAssignment(): BelongsTo { return $this->belongsTo(DiniyyahTeacherAssignment::class, 'diniyyah_teacher_assignment_id'); }
    public function teacher(): BelongsTo { return $this->belongsTo(Teacher::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function meetings(): HasMany { return $this->hasMany(RppMeeting::class)->orderBy('urutan'); }
    public function assessment(): HasOne { return $this->hasOne(RppAssessment::class); }
    public function files(): HasMany { return $this->hasMany(RppFile::class); }
    public function exports(): HasMany { return $this->hasMany(RppExport::class); }

    public function isStructured(): bool { return $this->input_method !== 'upload'; }
}
