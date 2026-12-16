<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Models\Account;
use App\Models\Notification;
use App\Models\Tree;
use App\Models\TreeAdoption;
use App\Models\CarbonFundIncome;
use App\Models\Buyer;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TreeAdoptionController extends Controller
{
    // Satu-satunya paket yang boleh dibuat sendiri oleh buyer lewat katalog
    // "Pohon Tersedia untuk Diadopsi" — buyer memilih SATU pohon spesifik,
    // jadi hanya masuk akal untuk paket Tree Adoption ukuran 1 pohon. Basic
    // Carbon/Tourism/ESG tetap harus lewat admin (kontribusi via QRIS/kasir
    // di luar aplikasi, koperasi baru menerbitkan sertifikatnya di sini —
    // lihat PDF "Penguatan Manajemen Bisnis Karbon").
    //
    // KETIGA TINGKATAN Tree Adoption boleh dipilih buyer sendiri, bukan satu.
    //
    // Sebelumnya konstanta ini berisi satu nilai: 'Tree Adoption — 1 Pohon'.
    // Itu nama gaya LAMA, dari sebelum paket dipecah jadi tingkatan. Ketika
    // tingkatan diperkenalkan, halaman admin ikut diperbarui tapi jalur buyer
    // tidak — sehingga dari 13 tingkatan yang ada di katalog, buyer hanya bisa
    // menjangkau satu, dan paket 5 pohon (Rp 700.000) serta 10 pohon
    // (Rp 1.300.000) tidak bisa dibeli sama sekali dari aplikasi.
    //
    // Tourism dan ESG tetap lewat admin, dan itu bukan karena teknis:
    // harganya "mulai dari" dan dirundingkan per kesepakatan, jadi tidak ada
    // angka pasti yang bisa ditagihkan sendiri oleh pembeli.
    private const BUYER_SELF_SERVE_PACKAGE = 'Tree Adoption Package';

    /** Nama gaya lama, tetap diterima supaya tautan/aplikasi lama tidak pecah. */
    private const BUYER_SELF_SERVE_LEGACY = 'Tree Adoption — 1 Pohon';

    /** Tingkatan yang boleh dipilih buyer tanpa lewat koperasi. */
    private const BUYER_SELF_SERVE_TIERS = ['tree_1', 'tree_2', 'tree_3'];

    // GET /api/adoptions — admin saja
    public function index(): JsonResponse
    {
        $adoptions = TreeAdoption::with(['tree.farmer', 'tree.jenis:name,scientific_name', 'buyer'])
                                 ->orderByDesc('adopted_date')
                                 ->get();
        return response()->json($adoptions);
    }
    /**
     * GET /api/adoptions/pohon-saya — pohon PETANI INI yang sudah diadopsi.
     *
     * Petani merawat pohon yang sertifikatnya dijual, tapi sebelum ini tidak
     * punya satu pun layar yang menunjukkan pohon mana saja yang sudah punya
     * pendukung. Itu bagian paling memotivasi dari seluruh program, dan
     * selama ini hanya terlihat oleh pengurus.
     *
     * Yang dikirim sengaja sempit: nama pendukung dan tanggalnya, TANPA harga
     * dan tanpa nomor sertifikat. Berapa yang dibayar pembeli adalah urusan
     * koperasi dengan pembeli; yang menjadi hak petani adalah tahu pohonnya
     * didukung dan oleh siapa.
     */
    public function pohonSaya(Request $request): JsonResponse
    {
        $account = $request->attributes->get('account');

        if ($account->role !== 'farmer') {
            return response()->json(['message' => 'Daftar ini hanya untuk petani.'], 403);
        }

        $idPohon = Tree::where('farmer_id', $account->linked_id)->pluck('id');

        $adopsi = TreeAdoption::whereIn('tree_id', $idPohon)
            ->with('tree:id,species,co2_eq_kg,health_status')
            ->orderByDesc('adopted_date')
            ->limit(200)
            ->get()
            ->map(fn ($a) => [
                'tree_id'      => $a->tree_id,
                'species'      => $a->tree?->species,
                'co2_eq_kg'    => $a->tree?->co2_eq_kg,
                'health_status'=> $a->tree?->health_status,
                'buyer_name'   => $a->buyer_name,
                'adopted_date' => $a->adopted_date,
                // Objek Carbon di dalam array biasa diserialisasi ISO-UTC (lewat
                // cast model tidak), jadi dijadikan string tanggal di sini.
                'expires_at'   => $a->expires_at?->toDateString(),
            ]);

        return response()->json([
            'adoptions'     => $adopsi,
            'total_pohon'   => $idPohon->count(),
            'sudah_diadopsi'=> $adopsi->count(),
        ]);
    }


    // POST /api/adoptions
    // Admin (Koperasi GJR): menerbitkan sertifikat untuk buyer manapun, paket apapun.
    // Kopdes tidak boleh membuat sertifikat — route menolaknya.
    // Buyer: HANYA boleh membuat untuk dirinya sendiri (buyer_id dipaksa dari
    // akun yang login, sama seperti pola self-scoping di TreeController —
    // lihat SETUP_INSTRUCTIONS.md), dan hanya paket Tree Adoption 1 pohon.
    public function store(Request $request): JsonResponse
    {
        $account = $request->attributes->get('account');
        $isBuyer = $account->role === 'buyer';

        // Basic Carbon Contribution = dukungan kolektif ke Dana Karbon, TIDAK
        // terikat pohon (Tarif v2 Tabel 2.1). tree_id yang terkirim diabaikan
        // dan disimpan NULL. Hanya paket Tree Adoption yang wajib memilih pohon.
        $isBasic = str_starts_with((string) $request->input('package_name'), 'Basic Carbon Contribution');

        $rules = [
            'tree_id'      => $isBasic ? 'nullable' : 'required|exists:trees,id|unique:tree_adoptions,tree_id',
            // max: sebelumnya tidak ada sama sekali. Akibatnya kiriman string
            // sepanjang apa pun diteruskan langsung ke kolom varchar, dan
            // pelanggaran panjangnya baru ketahuan sebagai galat SQL mentah
            // (500) — bukan pesan validasi yang bisa dibaca. Batasnya diambil
            // dari kolomnya: package_name varchar(255), package_tier
            // varchar(255), dan source di carbon_fund_income varchar(120) yang
            // menampung 'Sertifikat: ' + package_name.
            'package_name' => 'required|string|max:100',
            'package_tier' => 'nullable|string|max:40',
            // before_or_equal:today — sebelumnya aturannya cuma `date`, jadi
            // tanggal 2099 diterima: sertifikatnya bernomor seri tahun itu
            // (GJR-CERT-2099-0001), berlaku sampai 2100, dan ikut membuat
            // baris pemasukan Dana Karbon bertanggal 2099 juga.
            // Pola ini sudah dipakai TreeReportController pada planted_date;
            // lima field tanggal lain tertinggal tanpa batas sama sekali.
            'adopted_date' => 'required|date|before_or_equal:today',
        ];
        $pesan = [
            'tree_id.required'  => 'Pilih pohon yang akan didukung.',
            'tree_id.exists'    => 'Pohon tidak ditemukan.',
            'tree_id.unique'    => 'Pohon ini sudah punya sertifikat.',
            'package_name.required' => 'Pilih paket lebih dulu.',
            'adopted_date.required'        => 'Isi tanggal.',
            'adopted_date.date'            => 'Tanggal tidak valid.',
            'adopted_date.before_or_equal' => 'Tanggal tidak boleh setelah hari ini.',
            'buyer_id.required' => 'Pilih pendukung lebih dulu.',
            'buyer_id.exists'   => 'Pendukung tidak ditemukan.',
        ];
        // Buyer tidak mengirim buyer_id sama sekali (dipaksa dari token);
        // admin wajib mengirimnya.
        if (!$isBuyer) {
            $rules['buyer_id'] = 'required|exists:buyers,id';
        }
        $validated = $request->validate($rules, $pesan);
        $treeId    = $isBasic ? null : ($validated['tree_id'] ?? null);

        // Hanya dua paket yang dijual (Tarif v2): Basic Carbon Contribution dan
        // Tree Adoption Package. Tingkatnya wajib dikenal, supaya harga dan
        // masa berlaku tidak pernah kosong. Carbon Tourism & ESG/CSR dihapus.
        $tierDikenal = TreeAdoption::resolvePrice($validated['package_name'], $validated['package_tier'] ?? null) !== null;
        $paketDijual = str_starts_with($validated['package_name'], 'Basic Carbon Contribution')
            || $validated['package_name'] === self::BUYER_SELF_SERVE_PACKAGE;
        if (! $isBuyer && (! $paketDijual || ! $tierDikenal)) {
            throw ValidationException::withMessages([
                'package_name' => ['Paket belum tersedia. Pilih Basic Carbon atau Tree Adoption beserta tingkatnya.'],
            ]);
        }

        if ($isBuyer) {
            $nama = $validated['package_name'];
            $tier = $validated['package_tier'] ?? null;

            $namaBoleh = in_array($nama, [self::BUYER_SELF_SERVE_PACKAGE, self::BUYER_SELF_SERVE_LEGACY], true);

            if (! $namaBoleh) {
                throw ValidationException::withMessages([
                    'package_name' => ['Paket "' . $nama . '" hanya bisa diterbitkan Koperasi GJR. Hubungi pengurus.'],
                ]);
            }

            // Nama gaya baru WAJIB menyertakan tingkat — tanpa itu harganya
            // tidak bisa ditentukan dan sertifikat terbit tanpa nilai.
            if ($nama === self::BUYER_SELF_SERVE_PACKAGE && ! in_array($tier, self::BUYER_SELF_SERVE_TIERS, true)) {
                throw ValidationException::withMessages([
                    'package_tier' => ['Pilih TAP Dasar, TAP Plus, atau TAP Premium.'],
                ]);
            }

            $buyerId = $account->linked_id;
        } else {
            $buyerId = $validated['buyer_id'];
        }

        $buyer = Buyer::findOrFail($buyerId);
        $price = TreeAdoption::resolvePrice($validated['package_name'], $validated['package_tier'] ?? null);
        // Masa berlaku ditetapkan SEKARANG dan disimpan, bukan dihitung ulang
        // tiap kali ditampilkan dengan membaca nama paket — lihat catatan di
        // TreeAdoption::resolveExpiry().
        $expiresAt = TreeAdoption::resolveExpiry(
            $validated['package_name'],
            $validated['package_tier'] ?? null,
            $validated['adopted_date']
        );

        return DB::transaction(function () use ($validated, $buyer, $buyerId, $price, $expiresAt, $account, $treeId) {
            $adoption = TreeAdoption::create([
                'tree_id'      => $treeId,
                'buyer_id'     => $buyerId,
                'buyer_name'   => $buyer->name,
                'adopted_date' => $validated['adopted_date'],
                'package_name' => $validated['package_name'],
                'package_tier' => $validated['package_tier'] ?? null,
                'price'        => $price,
                'expires_at'   => $expiresAt,
                // Tahun pada nomornya diambil dari tanggal adopsi, bukan dari
                // tanggal hari ini. Dulu keduanya dicampur — tahunnya dari
                // date('Y') sementara hitungannya dari adopted_date — sehingga
                // sertifikat bertanggal mundur (mis. adopsi Desember lalu yang
                // baru dicatat sekarang) mendapat nomor bertahun ini padahal
                // dokumennya bertahun lalu.
                'certificate_no' => TreeAdoption::generateCertNo($validated['adopted_date']),
            ]);

            // Diterbitkan langsung oleh Koperasi GJR setelah pembayaran
            // dikonfirmasi, jadi sekaligus terverifikasi. Adopsi mandiri buyer
            // tetap menunggu verifikasi admin.
            if ($account->role === 'admin') {
                $adoption->update(['verified_at' => now(), 'verified_by' => $account->id]);
                Notification::kirim(
                    Account::where('role', 'buyer')->where('linked_id', $buyerId)->value('id'),
                    'sertifikat_diverifikasi',
                    'Sertifikat baru diterbitkan',
                    "Sertifikat {$adoption->certificate_no} diterbitkan Koperasi GJR.",
                    '/dukungan'
                );
            }

            // Tautkan otomatis ke Dana Karbon hanya kalau harganya dikenali —
            // ini yang menghubungkan sertifikat dengan pemasukan carbon fund
            // (sebelumnya keduanya benar-benar terpisah, admin harus mencatat
            // dana masuk secara manual tanpa tautan ke sertifikat mana pun).
            if ($price !== null) {
                CarbonFundIncome::create([
                    'date'             => $validated['adopted_date'],
                    // Panjangnya dijaga oleh dua batas yang harus tetap
                    // sejalan: package_name divalidasi maksimal 100 karakter di
                    // atas, awalan 'Sertifikat: ' 12 karakter, jadi paling
                    // panjang 112 — sementara kolom source varchar(120).
                    // Kalau salah satu angka itu diubah, periksa yang lain;
                    // dulu kolomnya 50 dan baris inilah yang membuat seluruh
                    // pembuatan sertifikat gagal (lihat migrasi
                    // widen_source_on_carbon_fund_income_table).
                    'source'           => 'Sertifikat: ' . $validated['package_name'],
                    'qty'              => 1,
                    'unit_price'       => $price,
                    'total_amount'     => $price,
                    'tree_adoption_id' => $adoption->id,
                ]);
            }

            $kerja = $account->role === 'admin' ? 'Menerbitkan' : 'Mengajukan';
            Audit::catat('adoption.create', "{$kerja} sertifikat {$adoption->certificate_no} untuk {$buyer->name}", 'adoption', (string) $adoption->id, [
                'tree_id'      => $adoption->tree_id,
                'package_name' => $adoption->package_name,
                'price'        => $price,
            ]);

            return response()->json([
                'message'  => 'Sertifikat dibuat.',
                'adoption' => $adoption->load(['tree.farmer', 'tree.jenis:name,scientific_name', 'buyer']),
            ], 201);
        });
    }

    // PATCH /api/adoptions/{id}/verify — admin saja. Menandai data karbon
    // sertifikat ini sudah diperiksa/diverifikasi (Template 6 PDF: kolom
    // "Status: Verified"). Sebelumnya "Verified" di dashboard buyer cuma
    // teks statis, tidak pernah benar-benar ada proses di baliknya.
    public function verify(Request $request, string $id): JsonResponse
    {
        $account  = $request->attributes->get('account');
        $adoption = TreeAdoption::findOrFail($id);

        // Atomik: dua klik bersamaan tidak bisa sama-sama "berhasil" dan
        // menimpa verified_at; hanya baris yang BELUM terverifikasi diubah.
        $berubah = TreeAdoption::whereKey($adoption->id)->whereNull('verified_at')
            ->update(['verified_at' => now(), 'verified_by' => $account->id]);

        if ($berubah === 0) {
            return response()->json([
                'message' => "Sertifikat {$adoption->certificate_no} sudah diverifikasi.",
            ], 422);
        }
        $adoption->refresh();

        Notification::kirim(
            Account::where('role', 'buyer')->where('linked_id', $adoption->buyer_id)->value('id'),
            'sertifikat_diverifikasi',
            'Sertifikat Anda terverifikasi',
            $adoption->tree_id
                ? "Sertifikat {$adoption->certificate_no} untuk pohon {$adoption->tree_id} sudah diverifikasi Koperasi GJR."
                : "Sertifikat {$adoption->certificate_no} sudah diverifikasi Koperasi GJR.",
            '/dukungan'
        );

        Audit::catat('adoption.verify', "Memverifikasi sertifikat {$adoption->certificate_no}", 'adoption', (string) $adoption->id, [
            'tree_id'  => $adoption->tree_id,
            'buyer_id' => $adoption->buyer_id,
        ]);

        return response()->json([
            'message'  => 'Sertifikat sudah diverifikasi.',
            'adoption' => $adoption->load(['tree.farmer', 'tree.jenis:name,scientific_name', 'buyer']),
        ]);
    }

    // DELETE /api/adoptions/{id} — admin saja.
    //
    // Menghapus sertifikat TIDAK cukup menghapus satu baris. Saat diterbitkan,
    // sertifikat ikut menulis satu baris pemasukan di carbon_fund_income
    // (lihat store() di atas), dan baris itu HARUS ikut hilang.
    //
    // Foreign key-nya sengaja tidak diandalkan: constraint-nya nullOnDelete,
    // jadi kalau baris sertifikatnya dihapus begitu saja, baris dananya justru
    // BERTAHAN dengan tree_adoption_id menjadi NULL. Akibatnya uangnya tetap
    // terhitung di total Carbon Fund padahal sertifikat sumbernya sudah tidak
    // ada — dan barisnya berubah wujud jadi seolah catatan manual, sehingga
    // tidak ada apa pun yang menandainya sebagai janggal. Karena itu
    // penghapusannya ditulis eksplisit di sini, di dalam satu transaksi.
    //
    // Nomor sertifikatnya TIDAK didaur ulang — certificate_sequences menyimpan
    // nomor terakhir yang pernah dipakai, bukan menghitung baris yang tersisa.
    // Lihat TreeAdoption::generateCertNo().
    public function destroy(string $id): JsonResponse
    {
        $adoption = TreeAdoption::findOrFail($id);

        // $id ikut dibawa ke dalam closure: Audit::catat di bawah memakainya.
        // Dulu hanya $adoption yang dibawa, sehingga setiap penghapusan
        // berakhir 500 "Undefined variable $id" — transaksinya dibatalkan dan
        // sertifikat tidak pernah bisa dihapus sama sekali.
        return DB::transaction(function () use ($adoption, $id) {
            $danaTerhapus = CarbonFundIncome::where('tree_adoption_id', $adoption->id)->sum('total_amount');
            CarbonFundIncome::where('tree_adoption_id', $adoption->id)->delete();

            $nomor  = $adoption->certificate_no;
            $treeId = $adoption->tree_id;
            $adoption->delete();

            Audit::catat('adoption.delete', "Menghapus sertifikat {$nomor}", 'adoption', $id, [
                'tree_id'        => $treeId,
                'dana_dihapus'   => (float) $danaTerhapus,
            ]);

            return response()->json([
                'message'         => "Sertifikat {$nomor} dihapus.",
                'certificate_no'  => $nomor,
                // Dikembalikan supaya frontend bisa memberi tahu persis apa yang
                // ikut berubah, bukan sekadar "berhasil".
                'tree_id'         => $treeId,
                'income_removed'  => (float) $danaTerhapus,
            ]);
        });
    }

    /**
     * POST /api/adoptions/{id}/renew — perpanjang sertifikat yang akan habis.
     *
     * KENAPA MEMPERPANJANG, BUKAN MENERBITKAN SERTIFIKAT BARU. Kolom
     * `tree_adoptions.tree_id` ber-constraint `unique`: satu pohon hanya boleh
     * punya satu baris adopsi. Jadi baris kedua untuk pohon yang sama memang
     * tidak mungkin dibuat tanpa mengubah skema, dan mengubahnya akan
     * merembet ke seluruh kueri yang mengandaikan satu pohon = satu pemilik.
     *
     * Konsekuensinya yang harus disadari: riwayat perpanjangan TIDAK tersimpan
     * sebagai baris sertifikat terpisah. Yang menyimpan jejaknya adalah baris
     * `carbon_fund_income` — satu baris per pembayaran, masing-masing dengan
     * tanggalnya sendiri. Jadi "sudah berapa kali diperpanjang" dijawab dengan
     * menghitung baris pemasukan yang menunjuk sertifikat ini, bukan dari
     * tabel sertifikat.
     *
     * Masa berlakunya disambung dari tanggal habis yang LAMA, bukan dari hari
     * ini — supaya buyer yang memperpanjang lebih awal tidak kehilangan sisa
     * masa yang sudah dibayarnya.
     */
    public function renew(Request $request, int $id): JsonResponse
    {
        $account  = $request->attributes->get('account');
        $adoption = TreeAdoption::findOrFail($id);

        // Daftar-putih: admin (Koperasi GJR), atau buyer pemilik sertifikat itu sendiri.
        $boleh = $account->role === 'admin'
              || ($account->role === 'buyer' && $account->linked_id === $adoption->buyer_id);

        if (! $boleh) {
            return response()->json([
                'message' => 'Anda tidak punya akses untuk memperpanjang sertifikat ini.',
            ], 403);
        }

        // Sertifikat yang belum diverifikasi belum aktif, jadi belum ada masa
        // berlaku yang bisa diperpanjang. Daftar expiring() juga menyembunyikannya.
        if (! $adoption->verified_at) {
            return response()->json([
                'message' => 'Sertifikat ini belum diverifikasi Koperasi GJR. Tunggu verifikasi dulu.',
            ], 422);
        }

        if (! $adoption->expires_at) {
            return response()->json([
                'message' => 'Sertifikat ini tidak ada batas waktunya, jadi tidak perlu diperpanjang.',
            ], 422);
        }

        $rencana = self::rencanaPerpanjangan($adoption);

        if (! $rencana) {
            return response()->json([
                'message' => "Masa paket \"{$adoption->package_name}\" belum terdaftar. Hubungi pengurus Koperasi GJR.",
            ], 422);
        }

        // Pendukung hanya MEMINTA. Masa berlaku dan dana masuk baru berubah
        // setelah admin memeriksa pembayarannya; kalau tidak, satu ketukan
        // mencatat uang yang belum tentu pernah diterima koperasi.
        if ($account->role === 'buyer') {
            $berubah = TreeAdoption::whereKey($adoption->id)->whereNull('renewal_requested_at')
                ->update(['renewal_requested_at' => now()]);

            if ($berubah === 0) {
                return response()->json([
                    'message' => 'Permintaan perpanjangan sudah dikirim. Tunggu Koperasi GJR memeriksa pembayarannya.',
                ], 422);
            }

            Audit::catat('adoption.renew_request', "Meminta perpanjangan sertifikat {$adoption->certificate_no}", 'adoption', (string) $adoption->id);
            Notification::kirimKeRole(
                'admin',
                'minta_perpanjangan',
                'Permintaan perpanjangan sertifikat',
                "{$adoption->buyer_name} meminta perpanjangan {$adoption->certificate_no}. Periksa pembayarannya.",
                '/sertifikat'
            );

            return response()->json([
                'message'  => 'Permintaan perpanjangan terkirim. Masa berlaku bertambah setelah Koperasi GJR memeriksa pembayaran.',
                'adoption' => $adoption->fresh(),
            ]);
        }

        $price = $rencana['price'];

        return DB::transaction(function () use ($adoption, $price, $rencana) {
            $habisBaru = $rencana['habis_baru'];
            $tanggal   = $habisBaru->copy()->locale('id')->translatedFormat('j F Y');

            $habisLama = $adoption->expires_at?->toDateString();
            $adoption->update(['expires_at' => $habisBaru->toDateString(), 'renewal_requested_at' => null]);

            Audit::catat('adoption.renew', "Memperpanjang sertifikat {$adoption->certificate_no} sampai {$habisBaru->toDateString()}", 'adoption', (string) $adoption->id, [
                'expires_at_lama' => $habisLama,
                'expires_at_baru' => $habisBaru->toDateString(),
                'price'           => $price,
            ]);

            if ($price !== null) {
                CarbonFundIncome::create([
                    // Awalan 'Perpanjangan: ' 14 karakter + package_name
                    // maksimal 100 = 114, masih di bawah varchar(120).
                    // Lihat catatan panjang yang sama di store().
                    'date'             => now()->toDateString(),
                    'source'           => 'Perpanjangan: ' . $adoption->package_name,
                    'qty'              => 1,
                    'unit_price'       => $price,
                    'total_amount'     => $price,
                    'tree_adoption_id' => $adoption->id,
                ]);
            }

            Notification::kirim(
                Account::where('role', 'buyer')->where('linked_id', $adoption->buyer_id)->value('id'),
                'sertifikat_diperpanjang',
                'Sertifikat diperpanjang',
                "Sertifikat {$adoption->certificate_no} diperpanjang sampai {$tanggal}.",
                '/dukungan'
            );

            return response()->json([
                'message'    => "Sertifikat {$adoption->certificate_no} diperpanjang sampai {$tanggal}.",
                'adoption'   => $adoption->fresh(),
                'expires_at' => $habisBaru->toDateString(),
            ]);
        });
    }

    /**
     * Rencana perpanjangan satu sertifikat: berapa bulan, berapa harga, dan
     * tanggal berakhir yang baru. Dipakai renew() dan daftar expiring() — satu
     * rumus, supaya dialog konfirmasi di layar selalu persis sama dengan yang
     * dicatat saat tombolnya ditekan.
     *
     * Disambung dari tanggal habis yang LAMA. Kalau sudah terlanjur lewat,
     * dimulai dari hari ini — kalau tidak, pendukung membayar masa yang sudah
     * berlalu.
     */
    private static function rencanaPerpanjangan(TreeAdoption $adoption): ?array
    {
        if (! $adoption->expires_at) {
            return null;
        }

        $bulan = TreeAdoption::resolveMonths($adoption->package_name, $adoption->package_tier);
        if (! $bulan) {
            return null;
        }

        $mulai = \Carbon\Carbon::parse($adoption->expires_at)->startOfDay();
        if ($mulai->lt(\Carbon\Carbon::today())) {
            $mulai = \Carbon\Carbon::today();
        }

        return [
            'months'     => $bulan,
            'price'      => TreeAdoption::resolvePrice($adoption->package_name, $adoption->package_tier),
            'habis_baru' => $mulai->copy()->addMonthsNoOverflow($bulan),
        ];
    }

    /**
     * GET /api/adoptions/expiring — sertifikat yang akan habis dalam N hari.
     *
     * Dipakai dua tempat: daftar admin, dan pengingat untuk buyer. Kopdes ditolak
     * (penjualan bukan urusan Koperasi Desa). Ambangnya
     * 60 hari secara bawaan karena perpanjangan butuh waktu untuk dibicarakan
     * dengan pembeli korporat; buyer perorangan biasanya cukup 30.
     */
    public function expiring(Request $request): JsonResponse
    {
        $account = $request->attributes->get('account');
        $hari    = min(365, max(1, (int) ($request->days ?? 60)));
        $batas   = now()->addDays($hari)->toDateString();

        // Hanya sertifikat yang sudah diverifikasi: yang belum diverifikasi
        // belum aktif, jadi tidak ada "masa berlaku" yang perlu diperpanjang.
        $query = TreeAdoption::with('tree:id,species')
            ->whereNotNull('expires_at')
            ->whereNotNull('verified_at')
            // Permintaan perpanjangan selalu ikut, sejauh apa pun tanggal
            // habisnya, supaya tidak luput dari admin.
            ->where(fn ($q) => $q->whereDate('expires_at', '<=', $batas)->orWhereNotNull('renewal_requested_at'))
            ->orderBy('expires_at');

        if ($account->role === 'buyer') {
            $query->where('buyer_id', $account->linked_id);
        } elseif ($account->role !== 'admin') {
            return response()->json(['message' => 'Anda tidak punya akses ke daftar ini.'], 403);
        }

        $daftar = $query->limit(200)->get();

        // Rincian perpanjangan ikut dikirim agar dialog konfirmasi bisa
        // menampilkan harga, masa tambahan, dan tanggal baru sebelum dibayar.
        $daftar->each(function (TreeAdoption $a) {
            $r = self::rencanaPerpanjangan($a);
            $a->setAttribute('renewal', $r ? [
                'months'         => $r['months'],
                'price'          => $r['price'],
                'new_expires_at' => $r['habis_baru']->toDateString(),
            ] : null);
        });

        return response()->json([
            'adoptions' => $daftar,
            'days'      => $hari,
            // Dipisah supaya antarmuka bisa membedakan "segera habis" dari
            // "sudah telanjur habis" tanpa menghitung ulang tanggal di klien.
            'expired'   => $daftar->filter(fn ($a) => \Carbon\Carbon::parse($a->expires_at)->isPast())->count(),
        ]);
    }
}
