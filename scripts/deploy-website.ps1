#requires -Version 5.1
<#
.SYNOPSIS
  Paket & deploy source website WartaRadar (plugin custom + tema) ke hosting.

.DESCRIPTION
  Alur:
    1. Validasi source: PHP lint (butuh PHP di PATH atau Laragon) dan file wajib.
    2. Buat paket zip di releases/website/wartaradar-website-<timestamp>.zip
       berisi plugins/ (7 plugin custom) dan themes/wartaradar/.
    3. Tulis manifest .json (sha256, ukuran, jumlah file, commit git).
    4. Jika -Deploy: upload zip via scp (OpenSSH) ke RemoteContentDir di server,
       lalu ekstrak dengan unzip dan hapus zip di server.

  Tanpa -Deploy script hanya membuat paket (aman, tidak menyentuh server).
  Kredensial SSH tidak disimpan di repo: gunakan SSH key (-IdentityFile) atau
  masukkan password saat scp/ssh meminta (interaktif).

.PARAMETER Deploy
  Upload paket ke server via scp lalu ekstrak via ssh. Tanpa switch ini hanya paket.

.PARAMETER SshHost
  Host SSH/SFTP Hostinger (atau env WARTARADAR_SSH_HOST).

.PARAMETER SshPort
  Port SSH (default Hostinger 65002).

.PARAMETER SshUser
  Username SSH (atau env WARTARADAR_SSH_USER).

.PARAMETER RemoteContentDir
  Path absolut wp-content di server, mis.
  /home/u161351316/domains/staging.wartaradar.com/public_html/wp-content
  (atau env WARTARADAR_REMOTE_WP_CONTENT).

.PARAMETER IdentityFile
  Path private key SSH (opsional).

.PARAMETER SkipLint
  Lewati PHP lint (tidak disarankan).

.EXAMPLE
  .\scripts\deploy-website.ps1

