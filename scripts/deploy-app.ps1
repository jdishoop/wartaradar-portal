#requires -Version 5.1
<#
.SYNOPSIS
  Validasi & deploy rilis APK WartaRadar ke hosting (upload APK + update opsi WordPress).

.DESCRIPTION
  Alur:
    1. Baca manifest releases/app-update.json (atau -Manifest).
    2. Validasi APK lokal: file ada, ukuran & sha256 cocok dengan manifest.
    3. Jika -Deploy:
       - upload APK via scp ke <wp-content>/uploads/wartaradar-app/ di server,
       - verifikasi sha256 file remote,
       - update opsi WordPress lewat wp-cli:
         wartaradar_app_version_name, wartaradar_app_version_code,
         wartaradar_app_apk_url, wartaradar_app_update_notes,
         wartaradar_app_update_mandatory,
       - opsional verifikasi endpoint /app/version via -VerifyUrl.

  Tanpa -Deploy script hanya memvalidasi manifest + APK (aman, tidak menyentuh server).
  Kredensial SSH tidak disimpan di repo: gunakan SSH key (-IdentityFile) atau
  masukkan password saat scp/ssh meminta (interaktif).

.PARAMETER Deploy
  Upload APK & update opsi WordPress di server. Tanpa switch ini hanya validasi.

.PARAMETER Manifest
  Path manifest rilis (default releases/app-update.json).

.PARAMETER ApkUrl
  Override URL APK yang ditulis ke opsi WordPress (mis. untuk staging).

.PARAMETER SshHost
  Host SSH/SFTP Hostinger (atau env WARTARADAR_SSH_HOST).

.PARAMETER SshPort
  Port SSH (default Hostinger 65002).

.PARAMETER SshUser
  Username SSH (atau env WARTARADAR_SSH_USER).

.PARAMETER RemoteContentDir
  Path absolut wp-content di server, mis.
  /home/u161351316/domains/wartaradar.com/public_html/wp-content
  (atau env WARTARADAR_REMOTE_WP_CONTENT).

.PARAMETER IdentityFile
  Path private key SSH (opsional).

.PARAMETER VerifyUrl
  URL endpoint /app/version untuk verifikasi setelah deploy (opsional).

.EXAMPLE
  .\scripts\deploy-app.ps1

.EXAMPLE
  .\scripts\deploy-app.ps1 -Deploy -SshHost 153.92.13.251 -SshUser u161351316 `
    -IdentityFile C:\Users\hp\.ssh\id_ed25519_wartaradar `
    -RemoteContentDir /home/u161351316/domains/wartaradar.com/public_html/staging/wp-content `
    -ApkUrl https://staging.wartaradar.com/wp-content/uploads/wartaradar-app/WartaRadar-Media-v1.2.1.apk `
    -VerifyUrl https://staging.wartaradar.com/wp-json/wartaradar/v1/app/version
#>
param(
    [switch]$Deploy,
    [string]$Manifest = '',
    [string]$ApkUrl = '',
    [string]$SshHost = $env:WARTARADAR_SSH_HOST,
    [int]$SshPort = 65002,
    [string]$SshUser = $env:WARTARADAR_SSH_USER,
    [string]$RemoteContentDir = $env:WARTARADAR_REMOTE_WP_CONTENT,
    [string]$IdentityFile = '',
    [string]$VerifyUrl = ''
)

# ASCII-only (PowerShell 5.1). Paths dibangun dengan Join-Parts agar jalan di Windows & Linux.
$ErrorActionPreference = 'Stop'

