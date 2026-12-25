param(
    [string]$SitePath = 'C:\laragon\www\wartaradar.local',
    [string]$SiteUrl = 'http://127.0.0.1:8080',
    [string]$LaragonRoot = 'C:\laragon',
    [int]$DbPort = 3306,
    [switch]$Stop
)

# Menjalankan / menghentikan WordPress lokal WartaRadar (MySQL Laragon + PHP built-in server).
# ASCII-only (PowerShell 5.1).

$ErrorActionPreference = 'Stop'
$logDir = Join-Path $env:TEMP 'wartaradar-local'
New-Item -ItemType Directory -Force -Path $logDir | Out-Null

function Find-LaragonBinary {
    param([string]$BinDir, [string]$Relative)
    $dirs = Get-ChildItem -Path $BinDir -Directory -ErrorAction SilentlyContinue | Sort-Object Name -Descending
    foreach ($d in $dirs) {
        $candidate = Join-Path $d.FullName $Relative
        if (Test-Path -LiteralPath $candidate) { return $candidate }
    }
    return $null
}

function Test-TcpPort {
    param([string]$ComputerName, [int]$Port)
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $async = $client.BeginConnect($ComputerName, $Port, $null, $null)
        if ($async.AsyncWaitHandle.WaitOne(500)) {
            $client.EndConnect($async)
            return $true
        }
        return $false
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Get-SiteUrlParts {
    $uri = [System.Uri]$SiteUrl
    return @{ Host = $uri.Host; Port = $uri.Port }
}

function Get-PhpServerProcess {
    $procs = Get-CimInstance Win32_Process -Filter "Name='php.exe'" -ErrorAction SilentlyContinue
    return $procs | Where-Object { $_.CommandLine -and $_.CommandLine -like "*$SitePath*" -and $_.CommandLine -like '*-S*' }
}

$urlParts = Get-SiteUrlParts
$bindHost = if ($urlParts.Host -eq 'localhost') { '127.0.0.1' } else { $urlParts.Host }
$port = $urlParts.Port

if ($Stop) {
    $stopped = 0
    foreach ($proc in @(Get-PhpServerProcess)) {
        Stop-Process -Id $proc.ProcessId -Force -ErrorAction SilentlyContinue
        $stopped++
    }
    if ($stopped -gt 0) { Write-Host "[ok] Server PHP lokal dihentikan ($stopped proses)." }
    else { Write-Host '[info] Tidak ada server PHP lokal yang berjalan untuk site ini.' }
    exit 0
}

$php = Find-LaragonBinary -BinDir (Join-Path $LaragonRoot 'bin\php') -Relative 'php.exe'
$mysqld = Find-LaragonBinary -BinDir (Join-Path $LaragonRoot 'bin\mysql') -Relative 'bin\mysqld.exe'
$mysqlExe = Find-LaragonBinary -BinDir (Join-Path $LaragonRoot 'bin\mysql') -Relative 'bin\mysql.exe'
if (-not $php) { throw "PHP Laragon tidak ditemukan di $LaragonRoot\bin\php" }
if (-not (Test-Path -LiteralPath (Join-Path $SitePath 'wp-settings.php'))) {
    throw "Site lokal belum ada di $SitePath. Jalankan dulu: .\scripts\setup-website-local.ps1"
}

if (-not (Test-TcpPort -ComputerName '127.0.0.1' -Port $DbPort)) {
    if (-not $mysqld -or -not $mysqlExe) { throw 'MySQL Laragon tidak ditemukan.' }
    $mysqlDir = Split-Path -Parent (Split-Path -Parent $mysqlExe)
    $ini = Join-Path $mysqlDir 'my.ini'
    Write-Host '[db] Menjalankan MySQL Laragon...'
    Start-Process -FilePath $mysqld -ArgumentList @("--defaults-file=$ini") -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $logDir 'mysqld-out.log') `
        -RedirectStandardError (Join-Path $logDir 'mysqld-err.log') | Out-Null
    $ready = $false
    for ($i = 0; $i -lt 30; $i++) {
        Start-Sleep -Seconds 1
        if (Test-TcpPort -ComputerName '127.0.0.1' -Port $DbPort) { $ready = $true; break }
    }
    if (-not $ready) { throw "MySQL tidak merespons di port $DbPort." }
}

$existing = @(Get-PhpServerProcess)
if ($existing.Count -gt 0) {
    Write-Host "[info] Server PHP lokal sudah berjalan (PID $($existing[0].ProcessId))."
} else {
    if (Test-TcpPort -ComputerName $bindHost -Port $port) {
        throw "Port $port sudah dipakai proses lain. Hentikan proses itu atau jalankan ulang dengan SiteUrl lain."
    }
    $router = Join-Path $SitePath 'router.php'
    if (-not (Test-Path -LiteralPath $router)) { throw "router.php tidak ada di $SitePath. Jalankan setup-website-local.ps1." }
    Write-Host "[web] Menjalankan PHP built-in server di http://${bindHost}:$port ..."
    Start-Process -FilePath $php -ArgumentList @('-S', "${bindHost}:$port", '-t', $SitePath, $router) -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $logDir 'php-server-out.log') `
        -RedirectStandardError (Join-Path $logDir 'php-server-err.log') | Out-Null
}

$ok = $false
for ($i = 0; $i -lt 20; $i++) {
    Start-Sleep -Milliseconds 500
    try {
        $resp = Invoke-WebRequest -Uri "$SiteUrl/" -UseBasicParsing -TimeoutSec 3 -MaximumRedirection 2
        if ($resp.StatusCode -eq 200) { $ok = $true; break }
    } catch {
        # masih start / redirect
    }
}
if (-not $ok) {
    throw "Site lokal belum merespons di $SiteUrl. Cek log: $logDir\php-server-err.log"
}

Write-Host ''
Write-Host "[ok] WordPress lokal berjalan: $SiteUrl"
Write-Host "     wp-admin : $SiteUrl/wp-admin/ (localadmin / local123)"
Write-Host "     Log PHP  : $logDir\php-server-err.log"
Write-Host '     Hentikan : .\scripts\start-website-local.ps1 -Stop'
