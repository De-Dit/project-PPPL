# STATUS PROYEK: Sistem Informasi Koperasi Simpan Pinjam

> File ini adalah "ingatan" proyek. Jika melanjutkan dengan AI agent (OpenCode)
> atau developer baru, tunjukkan file ini terlebih dahulu agar semua keputusan
> dan langkah tersisa jelas.

Tanggal terakhir diperbarui: 3 Desember 2026

---

## 1. Identitas Proyek

- **Nama aplikasi**: Sistem Informasi Koperasi Simpan Pinjam
- **Nama live**: `KDP Banjar Belanban` (sudah diterapkan di database live;
  istilah banjar `Belanban`)
- **Teknologi**: PHP native (8.5) + MySQL 8, tanpa framework
- **Lokasi proyek**: `C:\koperasi`
- **Server dev**: `php -S localhost:8000` dari `C:\koperasi`, `BASE_URL = ''`
- **Desain**: mengikuti prototipe Figma milik user (tema krem/cokelat hangat +
  biru, font Plus Jakarta Sans). Referensi gambar prototipe tersimpan di
  `C:\Koperasi UI_UX\Koperasi Admin.png` dan
  `C:\Koperasi UI_UX\Koperasi Nasabah atau User.png`.
- **Database uji**: `koperasi_dev` (data uji UI). **Database live**: `koperasi`.
  Arahkan aplikasi ke database uji dengan environment variable
  `KOPERASI_DB=koperasi_dev`; default tetap `koperasi`.
- **Logo resmi**: `assets/img/logo-kdp.svg`; catatan hak cipta di
  `assets/img/README-LOGO.txt`.

## 2. Keputusan Bisnis yang Mengikat (JANGAN dilanggar tanpa konfirmasi user)

1. **Dua peran saja**: `admin` dan `nasabah`. Admin merangkap kasir/teller.
   Tidak ada peran ketiga dan tidak ada audit log terpisah.
2. **Pembayaran**: nasabah hanya melihat nomor rekening koperasi lalu
   mengunggah bukti transfer. Admin memverifikasi. Tanpa OCR, Virtual Account,
   payment gateway, atau kuitansi PDF otomatis.
3. **Istilah adat Bali** dipakai di UI dan bisa diubah lewat Pengaturan:
   Prajuru = admin, Krama = nasabah, Banjar = nama banjar (`Belanban`).
4. **Lupa password**: NIK + nomor telepon terdaftar, lalu OTP 6 digit via
   WhatsApp. Gateway belum ada, jadi mode demo menampilkan OTP di layar.
   Struktur siap Fonnte/Wablas lewat `WA_GATEWAY_URL` dan `WA_GATEWAY_TOKEN`.
5. **Laporan** harus bisa dicetak (Print / Save as PDF) dan diekspor CSV
   (UTF-8 BOM untuk Excel).
6. **Tabungan**: tiga saldo per rekening (saldo tabungan, simpanan pokok,
   simpanan wajib). Tidak ada tabungan sukarela.
7. **Registrasi baru**: langsung aktif tanpa verifikasi admin.
8. **Bunga pinjaman P0**: 0,5% per bulan dari **sisa pokok** (pokok tetap,
   bunga menurun). Bukan flat dari pokok awal.
9. **Denda P0**: 0,5% per hari dari **jumlah angsuran**, dihitung mulai H+1
   setelah jatuh tempo. Contoh: angsuran Rp2.100.000 terlambat 3 hari =
   Rp31.500.
10. **Bunga tabungan P0**: 0,5% per bulan dari **saldo rata-rata harian**,
    diproses otomatis bulanan dan idempoten per rekening-periode.
11. **Biaya admin P0**: 0,5% dari pokok pinjaman, dipotong dari pencairan
    tunai. Contoh: pokok Rp20.000.000, biaya Rp100.000, diterima
    Rp19.900.000.
12. **Kelebihan bayar**: dialokasikan otomatis ke angsuran berikutnya. Sisa
    yang belum cukup menutup satu angsuran disimpan di `kredit.saldo_lebih`.
13. **Ledger kas internal** (`jurnal_kas`) dicatat otomatis dan tidak punya
    menu khusus; dipakai laporan P2.
14. **Notifikasi P1**: in-app saja, tanpa WhatsApp/email. Template formal
    disetujui: `[{koperasi}] {pesan} Terima kasih.` Placeholder wajib
    `{koperasi}` dan `{pesan}`; dapat diubah lewat **Pengaturan**.
