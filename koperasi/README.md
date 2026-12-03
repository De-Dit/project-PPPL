# Sistem Informasi Koperasi Simpan Pinjam

Aplikasi koperasi simpan pinjam berbasis web (PHP native + MySQL).
Dua peran: **Prajuru (admin)** dan **Krama (nasabah)**.
Nama aplikasi live: **KDP Banjar Belanban**.

## Persiapan Sekali Saja

1. **Pilih salah satu cara instalasi** (MySQL 8.0 atau lebih baru):

   **A. Instalasi baru (database kosong)**
   Buka `database/schema.sql` di MySQL Workbench (File > Open SQL Script)
   atau phpMyAdmin, lalu jalankan. File ini otomatis membuat database
   `koperasi`, seluruh tabel, pengaturan awal, dan akun admin
   `admin` / `admin123`.

   **B. Pindah server dengan data live**
   Import `database/koperasi_data_live.sql`. File ini berisi struktur dan
   seluruh data live (nasabah, pinjaman, pembayaran, notifikasi, dsb).
   Akun admin mengikuti data live, bukan selalu `admin123`.

   > **Peringatan:** dump data memakai `DROP TABLE`. Mengimpornya ke database
   > yang sudah berisi data akan **mengganti seluruh data lama** dengan isi
   > snapshot. Backup dulu. File ini juga tidak menyertakan berkas di folder
   > `uploads/`; salin folder itu secara terpisah.

   Untuk database lama yang sudah berisi data tetapi skemanya masih versi
   lama, jangan pakai file di atas. Jalankan migrasi secara berurutan satu
   kali:
   - `database/migrasi_live_schema.sql`
   - `database/migrasi_nik_unique.sql`
   - `database/migrasi_collation_tunggakan.sql`
   - `database/migrasi_p0.sql`
   - `database/migrasi_p1_p3.sql`
   - `database/migrasi_pengaduan_lampiran.sql`

   `migrasi_p0.sql` dan `migrasi_p1_p3.sql` sudah pernah dijalankan di
   database live proyek ini. Jangan jalankan ulang `migrasi_p0.sql` karena
   perintah `ALTER TABLE` di dalamnya tidak idempoten. `migrasi_p1_p3.sql`
   dan `migrasi_pengaduan_lampiran.sql` bersifat additive dan memakai
   `CREATE TABLE IF NOT EXISTS`, tetapi tetap tidak perlu diulang.

2. **Sesuaikan koneksi MySQL** di `config/config.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_USER', 'root');
   define('DB_PASS', 'password-anda');
   define('DB_NAME', 'koperasi');
   ```
   Database harus bernama `koperasi` agar sesuai dengan file installer.
   Jika memakai nama lain, ubah `DB_NAME` dan sesuaikan `CREATE DATABASE`
   di file SQL.

3. **Akun admin**: `schema.sql` sudah membuat akun `admin` / `admin123`.
   Setelah masuk, buka menu **Akun Prajuru** untuk mengganti nama akun dan
   kata sandi. File `database/seed_admin.php` hanya diperlukan untuk
   database lama yang belum punya akun admin; setelah dipakai, hapus file
   itu.

4. **Pastikan folder upload writable**: `uploads/bukti_transfer/`,
   `uploads/dokumen/`, dan `uploads/lampiran_pengaduan/`.

5. **Jalankan server** dari folder `koperasi`:
   ```
   php -S localhost:8000
   ```
   Buka `http://localhost:8000`.

   Untuk memakai database uji tanpa mengubah default live:
   ```
   set KOPERASI_DB=koperasi_dev
   php -S localhost:8099
   ```

   Jangan menjalankan server bawaan PHP di jaringan publik: file `.sql`
   hanya dilindungi `.htaccess` saat memakai Apache, bukan server bawaan
   PHP.

## Aturan Simpan Pinjam

- **Bunga pinjaman**: 0,5% per bulan dari sisa pokok. Pokok angsuran tetap,
  bunga menurun. Contoh Rp20.000.000 tenor 10 bulan: angsuran pertama
  Rp2.100.000, terakhir Rp2.010.000.
- **Denda**: 0,5% per hari dari jumlah angsuran, mulai H+1 setelah jatuh tempo.
  Contoh angsuran Rp2.100.000 terlambat 3 hari = Rp31.500.
- **Bunga tabungan**: 0,5% per bulan dari saldo rata-rata harian, diproses
  otomatis setiap bulan. Periode yang sudah diproses tidak diulang.
- **Biaya admin**: 0,5% dari pokok, dipotong dari pencairan tunai. Contoh
  pokok Rp20.000.000 diterima Rp19.900.000.
- **Kelebihan bayar**: dialokasikan ke angsuran berikutnya; sisa yang belum
  cukup menutup satu angsuran disimpan sebagai saldo lebih.
- Semua transaksi kas dicatat ke ledger internal untuk laporan.

## Menu

### Krama (nasabah, mobile-first)
- **Beranda**: ringkasan saldo, simpanan pokok/wajib, mutasi terakhir
- **Saldo**: rincian tiga saldo + mutasi tabungan dan bunga
- **Transaksi**: riwayat semua jenis transaksi dengan filter
- **Tunggakan**: angsuran belum lunas + denda otomatis, tombol Bayar Sekarang
- **Pinjaman Saya**: daftar kredit + unduh/cetak **SP3K** PDF
- **Pengajuan & Laporan**: ajukan kredit atau kirim laporan kendala
- **Dokumen**: unggah KTP, KK, dan jaminan (maks 5 MB per berkas)
- **Notifikasi**: pemberitahuan in-app dengan penanda belum dibaca
- **Menu**: pintasan fitur, FAQ, profil & ganti sandi, keluar
- **Pembayaran**: nomor rekening koperasi + nominal, bank, nama pengirim,
  tanggal transfer, referensi, dan unggah bukti transfer

