<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Models\Buyer;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class BuyerController extends Controller
{
    // GET /api/buyers
    public function index(): JsonResponse
    {
        return response()->json(Buyer::orderBy('name')->get());
    }

    // GET /api/buyers/{id} — dashboard data untuk buyer yang login
    /**
     * POST /api/buyers/{id}/share — menerbitkan (atau mengganti) token berbagi.
     *
     * Menerbitkan ulang MENCABUT tautan lama: itulah cara buyer membatalkan
     * halaman yang terlanjur tersebar. Jadi tombolnya harus mengatakan itu,
     * bukan sekadar "buat tautan".
     */
    public function terbitkanToken(Request $request, string $id): JsonResponse
    {
        $account = $request->attributes->get('account');

        if ($account->role !== 'admin' && !($account->role === 'buyer' && $account->linked_id === $id)) {
            return response()->json(['message' => 'Anda tidak punya akses untuk mengubah tautan ini.'], 403);
        }

        $buyer = Buyer::findOrFail($id);
        $adaTautanLama = $buyer->share_token !== null;
        // 48 karakter hex: cukup panjang untuk tidak bisa ditebak, dan tetap
        // muat di satu baris saat tautannya disalin lewat pesan.
        $buyer->update(['share_token' => bin2hex(random_bytes(24))]);

        Audit::catat('buyer.share_token', "Menerbitkan tautan dampak publik untuk {$buyer->name}", 'buyer', $buyer->id);

        return response()->json([
            // "Tautan lama tidak berlaku" hanya benar kalau memang ada tautan lama.
            'message' => $adaTautanLama
                ? 'Tautan baru dibuat. Tautan lama tidak berlaku lagi.'
                : 'Tautan dibuat. Anda bisa membagikannya.',
            'token'   => $buyer->share_token,
            'replaced' => $adaTautanLama,
        ]);
    }

    /**
     * DELETE /api/buyers/{id}/share — mencabut tautan tanpa membuat yang baru.
     */
    public function cabutToken(Request $request, string $id): JsonResponse
    {
        $account = $request->attributes->get('account');

        if ($account->role !== 'admin' && !($account->role === 'buyer' && $account->linked_id === $id)) {
            return response()->json(['message' => 'Anda tidak punya akses untuk mengubah tautan ini.'], 403);
        }

        $buyer = Buyer::findOrFail($id);
        $buyer->update(['share_token' => null]);

        Audit::catat('buyer.share_revoke', "Mencabut tautan dampak publik {$buyer->name}", 'buyer', $buyer->id);

        return response()->json(['message' => 'Tautan dicabut. Tidak ada lagi yang bisa membukanya.']);
    }

    /**
     * GET /api/dampak-publik/{token} — TANPA LOGIN.
     *
     * Yang dikirim sengaja sangat sempit: nama pendukung (yang memang ingin
     * ditampilkan oleh pemilik tautan), jumlah pohon, total CO2, dan daftar
     * jenis pohon. TIDAK ADA harga, nomor sertifikat, nama petani, koordinat,
     * atau ID pohon — halaman ini bisa dibuka siapa saja yang menerima
     * tautannya, termasuk yang diteruskan ke orang lain.
     */
    public function dampakPublik(string $token): JsonResponse
    {
        $buyer = Buyer::where('share_token', $token)->first();

        // 404, bukan 403: token yang salah tidak boleh bisa dibedakan dari
        // token yang tidak ada, supaya tidak bisa dipakai menebak.
        if (! $buyer) {
            return response()->json(['message' => 'Tautan tidak ditemukan atau sudah dicabut.'], 404);
        }

        // Hanya sertifikat yang sudah diverifikasi yang dihitung sebagai
        // dampak. Pohon dan CO₂ hanya datang dari paket Tree Adoption (yang
        // punya pohon); Basic Carbon adalah dukungan kolektif tanpa pohon,
        // jadi hanya dihitung sebagai jumlah kontribusi.
        $adopsi = \App\Models\TreeAdoption::where('buyer_id', $buyer->id)
            ->whereNotNull('verified_at')
            ->with('tree:id,species,co2_eq_kg')
            ->get();
        $berpohon = $adopsi->filter(fn ($a) => $a->tree !== null);

        return response()->json([
            'buyer_name'   => $buyer->name,
            'tree_count'   => $berpohon->count(),
            'total_co2_kg' => round($berpohon->sum(fn ($a) => (float) ($a->tree->co2_eq_kg ?? 0)), 2),
            'collective_count' => $adopsi->count() - $berpohon->count(),
            'species'      => $berpohon->pluck('tree.species')->filter()->unique()->values(),
            'since'        => $adopsi->min('adopted_date'),
            'village'      => 'Desa Giricahyo, Purwosari, Gunungkidul',
            'cooperative'  => 'Koperasi Griya Jati Rasa',
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $account = $request->attributes->get('account');

        // Daftar-putih — lihat catatan panjang di FarmerController::show().
        // Cacat yang sama pernah ada di sini: akun petani memanggil
        // GET /buyers/B001 dan menerima HTTP 200 berisi email buyer beserta
        // seluruh sertifikatnya.
        // Admin saja yang boleh melihat buyer mana pun: kopdes sengaja ditolak
        // (penjualan dan buyer bukan urusan Koperasi Desa).
        $boleh = $account->role === 'admin'
              || ($account->role === 'buyer' && $account->linked_id === $id);

        if (! $boleh) {
            return response()->json(['message' => 'Anda tidak punya akses ke data pendukung ini.'], 403);
        }

        // Foto dibatasi 4 terbaru PER POHON, dan ini yang paling kritis di
        // seluruh aplikasi.
        //
        // Foto disimpan sebagai data URI base64 (~220 KB per foto), dan
        // endpoint ini memuat foto untuk SETIAP pohon yang didukung buyer
        // sekaligus. Tanpa batas, buyer dengan 10 pohon berisi 10 foto
        // menerima ~22 MB dalam satu balasan — halaman dukungan praktis tidak
        // bisa dibuka dari ponsel di lapangan.
        //
        // Empat cukup untuk kartu perkembangan di dasbor; linimasa penuh ada
        // di halaman pohonnya sendiri. Perbaikan sesungguhnya (menyimpan foto
        // sebagai berkas, bukan base64) dicatat di SECURITY.md.
        $buyer = Buyer::with([
            'adoptions.tree.farmer',
            'adoptions.tree.jenis:name,scientific_name',
            'adoptions.tree.photos' => fn ($q) => $q->orderByDesc('measurement_date')->limit(4),
        ])->findOrFail($id);

        $adoptions = $buyer->adoptions->map(fn($a) => [
            'id'             => $a->id,
            'tree_id'        => $a->tree_id,
            'adopted_date'   => $a->adopted_date,
            // Masa berlaku dari server (diperbarui saat perpanjang) dan status
            // verifikasi: tanpa keduanya kartu di layar menebak dari durasi
            // paket dan menganggap sertifikat yang belum diverifikasi aktif.
            'expires_at'     => $a->expires_at?->toDateString(),
            'verified_at'    => $a->verified_at?->toIso8601String(),
            'package_name'   => $a->package_name,
            // Tingkat dan harga ikut dikirim supaya kartu adopsi bisa
            // menuliskan "5 Pohon" alih-alih nama paket mentah. Nama paket
            // sendiri sama untuk ketiga tingkat ("Tree Adoption Package"),
            // jadi tanpa package_tier label di layar tidak bisa dibedakan.
            'package_tier'   => $a->package_tier,
            'price'          => $a->price,
            'certificate_no' => $a->certificate_no,
            'buyer_name'     => $a->buyer_name,
            'tree'           => $a->tree,
            'farmer'         => $a->tree?->farmer,
            'photos'         => $a->tree?->photos ?? [],
        ]);

        $buyer->unsetRelation('adoptions');   // sudah ada di 'adoptions' di bawah; jangan kirim dua kali

        // Dampak hanya dari sertifikat yang SUDAH diverifikasi dan berpohon
        // (Tree Adoption). Basic Carbon tidak punya pohon, dan sertifikat
        // yang menunggu verifikasi belum menambah apa pun.
        $hariIni      = now()->toDateString();
        $terverifikasi = $adoptions->filter(fn ($a) => $a['verified_at'] !== null);
        $berpohon     = $terverifikasi->filter(fn ($a) => $a['tree'] !== null);

        return response()->json([
            'buyer'       => $buyer,
            'adoptions'   => $adoptions->values(),
            'total_co2_kg'=> round($berpohon->sum(fn($a) => $a['tree']->co2_eq_kg ?? 0), 2),
            'trees_supported'      => $berpohon->count(),
            'active_certificates'  => $terverifikasi
                ->filter(fn ($a) => $a['expires_at'] === null || $a['expires_at'] >= $hariIni)
                ->count(),
            'pending_certificates' => $adoptions->count() - $terverifikasi->count(),
        ]);
    }
}
