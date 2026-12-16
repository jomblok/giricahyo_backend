# Memasang dan menjalankan backend

Panduan ini membawa Anda dari laptop kosong sampai API berjalan di
`http://127.0.0.1:8000`.

## Daftar isi

- [Prasyarat](#prasyarat)
- [1. Ambil kode](#1-ambil-kode)
- [2. Pasang dependensi](#2-pasang-dependensi)
- [3. Siapkan .env](#3-siapkan-env)
- [4. Siapkan basis data](#4-siapkan-basis-data)
- [5. Jalankan](#5-jalankan)
- [6. Coba masuk](#6-coba-masuk)
- [Jalankan tes](#jalankan-tes)
- [Variabel lingkungan](#variabel-lingkungan)
- [Perintah artisan](#perintah-artisan)
- [Tugas terjadwal](#tugas-terjadwal)
- [Masalah umum](#masalah-umum)

## Prasyarat

| Alat | Versi | Cara memeriksa |
|---|---|---|
| PHP | 8.2.35 ke atas | `php -v` |
| MySQL atau MariaDB | TODO: versi minimum belum ditetapkan di repo | `mysql --version` |
| Git | Bebas | `git --version` |

Composer (pemasang paket PHP) tidak perlu dipasang. Berkas `composer.phar`
sudah ada di repo.

**Kenapa 8.2.35?** `composer.json` menerima PHP 8.2 ke atas, tetapi proyek ini
menetapkan 8.2.35 demi keamanan: versi 8.2.12–8.2.34 tercatat punya celah yang
membuat orang luar bisa menjalankan kode di server (CVE-2026-109618/109619).

Ekstensi PHP berikut harus aktif:

```text
ctype, dom, fileinfo, gd, iconv, mbstring, openssl, pdo_mysql,
simplexml, xmlreader, xmlwriter, zip
```

Periksa dengan `php -m`. Kalau ada yang kurang, buka `php.ini` dan hapus tanda
`;` di depan barisnya, misalnya `;extension=gd` menjadi `extension=gd`.

## 1. Ambil kode

```bash
git clone https://github.com/jomblok/giricahyo_backend.git
cd giricahyo_backend
```

## 2. Pasang dependensi

```bash
php composer.phar install
```

## 3. Siapkan .env

Berkas `.env` berisi pengaturan untuk komputer Anda. Berkas ini tidak masuk
Git.

```bash
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
```

Dua perintah terakhir mengisi `APP_KEY` dan `JWT_SECRET` secara otomatis.

Lalu buka `.env` dan sesuaikan `DB_DATABASE`, `DB_USERNAME`, dan
`DB_PASSWORD`. Arti setiap variabel ada di
[Variabel lingkungan](#variabel-lingkungan).

## 4. Siapkan basis data

Nyalakan MySQL/MariaDB. Buat basis data kosong dengan nama yang sama seperti
`DB_DATABASE`:

```sql
CREATE DATABASE giricahyo_carbon CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Buat tabel dan isi data contoh:

```bash
php artisan migrate --seed
```

Berhasil kalau muncul `Semua data awal berhasil diisi.`

> Jalankan `--seed` **sekali saja, di basis data kosong**. Jangan pernah
> menjalankannya di atas data survei. Penjelasannya ada di
> [DATABASE.md](DATABASE.md#data-contoh-seeder).

Terakhir, buka akses ke foto yang disimpan di laptop:

```bash
php artisan storage:link
```

## 5. Jalankan

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Periksa di peramban: <http://127.0.0.1:8000/api/public/stats>.

Frontend memanggil alamat ini lewat proxy (penerus permintaan) milik Vite,
jadi port-nya harus **8000**. Cara menjalankan frontend ada di
[repositori frontend](https://github.com/jomblok/giricahyo_frontend).

## 6. Coba masuk

Akun contoh untuk keempat peran ada di
[database/seeders/AccountSeeder.php](../database/seeders/AccountSeeder.php).
Saat frontend berjalan di mode pengembangan, halaman login menampilkan tombol
untuk mengisi akun contoh ini.

> Kata sandi akun contoh tertulis di repo, jadi semua orang bisa membacanya.
> Ganti sebelum sistem dipakai sungguhan.

## Jalankan tes

```bash
vendor/bin/phpunit
```

Di Command Prompt Windows, pakai `vendor\bin\phpunit`.

**Keadaan saat ini (16 Desember 2026):** hanya ada dua tes bawaan Laravel,
belum ada tes untuk fitur aplikasi.

| Tes | Hasil |
|---|---|
| `tests/Unit/ExampleTest.php` | Lulus |
| `tests/Feature/ExampleTest.php` | **Gagal.** Tes meminta halaman `/` dan berharap 200, padahal API ini tidak punya halaman `/` (jawabannya 404) |

Jadi satu kegagalan itu bukan karena pemasangan Anda salah.

TODO: ganti tes bawaan dengan tes untuk endpoint yang sebenarnya.

`phpunit.xml` tidak mengatur basis data khusus tes. Tes yang menulis data akan
memakai basis data di `.env` Anda.

## Variabel lingkungan

Semua nilai di bawah hanya contoh. Jangan menaruh nilai asli di dokumen atau
di Git. Kolom **Wajib** berarti harus diisi agar aplikasi berjalan benar.

### Aplikasi

| Nama | Fungsi | Contoh nilai | Wajib |
|---|---|---|---|
| `APP_NAME` | Nama aplikasi | `"Giricahyo Carbon API"` | Tidak |
| `APP_ENV` | Jenis lingkungan. Di server: `production` | `local` | Ya |
| `APP_KEY` | Kunci enkripsi. Diisi `php artisan key:generate` | `base64:contoh-kunci-palsu` | Ya |
| `APP_DEBUG` | Menampilkan rincian galat. Di server **harus** `false` | `true` | Ya |
| `APP_URL` | Alamat API | `http://localhost:8000` | Ya |
| `APP_TIMEZONE` | Zona waktu. Harus WIB agar "hari ini" tidak mundur sehari | `Asia/Jakarta` | Ya |
| `APP_LOCALE` | Bahasa pesan galat | `id` | Ya |
| `APP_FALLBACK_LOCALE` | Bahasa cadangan | `en` | Tidak |
| `SERVER_TIMING` | Menampilkan rincian waktu tiap permintaan | `false` | Tidak |

### Basis data

| Nama | Fungsi | Contoh nilai | Wajib |
|---|---|---|---|
| `DB_CONNECTION` | Jenis basis data | `mysql` | Ya |
| `DB_HOST` | Alamat server basis data | `127.0.0.1` | Ya |
| `DB_PORT` | Port basis data | `3306` | Ya |
| `DB_DATABASE` | Nama basis data | `giricahyo_carbon` | Ya |
| `DB_USERNAME` | Nama pengguna | `root` | Ya |
| `DB_PASSWORD` | Kata sandi. Boleh kosong di laptop | `contoh-sandi-palsu` | Di server |

### Login dan izin akses

| Nama | Fungsi | Contoh nilai | Wajib |
|---|---|---|---|
| `JWT_SECRET` | Kunci pembuat token. Diisi `php artisan jwt:secret` | `contoh-rahasia-palsu` | Ya |
| `JWT_TTL` | Umur token, dalam menit | `1440` (1 hari) | Tidak |
| `JWT_REFRESH_TTL` | Batas pembaruan token, dalam menit | `20160` (14 hari) | Tidak |
| `FRONTEND_URL` | Alamat web yang boleh memanggil API | `http://localhost:5173` | Di server |
| `CORS_ALLOWED_ORIGINS` | Pengganti `FRONTEND_URL` kalau alamatnya lebih dari satu, dipisah koma | `https://contoh.id,https://www.contoh.id` | Tidak |

### Foto

| Nama | Fungsi | Contoh nilai | Wajib |
|---|---|---|---|
| `PHOTO_DISK` | Tempat foto: `public` (laptop) atau `r2` (server) | `public` | Ya |
| `R2_ACCESS_KEY_ID` | Kunci akses Cloudflare R2 | `contoh-kunci-palsu` | Kalau `r2` |
| `R2_SECRET_ACCESS_KEY` | Rahasia akses R2 | `contoh-rahasia-palsu` | Kalau `r2` |
| `R2_BUCKET` | Nama wadah foto di R2 | `foto-contoh` | Kalau `r2` |
| `R2_ENDPOINT` | Alamat API R2 | `https://<ACCOUNT_ID>.r2.cloudflarestorage.com` | Kalau `r2` |
| `R2_PUBLIC_URL` | Alamat publik foto, tanpa `/` di akhir | `https://pub-contoh.r2.dev` | Kalau `r2` |

### Lainnya

| Nama | Fungsi | Contoh nilai | Wajib |
|---|---|---|---|
| `CACHE_STORE` | Tempat simpanan sementara. Pakai `file` agar tidak membebani basis data | `file` | Ya |
| `SESSION_DRIVER` | Tempat sesi Laravel | `file` | Tidak |
| `SESSION_LIFETIME` | Umur sesi, dalam menit | `120` | Tidak |
| `QUEUE_CONNECTION` | Cara menjalankan antrean kerja | `sync` | Tidak |
| `FILESYSTEM_DISK` | Tempat berkas bawaan Laravel | `local` | Tidak |
| `BROADCAST_DRIVER` | Siaran langsung (tidak dipakai) | `log` | Tidak |
| `LOG_CHANNEL`, `LOG_LEVEL`, `LOG_DEPRECATIONS_CHANNEL` | Pengaturan catatan galat | `stack`, `debug`, `null` | Tidak |

Variabel khusus Railway ada di
[DEPLOYMENT.md](DEPLOYMENT.md#variabel-di-railway).

## Perintah artisan

Artisan adalah alat baris perintah Laravel. Perintah berikut dibuat khusus
untuk proyek ini.

| Perintah | Fungsi |
|---|---|
| `php artisan db:backup` | Mencadangkan basis data ke `storage/app/backups`. `--simpan=10` mengatur jumlah cadangan yang disimpan, `--ke=` mengatur foldernya. Butuh `mysqldump` |
| `php artisan export:tree-survey` | Mengekspor data pohon ke CSV. `--ke=` mengatur tujuannya |
| `php artisan import:tree-survey berkas.xlsx --dry-run` | Membaca berkas survei **tanpa** menulis data. Hapus `--dry-run` untuk benar-benar mengimpor |
| `php artisan foto:pindahkan --uji` | Melihat foto yang akan dipindah dari `public` ke `r2`. Hapus `--uji` untuk benar-benar memindahkan |
| `php artisan audit:keamanan` | Memeriksa pengaturan keamanan sebelum dipakai sungguhan |

Cadangkan data sebelum melakukan hal yang berisiko.

## Tugas terjadwal

Jadwalnya ada di [routes/console.php](../routes/console.php):

| Waktu | Perintah |
|---|---|
| Setiap hari, 02.00 | `db:backup --simpan=14` |
| Setiap Senin, 02.30 | `export:tree-survey` |
| Setiap Senin, 03.00 | `audit:keamanan` |

Jadwal hanya berjalan kalau komputer memanggil `php artisan schedule:run`
setiap menit. Contoh pengaturannya untuk Windows dan Linux ada di berkas yang
sama.

## Masalah umum

| Pesan atau gejala | Penyebab | Solusi |
|---|---|---|
| `could not find driver` | Ekstensi `pdo_mysql` mati | Aktifkan `extension=pdo_mysql` di `php.ini` |
| `requires ext-gd` atau `ext-zip` saat `composer install` | Ekstensi belum aktif | Aktifkan `extension=gd` dan `extension=zip` |
| `SQLSTATE[HY000] [2002]` | MySQL belum menyala, atau host/port salah | Nyalakan MySQL, periksa `DB_HOST` dan `DB_PORT` |
| `Unknown database` | Basis data belum dibuat | Ulangi [langkah 4](#4-siapkan-basis-data) |
| `Duplicate entry 'F001' for key 'PRIMARY'` | Seeder dijalankan di basis data yang sudah berisi | Data lama aman. Jangan jalankan seeder lagi |
| `Command "test" is not defined` | Proyek ini tidak memasang `php artisan test` | Pakai `vendor/bin/phpunit` |
| Perubahan `.env` tidak terbaca | Pengaturan lama masih tersimpan | `php artisan config:clear` |
| Foto tidak muncul di laptop | Tautan folder foto belum dibuat | `php artisan storage:link` |
| `mysqldump tidak ditemukan` | Alat MySQL tidak ada di PATH | Tambahkan folder `bin` MySQL ke PATH |
| Login menjawab 429 | Terlalu sering mencoba | Tunggu satu menit |
| API terasa lambat di Windows | OPcache (penyimpan kode siap pakai) mati | Di `php.ini`: `zend_extension=opcache`, `opcache.enable=1`, `opcache.enable_cli=1`. Terukur turun dari ±0,25 detik ke ±0,04 detik per permintaan |
