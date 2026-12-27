<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tagihan_batch')) {
            Schema::create('tagihan_batch', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('lingkungan_id');
                $table->string('judul', 150);
                $table->enum('kategori', ['KEAMANAN', 'KEBERSIHAN', 'KAS_RT', 'PEMBANGUNAN', 'SOSIAL', 'LAINNYA']);
                $table->text('deskripsi')->nullable();
                $table->string('tujuan', 150)->nullable();
                $table->decimal('nominal', 12, 2);
                $table->char('periode', 7);
                $table->date('jatuh_tempo');
                $table->unsignedBigInteger('diterbitkan_oleh')->nullable();
                $table->dateTime('diterbitkan_pada')->useCurrent();
                $table->foreign('lingkungan_id')->references('id')->on('lingkungan')->onDelete('cascade');
                $table->foreign('diterbitkan_oleh')->references('id')->on('pengguna')->onDelete('set null');
            });
        }

        if (! Schema::hasColumn('tagihan', 'deskripsi')) {
            Schema::table('tagihan', function (Blueprint $table) {
                $table->text('deskripsi')->nullable()->after('judul');
                $table->string('tujuan', 150)->nullable()->after('deskripsi');
                $table->unsignedBigInteger('batch_id')->nullable()->after('jenis_iuran_id');
                $table->foreign('batch_id')->references('id')->on('tagihan_batch')->onDelete('set null');
                $table->index('batch_id');
            });
        }

        if (! Schema::hasColumn('undangan_anggota', 'pengguna_id')) {
            Schema::table('undangan_anggota', function (Blueprint $table) {
                $table->unsignedBigInteger('pengguna_id')->nullable()->after('rumah_id');
                $table->unsignedBigInteger('anggota_keluarga_id')->nullable()->after('pengguna_id');
                $table->dateTime('direspons_pada')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tagihan', 'batch_id')) {
            Schema::table('tagihan', function (Blueprint $table) {
                $table->dropForeign(['batch_id']);
                $table->dropColumn(['deskripsi', 'tujuan', 'batch_id']);
            });
        }
        Schema::dropIfExists('tagihan_batch');
        if (Schema::hasColumn('undangan_anggota', 'pengguna_id')) {
            Schema::table('undangan_anggota', function (Blueprint $table) {
                $table->dropColumn(['pengguna_id', 'anggota_keluarga_id', 'direspons_pada']);
            });
        }
    }
};
