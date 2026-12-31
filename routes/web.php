<?php

use App\Http\Middleware\LimitDocumentExports;
use App\Http\Controllers\AdminClassRankingController;
use App\Http\Controllers\AdminMonthlyJpReportController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\TeacherTutorialController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ClassAttendanceReportController;
use App\Http\Controllers\ClassGradeReadinessController;
use App\Http\Controllers\DiniyyahJournalExportController;
use App\Http\Controllers\DiniyyahJournalReportController;
use App\Http\Controllers\DiniyyahKkmController;
use App\Http\Controllers\DiniyyahLedgerController;
use App\Http\Controllers\DiniyyahMonitoringController;
use App\Http\Controllers\GradeInputAccessController;
use App\Http\Controllers\LedgerRevisionController;
use App\Http\Controllers\GuardianDashboardController;
use App\Http\Controllers\GuardianSchoolEventResponseController;
use App\Http\Controllers\GuardianTahfidzController;
use App\Http\Controllers\GuruAttendanceReportController;
use App\Http\Controllers\GuruDashboardController;
use App\Http\Controllers\GuruDiniyyahJournalController;
use App\Http\Controllers\GuruDiniyyahScoreController;
use App\Http\Controllers\GuruReportWorkflowController;
use App\Http\Controllers\GuruDiniyyahSubstituteJournalController;
use App\Http\Controllers\GuruDiniyyahSubstituteTafsirJournalController;
use App\Http\Controllers\GuruDiniyyahTafsirJournalController;
use App\Http\Controllers\GuruJadwalController;
use App\Http\Controllers\GuruJournalReminderController;
use App\Http\Controllers\GuruRppController;
use App\Http\Controllers\GuruTahfidzController;
use App\Http\Controllers\GuruTasmiController;
use App\Http\Controllers\TasmiSubmissionController;
use App\Http\Controllers\JournalReminderReportController;
use App\Http\Controllers\KabagDiniyyahDashboardController;
use App\Http\Controllers\KabagTahfidzDashboardController;
use App\Http\Controllers\LiveUserController;
use App\Http\Controllers\ManagementTasmiReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PkbmGradePortalController;
use App\Http\Controllers\RekapJurnalGuruExportController;
use App\Http\Controllers\ReportCardController;
use App\Http\Controllers\ReportCardSubjectSettingsController;
use App\Http\Controllers\SchoolCalendarController;
use App\Http\Controllers\SchoolEventRecapExportController;
use App\Http\Controllers\TahfidzReportController;
use App\Http\Controllers\WaliClassJournalMonitoringController;
use App\Http\Controllers\WaliJpRecapController;
use App\Http\Controllers\WaliKelasTasmiController;
use App\Http\Controllers\WaliKelasTasmiReminderController;
use App\Http\Controllers\WorkspaceSelectionController;
use App\Http\Controllers\WorkspaceTransitionController;
use App\Http\Middleware\PreventStaleKkmPages;
use App\Http\Middleware\RequireOpenGradeInput;
use App\Services\WorkspaceRedirectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:web', 'role:guru', 'throttle:20,1'])->prefix('guru/promes')->name('guru.promes.')->group(function () {
    Route::get('/{cs}/template', [\App\Http\Controllers\PromesController::class, 'template'])->name('template');
    Route::post('/{cs}/preview', [\App\Http\Controllers\PromesController::class, 'preview'])->name('preview');
});

Route::view('/docs', 'docs.index')->name('docs.index');
Route::view('/docs/promes-rpp-jurnal-kbm', 'docs.diniyyah')->name('docs.diniyyah');

Route::get('/', function (Request $request) {
    $response = response()->view('welcome');

    return $request->user()
        ? $response->header('Cache-Control', 'private, no-store, max-age=0')
        : $response->header('Cache-Control', 'public, max-age=0, s-maxage=300, stale-while-revalidate=60');
})->name('home');

Route::prefix('pkbm/nilai/{link}')->name('pkbm.')->where(['link' => '[A-Za-z0-9]{32}'])->group(function (): void {
    Route::get('/', [PkbmGradePortalController::class, 'index'])->block()->name('entry');
    Route::post('/pin', [PkbmGradePortalController::class, 'unlock'])->middleware('throttle:pkbm-pin')->block()->name('unlock');
    Route::post('/tutup', [PkbmGradePortalController::class, 'lock'])->block()->name('lock');
    Route::get('/mapel/{subject}', [PkbmGradePortalController::class, 'show'])->whereNumber('subject')->block()->name('grades');
});

Route::get('/app', function (Request $request, WorkspaceRedirectService $workspaces) {
    return $workspaces->redirectAfterLogin($request, $request->user());
})->middleware('auth:admin,web')->name('app.start');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    // Throttle the credential submission endpoint to mitigate brute-force
    // attempts (5 attempts per minute per IP).
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('password.update');
});

