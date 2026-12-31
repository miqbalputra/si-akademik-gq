<?php

use App\Models\User;
use App\Services\ScheduledSemesterTransition;
use App\Services\TransitionPreviewComplete;
use App\Services\UserPresence;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Memerlukan scheduler aplikasi/cron (`php artisan schedule:run`) di produksi.
// Guard dijalankan tiap pagi WIB setelah jadwal mengajar tersedia.
Schedule::command('rpp:send-reminders')->dailyAt('06:30')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('rpp:sync-source')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('db:backup')->dailyAt('02:15')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::call(fn () => app(UserPresence::class)->prune())->hourly();

Artisan::command('semester:prepare {source} {admin} {start} {end} {expected} {--commit}', function () {
    $service = app(ScheduledSemesterTransition::class);
    $source = (int) $this->argument('source');
    $actor = User::findOrFail($this->argument('admin'));
    try {
        DB::transaction(function () use ($service, $source, $actor) {
            $service->prepare($source, $actor, $this->argument('start'), $this->argument('end'), (int) $this->argument('expected'));
            if (! $this->option('commit')) {
                $service->activate($source, true);
            }
        });
        $this->info('Rapor terkunci tanpa publikasi. Pergantian terjadwal pada awal tanggal tujuan WIB.');
    } catch (TransitionPreviewComplete $e) {
        $this->info($e->getMessage());
    }
})->purpose('Validasi dan simulasi penguncian serta pergantian. --commit menyimpan penguncian dan jadwal.');

Schedule::call(function () {
    if (! Schema::hasTable('semester_transitions')) {
        return;
    }
    $ids = DB::table('semester_transitions')->whereNull('target_id')
        ->where('starts_at', now('Asia/Jakarta')->toDateString())->pluck('source_id');
    foreach ($ids as $id) {
        app(ScheduledSemesterTransition::class)->activate($id);
    }
})->name('semester:activate')->everyMinute()->timezone('Asia/Jakarta')->withoutOverlapping(15);
