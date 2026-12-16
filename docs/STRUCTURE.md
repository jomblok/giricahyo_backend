# Struktur folder

Hanya folder dan berkas yang perlu dikenali. Folder standar Laravel yang jarang
disentuh tidak dibahas.

## Pohon folder

```text
.
├── app/
│   ├── Console/Commands/       5 perintah artisan buatan sendiri
│   ├── Http/
│   │   ├── Controllers/        15 controller + kelas induk
│   │   └── Middleware/         4 middleware
│   ├── Models/                 model untuk setiap tabel
│   ├── Providers/              batas laju permintaan (rate limit)
│   └── Support/                kelas pembantu
├── bootstrap/app.php           susunan middleware, alias `jwt`, pesan galat
├── config/                     pengaturan Laravel (CORS, basis data, JWT, foto)
├── database/
│   ├── data/                   daftar foto dokumentasi lapangan
│   ├── migrations/             41 berkas pembentuk tabel
│   └── seeders/                data contoh
├── docs/                       dokumentasi
├── lang/id/validation.php      pesan validasi berbahasa Indonesia
├── routes/
│   ├── api.php                 semua endpoint (65)
│   └── console.php             jadwal tugas otomatis
├── storage/                    log, cadangan, dan foto di laptop
├── tests/                      tes bawaan Laravel
├── .env.example                contoh pengaturan beserta penjelasannya
├── composer.json               daftar paket PHP
├── nixpacks.toml               sisa pembangun lama Railway, tidak lagi dipakai
└── phpunit.xml                 pengaturan tes
```

Middleware adalah kode yang berjalan sebelum atau sesudah controller, misalnya
untuk memeriksa token.

## Controller

| Berkas di `app/Http/Controllers/` | Mengurus |
|---|---|
| `AuthController.php` | Masuk, keluar, akun saat ini |
| `AccountController.php` | Akun pengguna |
| `TreeController.php` | Pohon, foto, riwayat tumbuh, data publik dari QR |
| `TreeReportController.php` | Laporan petani dan peninjauannya |
| `SpeciesController.php` | Katalog jenis pohon |
| `FarmerController.php` | Petani |
| `BuyerController.php` | Pendukung dan tautan dampak |
| `TreeAdoptionController.php` | Sertifikat: buat, verifikasi, perpanjang, hapus |
| `CarbonFundController.php` | Uang masuk dan pembagian dana |
| `CarbonSalaryController.php` | Gaji karbon petani |
| `MeasurementCycleController.php` | Periode ukur |
| `DashboardController.php` | Angka ringkasan dan tren |
| `NotificationController.php` | Notifikasi |
| `AuditLogController.php` | Catatan audit |
| `PublicController.php` | Statistik publik |

## Middleware

| Berkas di `app/Http/Middleware/` | Fungsi |
|---|---|
| `JwtMiddleware.php` | Memeriksa token dan peran |
| `IpAsliPengguna.php` | Membaca alamat IP pengguna yang sebenarnya di balik proxy Railway |
| `SecurityHeaders.php` | Menambah header keamanan pada jawaban |
| `ServerTiming.php` | Rincian waktu tiap permintaan (opsional) |

## Kelas pembantu

| Berkas di `app/Support/` | Fungsi |
|---|---|
| `Audit.php` | Menulis catatan audit |
| `IdSequence.php` | Membuat ID berurutan seperti `F012` tanpa kembar |
| `PhotoStorage.php` | Mengubah foto ke WebP (format gambar kecil) dan menyimpannya |

## Mulai baca dari mana

Baca berurutan. Enam berkas ini cukup untuk memahami inti sistem.

1. [routes/api.php](../routes/api.php) — semua endpoint dan siapa yang boleh
   memanggilnya.
2. [bootstrap/app.php](../bootstrap/app.php) — apa yang terjadi pada setiap
   permintaan sebelum sampai ke controller.
3. [app/Http/Middleware/JwtMiddleware.php](../app/Http/Middleware/JwtMiddleware.php)
   — cara token dan peran diperiksa.
4. [app/Models/Tree.php](../app/Models/Tree.php) — rumus karbon di
   `hitungCo2()`.
5. [app/Http/Controllers/TreeController.php](../app/Http/Controllers/TreeController.php)
   — contoh controller yang lengkap: validasi, hitung, simpan, catat audit.
6. [app/Models/TreeAdoption.php](../app/Models/TreeAdoption.php) — harga paket,
   masa berlaku, dan nomor sertifikat.

Setelah itu lanjut ke [ARCHITECTURE.md](ARCHITECTURE.md).

## Mau mengubah sesuatu?

| Kalau ingin… | Buka |
|---|---|
| Menambah atau mengubah endpoint | `routes/api.php`, lalu controller-nya |
| Mengubah bentuk tabel | Buat migrasi **baru** di `database/migrations/` |
| Mengubah harga atau masa berlaku paket | `app/Models/TreeAdoption.php` |
| Mengubah rumus karbon | `app/Models/Tree.php`, dan baca [peringatannya](ARCHITECTURE.md#yang-jangan-diubah-sembarangan) |
| Mengubah pesan validasi umum | `lang/id/validation.php` |
| Menambah tugas otomatis | `routes/console.php` |
