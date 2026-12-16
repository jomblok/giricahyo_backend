# API

Semua endpoint diawali `/api`. Di laptop, alamat lengkapnya
`http://127.0.0.1:8000/api`.

## Daftar isi

- [Aturan umum](#aturan-umum)
- [Kode jawaban](#kode-jawaban)
- [Masuk dan akun saat ini](#masuk-dan-akun-saat-ini)
- [Data publik](#data-publik)
- [Pohon](#pohon)
- [Laporan petani](#laporan-petani)
- [Jenis pohon](#jenis-pohon)
- [Periode ukur](#periode-ukur)
- [Petani](#petani)
- [Pendukung](#pendukung)
- [Sertifikat](#sertifikat)
- [Dana karbon](#dana-karbon)
- [Gaji karbon](#gaji-karbon)
- [Ringkasan](#ringkasan)
- [Notifikasi](#notifikasi)
- [Akun](#akun)
- [Catatan audit](#catatan-audit)

## Aturan umum

- Permintaan dan jawaban memakai JSON. Kirim header `Accept: application/json`,
  dan `Content-Type: application/json` kalau ada isi.
- Selain login dan data publik, semua endpoint butuh token:
  `Authorization: Bearer <token>`.
- Tanggal memakai format `YYYY-MM-DD`.
- Semua contoh di halaman ini memakai data karangan.

Arti kolom **Akses**:

| Tulisan | Arti |
|---|---|
| publik | Tanpa login |
| semua | Semua peran yang sudah masuk. Isi datanya dibatasi sesuai peran |
| admin, kopdes, petani, pendukung | Hanya peran yang disebut |

Di bagian parameter, tanda `?` berarti boleh kosong.

Untuk melihat daftar endpoint langsung dari kode:

```bash
php artisan route:list --path=api
```

## Kode jawaban

| Kode | Arti |
|---|---|
| 200 | Berhasil |
| 201 | Data baru dibuat |
| 401 | Belum masuk, token kedaluwarsa, atau kata sandi salah |
| 403 | Peran tidak berhak, atau akun dinonaktifkan |
| 404 | Data tidak ditemukan |
| 409 | Data tidak bisa dihapus karena masih dipakai |
| 422 | Isian salah, atau aturan tidak terpenuhi |
| 429 | Terlalu banyak permintaan |
| 500 | Galat di server |

Semua galat punya `message`. Galat isian juga punya `errors` per kolom:

```json
{
  "message": "Isian belum benar. Periksa lagi lalu coba kirim.",
  "errors": {
    "dbh_cm": ["Isi diameter batang."]
  }
}
```

## Masuk dan akun saat ini

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| POST | `/auth/login` | publik | Masuk dan mendapat token |
| GET | `/auth/me` | semua | Melihat akun yang sedang masuk |
| POST | `/auth/logout` | semua | Keluar dan mematikan token |

Login dibatasi 5 percobaan per menit untuk setiap email.

Contoh masuk:

```bash
curl -X POST http://127.0.0.1:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"email":"nama@contoh.id","password":"kata-sandi-anda"}'
```

```json
{
  "token": "<token>",
  "token_type": "bearer",
  "expires_in": 86400,
  "user": {
    "id": "ACC010",
    "name": "Koperasi Desa Contoh",
    "email": "nama@contoh.id",
    "role": "kopdes",
    "linked_id": null
  }
}
```

`expires_in` dalam detik. `linked_id` berisi ID petani atau pendukung, dan
kosong untuk admin dan kopdes.

## Data publik

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/public/stats` | publik | Angka ringkas untuk halaman login. Disimpan 5 menit |
| GET | `/trees/{id}/public` | publik | Data pohon dari QR |
| GET | `/dampak-publik/{token}` | publik | Dampak satu pendukung lewat tautan yang dibagikan |

`GET /public/stats`:

```json
{
  "total_trees": 10,
  "total_co2_kg": 2500.5,
  "total_species": 2,
  "species_co2_share": [0.4, 0.6]
}
```

`GET /trees/GJR-26-001/public`:

```json
{
  "tree": {
    "id": "GJR-26-001",
    "species": "Jati",
    "farmer_name": "Petani Contoh",
    "dbh_cm": 19,
    "height_m": 7.5,
    "health_status": "baik",
    "planted_date": "2015-01-01",
    "last_updated": "2026-12-16",
    "latitude": -8.001,
    "longitude": 110.401,
    "co2_eq_kg": 211.49
  },
  "farmer": { "name": "Petani Contoh" },
  "photos": []
}
```

Koordinat sengaja dibulatkan dan `photos` sengaja selalu kosong, untuk
melindungi petani.

## Pohon

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/trees` | semua | Daftar pohon. Saringan: `farmer_id?`, `health_status?`, `species?` |
| GET | `/trees/map` | semua | Data ringkas untuk peta. Saringan: `farmer_id?` |
| GET | `/trees/available` | admin, pendukung | Pohon yang belum punya sertifikat |
| GET | `/trees/{id}` | semua | Rincian satu pohon |
| GET | `/trees/{id}/growth` | semua | Riwayat pengukuran untuk grafik |
| POST | `/trees` | kopdes | Menambah pohon |
| PATCH | `/trees/{id}` | kopdes | Mengubah data pohon |
| PATCH | `/trees/{id}/health` | kopdes | Mengubah kondisi pohon |
| DELETE | `/trees/{id}` | kopdes | Menghapus pohon. Ditolak (409) kalau punya sertifikat |
| POST | `/trees/{id}/photos` | kopdes, petani | Menambah foto, boleh sekaligus ukuran baru |

Petani hanya melihat pohonnya sendiri. Pendukung hanya melihat pohon yang
didukungnya. Kopdes tidak menerima data sertifikat.

### Menambah pohon

| Parameter | Aturan |
|---|---|
| `farmer_id` | ID petani yang ada |
| `species` | Nama jenis, maksimal 50 huruf |
| `dbh_cm` | 0,1–999 |
| `height_m` | 0,1–150 |
| `density_rho` | 0,1–1,5 |
| `latitude` | -90 sampai 90 |
| `longitude` | -180 sampai 180 |
| `health_status` | `baik`, `sedang`, atau `buruk` |
| `planted_date` | Tidak boleh setelah hari ini |

`PATCH /trees/{id}` memakai aturan yang sama. Kirim hanya yang berubah.

Permintaan `POST /trees`:

```json
{
  "farmer_id": "F001",
  "species": "Jati",
  "dbh_cm": 19,
  "height_m": 7.5,
  "density_rho": 0.6,
  "latitude": -8.0012,
  "longitude": 110.4012,
  "health_status": "baik",
  "planted_date": "2015-01-01"
}
```

Jawaban `201` (dipersingkat). CO₂ dihitung oleh backend:

```json
{
  "message": "Pohon ditambahkan.",
  "tree": { "id": "GJR-26-001", "species": "Jati", "co2_eq_kg": 211.49 },
  "carbon": {
    "dbh_cm": 19,
    "height_m": 7.5,
    "density_rho": 0.6,
    "agb_kg": 91.55,
    "bgb_kg": 23.8,
    "total_biomass_kg": 115.36,
    "carbon_stock_kg": 57.68,
    "co2_eq_kg": 211.49
  },
  "qr_url": "http://localhost:8000/pohon/GJR-26-001"
}
```

### Menambah foto

| Parameter | Aturan |
|---|---|
| `photo_url` | Tautan `http(s)` atau gambar base64 (`data:image/…`), maksimal 2.000.000 huruf |
| `caption?` | Keterangan foto |
| `measurement_date?` | Tanggal foto |
| `dbh_cm?`, `height_m?` | Ukuran baru |

Satu pohon maksimal punya 40 foto.

## Laporan petani

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/reports` | admin, kopdes, petani | Daftar laporan. Saringan: `status?` |
| GET | `/reports/{id}` | semua | Rincian satu laporan |
| POST | `/reports` | petani | Mengirim laporan |
| PATCH | `/reports/{id}/review` | kopdes | Menyetujui atau menolak |

`status` berisi `menunggu`, `disetujui`, atau `ditolak`.

Parameter `POST /reports`:

| Parameter | Aturan |
|---|---|
| `type` | `kondisi` atau `pohon_baru` |
| `note?` | Maksimal 500 huruf |
| `photo_url?` | Sama seperti foto pohon |
| `tree_id`, `health_status` | Untuk `kondisi` |
| `species`, `dbh_cm`, `height_m`, `latitude`, `longitude`, `planted_date` | Untuk `pohon_baru` |

Kalau petani punya 20 laporan yang masih menunggu, kiriman baru ditolak (429).

Parameter `PATCH /reports/{id}/review`:

| Parameter | Aturan |
|---|---|
| `keputusan` | `setuju` atau `tolak` |
| `review_note` | Wajib kalau menolak, maksimal 500 huruf |
| `density_rho?` | 0,1–1,5. Diperlukan kalau jenisnya belum ada di katalog |

```json
{ "keputusan": "tolak", "review_note": "Foto buram. Mohon kirim ulang." }
```

## Jenis pohon

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/species` | semua | Katalog jenis pohon |
| POST | `/species` | kopdes | Menambah jenis |
| PATCH | `/species/{id}` | kopdes | Mengubah jenis |
| DELETE | `/species/{id}` | kopdes | Menghapus. Ditolak (409) kalau masih dipakai |

| Parameter | Aturan |
|---|---|
| `name` | Unik, maksimal 50 huruf |
| `scientific_name` | Nama Latin, maksimal 150 huruf |
| `density_rho` | 0,1–1,5 |
| `density_source?`, `density_reference?` | Sumber angka kepadatan kayu |

## Periode ukur

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/measurement-cycles` | admin, kopdes, petani | Daftar periode dan kemajuannya |
| GET | `/measurement-cycles/{id}/breakdown` | admin, kopdes | Kemajuan per petani |
| POST | `/measurement-cycles` | kopdes | Membuat periode |
| PATCH | `/measurement-cycles/{id}` | kopdes | Mengubah, menutup, atau membuka lagi |
| DELETE | `/measurement-cycles/{id}` | kopdes | Menghapus. Ditolak (409) kalau sudah ada pengukuran |

| Parameter | Aturan |
|---|---|
| `name` | Maksimal 100 huruf |
| `period` | Unik, maksimal 20 huruf |
| `starts_on`, `ends_on` | Tanggal. Selesai tidak boleh sebelum mulai |
| `notes?` | Maksimal 1.000 huruf |
| `status` | Hanya saat mengubah: `berjalan`, `selesai`, atau `dibatalkan` |

## Petani

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/farmers` | admin, kopdes | Daftar petani |
| GET | `/farmers/perbandingan` | admin, kopdes | Perbandingan antarpetani. `stale_days?` = batas hari "lama tidak diukur", bawaannya 90 |
| GET | `/farmers/{id}` | admin, kopdes, petani itu sendiri | Rincian, pohon, dan gaji |
| GET | `/farmers/{id}/profil-publik` | semua | Profil ringkas. Pendukung hanya bisa melihat petani yang pohonnya ia dukung |
| PATCH | `/farmers/{id}/status` | kopdes | Mengubah status: `active` atau `inactive` |

Petani baru dibuat lewat [akun](#akun) dengan peran `farmer`.

## Pendukung

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/buyers` | admin | Daftar pendukung |
| GET | `/buyers/{id}` | admin, pendukung itu sendiri | Rincian dan sertifikatnya |
| POST | `/buyers/{id}/share` | admin, pendukung itu sendiri | Membuat tautan dampak publik. Tautan lama tidak berlaku lagi |
| DELETE | `/buyers/{id}/share` | admin, pendukung itu sendiri | Mencabut tautan |

## Sertifikat

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/adoptions` | admin | Semua sertifikat |
| POST | `/adoptions` | admin, pendukung | Membuat sertifikat |
| PATCH | `/adoptions/{id}/verify` | admin | Memverifikasi |
| DELETE | `/adoptions/{id}` | admin | Menghapus, beserta dananya |
| GET | `/adoptions/expiring` | admin, pendukung | Yang akan habis atau minta diperpanjang. `days?` 1–365, bawaannya 60 |
| POST | `/adoptions/{id}/renew` | admin, pendukung pemiliknya | Pendukung: meminta. Admin: memperpanjang |
| GET | `/adoptions/pohon-saya` | petani | Pohon petani yang sudah didukung |

Parameter `POST /adoptions`:

| Parameter | Aturan |
|---|---|
| `package_name` | `Tree Adoption Package`, atau nama yang diawali `Basic Carbon Contribution` (admin saja) |
| `package_tier` | `tree_1`, `tree_2`, `tree_3`, atau `small`, `standard`, `plus` |
| `tree_id` | Pohon yang belum punya sertifikat. Tidak dipakai untuk Basic Carbon |
| `buyer_id` | Wajib untuk admin. Untuk pendukung diambil dari token |
| `adopted_date` | Tidak boleh setelah hari ini |

Harga dan masa berlaku ditentukan backend
([daftar paket](ARCHITECTURE.md#paket-dukungan)).

Permintaan dari admin:

```json
{
  "tree_id": "GJR-26-001",
  "buyer_id": "B001",
  "package_name": "Tree Adoption Package",
  "package_tier": "tree_1",
  "adopted_date": "2026-12-16"
}
```

Jawaban `201` (dipersingkat):

```json
{
  "message": "Sertifikat dibuat.",
  "adoption": {
    "id": 1,
    "tree_id": "GJR-26-001",
    "certificate_no": "GJR-CERT-2026-0001",
    "price": "1240000.00",
    "expires_at": "2027-06-16"
  }
}
```

## Dana karbon

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/carbon-fund/summary` | admin | Total, per sumber, per paket, dan pembagiannya |
| GET | `/carbon-fund/distribution` | admin | Pembagian dana |
| GET | `/carbon-fund/income` | admin | Daftar uang masuk. Saringan: `dari?`, `sampai?`, `month?`, `year?` |
| POST | `/carbon-fund/income` | admin | Mencatat uang masuk |
| PATCH | `/carbon-fund/income/{id}` | admin | Mengubah catatan |
| DELETE | `/carbon-fund/income/{id}` | admin | Menghapus catatan |
| GET | `/carbon-fund/transparansi` | admin, petani | Ringkasan dana satu tahun. `year?` |

| Parameter | Aturan |
|---|---|
| `date` | Tidak boleh setelah hari ini |
| `source` | Maksimal 120 huruf |
| `qty` | Bilangan bulat, minimal 1 |
| `unit_price` | Minimal 0 |

Catatan yang berasal dari sertifikat tidak bisa diubah atau dihapus (422).

## Gaji karbon

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/carbon-salaries` | admin, kopdes | Daftar gaji. Saringan: `period?` |
| POST | `/carbon-salaries/compute` | admin | Menghitung gaji satu kuartal |

| Parameter | Aturan |
|---|---|
| `period` | Tahun dan kuartal, misalnya `2026-Q3` |
| `preview?` | `true` = hanya melihat hasil, tidak disimpan |
| `incentives?` | Per ID petani: `social`, `ecological`, `participation`, masing-masing 0–100 persen |

```json
{
  "period": "2026-Q3",
  "preview": true,
  "incentives": {
    "F001": { "social": 5, "ecological": 0, "participation": 10 }
  }
}
```

Jawaban pratinjau:

```json
{
  "period": "2026-Q3",
  "dana_masuk": 1240000,
  "dana_gaji": 992000,
  "persen": 80,
  "jumlah_petani": 3,
  "sudah_ada": false
}
```

`sudah_ada: true` berarti gaji periode itu pernah dihitung dan akan diganti.

## Ringkasan

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/dashboard/summary` | admin, kopdes | Angka utama. Data penjualan hanya untuk admin |
| GET | `/dashboard/trend` | admin, kopdes | Jumlah pohon dan CO₂ per tahun |

## Notifikasi

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/notifications` | semua | 50 notifikasi terbaru milik sendiri dan jumlah yang belum dibaca |
| PATCH | `/notifications/{id}/read` | semua | Menandai satu sudah dibaca |
| PATCH | `/notifications/read-all` | semua | Menandai semua sudah dibaca |

## Akun

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/accounts` | admin | Daftar akun. `termasuk_nonaktif?` menyertakan yang nonaktif |
| POST | `/accounts` | admin | Membuat akun |
| PATCH | `/accounts/{id}/deactivate` | admin | Menonaktifkan |
| PATCH | `/accounts/{id}/activate` | admin | Mengaktifkan lagi |
| PATCH | `/accounts/{id}/password` | admin | Mengganti kata sandi |

Parameter `POST /accounts`:

| Parameter | Aturan |
|---|---|
| `name` | Maksimal 100 huruf |
| `email` | Belum dipakai akun lain |
| `password` | Minimal 8 karakter, ada huruf dan angka |
| `role` | `admin`, `kopdes`, `farmer`, atau `buyer` |
| `group_coop?`, `address?` | Untuk petani |
| `phone?` | Untuk pendukung |

Membuat akun `farmer` atau `buyer` sekaligus membuat data petani atau
pendukungnya.

Untuk mengganti kata sandi, kirim `password`. Kalau itu akun sendiri, kirim
juga `current_password`.

## Catatan audit

| Metode | Endpoint | Akses | Fungsi |
|---|---|---|---|
| GET | `/audit-logs` | admin | Daftar perubahan, terbaru di atas |

| Parameter | Aturan |
|---|---|
| `per_page?` | Bawaannya 50, maksimal 200 |
| `page?` | Nomor halaman |
| `action?`, `subject_type?`, `subject_id?`, `account_id?` | Saringan |
| `dari?`, `sampai?` | Rentang tanggal |