15. **Dokumen P1**: upload foto KTP, KK, dan jaminan; berkas asli tetap
    disimpan offline. Admin hanya memeriksa kelengkapan dan membuka tautan
    berkas. SP3K formal dicetak PDF.
16. **Laporan P2**: kas harian, arus kas, neraca, rekap simpanan anggota,
    jurnal transaksi, dan jadwal angsuran. **Neraca dimulai dari nol** dan
    mengikuti transaksi; saldo awal kas/piutang/simpanan/modal tidak diminta.
    Jenis lama `tabungan` dialiaskan ke `simpanan`; laporan default
    `kas_harian`.
17. **Pengaduan P2**: semua pengaduan diprioritaskan sama, target tanggapan
    24 jam, antrean FIFO. Tanpa mediasi tunggakan.
18. **P3**: logo orisinal dengan hak cipta, FAQ formal publik, layout tetap
    seperti prototipe. Nama resmi sudah final: `KDP Banjar Belanban`.

## 3. Struktur Database (`database/schema.sql`)

- `users`: username, password_hash, role `admin`/`nasabah`, status.
- `nasabah`: kode `NSB-0001`, NIK 16 digit unik, telepon, alamat.
- `rekening_tabungan`: satu per nasabah; `saldo`, `simpanan_pokok`,
  `simpanan_wajib`, nomor rekening otomatis `890xxxxxx`.
- `transaksi_tabungan`: jurnal satu-sumber-kebenaran. `jenis` ENUM:
  `setor`, `tarik`, `simpanan_wajib`, `simpanan_pokok`, `bagi_hasil`
  (data lama), `bunga_tabungan`.
- `kredit`: status `diajukan`/`disetujui`/`ditolak`/`aktif`/`lunas`/`macet`.
  Kolom P0: `metode_bunga` (`flat`/`efektif`, default efektif),
  `biaya_admin`, `pokok_diterima`, `saldo_lebih`, `tanggal_pencairan`.
- `angsuran`: `pokok`, `bunga`, `jumlah`, `sisa_pokok`, `denda`, status.
- `pembayaran`: `nominal`, `metode` (`transfer`/`tunai`), `bank_pengirim`,
  `nama_pengirim`, `tanggal_transfer`, `nomor_referensi`, `kelebihan`,
  `bukti_transfer` ('TUNAI' untuk kasir), status menunggu/diterima/ditolak.
- `pembayaran_alokasi`: rincian pokok/bunga/denda per angsuran yang dilunasi
  oleh satu pembayaran.
- `bunga_tabungan_bulanan`: riwayat bunga per rekening per `periode` (YYYY-MM),
  unik `(id_rekening, periode)` sehingga proses ulang idempoten.
- `jurnal_kas`: ledger kas internal (`sifat` kas/akrual, `jenis`
  masuk/keluar, `kategori`, referensi tabel/id, nominal).
- `pengajuan`: `kredit`/`kendala`; status
  menunggu/ditinjau/diterima/ditolak/selesai; `balasan_admin`,
  `ditindaklanjuti_pada`.
- `otp_reset`: kode hash, kedaluwarsa 5 menit, sekali pakai.
- `notifikasi` (P1): `id_user`, `jenis`, `judul`, `pesan`, `tautan`,
  `referensi_tabel`, `referensi_id`, `dibaca_pada`, `dibuat_pada`; indeks
  `(id_user, dibaca_pada, dibuat_pada)`.
- `dokumen_nasabah` (P1): satu baris per `(id_nasabah, jenis)`; jenis
  `ktp`/`kk`/`jaminan`, `nama_file`, `keterangan`, waktu unggah/perbarui.
- `pengaturan`: key-value. Kunci P0: `bunga_pinjaman_persen=0.5`,
  `bunga_tabungan_persen=0.5`, `denda_persen_per_hari=0.5`,
  `biaya_admin_persen=0.5`, `nama_koperasi`, `istilah_*`,
  `no_rekening_koperasi`, `batas_notifikasi_hari`,
  `simpanan_pokok_default`, `simpanan_wajib_bulanan`. Kunci P1:
  `template_notifikasi`.
- `v_tunggakan` (VIEW): angsuran belum lunas dari kredit aktif/macet;
  `denda = jumlah angsuran x denda_persen_per_hari / 100 x hari terlambat`.