Route::get('/auth/google', [GoogleController::class, 'redirectToGoogle'])->middleware('throttle:10,1')->name('auth.google');
Route::get('/auth/google/callback', [GoogleController::class, 'handleGoogleCallback'])->middleware('throttle:10,1')->name('auth.google.callback');

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth:web')
    ->name('logout');

Route::post('/presence/heartbeat', [LiveUserController::class, 'heartbeat'])
    ->middleware(['auth:web', 'throttle:60,1,portal-presence'])->name('presence.heartbeat');
Route::middleware(['auth:admin', 'role:admin'])->prefix('admin/tutorial')->name('admin.tutorials.')->group(function (): void {
    Route::get('/', [TeacherTutorialController::class, 'index'])->name('index');
    Route::post('/', [TeacherTutorialController::class, 'save'])->name('store');
    Route::put('/{id}', [TeacherTutorialController::class, 'save'])->whereNumber('id')->name('update');
    Route::delete('/{id}', [TeacherTutorialController::class, 'destroy'])->whereNumber('id')->name('destroy');
});

Route::middleware(['auth:admin', 'role:admin'])->prefix('admin/live-users')->name('admin.live-users.')->group(function (): void {
    Route::get('/', [LiveUserController::class, 'index'])->name('index');
    Route::put('/', [LiveUserController::class, 'update'])->name('update');
    Route::get('/feed', [LiveUserController::class, 'feed'])->middleware('throttle:60,1,live-users')->name('feed');
});

Route::post('/workspace/open-panel', [WorkspaceTransitionController::class, 'openPanel'])
    ->middleware('auth:web')->name('workspace.open-panel');
Route::post('/workspace/open-portal', [WorkspaceTransitionController::class, 'openPortal'])
    ->middleware('auth:admin')->name('workspace.open-portal');

Route::middleware('auth:web')->prefix('pilih-ruang-kerja')->name('workspace.')->group(function () {
    Route::get('/', [WorkspaceSelectionController::class, 'create'])->name('choose');
    Route::post('/', [WorkspaceSelectionController::class, 'store'])->name('select');
});

Route::middleware(['auth:web', 'role:kabag_tahfidz'])->group(function () {
    Route::get('/kabag/tahfidz', KabagTahfidzDashboardController::class)->name('kabag-tahfidz.dashboard');
    Route::get('/kabag/tahfidz/nilai-rapor', fn () => to_route('kabag-tahfidz.dashboard'));
});

Route::middleware(['auth:web', 'role:kabag_diniyyah'])->group(function () {
    Route::get('/kabag/diniyyah', KabagDiniyyahDashboardController::class)->name('kabag-diniyyah.dashboard');
});

// Notifikasi pusat — bell icon di pojok kanan atas (semua role).
foreach ([['admin', 'admin.kkm.', 'admin/kkm', 'admin|kabag_diniyyah'], ['web', 'kabag.kkm.', 'kabag/kkm', 'admin|kabag_diniyyah'], ['web', 'guru.kkm.', 'guru/kkm', 'guru']] as [$guard, $name, $path, $roles]) {
    Route::middleware(['auth:'.$guard, 'role:'.$roles])->prefix(str_replace('kkm','promes',$path))->name(str_replace('kkm','promes',$name))->group(function () {
        Route::get('/', [\App\Http\Controllers\PromesController::class, 'index'])->name('index');
        Route::post('/{cs}', [\App\Http\Controllers\PromesController::class, 'update'])->name('update');
    });
    Route::middleware(['auth:'.$guard, 'role:'.$roles, PreventStaleKkmPages::class])->prefix($path)->name($name)->group(function () use ($name): void {
        Route::get('/', [DiniyyahKkmController::class, 'index'])->name('index');
        if ($name === 'admin.kkm.') {
            Route::put('/video-panduan', [DiniyyahKkmController::class, 'saveVideo'])->middleware('role:admin')->name('video.update');
            Route::delete('/versi/{revision}', [DiniyyahKkmController::class, 'destroyRevision'])->middleware('role:admin')->name('revision.destroy');
            Route::delete('/{scope}', [DiniyyahKkmController::class, 'destroy'])->middleware('role:admin')->name('destroy');
        }
        if ($name === 'guru.kkm.') {
            Route::put('/versi/{revision}', [DiniyyahKkmController::class, 'save'])->name('save');
            Route::post('/{scope}/mulai', [DiniyyahKkmController::class, 'start'])->name('start');
        } else {
            Route::post('/penugasan', [DiniyyahKkmController::class, 'assign'])->name('assign');
            Route::get('/penugasan-massal', [DiniyyahKkmController::class, 'bulkPreview'])->name('bulk.preview');
            Route::post('/penugasan-massal', [DiniyyahKkmController::class, 'bulkApply'])->name('bulk.apply');
            Route::post('/versi/{revision}/review', [DiniyyahKkmController::class, 'review'])->name('review');
        }
        Route::get('/rekap/{format}', [DiniyyahKkmController::class, 'recap'])->middleware(LimitDocumentExports::class)->whereIn('format', ['xlsx', 'pdf'])->name('recap');
        Route::get('/versi/{revision}/export/{format}', [DiniyyahKkmController::class, 'export'])->middleware(LimitDocumentExports::class)->whereIn('format', ['xlsx', 'pdf'])->name('export');
        Route::get('/{scope}', [DiniyyahKkmController::class, 'show'])->name('show');
    });
}
Route::middleware('auth:admin')->prefix('admin/notifications')->name('admin.notifications.')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('/feed', [NotificationController::class, 'feed'])->name('feed');
    Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
    Route::post('/{notification}/read', [NotificationController::class, 'markAsRead'])->name('read');
    Route::delete('/{notification}', [NotificationController::class, 'archive'])->name('archive');
});
Route::middleware('auth:web')->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('/feed', [NotificationController::class, 'feed'])->name('feed');
    Route::post('/{notification}/read', [NotificationController::class, 'markAsRead'])->name('read');
    Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
    Route::delete('/{notification}', [NotificationController::class, 'archive'])->name('archive');
});

