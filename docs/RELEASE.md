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

### Deploy rilis APK ke server (otomatis)

Setelah `release-app.ps1` membuat APK + manifest `releases/app-update.json`:

```powershell
# validasi manifest + APK saja (tanpa menyentuh server)
.\scripts\deploy-app.ps1

# deploy ke staging
.\scripts\deploy-app.ps1 -Deploy -SshHost 153.92.13.251 -SshUser u161351316 `
  -IdentityFile C:\Users\hp\.ssh\id_ed25519_wartaradar `
  -RemoteContentDir /home/u161351316/domains/wartaradar.com/public_html/staging/wp-content `
  -ApkUrl https://staging.wartaradar.com/wp-content/uploads/wartaradar-app/WartaRadar-Media-v1.2.1.apk `
  -VerifyUrl https://staging.wartaradar.com/wp-json/wartaradar/v1/app/version

# deploy ke produksi
.\scripts\deploy-app.ps1 -Deploy -SshHost 153.92.13.251 -SshUser u161351316 `
  -IdentityFile C:\Users\hp\.ssh\id_ed25519_wartaradar `
  -RemoteContentDir /home/u161351316/domains/wartaradar.com/public_html/wp-content `
  -VerifyUrl https://wartaradar.com/wp-json/wartaradar/v1/app/version
```

Yang dilakukan `deploy-app.ps1`:

1. Validasi manifest & APK lokal (sha256, ukuran, nama file di `apk_url`).
2. Upload APK via `scp` ke `<wp-content>/uploads/wartaradar-app/` di server.
3. Verifikasi sha256 APK remote.
4. Update opsi WordPress via `wp-cli`: `wartaradar_app_version_name`,
   `wartaradar_app_version_code`, `wartaradar_app_apk_url`,
   `wartaradar_app_update_notes`, `wartaradar_app_update_mandatory`.
5. Verifikasi endpoint `/app/version` bila `-VerifyUrl` diberikan.

Tanpa `-Deploy` script hanya validasi (aman). `-ApkUrl` dipakai untuk override URL
(mis. staging). Kredensial SSH tidak disimpan di repo.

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

- Source website live terbaru (backup 25 Des 2026) sudah diimpor ke `projects/website/wp-content/`:
  7 plugin custom + tema `wartaradar` (route `/app/version`, `/profile`, `/surat-tugas`,
  `/podcast`, `/reader/*` sudah lengkap). `wartaradar-pilkades` dan tema `warta-radar`
  sudah dihapus dari live/repo. Lihat `projects/website/README.md`.
- WordPress lokal siap via Laragon: `.\scripts\setup-website-local.ps1` lalu
  `.\scripts\start-website-local.ps1` (`http://localhost`, admin `localadmin` / `local123`);
  setup otomatis memakai backup terbaru di `D:\WARTARADAR\backup website` (dump `.sql.gz`
  dinormalisasi untuk MySQL, tabel Wordfence dilewati). Panduan lengkap di `docs/WEBSITE.md`.
- `scripts/deploy-website.ps1` dibuat: validasi PHP lint + paket zip 163 file di
  `releases/website/` (manifest sha256) dan opsi `-Deploy` via scp/ssh OpenSSH ke
  `wp-content` hosting. `.github/workflows/ci.yml` dibuat (PHP lint, smoke test mock,
  paket website, build APK debug).
- Staging Hostinger aktif di `https://staging.wartaradar.com/` (direktori
  `domains/wartaradar.com/public_html/staging`), SSH `u161351316@153.92.13.251:65002`
  dengan key `wartaradar-deploy`. `deploy-website.ps1 -Deploy` sudah diuji ke staging
  (163 file, sha256 cocok); detail di `docs/WEBSITE.md`.
- Produksi `https://wartaradar.com/` sudah di-deploy 25 Des 2026 setelah backup plugin
  custom + tema ke `/home/u161351316/backups/wartaradar-prod-custom-20261225-124659.tar.gz`;
  verifikasi homepage/REST 200 dan sha256 file kunci cocok.
- Repo sudah di-push ke `https://github.com/jdishoop/wartaradar-portal` (branch
  `wartaradar-website`); CI GitHub Actions run pertama sukses (website + android-debug).
- Uploads WordPress lokal sudah diekstrak dari arsip backup 25 Des 2026 (2.888 file,
  648,8 MB, termasuk APK v1.2.0); gambar & APK di `http://localhost` -> 200. Script
  `setup-website-local.ps1` punya opsi `-WithUploads` untuk ekstrak ulang.
- Deploy rilis APK otomatis via `scripts/deploy-app.ps1` (validasi manifest + APK,
  upload scp, update opsi WordPress via wp-cli, verifikasi `/app/version`). Sudah diuji
  ke staging dengan v1.2.1 (version_code 13): APK staging 200, sha256 cocok. Produksi
  masih melayani v1.2.0 (version_code 12) sampai v1.2.1 dipublikasikan.
- Semua langkah Fase 2 selesai.
