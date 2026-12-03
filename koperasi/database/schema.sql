-- ============================================================
-- Sistem Informasi Koperasi Simpan Pinjam
-- INSTALER TUNGGAL — MySQL 8.0 atau lebih baru
--
-- Import file ini lewat MySQL Workbench (File > Open SQL Script)
-- atau phpMyAdmin. Database, seluruh tabel, pengaturan awal,
-- dan akun admin dibuat otomatis.
--
-- Login awal: admin / admin123
-- Segera ganti kata sandi lewat menu Akun Prajuru setelah login.
--
-- File ini untuk INSTALASI BARU (database kosong). Untuk database
-- lama yang sudah berisi data, jangan jalankan file ini; gunakan
-- migrasi di folder database/ secara berurutan. Untuk memindahkan
-- data live apa adanya, import database/koperasi_data_live.sql.
-- ============================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE DATABASE IF NOT EXISTS koperasi
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE koperasi;

-- ------------------------------------------------------------
-- Pengguna sistem (admin & nasabah)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id_user       INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','nasabah') NOT NULL DEFAULT 'nasabah',
  status        ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  dibuat_pada   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Data nasabah (kode_nasabah unik: mengatasi masalah nama mirip)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS nasabah (
  id_nasabah     INT AUTO_INCREMENT PRIMARY KEY,
  id_user        INT NOT NULL UNIQUE,
  kode_nasabah   VARCHAR(20) NOT NULL UNIQUE,
  nama_lengkap   VARCHAR(100) NOT NULL,
  nik            VARCHAR(16)  NOT NULL UNIQUE,
  alamat         TEXT,
  no_telepon     VARCHAR(20),
  tanggal_gabung DATE NOT NULL DEFAULT (CURRENT_DATE),
  FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Rekening nasabah: satu rekening, tiga saldo terpisah.
-- Saldo hanya berubah lewat tabel transaksi_tabungan.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rekening_tabungan (
  id_rekening     INT AUTO_INCREMENT PRIMARY KEY,
  id_nasabah      INT NOT NULL UNIQUE,
  nomor_rekening  VARCHAR(20) NOT NULL UNIQUE,
  saldo           DECIMAL(15,2) NOT NULL DEFAULT 0,
  simpanan_pokok  DECIMAL(15,2) NOT NULL DEFAULT 0,
  simpanan_wajib  DECIMAL(15,2) NOT NULL DEFAULT 0,
  dibuka_pada     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_nasabah) REFERENCES nasabah(id_nasabah) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Jurnal transaksi (satu sumber kebenaran untuk semua saldo)
-- setor/tarik      -> saldo tabungan
-- simpanan_pokok   -> saldo simpanan pokok
-- simpanan_wajib   -> saldo simpanan wajib
-- bunga_tabungan   -> saldo tabungan (bunga bulanan koperasi)
-- bagi_hasil       -> data lama, dipertahankan agar tidak rusak
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS transaksi_tabungan (
  id_transaksi       INT AUTO_INCREMENT PRIMARY KEY,
  id_rekening        INT NOT NULL,
  jenis              ENUM('setor','tarik','simpanan_wajib','simpanan_pokok','bagi_hasil','bunga_tabungan') NOT NULL,
  nominal            DECIMAL(15,2) NOT NULL,
  keterangan         VARCHAR(255),
  dicatat_oleh       INT,
  tanggal_transaksi  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_rekening)  REFERENCES rekening_tabungan(id_rekening) ON DELETE CASCADE,
  FOREIGN KEY (dicatat_oleh) REFERENCES users(id_user) ON DELETE SET NULL,
  INDEX idx_rek_tanggal (id_rekening, tanggal_transaksi)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Kredit / pinjaman
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS kredit (
  id_kredit          INT AUTO_INCREMENT PRIMARY KEY,
  id_nasabah         INT NOT NULL,
  jumlah_pinjaman    DECIMAL(15,2) NOT NULL,
  bunga_persen       DECIMAL(5,2)  NOT NULL DEFAULT 0,
  metode_bunga       ENUM('flat','efektif') NOT NULL DEFAULT 'efektif',
  tenor_bulan        INT NOT NULL,
  angsuran_per_bulan DECIMAL(15,2) NOT NULL DEFAULT 0,
  biaya_admin        DECIMAL(15,2) NOT NULL DEFAULT 0,
  pokok_diterima     DECIMAL(15,2) NOT NULL DEFAULT 0,
  saldo_lebih        DECIMAL(15,2) NOT NULL DEFAULT 0,
  tujuan             VARCHAR(255),
  status             ENUM('diajukan','disetujui','ditolak','aktif','lunas','macet')
                     NOT NULL DEFAULT 'diajukan',
  tanggal_pengajuan  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tanggal_disetujui  DATETIME NULL,
  tanggal_pencairan  DATE NULL,
  catatan_admin      TEXT,
  FOREIGN KEY (id_nasabah) REFERENCES nasabah(id_nasabah) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Angsuran (rincian per bulan; tunggakan dihitung dari sini)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS angsuran (
  id_angsuran INT AUTO_INCREMENT PRIMARY KEY,
  id_kredit   INT NOT NULL,
  angsuran_ke INT NOT NULL,
  jatuh_tempo DATE NOT NULL,
  pokok       DECIMAL(15,2) NOT NULL DEFAULT 0,
  bunga       DECIMAL(15,2) NOT NULL DEFAULT 0,
  jumlah      DECIMAL(15,2) NOT NULL,
  sisa_pokok  DECIMAL(15,2) NOT NULL DEFAULT 0,
  denda       DECIMAL(15,2) NOT NULL DEFAULT 0,
  status      ENUM('belum_lunas','lunas') NOT NULL DEFAULT 'belum_lunas',
  FOREIGN KEY (id_kredit) REFERENCES kredit(id_kredit) ON DELETE CASCADE,
  UNIQUE KEY unik_angsuran (id_kredit, angsuran_ke)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Pembayaran via bukti transfer (tanpa payment gateway):
-- nasabah transfer ke rekening koperasi, upload bukti,
-- admin (sekalian kasir) verifikasi. Pembayaran tunai di loket
-- dicatat admin dengan bukti_transfer = 'TUNAI'.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pembayaran (
  id_pembayaran     INT AUTO_INCREMENT PRIMARY KEY,
  id_angsuran       INT NOT NULL,
  nominal           DECIMAL(15,2) NOT NULL DEFAULT 0,
  metode            ENUM('transfer','tunai') NOT NULL DEFAULT 'transfer',
  bank_pengirim     VARCHAR(100) NULL,
  nama_pengirim     VARCHAR(150) NULL,
  tanggal_transfer  DATE NULL,
  nomor_referensi   VARCHAR(100) NULL,
  kelebihan         DECIMAL(15,2) NOT NULL DEFAULT 0,
  bukti_transfer    VARCHAR(255) NOT NULL,
  status            ENUM('menunggu','diterima','ditolak') NOT NULL DEFAULT 'menunggu',
  diajukan_pada     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diverifikasi_oleh INT NULL,
  diverifikasi_pada DATETIME NULL,
  catatan_admin     TEXT,
  FOREIGN KEY (id_angsuran)       REFERENCES angsuran(id_angsuran) ON DELETE CASCADE,
  FOREIGN KEY (diverifikasi_oleh) REFERENCES users(id_user) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Alokasi satu pembayaran ke satu atau beberapa angsuran.
-- Kelebihan yang belum cukup menutup angsuran berikutnya
-- disimpan di kredit.saldo_lebih.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pembayaran_alokasi (
  id_alokasi      INT AUTO_INCREMENT PRIMARY KEY,
  id_pembayaran   INT NOT NULL,
  id_angsuran     INT NOT NULL,
  nominal_pokok   DECIMAL(15,2) NOT NULL DEFAULT 0,
  nominal_bunga   DECIMAL(15,2) NOT NULL DEFAULT 0,
  nominal_denda   DECIMAL(15,2) NOT NULL DEFAULT 0,
  dibuat_pada     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unik_alokasi (id_pembayaran, id_angsuran),
  FOREIGN KEY (id_pembayaran) REFERENCES pembayaran(id_pembayaran) ON DELETE CASCADE,
  FOREIGN KEY (id_angsuran)   REFERENCES angsuran(id_angsuran) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Riwayat bunga tabungan per rekening per bulan.
-- Idempoten lewat unique (id_rekening, periode).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bunga_tabungan_bulanan (
  id_bunga         INT AUTO_INCREMENT PRIMARY KEY,
  id_rekening      INT NOT NULL,
  periode          CHAR(7) NOT NULL,
  saldo_rata_rata  DECIMAL(15,2) NOT NULL DEFAULT 0,
  persen           DECIMAL(5,2) NOT NULL DEFAULT 0,
  nominal          DECIMAL(15,2) NOT NULL DEFAULT 0,
  id_transaksi     INT NULL,
  diproses_pada    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unik_bunga_rekening (id_rekening, periode),
  FOREIGN KEY (id_rekening)  REFERENCES rekening_tabungan(id_rekening) ON DELETE CASCADE,
  FOREIGN KEY (id_transaksi) REFERENCES transaksi_tabungan(id_transaksi) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Ledger kas internal untuk laporan. Tidak punya menu khusus.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS jurnal_kas (
  id_jurnal        INT AUTO_INCREMENT PRIMARY KEY,
  tanggal          DATE NOT NULL,
  sifat            ENUM('kas','akrual') NOT NULL DEFAULT 'kas',
  jenis            ENUM('masuk','keluar') NOT NULL,
  kategori         VARCHAR(50) NOT NULL,
  referensi_tabel  VARCHAR(50) NULL,
  referensi_id     INT NULL,
  keterangan       VARCHAR(255) NULL,
  nominal          DECIMAL(15,2) NOT NULL,
  dibuat_pada      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unik_referensi (referensi_tabel, referensi_id, kategori),
  INDEX idx_jurnal_tanggal (tanggal)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Pengajuan kredit & laporan kendala
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pengajuan (
  id_pengajuan         INT AUTO_INCREMENT PRIMARY KEY,
  id_nasabah           INT NOT NULL,
  jenis                ENUM('kredit','kendala') NOT NULL,
  judul                VARCHAR(150) NOT NULL,
  isi                  TEXT NOT NULL,
  status               ENUM('menunggu','ditinjau','diterima','ditolak','selesai')
                       NOT NULL DEFAULT 'menunggu',
  balasan_admin        TEXT,
  tanggal_pengajuan    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ditindaklanjuti_pada DATETIME NULL,
  FOREIGN KEY (id_nasabah) REFERENCES nasabah(id_nasabah) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Lampiran bukti laporan kendala. Satu laporan boleh punya
-- beberapa berkas (maksimal 3 di aplikasi).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pengajuan_lampiran (
  id_lampiran   INT AUTO_INCREMENT PRIMARY KEY,
  id_pengajuan  INT NOT NULL,
  nama_file     VARCHAR(255) NOT NULL,
  diunggah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_pengajuan) REFERENCES pengajuan(id_pengajuan) ON DELETE CASCADE,
  INDEX idx_lampiran_pengajuan (id_pengajuan)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- OTP lupa password: kode 6 digit berlaku 5 menit, sekali pakai.
-- Tanpa gateway WhatsApp, OTP ditampilkan di layar (mode demo).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS otp_reset (
  id_otp      INT AUTO_INCREMENT PRIMARY KEY,
  id_user     INT NOT NULL,
  kode_hash   VARCHAR(64) NOT NULL,
  kadaluarsa  DATETIME NOT NULL,
  dipakai     TINYINT(1) NOT NULL DEFAULT 0,
  dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Pengaturan koperasi (nama, istilah, denda, rekening, dsb).
-- Semua nilai di sini bisa diubah lewat menu Pengaturan admin.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pengaturan (
  kunci VARCHAR(50) PRIMARY KEY,
  nilai VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Notifikasi in-app. Satu baris untuk satu penerima.
-- `tautan` menyimpan halaman tujuan saat notifikasi dibuka.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifikasi (
  id_notifikasi    INT AUTO_INCREMENT PRIMARY KEY,
  id_user          INT NOT NULL,
  jenis            VARCHAR(50) NOT NULL,
  judul            VARCHAR(150) NOT NULL,
  pesan            TEXT NOT NULL,
  tautan           VARCHAR(255) NULL,
  referensi_tabel  VARCHAR(50) NULL,
  referensi_id     INT NULL,
  dibaca_pada      DATETIME NULL,
  dibuat_pada      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE CASCADE,
  INDEX idx_notif_user (id_user, dibaca_pada, dibuat_pada)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Dokumen persyaratan anggota. Satu berkas per jenis; unggahan
-- baru menggantikan berkas lama. Berkas asli tetap di kantor.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dokumen_nasabah (
  id_dokumen      INT AUTO_INCREMENT PRIMARY KEY,
  id_nasabah      INT NOT NULL,
  jenis           ENUM('ktp','kk','jaminan') NOT NULL,
  nama_file       VARCHAR(255) NOT NULL,
  keterangan      VARCHAR(255) NULL,
  diunggah_pada   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unik_dokumen (id_nasabah, jenis),
  FOREIGN KEY (id_nasabah) REFERENCES nasabah(id_nasabah) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES
  ('nama_koperasi',          'KDP Banjar Belanban'),
  ('istilah_banjar',         'Belanban'),
  ('istilah_nasabah',        'Krama'),
  ('istilah_admin',          'Prajuru'),
  ('bunga_pinjaman_persen',  '0.5'),
  ('bunga_tabungan_persen',  '0.5'),
  ('denda_persen_per_hari',  '0.5'),
  ('biaya_admin_persen',     '0.5'),
  ('no_rekening_koperasi',   '890-003-898 (BRI)'),
  ('batas_notifikasi_hari',  '7'),
  ('no_whatsapp_admin',      ''),
  ('simpanan_pokok_default', '500000'),
  ('simpanan_wajib_bulanan', '50000'),
  ('template_notifikasi',    '[{koperasi}] {pesan} Terima kasih.');

-- ------------------------------------------------------------
-- Akun admin awal: admin / admin123
-- GANTI kata sandi setelah login pertama lewat menu Akun Prajuru.
-- INSERT IGNORE aman bila file diimpor ulang.
-- ------------------------------------------------------------
INSERT IGNORE INTO users (username, password_hash, role)
VALUES (
  'admin',
  '$2y$12$Axaq9u4tmLXCNNW.T6KRHOZhMZfHMnA61a2p6ZyGIuHlDx5mdRsyu',
  'admin'
);

-- ------------------------------------------------------------
-- View tunggakan: angsuran belum lunas lengkap denda persentase.
-- Denda = jumlah angsuran x persen per hari x hari terlambat.
-- ------------------------------------------------------------
CREATE OR REPLACE VIEW v_tunggakan AS
SELECT
  a.id_angsuran,
  k.id_kredit,
  k.id_nasabah,
  a.angsuran_ke,
  a.jatuh_tempo,
  a.jumlah,
  GREATEST(DATEDIFF(CURRENT_DATE, a.jatuh_tempo), 0) AS hari_terlambat,
  ROUND(
    a.jumlah
    * COALESCE((SELECT CAST(nilai AS DECIMAL(10,4))
                FROM pengaturan WHERE kunci = 'denda_persen_per_hari'), 0.5)
    / 100
    * GREATEST(DATEDIFF(CURRENT_DATE, a.jatuh_tempo), 0)
  , 2) AS denda,
  CASE WHEN DATEDIFF(CURRENT_DATE, a.jatuh_tempo) > 0
       THEN 'terlambat' ELSE 'belum_jatuh_tempo' END
       COLLATE utf8mb4_unicode_ci AS status_tunggakan
FROM angsuran a
JOIN kredit k ON k.id_kredit = a.id_kredit
WHERE a.status = 'belum_lunas'
  AND k.status IN ('aktif','macet');
