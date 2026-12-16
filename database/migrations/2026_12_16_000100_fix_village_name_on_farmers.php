<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// "Griya Jati Rasa" adalah nama koperasi, desanya Giricahyo. Hanya alamat yang
// persis sama dengan isian impor yang diubah, jadi suntingan pengurus aman.
return new class extends Migration
{
    private const SALAH = 'Desa Griya Jati Rasa, Purwosari, Gunungkidul';
    private const BENAR = 'Desa Giricahyo, Purwosari, Gunungkidul';

    public function up(): void
    {
        DB::table('farmers')->where('address', self::SALAH)->update(['address' => self::BENAR]);
    }

    public function down(): void
    {
        DB::table('farmers')->where('address', self::BENAR)->update(['address' => self::SALAH]);
    }
};