.EXAMPLE
  .\scripts\deploy-website.ps1 -Deploy -SshHost 1.2.3.4 -SshUser u161351316 `
    -RemoteContentDir /home/u161351316/domains/staging.wartaradar.com/public_html/wp-content
#>
param(
    [switch]$Deploy,
    [string]$SshHost = $env:WARTARADAR_SSH_HOST,
    [int]$SshPort = 65002,
    [string]$SshUser = $env:WARTARADAR_SSH_USER,
    [string]$RemoteContentDir = $env:WARTARADAR_REMOTE_WP_CONTENT,
    [string]$IdentityFile = '',
    [switch]$SkipLint
)

# ASCII-only (PowerShell 5.1). Paths dibangun dengan Join-Parts agar jalan di Windows & Linux.
$ErrorActionPreference = 'Stop'

function Join-Parts {
    param([string]$Base, [string]$Rest)
    $p = $Base
    foreach ($part in ($Rest -split '\\')) { $p = Join-Path $p $part }
    return $p
}

$Root        = Split-Path -Parent $PSScriptRoot
$ContentDir  = Join-Parts $Root 'projects\website\wp-content'
$PluginsDir  = Join-Parts $ContentDir 'plugins'
$ThemeDir    = Join-Parts $ContentDir 'themes\wartaradar'
$ReleasesDir = Join-Parts $Root 'releases\website'
$Stamp       = Get-Date -Format 'yyyyMMdd-HHmmss'
$ZipName     = "wartaradar-website-$Stamp.zip"
$ZipPath     = Join-Path $ReleasesDir $ZipName
$ManifestPath = Join-Path $ReleasesDir ($ZipName -replace '\.zip$', '.json')

function Find-PhpBinary {
    $cmd = Get-Command 'php' -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    $laragon = 'C:\laragon\bin\php'
    if (Test-Path -LiteralPath $laragon) {
        $dirs = Get-ChildItem -LiteralPath $laragon -Directory | Sort-Object Name -Descending
        foreach ($d in $dirs) {
            $candidate = Join-Path $d.FullName 'php.exe'
            if (Test-Path -LiteralPath $candidate) { return $candidate }
        }
    }
    return $null
}

function Assert-SafeValue {
    param([string]$Value, [string]$Pattern, [string]$Label)
    if ([string]::IsNullOrWhiteSpace($Value)) {
        throw "Parameter $Label wajib diisi untuk -Deploy (atau set environment variabelnya)."
    }
    if ($Value -notmatch $Pattern) {
        throw "Nilai $Label tidak valid: $Value"
    }
}

if (-not (Test-Path -LiteralPath $PluginsDir)) { throw "Folder plugin tidak ditemukan: $PluginsDir" }
if (-not (Test-Path -LiteralPath $ThemeDir))   { throw "Folder tema tidak ditemukan: $ThemeDir" }

$required = @(
    (Join-Parts $PluginsDir 'wartaradar-media-app\wartaradar-media-app.php'),
    (Join-Parts $ThemeDir 'style.css'),
    (Join-Parts $ThemeDir 'functions.php')
)
foreach ($req in $required) {
    if (-not (Test-Path -LiteralPath $req)) { throw "File wajib tidak ditemukan: $req" }
}

# --- 1. Kumpulkan file source (hanya plugin custom + tema wartaradar) ---
$ContentFull = (Resolve-Path -LiteralPath $ContentDir).Path
if ($ContentFull.EndsWith('\') -or $ContentFull.EndsWith('/')) {
    $ContentFull = $ContentFull.Substring(0, $ContentFull.Length - 1)
}
$sourceFiles = @()
foreach ($base in @($PluginsDir, $ThemeDir)) {
    $baseFull = (Resolve-Path -LiteralPath $base).Path
    $items = Get-ChildItem -LiteralPath $baseFull -Recurse -File -Force |
        Where-Object { $_.Name -ne '.DS_Store' -and $_.Name -ne 'Thumbs.db' }
    $sourceFiles += $items
}
$plugins = @(Get-ChildItem -LiteralPath $PluginsDir -Directory | Sort-Object Name | ForEach-Object { $_.Name })
if ($plugins.Count -eq 0) { throw 'Tidak ada plugin custom yang akan dipaketkan.' }

# --- 2. PHP lint ---
if (-not $SkipLint) {
    $php = Find-PhpBinary
    if (-not $php) {
        throw 'PHP tidak ditemukan (PATH / C:\laragon\bin\php). Jalankan dengan -SkipLint untuk melewati lint.'
    }
    $phpFiles = @($sourceFiles | Where-Object { $_.Extension -eq '.php' })
    $errors = @()
    foreach ($f in $phpFiles) {
        $out = & $php -l $f.FullName 2>&1
        if ($LASTEXITCODE -ne 0) {
            $errors += ($f.FullName + ': ' + (($out | Out-String).Trim()))
        }
    }
    if ($errors.Count -gt 0) {
        $errors | Select-Object -First 10 | ForEach-Object { Write-Host $_ }
        throw "PHP lint gagal pada $($errors.Count) file."
    }
    Write-Host "[lint] $($phpFiles.Count) file PHP OK."
}

# --- 3. Buat paket zip ---
New-Item -ItemType Directory -Force -Path $ReleasesDir | Out-Null
if (Test-Path -LiteralPath $ZipPath) { Remove-Item -LiteralPath $ZipPath -Force }

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$written = 0
$zip = [System.IO.Compression.ZipFile]::Open($ZipPath, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    foreach ($f in $sourceFiles) {
        $rel = $f.FullName.Substring($ContentFull.Length + 1).Replace('\', '/')
        [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $zip, $f.FullName, $rel, [System.IO.Compression.CompressionLevel]::Optimal) | Out-Null
        $written++
    }
} finally {
    $zip.Dispose()
}

# Verifikasi jumlah entri zip.
$checkZip = [System.IO.Compression.ZipFile]::OpenRead($ZipPath)
try {
    $entries = $checkZip.Entries.Count
} finally {
    $checkZip.Dispose()
}
if ($entries -ne $written) { throw "Jumlah entri zip ($entries) tidak sama dengan file ($written)." }

$hash = (Get-FileHash -LiteralPath $ZipPath -Algorithm SHA256).Hash.ToLower()
$size = (Get-Item -LiteralPath $ZipPath).Length
$commit = ''
$gitOut = & git -C $Root rev-parse --short HEAD 2>$null
if ($LASTEXITCODE -eq 0 -and $gitOut) { $commit = ($gitOut | Select-Object -First 1).Trim() }

$manifest = [ordered]@{
    package   = 'wartaradar-website'
    file      = $ZipName
    sha256    = $hash
    size_bytes = $size
    files     = $written
    plugins   = $plugins
    theme     = 'wartaradar'
    commit    = $commit
    created_at = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
}
$json = $manifest | ConvertTo-Json -Depth 5
$utf8 = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($ManifestPath, $json + "`n", $utf8)

