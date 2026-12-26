#requires -Version 7.2
# Run as a child PowerShell process. Only a new local directory may be created.
param([Parameter(Mandatory)][string]$LabPath)
$ErrorActionPreference='Stop'
$repo=(Resolve-Path "$PSScriptRoot/../..").Path
$lab=[IO.Path]::GetFullPath($LabPath)
if($lab.StartsWith($repo,[StringComparison]::OrdinalIgnoreCase) -or (Test-Path -LiteralPath $lab)){throw 'Use a new directory outside the repository'}
New-Item -ItemType Directory $lab|Out-Null
Get-ChildItem Env:|Where-Object Name -Match '^(PG|DB_|DATABASE_|APP_|AWS_|BACKUP_|COOLIFY|N8N|REDIS_|S3_|GOOGLE_|MAIL_|RPP_|QUEUE_|SESSION_|CACHE_|GQID_|BROADCAST_|FILESYSTEM_|LARAVEL_|KKM_|ATTENDANCE_|TELESCOPE_|PULSE_|NIGHTWATCH_|VITE_)'|ForEach-Object {[Environment]::SetEnvironmentVariable($_.Name,$null,'Process')}
Set-Location $repo
$items=@('app','bootstrap','config','database/migrations','database/factories','database/seeders','lang','public','resources','routes','tests','artisan','composer.json','composer.lock','package.json','package-lock.json','vite.config.js','.npmrc','phpunit.xml')
git rev-parse HEAD |Set-Content "$lab/baseline-commit.txt"
git archive HEAD --format=tar --output="$lab/baseline.tar" -- @items
if($LASTEXITCODE){throw 'archive'}
foreach($v in 'candidate','baseline'){
  $d=Join-Path $lab $v
  New-Item -Type Directory $d|Out-Null
  if($v -eq 'baseline'){
    tar.exe -xf "$lab/baseline.tar" -C $d
    if($LASTEXITCODE){throw 'baseline'}
  }else{
    foreach($f in (git ls-files --cached --others --exclude-standard -- @items)){
      if($f -match '(^|/)\.env|^bootstrap/cache/|^public/(storage|hot|build/)|\.sqlite' -or !(Test-Path -LiteralPath $f -PathType Leaf)){continue}
      $target=Join-Path $d $f
      [IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($target))|Out-Null
      [IO.File]::Copy((Resolve-Path -LiteralPath $f).Path,$target)
    }
  }
  foreach($folder in 'bootstrap/cache','storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/views','storage/framework/sessions','storage/logs'){[IO.Directory]::CreateDirectory("$d/$folder")|Out-Null}
  if((Test-Path "$d/.env") -or (Test-Path "$d/bootstrap/cache/config.php")){throw 'unsafe'}
  foreach($lock in 'composer.lock','package-lock.json'){
      if((Get-FileHash $lock).Hash -ne (Get-FileHash "$d/$lock").Hash){throw 'Lock files differ. Build dependencies independently.'}
  }
  robocopy vendor "$d/vendor" /E /XJ /MT:8 /R:1 /W:1 /NFL /NDL /NP /NJH /NJS |Out-Null
  if($LASTEXITCODE -ge 8){throw 'vendor'}
  Push-Location $d
  npm.cmd ci --offline --no-audit --no-fund *> "$lab/$v-install.log"
  if($LASTEXITCODE){throw 'Offline dependencies missing. Inspect install log.'}
  npm.cmd run build *> "$lab/$v-build.log"
  if($LASTEXITCODE){throw 'build'}
  Pop-Location
  Write-Output "$v ready"
}
Write-Host "Prepared $lab"
