<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TasmiSubmission extends Model
{
    protected $fillable = ['teacher_id', 'class_enrollment_id', 'exam_type', 'juz_start', 'juz_end', 'pending_key'];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(ClassEnrollment::class, 'class_enrollment_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function scopeWaitingFor(Builder $query, Teacher $teacher, int $term): Builder
    {
        return $query->whereNull('tasmi_record_id')
            ->whereHas('enrollment', fn ($q) => $q->where('academic_term_id', $term)
                ->where('status', 'active')->forVisibleStudents()
                ->whereHas('student', fn ($s) => $s->where('gender', $teacher->gender))
                ->whereHas('classroomTerm', fn ($ct) => $ct->where('status', 'active')
                    ->whereHas('classroom', fn ($c) => $c->where('is_active', true)
                        ->where('gender_group', $teacher->gender))))
            ->oldest()->orderBy('id');
    }

    public function getRangeLabelAttribute(): string
    {
        return 'Juz '.$this->juz_start.($this->juz_start == $this->juz_end ? '' : ' → '.$this->juz_end);
    }
}
