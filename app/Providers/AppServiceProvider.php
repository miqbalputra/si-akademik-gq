<?php

namespace App\Providers;

use App\Filament\Auth\LogoutResponse;
use App\Models\DiniyyahClassJournal;
use App\Models\DiniyyahClassJournalAbsence;
use App\Models\DiniyyahScore;
use App\Models\DiniyyahTeacherAssignment;
use App\Models\DiniyyahTeachingSchedule;
use App\Models\HomeroomAssignment;
use App\Models\ReportCard;
use App\Models\SchoolEvent;
use App\Models\StudentAttendance;
use App\Models\TahfidzUasScore;
use App\Models\TahfidzWeeklyScore;
use App\Models\TasmiExaminerAssignment;
use App\Models\TasmiRecord;
use App\Models\User;
use App\Observers\DiniyyahClassJournalAbsenceObserver;
use App\Observers\DiniyyahClassJournalObserver;
use App\Observers\DiniyyahScoreObserver;
use App\Observers\DiniyyahTeacherAssignmentObserver;
use App\Observers\DiniyyahTeachingScheduleObserver;
use App\Observers\HomeroomAssignmentObserver;
use App\Observers\SchoolEventObserver;
use App\Observers\StudentAttendanceObserver;
use App\Observers\TahfidzUasScoreObserver;
use App\Observers\TahfidzWeeklyScoreObserver;
use App\Observers\TasmiExaminerAssignmentObserver;
use App\Observers\TasmiRecordObserver;
use App\Observers\UserObserver;
use App\Policies\DiniyyahClassJournalPolicy;
use App\Policies\ReportCardPolicy;
use App\Services\GuruJournalReminderPreferenceService;
use App\Services\GuruJournalReminderSettingService;
use App\Services\GuruPerformaService;
use App\Services\TafsirJournalMenuService;
use App\Services\TasmiWaliReminderPreferenceService;
use App\Services\ThemePaletteService;
use App\Services\UserPresence;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Filament\Forms\Components\Field;
use Filament\Tables\Columns\Column;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LogoutResponseContract::class, LogoutResponse::class);
        $this->app->scoped(ThemePaletteService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Support\GuruSemesterScope::register();

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof User && request()->hasSession()) {
                app(UserPresence::class)->forget($event->user, request()->session()->getId());
            }
        });

        RateLimiter::for('pkbm-pin', function (Request $request): array {
            $token = (string) $request->route()->originalParameter('link');

            return [
                Limit::perMinute(5)->by('link-ip:'.$token.':'.$request->ip()),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinutes(15, 50)->by('link:'.$token),
            ];
        });

        Gate::policy(DiniyyahClassJournal::class, DiniyyahClassJournalPolicy::class);
        Gate::policy(ReportCard::class, ReportCardPolicy::class);

        DiniyyahScore::observe(DiniyyahScoreObserver::class);
        DiniyyahClassJournal::observe(DiniyyahClassJournalObserver::class);
        DiniyyahClassJournalAbsence::observe(DiniyyahClassJournalAbsenceObserver::class);
        DiniyyahTeachingSchedule::observe(DiniyyahTeachingScheduleObserver::class);
        DiniyyahTeacherAssignment::observe(DiniyyahTeacherAssignmentObserver::class);
        TasmiRecord::observe(TasmiRecordObserver::class);
        TasmiExaminerAssignment::observe(TasmiExaminerAssignmentObserver::class);
        StudentAttendance::observe(StudentAttendanceObserver::class);
        TahfidzWeeklyScore::observe(TahfidzWeeklyScoreObserver::class);
        TahfidzUasScore::observe(TahfidzUasScoreObserver::class);
        HomeroomAssignment::observe(HomeroomAssignmentObserver::class);
        SchoolEvent::observe(SchoolEventObserver::class);
        User::observe(UserObserver::class);

        View::composer('components.layouts.portal', function (BladeView $view): void {
            $user = auth()->user();
            $isGuruPortal = ($view->getData()['portalLabel'] ?? null) === 'Portal Guru';
            $isJournalForm = request()->routeIs(
                'guru.diniyyah-journals.index',
                'guru.diniyyah-tafsir-journals.index',
            );

            if (! $isGuruPortal || $isJournalForm || ! $user?->hasRole('guru') || ! $user->teacher) {
                $view->with('journalOverdueReminder', null);

                return;
            }

            if (! app(GuruJournalReminderSettingService::class)->isEnabled()) {
                $view->with('journalOverdueReminder', null);

                return;
            }

            $reminder = app(GuruPerformaService::class)->overdueForActiveTerm($user->teacher);
            $preferences = app(GuruJournalReminderPreferenceService::class);

            if (($reminder['count'] ?? 0) === 0) {
                $preferences->clearSnooze($user);
                $view->with('journalOverdueReminder', null);

                return;
            }

            $snoozedUntil = $preferences->snoozedUntil($user);
            $isSnoozed = $snoozedUntil?->isFuture() ?? false;

            if (! $isSnoozed && $snoozedUntil) {
                $preferences->clearSnooze($user);
            }

            $reminder['is_snoozed'] = $isSnoozed;
            $reminder['snoozed_until'] = $isSnoozed ? $snoozedUntil->toIso8601String() : null;
            $reminder['snoozed_until_label'] = $isSnoozed
                ? $snoozedUntil->format('H:i')
                : null;

            $view->with('journalOverdueReminder', $reminder);
        });

        View::composer('components.layouts.portal', function (BladeView $view): void {
            $user = auth()->user();
            $isGuruDashboard = request()->routeIs('guru.dashboard');

            if (! $isGuruDashboard || ! $user?->hasRole('guru') || ! $user->teacher) {
                $view->with('tasmiWaliReminder', null);
                $view->with('tasmiCorrectionReminder', null);

                return;
            }

            $view->with('tasmiWaliReminder', app(TasmiWaliReminderPreferenceService::class)->reminderFor($user));
            $view->with('tasmiCorrectionReminder', app(TasmiWaliReminderPreferenceService::class)->correctionsFor($user));
        });

        View::composer('components.layouts.portal', function (BladeView $view): void {
            $user = auth()->user();
            $isGuruPortal = ($view->getData()['portalLabel'] ?? null) === 'Portal Guru';

            $view->with('hasSimultaneousTafsirSchedule', $isGuruPortal && $user?->hasRole('guru') && $user->teacher
                ? app(TafsirJournalMenuService::class)->hasActiveSimultaneousSchedule($user->teacher)
                : false);
        });

        Field::configureUsing(function (Field $field): void {
            $field->translateLabel();
        });
        Column::configureUsing(function (Column $column): void {
            $column->translateLabel();
        });
    }
}