Route::middleware(['auth:web', 'role:guru'])->prefix('guru')->name('guru.')->group(function () {
    Route::get('/alur-nilai-rapor', GuruReportWorkflowController::class)->name('report-workflow');
    Route::get('/alur-nilai-rapor/{classroom}/diniyyah', [GuruReportWorkflowController::class, 'live'])->name('report-workflow.diniyyah');
    Route::prefix('tahfidz-rapor')->name('tahfidz-report.')->middleware(RequireOpenGradeInput::class)->group(function () {
        Route::get('/', [TahfidzReportController::class, 'index'])->name('index');
        Route::get('/template/{term}', [TahfidzReportController::class, 'download'])->middleware(LimitDocumentExports::class)->name('template');
        Route::post('/pilih/{classroom}', [TahfidzReportController::class, 'claim'])->name('claim');
        Route::post('/kirim/{term}', [TahfidzReportController::class, 'send'])->name('send');
        Route::post('/{enrollment}/lepas', [TahfidzReportController::class, 'release'])->name('release');
        Route::post('/{enrollment}', [TahfidzReportController::class, 'save'])->name('save');
    });
    Route::get('/pemeriksaan-tahfidz/{classroom}', [TahfidzReportController::class, 'monitor'])->name('tahfidz-report.monitor');
    Route::post('/pemeriksaan-tahfidz/{enrollment}', [TahfidzReportController::class, 'review'])->name('tahfidz-report.review');
    Route::get('/', [GuruDashboardController::class, 'index'])->name('dashboard');
    Route::get('/performa', [GuruDashboardController::class, 'performa'])->name('performa');
    Route::get('/performa/export/{format}', [GuruDashboardController::class, 'performaExport'])->middleware(LimitDocumentExports::class)
        ->whereIn('format', ['xlsx', 'pdf'])
        ->name('performa.export');
    Route::get('/presensi-saya', [GuruAttendanceReportController::class, 'index'])
        ->middleware('throttle:20,1')
        ->name('attendance-report.index');
    Route::get('/presensi-saya/export/{format}', [GuruAttendanceReportController::class, 'export'])->middleware(LimitDocumentExports::class)
        ->whereIn('format', ['xlsx', 'pdf'])
        ->name('attendance-report.export');
    Route::post('/journal-reminder/snooze', [GuruJournalReminderController::class, 'snooze'])
        ->name('journal-reminder.snooze');
    Route::get('/jadwal/riwayat', [GuruJadwalController::class, 'riwayat'])->name('jadwal.riwayat');
    Route::get('/tutorial', [TeacherTutorialController::class, 'index'])->name('tutorials.index');
    Route::get('/calendar', [SchoolCalendarController::class, 'guru'])->name('calendar');
    Route::get('/tahfidz', [GuruTahfidzController::class, 'index'])->name('tahfidz.index');
    Route::get('/tahfidz/{halaqah}', [GuruTahfidzController::class, 'show'])->name('tahfidz.show');
    Route::put('/tahfidz/{halaqah}', [GuruTahfidzController::class, 'update'])->middleware(RequireOpenGradeInput::class)->name('tahfidz.update');
    Route::put('/tahfidz/{halaqah}/single', [GuruTahfidzController::class, 'updateSingle'])->middleware(RequireOpenGradeInput::class)->name('tahfidz.update-single');
    Route::get('/tahfidz/{halaqah}/uas', [GuruTahfidzController::class, 'uasIndex'])->name('tahfidz.uas');
    Route::put('/tahfidz/{halaqah}/uas', [GuruTahfidzController::class, 'uasUpdate'])->middleware(RequireOpenGradeInput::class)->name('tahfidz.uas.update');
    Route::get('/diniyyah-journals', [GuruDiniyyahJournalController::class, 'index'])->name('diniyyah-journals.index');
    Route::post('/diniyyah-journals', [GuruDiniyyahJournalController::class, 'store'])->name('diniyyah-journals.store');
    Route::get('/diniyyah-journals/riwayat', [GuruDiniyyahJournalController::class, 'riwayat'])->name('diniyyah-journals.riwayat');
    Route::get('/diniyyah-journals/laporan', [DiniyyahJournalReportController::class, 'guru'])->name('diniyyah-journals.report');
    Route::get('/diniyyah-journals/laporan/export/{format}', [DiniyyahJournalReportController::class, 'guruExport'])->middleware(LimitDocumentExports::class)
        ->whereIn('format', ['xlsx', 'pdf'])
        ->name('diniyyah-journals.report.export');
    Route::get('/diniyyah-journals/{diniyyah_journal}/edit', [GuruDiniyyahJournalController::class, 'edit'])->name('diniyyah-journals.edit');
    Route::put('/diniyyah-journals/{diniyyah_journal}', [GuruDiniyyahJournalController::class, 'update'])->name('diniyyah-journals.update');
    Route::delete('/diniyyah-journals/{diniyyah_journal}', [GuruDiniyyahJournalController::class, 'destroy'])->name('diniyyah-journals.destroy');

    // Menu "Jurnal Guru Pengganti" — semua guru (akun terhubung Teacher) dapat
    // mengisi jurnal menggantikan guru asli yang berhalangan.
    Route::get('/diniyyah-substitute-journals', [GuruDiniyyahSubstituteJournalController::class, 'index'])->name('diniyyah-substitute-journals.index');
    Route::post('/diniyyah-substitute-journals', [GuruDiniyyahSubstituteJournalController::class, 'store'])->name('diniyyah-substitute-journals.store');
    Route::delete('/diniyyah-substitute-journals/{diniyyah_journal}', [GuruDiniyyahSubstituteJournalController::class, 'destroy'])->name('diniyyah-substitute-journals.destroy');

    // Menu "Jurnal Pengganti Tafsir" — pengganti menggantikan guru Tafsir asli
    // untuk beberapa kelas sekaligus (sesi Kamis 09:50-10:20).
    Route::get('/diniyyah-substitute-tafsir-journals', [GuruDiniyyahSubstituteTafsirJournalController::class, 'index'])->name('diniyyah-substitute-tafsir-journals.index');
    Route::post('/diniyyah-substitute-tafsir-journals', [GuruDiniyyahSubstituteTafsirJournalController::class, 'store'])->name('diniyyah-substitute-tafsir-journals.store');

    // Menu "Jurnal Tafsir" — input serentak 1 materi → 1 jurnal per kelas Tafsir.
    Route::get('/diniyyah-tafsir-journals', [GuruDiniyyahTafsirJournalController::class, 'index'])->name('diniyyah-tafsir-journals.index');
    Route::post('/diniyyah-tafsir-journals', [GuruDiniyyahTafsirJournalController::class, 'store'])->name('diniyyah-tafsir-journals.store');

    Route::get('/pengajuan-tasmi', [TasmiSubmissionController::class, 'index'])->name('pengajuan-tasmi.index');
    Route::post('/pengajuan-tasmi', [TasmiSubmissionController::class, 'store'])->name('pengajuan-tasmi.store');
    Route::get('/tasmi/notice', [TasmiSubmissionController::class, 'notice'])->name('tasmi.notice');
    Route::get('/tasmi/antrean/{submission}', [GuruTasmiController::class, 'result'])->whereNumber('submission')->name('tasmi.result');
    Route::post('/tasmi/antrean/{submission}', [GuruTasmiController::class, 'store'])->whereNumber('submission')->name('tasmi.finish');

    // Menu "Tasmi'" — khusus guru yang ditugaskan sebagai PJ Tasmi' (tasmi_examiner_assignments).
    // Ustadz hanya melihat kelas ikhwan, ustadzah hanya melihat kelas akhwat.
    Route::get('/tasmi', [GuruTasmiController::class, 'index'])->name('tasmi.index');
    Route::get('/tasmi/hijri-date', [GuruTasmiController::class, 'hijriDate'])->name('tasmi.hijri-date');
    Route::post('/tasmi/piagam', [GuruTasmiController::class, 'certificates'])->middleware(LimitDocumentExports::class)->name('tasmi.certificates');
    Route::get('/tasmi/records', [GuruTasmiController::class, 'records'])->name('tasmi.records');
    Route::get('/tasmi/records/export/{format}', [GuruTasmiController::class, 'export'])->middleware(LimitDocumentExports::class)
        ->whereIn('format', ['xlsx', 'pdf'])
        ->name('tasmi.export');
    Route::get('/tasmi/{tasmi_record}/edit', [GuruTasmiController::class, 'edit'])->name('tasmi.edit');
    Route::put('/tasmi/{tasmi_record}', [GuruTasmiController::class, 'update'])->whereNumber('tasmi_record')->name('tasmi.update');
    Route::delete('/tasmi/{tasmi_record}', [GuruTasmiController::class, 'destroy'])->whereNumber('tasmi_record')->name('tasmi.destroy');

    // Menu "Tasmi' Kelas Saya" — wali kelas (homeroom teacher) lihat data tasmi' santri di kelasnya (read-only).
    Route::post('/tasmi-wali/piagam', [WaliKelasTasmiController::class, 'certificates'])->middleware(LimitDocumentExports::class)->name('tasmi-wali.certificates');
    Route::get('/tasmi-wali', [WaliKelasTasmiController::class, 'index'])->name('tasmi-wali.index');
    Route::get('/tasmi-wali/export/{format}', [WaliKelasTasmiController::class, 'export'])->middleware(LimitDocumentExports::class)
        ->whereIn('format', ['xlsx', 'pdf'])
        ->name('tasmi-wali.export');
    Route::post('/tasmi-wali/reminder/dismiss', [WaliKelasTasmiReminderController::class, 'dismiss'])
        ->name('tasmi-wali.reminder.dismiss');
    Route::get('/tasmi-wali/{tasmi_record}', [WaliKelasTasmiController::class, 'show'])->name('tasmi-wali.show');
    Route::post('/tasmi-wali/{tasmi_record}/review', [WaliKelasTasmiController::class, 'review'])->name('tasmi-wali.review');

    // Perangkat pembelajaran RPP Diniyyah — seluruh pilihan kelas/mapel
    // dibatasi oleh penugasan Diniyyah aktif milik guru login.
    Route::prefix('rpp')->name('rpp.')->group(function () {
        Route::get('/', [GuruRppController::class, 'index'])->name('index');
        Route::get('/buat', [GuruRppController::class, 'create'])->name('create');
        Route::post('/', [GuruRppController::class, 'store'])->name('store');
        Route::post('/draft-ai', [GuruRppController::class, 'aiDraft'])->name('ai-draft');
        Route::post('/bantuan', [GuruRppController::class, 'requestHelp'])->name('help');
        Route::get('/referensi', [GuruRppController::class, 'references'])->name('references');
        Route::get('/promes', [GuruRppController::class, 'promes'])->name('promes');
        Route::get('/sampah', [GuruRppController::class, 'trash'])->name('trash');
        Route::post('/sampah/{rpp}/pulihkan', [GuruRppController::class, 'restore'])->name('restore');
        Route::get('/{rpp}', [GuruRppController::class, 'show'])->name('show');
        Route::post('/{rpp}/promes', [GuruRppController::class, 'linkPromes'])->name('link-promes');
        Route::get('/{rpp}/edit', [GuruRppController::class, 'edit'])->name('edit');
        Route::put('/{rpp}', [GuruRppController::class, 'update'])->name('update');
        Route::delete('/{rpp}', [GuruRppController::class, 'destroy'])->name('destroy');
        Route::post('/{rpp}/duplikat', [GuruRppController::class, 'duplicate'])->name('duplicate');
        Route::get('/{rpp}/ekspor/{type}', [GuruRppController::class, 'downloadExport'])->middleware(LimitDocumentExports::class)->whereIn('type', ['pdf', 'png', 'docx'])->name('export');
        Route::get('/{rpp}/bagikan/{type}', [GuruRppController::class, 'share'])->middleware(LimitDocumentExports::class)->whereIn('type', ['pdf', 'png', 'docx'])->name('share');
        Route::get('/{rpp}/berkas/{file}', [GuruRppController::class, 'downloadFile'])->name('file');
    });
});

