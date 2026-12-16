<?php

namespace App\Http\Controllers;

use App\Models\CarbonMeasurement;
use App\Models\Farmer;
use App\Models\MeasurementCycle;
use App\Models\Tree;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeasurementCycleController extends Controller
{
    /**
     * Kemajuan satu periode.
     *
     * Dihitung dari TANGGAL pengukuran, bukan dari tautan ke periode — lihat
     * alasannya di migrasi create_measurement_cycles_table. Konsekuensinya
     * bagus: periode yang dibuat belakangan tetap menghitung pengukuran yang
     * sudah telanjur masuk.
     *
     * $farmerId membatasi perhitungan ke petak satu petani, untuk layar petani.
     */
    private function kemajuan(MeasurementCycle $siklus, ?string $farmerId = null): array
    {
        $pohon = Tree::query();
        if ($farmerId) {
            $pohon->where('farmer_id', $farmerId);
        }
        // Pohon yang baru terdata SETELAH periode berakhir tidak ikut dihitung;
        // kalau ikut, periode yang sudah 100% turun lagi tiap ada pohon baru.
        // created_at tidak dipakai: survei pertama diimpor sesudah periodenya.
        $pohon->whereNotIn('id', CarbonMeasurement::select('tree_id')
            ->groupBy('tree_id')
            ->havingRaw('MIN(measurement_date) > ?', [$siklus->ends_on->toDateString()]));
        $idPohon = $pohon->pluck('id');
        $total   = $idPohon->count();

        // distinct: satu pohon yang diukur dua kali dalam satu periode tetap
        // dihitung satu. Yang ditanyakan "berapa pohon sudah terukur", bukan
        // "berapa kali mengukur".
        $sudah = CarbonMeasurement::whereIn('tree_id', $idPohon)
            ->whereBetween('measurement_date', [
                $siklus->starts_on->toDateString(),
                $siklus->ends_on->toDateString(),
            ])
            // Membetulkan data salah ketik bukan pengukuran di lapangan.
            ->where(fn ($q) => $q->whereNull('source')->orWhereNotIn('source', ['koreksi_kopdes', 'koreksi_admin']))
            ->distinct('tree_id')
            ->count('tree_id');

        return [
            'total'  => $total,
            'sudah'  => $sudah,
            'sisa'   => max(0, $total - $sudah),
            'persen' => $total > 0 ? round($sudah / $total * 100, 1) : 0.0,
        ];
    }

    /**
     * Pesan galat kalau rentang tanggalnya bertumpuk dengan periode lain.
     * Pengukuran dicocokkan lewat tanggal, jadi rentang yang bertumpuk membuat
     * satu pengukuran terhitung di dua periode. Yang dibatalkan diabaikan.
     */
    private function bertumpuk(string $mulai, string $selesai, ?int $kecualiId = null): ?string
    {
        $lain = MeasurementCycle::where('status', '!=', 'dibatalkan')
            ->when($kecualiId, fn ($q) => $q->where('id', '!=', $kecualiId))
            ->whereDate('starts_on', '<=', $selesai)
            ->whereDate('ends_on', '>=', $mulai)
            ->first();

        return $lain
            ? "Tanggalnya bertumpuk dengan {$lain->name} ({$lain->starts_on->format('d/m/Y')} – {$lain->ends_on->format('d/m/Y')}). Pilih tanggal lain."
            : null;
    }

    // GET /api/measurement-cycles
    public function index(Request $request): JsonResponse
    {
        $account = $request->attributes->get('account');

        // Daftar-putih: pengelola (kopdes/admin) dan petani saja.
        //
        // Rutenya memakai middleware 'jwt' biasa supaya petani bisa masuk,
        // dan itu berarti buyer ikut lolos kalau tidak disaring di sini.
        // Kemajuan pengukuran adalah data operasional koperasi — berapa
        // pohon yang belum sempat didatangi petugas — dan bukan urusan
        // pendukung dari luar.
        if (! $account->isPengelola() && $account->role !== 'farmer') {
            return response()->json([
                'message' => 'Periode pengukuran hanya untuk pengurus dan petani.',
            ], 403);
        }

        // Petani melihat kemajuan PETAKNYA SENDIRI, bukan kemajuan desa.
        // Angka desa tidak salah, tapi tidak menjawab pertanyaan yang dia
        // punya: "pohon saya tinggal berapa lagi".
        $farmerId = $account->role === 'farmer' ? $account->linked_id : null;

        $daftar = MeasurementCycle::orderByDesc('starts_on')->limit(50)->get()
            ->map(function (MeasurementCycle $c) use ($farmerId) {
                $c->setAttribute('progress', $this->kemajuan($c, $farmerId));
                return $c;
            });

        return response()->json([
            'cycles' => $daftar,
            'scope'  => $farmerId ? 'petani' : 'koperasi',
        ]);
    }

    // POST /api/measurement-cycles — kopdes saja
    public function store(Request $request): JsonResponse
    {
        $account = $request->attributes->get('account');

        $validated = $request->validate([
            'name'      => 'required|string|max:100',
            'period'    => 'required|string|max:20|unique:measurement_cycles,period',
            'starts_on' => 'required|date',
            // Boleh berakhir di masa depan — periode memang direncanakan ke
            // depan. Yang dilarang hanya berakhir SEBELUM mulai.
            'ends_on'   => 'required|date|after_or_equal:starts_on',
            'notes'     => 'nullable|string|max:1000',
        ], [
            'name.required'          => 'Isi nama periode.',
            'period.required'        => 'Isi kode periode.',
            'period.unique'          => 'Kode periode ini sudah dipakai.',
            'starts_on.required'     => 'Isi tanggal mulai.',
            'ends_on.required'       => 'Isi tanggal selesai.',
            'ends_on.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
        ]);

        if ($pesan = $this->bertumpuk($validated['starts_on'], $validated['ends_on'])) {
            return response()->json(['message' => $pesan], 422);
        }

        $siklus = MeasurementCycle::create([
            ...$validated,
            'status'          => 'berjalan',
            'created_by'      => $account->id ?? null,
            'created_by_name' => $account->name ?? null,
        ]);

        Audit::catat('cycle.create', "Membuka periode pengukuran {$siklus->name}", 'cycle', (string) $siklus->id, [
            'period' => $siklus->period,
        ]);

        $siklus->setAttribute('progress', $this->kemajuan($siklus));

        return response()->json(['message' => 'Periode pengukuran dibuka.', 'cycle' => $siklus], 201);
    }

    // PATCH /api/measurement-cycles/{id} — kopdes saja
    public function update(Request $request, string $id): JsonResponse
    {
        $siklus = MeasurementCycle::findOrFail($id);

        $validated = $request->validate([
            'name'      => 'sometimes|required|string|max:100',
            'starts_on' => 'sometimes|required|date',
            'ends_on'   => 'sometimes|required|date',
            'status'    => 'sometimes|required|in:berjalan,selesai,dibatalkan',
            'notes'     => 'sometimes|nullable|string|max:1000',
        ], [
            'status.in' => 'Pilih status: berjalan, selesai, atau dibatalkan.',
        ]);

        if (empty($validated)) {
            return response()->json(['message' => 'Tidak ada data yang diubah.'], 422);
        }

        // Diperiksa terhadap nilai GABUNGAN, bukan hanya yang dikirim: mengubah
        // salah satu tanggal saja tetap bisa membuat rentangnya terbalik.
        $mulai   = $validated['starts_on'] ?? $siklus->starts_on->toDateString();
        $selesai = $validated['ends_on']   ?? $siklus->ends_on->toDateString();
        if ($selesai < $mulai) {
            return response()->json([
                'message' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
            ], 422);
        }

        // Hanya saat tanggalnya diubah atau periode batal dihidupkan lagi, supaya
        // periode lama yang telanjur bertumpuk tetap bisa ditandai selesai.
        $status = $validated['status'] ?? $siklus->status;
        $perluCek = isset($validated['starts_on']) || isset($validated['ends_on']) || $siklus->status === 'dibatalkan';
        if ($status !== 'dibatalkan' && $perluCek && ($pesan = $this->bertumpuk($mulai, $selesai, $siklus->id))) {
            return response()->json(['message' => $pesan], 422);
        }

        $siklus->update($validated);

        $aksi = match ($validated['status'] ?? null) {
            'selesai'    => 'Menandai selesai',
            'berjalan'   => 'Membuka lagi',
            'dibatalkan' => 'Membatalkan',
            default      => 'Mengubah',
        };

        Audit::catat('cycle.update', "{$aksi} periode pengukuran {$siklus->name}", 'cycle', (string) $siklus->id, [
            'diubah' => array_keys($validated),
        ]);

        $siklus->setAttribute('progress', $this->kemajuan($siklus));

        return response()->json(['message' => 'Periode pengukuran diperbarui.', 'cycle' => $siklus]);
    }

    /**
     * DELETE /api/measurement-cycles/{id} — kopdes saja.
     *
     * Hanya untuk periode yang belum punya pengukuran, mis. salah buat atau
     * sekadar percobaan. Yang sudah ada pengukurannya adalah riwayat
     * monitoring, jadi cukup ditandai selesai.
     */
    public function destroy(string $id): JsonResponse
    {
        $siklus = MeasurementCycle::findOrFail($id);

        if ($this->kemajuan($siklus)['sudah'] > 0) {
            return response()->json([
                'message' => 'Periode ini sudah punya pengukuran, jadi tidak bisa dihapus. Tandai selesai saja.',
            ], 409);
        }

        $siklus->delete();

        Audit::catat('cycle.delete', "Menghapus periode pengukuran {$siklus->name}", 'cycle', (string) $siklus->id, [
            'period'    => $siklus->period,
            'starts_on' => $siklus->starts_on->toDateString(),
            'ends_on'   => $siklus->ends_on->toDateString(),
        ]);

        return response()->json(['message' => 'Periode pengukuran dihapus.']);
    }

    /**
     * GET /api/measurement-cycles/{id}/breakdown — rincian per petani.
     *
     * Pengelola saja: isinya kemajuan setiap petani/lokasi berdampingan, yang
     * bukan urusan satu petani terhadap petani lain.
     */
    public function breakdown(string $id): JsonResponse
    {
        $siklus = MeasurementCycle::findOrFail($id);

        $rincian = Farmer::orderBy('name')->get()->map(function (Farmer $f) use ($siklus) {
            return [
                'farmer_id'  => $f->id,
                'name'       => $f->name,
                'group_coop' => $f->group_coop,
                ...$this->kemajuan($siklus, $f->id),
            ];
        });

        return response()->json([
            'cycle'    => $siklus,
            'progress' => $this->kemajuan($siklus),
            'farmers'  => $rincian,
        ]);
    }
}
