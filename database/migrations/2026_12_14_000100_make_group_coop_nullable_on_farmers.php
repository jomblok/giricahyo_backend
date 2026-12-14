<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Koperasi tidak mengenal "kelompok tani". Kolom farmers.group_coop kini berisi
// LOKASI petani dan boleh kosong (petani baru dari form Tambah Akun tidak
// mengisinya). Nama kolom dan nilai lama (mis. "Lokasi L1") tidak diubah.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->string('group_coop')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Kolom NOT NULL tidak menerima NULL, jadi baris kosong diisi string kosong dulu.
        DB::table('farmers')->whereNull('group_coop')->update(['group_coop' => '']);

        Schema::table('farmers', function (Blueprint $table) {
            $table->string('group_coop')->nullable(false)->change();
        });
    }
};