### Prajuru (admin, desktop)
- **Dashboard**: kas bulan ini, portofolio kredit, antrean verifikasi
- **Data Krama / Tabungan / Transaksi / Kredit**
- **Dokumen Krama**: pemeriksaan kelengkapan KTP/KK/jaminan dan tautan berkas
- **Verifikasi Kredit**: setujui (biaya admin, pencairan bersih, jadwal
  angsuran efektif otomatis) atau tolak
- **Verifikasi Bukti**: terima/tolak bukti transfer dengan alokasi otomatis,
  dan pencatatan pembayaran tunai di loket
- **Tunggakan**: daftar kasus terlambat + denda persentase
- **Laporan & Kendala**: antrean FIFO, target tanggapan 24 jam, balasan admin
- **Laporan**: kas harian (default), arus kas, neraca, rekap simpanan,
  jurnal transaksi, dan jadwal angsuran; bisa dicetak/PDF atau CSV
- **Notifikasi**: daftar pemberitahuan admin
- **SP3K**: surat persetujuan pemberian pinjaman siap cetak PDF
- **Pengaturan**: nama koperasi, istilah, bunga pinjaman/tabungan, denda,
  biaya admin, rekening tujuan, kontak WA admin, dan template notifikasi
- **Akun Prajuru**: ganti nama akun dan kata sandi admin yang sedang login

## Notifikasi In-App

Notifikasi dibuat otomatis untuk kejadian penting: unggah dokumen, pengajuan
kredit/kendala, persetujuan/penolakan kredit, pembayaran diterima/ditolak,
pembayaran tunai, balasan pengaduan, transaksi tabungan, perubahan data
anggota, dan pengingat jatuh tempo. Setiap tindakan admin yang mengubah data
anggota wajib disertai **pesan admin** minimal 10 karakter. Pesan itu
menjelaskan apa yang diubah dan alasannya, disimpan dalam transaksi database
yang sama dengan perubahan datanya, lalu dikirim sebagai notifikasi ke
anggota terkait. Bila penyimpanan notifikasi gagal, perubahan data dibatalkan.

Pesan memakai template formal yang dapat diubah di **Pengaturan**:

```
[{koperasi}] {pesan} Terima kasih.
```

Placeholder `{koperasi}` dan `{pesan}` wajib ada. Tidak ada pengiriman
WhatsApp/email untuk notifikasi.

## Persyaratan Dokumen & Laporan

- **Pengajuan kredit**: KTP, Kartu Keluarga, dan Jaminan wajib sudah diunggah
  dan berkas fisiknya ada di server. Tanpa itu, anggota tidak dapat mengirim
  pengajuan baru dan admin tidak dapat menyetujuinya.
- **Bukti transfer**: admin hanya dapat menerima pembayaran transfer jika
  metode pembayaran `transfer` dan berkas bukti benar-benar ada. Pembayaran
  tunai dicatat terpisah melalui formulir tunai di loket.
- **Laporan kendala**: wajib mengisi apa yang dilaporkan (5–150 karakter),
  keterangan laporan (30–2.000 karakter), dan menyetujui pernyataan tanggung
  jawab. Lampiran opsional maksimal 3 berkas JPG/PNG/PDF, 5 MB per berkas,
  disimpan di `uploads/lampiran_pengaduan/`.

## Laporan

- **Kas Harian**: mutasi kas per tanggal dengan saldo awal/akhir.
- **Arus Kas**: ringkasan masuk/keluar per bulan.
- **Neraca**: aset (kas + piutang), kewajiban (saldo simpanan), dan ekuitas;
  dimulai dari nol dan mengikuti transaksi.
- **Rekap Simpanan**: saldo tabungan, simpanan pokok, dan wajib per anggota.
- **Jurnal Transaksi**: seluruh mutasi tabungan per bulan.
- **Jadwal Angsuran**: rincian pokok/bunga/denda per jatuh tempo.

Semua laporan mendukung **Cetak / Save as PDF** dan ekspor **CSV UTF-8 BOM**
agar angka dan huruf terbaca benar di Excel.

## FAQ

Halaman publik `faq.php` berisi pertanyaan umum tentang simpanan, pinjaman,
bunga, denda, pembayaran, dokumen, notifikasi, dan pengaduan. Tautan tersedia
di halaman login/daftar, menu nasabah, dan sidebar admin.

## OTP Lupa Password

Lupa password memakai NIK + nomor telepon terdaftar, lalu OTP 6 digit lewat
WhatsApp. Gateway belum terpasang, jadi sistem berjalan **mode demo**: kode
OTP ditampilkan di layar. Untuk mengaktifkan pengiriman sebenarnya, isi
`WA_GATEWAY_URL` dan `WA_GATEWAY_TOKEN` di `config/config.php`
(misalnya akun Fonnte atau Wablas).

## Keamanan

- Password di-hash (`password_hash`), OTP disimpan sebagai hash
- Semua form bertoken CSRF dan memakai prepared statement
- Nominal uang divalidasi di server
- Unggah dokumen dibatasi jenis berkas dan ukuran maksimal 5 MB
- Pencatatan saldo hanya lewat jurnal `transaksi_tabungan` sehingga saldo
  selalu bisa direkonstruksi dari catatan

## Cadangan Data

Jalankan berkala dari terminal:
```
mysqldump -u root -p koperasi > backup-koperasi.sql
```
Simpan file hasil dump di tempat aman yang berbeda. Backup live terakhir
sebelum migrasi P1–P3 ada di
`C:\Users\radit\AppData\Local\Temp\opencode\koperasi-live-pre-p1p3-20261203-201453`.
