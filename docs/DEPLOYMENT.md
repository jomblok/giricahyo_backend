# Memasang di server

## Daftar isi

- [Layanan yang dipakai](#layanan-yang-dipakai)
- [Cara kerja deploy](#cara-kerja-deploy)
- [Variabel di Railway](#variabel-di-railway)
- [Memasang dari awal](#memasang-dari-awal)
- [Sebelum push ke main](#sebelum-push-ke-main)
- [Memeriksa setelah deploy](#memeriksa-setelah-deploy)
- [Mencari penyebab lambat](#mencari-penyebab-lambat)
- [Masalah umum](#masalah-umum)

## Layanan yang dipakai

| Layanan | Fungsi |
|---|---|
| Railway | Menjalankan backend dan MySQL |
| Cloudflare R2 | Menyimpan foto pohon |
| Vercel | Menjalankan frontend. Lihat [panduan deploy frontend](https://github.com/jomblok/giricahyo_frontend/blob/main/docs/DEPLOYMENT.md) |
| GitHub | Menyimpan kode dan memicu deploy |

Alamat API saat ini:
`https://giricahyotest-production-f6bb7c99.up.railway.app/api`

TODO: tulis siapa yang memegang akses Railway, Cloudflare, dan Vercel.

## Cara kerja deploy

```mermaid
flowchart LR
    A["Push ke main"] --> B["Railway membangun<br/>dengan Railpack"]
    B --> C["php artisan migrate<br/>berjalan otomatis"]
    C --> D["API versi baru aktif"]
```

Railpack adalah alat Railway untuk membangun aplikasi. Yang perlu diingat:

- **Push ke `main` langsung masuk ke server sungguhan.**
- **Migrasi baru langsung mengubah basis data sungguhan.** Seeder tidak ikut
  dijalankan.
- API tidak melayani sekitar 1–2 menit selama deploy.
- `nixpacks.toml` adalah sisa pembangun lama. Railpack mengabaikannya.

## Variabel di Railway

Arti semua variabel ada di [SETUP.md](SETUP.md#variabel-lingkungan). Yang
nilainya berbeda dari laptop:

| Nama | Nilai di server | Alasan |
|---|---|---|
| `APP_ENV` | `production` | Mematikan izin akses dari jaringan lokal |
| `APP_DEBUG` | `false` | `true` membocorkan pengaturan dan jejak galat |
| `APP_KEY`, `JWT_SECRET` | Buat baru, jangan salin dari laptop | Kunci laptop tidak boleh dipakai di server |
| `APP_TIMEZONE` | `Asia/Jakarta` | Tanggal "hari ini" mengikuti WIB |
| `DB_HOST`, `DB_PORT` | `${{MySQL.MYSQLHOST}}`, `${{MySQL.MYSQLPORT}}` | Memakai jaringan dalam Railway. Lewat alamat publik, tiap permintaan terukur 4–21 detik |
| `FRONTEND_URL` atau `CORS_ALLOWED_ORIGINS` | Alamat frontend | Tanpa ini, peramban menolak jawaban API |
| `CACHE_STORE` | `file` | Tidak membebani MySQL |
| `PHOTO_DISK` | `r2` | Disk Railway terhapus setiap deploy |
| `R2_*` | Dari dasbor Cloudflare | Akses ke wadah foto |
| `RAILPACK_PHP_EXTENSIONS` | `gd,zip` | Khusus Railway. Tanpa ini proses bangun gagal |

Jangan pernah menaruh nilai aslinya di Git.

## Memasang dari awal

1. Di Railway, buat proyek dan tambahkan layanan MySQL.
2. Tambahkan layanan dari repo GitHub ini, cabang `main`.
3. Di Cloudflare, buat wadah (bucket) R2 dan buka akses publiknya. Buat kunci
   API dengan izin *Object Read & Write* untuk wadah itu saja.
4. Isi variabel di Railway sesuai tabel di atas.
5. Deploy. Tabel dibuat otomatis.
6. Isi alamat API di frontend, dan alamat frontend di variabel backend.

TODO: cara membuat akun admin pertama di server belum tercatat di repo. Seeder
tidak cocok untuk ini karena membawa data contoh dan kata sandi yang diketahui
umum.

TODO: pastikan tugas terjadwal (cadangan harian) berjalan di Railway. Repo tidak
berisi pengaturan cron untuk Railway.

## Sebelum push ke main

1. Cadangkan basis data kalau ada migrasi yang mengubah data.
2. Pastikan migrasi punya `down()`.
3. Jalankan `php artisan audit:keamanan` dan perhatikan hasilnya.
4. Kalau perubahan API memengaruhi tampilan, deploy backend dulu, lalu frontend.

## Memeriksa setelah deploy

| Alamat | Hasil yang benar |
|---|---|
| `/up` | Kode 200. Ini pemeriksaan kesehatan bawaan Laravel |
| `/api/public/stats` | JSON berisi jumlah pohon |

## Mencari penyebab lambat

Isi `SERVER_TIMING=true` untuk sementara. Setiap jawaban akan membawa header
`Server-Timing`. Lihat di peramban: DevTools → Network → pilih permintaan →
Timing.

| Bagian | Arti |
|---|---|
| `boot` | Waktu menyalakan Laravel |
| `db-first` | Permintaan basis data pertama, termasuk membuka sambungan |
| `db` | Total waktu basis data dan jumlah permintaannya |
| `total` | Waktu keseluruhan |

`db-first` yang besar berarti sambungan ke MySQL lambat. `db` yang besar dengan
banyak permintaan berarti endpoint terlalu sering bertanya ke basis data.

Matikan lagi setelah selesai.

## Masalah umum

| Gejala | Penyebab | Solusi |
|---|---|---|
| Gagal bangun: `requires ext-gd` | Ekstensi belum didaftarkan | Isi `RAILPACK_PHP_EXTENSIONS=gd,zip`. Tambah nama lain dengan koma kalau perlu |
| Frontend menampilkan galat jaringan, API sehat | Alamat frontend belum diizinkan | Periksa `FRONTEND_URL` atau `CORS_ALLOWED_ORIGINS` |
| Foto hilang setelah deploy | Foto tersimpan di disk Railway | Isi `PHOTO_DISK=r2` |
| Semua permintaan lambat | `DB_HOST` memakai alamat publik | Pakai `${{MySQL.MYSQLHOST}}` |
