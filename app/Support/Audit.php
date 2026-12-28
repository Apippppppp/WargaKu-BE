<?php

namespace App\Support;

use App\Models\LogAktivitas;
use App\Models\Pengguna;

class Audit
{
    private const LABEL = [
        'AJUKAN_PEMBAYARAN'     => 'Ajukan Pembayaran',
        'KONFIRMASI_PEMBAYARAN' => 'Konfirmasi Pembayaran',
        'TOLAK_PEMBAYARAN'      => 'Tolak Pembayaran',
        'CATAT_PEMBAYARAN_TUNAI' => 'Catat Pembayaran Tunai',
        'TERBITKAN_TAGIHAN'     => 'Terbitkan Tagihan',
        'UBAH_JENIS_IURAN'      => 'Ubah Jenis Iuran',
        'TERBITKAN_PENGUMUMAN'  => 'Terbitkan Pengumuman',
        'TAMBAH_KEGIATAN'       => 'Tambah Kegiatan',
        'UNDANG_ANGGOTA'        => 'Undang Anggota',
        'HAPUS_ANGGOTA'         => 'Hapus Anggota',
        'VERIFIKASI_LINGKUNGAN' => 'Verifikasi Lingkungan',
        'UBAH_KONFIGURASI'      => 'Ubah Konfigurasi Platform',
        'TAMBAH_PENGGUNA'       => 'Tambah Akun Pengurus',
        'UBAH_PENGGUNA'         => 'Ubah Akun Pengurus',
        'UBAH_STATUS_PENGGUNA'  => 'Ubah Status Akun',
    ];

    public static function log(Pengguna $u, string $aksi, ?string $target = null, ?string $detail = null, ?int $lingkunganId = null): void
    {
        LogAktivitas::create([
            'lingkungan_id' => $lingkunganId,
            'pengguna_id'   => $u->id,
            'aksi'          => $aksi,
            'target'        => $target,
            'detail'        => $detail !== null ? mb_substr($detail, 0, 255) : null,
            'created_at'    => now(),
        ]);
    }

    public static function label(string $aksi): string
    {
        return self::LABEL[$aksi] ?? ucwords(strtolower(str_replace('_', ' ', $aksi)));
    }
}
