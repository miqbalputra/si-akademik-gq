#requires -Version 7.2
# Invoke via pwsh -NoProfile -File. No existing server, DSN or backup is accepted.
param([Parameter(Mandatory)][string]$LabPath, [Parameter(Mandatory)][string]$PgBin)
$ErrorActionPreference='Stop'
$lab=(Resolve-Path -LiteralPath $LabPath).Path
$bin=(Resolve-Path -LiteralPath $PgBin).Path
if (!(Test-Path "$lab/baseline.tar") -or !(Test-Path "$lab/candidate/public/build/manifest.json")) {throw 'Prepare releases first'}
foreach($release in 'baseline','candidate'){
    $dir=Get-Item "$lab/$release"
    if($dir.LinkType -or (Test-Path "$dir/.env") -or (Test-Path "$dir/bootstrap/cache/config.php")){throw 'Unsafe tree'}
}
$run=Join-Path $lab ("drill-"+[guid]::NewGuid().ToString('N'))
New-Item -Type Directory $run|Out-Null
$env:DRILL_ROOT=$run
Get-ChildItem Env:|Where-Object Name -Match '^(PG|DB_|DATABASE_|APP_|AWS_|BACKUP_|COOLIFY|N8N|REDIS_|S3_|GOOGLE_|MAIL_|RPP_|QUEUE_|SESSION_|CACHE_|GQID_|BROADCAST_|FILESYSTEM_|LARAVEL_|KKM_|ATTENDANCE_|TELESCOPE_|PULSE_|NIGHTWATCH_|VITE_)'|ForEach-Object {[Environment]::SetEnvironmentVariable($_.Name,$null,'Process')}
$env:APP_KEY='base64:'+[Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:CACHE_STORE='array'
$env:SESSION_DRIVER='array'
$env:QUEUE_CONNECTION='sync'
$env:MAIL_MAILER='array'
$env:FILESYSTEM_DISK='local'
$env:BACKUP_DISK='local'
$env:LOG_CHANNEL='single'
$env:RUN_MIGRATIONS='false'
$env:SKIP_MIGRATIONS='true'

$env:APP_ENV='staging'
$env:APP_URL='http://127.0.0.1'
$env:APP_DEBUG='false'
$env:DB_CONNECTION='pgsql'
$env:PGHOST=$env:DB_HOST='127.0.0.1'
$env:PGUSER=$env:DB_USERNAME='drill_owner'
$env:PGPASSWORD=$env:DB_PASSWORD=[Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:PG_DUMP_BINARY=Join-Path $bin 'pg_dump.exe'
$env:PGCONNECT_TIMEOUT='4'
$env:DB_DATABASE='drill_source'
$env:PGDATABASE='postgres'
$env:APP_CONFIG_CACHE="$run/config.php"
$env:APP_ROUTES_CACHE="$run/routes.php"
$env:APP_EVENTS_CACHE="$run/events.php"
$socket=[Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,0)
$socket.Start()
$env:PGPORT=$env:DB_PORT=[string]$socket.LocalEndpoint.Port
$socket.Stop()
$report="$run/results.txt"
function Write-DrillLog([string]$line) {
    Add-Content -LiteralPath $report -Value $line
    Write-Host $line
}
function Invoke-DrillTool([string]$tool) {
    & "$bin/$tool.exe" @args
    if($LASTEXITCODE){throw "$tool failed ($LASTEXITCODE)"}
}
function Set-Release([string]$name) {
    if($name -notin 'baseline','candidate'){throw 'Unknown release'}
    [IO.File]::WriteAllText("$run/next",$name)
    [IO.File]::Move("$run/next","$run/active",$true)
    Write-DrillLog "active=$name"
}
function Invoke-Probe {
    $name=[IO.File]::ReadAllText("$run/active")
    Push-Location "$lab/$name"
    try {
        $lines=& php "$PSScriptRoot/staging-probe.php" @args
        if($LASTEXITCODE){throw "Probe $args failed: $($lines | Select-Object -Last 10)"}
        $line=$lines -join ' '
        $expected=switch ($args[0]) {
            'manifest' { '^tables=[1-9][0-9]* hash=[a-f0-9]{64}$' }
            'backup' { '^db:backup OK$' }
            'init' { '^migrations=[1-9][0-9]*$' }
            'append' { '^new version and upload added$' }
            'probe' { "^$name $env:DB_DATABASE v$($args[1]) health/login/guru OK$" }
            default {throw 'Unknown probe'}
        }
        if($line -notmatch $expected){throw "Unexpected response to $args"}
        Write-DrillLog $line
        return $line
    } finally { Pop-Location }
}
function Get-FileManifest([string]$where) {
    $paths=Get-ChildItem -LiteralPath $where -File -Recurse -Force |Sort-Object FullName
    if(!$paths){throw 'Empty upload volume'}
    return ($paths|ForEach-Object { [IO.Path]::GetRelativePath($where,$_.FullName)+' '+(Get-FileHash -LiteralPath $_.FullName).Hash }) -join ';'
}
foreach($db in 'drill_source','drill_restore'){
    foreach($folder in 'app/private','app/public','framework/cache/data','framework/sessions','framework/views','logs'){
        [IO.Directory]::CreateDirectory("$run/$db/$folder")|Out-Null
    }
}
Write-DrillLog "Isolated staging $run"
$started=$false
try {
    [IO.File]::WriteAllText("$run/init.pass",$env:PGPASSWORD)
    try {
        Invoke-DrillTool initdb -D "$run/cluster" -U drill_owner --auth=scram-sha-256 --encoding=UTF8 --locale=C "--pwfile=$run/init.pass" > "$run/init.log"
    } finally { Remove-Item -LiteralPath "$run/init.pass" }
    Invoke-DrillTool pg_ctl -D "$run/cluster" -l "$run/postgres.log" -o "-h 127.0.0.1 -p $env:PGPORT -c shared_buffers=32MB -c max_connections=15" -w start
    $started=$true
    $actual=Invoke-DrillTool psql -X -At -c 'SHOW data_directory'
    if((Resolve-Path -LiteralPath $actual).Path -ne "$run\cluster"){throw 'Wrong cluster'}
    Invoke-DrillTool createdb drill_source
    Invoke-DrillTool createdb drill_restore
    Set-Release baseline
    Invoke-Probe init|Out-Null
    Invoke-Probe probe 2|Out-Null
    $before=Invoke-Probe manifest
    $source="$run/drill_source/app"
    $target="$run/drill_restore/app"
    $files=Get-FileManifest $source
    Invoke-Probe backup|Out-Null
    $dumps=@(Get-ChildItem "$run/archive/db" -Filter '*.dump' -File -Recurse)
    if($dumps.Count -ne 1){throw 'Expected exactly one backup'}
    $dump=$dumps[0].FullName
    $zip="$run/archive/uploads.zip"
    [IO.Compression.ZipFile]::CreateFromDirectory($source,$zip)
    foreach($file in $dump,$zip){
        $hash=(Get-FileHash -LiteralPath $file).Hash
        [IO.File]::WriteAllText("$file.sha256",$hash)
        Write-DrillLog "SHA256 $([IO.Path]::GetFileName($file)) $hash"
    }
    function Assert-Archive([string]$path,[string]$reference){
        if((Get-FileHash -LiteralPath $path).Hash -ne [IO.File]::ReadAllText("$reference.sha256")){throw 'Archive integrity failure'}
    }
    $broken="$run/truncated.dump"
    [IO.File]::WriteAllBytes($broken, [byte[]](1,2,3))
    try {
        Assert-Archive $broken $dump
        throw 'Damaged archive was not rejected'
    } catch {
        if($_.Exception.Message -ne 'Archive integrity failure'){throw}
        Write-DrillLog 'Rejected damaged archive before restore'
    }
    foreach($file in $dump,$zip){Assert-Archive $file $file}
    Invoke-DrillTool pg_restore --list $dump > "$run/archive-contents.txt"
    Invoke-DrillTool pg_restore --single-transaction --exit-on-error --no-owner --no-acl -d drill_restore $dump
    [IO.Compression.ZipFile]::ExtractToDirectory($zip,$target)
    $env:DB_DATABASE='drill_restore'
    if((Invoke-Probe manifest) -ne $before -or (Get-FileManifest $target) -ne $files){throw 'Restore mismatch'}
    Write-DrillLog 'Restore verified'
    Set-Release candidate
    Invoke-Probe probe 2|Out-Null
    Invoke-Probe append|Out-Null
    Invoke-Probe probe 3|Out-Null
    $updated=Invoke-Probe manifest
    $uploads=Get-FileManifest $target
    if($updated -eq $before -or $files -eq $uploads){throw 'Post-deploy markers missing'}
    Set-Release baseline
    Invoke-Probe probe 3|Out-Null
    if((Invoke-Probe manifest) -ne $updated -or (Get-FileManifest $target) -ne $uploads){throw 'Rollback changed data'}
    Write-DrillLog 'Rollback preserved new score and upload'
    Set-Release candidate
    Invoke-Probe probe 3|Out-Null
    if((Invoke-Probe manifest) -ne $updated -or (Get-FileManifest $target) -ne $uploads){throw 'Redeploy changed data'}
    Write-DrillLog 'Redeploy preserved new score and upload'
    $env:DB_DATABASE='drill_source'
    if((Invoke-Probe manifest) -ne $before -or (Get-FileManifest $source) -ne $files){throw 'Original changed'}
    Write-DrillLog 'Source unchanged'
} finally {
    if($started){Invoke-DrillTool pg_ctl -D "$run/cluster" -m fast -w stop}
}
Write-DrillLog 'PASS - cluster stopped'
