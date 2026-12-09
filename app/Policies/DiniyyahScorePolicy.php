<?php

namespace App\Policies;

use App\Models\DiniyyahScore;
use App\Models\User;
use App\Services\DiniyyahGradeLock;

class DiniyyahScorePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'kabag_diniyyah', 'guru']);
    }

    public function view(User $user, DiniyyahScore $score): bool
    {
        return $this->canAccessAssessmentSet($user, $score);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'kabag_diniyyah', 'guru']);
    }

    public function update(User $user, DiniyyahScore $score): bool
    {
        if (! $this->canChange($score)) {
            return false;
        }

        return $this->canAccessAssessmentSet($user, $score);
    }

    public function delete(User $user, DiniyyahScore $score): bool
    {
        return $user->hasAnyRole(['admin', 'kabag_diniyyah']) && $this->canChange($score);
    }

    private function canChange(DiniyyahScore $score): bool
    {
        $classroomId = $score->assessmentSet?->classSubject?->classroom_term_id;

        return $score->status !== 'locked' && $classroomId !== null && ! app(DiniyyahGradeLock::class)->isLocked($classroomId);
    }

    private function canAccessAssessmentSet(User $user, DiniyyahScore $score): bool
    {
        return $user->can('inputScores', $score->assessmentSet);
    }
}