## 4. Logika P0 yang Sudah Diimplementasikan

- **Jadwal efektif** (`jadwal_angsuran_efektif()`): pokok per bulan tetap,
  bunga bulan ke-n = sisa pokok x 0,5%. Rp20.000.000/10 bulan menghasilkan
  angsuran Rp2.100.000 turun sampai Rp2.010.000.
- **Denda** (`hitung_denda()`, `tagihan_angsuran()`): persentase per hari dari
  jumlah angsuran, dihitung per tanggal acuan (tanggal transfer atau hari ini).
- **Alokasi pembayaran** (`alokasikan_pembayaran()`): melunasi angsuran
  berurutan; denda dihitung per tanggal; kelebihan lanjut ke angsuran
  berikutnya; sisa yang belum cukup masuk `kredit.saldo_lebih`; kredit
  otomatis `lunas` bila semua angsuran lunas.
- **Bunga tabungan** (`saldo_rata_rata_bulanan()`,
  `proses_bunga_tabungan_bulanan()`): saldo rata-rata harian x 0,5%, dicatat
  ke `bunga_tabungan_bulanan`, `transaksi_tabungan`, dan `jurnal_kas`.
  Diproses otomatis dari dashboard admin dan tombol di Data Transaksi.
- **Pencairan** (`admin/verifikasi_kredit.php`): biaya admin 0,5% dipotong,
  `pokok_diterima` dicatat, jadwal angsuran efektif dibuat, dan ledger
  pencairan/biaya admin dicatat.
- **Pembayaran tunai** (`admin/verifikasi_bukti.php`): nominal diterima,
  dialokasikan ke angsuran, denda sampai hari ini, dan dicegah dobel dengan
  bukti transfer yang masih menunggu.
- **Update saldo** (`admin/transaksi.php`, dalam transaksi DB):
  `tarik` mengurangi `saldo` (validasi saldo cukup); `setor` dan
  `bunga_tabungan` menambah `saldo`; `simpanan_pokok` menambah
  `simpanan_pokok` (sekali per rekening); `simpanan_wajib` menambah
  `simpanan_wajib`. Semua transaksi dicatat ke `jurnal_kas`.
- **Dashboard admin**: memproses bunga tabungan periode tertutup secara
  otomatis, membaca antrean dari `pengajuan` dan `pembayaran`.
- **Keamanan**: `password_hash`, OTP hash, CSRF di semua form, prepared
  statement, validasi nominal server-side, `e()` untuk escape output.

## 5. Struktur Folder

```
C:\koperasi\
├── index.php                    redirect ke login
├── faq.php                      FAQ formal publik (P3)
├── README.md                    petunjuk setup
├── STATUS-PROYEK.md             <-- file ini
├── config\config.php            DB creds, OTP, WA gateway, helper global
├── auth\                        login, register, logout, lupa-password
├── nasabah\                     dashboard, saldo, riwayat, tunggakan,
│                                pembayaran, kredit, sp3k, pengajuan,
│                                notifikasi, dokumen, menu, profil
├── admin\                       dashboard, nasabah, tabungan, transaksi,
│                                kredit, verifikasi_kredit, verifikasi_bukti,
│                                tunggakan, pengaduan, laporan, pengaturan,
│                                akun, notifikasi, dokumen, dokumen_kelola,
│                                sp3k
├── includes\                    helpers.php, layout_nasabah.php,
│                                layout_admin.php, sp3k.php
├── database\                    schema.sql (installer tunggal),
│                                koperasi_data_live.sql (dump data live),
│                                seed_admin.php (opsional), .htaccess
├── assets\css\style.css         satu file tema lengkap
├── assets\img\logo-kdp.svg      logo resmi + README-LOGO.txt
├── uploads\bukti_transfer\      tujuan upload bukti (perlu writable)
├── uploads\dokumen\             tujuan upload KTP/KK/jaminan (perlu writable)
└── uploads\lampiran_pengaduan\  lampiran laporan kendala (perlu writable)
```

## 6. Status Pengerjaan

### 6a. P0: selesai dan sudah live
- Formula bunga pinjaman, denda, bunga tabungan, biaya admin, alokasi
  pembayaran, saldo lebih, dan ledger sudah diterapkan.
- `database/migrasi_p0.sql` sudah dijalankan di database live. **Jangan
  jalankan ulang** karena `ALTER TABLE` tidak idempoten.
