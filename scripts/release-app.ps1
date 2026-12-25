#requires -Version 5.1
<#
.SYNOPSIS
  Build & rilis APK WartaRadar Media sekaligus memperbarui manifest update aplikasi.

.DESCRIPTION
  Alur satu perintah:
    1. Naikkan versionCode & versionName di projects/wartaradar/app/build.gradle
    2. Build release APK memakai Gradle wrapper (ditandatangani keystore rilis)
    3. Salin APK ke releases/WartaRadar-Media-v<versi>.apk
    4. Tulis releases/app-update.json (manifest yang dipakai server /app/version)

.PARAMETER Bump
  patch | minor | major | none  (default: patch). versionCode selalu +1.

.PARAMETER Notes
  Catatan rilis yang tampil di dialog pembaruan aplikasi.

.PARAMETER Mandatory
  Tandai pembaruan wajib (tidak bisa ditunda).

.PARAMETER SkipBuild
  Hanya naikkan versi & tulis manifest dari APK yang sudah ada (tanpa Gradle).

.PARAMETER ApkBaseUrl
  URL folder tempat APK di-hosting (default uploads WordPress).

.EXAMPLE
  .\scripts\release-app.ps1 -Bump patch -Notes "Perbaikan bug login"
#>
param(
    [ValidateSet('patch', 'minor', 'major', 'none')]
    [string]$Bump = 'patch',
    [string]$Notes = '',
    [switch]$Mandatory,
    [switch]$SkipBuild,
    [string]$ApkBaseUrl = 'https://wartaradar.com/wp-content/uploads/wartaradar-app'
)

$ErrorActionPreference = 'Stop'

$Root         = Split-Path -Parent $PSScriptRoot
$AppDir       = Join-Path $Root 'projects\wartaradar'
$GradleFile   = Join-Path $AppDir 'app\build.gradle'
$ReleasesDir  = Join-Path $Root 'releases'
$ManifestPath = Join-Path $ReleasesDir 'app-update.json'
$ReleaseApk   = Join-Path $AppDir 'app\build\outputs\apk\release\app-release.apk'
$PackageName  = 'com.wartaradar.media'

if (-not (Test-Path $GradleFile)) { throw "Tidak menemukan $GradleFile" }
New-Item -ItemType Directory -Force -Path $ReleasesDir | Out-Null

# --- 1. Baca versi sekarang ---
$original = [System.IO.File]::ReadAllText($GradleFile)
$mCode = [regex]::Match($original, 'versionCode\s+(\d+)')
$mName = [regex]::Match($original, 'versionName\s+"([^"]+)"')
if (-not $mCode.Success -or -not $mName.Success) {
    throw "versionCode/versionName tidak ditemukan di $GradleFile"
}
$oldCode = [int]$mCode.Groups[1].Value
$oldName = $mName.Groups[1].Value
$newCode = $oldCode + 1
$newName = $oldName

if ($Bump -ne 'none') {
    if ($oldName -notmatch '^(\d+)\.(\d+)\.(\d+)$') {
        throw "versionName '$oldName' bukan format major.minor.patch"
    }
    $maj = [int]$Matches[1]; $min = [int]$Matches[2]; $pat = [int]$Matches[3]
    switch ($Bump) {
        'patch' { $pat++ }
        'minor' { $min++; $pat = 0 }
        'major' { $maj++; $min = 0; $pat = 0 }
    }
    $newName = "$maj.$min.$pat"
}

# --- 2. Tulis versi baru ke build.gradle ---
$updated = [regex]::Replace($original, '(versionCode\s+)\d+', "`${1}$newCode")
$updated = [regex]::Replace($updated, '(versionName\s+")[^"]+(")', "`${1}$newName`${2}")
[System.IO.File]::WriteAllText($GradleFile, $updated, (New-Object System.Text.UTF8Encoding($false)))
Write-Host "Versi: $oldName ($oldCode) -> $newName ($newCode)"

# --- 3. Build APK rilis ---
if (-not $SkipBuild) {
    if (-not $env:JAVA_HOME -or -not (Test-Path $env:JAVA_HOME)) {
        $jdk = 'C:\Android_Tools\sdk\jdk\managed'
        if (Test-Path $jdk) { $env:JAVA_HOME = $jdk }
    }
    $gradlew = Join-Path $AppDir 'gradlew.bat'
    if (-not (Test-Path $gradlew)) { throw "Gradle wrapper tidak ditemukan: $gradlew" }

    Push-Location $AppDir
    try {
        & $gradlew assembleRelease --no-daemon
        if ($LASTEXITCODE -ne 0) {
            [System.IO.File]::WriteAllText($GradleFile, $original, (New-Object System.Text.UTF8Encoding($false)))
            throw "Build gagal (exit $LASTEXITCODE). Versi build.gradle dikembalikan ke $oldName ($oldCode)."
        }
    } finally {
        Pop-Location
    }
}

# --- 4. Salin APK & tulis manifest ---
if (-not (Test-Path $ReleaseApk)) {
    if ($SkipBuild) {
        Write-Warning "SkipBuild: APK release tidak ditemukan di $ReleaseApk - manifest tidak diperbarui."
        Write-Host "Versi di build.gradle sudah dinaikkan ke $newName ($newCode)."
        exit 0
    }
    throw "APK release tidak dihasilkan: $ReleaseApk"
}

$destName = "WartaRadar-Media-v$newName.apk"
$destPath = Join-Path $ReleasesDir $destName
Copy-Item $ReleaseApk $destPath -Force

$hash = (Get-FileHash -Algorithm SHA256 -Path $destPath).Hash.ToLowerInvariant()
$size = (Get-Item $destPath).Length
$apkUrl = $ApkBaseUrl.TrimEnd('/') + '/' + $destName

$manifest = [ordered]@{
    package      = $PackageName
    version      = $newName
    version_code = $newCode
    apk_url      = $apkUrl
    notes        = $Notes
    mandatory    = [bool]$Mandatory
    apk_file     = "releases/$destName"
    sha256       = $hash
    size_bytes   = $size
    released_at  = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
}
$json = $manifest | ConvertTo-Json -Depth 5
[System.IO.File]::WriteAllText($ManifestPath, $json + "`n", (New-Object System.Text.UTF8Encoding($false)))

$sizeKb = [math]::Round($size / 1024, 1)

Write-Host ""
Write-Host "Rilis selesai:"
Write-Host ("  APK      : {0} ({1} KB)" -f $destPath, $sizeKb)
Write-Host "  SHA-256  : $hash"
Write-Host "  Manifest : $ManifestPath"
Write-Host "  URL      : $apkUrl"
Write-Host ""
Write-Host "Langkah berikutnya (di server):"
Write-Host "  1. Unggah $destName ke folder uploads WordPress (atau hosting APK setara)."
Write-Host "  2. Pastikan /wp-json/wartaradar/v1/app/version membaca manifest di atas."
