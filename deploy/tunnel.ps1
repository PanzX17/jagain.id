# Membuka jagain.id dari laptop ke internet lewat Cloudflare quick tunnel.
#   Mulai : powershell -ExecutionPolicy Bypass -File deploy\tunnel.ps1
#   Henti : powershell -ExecutionPolicy Bypass -File deploy\tunnel.ps1 -Stop
param([switch]$Stop)
$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$work = Join-Path $env:LOCALAPPDATA 'jagain-tunnel'
$exe = Join-Path $work 'cloudflared.exe'
$pidFile = Join-Path $work 'pids.txt'
New-Item -ItemType Directory -Force $work | Out-Null

function Stop-Jagain {
    if (-not (Test-Path $pidFile)) { return }
    foreach ($line in Get-Content $pidFile) {
        $id, $name = $line -split ' '
        # nama dicocokkan supaya PID yang sudah dipakai program lain tidak ikut dimatikan
        Get-Process -Id $id -ErrorAction SilentlyContinue | Where-Object ProcessName -eq $name | Stop-Process -Force
    }
    Remove-Item $pidFile
}

function Start-Part($log, $file, $arguments, $dir) {
    $p = Start-Process -FilePath $file -ArgumentList $arguments -WorkingDirectory $dir -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $work "$log.out.log") -RedirectStandardError (Join-Path $work "$log.err.log")
    Add-Content $pidFile "$($p.Id) $($p.ProcessName)"
}

function New-Secret($bytes) {
    $b = New-Object byte[] $bytes
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b)
    -join ($b | ForEach-Object { $_.ToString('x2') })
}

Stop-Jagain
if ($Stop) { 'Tunnel dan server dihentikan.'; return }

if (-not (Test-Path $exe)) { throw "cloudflared.exe belum ada di $work" }
if (Test-Path (Join-Path $root 'bootstrap\cache\config.php')) { throw 'Jalankan dulu: php artisan config:clear' }
if (Test-Path (Join-Path $root 'public\hot')) { throw 'Matikan npm run dev dulu (public\hot masih ada).' }
if (-not (Test-Path (Join-Path $root 'public\build\manifest.json'))) { throw 'Jalankan dulu: npm run build' }
$php = (Get-Command php).Source
$python = (Get-Command python).Source

# Login admin dan API key dibuat sekali, disimpan di luar proyek
$secretFile = Join-Path $work 'login.txt'
if (-not (Test-Path $secretFile)) {
    @('ADMIN_EMAIL=admin@jagain.id', "ADMIN_PASSWORD=$(New-Secret 10)", "WAF_API_KEY=$(New-Secret 32)") | Set-Content $secretFile -Encoding ascii
}
foreach ($line in Get-Content $secretFile) {
    $k, $v = $line -split '=', 2
    Set-Item "env:$k" $v
}

# FastAPI: pakai yang sudah jalan, atau nyalakan
try { Invoke-RestMethod 'http://127.0.0.1:5000/health' -TimeoutSec 3 | Out-Null }
catch { Start-Part 'ai' $python '-m uvicorn backend.main:app --host 127.0.0.1 --port 5000' $root }

Remove-Item (Join-Path $work 'tunnel.*.log') -ErrorAction SilentlyContinue
Start-Part 'tunnel' $exe 'tunnel --no-autoupdate --url http://127.0.0.1:8010' $work
$url = $null
for ($i = 0; $i -lt 60 -and -not $url; $i++) {
    Start-Sleep -Seconds 1
    $m = Select-String -Path (Join-Path $work 'tunnel.err.log') -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' -ErrorAction SilentlyContinue
    if ($m) { $url = $m[0].Matches[0].Value }
}
if (-not $url) { Stop-Jagain; throw "Tunnel gagal. Lihat $work\tunnel.err.log" }

# Variabel lingkungan ini menimpa .env hanya untuk proses publik; .env lokal tidak diubah
$db = Join-Path $work 'public.sqlite'
if (-not (Test-Path $db)) { New-Item -ItemType File $db | Out-Null }
$env:APP_ENV = 'production'
$env:APP_DEBUG = 'false'
$env:APP_URL = $url
$env:TRUST_PROXIES = 'true'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $db
$env:DB_URL = ''
$env:SESSION_SECURE_COOKIE = 'true'

Push-Location $root
try {
    & $php artisan migrate --force | Out-Null
    if ($LASTEXITCODE) { throw 'Migrasi database gagal.' }
    & $php artisan jagain:admin
} finally { Pop-Location }

$router = Join-Path $root 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
Start-Part 'web' $php "-S 127.0.0.1:8010 `"$router`"" (Join-Path $root 'public')
Start-Part 'queue' $php 'artisan queue:work --tries=1 --sleep=5' $root

Set-Content (Join-Path $work 'url.txt') $url -Encoding ascii
"Alamat publik : $url"
"Login admin   : $secretFile"
