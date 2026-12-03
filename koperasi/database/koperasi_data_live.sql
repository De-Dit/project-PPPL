-- ============================================================
-- DUMP LENGKAP DATABASE KOPERASI (struktur + data live)
-- Diambil: 2026-12-03 22:14
--
-- Import file ini lewat MySQL Workbench (File > Open SQL Script)
-- atau phpMyAdmin. File ini membuat/mengganti seluruh tabel
-- di database `koperasi`.
--
-- PERINGATAN:
-- 1. Dump ini memakai DROP TABLE. Mengimpornya ke database yang
--    sudah berisi data akan MENGGANTI data lama dengan snapshot
--    ini. Backup database lama terlebih dahulu.
-- 2. File ini TIDAK menyertakan berkas di folder uploads/.
--    Salin folder uploads/ secara terpisah saat pindah server.
-- 3. File berisi data sensitif (NIK, telepon, hash password).
-- ============================================================
-- MySQL dump 10.13  Distrib 8.0.44, for Win64 (x86_64)
--
-- Host: localhost    Database: koperasi
-- ------------------------------------------------------
-- Server version	8.0.44

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `koperasi`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `koperasi` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;

USE `koperasi`;

--
-- Table structure for table `angsuran`
--

DROP TABLE IF EXISTS `angsuran`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `angsuran` (
  `id_angsuran` int NOT NULL AUTO_INCREMENT,
  `id_kredit` int NOT NULL,
  `angsuran_ke` int NOT NULL,
  `jatuh_tempo` date NOT NULL,
  `jumlah` decimal(15,2) NOT NULL,
  `pokok` decimal(15,2) NOT NULL DEFAULT '0.00',
  `bunga` decimal(15,2) NOT NULL DEFAULT '0.00',
  `sisa_pokok` decimal(15,2) NOT NULL DEFAULT '0.00',
  `denda` decimal(15,2) NOT NULL DEFAULT '0.00',
  `status` enum('belum_lunas','lunas') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'belum_lunas',
  PRIMARY KEY (`id_angsuran`),
  KEY `id_kredit` (`id_kredit`),
  CONSTRAINT `angsuran_ibfk_1` FOREIGN KEY (`id_kredit`) REFERENCES `kredit` (`id_kredit`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `angsuran`
--

LOCK TABLES `angsuran` WRITE;
/*!40000 ALTER TABLE `angsuran` DISABLE KEYS */;
INSERT INTO `angsuran` VALUES (11,2,1,'2027-01-03',1050000.00,1000000.00,50000.00,9000000.00,0.00,'lunas'),(12,2,2,'2027-02-03',1045000.00,1000000.00,45000.00,8000000.00,0.00,'lunas'),(13,2,3,'2027-03-03',1040000.00,1000000.00,40000.00,7000000.00,0.00,'lunas'),(14,2,4,'2027-04-03',1035000.00,1000000.00,35000.00,6000000.00,0.00,'belum_lunas'),(15,2,5,'2027-05-03',1030000.00,1000000.00,30000.00,5000000.00,0.00,'belum_lunas'),(16,2,6,'2027-06-03',1025000.00,1000000.00,25000.00,4000000.00,0.00,'belum_lunas'),(17,2,7,'2027-07-03',1020000.00,1000000.00,20000.00,3000000.00,0.00,'belum_lunas'),(18,2,8,'2027-08-03',1015000.00,1000000.00,15000.00,2000000.00,0.00,'belum_lunas'),(19,2,9,'2027-09-03',1010000.00,1000000.00,10000.00,1000000.00,0.00,'belum_lunas'),(20,2,10,'2027-10-03',1005000.00,1000000.00,5000.00,0.00,0.00,'belum_lunas');
/*!40000 ALTER TABLE `angsuran` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bunga_tabungan_bulanan`
--

DROP TABLE IF EXISTS `bunga_tabungan_bulanan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bunga_tabungan_bulanan` (
  `id_bunga` int NOT NULL AUTO_INCREMENT,
  `id_rekening` int NOT NULL,
  `periode` char(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `saldo_rata_rata` decimal(15,2) NOT NULL DEFAULT '0.00',
  `persen` decimal(5,2) NOT NULL DEFAULT '0.00',
  `nominal` decimal(15,2) NOT NULL DEFAULT '0.00',
  `id_transaksi` int DEFAULT NULL,
  `diproses_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_bunga`),
  UNIQUE KEY `unik_bunga_rekening` (`id_rekening`,`periode`),
  KEY `id_transaksi` (`id_transaksi`),
  CONSTRAINT `bunga_tabungan_bulanan_ibfk_1` FOREIGN KEY (`id_rekening`) REFERENCES `rekening_tabungan` (`id_rekening`) ON DELETE CASCADE,
  CONSTRAINT `bunga_tabungan_bulanan_ibfk_2` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi_tabungan` (`id_transaksi`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bunga_tabungan_bulanan`
--

LOCK TABLES `bunga_tabungan_bulanan` WRITE;
/*!40000 ALTER TABLE `bunga_tabungan_bulanan` DISABLE KEYS */;
INSERT INTO `bunga_tabungan_bulanan` VALUES (1,1,'2026-11',0.00,0.50,0.00,NULL,'2026-12-03 02:50:01');
/*!40000 ALTER TABLE `bunga_tabungan_bulanan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `dokumen_nasabah`
--

DROP TABLE IF EXISTS `dokumen_nasabah`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `dokumen_nasabah` (
  `id_dokumen` int NOT NULL AUTO_INCREMENT,
  `id_nasabah` int NOT NULL,
  `jenis` enum('ktp','kk','jaminan') COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_file` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `keterangan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diunggah_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diperbarui_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_dokumen`),
  UNIQUE KEY `unik_dokumen` (`id_nasabah`,`jenis`),
  CONSTRAINT `dokumen_nasabah_ibfk_1` FOREIGN KEY (`id_nasabah`) REFERENCES `nasabah` (`id_nasabah`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `dokumen_nasabah`
--

LOCK TABLES `dokumen_nasabah` WRITE;
/*!40000 ALTER TABLE `dokumen_nasabah` DISABLE KEYS */;
INSERT INTO `dokumen_nasabah` VALUES (1,5,'kk','dokumen-kk-20261203-122640-8b0425ad.png',NULL,'2026-12-03 12:26:40','2026-12-03 12:26:40'),(3,5,'jaminan','dokumen-jaminan-20261203-122717-120836fe.png','tentara baru','2026-12-03 12:27:17','2026-12-03 12:27:17'),(4,5,'ktp','dokumen-ktp-20261203-135620-f43f9967.png',NULL,'2026-12-03 13:56:20','2026-12-03 13:56:20');
/*!40000 ALTER TABLE `dokumen_nasabah` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `jurnal_kas`
--

DROP TABLE IF EXISTS `jurnal_kas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jurnal_kas` (
  `id_jurnal` int NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `sifat` enum('kas','akrual') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'kas',
  `jenis` enum('masuk','keluar') COLLATE utf8mb4_unicode_ci NOT NULL,
  `kategori` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `referensi_tabel` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referensi_id` int DEFAULT NULL,
  `keterangan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nominal` decimal(15,2) NOT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_jurnal`),
  UNIQUE KEY `unik_referensi` (`referensi_tabel`,`referensi_id`,`kategori`),
  KEY `idx_jurnal_tanggal` (`tanggal`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `jurnal_kas`
--

LOCK TABLES `jurnal_kas` WRITE;
/*!40000 ALTER TABLE `jurnal_kas` DISABLE KEYS */;
INSERT INTO `jurnal_kas` VALUES (1,'2026-12-03','kas','keluar','pencairan_kredit','kredit',2,'Pencairan pinjaman #2 (pokok Rp 10.000.000, biaya admin Rp 50.000)',9950000.00,'2026-12-03 12:28:59'),(2,'2026-12-03','akrual','masuk','biaya_admin','kredit',2,'Biaya admin pinjaman #2',50000.00,'2026-12-03 12:28:59'),(3,'2026-12-03','kas','masuk','pembayaran_angsuran','pembayaran',2,'Pembayaran angsuran #1 kredit #2',1050000.00,'2026-12-03 12:31:27'),(4,'2026-12-03','kas','masuk','pembayaran_angsuran','pembayaran',3,'Pembayaran angsuran #2 kredit #2',1045000.00,'2026-12-03 12:32:21'),(5,'2026-12-03','kas','masuk','pembayaran_angsuran','pembayaran',4,'Pembayaran angsuran #3 kredit #2',1040000.00,'2026-12-03 13:57:17'),(6,'2026-12-03','kas','masuk','transaksi_tabungan','transaksi_tabungan',4,'mantap testing',10000000.00,'2026-12-03 14:00:48'),(7,'2026-12-03','kas','masuk','transaksi_tabungan','transaksi_tabungan',5,'menabunglah sampai kaya',30000000.00,'2026-12-03 14:02:49');
/*!40000 ALTER TABLE `jurnal_kas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kredit`
--

DROP TABLE IF EXISTS `kredit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kredit` (
  `id_kredit` int NOT NULL AUTO_INCREMENT,
  `id_nasabah` int NOT NULL,
  `jumlah_pinjaman` decimal(15,2) NOT NULL,
  `bunga_persen` decimal(5,2) NOT NULL DEFAULT '0.00',
  `metode_bunga` enum('flat','efektif') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'efektif',
  `tenor_bulan` int NOT NULL,
  `angsuran_per_bulan` decimal(15,2) NOT NULL DEFAULT '0.00',
  `biaya_admin` decimal(15,2) NOT NULL DEFAULT '0.00',
  `pokok_diterima` decimal(15,2) NOT NULL DEFAULT '0.00',
  `saldo_lebih` decimal(15,2) NOT NULL DEFAULT '0.00',
  `tujuan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('diajukan','disetujui','ditolak','aktif','lunas','macet') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'diajukan',
  `tanggal_pengajuan` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tanggal_disetujui` datetime DEFAULT NULL,
  `tanggal_pencairan` date DEFAULT NULL,
  `catatan_admin` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id_kredit`),
  KEY `id_nasabah` (`id_nasabah`),
  CONSTRAINT `kredit_ibfk_1` FOREIGN KEY (`id_nasabah`) REFERENCES `nasabah` (`id_nasabah`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kredit`
--

LOCK TABLES `kredit` WRITE;
/*!40000 ALTER TABLE `kredit` DISABLE KEYS */;
INSERT INTO `kredit` VALUES (2,5,10000000.00,0.50,'efektif',10,1050000.00,50000.00,9950000.00,0.00,'tes','aktif','2026-12-03 12:28:59','2026-12-03 20:28:59','2026-12-03',NULL);
/*!40000 ALTER TABLE `kredit` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nasabah`
--

DROP TABLE IF EXISTS `nasabah`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `nasabah` (
  `id_nasabah` int NOT NULL AUTO_INCREMENT,
  `id_user` int NOT NULL,
  `kode_nasabah` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_lengkap` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nik` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_unicode_ci,
  `no_telepon` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tanggal_gabung` date NOT NULL DEFAULT (curdate()),
  PRIMARY KEY (`id_nasabah`),
  UNIQUE KEY `id_user` (`id_user`),
  UNIQUE KEY `kode_nasabah` (`kode_nasabah`),
  UNIQUE KEY `uq_nasabah_nik` (`nik`),
  CONSTRAINT `nasabah_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nasabah`
--

LOCK TABLES `nasabah` WRITE;
/*!40000 ALTER TABLE `nasabah` DISABLE KEYS */;
INSERT INTO `nasabah` VALUES (1,1,'NSB-0001','budiono shiregar','1234567891012141','lawut','081111111111','2026-11-16'),(5,7,'NSB-0002','jokowi dodo','1234567890123456',NULL,'08923333333','2026-12-01');
/*!40000 ALTER TABLE `nasabah` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifikasi`
--

DROP TABLE IF EXISTS `notifikasi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifikasi` (
  `id_notifikasi` int NOT NULL AUTO_INCREMENT,
  `id_user` int NOT NULL,
  `jenis` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `judul` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pesan` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `tautan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referensi_tabel` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referensi_id` int DEFAULT NULL,
  `dibaca_pada` datetime DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_notifikasi`),
  KEY `idx_notif_user` (`id_user`,`dibaca_pada`,`dibuat_pada`),
  CONSTRAINT `notifikasi_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifikasi`
--

LOCK TABLES `notifikasi` WRITE;
/*!40000 ALTER TABLE `notifikasi` DISABLE KEYS */;
INSERT INTO `notifikasi` VALUES (1,4,'pengaduan','Laporan kendala baru','[KDP Banjar Belanban] Laporan kendala dari jokowi dodo (NSB-0002): tes. Terima kasih.','/admin/pengaduan.php','pengajuan',2,'2026-12-03 20:29:03','2026-12-03 12:24:09'),(2,7,'pengaduan','Laporan kendala terkirim','[KDP Banjar Belanban] Laporan kendala \"tes\" sudah diterima dan akan ditinjau admin. Terima kasih.','/nasabah/pengajuan.php?jenis=kendala','pengajuan',2,'2026-12-03 20:34:13','2026-12-03 12:24:09'),(3,4,'kredit','Pengajuan pinjaman baru','[KDP Banjar Belanban] Pengajuan pinjaman dari jokowi dodo (NSB-0002): tes. Terima kasih.','/admin/verifikasi_kredit.php','pengajuan',3,'2026-12-03 20:29:03','2026-12-03 12:25:01'),(4,7,'kredit','Pengajuan pinjaman terkirim','[KDP Banjar Belanban] Pengajuan pinjaman \"tes\" sudah diterima dan akan ditinjau admin. Terima kasih.','/nasabah/pengajuan.php','pengajuan',3,'2026-12-03 20:34:13','2026-12-03 12:25:01'),(5,4,'dokumen','Dokumen anggota diperbarui','[KDP Banjar Belanban] Dokumen Kartu Keluarga (KK) dari jokowi dodo (NSB-0002) sudah diunggah. Terima kasih.','/admin/dokumen.php','dokumen_nasabah',5,'2026-12-03 20:29:03','2026-12-03 12:26:40'),(6,7,'dokumen','Dokumen berhasil diunggah','[KDP Banjar Belanban] Dokumen Kartu Keluarga (KK) sudah tersimpan di aplikasi. Terima kasih.','/nasabah/dokumen.php','dokumen_nasabah',5,'2026-12-03 20:34:13','2026-12-03 12:26:40'),(7,4,'dokumen','Dokumen anggota diperbarui','[KDP Banjar Belanban] Dokumen KTP dari jokowi dodo (NSB-0002) sudah diunggah. Terima kasih.','/admin/dokumen.php','dokumen_nasabah',5,'2026-12-03 20:29:03','2026-12-03 12:26:51'),(8,7,'dokumen','Dokumen berhasil diunggah','[KDP Banjar Belanban] Dokumen KTP sudah tersimpan di aplikasi. Terima kasih.','/nasabah/dokumen.php','dokumen_nasabah',5,'2026-12-03 20:34:13','2026-12-03 12:26:51'),(9,4,'dokumen','Dokumen anggota diperbarui','[KDP Banjar Belanban] Dokumen Jaminan dari jokowi dodo (NSB-0002) sudah diunggah. Terima kasih.','/admin/dokumen.php','dokumen_nasabah',5,'2026-12-03 20:29:03','2026-12-03 12:27:17'),(10,7,'dokumen','Dokumen berhasil diunggah','[KDP Banjar Belanban] Dokumen Jaminan sudah tersimpan di aplikasi. Terima kasih.','/nasabah/dokumen.php','dokumen_nasabah',5,'2026-12-03 20:34:13','2026-12-03 12:27:17'),(11,7,'pengaduan','Laporan kendala ditanggapi','[KDP Banjar Belanban] Laporan \"tes\" kini berstatus Selesai. Balasan admin: test Terima kasih.','/nasabah/pengajuan.php?jenis=kendala','pengajuan',2,'2026-12-03 20:34:13','2026-12-03 12:27:52'),(12,7,'kredit','Pinjaman disetujui dan dicairkan','[KDP Banjar Belanban] Pinjaman Rp 10.000.000 telah disetujui. Angsuran pertama Rp 1.050.000, dana diterima tunai Rp 9.950.000. Jadwal angsuran dapat dilihat di halaman Pinjaman Saya. Terima kasih.','/nasabah/kredit.php','kredit',2,'2026-12-03 20:34:13','2026-12-03 12:28:59'),(13,4,'pembayaran','Bukti pembayaran baru','[KDP Banjar Belanban] Bukti pembayaran angsuran ke-1 dari jokowi dodo (NSB-0002) sebesar Rp 1.050.000 menunggu verifikasi. Terima kasih.','/admin/verifikasi_bukti.php','pembayaran',2,'2026-12-03 20:31:05','2026-12-03 12:30:07'),(14,7,'pembayaran','Bukti pembayaran diterima','[KDP Banjar Belanban] Bukti pembayaran angsuran ke-1 sebesar Rp 1.050.000 sudah diterima dan menunggu verifikasi admin. Terima kasih.','/nasabah/tunggakan.php','pembayaran',2,'2026-12-03 20:34:13','2026-12-03 12:30:07'),(15,7,'pembayaran','Pembayaran diverifikasi','[KDP Banjar Belanban] Pembayaran angsuran ke-1 sebesar Rp 1.050.000 telah diverifikasi. 1 angsuran lunas. Terima kasih.','/nasabah/tunggakan.php','pembayaran',2,'2026-12-03 20:34:13','2026-12-03 12:31:27'),(16,7,'pembayaran','Pembayaran tunai diterima','[KDP Banjar Belanban] Pembayaran tunai angsuran ke-2 sebesar Rp 1.045.000 telah diterima. 1 angsuran lunas. Terima kasih.','/nasabah/tunggakan.php','pembayaran',3,'2026-12-03 20:34:13','2026-12-03 12:32:21'),(17,4,'pengaduan','Laporan kendala baru','[KDP Banjar Belanban] Laporan kendala dari jokowi dodo (NSB-0002): nyoba ae blay. Terima kasih.','/admin/pengaduan.php','pengajuan',4,'2026-12-03 21:51:27','2026-12-03 13:50:47'),(18,7,'pengaduan','Laporan kendala terkirim','[KDP Banjar Belanban] Laporan kendala \"nyoba ae blay\" sudah diterima dan akan ditinjau admin. Terima kasih.','/nasabah/pengajuan.php?jenis=kendala','pengajuan',4,'2026-12-03 21:55:16','2026-12-03 13:50:47'),(19,7,'pengaduan','Laporan kendala ditanggapi','[KDP Banjar Belanban] Laporan \"nyoba ae blay\" kini berstatus Ditinjau. Balasan admin: akan kami tinjau terlebih dahulu Terima kasih.','/nasabah/pengajuan.php?jenis=kendala','pengajuan',4,'2026-12-03 21:55:16','2026-12-03 13:52:23'),(20,7,'pengaduan','Laporan kendala ditanggapi','[KDP Banjar Belanban] Laporan \"nyoba ae blay\" kini berstatus Selesai. Balasan admin: terimakasi atas laporannya Terima kasih.','/nasabah/pengajuan.php?jenis=kendala','pengajuan',4,'2026-12-03 21:55:16','2026-12-03 13:52:56'),(21,7,'dokumen','Dokumen KTP dihapus','[KDP Banjar Belanban] Dokumen KTP telah dihapus oleh admin. Catatan admin: fitur testing Terima kasih.','/nasabah/dokumen.php','dokumen_nasabah',5,'2026-12-03 21:54:45','2026-12-03 13:54:26'),(22,4,'dokumen','Dokumen anggota diperbarui','[KDP Banjar Belanban] Dokumen KTP dari jokowi dodo (NSB-0002) sudah diunggah. Terima kasih.','/admin/dokumen.php','dokumen_nasabah',5,'2026-12-03 21:56:45','2026-12-03 13:56:20'),(23,7,'dokumen','Dokumen berhasil diunggah','[KDP Banjar Belanban] Dokumen KTP sudah tersimpan di aplikasi. Terima kasih.','/nasabah/dokumen.php','dokumen_nasabah',5,'2026-12-03 22:03:16','2026-12-03 13:56:20'),(24,7,'pembayaran','Pembayaran tunai diterima','[KDP Banjar Belanban] Pembayaran tunai angsuran ke-3 sebesar Rp 1.040.000 telah diterima. 1 angsuran lunas. Catatan admin: testinggggg Terima kasih.','/nasabah/tunggakan.php','pembayaran',4,'2026-12-03 22:03:19','2026-12-03 13:57:17'),(25,7,'tabungan','Simpanan Wajib dicatat','[KDP Banjar Belanban] Simpanan Wajib sebesar Rp 10.000.000 telah dicatat oleh admin. Catatan admin: mantap testing Terima kasih.','/nasabah/riwayat.php','transaksi_tabungan',4,'2026-12-03 22:03:19','2026-12-03 14:00:48'),(26,7,'tabungan','Setoran Tabungan dicatat','[KDP Banjar Belanban] Setoran Tabungan sebesar Rp 30.000.000 telah dicatat oleh admin. Catatan admin: menabunglah sampai kaya Terima kasih.','/nasabah/riwayat.php','transaksi_tabungan',5,'2026-12-03 22:03:19','2026-12-03 14:02:49');
/*!40000 ALTER TABLE `notifikasi` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `otp_reset`
--

DROP TABLE IF EXISTS `otp_reset`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `otp_reset` (
  `id_otp` int NOT NULL AUTO_INCREMENT,
  `id_user` int NOT NULL,
  `kode_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kadaluarsa` datetime NOT NULL,
  `dipakai` tinyint(1) NOT NULL DEFAULT '0',
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_otp`),
  KEY `id_user` (`id_user`),
  CONSTRAINT `otp_reset_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `otp_reset`
--

LOCK TABLES `otp_reset` WRITE;
/*!40000 ALTER TABLE `otp_reset` DISABLE KEYS */;
INSERT INTO `otp_reset` VALUES (1,1,'$2y$12$wRAPqvDA1uhTceShj/W6ze..u9yKafJZIyW9WYyVBfnrmJc5Hk2y6','2026-12-01 20:54:07',1,'2026-12-01 12:49:07');
/*!40000 ALTER TABLE `otp_reset` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pembayaran`
--

DROP TABLE IF EXISTS `pembayaran`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembayaran` (
  `id_pembayaran` int NOT NULL AUTO_INCREMENT,
  `id_angsuran` int NOT NULL,
  `nominal` decimal(15,2) NOT NULL DEFAULT '0.00',
  `metode` enum('transfer','tunai') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'transfer',
  `bank_pengirim` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nama_pengirim` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tanggal_transfer` date DEFAULT NULL,
  `nomor_referensi` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `kelebihan` decimal(15,2) NOT NULL DEFAULT '0.00',
  `bukti_transfer` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('menunggu','diterima','ditolak') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'menunggu',
  `diajukan_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diverifikasi_oleh` int DEFAULT NULL,
  `diverifikasi_pada` datetime DEFAULT NULL,
  `catatan_admin` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id_pembayaran`),
  KEY `id_angsuran` (`id_angsuran`),
  KEY `diverifikasi_oleh` (`diverifikasi_oleh`),
  CONSTRAINT `pembayaran_ibfk_1` FOREIGN KEY (`id_angsuran`) REFERENCES `angsuran` (`id_angsuran`) ON DELETE CASCADE,
  CONSTRAINT `pembayaran_ibfk_2` FOREIGN KEY (`diverifikasi_oleh`) REFERENCES `users` (`id_user`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pembayaran`
--

LOCK TABLES `pembayaran` WRITE;
/*!40000 ALTER TABLE `pembayaran` DISABLE KEYS */;
INSERT INTO `pembayaran` VALUES (2,11,1050000.00,'transfer','BRI','ucup','2026-12-03','fslkjhfgklsd',0.00,'bukti-20261203-123007-fa59bddc.png','diterima','2026-12-03 12:30:07',4,'2026-12-03 20:31:27',NULL),(3,12,1045000.00,'tunai',NULL,NULL,'2026-12-03',NULL,0.00,'TUNAI','diterima','2026-12-03 12:32:21',4,'2026-12-03 20:32:21',NULL),(4,13,1040000.00,'tunai',NULL,NULL,'2026-12-03',NULL,0.00,'TUNAI','diterima','2026-12-03 13:57:17',4,'2026-12-03 21:57:17','testinggggg');
/*!40000 ALTER TABLE `pembayaran` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pembayaran_alokasi`
--

DROP TABLE IF EXISTS `pembayaran_alokasi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembayaran_alokasi` (
  `id_alokasi` int NOT NULL AUTO_INCREMENT,
  `id_pembayaran` int NOT NULL,
  `id_angsuran` int NOT NULL,
  `nominal_pokok` decimal(15,2) NOT NULL DEFAULT '0.00',
  `nominal_bunga` decimal(15,2) NOT NULL DEFAULT '0.00',
  `nominal_denda` decimal(15,2) NOT NULL DEFAULT '0.00',
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_alokasi`),
  UNIQUE KEY `unik_alokasi` (`id_pembayaran`,`id_angsuran`),
  KEY `id_angsuran` (`id_angsuran`),
  CONSTRAINT `pembayaran_alokasi_ibfk_1` FOREIGN KEY (`id_pembayaran`) REFERENCES `pembayaran` (`id_pembayaran`) ON DELETE CASCADE,
  CONSTRAINT `pembayaran_alokasi_ibfk_2` FOREIGN KEY (`id_angsuran`) REFERENCES `angsuran` (`id_angsuran`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pembayaran_alokasi`
--

LOCK TABLES `pembayaran_alokasi` WRITE;
/*!40000 ALTER TABLE `pembayaran_alokasi` DISABLE KEYS */;
INSERT INTO `pembayaran_alokasi` VALUES (1,2,11,1000000.00,50000.00,0.00,'2026-12-03 12:31:27'),(2,3,12,1000000.00,45000.00,0.00,'2026-12-03 12:32:21'),(3,4,13,1000000.00,40000.00,0.00,'2026-12-03 13:57:17');
/*!40000 ALTER TABLE `pembayaran_alokasi` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pengajuan`
--

DROP TABLE IF EXISTS `pengajuan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengajuan` (
  `id_pengajuan` int NOT NULL AUTO_INCREMENT,
  `id_nasabah` int NOT NULL,
  `jenis` enum('kredit','kendala') COLLATE utf8mb4_unicode_ci NOT NULL,
  `judul` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `isi` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('menunggu','ditinjau','diterima','ditolak','selesai') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'menunggu',
  `balasan_admin` text COLLATE utf8mb4_unicode_ci,
  `tanggal_pengajuan` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ditindaklanjuti_pada` datetime DEFAULT NULL,
  PRIMARY KEY (`id_pengajuan`),
  KEY `id_nasabah` (`id_nasabah`),
  CONSTRAINT `pengajuan_ibfk_1` FOREIGN KEY (`id_nasabah`) REFERENCES `nasabah` (`id_nasabah`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengajuan`
--

LOCK TABLES `pengajuan` WRITE;
/*!40000 ALTER TABLE `pengajuan` DISABLE KEYS */;
INSERT INTO `pengajuan` VALUES (2,5,'kendala','tes','lkdffnlakdgnblakvbnlakjdbng','selesai','test','2026-12-03 12:24:09','2026-12-03 20:27:52'),(3,5,'kredit','tes','test\n\n[Nominal diajukan: Rp 10.000.000 | Tenor: 10 bulan]','diterima','Pinjaman disetujui: Rp 10.000.000, tenor 10 bulan, bunga 0.5% per bulan, metode efektif (pokok tetap + bunga menurun). Angsuran pertama Rp 1.050.000, biaya admin Rp 50.000, dana diterima tunai Rp 9.950.000.','2026-12-03 12:25:01','2026-12-03 20:28:59'),(4,5,'kendala','nyoba ae blay','testing 123 tes tes tes tes tes','selesai','terimakasi atas laporannya','2026-12-03 13:50:47','2026-12-03 21:52:56');
/*!40000 ALTER TABLE `pengajuan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pengajuan_lampiran`
--

DROP TABLE IF EXISTS `pengajuan_lampiran`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengajuan_lampiran` (
  `id_lampiran` int NOT NULL AUTO_INCREMENT,
  `id_pengajuan` int NOT NULL,
  `nama_file` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `diunggah_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_lampiran`),
  KEY `idx_lampiran_pengajuan` (`id_pengajuan`),
  CONSTRAINT `pengajuan_lampiran_ibfk_1` FOREIGN KEY (`id_pengajuan`) REFERENCES `pengajuan` (`id_pengajuan`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengajuan_lampiran`
--

LOCK TABLES `pengajuan_lampiran` WRITE;
/*!40000 ALTER TABLE `pengajuan_lampiran` DISABLE KEYS */;
INSERT INTO `pengajuan_lampiran` VALUES (1,4,'lampiran-20261203-135047-1e147cb7.png','2026-12-03 13:50:47');
/*!40000 ALTER TABLE `pengajuan_lampiran` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pengaturan`
--

DROP TABLE IF EXISTS `pengaturan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengaturan` (
  `kunci` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nilai` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`kunci`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengaturan`
--

LOCK TABLES `pengaturan` WRITE;
/*!40000 ALTER TABLE `pengaturan` DISABLE KEYS */;
INSERT INTO `pengaturan` VALUES ('batas_notifikasi_hari','7'),('biaya_admin_persen','0.5'),('bunga_pinjaman_persen','0.5'),('bunga_tabungan_persen','0.5'),('denda_per_hari','5000'),('denda_persen_per_hari','0.5'),('istilah_admin','Prajuru'),('istilah_banjar','Belanban'),('istilah_nasabah','Krama'),('nama_koperasi','KDP Banjar Belanban'),('no_rekening_koperasi','890-003-898 (BRI)'),('no_whatsapp_admin',''),('simpanan_pokok_default','500000'),('simpanan_wajib_bulanan','50000'),('template_notifikasi','[{koperasi}] {pesan} Terima kasih.');
/*!40000 ALTER TABLE `pengaturan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `rekening_tabungan`
--

DROP TABLE IF EXISTS `rekening_tabungan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rekening_tabungan` (
  `id_rekening` int NOT NULL AUTO_INCREMENT,
  `id_nasabah` int NOT NULL,
  `nomor_rekening` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `saldo` decimal(15,2) NOT NULL DEFAULT '0.00',
  `simpanan_pokok` decimal(15,2) NOT NULL DEFAULT '0.00',
  `simpanan_wajib` decimal(15,2) NOT NULL DEFAULT '0.00',
  `dibuka_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_rekening`),
  UNIQUE KEY `id_nasabah` (`id_nasabah`),
  UNIQUE KEY `nomor_rekening` (`nomor_rekening`),
  CONSTRAINT `rekening_tabungan_ibfk_1` FOREIGN KEY (`id_nasabah`) REFERENCES `nasabah` (`id_nasabah`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `rekening_tabungan`
--

LOCK TABLES `rekening_tabungan` WRITE;
/*!40000 ALTER TABLE `rekening_tabungan` DISABLE KEYS */;
INSERT INTO `rekening_tabungan` VALUES (1,1,'890277447',0.00,0.00,0.00,'2026-11-16 01:12:18'),(3,5,'890769418',30000000.00,0.00,10000000.00,'2026-12-01 12:51:38');
/*!40000 ALTER TABLE `rekening_tabungan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transaksi_tabungan`
--

DROP TABLE IF EXISTS `transaksi_tabungan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transaksi_tabungan` (
  `id_transaksi` int NOT NULL AUTO_INCREMENT,
  `id_rekening` int NOT NULL,
  `jenis` enum('setor','tarik','simpanan_wajib','simpanan_pokok','bagi_hasil','bunga_tabungan') COLLATE utf8mb4_unicode_ci NOT NULL,
  `nominal` decimal(15,2) NOT NULL,
  `keterangan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dicatat_oleh` int DEFAULT NULL,
  `tanggal_transaksi` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_transaksi`),
  KEY `id_rekening` (`id_rekening`),
  KEY `dicatat_oleh` (`dicatat_oleh`),
  CONSTRAINT `transaksi_tabungan_ibfk_1` FOREIGN KEY (`id_rekening`) REFERENCES `rekening_tabungan` (`id_rekening`) ON DELETE CASCADE,
  CONSTRAINT `transaksi_tabungan_ibfk_2` FOREIGN KEY (`dicatat_oleh`) REFERENCES `users` (`id_user`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transaksi_tabungan`
--

LOCK TABLES `transaksi_tabungan` WRITE;
/*!40000 ALTER TABLE `transaksi_tabungan` DISABLE KEYS */;
INSERT INTO `transaksi_tabungan` VALUES (4,3,'simpanan_wajib',10000000.00,'mantap testing',4,'2026-12-03 14:00:48'),(5,3,'setor',30000000.00,'menabunglah sampai kaya',4,'2026-12-03 14:02:49');
/*!40000 ALTER TABLE `transaksi_tabungan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id_user` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('admin','nasabah') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'nasabah',
  `status` enum('aktif','nonaktif') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'aktif',
  `dibuat_pada` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'kapallawut','$2y$12$NOvCD8ZXOhuyhSx8IbfbX.Tcb05LMP.JDM/RR6X.jLOltd0o/GT8y','nasabah','aktif','2026-11-16 01:12:18'),(4,'admin','$2y$12$lXa0Az6MB57IHNfd7bEv9.sIJiYWFF1ZRv0ftXXnmUMVRI3aPlDly','admin','aktif','2026-11-30 05:22:14'),(7,'jokowi','$2y$12$hJ1GrZqS8yduSUjjZ/028OTP0FEJMoBaBo2mPSrbOVvq5y3pqfeNm','nasabah','aktif','2026-12-01 12:51:38');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary view structure for view `v_tunggakan`
--

DROP TABLE IF EXISTS `v_tunggakan`;
/*!50001 DROP VIEW IF EXISTS `v_tunggakan`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_tunggakan` AS SELECT 
 1 AS `id_angsuran`,
 1 AS `id_kredit`,
 1 AS `id_nasabah`,
 1 AS `angsuran_ke`,
 1 AS `jatuh_tempo`,
 1 AS `jumlah`,
 1 AS `hari_terlambat`,
 1 AS `denda`,
 1 AS `status_tunggakan`*/;
SET character_set_client = @saved_cs_client;

--
-- Dumping routines for database 'koperasi'
--

--
-- Current Database: `koperasi`
--

USE `koperasi`;

--
-- Final view structure for view `v_tunggakan`
--

/*!50001 DROP VIEW IF EXISTS `v_tunggakan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_tunggakan` AS select `a`.`id_angsuran` AS `id_angsuran`,`k`.`id_kredit` AS `id_kredit`,`k`.`id_nasabah` AS `id_nasabah`,`a`.`angsuran_ke` AS `angsuran_ke`,`a`.`jatuh_tempo` AS `jatuh_tempo`,`a`.`jumlah` AS `jumlah`,greatest((to_days(curdate()) - to_days(`a`.`jatuh_tempo`)),0) AS `hari_terlambat`,round((((`a`.`jumlah` * coalesce((select cast(`pengaturan`.`nilai` as decimal(10,4)) from `pengaturan` where (`pengaturan`.`kunci` = 'denda_persen_per_hari')),0.5)) / 100) * greatest((to_days(curdate()) - to_days(`a`.`jatuh_tempo`)),0)),2) AS `denda`,((case when ((to_days(curdate()) - to_days(`a`.`jatuh_tempo`)) > 0) then 'terlambat' else 'belum_jatuh_tempo' end) collate utf8mb4_unicode_ci) AS `status_tunggakan` from (`angsuran` `a` join `kredit` `k` on((`k`.`id_kredit` = `a`.`id_kredit`))) where ((`a`.`status` = 'belum_lunas') and (`k`.`status` in ('aktif','macet'))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-03 22:14:21
