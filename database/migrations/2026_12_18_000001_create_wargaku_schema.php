<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Skema baseline WargaKu (12 tabel) — cerminan wargaku_database.sql.
 * Idempotent (IF NOT EXISTS) agar aman dijalankan setelah import SQL manual.
 *
 * ponytail: DDL disalin dari file SQL acuan. Bila file SQL berubah, migration
 * ini harus ikut diperbarui; alternatifnya adalah mengelola skema hanya lewat SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS lingkungan (
  id                  INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  nama                VARCHAR(100)     NOT NULL,
  jenis               ENUM('RT','RW')  NOT NULL,
  parent_id           INT UNSIGNED     NULL,
  alamat              VARCHAR(255)     NULL,
  estimasi_rumah      INT UNSIGNED     NOT NULL DEFAULT 0,
  nama_pemohon        VARCHAR(100)     NULL,
  tanggal_daftar      DATE             NULL,
  status              ENUM('PENDING','VERIFIED','DITOLAK','NONAKTIF') NOT NULL DEFAULT 'PENDING',
  diverifikasi_oleh   BIGINT UNSIGNED  NULL,
  diverifikasi_pada   DATETIME         NULL,
  created_at          DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_lingkungan_status (status),
  CONSTRAINT fk_lingkungan_parent FOREIGN KEY (parent_id)
    REFERENCES lingkungan (id) ON DELETE SET NULL
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS rumah (
  id                  INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  lingkungan_id       INT UNSIGNED     NOT NULL,
  nomor_rumah         VARCHAR(20)      NOT NULL,
  nomor_telepon       VARCHAR(20)      NULL,
  status              ENUM('AKTIF','NONAKTIF','KOSONG') NOT NULL DEFAULT 'AKTIF',
  kepala_keluarga_id  BIGINT UNSIGNED  NULL,
  created_at          DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rumah_nomor (lingkungan_id, nomor_rumah),
  KEY idx_rumah_status (status),
  CONSTRAINT fk_rumah_lingkungan FOREIGN KEY (lingkungan_id)
    REFERENCES lingkungan (id) ON DELETE CASCADE
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS pengguna (
  id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  lingkungan_id   INT UNSIGNED     NULL,
  rumah_id        INT UNSIGNED     NULL,
  nama_lengkap    VARCHAR(100)     NOT NULL,
  email           VARCHAR(150)     NOT NULL,
  nomor_telepon   VARCHAR(20)      NULL,
  kata_sandi      VARCHAR(255)     NOT NULL,
  peran           ENUM('KEPALA_KELUARGA','ANGGOTA_KELUARGA','BENDAHARA',
                       'KETUA_RT','KETUA_RW','SUPER_ADMIN') NOT NULL,
  status          ENUM('AKTIF','NONAKTIF') NOT NULL DEFAULT 'AKTIF',
  created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pengguna_email (email),
  KEY idx_pengguna_peran (peran),
  CONSTRAINT fk_pengguna_lingkungan FOREIGN KEY (lingkungan_id)
    REFERENCES lingkungan (id) ON DELETE SET NULL,
  CONSTRAINT fk_pengguna_rumah FOREIGN KEY (rumah_id)
    REFERENCES rumah (id) ON DELETE SET NULL
) ENGINE=InnoDB
SQL);

        if (! $this->hasConstraint('rumah', 'fk_rumah_kepala')) {
            DB::unprepared(<<<'SQL'
ALTER TABLE rumah
  ADD CONSTRAINT fk_rumah_kepala FOREIGN KEY (kepala_keluarga_id)
    REFERENCES pengguna (id) ON DELETE SET NULL
SQL);
        }

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS anggota_keluarga (
  id            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  rumah_id      INT UNSIGNED     NOT NULL,
  pengguna_id   BIGINT UNSIGNED  NULL,
  nama_lengkap  VARCHAR(100)     NOT NULL,
  hubungan      ENUM('KEPALA_KELUARGA','ISTRI','SUAMI','ANAK','LAINNYA') NOT NULL,
  status        ENUM('AKTIF','MENUNGGU_DITERIMA','NONAKTIF') NOT NULL DEFAULT 'AKTIF',
  created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_anggota_rumah (rumah_id),
  CONSTRAINT fk_anggota_rumah FOREIGN KEY (rumah_id)
    REFERENCES rumah (id) ON DELETE CASCADE,
  CONSTRAINT fk_anggota_pengguna FOREIGN KEY (pengguna_id)
    REFERENCES pengguna (id) ON DELETE SET NULL
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS undangan_anggota (
  id            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  rumah_id      INT UNSIGNED     NOT NULL,
  nama          VARCHAR(100)     NOT NULL,
  email         VARCHAR(150)     NOT NULL,
  token         VARCHAR(64)      NOT NULL,
  status        ENUM('MENUNGGU','DITERIMA','DITOLAK','KADALUARSA') NOT NULL DEFAULT 'MENUNGGU',
  diundang_oleh BIGINT UNSIGNED  NOT NULL,
  diundang_pada DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_undangan_token (token),
  KEY idx_undangan_status (status),
  CONSTRAINT fk_undangan_rumah FOREIGN KEY (rumah_id)
    REFERENCES rumah (id) ON DELETE CASCADE,
  CONSTRAINT fk_undangan_pengundang FOREIGN KEY (diundang_oleh)
    REFERENCES pengguna (id) ON DELETE CASCADE
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS jenis_iuran (
  id                INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  lingkungan_id     INT UNSIGNED     NOT NULL,
  nama              VARCHAR(100)     NOT NULL,
  kategori          ENUM('KEAMANAN','KEBERSIHAN','KAS_RT','PEMBANGUNAN','SOSIAL','LAINNYA') NOT NULL,
  nominal           DECIMAL(12,2)    NOT NULL,
  frekuensi         ENUM('BULANAN','TAHUNAN','SEKALI') NOT NULL DEFAULT 'BULANAN',
  tipe              ENUM('RUTIN','INSIDENTAL') NOT NULL DEFAULT 'RUTIN',
  hari_jatuh_tempo  TINYINT UNSIGNED NOT NULL DEFAULT 10,
  aktif             TINYINT(1)       NOT NULL DEFAULT 1,
  created_at        DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_jenis_lingkungan (lingkungan_id),
  CONSTRAINT fk_jenis_lingkungan FOREIGN KEY (lingkungan_id)
    REFERENCES lingkungan (id) ON DELETE CASCADE
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS tagihan (
  id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  rumah_id        INT UNSIGNED     NOT NULL,
  jenis_iuran_id  INT UNSIGNED     NULL,
  judul           VARCHAR(150)     NOT NULL,
  kategori        ENUM('KEAMANAN','KEBERSIHAN','KAS_RT','PEMBANGUNAN','SOSIAL','LAINNYA') NOT NULL,
  periode         CHAR(7)          NOT NULL,
  total           DECIMAL(12,2)    NOT NULL,
  dibayar         DECIMAL(12,2)    NOT NULL DEFAULT 0,
  status          ENUM('BELUM_DIBAYAR','DIBAYAR_SEBAGIAN','LUNAS','TERLAMBAT','DIBATALKAN')
                  NOT NULL DEFAULT 'BELUM_DIBAYAR',
  jatuh_tempo     DATE             NOT NULL,
  diterbitkan_oleh BIGINT UNSIGNED NULL,
  diterbitkan_pada DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tagihan_rutin (rumah_id, jenis_iuran_id, periode),
  KEY idx_tagihan_status (status, jatuh_tempo),
  KEY idx_tagihan_periode (periode),
  CONSTRAINT fk_tagihan_rumah FOREIGN KEY (rumah_id)
    REFERENCES rumah (id) ON DELETE CASCADE,
  CONSTRAINT fk_tagihan_jenis FOREIGN KEY (jenis_iuran_id)
    REFERENCES jenis_iuran (id) ON DELETE SET NULL,
  CONSTRAINT fk_tagihan_penerbit FOREIGN KEY (diterbitkan_oleh)
    REFERENCES pengguna (id) ON DELETE SET NULL
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS pembayaran (
  id                BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  tagihan_id        BIGINT UNSIGNED  NOT NULL,
  pembayar_id       BIGINT UNSIGNED  NOT NULL,
  nominal           DECIMAL(12,2)    NOT NULL,
  metode            ENUM('TUNAI','TRANSFER','ONLINE') NOT NULL,
  referensi_metode  VARCHAR(100)     NULL,
  status            ENUM('MENUNGGU','DIKONFIRMASI','DITOLAK') NOT NULL DEFAULT 'MENUNGGU',
  catatan           VARCHAR(255)     NULL,
  dibayar_pada      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  dikonfirmasi_oleh BIGINT UNSIGNED  NULL,
  dikonfirmasi_pada DATETIME         NULL,
  PRIMARY KEY (id),
  KEY idx_pembayaran_status (status),
  KEY idx_pembayaran_tagihan (tagihan_id),
  CONSTRAINT fk_pembayaran_tagihan FOREIGN KEY (tagihan_id)
    REFERENCES tagihan (id) ON DELETE CASCADE,
  CONSTRAINT fk_pembayaran_pembayar FOREIGN KEY (pembayar_id)
    REFERENCES pengguna (id) ON DELETE CASCADE,
  CONSTRAINT fk_pembayaran_konfirmator FOREIGN KEY (dikonfirmasi_oleh)
    REFERENCES pengguna (id) ON DELETE SET NULL
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS pengumuman (
  id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  lingkungan_id   INT UNSIGNED     NOT NULL,
  judul           VARCHAR(150)     NOT NULL,
  isi             TEXT             NULL,
  lokasi          VARCHAR(150)     NULL,
  tanggal         DATE             NULL,
  kategori        ENUM('INFORMASI','UNDANGAN','PERINGATAN','KEGIATAN') NOT NULL DEFAULT 'INFORMASI',
  status          ENUM('DRAFT','PUBLISHED') NOT NULL DEFAULT 'DRAFT',
  dibuat_oleh     BIGINT UNSIGNED  NOT NULL,
  dipublikasi_pada DATETIME        NULL,
  created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pengumuman_lingkungan (lingkungan_id, status),
  CONSTRAINT fk_pengumuman_lingkungan FOREIGN KEY (lingkungan_id)
    REFERENCES lingkungan (id) ON DELETE CASCADE,
  CONSTRAINT fk_pengumuman_pembuat FOREIGN KEY (dibuat_oleh)
    REFERENCES pengguna (id) ON DELETE CASCADE
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS kegiatan (
  id            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  lingkungan_id INT UNSIGNED     NOT NULL,
  judul         VARCHAR(150)     NOT NULL,
  deskripsi     TEXT             NULL,
  tanggal_mulai DATETIME         NOT NULL,
  lokasi        VARCHAR(150)     NULL,
  pic           VARCHAR(100)     NULL,
  status        ENUM('RENCANA','BERLANGSUNG','SELESAI','DIBATALKAN') NOT NULL DEFAULT 'RENCANA',
  created_by    BIGINT UNSIGNED  NULL,
  created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_kegiatan_lingkungan (lingkungan_id, tanggal_mulai),
  CONSTRAINT fk_kegiatan_lingkungan FOREIGN KEY (lingkungan_id)
    REFERENCES lingkungan (id) ON DELETE CASCADE,
  CONSTRAINT fk_kegiatan_pembuat FOREIGN KEY (created_by)
    REFERENCES pengguna (id) ON DELETE SET NULL
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS log_aktivitas (
  id            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  lingkungan_id INT UNSIGNED     NULL,
  pengguna_id   BIGINT UNSIGNED  NOT NULL,
  aksi          VARCHAR(50)      NOT NULL,
  target        VARCHAR(150)     NULL,
  detail        VARCHAR(255)     NULL,
  created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_log_lingkungan (lingkungan_id, created_at),
  KEY idx_log_pengguna (pengguna_id),
  CONSTRAINT fk_log_lingkungan FOREIGN KEY (lingkungan_id)
    REFERENCES lingkungan (id) ON DELETE SET NULL,
  CONSTRAINT fk_log_pengguna FOREIGN KEY (pengguna_id)
    REFERENCES pengguna (id) ON DELETE CASCADE
) ENGINE=InnoDB
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS pengaturan_platform (
  id                TINYINT UNSIGNED NOT NULL DEFAULT 1,
  nama_platform     VARCHAR(100)     NOT NULL DEFAULT 'WargaKu',
  email_kontak      VARCHAR(150)     NULL,
  mode_simulasi     TINYINT(1)       NOT NULL DEFAULT 1,
  biaya_admin_persen DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
  updated_at        DATETIME         NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_pengaturan_satubaris CHECK (id = 1)
) ENGINE=InnoDB
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS pengaturan_platform');
        DB::unprepared('DROP TABLE IF EXISTS log_aktivitas');
        DB::unprepared('DROP TABLE IF EXISTS kegiatan');
        DB::unprepared('DROP TABLE IF EXISTS pengumuman');
        DB::unprepared('DROP TABLE IF EXISTS pembayaran');
        DB::unprepared('DROP TABLE IF EXISTS tagihan');
        DB::unprepared('DROP TABLE IF EXISTS jenis_iuran');
        DB::unprepared('DROP TABLE IF EXISTS undangan_anggota');
        DB::unprepared('DROP TABLE IF EXISTS anggota_keluarga');
        if ($this->hasConstraint('rumah', 'fk_rumah_kepala')) {
            DB::unprepared('ALTER TABLE rumah DROP FOREIGN KEY fk_rumah_kepala');
        }
        DB::unprepared('DROP TABLE IF EXISTS pengguna');
        DB::unprepared('DROP TABLE IF EXISTS rumah');
        DB::unprepared('DROP TABLE IF EXISTS lingkungan');
    }

    private function hasConstraint(string $table, string $constraint): bool
    {
        return (bool) DB::selectOne(
            'SELECT 1 AS ada FROM information_schema.TABLE_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
            [$table, $constraint]
        );
    }
};