// Score entry also supports management roles, with per-assessment authorization
// enforced by DiniyyahAssessmentSetPolicy in the controller.
Route::middleware(['auth:web', 'role:guru|admin|kabag_diniyyah', RequireOpenGradeInput::class])
    ->prefix('guru/diniyyah-scores')
    ->name('guru.diniyyah-scores.')
    ->group(function () {
        Route::get('/', [GuruDiniyyahScoreController::class, 'index'])->name('index');
    Route::get('/revision-access', [GuruDiniyyahScoreController::class, 'revisionAccess'])->name('revision-access');
        Route::get('/{assessmentSet}', [GuruDiniyyahScoreController::class, 'edit'])->name('edit');
        Route::put('/{assessmentSet}', [GuruDiniyyahScoreController::class, 'update'])->name('update');
        Route::put('/{assessmentSet}/exam-name', [GuruDiniyyahScoreController::class, 'updateExamName'])->name('exam-name.update');
        Route::put('/{assessmentSet}/autosave', [GuruDiniyyahScoreController::class, 'autosave'])->name('autosave');
        Route::post('/{assessmentSet}/components', [GuruDiniyyahScoreController::class, 'addComponent'])->name('components.store');
        Route::delete('/{assessmentSet}/components/{componentId}', [GuruDiniyyahScoreController::class, 'removeComponent'])->whereNumber('componentId')->name('components.destroy');
    });

