<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Terisi = pendukung meminta perpanjangan dan menunggu Koperasi GJR memeriksa
// pembayarannya. Dikosongkan lagi saat admin menyetujui.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tree_adoptions', function (Blueprint $table) {
            $table->timestamp('renewal_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tree_adoptions', function (Blueprint $table) {
            $table->dropColumn('renewal_requested_at');
        });
    }
};
