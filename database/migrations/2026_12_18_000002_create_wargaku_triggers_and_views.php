<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trigger sinkronisasi tagihan <-> pembayaran dan view laporan.
 * Dijalankan terpisah dari tabel karena MariaDB tidak mendukung DELIMITER
 * di klien SQL; Laravel mengirim CREATE TRIGGER sebagai satu statement.
 */
return new class extends Migration
{
    private array $triggers = ['trg_pembayaran_setelah_insert', 'trg_pembayaran_setelah_update', 'trg_tagihan_sebelum_update'];

    private array $views = [
        'vw_rumah_dan_warga', 'vw_tagihan_warga', 'vw_antrean_verifikasi',
        'vw_laporan_keuangan', 'vw_rekap_per_rt', 'vw_daftar_tunggakan',
    ];

    public function up(): void
    {
        foreach ($this->triggers as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_pembayaran_setelah_insert
AFTER INSERT ON pembayaran
FOR EACH ROW
BEGIN
  IF NEW.status = 'DIKONFIRMASI' THEN
    UPDATE tagihan SET dibayar = dibayar + NEW.nominal WHERE id = NEW.tagihan_id;
  END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_pembayaran_setelah_update
AFTER UPDATE ON pembayaran
FOR EACH ROW
BEGIN
  IF OLD.status <> NEW.status THEN
    IF NEW.status = 'DIKONFIRMASI' THEN
      UPDATE tagihan SET dibayar = dibayar + NEW.nominal WHERE id = NEW.tagihan_id;
    ELSEIF OLD.status = 'DIKONFIRMASI' AND NEW.status <> 'DIKONFIRMASI' THEN
      UPDATE tagihan SET dibayar = GREATEST(dibayar - NEW.nominal, 0) WHERE id = NEW.tagihan_id;
    END IF;
  END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_tagihan_sebelum_update
BEFORE UPDATE ON tagihan
FOR EACH ROW
BEGIN
  IF NEW.status <> 'DIBATALKAN' THEN
    IF NEW.dibayar >= NEW.total THEN
      SET NEW.status = 'LUNAS';
    ELSEIF NEW.dibayar > 0 THEN
      SET NEW.status = 'DIBAYAR_SEBAGIAN';
    END IF;
  END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE VIEW vw_rumah_dan_warga AS
SELECT r.id AS rumah_id, r.nomor_rumah, kk.nama_lengkap AS kepala_keluarga, r.nomor_telepon,
  (SELECT COUNT(*) FROM anggota_keluarga a WHERE a.rumah_id = r.id AND a.status = 'AKTIF') AS jumlah_anggota,
  (SELECT COUNT(*) FROM tagihan t WHERE t.rumah_id = r.id AND t.status NOT IN ('LUNAS','DIBATALKAN') AND t.jatuh_tempo < CURDATE()) AS jumlah_tunggakan,
  COALESCE((SELECT SUM(t.total - t.dibayar) FROM tagihan t WHERE t.rumah_id = r.id AND t.status NOT IN ('LUNAS','DIBATALKAN') AND t.jatuh_tempo < CURDATE()), 0) AS total_tunggakan
FROM rumah r
LEFT JOIN pengguna kk ON kk.id = r.kepala_keluarga_id
ORDER BY r.nomor_rumah
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE VIEW vw_tagihan_warga AS
SELECT t.id AS tagihan_id, r.nomor_rumah, ji.nama AS jenis_iuran, t.judul, t.kategori, t.periode,
  t.total, t.dibayar, (t.total - t.dibayar) AS sisa_tagihan, t.jatuh_tempo, t.status
FROM tagihan t
JOIN rumah r ON r.id = t.rumah_id
LEFT JOIN jenis_iuran ji ON ji.id = t.jenis_iuran_id
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE VIEW vw_antrean_verifikasi AS
SELECT p.id AS pembayaran_id, r.nomor_rumah, py.nama_lengkap AS pembayar, t.judul AS tagihan,
  p.metode, p.referensi_metode, p.nominal, p.dibayar_pada
FROM pembayaran p
JOIN tagihan t ON t.id = p.tagihan_id
JOIN rumah r ON r.id = t.rumah_id
JOIN pengguna py ON py.id = p.pembayar_id
WHERE p.status = 'MENUNGGU'
ORDER BY p.dibayar_pada
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE VIEW vw_laporan_keuangan AS
SELECT l.id AS lingkungan_id, l.nama AS lingkungan, t.periode,
  SUM(t.total) AS tagihan_terbit, SUM(t.dibayar) AS uang_diterima, SUM(t.total - t.dibayar) AS belum_dibayar
FROM tagihan t
JOIN rumah r ON r.id = t.rumah_id
JOIN lingkungan l ON l.id = r.lingkungan_id
WHERE t.status <> 'DIBATALKAN'
GROUP BY l.id, l.nama, t.periode
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE VIEW vw_rekap_per_rt AS
SELECT l.id AS lingkungan_id, l.nama AS rt, l.parent_id AS rw_id, COUNT(r.id) AS rumah_aktif,
  COALESCE(SUM(t.total), 0) AS tagihan_terbit, COALESCE(SUM(t.dibayar), 0) AS diterima,
  COALESCE(SUM(CASE WHEN t.status NOT IN ('LUNAS','DIBATALKAN') AND t.jatuh_tempo < CURDATE()
                    THEN t.total - t.dibayar ELSE 0 END), 0) AS menunggak
FROM lingkungan l
LEFT JOIN rumah r ON r.lingkungan_id = l.id AND r.status = 'AKTIF'
LEFT JOIN tagihan t ON t.rumah_id = r.id AND t.status <> 'DIBATALKAN'
WHERE l.jenis = 'RT'
GROUP BY l.id, l.nama, l.parent_id
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE VIEW vw_daftar_tunggakan AS
SELECT r.id AS rumah_id, r.nomor_rumah, kk.nama_lengkap AS kepala_keluarga, r.nomor_telepon,
  COUNT(*) AS jumlah_bulan, SUM(t.total - t.dibayar) AS total_tunggakan
FROM tagihan t
JOIN rumah r ON r.id = t.rumah_id
LEFT JOIN pengguna kk ON kk.id = r.kepala_keluarga_id
WHERE t.status NOT IN ('LUNAS','DIBATALKAN') AND t.jatuh_tempo < CURDATE()
GROUP BY r.id, r.nomor_rumah, kk.nama_lengkap, r.nomor_telepon
ORDER BY total_tunggakan DESC
SQL);
    }

    public function down(): void
    {
        foreach ($this->views as $view) {
            DB::unprepared("DROP VIEW IF EXISTS {$view}");
        }
        foreach ($this->triggers as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }
    }
};
