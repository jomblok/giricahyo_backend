<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Role baru `kopdes` (Koperasi Desa) = penginput data. `admin` (Koperasi GJR)
// beralih menjadi pemantau + pemutus. Kolom sebelumnya ENUM NOT NULL tanpa default.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE accounts MODIFY role ENUM('admin','farmer','buyer','kopdes') NOT NULL");
    }

    public function down(): void
    {
        // Menyempitkan ENUM saat masih ada nilai 'kopdes' akan gagal / memotong data.
        if (DB::table('accounts')->where('role', 'kopdes')->exists()) {
            throw new \RuntimeException(
                'Tidak bisa rollback: masih ada akun dengan role kopdes. Hapus atau ubah akun tersebut dulu.'
            );
        }

        DB::statement("ALTER TABLE accounts MODIFY role ENUM('admin','farmer','buyer') NOT NULL");
    }
};
