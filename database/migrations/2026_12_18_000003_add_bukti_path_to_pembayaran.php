<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bukti pembayaran disimpan di private storage; kolom ini hanya menyimpan
 * path relatifnya. Ditambahkan di luar wargaku_database.sql sesuai kebutuhan
 * verifikasi pembayaran (lihat WARGAKU_FE_UPDATE_GUIDE.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pembayaran', 'bukti_path')) {
            Schema::table('pembayaran', function (Blueprint $table) {
                $table->string('bukti_path', 255)->nullable()->after('referensi_metode');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pembayaran', 'bukti_path')) {
            Schema::table('pembayaran', function (Blueprint $table) {
                $table->dropColumn('bukti_path');
            });
        }
    }
};
