# Website WartaRadar — WordPress lokal & rencana deploy (Fase 2)

Panduan menjalankan website **wartaradar.com** secara lokal dari source di repo +
backup Hostinger, untuk preview desain dan uji plugin tanpa menyentuh server produksi.

## Source di repo

- `projects/website/wp-content/plugins/` — 8 plugin custom
- `projects/website/wp-content/themes/` — tema aktif `wartaradar` + tema lama `warta-radar`
- `projects/website/README.md` — rincian isi & asal backup

## Prasyarat (sudah tersedia di mesin ini)

- Laragon di `C:\laragon` (PHP 8.3, MySQL 8.4, wp-cli)
- Backup di `D:\WARTARADAR\WEBSITE\`:
  - `wordpress-7.2-id_ID.zip` (WordPress core)
  - `u161351316_z7AV0.wartaradar-com.20261219193808.sql\<...>.sql` (dump database)
- Node.js (untuk uji HTTP/JSON)

## Menyiapkan site lokal (sekali / setelah reset)

```powershell
.\scripts\setup-website-local.ps1
```

Yang dilakukan script:

1. Ekstrak WordPress core ke `C:\laragon\www\wartaradar.local` (di luar git).
2. Buat `wp-config.php` lokal (kredensial DB, salts acak, `WP_HOME`/`WP_SITEURL` lokal).
3. Salin plugin & tema dari `projects/website/wp-content` ke site (`robocopy`).
4. Jalankan MySQL Laragon jika belum hidup, buat database `wartaradar_local` (terpisah
   dari database `wartaradar` yang sudah ada), impor dump SQL.
5. Ganti URL produksi `https://wartaradar.com` -> `http://127.0.0.1:8080` di semua tabel
   (`wp search-replace`) dan flush rewrite rules.
6. Buat akun admin lokal `localadmin` / `local123` (hanya untuk lokal).

Opsi: `-ResetDb` (impor ulang DB dari dump), `-SyncOnly` (hanya salin ulang plugin/tema),
`-SiteUrl`, `-SitePath`, `-DbName`.

## Menjalankan & menghentikan

```powershell
.\scripts\start-website-local.ps1
# WordPress : http://127.0.0.1:8080
# wp-admin   : http://127.0.0.1:8080/wp-admin/  (localadmin / local123)

.\scripts\start-website-local.ps1 -Stop
```

- Log: `%TEMP%\wartaradar-local\php-server-err.log`, `mysqld-err.log`, `mysql-import-err.log`.
- Setelah mengubah file plugin/tema di repo, jalankan `.\scripts\setup-website-local.ps1 -SyncOnly`
  lalu refresh browser.
- Folder `wp-content/uploads` lokal masih kosong; gambar dari backup belum diekstrak
  (bisa diekstrak selektif dari `u161351316...tar.gz` bila perlu preview media).

## Hasil uji lokal (25 Des 2026)

- `GET /` -> 200, judul halaman tema WartaRadar tampil; halaman admin, login wp-admin,
  pencarian, dan REST index WordPress berjalan.
- REST plugin `wartaradar-media-app` yang ada di backup (v1.0.0):
  `auth/login`, `auth/me`, `posts`, `posts/{id}`, `categories` -> 200.

## PENTING: source backup lebih lama dari plugin live

Backup website diambil 19 Des 2026. Plugin `wartaradar-media-app` di backup adalah
**v1.0.0 (file 30 Nov 2026)** dan hanya punya route:

```
/auth/login  /auth/logout  /auth/me  /posts  /posts/{id}  /media  /categories
```

Sedangkan endpoint live `https://wartaradar.com/wp-json/wartaradar/v1` (dicek 25 Des 2026)
memiliki route tambahan:

```
/reader/posts  /reader/posts/{id}  /reader/online
/posts/{id}/delete
/podcast/series  /podcast
/app/version
/profile  /profile/id-card
/surat-tugas  /surat-tugas/{id}/pdf
```

Aplikasi Android v1.2.0 membutuhkan endpoint baru tersebut (`/app/version`, `/profile`,
`/surat-tugas`, `/podcast/series`, dll). Artinya **plugin live di Hostinger lebih baru
daripada backup**. Sebelum deploy dari repo:

- Jangan menimpa plugin live dengan versi backup.
- Ambil source terbaru dari Hostinger (minimal
  `wp-content/plugins/wartaradar-media-app/wartaradar-media-app.php`, plus plugin/tema
  lain yang berubah setelah 19 Des), lalu commit ke `projects/website/wp-content/`.
- Alternatif: bangun ulang endpoint yang hilang di repo mengikuti kontrak aplikasi
  (lihat `projects/wartaradar` dan `projects/mock-server`), lalu deploy setelah diuji.

## Belum dikerjakan

- Subdomain staging di Hostinger + akses SFTP/SSH untuk deploy.
- `scripts/deploy-website.ps1` dan CI (GitHub Actions).
- Sinkronisasi source live terbaru ke repo.