function Join-Parts {
    param([string]$Base, [string]$Rest)
    $p = $Base
    foreach ($part in ($Rest -split '\\')) { $p = Join-Path $p $part }
    return $p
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

function ConvertTo-PosixSingleQuoted {
    param([string]$Value)
    return "'" + ($Value -replace "'", "'\''") + "'"
}

$Root = Split-Path -Parent $PSScriptRoot
if ([string]::IsNullOrWhiteSpace($Manifest)) {
    $Manifest = Join-Parts $Root 'releases\app-update.json'
} elseif (-not [System.IO.Path]::IsPathRooted($Manifest)) {
    $Manifest = Join-Path $Root $Manifest
}
if (-not (Test-Path -LiteralPath $Manifest)) { throw "Manifest tidak ditemukan: $Manifest" }

$data = Get-Content -LiteralPath $Manifest -Raw -Encoding UTF8 | ConvertFrom-Json
foreach ($field in @('package', 'version', 'version_code', 'apk_url', 'notes', 'mandatory', 'apk_file', 'sha256', 'size_bytes')) {
    if ($null -eq $data.$field -or [string]::IsNullOrWhiteSpace([string]$data.$field)) {
        throw "Field '$field' wajib ada di manifest: $Manifest"
    }
}
if ($data.package -ne 'com.wartaradar.media') { throw "Package tidak dikenal: $($data.package)" }
if ([int]$data.version_code -le 0) { throw "version_code tidak valid: $($data.version_code)" }

$ApkPath = [string]$data.apk_file
if (-not [System.IO.Path]::IsPathRooted($ApkPath)) { $ApkPath = Join-Path $Root $ApkPath }
if (-not (Test-Path -LiteralPath $ApkPath)) { throw "APK tidak ditemukan: $ApkPath" }

$apkItem = Get-Item -LiteralPath $ApkPath
$apkHash = (Get-FileHash -LiteralPath $ApkPath -Algorithm SHA256).Hash.ToLower()
if ($apkHash -ne ([string]$data.sha256).ToLower()) {
    throw "SHA-256 APK tidak cocok dengan manifest. APK: $apkHash, manifest: $($data.sha256)"
}
if ($apkItem.Length -ne [int64]$data.size_bytes) {
    throw "Ukuran APK tidak cocok dengan manifest. APK: $($apkItem.Length), manifest: $($data.size_bytes)"
}

$ApkName = Split-Path -Leaf $ApkPath
$EffectiveApkUrl = [string]$data.apk_url
if (-not [string]::IsNullOrWhiteSpace($ApkUrl)) { $EffectiveApkUrl = $ApkUrl }
$urlLeaf = ($EffectiveApkUrl -split '\?')[0]
$urlLeaf = $urlLeaf.Substring($urlLeaf.LastIndexOf('/') + 1)
if ($urlLeaf -ne $ApkName) {
    throw "Nama file di ApkUrl ('$urlLeaf') harus sama dengan nama APK lokal ('$ApkName')."
}

$Version = [string]$data.version
$VersionCode = [int]$data.version_code
$Notes = [string]$data.notes
$Mandatory = if ([bool]$data.mandatory) { '1' } else { '0' }

Write-Host "[app] package     : $($data.package)"
Write-Host "[app] versi       : $Version (version_code $VersionCode)"
Write-Host "[app] APK         : $ApkPath"
Write-Host "[app] ukuran      : $([math]::Round($apkItem.Length / 1KB, 1)) KB, sha256 $apkHash"
Write-Host "[app] apk_url     : $EffectiveApkUrl"
Write-Host "[app] mandatory   : $Mandatory"
Write-Host "[app] notes       : $Notes"

if (-not $Deploy) {
    Write-Host '[info] Mode validasi saja. Tambahkan -Deploy untuk upload APK & update opsi WordPress.'
    exit 0
}

Assert-SafeValue -Value $SshHost -Pattern '^[A-Za-z0-9.:-]+$' -Label 'SshHost'
Assert-SafeValue -Value $SshUser -Pattern '^[A-Za-z0-9._-]+$' -Label 'SshUser'
$RemoteContentDir = $RemoteContentDir.TrimEnd('/')
Assert-SafeValue -Value $RemoteContentDir -Pattern '^/[A-Za-z0-9._/-]+$' -Label 'RemoteContentDir'
if ($RemoteContentDir -match '(^|/)\.\.(/|$)') { throw 'RemoteContentDir tidak boleh mengandung "..".' }
if ($RemoteContentDir -notmatch '/wp-content$') {
    throw "RemoteContentDir harus berakhir dengan /wp-content: $RemoteContentDir"
}
$RemoteWpRoot = $RemoteContentDir.Substring(0, $RemoteContentDir.Length - '/wp-content'.Length)
$RemoteUploadsDir = "$RemoteContentDir/uploads/wartaradar-app"
$RemoteApkPath = "$RemoteUploadsDir/$ApkName"
if ($IdentityFile -and -not (Test-Path -LiteralPath $IdentityFile)) {
    throw "IdentityFile tidak ditemukan: $IdentityFile"
}

$scp = (Get-Command 'scp.exe' -ErrorAction SilentlyContinue | Select-Object -First 1).Source
if (-not $scp) { $scp = (Get-Command 'scp' -ErrorAction SilentlyContinue | Select-Object -First 1).Source }
$ssh = (Get-Command 'ssh.exe' -ErrorAction SilentlyContinue | Select-Object -First 1).Source
if (-not $ssh) { $ssh = (Get-Command 'ssh' -ErrorAction SilentlyContinue | Select-Object -First 1).Source }
if (-not $scp -or -not $ssh) { throw 'OpenSSH scp/ssh tidak ditemukan di PATH.' }

$scpArgs = @('-P', "$SshPort", '-o', 'ConnectTimeout=20')
$sshArgs = @('-p', "$SshPort", '-o', 'ConnectTimeout=20')
if ($IdentityFile) {
    $scpArgs += @('-i', $IdentityFile)
    $sshArgs += @('-i', $IdentityFile)
}
$target = "${SshUser}@${SshHost}"

Write-Host "[deploy] Siapkan folder upload di server ..."
& $ssh @sshArgs $target "mkdir -p $(ConvertTo-PosixSingleQuoted $RemoteUploadsDir)"
if ($LASTEXITCODE -ne 0) { throw "Gagal membuat folder remote (exit $LASTEXITCODE)." }

Write-Host "[deploy] Upload APK ke ${target}:${RemoteApkPath} ..."
$scpArgs += @($ApkPath, "${target}:${RemoteApkPath}")
& $scp @scpArgs
if ($LASTEXITCODE -ne 0) { throw "Upload scp gagal (exit $LASTEXITCODE)." }

Write-Host '[deploy] Verifikasi sha256 APK di server ...'
$remoteShaOut = & $ssh @sshArgs $target "sha256sum $(ConvertTo-PosixSingleQuoted $RemoteApkPath)"
if ($LASTEXITCODE -ne 0) { throw "Gagal membaca sha256 remote (exit $LASTEXITCODE)." }
$remoteShaText = ($remoteShaOut | Out-String)
$m = [regex]::Match($remoteShaText, '([0-9a-fA-F]{64})')
if (-not $m.Success) { throw "Output sha256sum remote tidak dikenali: $remoteShaText" }
$remoteSha = $m.Groups[1].Value.ToLower()
if ($remoteSha -ne $apkHash) {
    throw "SHA-256 APK remote tidak cocok. Remote: $remoteSha, lokal: $apkHash"
}
Write-Host "[deploy] sha256 remote cocok: $remoteSha"

Write-Host '[deploy] Update opsi WordPress (wp-cli) ...'
$wp = "wp --path=$(ConvertTo-PosixSingleQuoted $RemoteWpRoot)"
$optionUpdates = @(
    @('wartaradar_app_version_name', $Version),
    @('wartaradar_app_version_code', [string]$VersionCode),
    @('wartaradar_app_apk_url', $EffectiveApkUrl),
    @('wartaradar_app_update_notes', $Notes),
    @('wartaradar_app_update_mandatory', $Mandatory)
)
$cmds = @()
foreach ($pair in $optionUpdates) {
    $cmds += "$wp option update $($pair[0]) $(ConvertTo-PosixSingleQuoted $pair[1])"
}
$remoteCmd = $cmds -join ' && '
& $ssh @sshArgs $target $remoteCmd
if ($LASTEXITCODE -ne 0) { throw "Update opsi WordPress gagal (exit $LASTEXITCODE)." }

Write-Host '[deploy] Opsi WordPress terbarui.'

if (-not [string]::IsNullOrWhiteSpace($VerifyUrl)) {
    Write-Host "[verify] Cek $VerifyUrl ..."
    try {
        [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
        $resp = Invoke-RestMethod -Uri $VerifyUrl -Method Get -TimeoutSec 30
    } catch {
        throw "Verifikasi endpoint gagal: $($_.Exception.Message)"
    }
    if ([string]$resp.version -ne $Version) {
        throw "Verifikasi gagal: version server '$($resp.version)', diharapkan '$Version'."
    }
    if ([int]$resp.version_code -ne $VersionCode) {
        throw "Verifikasi gagal: version_code server '$($resp.version_code)', diharapkan '$VersionCode'."
    }
    if ([string]$resp.apk_url -ne $EffectiveApkUrl) {
        throw "Verifikasi gagal: apk_url server '$($resp.apk_url)', diharapkan '$EffectiveApkUrl'."
    }
    Write-Host "[verify] OK: version $($resp.version) (code $($resp.version_code)), apk_url $($resp.apk_url)"
}

Write-Host "[deploy] Selesai: APK $ApkName & opsi update di $RemoteWpRoot"