Write-Host "[paket] $ZipPath"
Write-Host "[paket] $written file, $([math]::Round($size / 1KB, 1)) KB, sha256 $hash"
Write-Host "[paket] manifest: $ManifestPath"

if (-not $Deploy) {
    Write-Host '[info] Mode paket saja. Tambahkan -Deploy untuk upload & ekstrak ke server.'
    exit 0
}

# --- 4. Deploy via scp + ssh (OpenSSH) ---
Assert-SafeValue -Value $SshHost -Pattern '^[A-Za-z0-9.:-]+$' -Label 'SshHost'
Assert-SafeValue -Value $SshUser -Pattern '^[A-Za-z0-9._-]+$' -Label 'SshUser'
$RemoteContentDir = $RemoteContentDir.TrimEnd('/')
Assert-SafeValue -Value $RemoteContentDir -Pattern '^/[A-Za-z0-9._/-]+$' -Label 'RemoteContentDir'
if ($RemoteContentDir -match '(^|/)\.\.(/|$)') { throw 'RemoteContentDir tidak boleh mengandung "..".' }
if ($IdentityFile -and -not (Test-Path -LiteralPath $IdentityFile)) {
    throw "IdentityFile tidak ditemukan: $IdentityFile"
}

$scp = (Get-Command 'scp.exe' -ErrorAction SilentlyContinue | Select-Object -First 1).Source
if (-not $scp) { $scp = (Get-Command 'scp' -ErrorAction SilentlyContinue | Select-Object -First 1).Source }
$ssh = (Get-Command 'ssh.exe' -ErrorAction SilentlyContinue | Select-Object -First 1).Source
if (-not $ssh) { $ssh = (Get-Command 'ssh' -ErrorAction SilentlyContinue | Select-Object -First 1).Source }
if (-not $scp -or -not $ssh) { throw 'OpenSSH scp/ssh tidak ditemukan di PATH.' }

$remoteTarget = "${SshUser}@${SshHost}:${RemoteContentDir}/${ZipName}"
$scpArgs = @('-P', "$SshPort", '-o', 'ConnectTimeout=20')
$sshArgs = @('-p', "$SshPort", '-o', 'ConnectTimeout=20')
if ($IdentityFile) {
    $scpArgs += @('-i', $IdentityFile)
    $sshArgs += @('-i', $IdentityFile)
}

Write-Host "[deploy] Upload paket ke ${SshUser}@${SshHost}:${RemoteContentDir}/ ..."
$scpArgs += @($ZipPath, $remoteTarget)
& $scp @scpArgs
if ($LASTEXITCODE -ne 0) { throw "Upload scp gagal (exit $LASTEXITCODE)." }

Write-Host '[deploy] Ekstrak paket di server ...'
$remoteCmd = "cd '$RemoteContentDir' && unzip -oq '$ZipName' && rm -f '$ZipName'"
$sshArgs += @("${SshUser}@${SshHost}", $remoteCmd)
& $ssh @sshArgs
if ($LASTEXITCODE -ne 0) {
    throw "Ekstrak via ssh gagal (exit $LASTEXITCODE). Zip mungkin masih berada di $RemoteContentDir/$ZipName."
}

Write-Host "[deploy] Selesai: $ZipName diekstrak ke $RemoteContentDir"
Write-Host '[deploy] Cek halaman staging & bersihkan cache (LiteSpeed/hPanel) bila perlu.'
