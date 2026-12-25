# Website WartaRadar (WordPress)

Source code plugin & tema custom website **wartaradar.com** yang diimpor dari backup
Hostinger (backup 19 Des 2026) agar perubahan desain dan logika website bisa dilacak
di git dan di-deploy dari repo.

## Isi

```
wp-content/
├── plugins/
│   ├── wartaradar-media-app/        # REST API aplikasi Android (/wp-json/wartaradar/v1)
│   ├── wartaradar-core/             # Role, workflow, metadata jurnal, podcast
│   ├── wartaradar-manajemen-jurnal/ # Dashboard editor/jurnalis
│   ├── wartaradar-manajemen-iklan/  # Manajemen iklan, campaign, invoice
│   ├── wartaradar-pilkades/         # Pilkades & quick count
│   ├── wartaradar-footer-editor/
│   ├── wartaradar-social-settings/
│   └── warta-radar-article-layout/
└── themes/
    ├── wartaradar/                  # Tema AKTIF (v1.4.2)
    └── warta-radar/                 # Tema lama (React + Tailwind, tidak aktif)
```

- 99 file, total ±3,1 MB; isi identik dengan backup (sudah diverifikasi SHA-256).
- Namespace REST untuk aplikasi Android ada di `wartaradar-media-app`
  (`wartaradar/v1`), sumber dari `wp-json/wartaradar/v1/*`.

## Yang tidak diimpor (sengaja)

- `wp-config.php` dan dump database SQL (berisi kredensial rahasia).
- `wp-content/uploads/` (media besar; bisa diekstrak ulang dari arsip bila perlu).
- Core WordPress (pakai `wordpress-7.2-id_ID.zip` dari backup).
- Plugin Hostinger, `wordpress-importer`, serta tema bawaan/Hostinger.

## Lokasi arsip asli

`D:\WARTARADAR\WEBSITE\`:

- `u161351316.wartaradar-com.20261219193808.tar.gz` — arsip lengkap file website (±656 MB)
- `u161351316_z7AV0.wartaradar-com.20261219193808.sql\...sql` — dump database (±7 MB)
- `wordpress-7.2-id_ID.zip` — paket WordPress 7.2

## WordPress lokal

Panduan menjalankan WordPress lokal (Laragon + dump backup + source di repo) ada di
`docs\WEBSITE.md`:

```powershell
.\scripts\setup-website-local.ps1
.\scripts\start-website-local.ps1
# http://127.0.0.1:8080  (wp-admin: localadmin / local123)
```

## Belum dikerjakan (Fase 2)

- Ambil source plugin live terbaru dari Hostinger (backup 19 Des belum memuat route
  `/app/version`, `/profile`, `/surat-tugas`, `/podcast`, `/reader/*`).
- Subdomain staging + `scripts/deploy-website.ps1` (SFTP/git deploy ke Hostinger) dan CI.
