# Cara ikut mengerjakan

Terima kasih sudah membantu. Sebelum mulai, jalankan proyek di laptop Anda
dengan [docs/SETUP.md](docs/SETUP.md), lalu baca
[docs/STRUCTURE.md](docs/STRUCTURE.md#mulai-baca-dari-mana).

## Alur kerja

1. Ambil versi terbaru dan buat cabang baru.

   ```bash
   git switch main
   git pull
   git switch -c fix/nama-singkat
   ```

2. Kerjakan perubahan.
3. Periksa hasilnya ([daftar periksa](#sebelum-membuat-pr)).
4. Commit dan kirim cabang Anda.

   ```bash
   git add nama-berkas
   git commit -m "Perbaiki hitungan gaji per kuartal"
   git push -u origin fix/nama-singkat
   ```

5. Buka Pull Request (PR, permintaan penggabungan kode) ke `main` di GitHub.

> **Jangan langsung push ke `main`.** Setiap push ke `main` langsung masuk ke
> server sungguhan dan menjalankan migrasi.

## Nama cabang

Ikuti pola yang sudah ada di repo:

| Awalan | Untuk | Contoh |
|---|---|---|
| `feat/` | Fitur baru | `feat/ekspor-laporan` |
| `fix/` | Perbaikan | `fix/railway-build` |
| `docs/` | Dokumentasi | `docs/panduan-api` |

## Pesan commit

Riwayat repo memakai dua gaya. Sampai November 2026: gaya Inggris berawalan,
misalnya `fix(auth): …`. Sejak Desember 2026: kalimat pendek berbahasa
Indonesia. **Ikuti gaya terbaru:**

- Satu kalimat pendek yang menyebut hasilnya, tanpa titik di akhir.
- Kalau perlu rincian, beri satu baris kosong lalu tulis poin-poin.

```text
Kopdes bisa menghapus periode ukur yang belum punya pengukuran
```

## Aturan kode

- **Izin akses.** Endpoint dengan `{id}` milik orang lain wajib memakai
  [daftar-putih](docs/ARCHITECTURE.md#pola-pemeriksaan-kepemilikan).
- **Rumus karbon.** Hanya di `Tree::hitungCo2()`.
- **Migrasi.** Buat yang baru, jangan menyunting yang lama. Isi `down()`.
- **Catatan audit.** Perubahan data penting dicatat dengan `Audit::catat()`.
- **Pesan untuk pengguna.** Bahasa Indonesia yang singkat dan menyebut apa yang
  harus dilakukan. Pesan umum ada di `lang/id/validation.php`.
- **Rahasia.** Jangan commit `.env`, kata sandi, token, atau kunci API. Variabel
  baru ditambahkan ke `.env.example` tanpa nilai asli.
- **Dokumentasi.** Kalau endpoint, tabel, atau variabel berubah, perbarui juga
  `docs/`.

Laravel Pint (pemeriksa gaya kode) tersedia:

```bash
vendor/bin/pint --test
```

Perintah itu hanya memeriksa. Saat ini banyak berkas lama belum sesuai, jadi
periksa berkas yang Anda ubah saja. Jangan merapikan seluruh repo di dalam PR
lain, karena perubahannya jadi sulit dibaca.

```bash
vendor/bin/pint --test app/Models/Tree.php
```

TODO: sepakati apakah gaya Pint wajib dipakai.

## Sebelum membuat PR

- [ ] `vendor/bin/phpunit` sudah dijalankan. Satu tes bawaan memang
      [gagal sejak awal](docs/SETUP.md#jalankan-tes); tidak boleh ada kegagalan
      baru.
- [ ] Endpoint yang diubah sudah dicoba dengan peran yang boleh **dan** yang
      tidak boleh.
- [ ] Migrasi sudah dicoba maju dan mundur di basis data laptop.
- [ ] Tidak ada rahasia atau data pribadi yang ikut.

Di PR, tulis: apa yang berubah, alasannya, dan cara mengujinya. Sertakan tangkapan
layar kalau tampilan ikut berubah.

GitHub menjalankan tes otomatis pada setiap PR (`.github/workflows/tests.yml`).
Berkas itu bawaan Laravel dan ikut menjalankan tes yang gagal tadi.

TODO: tentukan siapa yang meninjau dan menggabungkan PR.