Route::get('/rpp/shared/{export}', [GuruRppController::class, 'sharedDownload'])
    ->middleware('signed')
    ->name('rpp.shared-download');

// Laporan pengawasan Tasmi' lintas PJ untuk Kabag Tahfidz dan admin.
Route::middleware('auth:admin')->prefix('admin/tasmi-report')->name('admin.tasmi-report.')->group(function () {
    Route::post('/piagam', [ManagementTasmiReportController::class, 'certificates'])->middleware(LimitDocumentExports::class)->name('certificates');
    Route::get('/', [ManagementTasmiReportController::class, 'index'])->name('index');
    Route::get('/export/{format}', [ManagementTasmiReportController::class, 'export'])->middleware(LimitDocumentExports::class)
        ->whereIn('format', ['xlsx', 'pdf'])
        ->name('export');
    Route::get('/{tasmi_record}', [ManagementTasmiReportController::class, 'show'])->name('show');
});

Route::middleware(['auth:admin', 'role:admin'])->prefix('admin/class-attendance-reports')->name('admin.class-attendance-report.')->group(function () {
    Route::get('/preview', [ClassAttendanceReportController::class, 'preview'])->name('preview');
    Route::get('/export/{format}', [ClassAttendanceReportController::class, 'export'])->middleware(LimitDocumentExports::class)
        ->whereIn('format', ['xlsx', 'pdf'])->name('export');
});

