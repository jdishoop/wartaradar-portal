# Website WartaRadar - WordPress lokal & rencana deploy (Fase 2)

Panduan menjalankan website **wartaradar.com** secara lokal dari source di repo +
backup Hostinger terbaru, untuk preview desain dan uji plugin tanpa menyentuh server
produksi.

## Source di repo

- `projects/website/wp-content/plugins/` - 7 plugin custom
- `projects/website/wp-content/themes/wartaradar/` - tema aktif `wartaradar` v1.4.2
- `projects/website/README.md` - rincian isi, perubahan, & asal backup

## Prasyarat (sudah tersedia di mesin ini)

- Laragon di `C:\laragon` (PHP 8.3, MySQL 8.4, wp-cli)
- Backup terbaru di `D:\WARTARADAR\backup website\`:
  - `u161351316.wartaradar-com.20261225111936.tar.gz` (arsip lengkap + WordPress core)
  - `u161351316_z7AV0.wartaradar-com.20261225111936.sql.gz` (dump database)
- Node.js (untuk uji HTTP/JSON/mock server)

## Menyiapkan site lokal (sekali / setelah reset)

```powershell
.\scripts\setup-website-local.ps1
```

Yang dilakukan script:

1. Ekstrak WordPress core ke `C:\laragon\www\wartaradar.local` (di luar git):
   dari `-WordPressZip` bila diberikan, atau dari `domain/.../public_html` di arsip
   `.tar.gz` terbaru (folder `wp-content` dikecualikan).
2. Buat `wp-config.php` lokal (kredensial DB, salts acak, `WP_DEBUG` true dengan
   `WP_DEBUG_LOG` false agar tema tidak membanjiri `debug.log`).
3. Salin plugin & tema dari `projects/website/wp-content` ke site (`robocopy`).
4. Jalankan MySQL Laragon jika belum hidup, buat database `wartaradar_local` (terpisah
   dari database `wartaradar` yang sudah ada).
5. Ambil dump SQL terbaru dari `D:\WARTARADAR\backup website` (file `.sql.gz`
   didekompresi otomatis ke `%TEMP%\wartaradar-local\sql`), sesuaikan untuk MySQL:
   - collation MariaDB `*_uca1400_*` dipetakan ke `*_unicode_520_ci`;
   - blok tabel Wordfence (`wp_wf*`) dilewati karena data binernya rusak saat ekspor
     Hostinger dan plugin Wordfence tidak dipakai di lokal.
6. Ganti URL produksi `https://wartaradar.com` -> `-SiteUrl` (default
   `http://localhost`) di semua tabel (`wp search-replace`), update `home`/`siteurl`,
   dan flush rewrite rules.
7. Buat/update akun admin lokal `localadmin` / `local123` (hanya untuk lokal).

Opsi: `-ResetDb` (drop & impor ulang DB dari dump terbaru), `-SyncOnly` (hanya salin
ulang plugin/tema), `-WithUploads` (ekstrak `wp-content/uploads` dari arsip `.tar.gz`
terbaru bila folder uploads masih kosong), `-BackupDir`, `-SqlDump`, `-WordPressZip`,
`-SiteUrl`, `-SitePath`, `-DbName`.

## Menjalankan & menghentikan

```powershell
.\scripts\start-website-local.ps1
# WordPress : http://localhost
# wp-admin  : http://localhost/wp-admin/  (localadmin / local123)

.\scripts\start-website-local.ps1 -Stop
```

- Log: `%TEMP%\wartaradar-local\php-server-err.log`, `mysqld-err.log`,
  `mysql-import-err.log`.
- Setelah mengubah file plugin/tema di repo, jalankan
  `.\scripts\setup-website-local.ps1 -SyncOnly` lalu refresh browser.
- Folder `wp-content/uploads` lokal sudah diekstrak dari arsip backup 25 Des 2026:
  **2.888 file, 648,8 MB** (termasuk `wartaradar-app/WartaRadar-Media-v1.2.0.apk`).
  Jika folder uploads kosong lagi, jalankan
  `.\scripts\setup-website-local.ps1 -SyncOnly -WithUploads`.

