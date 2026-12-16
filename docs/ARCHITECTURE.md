# Cara kerja sistem

## Daftar isi

- [Gambaran besar](#gambaran-besar)
- [Perjalanan satu permintaan](#perjalanan-satu-permintaan)
- [Login dan peran](#login-dan-peran)
- [Alur utama](#alur-utama)
- [Rumus karbon](#rumus-karbon)
- [Paket dukungan](#paket-dukungan)
- [Gaji karbon](#gaji-karbon)
- [Foto pohon](#foto-pohon)
- [Alasan pilihan teknis](#alasan-pilihan-teknis)
- [Yang jangan diubah sembarangan](#yang-jangan-diubah-sembarangan)

## Gambaran besar

```mermaid
flowchart LR
    U[Pengguna] --> F["Frontend React<br/>(Vercel)"]
    Q[Pemindai QR] --> F
    F -->|"/api, JSON"| B["Backend Laravel<br/>(Railway)"]
    B --> D[("MySQL")]
    B -->|simpan foto| R["Cloudflare R2"]
    F -->|"/foto/…"| R
```

| Bagian | Tugas |
|---|---|
| Frontend | Tampilan. Repo: [giricahyo_frontend](https://github.com/jomblok/giricahyo_frontend) |
| Backend (repo ini) | Aturan, perhitungan, dan izin akses |
| MySQL | Menyimpan semua data |
| Cloudflare R2 | Menyimpan berkas foto di server. Di laptop, foto disimpan di `storage/app/public` |

## Perjalanan satu permintaan

```mermaid
sequenceDiagram
    participant F as Frontend
    participant M as Middleware
    participant C as Controller
    participant D as MySQL
    F->>M: Permintaan + token
    M->>M: Baca IP asli, periksa CORS dan batas laju
    M->>D: Cari akun dari token
    alt Token salah, akun nonaktif, atau peran tidak cocok
        M-->>F: 401 atau 403
    else Boleh
        M->>C: Teruskan bersama data akun
        C->>C: Periksa isian (validasi)
        C->>D: Baca atau simpan data
        C->>D: Tulis catatan audit (kalau data berubah)
        C-->>F: Jawaban JSON
    end
```

CORS adalah aturan peramban tentang situs mana yang boleh memanggil API ini.

Urutan middleware ada di [bootstrap/app.php](../bootstrap/app.php). Pesan galat
juga diseragamkan di berkas itu, dalam Bahasa Indonesia.

Batas laju (jumlah permintaan yang dibolehkan):

| Bagian | Batas |
|---|---|
| Semua endpoint | 600 per menit per IP |
| Login | 5 per menit per email dan IP, serta 20 per menit per IP |

## Login dan peran

1. Pengguna mengirim email dan kata sandi ke `POST /api/auth/login`.
2. Backend mengembalikan **JWT**, yaitu token bertanda tangan yang menyimpan
   identitas akun.
3. Frontend mengirim token itu di setiap permintaan lewat header
   `Authorization: Bearer …`.
4. Middleware `jwt` memeriksa token. `jwt:admin,kopdes` berarti hanya dua peran
   itu yang boleh.

Pembagian tugasnya: **kopdes memasukkan data lapangan, admin memantau dan
memutuskan.** Kopdes tidak bisa melihat data pendukung, sertifikat, dan dana.

### Pola pemeriksaan kepemilikan

Endpoint yang menerima `{id}` milik orang lain **wajib** memakai daftar-putih:
sebutkan siapa yang boleh, tolak sisanya.

```php
$account = $request->attributes->get('account');

$boleh = $account->role === 'admin'
      || ($account->role === 'farmer' && $account->linked_id === $id);

if (! $boleh) {
    return response()->json(['message' => '…'], 403);
}
```

Bentuk sebaliknya ("kalau peran X dan bukan miliknya, tolak") pernah dipakai
dan bocor: peran yang lupa disebut jadi lolos.

Identitas selalu diambil dari token, tidak pernah dari data yang dikirim
peramban. `linked_id` menghubungkan akun dengan data petani atau pendukungnya.

## Alur utama

### Dari pohon sampai gaji petani

```mermaid
flowchart TD
    A["Kopdes mendaftarkan pohon<br/>atau menyetujui laporan petani"] --> B["CO₂ dihitung otomatis"]
    B --> C["Pohon punya ID dan QR"]
    C --> D["Pendukung memilih paket,<br/>atau admin membuatkan sertifikat"]
    D --> E["Sertifikat dibuat,<br/>dana karbon tercatat"]
    E --> F["Admin memverifikasi sertifikat"]
    E --> G["Admin menghitung gaji per kuartal"]
    G --> H["Petani melihat gajinya"]
```

Dana dicatat **saat sertifikat dibuat**, bukan saat diverifikasi. Sertifikat
yang dibuat admin langsung terverifikasi.

### Laporan petani

```mermaid
stateDiagram-v2
    [*] --> menunggu: petani mengirim
    menunggu --> disetujui: kopdes setuju
    menunggu --> ditolak: kopdes tolak + alasan
    disetujui --> [*]
    ditolak --> [*]
```

Laporan `kondisi` yang disetujui memperbarui pohon. Laporan `pohon_baru` yang
disetujui mendaftarkan pohon baru. Petani boleh punya paling banyak 20 laporan
yang masih menunggu.

### Perpanjangan sertifikat

Pendukung hanya **meminta** perpanjangan. Masa berlaku dan dana baru berubah
setelah admin menyetujui. Keduanya memakai endpoint yang sama,
`POST /api/adoptions/{id}/renew`; yang membedakan adalah peran pemanggilnya.

## Rumus karbon

Satu-satunya tempat menghitung CO₂ adalah `Tree::hitungCo2()` di
[app/Models/Tree.php](../app/Models/Tree.php).

```text
AGB = 0,0673 × (ρ × D² × H)^0,976     berat bagian pohon di atas tanah (Chave dkk. 2014)
BGB = AGB × 0,26                      berat akar
TB  = AGB + BGB                       berat total
C   = TB × 0,5                        karbon yang tersimpan
CO₂ = C × 44/12                       setara CO₂
```

| Simbol | Arti | Satuan |
|---|---|---|
| `D` | Diameter batang setinggi dada (DBH) | cm |
| `H` | Tinggi pohon | m |
| `ρ` | Kepadatan kayu, dari katalog jenis | g/cm³ |

44/12 adalah perbandingan massa molekul CO₂ terhadap atom karbon. Angka 0,26,
0,5, dan 44/12 sama dengan yang dipakai tim survei lapangan.

Contoh: pohon Jati dengan D = 19 cm, H = 7,5 m, ρ = 0,6.

```text
ρ × D² × H = 0,6 × 19² × 7,5     = 1.624,50
AGB = 0,0673 × 1.624,50^0,976     =    91,55 kg
BGB = 91,55 × 0,26                =    23,80 kg
TB  = 91,55 + 23,80               =   115,36 kg
C   = 115,36 × 0,5                =    57,68 kg
CO₂ = 57,68 × 44/12               =   211,49 kg
```

Angka antara dibulatkan untuk tampilan. Perhitungannya memakai nilai penuh.

## Paket dukungan

Harga dan masa berlaku ada di
[app/Models/TreeAdoption.php](../app/Models/TreeAdoption.php). Harga selalu
ditentukan backend, bukan dikirim frontend.

| Paket | Kode tingkat | Harga | Masa berlaku |
|---|---|---|---|
| Basic Carbon Contribution | `small` | Rp 260.000 | 1 bulan |
| | `standard` | Rp 610.000 | 2 bulan |
| | `plus` | Rp 870.000 | 3 bulan |
| Tree Adoption Package | `tree_1` (TAP Dasar) | Rp 1.240.000 | 6 bulan |
| | `tree_2` (TAP Plus) | Rp 1.365.000 | 9 bulan |
| | `tree_3` (TAP Premium) | Rp 1.500.000 | 12 bulan |

- Basic Carbon tidak terikat ke satu pohon.
- Pendukung hanya bisa memilih sendiri Tree Adoption Package. Basic Carbon
  dibuat oleh admin.
- Kode `tree_5`, `tree_10`, dan nama "Tree Adoption — 1/5/10 Pohon" adalah paket
  lama. Tetap disimpan agar sertifikat lama terbaca.

Frontend punya salinan daftar harga untuk ditampilkan. Kalau harga berubah,
ubah di **kedua** repo.

## Gaji karbon

Dihitung admin per kuartal lewat `POST /api/carbon-salaries/compute`.

```text
dana gaji   = uang masuk di kuartal itu × persentase gaji
gaji pokok  = dana gaji × (CO₂ pohon petani ÷ CO₂ semua pohon)
gaji akhir  = gaji pokok × (1 + jumlah insentif % ÷ 100)
```

- Persentase gaji diambil dari tabel `fund_distribution`. Data contohnya 80%.
- Kalau tidak ada dana di kuartal itu, perhitungan ditolak (422).
- Menghitung ulang kuartal yang sama akan **mengganti** hasil sebelumnya.
- `preview: true` menampilkan hasil tanpa menyimpan.

## Foto pohon

- Foto diubah ke WebP dalam dua ukuran: 1024 px untuk dilihat penuh dan 320 px
  untuk daftar.
- `PHOTO_DISK` menentukan tempatnya: `public` (laptop) atau `r2` (server).
- Di server **harus** `r2`, karena disk Railway terhapus setiap deploy.

## Alasan pilihan teknis

Hanya alasan yang tertulis di kode atau riwayat proyek.

| Pilihan | Alasan |
|---|---|
| Foto disimpan sebagai berkas, bukan di basis data | 1.000 foto membuat basis data ±215 MB, dan satu balasan API membengkak dari 1,1 KB ke 2,2 MB |
| Cache memakai `file` | Bawaan Laravel menulis ke MySQL pada setiap permintaan |
| Nomor sertifikat dan ID dari tabel nomor urut yang dikunci | Dua orang yang menyimpan bersamaan tidak mendapat nomor kembar |
| Koordinat publik dibulatkan ke 3 desimal (±110 m) | Letak persis lahan petani tidak bisa dipetakan orang luar |
| Data publik pohon tidak menyertakan foto dan alamat petani | Melindungi data pribadi petani |

## Yang jangan diubah sembarangan

- **`Tree::hitungCo2()`**. Jangan membuat perhitungan kedua di tempat lain. Kalau
  angkanya diubah, buat migrasi yang menghitung ulang data lama. Contohnya
  `2026_10_29_000000_recalculate_carbon_with_field_constants.php`.
- **`TreeAdoption::generateCertNo()`**. Nomor `GJR-CERT-{TAHUN}-{NNNN}` diambil
  dari tabel `certificate_sequences`. Nomor yang pernah dipakai tidak dipakai
  ulang.
- **`FIXED_PACKAGE_PRICES`**. Berisi nama paket lama. Kalau dihapus, harga
  sertifikat lama menjadi kosong.
- **Migrasi lama**. Jangan disunting. Buat migrasi baru.