Route::middleware(['auth:admin', 'role:admin'])->prefix('admin/peringkat-kelas')->name('admin.class-rankings.')->group(function () {
    Route::get('/', [AdminClassRankingController::class, 'index'])->name('index');
    Route::get('/export/{format}', [AdminClassRankingController::class, 'export'])->middleware(LimitDocumentExports::class)->whereIn('format', ['xlsx', 'pdf'])->name('export');
});

Route::middleware(['auth:admin', 'role:admin'])->prefix('admin/kelengkapan-nilai')->name('admin.class-grade-readiness.')->group(function (): void {
    Route::get('/', [ClassGradeReadinessController::class, 'index'])->name('index');
    Route::get('/{classroom}/unduh/{format}', [ClassGradeReadinessController::class, 'export'])->middleware(LimitDocumentExports::class)->whereIn('format', ['pdf', 'jpg'])->name('export');
});

Route::middleware(['auth:admin', 'role:admin'])->prefix('admin/mapel-rapor')->name('admin.report-card-subjects.')->group(function () {
    Route::get('/', [ReportCardSubjectSettingsController::class, 'index'])->name('index');
    Route::put('/periode/{term}/urutan', [ReportCardSubjectSettingsController::class, 'updateOrder'])->name('order');
    Route::put('/{classroom}', [ReportCardSubjectSettingsController::class, 'update'])->name('update');
});

Route::middleware(['auth:admin', 'role:admin'])->prefix('admin/leger-diniyyah')->name('admin.ledger-revisions.')->group(function () {
    Route::get('/', [LedgerRevisionController::class, 'index'])->name('index');
    Route::post('/{snapshot}', [LedgerRevisionController::class, 'store'])->name('store');
});

Route::middleware(['auth:admin', 'role:admin'])->prefix('admin/akses-input-nilai')->name('admin.grade-input-access.')->group(function () {
    Route::get('/', [GradeInputAccessController::class, 'index'])->name('index');
    Route::put('/', [GradeInputAccessController::class, 'update'])->name('update');
});

Route::middleware(['auth:web', 'role:guru'])->prefix('attendance-reports')->name('class-attendance-report.')->group(function () {
    Route::get('/preview', [ClassAttendanceReportController::class, 'preview'])->name('preview');
    Route::get('/export/{format}', [ClassAttendanceReportController::class, 'export'])->middleware(LimitDocumentExports::class)
        ->whereIn('format', ['xlsx', 'pdf'])->name('export');
});

Route::middleware('auth:web')->prefix('attendance')->name('attendance.')->group(function () {
    Route::get('/', [AttendanceController::class, 'index'])->name('index');
    Route::get('/{classroomTerm}', [AttendanceController::class, 'edit'])->name('edit');
    Route::put('/{classroomTerm}', [AttendanceController::class, 'update'])->name('update');
    Route::put('/{classroomTerm}/single', [AttendanceController::class, 'updateSingle'])->name('update-single');
});

