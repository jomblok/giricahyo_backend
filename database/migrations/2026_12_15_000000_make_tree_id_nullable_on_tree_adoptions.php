<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Basic Carbon Contribution adalah dukungan kolektif ke Dana Karbon, TIDAK
// terikat pohon tertentu (Tarif v2 Tabel 2.1: tanpa hak atas pohon). Dulu
// frontend diam-diam memasangkannya ke satu pohon bebas supaya kolom ini
// terisi; akibatnya CO₂ pohon itu terhitung sebagai "dampak" pendukung dan
// pohonnya tak bisa dihapus.
//
// Kolom dibuat nullable. Indeks unik dan foreign key tetap berlaku untuk
// nilai yang terisi (MySQL membolehkan banyak NULL pada indeks unik).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tree_adoptions', function (Blueprint $table) {
            $table->string('tree_id', 20)->nullable()->change();
        });

        // Lepaskan pasangan semu pada sertifikat Basic yang sudah ada.
        DB::table('tree_adoptions')
            ->where('package_name', 'like', 'Basic Carbon%')
            ->update(['tree_id' => null]);
    }

    public function down(): void
    {
        // Sengaja TIDAK mengisi ulang tree_id: pasangan pohon semu itulah
        // yang dibuang. Kolom hanya dikembalikan ke NOT NULL bila memang
        // tidak ada baris tanpa pohon; kalau ada, dibiarkan nullable agar
        // rollback tidak gagal dan tidak mengarang data.
        if (DB::table('tree_adoptions')->whereNull('tree_id')->exists()) {
            return;
        }

        Schema::table('tree_adoptions', function (Blueprint $table) {
            $table->string('tree_id', 20)->nullable(false)->change();
        });
    }
};
