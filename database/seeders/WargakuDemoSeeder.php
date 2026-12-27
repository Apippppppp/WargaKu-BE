<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Data contoh WargaKu — idempotent (insertOrIgnore), aman dijalankan setelah
 * import wargaku_database.sql maupun pada database hasil migrate:fresh.
 * Sandi di-hash bcrypt; data SQL asli masih plaintext dan di-hash oleh
 * `php artisan wargaku:hash-passwords`.
 */
class WargakuDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('lingkungan')->insertOrIgnore([
            ['id' => 1, 'nama' => 'RW 07', 'jenis' => 'RW', 'parent_id' => null, 'estimasi_rumah' => 180, 'nama_pemohon' => 'Pak Gunawan', 'tanggal_daftar' => '2024-01-15', 'status' => 'VERIFIED', 'diverifikasi_oleh' => 6, 'diverifikasi_pada' => '2024-01-20 09:00:00'],
            ['id' => 2, 'nama' => 'RT 01 / RW 07', 'jenis' => 'RT', 'parent_id' => 1, 'estimasi_rumah' => 42, 'nama_pemohon' => 'Pak RW 07', 'tanggal_daftar' => '2024-03-01', 'status' => 'VERIFIED', 'diverifikasi_oleh' => 6, 'diverifikasi_pada' => '2024-03-05 09:00:00'],
            ['id' => 3, 'nama' => 'RT 02 / RW 07', 'jenis' => 'RT', 'parent_id' => 1, 'estimasi_rumah' => 38, 'nama_pemohon' => 'Pak RW 07', 'tanggal_daftar' => '2024-04-10', 'status' => 'VERIFIED', 'diverifikasi_oleh' => 6, 'diverifikasi_pada' => '2024-04-12 09:00:00'],
            ['id' => 4, 'nama' => 'RT 03 / RW 07', 'jenis' => 'RT', 'parent_id' => 1, 'estimasi_rumah' => 48, 'nama_pemohon' => 'Pak Bambang', 'tanggal_daftar' => '2024-10-28', 'status' => 'VERIFIED', 'diverifikasi_oleh' => 6, 'diverifikasi_pada' => '2024-10-28 14:20:00'],
            ['id' => 5, 'nama' => 'RT 04 / RW 07', 'jenis' => 'RT', 'parent_id' => 1, 'estimasi_rumah' => 35, 'nama_pemohon' => 'Pak RW 07', 'tanggal_daftar' => '2024-05-20', 'status' => 'VERIFIED', 'diverifikasi_oleh' => 6, 'diverifikasi_pada' => '2024-05-22 09:00:00'],
            ['id' => 6, 'nama' => 'RT 05 / RW 02 Melati', 'jenis' => 'RT', 'parent_id' => null, 'estimasi_rumah' => 35, 'nama_pemohon' => 'Suryono', 'tanggal_daftar' => '2026-10-28', 'status' => 'PENDING', 'diverifikasi_oleh' => null, 'diverifikasi_pada' => null],
            ['id' => 7, 'nama' => 'RW 09 Graha Asri', 'jenis' => 'RW', 'parent_id' => null, 'estimasi_rumah' => 180, 'nama_pemohon' => 'Bambang Tri', 'tanggal_daftar' => '2026-10-29', 'status' => 'PENDING', 'diverifikasi_oleh' => null, 'diverifikasi_pada' => null],
            ['id' => 8, 'nama' => 'RT 02 / RW 04 Cempaka', 'jenis' => 'RT', 'parent_id' => null, 'estimasi_rumah' => 42, 'nama_pemohon' => 'Rinawati', 'tanggal_daftar' => '2026-10-30', 'status' => 'PENDING', 'diverifikasi_oleh' => null, 'diverifikasi_pada' => null],
        ]);

        DB::table('rumah')->insertOrIgnore([
            ['id' => 1, 'lingkungan_id' => 4, 'nomor_rumah' => 'B-14', 'nomor_telepon' => '081234567890', 'status' => 'AKTIF'],
            ['id' => 2, 'lingkungan_id' => 4, 'nomor_rumah' => 'C-02', 'nomor_telepon' => '081987654321', 'status' => 'AKTIF'],
            ['id' => 3, 'lingkungan_id' => 4, 'nomor_rumah' => 'A-05', 'nomor_telepon' => '085611223344', 'status' => 'AKTIF'],
            ['id' => 4, 'lingkungan_id' => 4, 'nomor_rumah' => 'D-08', 'nomor_telepon' => '081399887766', 'status' => 'AKTIF'],
        ]);

        $sandi = Hash::make('demo123');
        $adminSandi = Hash::make('admin123');

        DB::table('pengguna')->insertOrIgnore([
            ['id' => 1, 'lingkungan_id' => 4, 'rumah_id' => 1, 'nama_lengkap' => 'Budi Santoso', 'email' => 'budi@demo.id', 'nomor_telepon' => '081234567890', 'kata_sandi' => $sandi, 'peran' => 'KEPALA_KELUARGA'],
            ['id' => 2, 'lingkungan_id' => 4, 'rumah_id' => 1, 'nama_lengkap' => 'Siti Aminah', 'email' => 'siti@demo.id', 'nomor_telepon' => null, 'kata_sandi' => $sandi, 'peran' => 'ANGGOTA_KELUARGA'],
            ['id' => 3, 'lingkungan_id' => 4, 'rumah_id' => null, 'nama_lengkap' => 'Pak Hendra', 'email' => 'hendra@demo.id', 'nomor_telepon' => null, 'kata_sandi' => $sandi, 'peran' => 'BENDAHARA'],
            ['id' => 4, 'lingkungan_id' => 4, 'rumah_id' => null, 'nama_lengkap' => 'Pak Bambang', 'email' => 'bambang@demo.id', 'nomor_telepon' => null, 'kata_sandi' => $sandi, 'peran' => 'KETUA_RT'],
            ['id' => 5, 'lingkungan_id' => 1, 'rumah_id' => null, 'nama_lengkap' => 'Pak Gunawan', 'email' => 'gunawan@demo.id', 'nomor_telepon' => null, 'kata_sandi' => $sandi, 'peran' => 'KETUA_RW'],
            ['id' => 6, 'lingkungan_id' => null, 'rumah_id' => null, 'nama_lengkap' => 'Super Admin', 'email' => 'super@wargaku.id', 'nomor_telepon' => null, 'kata_sandi' => $adminSandi, 'peran' => 'SUPER_ADMIN'],
            ['id' => 7, 'lingkungan_id' => 4, 'rumah_id' => 2, 'nama_lengkap' => 'Ahmad Subagyo', 'email' => 'ahmad@demo.id', 'nomor_telepon' => '081987654321', 'kata_sandi' => $sandi, 'peran' => 'KEPALA_KELUARGA'],
            ['id' => 8, 'lingkungan_id' => 4, 'rumah_id' => 3, 'nama_lengkap' => 'Dedi Kurniawan', 'email' => 'dedi@demo.id', 'nomor_telepon' => '085611223344', 'kata_sandi' => $sandi, 'peran' => 'KEPALA_KELUARGA'],
            ['id' => 9, 'lingkungan_id' => 4, 'rumah_id' => 4, 'nama_lengkap' => 'Eko Prasetyo', 'email' => 'eko@demo.id', 'nomor_telepon' => '081399887766', 'kata_sandi' => $sandi, 'peran' => 'KEPALA_KELUARGA'],
        ]);

        foreach ([1 => 1, 2 => 7, 3 => 8, 4 => 9] as $rumahId => $penggunaId) {
            DB::table('rumah')->where('id', $rumahId)->whereNull('kepala_keluarga_id')->update(['kepala_keluarga_id' => $penggunaId]);
        }

        DB::table('anggota_keluarga')->insertOrIgnore([
            ['id' => 1, 'rumah_id' => 1, 'pengguna_id' => 1, 'nama_lengkap' => 'Budi Santoso', 'hubungan' => 'KEPALA_KELUARGA', 'status' => 'AKTIF'],
            ['id' => 2, 'rumah_id' => 1, 'pengguna_id' => 2, 'nama_lengkap' => 'Siti Aminah', 'hubungan' => 'LAINNYA', 'status' => 'AKTIF'],
            ['id' => 3, 'rumah_id' => 1, 'pengguna_id' => null, 'nama_lengkap' => 'Ani Budiati', 'hubungan' => 'ISTRI', 'status' => 'AKTIF'],
            ['id' => 4, 'rumah_id' => 1, 'pengguna_id' => null, 'nama_lengkap' => 'Bagus Prasetyo', 'hubungan' => 'ANAK', 'status' => 'MENUNGGU_DITERIMA'],
            ['id' => 5, 'rumah_id' => 2, 'pengguna_id' => 7, 'nama_lengkap' => 'Ahmad Subagyo', 'hubungan' => 'KEPALA_KELUARGA', 'status' => 'AKTIF'],
            ['id' => 6, 'rumah_id' => 3, 'pengguna_id' => 8, 'nama_lengkap' => 'Dedi Kurniawan', 'hubungan' => 'KEPALA_KELUARGA', 'status' => 'AKTIF'],
            ['id' => 7, 'rumah_id' => 4, 'pengguna_id' => 9, 'nama_lengkap' => 'Eko Prasetyo', 'hubungan' => 'KEPALA_KELUARGA', 'status' => 'AKTIF'],
        ]);

        DB::table('undangan_anggota')->insertOrIgnore([
            ['id' => 1, 'rumah_id' => 1, 'nama' => 'Bagus Prasetyo', 'email' => 'bagus.prasetyo@demo.id', 'token' => 'contoh-token-undangan-bagus', 'status' => 'MENUNGGU', 'diundang_oleh' => 1],
        ]);

        DB::table('jenis_iuran')->insertOrIgnore([
            ['id' => 1, 'lingkungan_id' => 4, 'nama' => 'Iuran Keamanan', 'kategori' => 'KEAMANAN', 'nominal' => 100000, 'frekuensi' => 'BULANAN', 'tipe' => 'RUTIN', 'hari_jatuh_tempo' => 10, 'aktif' => 1],
            ['id' => 2, 'lingkungan_id' => 4, 'nama' => 'Iuran Sampah', 'kategori' => 'KEBERSIHAN', 'nominal' => 25000, 'frekuensi' => 'BULANAN', 'tipe' => 'RUTIN', 'hari_jatuh_tempo' => 15, 'aktif' => 1],
            ['id' => 3, 'lingkungan_id' => 4, 'nama' => 'Kas RT', 'kategori' => 'KAS_RT', 'nominal' => 50000, 'frekuensi' => 'BULANAN', 'tipe' => 'RUTIN', 'hari_jatuh_tempo' => 5, 'aktif' => 1],
        ]);

        DB::table('tagihan')->insertOrIgnore([
            ['id' => 1, 'rumah_id' => 1, 'jenis_iuran_id' => 1, 'judul' => 'Iuran keamanan, Oktober 2026', 'kategori' => 'KEAMANAN', 'periode' => '2026-10', 'total' => 75000, 'dibayar' => 75000, 'status' => 'LUNAS', 'jatuh_tempo' => '2026-10-10', 'diterbitkan_oleh' => 4],
            ['id' => 2, 'rumah_id' => 1, 'jenis_iuran_id' => 2, 'judul' => 'Iuran sampah, Oktober 2026', 'kategori' => 'KEBERSIHAN', 'periode' => '2026-10', 'total' => 25000, 'dibayar' => 25000, 'status' => 'LUNAS', 'jatuh_tempo' => '2026-10-15', 'diterbitkan_oleh' => 4],
            ['id' => 3, 'rumah_id' => 1, 'jenis_iuran_id' => 3, 'judul' => 'Iuran kas RT, November 2026', 'kategori' => 'KAS_RT', 'periode' => '2026-11', 'total' => 50000, 'dibayar' => 50000, 'status' => 'LUNAS', 'jatuh_tempo' => '2026-11-05', 'diterbitkan_oleh' => 4],
            ['id' => 4, 'rumah_id' => 1, 'jenis_iuran_id' => 1, 'judul' => 'Iuran keamanan, November 2026', 'kategori' => 'KEAMANAN', 'periode' => '2026-11', 'total' => 100000, 'dibayar' => 55000, 'status' => 'DIBAYAR_SEBAGIAN', 'jatuh_tempo' => '2026-11-10', 'diterbitkan_oleh' => 4],
            ['id' => 5, 'rumah_id' => 1, 'jenis_iuran_id' => 2, 'judul' => 'Iuran sampah, November 2026', 'kategori' => 'KEBERSIHAN', 'periode' => '2026-11', 'total' => 25000, 'dibayar' => 0, 'status' => 'BELUM_DIBAYAR', 'jatuh_tempo' => '2026-11-15', 'diterbitkan_oleh' => 4],
            ['id' => 6, 'rumah_id' => 2, 'jenis_iuran_id' => 1, 'judul' => 'Iuran keamanan, Oktober 2026', 'kategori' => 'KEAMANAN', 'periode' => '2026-10', 'total' => 100000, 'dibayar' => 0, 'status' => 'TERLAMBAT', 'jatuh_tempo' => '2026-10-10', 'diterbitkan_oleh' => 4],
            ['id' => 7, 'rumah_id' => 2, 'jenis_iuran_id' => 2, 'judul' => 'Iuran sampah, Oktober 2026', 'kategori' => 'KEBERSIHAN', 'periode' => '2026-10', 'total' => 25000, 'dibayar' => 0, 'status' => 'TERLAMBAT', 'jatuh_tempo' => '2026-10-15', 'diterbitkan_oleh' => 4],
            ['id' => 8, 'rumah_id' => 2, 'jenis_iuran_id' => 2, 'judul' => 'Iuran sampah, November 2026', 'kategori' => 'KEBERSIHAN', 'periode' => '2026-11', 'total' => 25000, 'dibayar' => 0, 'status' => 'BELUM_DIBAYAR', 'jatuh_tempo' => '2026-11-15', 'diterbitkan_oleh' => 4],
            ['id' => 9, 'rumah_id' => 4, 'jenis_iuran_id' => 3, 'judul' => 'Iuran kas RT, November 2026', 'kategori' => 'KAS_RT', 'periode' => '2026-11', 'total' => 50000, 'dibayar' => 0, 'status' => 'BELUM_DIBAYAR', 'jatuh_tempo' => '2026-11-05', 'diterbitkan_oleh' => 4],
            ['id' => 10, 'rumah_id' => 3, 'jenis_iuran_id' => null, 'judul' => 'Iuran perbaikan gapura', 'kategori' => 'PEMBANGUNAN', 'periode' => '2026-11', 'total' => 50000, 'dibayar' => 0, 'status' => 'DIBATALKAN', 'jatuh_tempo' => '2026-11-01', 'diterbitkan_oleh' => 4],
        ]);

        DB::table('pembayaran')->insertOrIgnore([
            ['id' => 1, 'tagihan_id' => 1, 'pembayar_id' => 1, 'nominal' => 75000, 'metode' => 'TRANSFER', 'referensi_metode' => 'Transfer BCA', 'status' => 'DIKONFIRMASI', 'dibayar_pada' => '2026-10-12 10:00:00', 'dikonfirmasi_oleh' => 3, 'dikonfirmasi_pada' => '2026-10-12 10:15:00'],
            ['id' => 2, 'tagihan_id' => 2, 'pembayar_id' => 1, 'nominal' => 25000, 'metode' => 'TUNAI', 'referensi_metode' => null, 'status' => 'DIKONFIRMASI', 'dibayar_pada' => '2026-10-12 10:05:00', 'dikonfirmasi_oleh' => 3, 'dikonfirmasi_pada' => '2026-10-12 10:15:00'],
            ['id' => 3, 'tagihan_id' => 3, 'pembayar_id' => 1, 'nominal' => 50000, 'metode' => 'TUNAI', 'referensi_metode' => null, 'status' => 'DIKONFIRMASI', 'dibayar_pada' => '2026-11-01 08:00:00', 'dikonfirmasi_oleh' => 3, 'dikonfirmasi_pada' => '2026-11-01 08:10:00'],
            ['id' => 4, 'tagihan_id' => 4, 'pembayar_id' => 1, 'nominal' => 55000, 'metode' => 'TRANSFER', 'referensi_metode' => 'Transfer BCA', 'status' => 'MENUNGGU', 'dibayar_pada' => '2026-11-02 10:15:00', 'dikonfirmasi_oleh' => null, 'dikonfirmasi_pada' => null],
            ['id' => 5, 'tagihan_id' => 8, 'pembayar_id' => 7, 'nominal' => 25000, 'metode' => 'TUNAI', 'referensi_metode' => null, 'status' => 'MENUNGGU', 'dibayar_pada' => '2026-11-18 09:00:00', 'dikonfirmasi_oleh' => null, 'dikonfirmasi_pada' => null],
            ['id' => 6, 'tagihan_id' => 9, 'pembayar_id' => 9, 'nominal' => 50000, 'metode' => 'ONLINE', 'referensi_metode' => 'QRIS (Simulasi)', 'status' => 'MENUNGGU', 'dibayar_pada' => '2026-11-19 20:30:00', 'dikonfirmasi_oleh' => null, 'dikonfirmasi_pada' => null],
        ]);

        DB::table('pengumuman')->insertOrIgnore([
            ['id' => 1, 'lingkungan_id' => 4, 'judul' => 'Rapat Rutin Bulanan RT 03', 'isi' => 'Mengundang seluruh kepala keluarga RT 03 untuk hadir pada rapat rutin bulanan. Agenda: laporan kas, rencana kegiatan, dan pembahasan keamanan lingkungan.', 'lokasi' => 'Balai Warga RT 03', 'tanggal' => '2026-11-14', 'kategori' => 'UNDANGAN', 'status' => 'PUBLISHED', 'dibuat_oleh' => 4, 'dipublikasi_pada' => '2026-11-01 09:00:00'],
            ['id' => 2, 'lingkungan_id' => 4, 'judul' => 'Kerja Bakti Masal Kebersihan Saluran', 'isi' => 'Seluruh warga diharapkan membawa peralatan kebersihan masing-masing. Kegiatan digunakan untuk pembersihan saluran air di seluruh RT 03.', 'lokasi' => 'Lingkungan RT 03', 'tanggal' => '2026-11-08', 'kategori' => 'KEGIATAN', 'status' => 'PUBLISHED', 'dibuat_oleh' => 4, 'dipublikasi_pada' => '2026-11-01 09:05:00'],
            ['id' => 3, 'lingkungan_id' => 4, 'judul' => 'Jadwal Ronda Malam Bulan November', 'isi' => 'Jadwal ronda malam bulan November untuk setiap kelompok siskamling telah diterbitkan. Mohon cek grup warga untuk jadwal giliran Anda.', 'lokasi' => 'Pos Ronda RT 03', 'tanggal' => '2026-11-01', 'kategori' => 'INFORMASI', 'status' => 'DRAFT', 'dibuat_oleh' => 4, 'dipublikasi_pada' => null],
        ]);

        DB::table('kegiatan')->insertOrIgnore([
            ['id' => 1, 'lingkungan_id' => 4, 'judul' => 'Kerja Bakti Lingkungan', 'deskripsi' => 'Pembersihan taman dan saluran air RT 03.', 'tanggal_mulai' => '2026-11-08 07:00:00', 'lokasi' => 'Taman & Saluran Air RT 03', 'pic' => 'Pak Dedi', 'status' => 'RENCANA', 'created_by' => 4],
            ['id' => 2, 'lingkungan_id' => 4, 'judul' => 'Posyandu Lansia & Balita', 'deskripsi' => 'Pemeriksaan kesehatan rutin lansia dan balita.', 'tanggal_mulai' => '2026-11-17 09:00:00', 'lokasi' => 'Posyandu RW 07', 'pic' => 'Ibu Rina', 'status' => 'RENCANA', 'created_by' => 4],
        ]);

        DB::table('log_aktivitas')->insertOrIgnore([
            ['id' => 1, 'lingkungan_id' => 4, 'pengguna_id' => 3, 'aksi' => 'KONFIRMASI_PEMBAYARAN', 'target' => 'Tagihan B-14', 'detail' => 'Nominal Rp75.000 via Transfer BCA', 'created_at' => '2026-10-12 10:15:00'],
            ['id' => 2, 'lingkungan_id' => 4, 'pengguna_id' => 4, 'aksi' => 'TERBITKAN_TAGIHAN', 'target' => 'Periode Nov 2026', 'detail' => 'Total 48 Rumah', 'created_at' => '2026-11-01 08:00:00'],
            ['id' => 3, 'lingkungan_id' => 4, 'pengguna_id' => 4, 'aksi' => 'UBAH_JENIS_IURAN', 'target' => 'Iuran Keamanan', 'detail' => 'Nominal diubah dari Rp75.000 ke Rp100.000', 'created_at' => '2026-10-25 09:00:00'],
            ['id' => 4, 'lingkungan_id' => null, 'pengguna_id' => 6, 'aksi' => 'VERIFIKASI_LINGKUNGAN', 'target' => 'RT 03 / RW 07', 'detail' => 'Status diubah ke VERIFIED', 'created_at' => '2026-10-28 14:20:00'],
        ]);

        DB::table('pengaturan_platform')->insertOrIgnore([
            ['id' => 1, 'nama_platform' => 'WargaKu', 'email_kontak' => 'admin@wargaku.id', 'mode_simulasi' => 1, 'biaya_admin_persen' => 0],
        ]);
    }
}