Route::middleware('auth:web')->prefix('diniyyah')->name('diniyyah.')->group(function () {
    Route::get('/monitoring', [DiniyyahMonitoringController::class, 'index'])->name('monitoring.index');
    Route::post('/assessment-sets/{assessmentSet}/approve', [DiniyyahMonitoringController::class, 'approve'])->name('assessment-sets.approve');
    Route::post('/assessment-sets/{assessmentSet}/revision', [DiniyyahMonitoringController::class, 'requestRevision'])->name('assessment-sets.revision');
    Route::get('/ledger', [DiniyyahLedgerController::class, 'index'])->name('ledger.index');
    Route::post('/ledger/generate/{classroomTerm}', [DiniyyahLedgerController::class, 'generate'])->name('ledger.generate');
    Route::post('/ledger/seal-diniyyah/{classroomTerm}', [DiniyyahLedgerController::class, 'sealDiniyyah'])->name('ledger.seal-diniyyah');
    Route::get('/ledger/exports/{exportRequest}', [DiniyyahLedgerController::class, 'downloadExport'])->name('ledger.download');
    Route::get('/ledger/{snapshot}', [DiniyyahLedgerController::class, 'show'])->name('ledger.show');
    Route::get('/ledger/{snapshot}/changes', [DiniyyahLedgerController::class, 'changes'])->name('ledger.changes');
    Route::put('/ledger/{snapshot}/juz', [DiniyyahLedgerController::class, 'correctJuz'])->name('ledger.juz');
    Route::post('/ledger/{snapshot}/lock', [DiniyyahLedgerController::class, 'finalize'])->name('ledger.lock');
    Route::get('/ledger/{snapshot}/export-excel', [DiniyyahLedgerController::class, 'exportExcel'])->middleware(LimitDocumentExports::class)->name('ledger.export-excel');
    Route::get('/ledger/{snapshot}/export-pdf', [DiniyyahLedgerController::class, 'exportPdf'])->middleware(LimitDocumentExports::class)->name('ledger.export-pdf');
});

// Ekspor lengkap seluruh jurnal diniyyah (reguler + pengganti) untuk admin/kabag/kepala_sekolah.
Route::middleware('auth:admin')->prefix('admin/diniyyah-journals')->name('admin.diniyyah-journals.')->group(function () {
    Route::get('/report', [DiniyyahJournalReportController::class, 'management'])->name('report');
    Route::get('/export', [DiniyyahJournalExportController::class, 'export'])->middleware(LimitDocumentExports::class)->name('export');
});

// Export CSV rekap JP per guru diniyyah (asli/pengganti/tafsir) untuk admin/kabag/kepala_sekolah.
Route::middleware('auth:admin')->prefix('admin/rekap-jurnal-guru')->name('admin.rekap-jurnal-guru.')->group(function () {
    Route::get('/export', RekapJurnalGuruExportController::class)->name('export');
});

Route::middleware('auth:admin')->prefix('admin/rekap-jp-bulanan')->name('admin.monthly-jp-recap.')->group(function () {
    Route::get('/', [AdminMonthlyJpReportController::class, 'index'])->name('index');
    Route::get('/export/{format}', [AdminMonthlyJpReportController::class, 'export'])->middleware(LimitDocumentExports::class)->whereIn('format', ['xlsx', 'pdf'])->name('export');
    Route::post('/tafsir-normalizations', [AdminMonthlyJpReportController::class, 'normalizeTafsir'])->name('tafsir-normalizations.store');
    Route::post('/tafsir-normalizations/revert', [AdminMonthlyJpReportController::class, 'revertTafsirNormalization'])->name('tafsir-normalizations.revert');
});

Route::middleware(['auth:admin', 'role:admin'])->prefix('admin/arsip-rapor/{reportCard}')->group(function () {
    Route::get('revisi', [\App\Http\Controllers\ArchiveCorrectionController::class, 'edit'])->name('admin.archive.edit');
    Route::put('revisi', [\App\Http\Controllers\ArchiveCorrectionController::class, 'update'])->name('admin.archive.update');
});

Route::get('/admin/arsip-rapor/{reportCard}/cetak', [ReportCardController::class, 'print'])
    ->middleware(['auth:admin', 'role:admin|kabag_diniyyah|kepala_sekolah'])->name('admin.archive.print');

