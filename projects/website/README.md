# Website WartaRadar (WordPress)

Source code plugin & tema custom website **wartaradar.com** yang diimpor dari backup
Hostinger terbaru (25 Des 2026) agar perubahan desain dan logika website bisa dilacak
di git dan di-deploy dari repo.

## Isi

```
wp-content/
  plugins/
    warta-radar-article-layout/   # Layout artikel & pengaturan editorial
    wartaradar-core/              # Role, workflow, metadata jurnal, podcast (v1.4.4)
    wartaradar-footer-editor/     # Editor footer & halaman inline
    wartaradar-manajemen-iklan/   # Manajemen iklan, campaign, invoice, pembayaran (v1.1.0)
    wartaradar-manajemen-jurnal/  # Dashboard editor/jurnalis
    wartaradar-media-app/         # REST API aplikasi Android (/wp-json/wartaradar/v1)
    wartaradar-social-settings/   # Pengaturan sosial media
  themes/
    wartaradar/                   # Tema AKTIF (v1.4.2)
```

- 163 file, total 4.034.552 byte (~3,85 MB); isi identik dengan backup (diverifikasi SHA-256).
- `wartaradar-media-app` berisi 92 file: REST API (`wartaradar-media-app.php`) + `includes/`
  (`class-wr-surat-tugas.php`, `class-wr-id-card.php`, `class-wr-google-drive.php`) + aset
  barcode & kartu jurnalis.

### Perubahan dibanding backup 19 Des 2026

- `wartaradar-media-app` diperbarui drastis (sebelumnya hanya 1 file v1.0.0) dan kini punya
  route `/app/version`, `/profile`, `/profile/id-card`, `/surat-tugas`,
  `/surat-tugas/(id)/pdf`, `/podcast`, `/podcast/series`, `/reader/posts`,
  `/reader/posts/(id)`, `/reader/online`, `/posts/(id)/delete`, dll.
- `wartaradar-core` (1.4.3 -> 1.4.4), `wartaradar-footer-editor`,
  `wartaradar-manajemen-iklan` (`wrmi-payment.php`), `wartaradar-social-settings`,
  dan tema `wartaradar` (header, footer, functions, style, category, pro-upgrades,
  media-carousel, plus `page-lowongan-kerja.php`) ikut diperbarui.
- **Dihapus dari repo** karena sudah tidak ada di website live: plugin
  `wartaradar-pilkades` dan tema lama `warta-radar` (termasuk aset/halaman pilkades &
  quick-count di tema `wartaradar`).

## Yang tidak diimpor (sengaja)

- `wp-config.php` dan dump database SQL (berisi kredensial rahasia).
- `wp-content/uploads/` (media besar; dapat diekstrak ulang dari arsip backup bila perlu).
- Core WordPress (diambil dari arsip backup saat setup lokal).
- Plugin Hostinger (`hostinger`, `hostinger-ai-assistant`, `hostinger-easy-onboarding`,
  `hostinger-reach`), plugin keamanan/log (`wordfence`, `two-factor`), `wordpress-importer`,
  serta tema bawaan/Hostinger.

## Lokasi arsip asli

`D:\WARTARADAR\backup website\` (backup 25 Des 2026):

- `u161351316.wartaradar-com.20261225111936.tar.gz` - arsip lengkap file website (±728 MB)
- `u161351316_z7AV0.wartaradar-com.20261225111936.sql.gz` - dump database (±0,9 MB,
  diekstrak ±8 MB)

Arsip backup lama (`D:\WARTARADAR\WEBSITE`) sudah tidak ada.

## WordPress lokal

Panduan menjalankan WordPress lokal (Laragon + dump backup terbaru + source di repo) ada
di `docs\WEBSITE.md`:

```powershell
.\scripts\setup-website-local.ps1
.\scripts\start-website-local.ps1
# http://localhost  (wp-admin: localadmin / local123)
```

## Paket & deploy

```powershell
.\scripts\deploy-website.ps1            # paket zip di releases/website/
.\scripts\deploy-website.ps1 -Deploy ... # upload + ekstrak via scp/ssh
```

Panduan parameter, staging & produksi ada di `docs\WEBSITE.md`. CI ada di
`.github/workflows/ci.yml` (repo GitHub `jdishoop/wartaradar-portal`, branch
`wartaradar-website`).

## Status deploy

- Staging: `https://staging.wartaradar.com/` - aktif & sudah di-deploy.
- Produksi: `https://wartaradar.com/` - sudah di-deploy 25 Des 2026 setelah backup
  plugin/tema live di `/home/u161351316/backups/`.
- WordPress lokal: uploads sudah diekstrak (2.888 file, 648,8 MB) sehingga gambar dan
  APK v1.2.0 tampil di `http://localhost`.