- Data uji live (kredit #1, angsuran, pembayaran, pengajuan, dua file bukti)
  sudah dihapus.
- Uji otomatis P0 (35 assertion) lulus di `koperasi_schema_test`. Semua
  halaman admin dan nasabah merespons HTTP 200 tanpa fatal error/warning.
- Backup live pra-P0:
  `C:\Users\radit\AppData\Local\Temp\opencode\koperasi-live-pre-p0-20261203-104932`.

### 6b. P1: selesai dan sudah live
- **Notifikasi in-app**: helper `notifikasi_pesan()`, `notifikasi_kirim()`,
  `notifikasi_kirim_admin()`, `notifikasi_belum_dibaca()`,
  `notifikasi_jatuh_tempo()`; lonceng + badge unread di layout admin dan
  nasabah; halaman `admin/notifikasi.php` dan `nasabah/notifikasi.php`
  dengan tautan ber-token.
- **Template formal** `[{koperasi}] {pesan} Terima kasih.` tersimpan di
  `pengaturan.template_notifikasi`, dapat diubah lewat Pengaturan, dan
  divalidasi wajib memuat `{koperasi}` dan `{pesan}`.
- Notifikasi terhubung ke: unggah dokumen, verifikasi/tolak bukti bayar,
  pembayaran tunai, persetujuan/penolakan kredit, pengajuan kredit/kendala,
  balasan pengaduan, dan pengingat jatuh tempo.
- **Dokumen anggota**: unggah KTP, KK, dan jaminan (maks 5 MB per berkas);
  halaman `nasabah/dokumen.php` dan pemeriksaan `admin/dokumen.php`;
  status kelengkapan tampil di `admin/nasabah.php` dan
  `admin/verifikasi_kredit.php`. Berkas asli tetap di kantor.
- **SP3K formal**: renderer bersama `includes/sp3k.php` dipakai
  `admin/sp3k.php` dan `nasabah/sp3k.php`; nomor surat, rincian pokok/bunga,
  biaya admin, dana diterima, terbilang, dan tanda tangan; siap cetak PDF.
  Data legacy tanpa rincian pokok/bunga ditangani.
- `database/migrasi_p1_p3.sql` sudah diterapkan di dev dan live (additive,
  tanpa DROP). `database/schema.sql` sudah memuat tabel baru dan diuji impor
  ke database terpisah.

### 6c. P2: selesai dan sudah live
- **Laporan** (`admin/laporan.php`): `kas_harian` (default), `arus_kas`,
  `neraca`, `simpanan`, `transaksi`, `kredit`. Semua bisa dicetak/PDF dan
  diekspor CSV UTF-8 BOM. `jenis=tabungan` dialiaskan ke `simpanan`.
- **Neraca** dimulai dari nol: kas dari `jurnal_kas` sifat `kas`; piutang
  dari pokok angsuran belum lunas (fallback `jumlah` untuk data legacy);
  kewajiban dari `rekening_tabungan.saldo`; ekuitas = pokok + wajib + SHU
  penyeimbang. Tidak ada input saldo awal.
- **Pengaduan FIFO** (`admin/pengaduan.php`): antrean FIFO, target 24 jam,
  ringkasan tiket aktif/terlambat, balasan admin + notifikasi ke nasabah.
- Satu admin, tanpa audit log, tanpa mediasi tunggakan.

### 6d. P3: selesai dan sudah live
- **Logo orisinal** `assets/img/logo-kdp.svg` dengan catatan hak cipta
  `assets/img/README-LOGO.txt`; dipakai di layout admin/nasabah, favicon,
  dan meta copyright.
- **FAQ formal publik** `faq.php` berisi 15 pertanyaan/jawaban sesuai aturan
  P0–P2; ditautkan dari halaman auth, menu nasabah, dan sidebar admin.
- Layout tetap mengikuti prototipe; nama resmi `KDP Banjar Belanban`.

### 6e. Kondisi live dan sisa pekerjaan
- Live `koperasi` sudah dimigrasikan ke P1–P3 dan nama diubah menjadi
  `KDP Banjar Belanban` / istilah `Belanban`.
- Data live tetap: 3 user, 2 nasabah, 2 rekening, 0 kredit, 0 angsuran,
  0 pembayaran, 0 pengajuan, 0 transaksi tabungan, 0 jurnal.
- Backup live pra-P1/P3:
  `C:\Users\radit\AppData\Local\Temp\opencode\koperasi-live-pre-p1p3-20261203-201453`
  (`koperasi.sql`, `koperasi-schema.sql`, `README.txt`).
- Seluruh halaman admin live dan `faq.php` merespons HTTP 200 tanpa fatal
  error/warning. Halaman nasabah live belum diuji karena kata sandi asli
  nasabah tidak diketahui dan tidak boleh direset tanpa izin.
- **Menunggu input user**: kredensial gateway WhatsApp untuk OTP sungguhan
  (`WA_GATEWAY_URL`, `WA_GATEWAY_TOKEN`). Tidak ada pekerjaan fitur lain yang
  tertunda.

### 6f. Penguatan pesan admin, dokumen, dan lampiran (3 Desember 2026)
- **Pesan admin wajib** pada semua aksi admin yang mengubah data anggota:
  tambah/edit/nonaktif/reset anggota, setor/tarik/simpanan, persetujuan dan
  penolakan kredit, penerimaan/penolakan bukti transfer, pembayaran tunai,
  CRUD dokumen, dan tindak lanjut pengaduan. Pesan minimal 10 karakter dan
  disimpan dalam transaksi database yang sama dengan perubahan data.
- **Notifikasi ketat**: `notifikasi_kirim_wajib()` dipakai di dalam transaksi;
  bila notifikasi gagal, perubahan data di-rollback. Badge belum dibaca
  tersedia di header dan menu Notifikasi nasabah.
- **Dokumen**: `dokumen_file_ada()` memeriksa berkas fisik. Pengajuan kredit
  diblokir bila KTP, KK, atau jaminan belum lengkap; persetujuan admin juga
  diblokir. Halaman baru `admin/dokumen_kelola.php` untuk tambah/ganti/hapus
  dokumen dengan pesan admin wajib.
- **Bukti transfer**: pembayaran transfer tidak dapat diterima tanpa berkas
  bukti yang valid; tombol Terima dinonaktifkan bila bukti tidak sah.
- **Laporan kendala**: validasi apa yang dilaporkan (5–150 karakter),
  keterangan (30–2.000 karakter), pernyataan tanggung jawab, dan lampiran
  opsional maksimal 3 berkas JPG/PNG/PDF 5 MB di
  `uploads/lampiran_pengaduan/`. Tabel baru `pengajuan_lampiran` dan migrasi
  additive `database/migrasi_pengaduan_lampiran.sql`.
- Migrasi lampiran sudah diterapkan di `koperasi_dev` dan live `koperasi`
  (3 Desember 2026). Backup live pra-migrasi:
  `C:\Users\radit\AppData\Local\Temp\opencode\koperasi-live-pre-lampiran-20261203-213929`.
  Smoke test live: seluruh halaman admin dan `faq.php` HTTP 200 tanpa warning.
- Proses bunga tabungan massal mengirim notifikasi otomatis per anggota
  terdampak, tanpa pesan admin batch.

### 6g. Installer MySQL tunggal (3 Desember 2026)
- **`database/schema.sql`** kini menjadi installer tunggal untuk database
  kosong: `CREATE DATABASE koperasi`, 16 tabel, view `v_tunggakan`, 14
  pengaturan awal, dan akun `admin` / `admin123`. Pengaturan memakai
  `INSERT IGNORE` dan akun admin memakai `INSERT IGNORE`, sehingga file aman
  diimpor ulang tanpa menimpa data atau menggandakan akun.
- **`database/koperasi_data_live.sql`** adalah dump lengkap live `koperasi`
  (struktur + data) yang diambil 3 Desember 2026. File ini berdiri sendiri
  dan memakai `DROP TABLE`; mengimpornya ke database berisi data akan
  mengganti seluruh data dengan snapshot. Data sensitif dan berkas di
  `uploads/` tidak termasuk dalam dump.
- **`database/.htaccess`** menolak akses web ke file `.sql`/`.md` saat
  memakai Apache. Server bawaan PHP (`php -S`) tidak membaca `.htaccess`,
  jadi jangan dijalankan di jaringan publik.
- Uji installer di `koperasi_import_test`: 16 tabel + 1 view, 14 pengaturan,
  akun admin valid, login `admin/admin123` berhasil, seluruh halaman admin
  HTTP 200, dan impor ulang tidak menggandakan data.
- Uji dump data di `koperasi_data_test`: jumlah baris 16 tabel sama dengan
  live, akun admin valid, lampiran pengaduan terbaca, seluruh halaman admin
  HTTP 200. Kedua database uji dan file sementara sudah dihapus.
- Enam file migrasi lama (`migrasi_live_schema.sql`, `migrasi_nik_unique.sql`,
  `migrasi_collation_tunggakan.sql`, `migrasi_p0.sql`, `migrasi_p1_p3.sql`,
  `migrasi_pengaduan_lampiran.sql`) sudah dihapus dari folder `database`
  setelah skema final dikonsolidasikan ke `schema.sql`. Folder `database`
  kini berisi `schema.sql`, `koperasi_data_live.sql`, `.htaccess`, dan
  `seed_admin.php`. Referensi `migrasi_*.sql` pada bagian 6a–6f adalah
  catatan historis; file fisiknya tidak ada lagi.
- `seed_admin.php` masih tersedia sebagai fallback untuk database lama yang
  belum punya akun admin. File ini tidak dipanggil aplikasi dan boleh
  dihapus bila tidak diperlukan.
- **Dokumentasi tertunda**: `README.md` masih memuat daftar enam migrasi lama
  pada bagian upgrade database lama. Daftar itu sudah tidak sesuai dengan isi
  folder dan perlu diperbarui.

## 7. Catatan Lingkungan (Windows)

- PHP 8.5.1 di `C:\PHP\php.exe`
- MySQL Server 8.0 (service MySQL80), `mysql.exe` di
  `C:\Program Files\MySQL\MySQL Server 8.0\bin\`
- Database uji: `koperasi_dev`; database live: `koperasi`
- Prototipe referensi: `C:\Koperasi UI_UX\`
- Server uji yang dipakai saat pengujian: port 8098 (live) dan 8099 (dev);
  hentikan bila tidak dipakai. Port 8000 juga pernah dipakai.

## 8. Cara Melanjutkan dengan AI Agent

1. Jalankan OpenCode di `C:\koperasi`.
2. Kirim file ini dan bilang: "lanjutkan proyek ini sesuai STATUS-PROYEK.md".
3. P0–P3 sudah selesai. Jangan mengulang migrasi yang sudah diterapkan.
4. Jangan menghapus atau mengubah data live tanpa backup dan konfirmasi.
5. Jangan menambahkan fitur yang sudah dinyatakan tidak dipakai (OCR, payment
   gateway, audit log, mediasi tunggakan, tabungan sukarela).

## 9. Riwayat Perubahan

### 30 November - 1 Desember 2026
- Kode nasabah baru dihitung dari `MAX(kode_nasabah)`; NIK unik; badge
  verifikasi membaca `pengajuan`; tautan bukti memakai `id_pembayaran`;
  halaman `admin/akun.php`; collation diselaraskan; drift skema live
  diselaraskan.

### 3 Desember 2026
- P0 diterapkan: migrasi additive `database/migrasi_p0.sql`, formula efektif,
  denda persentase, bunga tabungan rata-rata harian, biaya admin, saldo lebih,
  dan ledger `jurnal_kas`.
- Istilah "bagi hasil" diganti "bunga tabungan" di seluruh UI; data lama tetap
  dikenali.
- Uji 35 assertion lulus; seluruh halaman admin/nasabah live bersih; CSV bersih.
- Data uji live dihapus, akun asli dipertahankan.
- P1–P3 diterapkan: notifikasi in-app, dokumen KTP/KK/jaminan, SP3K formal,
  enam laporan P2, pengaduan FIFO 24 jam, logo resmi, dan FAQ publik.
- Migrasi `database/migrasi_p1_p3.sql` diterapkan ke `koperasi_dev` dan live
  `koperasi`; nama live diubah menjadi `KDP Banjar Belanban`.
- Pengujian dev: seluruh halaman admin/nasabah HTTP 200; unggah dokumen,
  notifikasi, buka notifikasi, pengaduan FIFO, pembayaran tunai, pengingat
  jatuh tempo, SP3K, dan semua CSV lulus. Data QA dev dibersihkan.
- Backup live pra-P1/P3 dibuat sebelum migrasi; live tetap utuh dan bersih.
- Penguatan pesan admin wajib, verifikasi dokumen/bukti, CRUD dokumen, dan
  lampiran laporan kendala. Migrasi `pengaduan_lampiran` sudah diterapkan di
  dev dan live, dengan backup live sebelum migrasi.
