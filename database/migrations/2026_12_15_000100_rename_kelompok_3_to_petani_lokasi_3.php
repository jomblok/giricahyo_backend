<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Nama petani Lokasi 3 dulu "Kelompok 3", tidak seragam dengan "Petani Lokasi 1"
// dan "Petani Lokasi 2". Hanya baris yang namanya persis "Kelompok 3" yang
// diubah, jadi nama yang sudah disunting pengurus tidak tersentuh.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('accounts')->where('name', 'Kelompok 3')->update(['name' => 'Petani Lokasi 3']);
        DB::table('farmers')->where('name', 'Kelompok 3')->update(['name' => 'Petani Lokasi 3']);
    }

    public function down(): void
    {
        DB::table('accounts')->where('name', 'Petani Lokasi 3')->update(['name' => 'Kelompok 3']);
        DB::table('farmers')->where('name', 'Petani Lokasi 3')->update(['name' => 'Kelompok 3']);
    }
};
