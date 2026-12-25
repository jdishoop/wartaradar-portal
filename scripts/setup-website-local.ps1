param(
    [string]$SitePath = 'C:\laragon\www\wartaradar.local',
    [string]$SiteUrl = 'http://localhost',
    [string]$DbName = 'wartaradar_local',
    [string]$DbUser = 'root',
    [string]$DbPass = '',
    [string]$DbHost = '127.0.0.1',
    [int]$DbPort = 3306,
    [string]$LaragonRoot = 'C:\laragon',
    [string]$BackupDir = 'D:\WARTARADAR\backup website',
    [string]$WordPressZip = '',
    [string]$SqlDump = '',
    [string]$AdminUser = 'localadmin',
    [string]$AdminPass = 'local123',
    [string]$AdminEmail = 'localadmin@wartaradar.local',
    [switch]$ResetDb,
    [switch]$SyncOnly,
    [switch]$WithUploads
)

# Provision WordPress lokal WartaRadar dari backup + source di repo.
# ASCII-only (PowerShell 5.1).

$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $PSScriptRoot
$sourceRoot = Join-Path $repoRoot 'projects\website\wp-content'
$logDir = Join-Path $env:TEMP 'wartaradar-local'
New-Item -ItemType Directory -Force -Path $logDir | Out-Null

function Find-LaragonBinary {
    param([string]$BinDir, [string]$Pattern, [string]$Relative)
    $dirs = Get-ChildItem -Path $BinDir -Directory -ErrorAction SilentlyContinue | Sort-Object Name -Descending
    foreach ($d in $dirs) {
        $candidate = Join-Path $d.FullName $Relative
        if (Test-Path -LiteralPath $candidate) { return $candidate }
    }
    return $null
}

$php = Find-LaragonBinary -BinDir (Join-Path $LaragonRoot 'bin\php') -Pattern 'php-*' -Relative 'php.exe'
$mysql = Find-LaragonBinary -BinDir (Join-Path $LaragonRoot 'bin\mysql') -Pattern 'mysql-*' -Relative 'bin\mysql.exe'
$mysqld = Find-LaragonBinary -BinDir (Join-Path $LaragonRoot 'bin\mysql') -Pattern 'mysql-*' -Relative 'bin\mysqld.exe'
$mysqlDir = if ($mysql) { Split-Path -Parent (Split-Path -Parent $mysql) } else { $null }
$wpCli = Join-Path $LaragonRoot 'bin\wp-cli\wp-cli.phar'

if (-not $php -or -not (Test-Path -LiteralPath $php)) { throw "PHP Laragon tidak ditemukan di $LaragonRoot\bin\php" }
if (-not $mysql -or -not (Test-Path -LiteralPath $mysql)) { throw "mysql.exe Laragon tidak ditemukan di $LaragonRoot\bin\mysql" }
if (-not (Test-Path -LiteralPath $wpCli)) { throw "wp-cli.phar tidak ditemukan di $wpCli" }
if (-not (Test-Path -LiteralPath $sourceRoot)) { throw "Source website tidak ditemukan di $sourceRoot" }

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

function Start-MySqlIfNeeded {
    if (Test-TcpPort -ComputerName $DbHost -Port $DbPort) { return }
    if (-not $mysqld) { throw 'mysqld.exe Laragon tidak ditemukan.' }
    $ini = Join-Path $mysqlDir 'my.ini'
    Write-Host "[db] Menjalankan MySQL Laragon..."
    Start-Process -FilePath $mysqld -ArgumentList @("--defaults-file=$ini") -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $logDir 'mysqld-out.log') `
        -RedirectStandardError (Join-Path $logDir 'mysqld-err.log') | Out-Null
    for ($i = 0; $i -lt 30; $i++) {
        Start-Sleep -Seconds 1
        if (Test-TcpPort -ComputerName $DbHost -Port $DbPort) { return }
    }
    throw "MySQL tidak merespons di $DbHost`:$DbPort. Lihat $logDir\mysqld-err.log"
}

