# Giricahyo Carbon — Backend

REST API untuk dasbor karbon komunitas **Koperasi Griya Jati Rasa (GJR)** di
Desa Giricahyo, Gunungkidul. API ini menyimpan data pohon petani, menghitung
serapan karbon setiap pohon, mencatat dana karbon, menghitung gaji karbon
petani, dan menerbitkan sertifikat dukungan pohon.

Tampilan webnya ada di repositori terpisah:
[jomblok/giricahyo_frontend](https://github.com/jomblok/giricahyo_frontend).

## Daftar isi

- [Fitur utama](#fitur-utama)
- [Siapa yang memakai](#siapa-yang-memakai)
- [Teknologi](#teknologi)
- [Tangkapan layar](#tangkapan-layar)
- [Mulai cepat](#mulai-cepat)
- [Struktur singkat](#struktur-singkat)
- [Dokumentasi lain](#dokumentasi-lain)
- [Lisensi](#lisensi)

## Fitur utama

- **Data pohon.** Jenis, diameter, tinggi, lokasi GPS, kondisi, dan foto.
- **Hitung karbon.** Serapan CO₂ dihitung otomatis dari ukuran pohon.
- **Laporan petani.** Petani mengirim laporan kondisi atau pohon baru, lalu
  Koperasi Desa menyetujui atau menolaknya.
- **Periode ukur.** Memantau pohon mana yang sudah diukur ulang.
- **Sertifikat dukungan.** Terbit, diverifikasi, dan diperpanjang oleh
  Koperasi GJR.
- **Dana dan gaji karbon.** Mencatat uang masuk dan menghitung gaji petani per
  kuartal.
- **Catatan audit.** Menyimpan siapa mengubah apa dan kapan.
- **Data publik.** Info pohon dari QR dan halaman dampak, tanpa login.

## Siapa yang memakai

Ada empat peran. Nama di kolom pertama adalah nilai yang dipakai di kode.

| Peran | Sebutan di aplikasi | Tugas |
|---|---|---|
| `admin` | Koperasi GJR | Memantau semua data, memegang keuangan, sertifikat, dan akun |
| `kopdes` | Kopdes (Koperasi Desa) | Memasukkan data lapangan dan meninjau laporan petani |
| `farmer` | Petani | Melihat pohon dan gajinya sendiri, mengirim laporan |
| `buyer` | Pendukung | Mendukung pohon dan melihat sertifikatnya sendiri |

## Teknologi

| Teknologi | Fungsi | Versi |
|---|---|---|
| PHP | Bahasa pemrograman | 8.2.35 ke atas ([alasannya](docs/SETUP.md#prasyarat)) |
| Laravel | Kerangka kerja API | ^11.0 |
| MySQL / MariaDB | Basis data | TODO: versi minimum belum ditetapkan di repo |
| tymon/jwt-auth | Login dengan JWT (token tanda masuk) | ^2.1 |
| phpoffice/phpspreadsheet | Membaca berkas survei Excel | ^5.9 |
| league/flysystem-aws-s3-v3 | Menyimpan foto ke Cloudflare R2 | ^3.0 |
| PHPUnit | Tes otomatis | ^11.0 |
| Laravel Pint | Pemeriksa gaya kode | ^1.13 |

Daftar lengkapnya ada di [composer.json](composer.json).

## Tangkapan layar

Backend tidak punya tampilan sendiri. Tangkapan layar aplikasinya ada di
[README frontend](https://github.com/jomblok/giricahyo_frontend#tangkapan-layar).

## Mulai cepat

Siapkan dulu PHP, MySQL/MariaDB, dan basis data kosong. Langkah rinci dan
solusi masalah umum ada di [docs/SETUP.md](docs/SETUP.md).

```bash
git clone https://github.com/jomblok/giricahyo_backend.git
cd giricahyo_backend
php composer.phar install
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
```

Isi `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` di `.env`. Lalu:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve --host=127.0.0.1 --port=8000
```

Buka <http://127.0.0.1:8000/api/public/stats>. Kalau muncul data JSON, API
sudah jalan.

> `--seed` mengisi data contoh. Pakai **hanya di basis data kosong**.

## Struktur singkat

```text
app/
├── Console/Commands/   perintah artisan buatan sendiri
├── Http/Controllers/   logika setiap endpoint
├── Http/Middleware/    pemeriksa token dan peran
├── Models/             model data dan rumus karbon
└── Support/            pembantu: audit, nomor urut, foto
bootstrap/app.php       susunan middleware dan pesan galat
database/               migrasi, data contoh, data foto lapangan
routes/api.php          daftar semua endpoint
docs/                   dokumentasi
```

Penjelasan lengkap: [docs/STRUCTURE.md](docs/STRUCTURE.md).

## Dokumentasi lain

| Dokumen | Isi |
|---|---|
| [docs/SETUP.md](docs/SETUP.md) | Memasang dan menjalankan dari nol |
| [docs/STRUCTURE.md](docs/STRUCTURE.md) | Isi folder dan urutan membaca kode |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Cara kerja sistem, rumus karbon, aturan penting |
| [docs/API.md](docs/API.md) | Daftar endpoint, parameter, dan contoh |
| [docs/DATABASE.md](docs/DATABASE.md) | Tabel, relasi, migrasi, dan data contoh |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Pemasangan di Railway |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Cara ikut mengerjakan |

## Lisensi

© 2026 Koperasi Griya Jati Rasa, Desa Giricahyo. Hak cipta dilindungi.

Kode ini bukan kode terbuka. Jangan memakai, menyalin, atau menyebarkannya tanpa
izin pemilik.
