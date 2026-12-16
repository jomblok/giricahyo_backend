# Basis data

Proyek ini memakai MySQL atau MariaDB dengan karakter `utf8mb4`.

## Daftar isi

- [Diagram relasi](#diagram-relasi)
- [Tabel utama](#tabel-utama)
- [Tabel pendukung](#tabel-pendukung)
- [Hal yang perlu diketahui](#hal-yang-perlu-diketahui)
- [Migrasi](#migrasi)
- [Data contoh (seeder)](#data-contoh-seeder)
- [Cadangan](#cadangan)

## Diagram relasi

Garis penuh berarti ada foreign key (pengikat antartabel) di basis data. Garis
putus-putus berarti hubungan itu hanya dijaga oleh kode.

```mermaid
erDiagram
    farmers ||--o{ trees : memiliki
    farmers ||--o{ carbon_salaries : menerima
    trees ||--o{ carbon_measurements : diukur
    trees ||--o{ tree_photos : difoto
    trees ||--o| tree_adoptions : didukung
    buyers ||--o{ tree_adoptions : memegang
    tree_adoptions ||--o{ carbon_fund_income : menghasilkan
    species ||..o{ trees : "nama jenis"
    farmers ||..o{ tree_reports : mengirim
    trees ||..o{ tree_reports : dilaporkan
    accounts ||..o| farmers : linked_id
    accounts ||..o| buyers : linked_id
    accounts ||..o{ notifications : menerima
    accounts ||..o{ audit_logs : melakukan

    accounts {
        string id PK "ACC001"
        string email UK
        string password "hash"
        enum role "admin, kopdes, farmer, buyer"
        string linked_id "ID petani atau pendukung"
        boolean deactivated
    }
    farmers {
        string id PK "F001"
        string name
        string group_coop "boleh kosong"
        text address
        enum status "active, inactive"
    }
    buyers {
        string id PK "B001"
        string name
        string email
        string phone
        string share_token UK "tautan dampak publik"
    }
    species {
        bigint id PK
        string name UK
        string scientific_name
        decimal density_rho
    }
    trees {
        string id PK "GJR-26-001"
        string farmer_id FK
        string species
        decimal dbh_cm
        decimal height_m
        decimal density_rho
        decimal latitude
        decimal longitude
        enum health_status "baik, sedang, buruk"
        date planted_date
        date last_updated
        decimal co2_eq_kg
    }
    carbon_measurements {
        bigint id PK
        string tree_id FK
        date measurement_date
        decimal dbh_cm
        decimal height_m
        decimal co2_eq_kg
        string recorded_by
        string source
    }
    tree_photos {
        bigint id PK
        string tree_id FK
        longtext photo_url
        string caption
        date measurement_date
    }
    tree_reports {
        bigint id PK
        enum type "kondisi, pohon_baru"
        string tree_id
        string farmer_id
        json payload
        enum status "menunggu, disetujui, ditolak"
    }
    tree_adoptions {
        bigint id PK
        string tree_id FK "unik, boleh kosong"
        string buyer_id FK
        string package_name
        string package_tier
        decimal price
        string certificate_no UK
        date adopted_date
        date expires_at
        timestamp verified_at
        timestamp renewal_requested_at
    }
    carbon_fund_income {
        bigint id PK
        bigint tree_adoption_id FK "boleh kosong"
        date date
        string source
        int qty
        decimal unit_price
        decimal total_amount
    }
    carbon_salaries {
        bigint id PK
        string farmer_id FK
        string period "2026-Q3"
        decimal total_co2_kg
        decimal base_salary
        decimal final_salary
    }
    notifications {
        bigint id PK
        string account_id
        string title
        timestamp read_at
    }
    audit_logs {
        bigint id PK
        string account_id
        string action
        string summary
        json meta
    }
```

## Tabel utama

| Tabel | Isi |
|---|---|
| `accounts` | Akun untuk login, beserta perannya |
| `farmers` | Data petani |
| `buyers` | Data pendukung |
| `species` | Katalog jenis pohon dan kepadatan kayunya |
| `trees` | Data pohon dengan ukuran dan CO₂ terakhir |
| `carbon_measurements` | Riwayat pengukuran: ukuran, hasil hitung, siapa yang mencatat, dan asalnya |
| `tree_photos` | Alamat foto pohon |
| `tree_reports` | Laporan petani yang menunggu atau sudah ditinjau |
| `tree_adoptions` | Sertifikat dukungan |
| `carbon_fund_income` | Uang masuk ke dana karbon |
| `fund_distribution` | Persentase pembagian dana, termasuk bagian gaji petani |
| `carbon_salaries` | Gaji petani per kuartal. Satu baris per petani per periode |
| `measurement_cycles` | Periode ukur: nama, tanggal mulai, tanggal selesai, status |
| `notifications` | Notifikasi di dalam aplikasi |
| `audit_logs` | Catatan siapa mengubah apa |

## Tabel pendukung

| Tabel | Isi |
|---|---|
| `certificate_sequences` | Nomor sertifikat terakhir per tahun |
| `tree_sequences` | Nomor pohon terakhir per tahun |
| `id_sequences` | Nomor ID terakhir untuk akun, petani, dan pendukung |
| `users`, `sessions`, `cache`, `jobs`, dan sejenisnya | Bawaan Laravel. Login aplikasi memakai `accounts`, bukan `users` |

## Hal yang perlu diketahui

- `trees.co2_eq_kg` adalah salinan hasil hitung terakhir. Sumbernya
  `Tree::hitungCo2()`. Jangan diubah langsung di basis data.
- `trees.species` menyimpan **nama** jenis, bukan ID-nya.
- Satu pohon hanya bisa punya satu sertifikat. Basic Carbon tidak terikat
  pohon, jadi `tree_id`-nya kosong.
- Pohon yang punya sertifikat tidak bisa dihapus.
- Pemasukan dengan `tree_adoption_id` dibuat otomatis dari sertifikat. Baris ini
  tidak bisa diubah atau dihapus dari menu Dana.
- Pohon hasil survei ber-ID `GJR-L1-…`, `GJR-L2-…`, `GJR-L3-…`. Pohon yang
  didaftarkan lewat aplikasi memakai tahun, misalnya `GJR-26-001`.

## Migrasi

Migrasi adalah berkas yang mencatat perubahan bentuk tabel secara berurutan.

```bash
php artisan migrate:status    # lihat yang sudah dan belum dijalankan
php artisan migrate           # jalankan yang baru
php artisan make:migration nama_perubahan    # buat migrasi baru
```

Aturannya:

1. Jangan menyunting migrasi lama. Buat yang baru.
2. Selalu isi `down()` agar perubahan bisa dibatalkan.
3. Hati-hati dengan migrasi yang mengubah data: begitu masuk `main`, migrasi
   langsung berjalan di server
   ([penjelasan](DEPLOYMENT.md#cara-kerja-deploy)).

> Jangan menjalankan `migrate:fresh`, `migrate:refresh`, atau `migrate:reset` di
> basis data yang berisi data sungguhan. Semuanya menghapus tabel.

Migrasi yang mengubah data, bukan hanya bentuk tabel:

| Migrasi | Isi |
|---|---|
| `2026_10_07_100000_add_provenance_to_carbon_measurements.php` | Pengukuran menyimpan ukuran asalnya, pencatat, dan sumbernya |
| `2026_10_29_000000_recalculate_carbon_with_field_constants.php` | Menghitung ulang CO₂ semua pohon dengan angka tim lapangan. Gaji lama sengaja tidak diubah |
| `2026_10_29_010000_drop_trend_data_and_rename_admin.php` | Menghapus `trend_data`. Grafik tren kini dihitung dari pengukuran |
| `2026_12_08_000000_import_field_photo_documentation.php` | Memasukkan foto dokumentasi lapangan untuk pohon survei |
| `2026_12_16_000100_fix_village_name_on_farmers.php` | Memperbaiki nama desa di alamat petani |

## Data contoh (seeder)

Seeder mengisi basis data dengan data contoh.

```bash
php artisan migrate --seed
```

Urutannya ada di
[database/seeders/DatabaseSeeder.php](../database/seeders/DatabaseSeeder.php):
petani, pendukung, jenis pohon, akun, pohon, pengukuran, gaji, dana, lalu
sertifikat.

- **Hanya untuk basis data kosong.** ID-nya tetap, jadi seeder berhenti dengan
  `Duplicate entry 'F001' for key 'PRIMARY'` kalau data sudah ada.
- Pohon contohnya 10 batang dengan ID seperti `GJR-001-001`. Data survei yang
  sebenarnya masuk lewat `php artisan import:tree-survey`, bukan seeder.

TODO: tulis dari mana anggota baru bisa meminta berkas survei atau cadangan
data.

## Cadangan

```bash
php artisan db:backup
```

Hasilnya masuk ke `storage/app/backups` dan tidak ikut ke Git. Berkas cadangan
berisi data pribadi, jadi jangan dibagikan sembarangan.