// Rekap yang siap dibagikan untuk mengingatkan guru dengan jurnal KBM kosong.
Route::middleware('auth:admin')->prefix('admin/pengingat-jurnal')->name('admin.journal-reminders.')->group(function () {
    Route::get('/', [JournalReminderReportController::class, 'index'])->name('index');
    Route::put('/notification-setting', [JournalReminderReportController::class, 'updateNotificationSetting'])->name('setting.update');
    Route::get('/export/{format}', [JournalReminderReportController::class, 'export'])->middleware(LimitDocumentExports::class)
        ->whereIn('format', ['pdf', 'png', 'jpg'])
        ->name('export');
});

Route::middleware('auth:web')->group(function () {
    Route::get('/report-cards', [ReportCardController::class, 'index'])->name('report-cards.index');
    Route::get('/report-cards/ledger/{snapshot}', [ReportCardController::class, 'classroom'])->name('report-cards.classroom');
    Route::get('/report-cards/ledger/{snapshot}/print', [ReportCardController::class, 'printClass'])->name('report-cards.classroom.print');
    Route::get('/report-cards/ledger/{snapshot}/labels', [ReportCardController::class, 'downloadLabels'])->middleware(LimitDocumentExports::class)->name('report-cards.classroom.labels');
    Route::get('/report-cards/ledger/{snapshot}/pdf', [ReportCardController::class, 'downloadClassPdf'])->middleware(LimitDocumentExports::class)->name('report-cards.classroom.pdf');
    Route::put('/report-cards/{reportCard}/print-options', [ReportCardController::class, 'savePrintOptions'])->name('report-cards.print-options');
    Route::post('/report-cards/generate/{snapshot}', [ReportCardController::class, 'generate'])->name('report-cards.generate');
    Route::post('/report-cards/ledger/{snapshot}/lock', [ReportCardController::class, 'lockFromLedgerSnapshot'])->name('report-cards.ledger.lock');
    Route::post('/report-cards/ledger/{snapshot}/publish', [ReportCardController::class, 'publishFromLedgerSnapshot'])->name('report-cards.ledger.publish');
    Route::get('/report-cards/{reportCard}/print', [ReportCardController::class, 'print'])->name('report-cards.print');
    Route::get('/report-cards/{reportCard}/download-pdf', [ReportCardController::class, 'downloadPdf'])->middleware(LimitDocumentExports::class)->name('report-cards.download-pdf');
    Route::post('/report-cards/{reportCard}/generate-pdf', [ReportCardController::class, 'generatePdf'])->middleware(LimitDocumentExports::class)->name('report-cards.generate-pdf');
    Route::get('/report-cards/{reportCard}', [ReportCardController::class, 'show'])->name('report-cards.show');
    Route::get('/wali', [GuardianDashboardController::class, 'index'])->middleware('role:wali_santri')->name('wali.dashboard');
    Route::get('/wali/calendar', [SchoolCalendarController::class, 'guardian'])->middleware('role:wali_santri')->name('wali.calendar');
    Route::get('/wali/tahfidz', [GuardianTahfidzController::class, 'index'])->middleware('role:wali_santri')->name('wali.tahfidz');
    // These "wali kelas" views are teacher workspaces; guardian-facing portal
    // pages below remain restricted to wali_santri accounts.
    Route::get('/wali/diniyyah-journals', [WaliClassJournalMonitoringController::class, 'index'])->middleware('role:guru')->name('wali.diniyyah-journals.index');
    Route::get('/wali/diniyyah-journals/export-pdf', [WaliClassJournalMonitoringController::class, 'exportPdf'])->middleware('role:guru')->middleware(LimitDocumentExports::class)->name('wali.diniyyah-journals.export-pdf');
    Route::get('/wali/diniyyah-journals/export-excel', [WaliClassJournalMonitoringController::class, 'exportExcel'])->middleware('role:guru')->middleware(LimitDocumentExports::class)->name('wali.diniyyah-journals.export-excel');
    Route::get('/wali/rekap-jp', [WaliJpRecapController::class, 'index'])->middleware('role:guru')->name('wali.jp-recap.index');
    Route::post('/wali/rekap-jp/confirm', [WaliJpRecapController::class, 'confirm'])->middleware('role:guru')->name('wali.jp-recap.confirm');
    Route::get('/wali/rekap-jp/export-pdf', [WaliJpRecapController::class, 'exportPdf'])->middleware('role:guru')->middleware(LimitDocumentExports::class)->name('wali.jp-recap.export-pdf');
    Route::get('/wali/rekap-jp/export-excel', [WaliJpRecapController::class, 'exportExcel'])->middleware('role:guru')->middleware(LimitDocumentExports::class)->name('wali.jp-recap.export-excel');
    Route::post('/wali/events/{event}/response', [GuardianSchoolEventResponseController::class, 'store'])->middleware('role:wali_santri')->name('wali.events.response');
});

Route::get('/school-events/{event}/recap/export', SchoolEventRecapExportController::class)
    ->middleware('auth:admin')
    ->name('school-events.recap.export');