## Hasil uji lokal (25 Des 2026, backup terbaru)

- Plugin custom aktif: `warta-radar-article-layout`, `wartaradar-core` 1.4.4,
  `wartaradar-footer-editor`, `wartaradar-manajemen-iklan` 1.1.0,
  `wartaradar-manajemen-jurnal`, `wartaradar-media-app`, `wartaradar-social-settings`.
- Tema aktif: `wartaradar` 1.4.2. Tidak ada `debug.log` baru.
- REST plugin `wartaradar/v1`:
  - `GET /app/version` -> 200 `{"package":"com.wartaradar.media","version":"1.2.0","version_code":12,...}`
    (nilai dari opsi DB `wartaradar_app_version_name` / `wartaradar_app_version_code`).
  - `GET /reader/posts`, `/reader/posts/1701` -> 200 (publik).
  - `POST /auth/login` (localadmin) -> 200 + token; `GET /auth/me`, `/profile`,
    `/categories`, `/posts`, `/surat-tugas` (items kosong), `/podcast/series`
    (1 series) -> 200.
  - `GET /profile/id-card` -> 404 `wartaradar_no_card` untuk localadmin (belum punya
    data kartu; route berfungsi).
- Route yang sebelumnya hilang di backup lama (`/app/version`, `/profile`,
  `/surat-tugas`, `/podcast/series`, `/reader/*`, `/posts/{id}/delete`) sekarang tersedia.
- Aset uploads lokal: gambar contoh (`2026/12/IMG_20261219_200020-scaled.jpg`,
  `2026/12/1000314171-300x176.jpg`, logo tema) dan APK v1.2.0 -> 200 dengan
  content-type yang benar.

## Catatan source & database live

- Header plugin `wartaradar-media-app.php` masih menulis `Version: 1.0.9`, sedangkan
  konstanta class `VERSION = '1.2.0'`. Endpoint `/app/version` memakai opsi DB
  (`version 1.2.0`, `version_code 12`, `apk_url` ke
  `wp-content/uploads/wartaradar-app/WartaRadar-Media-v1.2.0.apk`).
- Dump DB live mencantumkan `wordfence` dan `two-factor` di `active_plugins`, tetapi
  source keduanya tidak diimpor ke repo/lokal. WordPress lokal tetap berjalan (plugin
  yang file-nya tidak ada diabaikan).
- `wp-content/uploads` (termasuk APK v1.2.0 di `uploads/wartaradar-app`) tidak diimpor
  ke repo; arsip backup tetap menyimpannya.

## Paket & deploy ke hosting

```powershell
# 1) Validasi PHP + buat paket zip saja (tidak menyentuh server)
.\scripts\deploy-website.ps1
# hasil: releases/website/wartaradar-website-<timestamp>.zip + .json (sha256, 163 file)

# 2) Upload + ekstrak ke server via scp/ssh (OpenSSH)
.\scripts\deploy-website.ps1 -Deploy `
  -SshHost <host-ssh-hosting> -SshUser u161351316 -SshPort 65002 `
  -RemoteContentDir /home/u161351316/domains/<staging>/public_html/wp-content
```

- Default (tanpa `-Deploy`) hanya membuat paket; cocok untuk upload manual lewat File
  Manager hPanel (ekstrak zip di `wp-content`).
- `-Deploy` mengunggah zip ke `wp-content`, menjalankan `unzip -oq` lalu menghapus zip.
  Server perlu punya perintah `unzip`.
- Kredensial tidak disimpan di repo: gunakan SSH key (`-IdentityFile`) atau masukkan
  password saat scp/ssh meminta. Bisa juga lewat env `WARTARADAR_SSH_HOST`,
  `WARTARADAR_SSH_USER`, `WARTARADAR_REMOTE_WP_CONTENT`.
