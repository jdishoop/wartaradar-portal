# Alur build, rilis APK & update (Fase 1)

Dokumen ini menjelaskan cara membangun dan merilis aplikasi Android **WartaRadar Media**
sepenuhnya dari repo ini, serta menghubungkannya dengan endpoint `GET /wp-json/wartaradar/v1/app/version`.

## Prasyarat di mesin build

- JDK 17 (default dicari di `C:\Android_Tools\sdk\jdk\managed`, atau set `JAVA_HOME`).
- Android SDK (path di `projects/wartaradar/local.properties`, tidak di-commit).
- Gradle tidak perlu diinstal global — repo memakai **Gradle wrapper** (`projects/wartaradar/gradlew.bat`, Gradle 8.9).
- Keystore rilis di `C:\Users\hp\.wartaradar\wartaradar-release.jks` dan file
  `projects/wartaradar/keystore.properties` (keduanya **di luar git**).
  **PENTING:** backup keystore + password-nya. Tanpa keystore yang sama, update APK tidak bisa dipasang di atas versi lama.

## Build debug

```powershell
cd projects\wartaradar
.\gradlew.bat assembleDebug --no-daemon
# hasil: app\build\outputs\apk\debug\app-debug.apk
```

## Rilis APK + manifest update (satu perintah)

```powershell
# dari root repo
.\scripts\release-app.ps1 -Bump patch -Notes "Catatan rilis untuk pengguna"
```

Yang terjadi:

1. `versionCode` naik +1 dan `versionName` naik sesuai `patch|minor|major` (`-Bump none` hanya naik `versionCode`)
   di `projects/wartaradar/app/build.gradle`.
2. `assembleRelease` dijalankan via Gradle wrapper, ditandatangani keystore rilis.
3. APK disalin ke `releases/WartaRadar-Media-v<versi>.apk`.
4. Manifest ditulis ke `releases/app-update.json`:

```json
{
  "package": "com.wartaradar.media",
  "version": "1.2.1",
  "version_code": 13,
  "apk_url": "https://wartaradar.com/wp-content/uploads/wartaradar-app/WartaRadar-Media-v1.2.1.apk",
  "notes": "...",
  "mandatory": false,
  "apk_file": "releases/WartaRadar-Media-v1.2.1.apk",
  "sha256": "...",
  "size_bytes": 314885,
  "released_at": "2026-12-25T11:19:41Z"
}
```

Opsi: `-Mandatory` (pembaruan wajib), `-SkipBuild`, `-ApkBaseUrl <url folder hosting APK>`.
Jika build gagal, versi di `build.gradle` otomatis dikembalikan.

## Menghubungkan ke server update

Aplikasi memanggil `GET /wp-json/wartaradar/v1/app/version` dan membaca field:
`package`, `version`, `version_code`, `apk_url`, `notes`, `mandatory`.

`UpdateManager.java` sekarang membandingkan `version_code` server dengan
`BuildConfig.VERSION_CODE` aplikasi terpasang (bukan angka tetap).

Langkah di server (masih manual, Fase 2 akan diotomasi):

1. Unggah `releases/WartaRadar-Media-v<versi>.apk` ke
   `wp-content/uploads/wartaradar-app/` (atau hosting APK lain lalu ubah `-ApkBaseUrl`).
2. Pastikan endpoint `/app/version` di plugin WordPress mengembalikan data yang
   sama dengan `releases/app-update.json` (tanpa field tambahan `apk_file`/`sha256`/`size_bytes`/`released_at`).

## Uji lokal dengan mock server

```powershell
node projects/mock-server/server.js          # http://localhost:3000
node projects/mock-server/smoke-test.js      # 25 cek kontrak (harus semua PASS)
```

- Login demo: `redaksi` / `demo123`.
- URL untuk emulator Android: `http://10.0.2.2:3000`; HP fisik: `http://<IP-LAN-PC>:3000`.
- Mock membaca `releases/app-update.json` untuk menjawab `/app/version`, meniru format error
  WordPress (`{code, message, data:{status}}`), dan membalas bentuk data yang dibaca aplikasi
  (`items`, `pages`, `raw_excerpt`, `category_ids`, `{id, url}` untuk media, dll ).
- Semua data mock hanya in-memory (hilang saat server dimatikan).

## Yang belum tercakup (Fase 2 & 3)

- Sumber WordPress sudah diimpor ke `projects/website/wp-content/` (8 plugin custom + tema
  `wartaradar` aktif dan `warta-radar`); lihat `projects/website/README.md`.
- WordPress lokal siap via Laragon: `.\scripts\setup-website-local.ps1` lalu
  `.\scripts\start-website-local.ps1` (http://127.0.0.1:8080, admin `localadmin` / `local123`);
  panduan lengkap di `docs/WEBSITE.md`. Catatan: plugin `wartaradar-media-app` di backup
  (v1.0.0) lebih lama dari live (banyak route baru seperti `/app/version`, `/profile`,
  `/surat-tugas`), jadi jangan deploy versi backup menimpa plugin live sebelum source terbaru
  diambil dari Hostinger.
- Subdomain staging untuk preview desain + `scripts/deploy-website.ps1` (SFTP/git deploy ke
  Hostinger) dan CI (GitHub Actions) belum dikerjakan.
