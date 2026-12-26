<?php

// CLI-only, invoked in a disposable release tree by staging-drill.ps1.
use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Student;
use App\Models\TahfidzReportEntry;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TahfidzReportSources;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

function ensureStage(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

ensureStage(PHP_SAPI === 'cli' && getenv('APP_ENV') === 'staging', 'Staging CLI only');
$run = realpath(getenv('DRILL_ROOT'));
$release = file_get_contents($run.'/active');
ensureStage(in_array($release, ['baseline', 'candidate'], true), 'Unknown release');
$root = realpath(dirname($run).'/'.$release);
ensureStage($root && $root === getcwd() && ! file_exists('.env') && ! file_exists('bootstrap/cache/config.php'), 'Unexpected source tree');
$db = getenv('DB_DATABASE');
ensureStage(in_array($db, ['drill_source', 'drill_restore'], true) && getenv('DB_HOST') === '127.0.0.1', 'Unexpected target');
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($run.'/'.$db);
$app->make(Kernel::class)->bootstrap();
Http::preventStrayRequests();
ensureStage(config('database.default') === 'pgsql' && ! config('database.connections.pgsql.url')
    && config('database.connections.pgsql.host') === '127.0.0.1'
    && config('database.connections.pgsql.database') === $db
    && config('database.connections.pgsql.username') === 'drill_owner'
    && config('filesystems.default') === 'local' && config('cache.default') === 'array'
    && config('session.driver') === 'array' && config('queue.default') === 'sync', 'Unsafe configuration');
$identity = DB::selectOne('select current_database() as db, current_user as owner, current_setting(\'data_directory\') as dir');
ensureStage($identity->db === $db && $identity->owner === 'drill_owner'
    && realpath($identity->dir) === realpath($run.'/cluster'), 'Unexpected PostgreSQL instance');
config(['filesystems.disks.drill' => ['driver' => 'local', 'root' => $run.'/archive', 'throw' => true],
    'backup.disk' => 'drill', 'backup.prefix' => 'db']);

$action = $argv[1];
$files = storage_path('app/private');
if ($action === 'init') {
    ensureStage($db === 'drill_source' && $release === 'baseline'
        && ! DB::selectOne("select to_regclass('public.migrations') as t")->t, 'Only a new baseline is allowed');
    ensureStage(Artisan::call('migrate', ['--force' => true]) === 0, 'Migration failed');
    Role::firstOrCreate(['name' => 'guru', 'guard_name' => 'web']);
    $user = User::create(['name' => 'Guru Simulasi', 'email' => 'guru@example.invalid', 'password' => bin2hex(random_bytes(32))]);
    $user->assignRole('guru');
    Teacher::create(['user_id' => $user->id, 'name' => 'Guru Simulasi', 'gender' => 'male', 'status' => 'active']);
    $school = School::create(['name' => 'Staging']);
    $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2026/2027']);
    $term = AcademicTerm::create(['academic_year_id' => $year->id, 'name' => 'Ganjil', 'semester' => 'ganjil', 'is_active' => true]);
    $student = Student::create(['name' => 'Santri Simulasi', 'nis' => '00001', 'gender' => 'male', 'status' => 'active']);
    foreach ([1 => 0, 2 => 81.5] as $version => $score) {
        TahfidzReportEntry::create(['academic_term_id' => $term->id, 'student_id' => $student->id, 'version' => $version,
            'uas_score' => $score, 'status' => 'draft', 'input_by' => $user->id, 'recorded_by' => $user->id]);
    }
    file_put_contents($files.'/before.bin', random_bytes(4096));
    file_put_contents(storage_path('app/public/staging.txt'), 'Public synthetic attachment');
    file_put_contents($files.'/encrypted.txt', encrypt('staging-only'));
    echo 'migrations='.DB::table('migrations')->count();
} elseif ($action === 'backup') {
    ensureStage($db === 'drill_source' && ! is_dir($run.'/archive/db'), 'Backup target must be new');
    ensureStage(Artisan::call('db:backup') === 0, 'Backup failed');
    echo 'db:backup OK';
} elseif ($action === 'append') {
    ensureStage($db === 'drill_restore' && $release === 'candidate', 'Append only after restore');
    $next = TahfidzReportEntry::where('version', 2)->sole()->replicate();
    $next->version = 3;
    $next->uas_score = 93;
    $next->saveOrFail();
    file_put_contents($files.'/after.bin', random_bytes(2048));
    echo 'new version and upload added';
} elseif ($action === 'manifest') {
    $result = [];
    foreach (DB::select("select tablename from pg_tables where schemaname='public' order by tablename") as $table) {
        $name = $table->tablename;
        ensureStage((bool) preg_match('/^[a-z0-9_]+$/D', $name), 'Unexpected table');
        $rows = DB::select('select to_jsonb(t)::text collate "C" as payload from public."'.$name.'" t order by 1');
        $result[$name] = [count($rows), hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
    }
    $result['sequences'] = DB::select("select sequencename, last_value from pg_sequences where schemaname='public' order by sequencename");
    $result['constraints'] = DB::select("select conrelid::regclass::text as relation, conname, pg_get_constraintdef(oid) as definition from pg_constraint where connamespace = 'public'::regnamespace order by 1,2");
    // PostgreSQL may move an array cast onto the individual varchar literals
    // on restore. Reparse this CHECK on a temporary copy of its column type.
    foreach ($result['constraints'] as $constraint) {
        if ($constraint->relation !== 'academic_terms' || $constraint->conname !== 'academic_terms_tahfidz_report_mode_check') {
            continue;
        }
        $original = $constraint->definition;
        ensureStage(str_starts_with($original, 'CHECK (') && ! str_contains($original, ';'), 'Unexpected CHECK');
        DB::statement('CREATE TEMP TABLE drill_modes AS SELECT tahfidz_report_mode FROM public.academic_terms WITH NO DATA');
        DB::statement('ALTER TABLE pg_temp.drill_modes ADD CONSTRAINT mode_probe '.$original);
        $constraint->definition = DB::selectOne("select pg_get_constraintdef(oid) as canonical from pg_constraint where conrelid='pg_temp.drill_modes'::regclass and conname='mode_probe'")->canonical;
        DB::statement("insert into pg_temp.drill_modes values ('halaqah'), ('teacher_selection')");
        try {
            DB::statement("insert into pg_temp.drill_modes values ('invalid_mode')");
            throw new RuntimeException('Invalid mode was accepted');
        } catch (Illuminate\Database\QueryException $e) {
            ensureStage($e->getCode() === '23514', 'Unexpected rejection reason');
        }
        file_put_contents($run.'/mode-checks.log', $db.' '.$original.' => '.$constraint->definition.PHP_EOL, FILE_APPEND);
    }
    $result['indexes'] = DB::select("select indexdef from pg_indexes where schemaname='public' order by indexname");
    $result['columns'] = DB::select("select table_name,column_name,data_type,is_nullable,column_default from information_schema.columns where table_schema='public' order by table_name,ordinal_position");
    $json = json_encode($result, JSON_THROW_ON_ERROR);
    file_put_contents($run.'/'.$db.'-'.hash('sha256', $json).'.json', $json);
    echo 'tables='.(count($result)-4).' hash='.hash('sha256', $json);
} elseif ($action === 'probe') {
    $version = (int) $argv[2];
    $student = Student::where('nis', '00001')->sole();
    $entry = app(TahfidzReportSources::class)->loadForTerm(AcademicTerm::where('name', 'Ganjil')->sole()->id, collect([$student->id]))['entries']->sole();
    ensureStage($entry->version === $version && (float) $entry->uas_score === ($version === 2 ? 81.5 : 93.0)
        && TahfidzReportEntry::count() === $version && (float) TahfidzReportEntry::where('version', 1)->sole()->uas_score === 0.0, 'History mismatch');
    ensureStage(decrypt(file_get_contents($files.'/encrypted.txt')) === 'staging-only', 'Wrong key');
    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    foreach (['/up', '/login', '/guru/dashboard'] as $uri) {
        if ($uri === '/guru/dashboard') {
            auth('web')->setUser(User::where('email', 'guru@example.invalid')->sole());
            $uri = route('guru.dashboard', [], false);
        }
        $request = Request::create('http://127.0.0.1'.$uri);
        $response = $kernel->handle($request);
        ensureStage($response->getStatusCode() === 200, $uri.' HTTP '.$response->getStatusCode());
        $kernel->terminate($request, $response);
    }
    echo "$release $db v$version health/login/guru OK";
} else {
    throw new RuntimeException('Unsupported operation');
}