- Script tidak menghapus file yang sudah tidak ada di repo di server; pastikan staging
  bersih (atau hapus manual `plugins/wartaradar-pilkades` / `themes/warta-radar` bila
  masih ada) dan jangan deploy ke produksi tanpa backup + persetujuan.
- Setelah deploy, bersihkan cache LiteSpeed/hPanel dan cek halaman staging.

### Staging (sudah aktif 25 Des 2026)

- URL: `https://staging.wartaradar.com/` (subdomain Hostinger, direktori
  `/home/u161351316/domains/wartaradar.com/public_html/staging`).
- Home & siteurl staging sudah `https://staging.wartaradar.com`; `/app/version`
  mengembalikan versi 1.2.0 code 12 dengan `apk_url` ke domain staging.
- SSH: `153.92.13.251`, port `65002`, user `u161351316`.
- SSH key deploy (public key terdaftar di hPanel dengan nama `wartaradar-deploy`,
  fingerprint `SHA256:rk+gRSn7yfm0+OplowPqrVksMOHk1s6KehpGWKRwEkA`, private key di luar
  repo: `C:\Users\hp\.ssh\id_ed25519_wartaradar` - jangan di-commit).
- Deploy ke staging (sudah diuji, 163 file diekstrak ke `staging/wp-content`,
  sha256 file media-app di server sama dengan repo):

```powershell
.\scripts\deploy-website.ps1 -Deploy `
  -SshHost 153.92.13.251 -SshUser u161351316 -SshPort 65002 `
  -IdentityFile "$env:USERPROFILE\.ssh\id_ed25519_wartaradar" `
  -RemoteContentDir /home/u161351316/domains/wartaradar.com/public_html/staging/wp-content
```

Catatan: staging masih memuat plugin non-custom (Hostinger, Wordfence, Two Factor,
WordPress Importer) dan uploads hasil kloning produksi. Script deploy hanya menimpa file
yang ada di paket; file lama yang dihapus dari repo perlu dihapus manual di server.

### Produksi (sudah di-deploy 25 Des 2026)

- URL: `https://wartaradar.com/` (direktori
  `/home/u161351316/domains/wartaradar.com/public_html`).
- Backup plugin custom + tema produksi sebelum deploy:
  `/home/u161351316/backups/wartaradar-prod-custom-20261225-124659.tar.gz` (1,9 MB,
  sha256 `bf7c70831a67598a1a8b14cf3f1b64adce6c3ab9b30f4ef5b1402e2932864ccf`).
- Deploy paket `wartaradar-website-20261225-194703.zip` (163 file) sukses; sha256
  `wartaradar-media-app.php`, `style.css`, `wartaradar-core.php` di server sama dengan
  repo; zip remote sudah dihapus; homepage 200, `/app/version` 200, `/reader/posts` 200,
  19 route REST aktif.

```powershell
.\scripts\deploy-website.ps1 -Deploy `
  -SshHost 153.92.13.251 -SshUser u161351316 -SshPort 65002 `
  -IdentityFile "$env:USERPROFILE\.ssh\id_ed25519_wartaradar" `
  -RemoteContentDir /home/u161351316/domains/wartaradar.com/public_html/wp-content
```

## CI (GitHub Actions)

Repo: `https://github.com/jdishoop/wartaradar-portal` (branch `wartaradar-website`).
`.github/workflows/ci.yml` berisi dua job:

- **website**: PHP lint 114 file, cek script `.ps1` ASCII-only + parse PowerShell,
  smoke test mock server (25 cek), dan build paket website sebagai artifact.
- **android-debug**: build APK debug dengan JDK 17 + Gradle wrapper, unggah artifact.

Run pertama setelah push sukses (kedua job hijau).

## Status

Semua langkah Fase 2 selesai: source live di repo, WordPress lokal lengkap dengan
uploads, staging & produksi sudah di-deploy, repo di GitHub, dan CI hijau.
