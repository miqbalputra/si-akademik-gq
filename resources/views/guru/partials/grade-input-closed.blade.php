@unless ($gradeInputOpen)
    <div class="inline-feedback inline-feedback-warning mb-4" role="status">{{ \App\Services\GradeInputAccess::CLOSED_MESSAGE }}</div>
@endunless