function New-WpSalt {
    param([int]$Length = 64)
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()-_[]{}<>~`+=,.;:/?|'
    $bytes = New-Object byte[] $Length
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $rng.GetBytes($bytes)
    $rng.Dispose()
    $sb = New-Object System.Text.StringBuilder
    foreach ($b in $bytes) { [void]$sb.Append($chars[$b % $chars.Length]) }
    return $sb.ToString()
}

function Write-WpConfig {
    param([string]$Path)
    $cfg = @'
<?php
/**
 * Konfigurasi WordPress lokal WartaRadar.
 * Dibuat otomatis oleh scripts/setup-website-local.ps1 (jangan di-commit).
 */
define( 'DB_NAME', '__DB_NAME__' );
define( 'DB_USER', '__DB_USER__' );
define( 'DB_PASSWORD', '__DB_PASS__' );
define( 'DB_HOST', '__DB_HOST__' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'AUTH_KEY',         '__AUTH_KEY__' );
define( 'SECURE_AUTH_KEY',  '__SECURE_AUTH_KEY__' );
define( 'LOGGED_IN_KEY',    '__LOGGED_IN_KEY__' );
define( 'NONCE_KEY',        '__NONCE_KEY__' );
define( 'AUTH_SALT',        '__AUTH_SALT__' );
define( 'SECURE_AUTH_SALT', '__SECURE_AUTH_SALT__' );
define( 'LOGGED_IN_SALT',   '__LOGGED_IN_SALT__' );
define( 'NONCE_SALT',       '__NONCE_SALT__' );

$table_prefix = 'wp_';

define( 'WP_HOME', '__SITE_URL__' );
define( 'WP_SITEURL', '__SITE_URL__' );
define( 'WP_DEBUG', true );
// false = error PHP masuk ke log server (hindari noise debug_backtrace tema di debug.log).
define( 'WP_DEBUG_LOG', false );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'FS_METHOD', 'direct' );
define( 'DISALLOW_FILE_MODS', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_AUTO_UPDATE_CORE', false );

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
'@

    $dbPassEsc = $DbPass.Replace('\', '\\').Replace("'", "\'")
    $cfg = $cfg.Replace('__DB_NAME__', $DbName)
    $cfg = $cfg.Replace('__DB_USER__', $DbUser)
    $cfg = $cfg.Replace('__DB_PASS__', $dbPassEsc)
    $cfg = $cfg.Replace('__DB_HOST__', $DbHost)
    $cfg = $cfg.Replace('__SITE_URL__', $SiteUrl)
    foreach ($saltName in @('AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT')) {
        $cfg = $cfg.Replace("__${saltName}__", (New-WpSalt))
    }
    Set-Content -LiteralPath $Path -Value $cfg -Encoding ASCII
}

function Invoke-Wp {
    param([string[]]$WpArgs)
    & $php $wpCli --path=$SitePath @WpArgs
    if ($LASTEXITCODE -ne 0) {
        throw "WP-CLI gagal ($LASTEXITCODE): wp $($WpArgs -join ' ')"
    }
}

function Expand-GzipFile {
    param([string]$Path)
    if ($Path -notmatch '\.gz$') { return $Path }
    $outDir = Join-Path $logDir 'sql'
    New-Item -ItemType Directory -Force -Path $outDir | Out-Null
    $outPath = Join-Path $outDir ([System.IO.Path]::GetFileNameWithoutExtension($Path))
    $in = [System.IO.File]::OpenRead($Path)
    try {
        $out = [System.IO.File]::Create($outPath)
        try {
            $gz = New-Object System.IO.Compression.GZipStream($in, [System.IO.Compression.CompressionMode]::Decompress)
            try { $gz.CopyTo($out) } finally { $gz.Dispose() }
        } finally { $out.Dispose() }
    } finally { $in.Dispose() }
    return $outPath
}

function Resolve-SqlDumpPath {
    if ($SqlDump) {
        if (-not (Test-Path -LiteralPath $SqlDump)) { throw "Dump SQL tidak ditemukan: $SqlDump" }
        return (Expand-GzipFile -Path $SqlDump)
    }
    if (-not (Test-Path -LiteralPath $BackupDir)) { throw "Folder backup tidak ditemukan: $BackupDir" }
    $candidate = Get-ChildItem -LiteralPath $BackupDir -File -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -match '\.sql(\.gz)?$' } | Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if (-not $candidate) { throw "Tidak ada file .sql/.sql.gz di $BackupDir" }
    Write-Host "[db] Backup SQL terbaru: $($candidate.Name)"
    return (Expand-GzipFile -Path $candidate.FullName)
}

function Convert-SqlCollation {
    param([string]$Path)
    # Baca sebagai Latin-1 agar byte biner di dump (mis. kolom binary Wordfence) tidak berubah.
    $latin1 = [System.Text.Encoding]::GetEncoding(28591)
    $text = $latin1.GetString([System.IO.File]::ReadAllBytes($Path))
    # MariaDB 11+ UCA1400 collations tidak dikenal MySQL 8.x -> petakan ke UCA 5.2.0.
    $fixed = [regex]::Replace($text, 'utf8mb3_uca1400_[a-z0-9_]+', 'utf8mb3_unicode_520_ci')
    $fixed = [regex]::Replace($fixed, 'utf8mb4_uca1400_[a-z0-9_]+', 'utf8mb4_unicode_520_ci')
    # Tabel Wordfence (log keamanan) berisi data biner yang rusak saat diekspor Hostinger;
    # plugin Wordfence tidak dipakai di lokal, jadi blok tabel wp_wf* dilewati.
    $fixed = [regex]::Replace($fixed, '(?s)--\r?\n-- Table structure for table `wp_wf[^`]*`.*?(?=--\r?\n-- Table structure for table |--\r?\n-- Dumping routines)', '')
    if ($fixed -eq $text) { return $Path }
    $outPath = Join-Path (Split-Path -Parent $Path) ([System.IO.Path]::GetFileNameWithoutExtension($Path) + '.mysql.sql')
    [System.IO.File]::WriteAllBytes($outPath, $latin1.GetBytes($fixed))
    Write-Host "[db] Menyesuaikan dump untuk MySQL (collation + lewati tabel Wordfence): $(Split-Path -Leaf $outPath)"
    return $outPath
}

function Sync-WebsiteSource {
    New-Item -ItemType Directory -Force -Path (Join-Path $SitePath 'wp-content\plugins'), (Join-Path $SitePath 'wp-content\themes'), (Join-Path $SitePath 'wp-content\uploads') | Out-Null
    $dirs = @('plugins', 'themes')
    foreach ($kind in $dirs) {
        $src = Join-Path $sourceRoot $kind
        $dst = Join-Path $SitePath "wp-content\$kind"
        & robocopy $src $dst /E /NFL /NDL /NJH /NJS /NP | Out-Null
        if ($LASTEXITCODE -ge 8) { throw "robocopy gagal untuk $kind (exit $LASTEXITCODE)" }
    }
    $router = @'
<?php
// Router PHP built-in server untuk WordPress (pretty permalinks).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . urldecode($path);
if ($path !== '/' && is_file($file)) {
    return false;
}
require __DIR__ . '/index.php';
'@
    Set-Content -LiteralPath (Join-Path $SitePath 'router.php') -Value $router -Encoding ASCII
}

function Expand-UploadsFromBackup {
    $uploadsDir = Join-Path $SitePath 'wp-content\uploads'
    New-Item -ItemType Directory -Force -Path $uploadsDir | Out-Null
    $existing = Get-ChildItem -LiteralPath $uploadsDir -Recurse -File -Force -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($existing) {
        Write-Host '[wp] Uploads lokal sudah ada (lewati ekstrak).'
        return
    }
    $tarBackup = Get-ChildItem -LiteralPath $BackupDir -Filter '*.tar.gz' -File -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if (-not $tarBackup) {
        Write-Host '[wp] Arsip .tar.gz tidak ditemukan; uploads dilewati.'
        return
    }
    Write-Host "[wp] Mengekstrak uploads dari $($tarBackup.Name) ..."
    & tar.exe -xf $tarBackup.FullName -C $SitePath --strip-components=4 './domains/wartaradar.com/public_html/wp-content/uploads'
    if ($LASTEXITCODE -ne 0) { throw "Gagal mengekstrak uploads (exit $LASTEXITCODE)" }
    $count = (Get-ChildItem -LiteralPath $uploadsDir -Recurse -File -Force -ErrorAction SilentlyContinue | Measure-Object).Count
    Write-Host "[wp] Uploads diekstrak: $count file."
}

New-Item -ItemType Directory -Force -Path $SitePath | Out-Null

if ($SyncOnly) {
    Sync-WebsiteSource
    if ($WithUploads) { Expand-UploadsFromBackup }
    Write-Host "[ok] Source plugin & tema disinkronkan ke $SitePath"
    exit 0
}

if (-not (Test-Path -LiteralPath (Join-Path $SitePath 'wp-settings.php'))) {
    if ($WordPressZip -and (Test-Path -LiteralPath $WordPressZip)) {
        Write-Host "[wp] Mengekstrak WordPress core ke $SitePath ..."
        & tar.exe -xf $WordPressZip -C $SitePath --strip-components=1
    } else {
        $tarBackup = Get-ChildItem -LiteralPath $BackupDir -Filter '*.tar.gz' -File -ErrorAction SilentlyContinue |
            Sort-Object LastWriteTime -Descending | Select-Object -First 1
        if (-not $tarBackup) { throw "WordPress core belum ada dan zip WordPress tidak ditemukan. Berikan -WordPressZip atau siapkan backup .tar.gz di $BackupDir." }
        Write-Host "[wp] Mengekstrak WordPress core dari $($tarBackup.Name) ..."
        & tar.exe -xf $tarBackup.FullName -C $SitePath --strip-components=4 --exclude '*/wp-content/*' 'domains/wartaradar.com/public_html'
        New-Item -ItemType Directory -Force -Path (Join-Path $SitePath 'wp-content') | Out-Null
    }
    if (-not (Test-Path -LiteralPath (Join-Path $SitePath 'wp-settings.php'))) {
        throw 'Gagal mengekstrak WordPress core.'
    }
}

$wpConfig = Join-Path $SitePath 'wp-config.php'
if (-not (Test-Path -LiteralPath $wpConfig)) {
    Write-Host '[wp] Membuat wp-config.php lokal...'
    Write-WpConfig -Path $wpConfig
}

Sync-WebsiteSource
Write-Host '[wp] Source plugin & tema WartaRadar disalin ke wp-content.'
if ($WithUploads) { Expand-UploadsFromBackup }

Start-MySqlIfNeeded

$SqlDump = Resolve-SqlDumpPath
$SqlDump = Convert-SqlCollation -Path $SqlDump

if ($DbPass) { $env:MYSQL_PWD = $DbPass } else { Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue }
$mysqlArgs = @("--host=$DbHost", "--port=$DbPort", "--user=$DbUser", '--default-character-set=utf8mb4', '--max_allowed_packet=512M')

if ($ResetDb) {
    Write-Host "[db] Menghapus database $DbName ..."
    & $mysql @mysqlArgs -e "DROP DATABASE IF EXISTS $DbName;"
    if ($LASTEXITCODE -ne 0) { throw 'Gagal drop database.' }
}
& $mysql @mysqlArgs -e "CREATE DATABASE IF NOT EXISTS $DbName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;"
if ($LASTEXITCODE -ne 0) { throw 'Gagal membuat database.' }

$tableCount = (& $mysql @mysqlArgs --batch --skip-column-names -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DbName';").Trim()
if ($tableCount -eq '0') {
    Write-Host "[db] Mengimpor dump SQL ($([math]::Round((Get-Item -LiteralPath $SqlDump).Length/1MB,1)) MB) ke $DbName ..."
    $importErr = Join-Path $logDir 'mysql-import-err.log'
    $proc = Start-Process -FilePath $mysql -ArgumentList ($mysqlArgs + @($DbName)) -RedirectStandardInput $SqlDump -RedirectStandardError $importErr -WindowStyle Hidden -Wait -PassThru
    if ($proc.ExitCode -ne 0) {
        $detail = Get-Content -LiteralPath $importErr -ErrorAction SilentlyContinue | Select-Object -Last 10
        throw "Impor SQL gagal (exit $($proc.ExitCode)): $($detail -join ' | ')"
    }
    Write-Host "[db] Impor selesai."
} else {
    Write-Host "[db] Database $DbName sudah berisi $tableCount tabel (lewati impor; pakai -ResetDb untuk impor ulang)."
}

Write-Host "[wp] Mengganti URL produksi dengan $SiteUrl ..."
$escapedSiteUrl = $SiteUrl.Replace('/', '\/')
$replacePairs = @(
    @('https://wartaradar.com', $SiteUrl),
    @('http://wartaradar.com', $SiteUrl),
    @('https:\/\/wartaradar.com', $escapedSiteUrl),
    @('http:\/\/wartaradar.com', $escapedSiteUrl)
)
foreach ($pair in $replacePairs) {
    & $php $wpCli --path=$SitePath search-replace $pair[0] $pair[1] --all-tables --precise --recurse-objects --skip-columns=guid --report-changed-only 2>&1 | ForEach-Object { "  $_" }
    if ($LASTEXITCODE -ne 0) { throw "search-replace gagal untuk $($pair[0])" }
}
Invoke-Wp @('option', 'update', 'home', $SiteUrl)
Invoke-Wp @('option', 'update', 'siteurl', $SiteUrl)
Invoke-Wp @('rewrite', 'flush')

# Pastikan akun admin lokal tersedia untuk login aplikasi & wp-admin.
$prevEap = $ErrorActionPreference
$ErrorActionPreference = 'SilentlyContinue'
& $php $wpCli --path=$SitePath user get $AdminUser --field=ID 2>$null | Out-Null
$userExists = ($LASTEXITCODE -eq 0)
$ErrorActionPreference = $prevEap
if (-not $userExists) {
    Invoke-Wp @('user', 'create', $AdminUser, $AdminEmail, '--role=administrator', "--user_pass=$AdminPass", '--display_name=Local Admin')
} else {
    Invoke-Wp @('user', 'update', $AdminUser, "--user_pass=$AdminPass", '--role=administrator')
}

Write-Host ''
Write-Host '[selesai] WordPress lokal siap.'
Write-Host "  Site path : $SitePath"
Write-Host "  URL       : $SiteUrl"
Write-Host "  wp-admin  : $SiteUrl/wp-admin/"
Write-Host "  Login     : $AdminUser / $AdminPass"
Write-Host "  Database  : $DbName @ $DbHost`:$DbPort (user $DbUser)"
Write-Host "  Jalankan  : .\scripts\start-website-local.ps1"
