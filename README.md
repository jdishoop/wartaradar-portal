# AI-Media Workspace

Ruang kerja produksi media AI. Dipakai bersama skill global OpenCode di
`C:\Users\hp\.config\opencode\skills\`.

Repo ini adalah **git worktree utama (branch `main`)**: berisi template, aset
shared, dan README. Setiap produksi video berjalan di worktree sendiri
(branch sendiri) di `C:\Users\hp\AI-Media-wt\<nama>`, terisolasi dan paralel.

## Struktur

```
AI-Media\                  ← worktree utama (branch main)
├── projects\
│   └── _template\         # Template proyek: input/, Suara Voiceover/, gambar/,
│                          #   referensi-video/, musik-latar/, output/
├── shared\                # Aset dipakai lintas proyek
│   ├── voiceover\
│   ├── musik-latar\
│   └── referensi\
└── .gitignore             # Media besar (MP4/MP3/WAV) & folder output tidak masuk git
```

Setiap worktree produksi (branch sendiri) berisi struktur yang sama; hasil &
aset spesifik produksi di-commit ke branch-nya.

## Git worktree — isolasi per produksi

Worktree utama (`main`) tetap bersih: hanya template + shared + dokumen.
Tiap produksi = worktree + branch di `C:\Users\hp\AI-Media-wt\`:

```bash
# 1. Mulai produksi baru (branch auto-buatan dari main)
git -C C:\Users\hp\AI-Media worktree add ..\AI-Media-wt\<nama> -b <nama>

# 2. Kerja di C:\Users\hp\AI-Media-wt\<nama> — struktur lengkap sudah ikut
#    (brief, aset, commit per langkah besar)

# 3. Lihat semua worktree / branch
git -C C:\Users\hp\AI-Media worktree list
git -C C:\Users\hp\AI-Media branch

# 4. Produksi selesai: hapus worktree-nya (branch & commit tetap tersimpan)
git -C C:\Users\hp\AI-Media worktree remove ..\AI-Media-wt\<nama>

# 5. Aset bagus untuk reused → merge ke main
git -C C:\Users\hp\AI-Media merge <nama>
```

Catatan: worktree produksi tidak boleh memakai branch yang sudah dipakai
worktree lain. Kalau mau buka sesi OpenCode di dalam worktree, pindahkan
sesinya ke folder worktree tersebut.

## Kerja sama dengan skill

| Skill global | Pakai untuk |
|---|---|
| `motion-graphics-by-nalarka` | Video explainer motion graphics dari topik (naskah → ffmpeg → MP4 tervalidasi). Alur: bikin/salin `projects\_<nama>`, taruh brief di `input\`, aset sesuai nama folder di atas. |
| `ai-video-generation` | Generate/animasikan/edit video AI via CLI `belt` (Veo, Seedance, Kling, HappyHorse, dll.) |
| `ai-avatar-video` | Avatar & talking head (P-Video-Avatar, OmniHuman, Fabric, PixVerse) |
| `agent-tools` | CLI `belt` generik: gambar, LLM, web search, 3D, Twitter |
| `ai-toolbox` + `ai-tools-conventions` + `ai-tools-workflow` | Peta semua tool, aturan wajib, dan alur kerja end-to-end |

## Konvensi nama (penting untuk skill motion-graphics)

Skill `motion-graphics-by-nalarka` mengenali nama file tertentu. Simpan aset
dengan nama yang disarankan agar otomatis terdeteksi:

| Aset | Nama file |
|---|---|
| Suara voiceover | `Suara Voiceover` (folder) atau file MP3/WAV di dalam |
| Gambar pendukung | `gambar1`, `gambar2`, `gambar3`, dst. |
| Video referensi gaya | `Referensi Motion Graphic` (MP4) |
| Musik latar | `Musik Latar` |

## Alur kerja cepat

1. `git -C C:\Users\hp\AI-Media worktree add ..\AI-Media-wt\<nama> -b <nama>`
2. Di dalam `C:\Users\hp\AI-Media-wt\<nama>`: salin `projects\_template` jadi `projects\<nama>`, isi brief di `input\brief.md`, taruh aset sesuai konvensi nama.
3. Buka OpenCode di folder worktree, katakan: *"Buatkan motion graphic tentang <topik>"* (skill akan auto-trigger), atau sebut skill-nya langsung.
4. Commit tiap langkah besar (brief disetujui, aset lengkap, hasil render tervalidasi).
5. Selesai: `git -C C:\Users\hp\AI-Media worktree remove ..\AI-Media-wt\<nama>`; aset yang mau dipakai ulang → merge branch-nya ke `main`.

> Tanpa git juga boleh: salin `projects\_template` di worktree utama lalu kerja di sana —
> tapi branch produksi memberi riwayat dan isolasi yang rapi.
