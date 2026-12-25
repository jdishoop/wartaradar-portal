# WartaRadar Media App (Android)

Aplikasi Android untuk menulis dan mengirim berita ke **wartaradar.com** melalui REST API plugin
**WartaRadar Media App** (`/wp-json/wartaradar/v1`).

## Fitur
- Login akun redaksi WordPress (token perangkat berlaku 90 hari, password tidak disimpan di HP).
- Daftar berita: semua / terbit / draft / menunggu review, pencarian judul, muat ulang, scroll halaman berikutnya.
- Tulis berita baru & edit berita yang ada.
- Pilih kategori (bisa lebih dari satu).
- Unggah gambar utama (featured image) dan sisipkan gambar ke dalam isi berita.
- Simpan sebagai Draft, Menunggu Review, atau Terbit (jika akun berwenang menerbitkan).
- Alamat situs bisa diubah di halaman login (default `https://wartaradar.com`).
- **Cek pembaruan otomatis** (mulai v1.0.1 / versionCode 2): saat aplikasi dibuka, aplikasi memanggil
  `GET /wp-json/wartaradar/v1/app/version`. Jika `version_code` server lebih besar, muncul dialog
  "Pembaruan Tersedia" (atau "Pembaruan Wajib") dengan tombol **Perbarui Sekarang** yang membuka tautan
  APK di browser. Tombol "Nanti" menunda pengingat 24 jam. Mode wajib tidak bisa ditutup.
  *Catatan: versi 1.0.0 belum memiliki kode cek pembaruan, jadi perlu dipasang manual sekali ke v1.0.1.*

## Build & rilis

- Build debug: `cd projects\wartaradar` lalu `.\gradlew.bat assembleDebug --no-daemon` (Gradle wrapper 8.9 sudah tersedia).
- Rilis APK + manifest update satu perintah: `.\scripts\release-app.ps1 -Bump patch -Notes "..."` dari root repo.
- Panduan lengkap (keystore, manifest `releases/app-update.json`, mock server, Fase 2): lihat `docs\RELEASE.md`.

## Spesifikasi
- Package: `com.wartaradar.media`
- Nama aplikasi: **WartaRadar Media**
- Versi: 1.0.1 (versionCode 2)
- minSdk 24 (Android 7.0), targetSdk 34 (Android 14)
- Tanpa library pihak ketiga (hanya Android framework).

## Build
```powershell
$env:JAVA_HOME='C:\Android_Tools\sdk\jdk\managed'
& 'C:\Users\hp\.gradle\wrapper\dists\gradle-8.9-bin\90cnw93cvbtalezasaz0blq0a\gradle-8.9\bin\gradle.bat' -p 'C:\Users\hp\Downloads\WartaRadarMediaApp' assembleDebug --no-daemon
```
APK debug (sudah ditandatangani debug key, bisa langsung dipasang): `app\build\outputs\apk\debug\app-debug.apk`
Salinan mudah dipasang: `WartaRadar-Media-v1.0.0.apk` di folder ini.

Untuk versi rilis Play Store: buat keystore rilis dan tambahkan `signingConfigs` release di `app/build.gradle`, lalu jalankan `assembleRelease`.

## Endpoint yang dipakai
- `POST /wp-json/wartaradar/v1/auth/login` → `{ username, password, device_name }`
- `POST /wp-json/wartaradar/v1/auth/logout`
- `GET  /wp-json/wartaradar/v1/auth/me`
- `GET  /wp-json/wartaradar/v1/posts?page=&per_page=20&status=&search=`
- `GET  /wp-json/wartaradar/v1/posts/{id}`
- `POST /wp-json/wartaradar/v1/posts` → `{ id?, title, excerpt, content, status, category_ids[], featured_media }`
- `POST /wp-json/wartaradar/v1/media` (multipart, field `file`)
- `GET  /wp-json/wartaradar/v1/categories`

Header autentikasi: `Authorization: Bearer <token>` (plugin juga menerima `X-WartaRadar-Token`).
