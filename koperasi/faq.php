<?php
/**
 * FAQ formal: pertanyaan yang paling sering diajukan anggota.
 * Halaman publik; tautan kembali menyesuaikan status masuk.
 */

require_once __DIR__ . '/config/config.php';

$koperasi = pengaturan('nama_koperasi');
$banjar   = istilah('banjar');
$waAdmin  = pengaturan('no_whatsapp_admin');
$kembali  = '/auth/login.php';
if (is_logged_in()) {
    $kembali = current_role() === 'admin'
        ? '/admin/dashboard.php'
        : '/nasabah/dashboard.php';
}

$daftarFaq = [
    [
        'tanya' => 'Apa itu ' . $koperasi . '?',
        'jawab' => $koperasi . ' adalah koperasi simpan pinjam Banjar ' . $banjar
            . ' yang melayani anggota dalam menyimpan dana dan mengajukan pinjaman.'
            . ' Seluruh pencatatan simpanan, pinjaman, dan pembayaran dilakukan'
            . ' melalui aplikasi ini.',
    ],
    [
        'tanya' => 'Siapa yang dapat menjadi anggota?',
        'jawab' => 'Warga Banjar ' . $banjar . ' yang mendaftar melalui halaman'
            . ' pendaftaran anggota. Pendaftaran langsung aktif. Data yang diperlukan'
            . ' adalah nama lengkap, NIK 16 digit, nomor telepon, alamat, serta'
            . ' username dan kata sandi.',
    ],
    [
        'tanya' => 'Bagaimana cara mengajukan pinjaman?',
        'jawab' => 'Masuk ke akun Anda, buka menu Pengajuan & Laporan, pilih'
            . ' pengajuan pinjaman, lalu isi judul, tujuan, nominal, dan tenor.'
            . ' Pengurus akan meninjau pengajuan tersebut. Jika disetujui, jadwal'
            . ' angsuran dibuat otomatis dan Surat Persetujuan Pemberian Pinjaman'
            . ' (SP3K) dapat dicetak dari menu Pinjaman Saya.',
    ],
    [
        'tanya' => 'Berapa bunga pinjaman yang berlaku?',
        'jawab' => 'Bunga pinjaman adalah 0,5% per bulan dari sisa pokok pinjaman.'
            . ' Pokok angsuran tetap setiap bulan, sedangkan bunga menurun karena'
            . ' dihitung dari sisa pokok. Dengan demikian, jumlah angsuran setiap'
            . ' bulan semakin kecil.',
    ],
    [
        'tanya' => 'Apa akibat jika angsuran terlambat dibayar?',
        'jawab' => 'Denda keterlambatan sebesar 0,5% per hari dari jumlah angsuran,'
            . ' dihitung mulai hari berikutnya setelah tanggal jatuh tempo. Denda'
            . ' ditampilkan pada menu Tunggakan dan dihitung sampai tanggal'
            . ' pembayaran.',
    ],
    [
        'tanya' => 'Apakah ada biaya administrasi?',
        'jawab' => 'Ya. Biaya administrasi sebesar 0,5% dari pokok pinjaman'
            . ' dipotong dari dana yang dicairkan. Contoh: pokok Rp20.000.000'
            . ' dikenai biaya Rp100.000, sehingga dana yang diterima tunai'
            . ' Rp19.900.000.',
    ],
    [
        'tanya' => 'Bagaimana cara membayar angsuran?',
        'jawab' => 'Buka menu Tunggakan, pilih angsuran yang akan dibayar, lalu'
            . ' lakukan transfer ke rekening koperasi yang tertera. Setelah itu'
            . ' unggah bukti transfer melalui aplikasi. Pembayaran juga dapat'
            . ' dilakukan tunai di kantor koperasi. Admin akan memeriksa dan'
            . ' memverifikasi pembayaran Anda.',
    ],
    [
        'tanya' => 'Apa yang terjadi jika pembayaran melebihi tagihan?',
        'jawab' => 'Kelebihan pembayaran dialokasikan otomatis ke angsuran'
            . ' berikutnya. Jika belum cukup untuk menutup satu angsuran penuh,'
            . ' sisanya disimpan sebagai saldo lebih pada pinjaman Anda dan dipakai'
            . ' pada pembayaran berikutnya.',
    ],
    [
        'tanya' => 'Berapa bunga tabungan dan bagaimana perhitungannya?',
        'jawab' => 'Bunga tabungan sebesar 0,5% per bulan dari saldo rata-rata'
            . ' harian. Bunga dihitung dan dicatat otomatis setiap bulan untuk'
            . ' periode yang sudah berjalan. Setiap rekening hanya menerima bunga'
            . ' satu kali untuk setiap periode.',
    ],
    [
        'tanya' => 'Apa saja jenis simpanan anggota?',
        'jawab' => 'Setiap anggota memiliki tiga saldo: saldo tabungan, simpanan'
            . ' pokok, dan simpanan wajib. Saldo tabungan dapat disetor atau'
            . ' ditarik sesuai ketentuan koperasi. Simpanan pokok dan simpanan'
            . ' wajib dicatat terpisah dan tidak dapat ditarik selama masih menjadi'
            . ' anggota.',
    ],
    [
        'tanya' => 'Dokumen apa yang perlu diunggah?',
        'jawab' => 'Anggota mengunggah salinan KTP, Kartu Keluarga (KK), dan dokumen'
            . ' jaminan melalui menu Dokumen Persyaratan. Berkas asli tetap dibawa'
            . ' dan disimpan di kantor koperasi. Format berkas JPG, PNG, atau PDF'
            . ' dengan ukuran maksimal 5 MB per berkas. Pengajuan pinjaman hanya'
            . ' dapat dikirim dan disetujui setelah ketiga dokumen wajib tersebut'
            . ' benar-benar tersedia.',
    ],
    [
        'tanya' => 'Bagaimana menyampaikan keluhan atau kendala?',
        'jawab' => 'Gunakan menu Pengajuan & Laporan, lalu pilih laporan kendala.'
            . ' Isi "apa yang akan dilaporkan" dan "keterangan laporan" minimal 30'
            . ' karakter, centang pernyataan tanggung jawab, lalu kirim. Anda dapat'
            . ' melampirkan maksimal 3 berkas JPG, PNG, atau PDF berukuran maksimal'
            . ' 5 MB per berkas. Semua laporan diperlakukan dengan prioritas yang'
            . ' sama dan ditangani berurutan dari yang paling lama (FIFO). Target'
            . ' tanggapan pertama adalah 24 jam. Balasan admin akan muncul pada'
            . ' halaman tersebut dan pada notifikasi aplikasi.',
    ],
    [
        'tanya' => 'Di mana saya dapat melihat notifikasi?',
        'jawab' => 'Notifikasi in-app tersedia melalui ikon lonceng di bagian atas'
            . ' aplikasi atau menu Notifikasi. Notifikasi mencatat pembayaran yang'
            . ' diverifikasi, pengajuan pinjaman, balasan kendala, perubahan data'
            . ' anggota, unggahan dokumen, transaksi tabungan, dan pengingat jatuh'
            . ' tempo. Setiap tindakan admin disertai pesan admin yang menjelaskan'
            . ' apa yang diubah dan alasannya.',
    ],
    [
        'tanya' => 'Bagaimana jika saya lupa kata sandi?',
        'jawab' => 'Buka halaman Lupa Password, masukkan NIK dan nomor telepon yang'
            . ' terdaftar, lalu ikuti petunjuk untuk menerima kode OTP. Kode OTP'
            . ' berlaku selama 5 menit dan hanya dapat dipakai satu kali.',
    ],
    [
        'tanya' => 'Apakah data saya aman?',
        'jawab' => 'Kata sandi disimpan dalam bentuk hash, setiap formulir memakai'
            . ' token CSRF, dan data diakses melalui prepared statement. Dokumen'
            . ' persyaratan hanya dapat dibuka oleh admin koperasi dan anggota yang'
            . ' bersangkutan. Jangan membagikan kata sandi atau kode OTP kepada'
            . ' siapa pun.',
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pertanyaan Umum - <?= e($koperasi) ?></title>
    <meta name="copyright" content="© <?= date('Y') ?> <?= e($koperasi) ?>. Hak cipta dilindungi.">
    <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/img/logo-kdp.svg">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body class="faq-body">
    <header class="faq-header">
        <a class="faq-brand" href="<?= BASE_URL ?><?= e($kembali) ?>">
            <img src="<?= BASE_URL ?>/assets/img/logo-kdp.svg"
                 alt="Logo <?= e($koperasi) ?>" width="46" height="46">
            <span>
                <strong><?= e($koperasi) ?></strong>
                <small>Banjar <?= e($banjar) ?></small>
            </span>
        </a>
        <a class="btn btn-outline" href="<?= BASE_URL ?><?= e($kembali) ?>">
            <?= ikon('kembali', 18) ?> Kembali
        </a>
    </header>

    <main class="faq-wrap">
        <div class="faq-intro">
            <span class="faq-label">Pusat Bantuan</span>
            <h1>Pertanyaan Umum</h1>
            <p>
                Penjelasan resmi mengenai simpanan, pinjaman, pembayaran, dokumen,
                dan layanan <?= e($koperasi) ?>. Jika jawaban di bawah belum
                mencukupi, sampaikan kendala melalui aplikasi atau hubungi pengurus.
            </p>
        </div>

        <div class="faq-daftar">
            <?php foreach ($daftarFaq as $i => $faq): ?>
                <details class="faq-item" <?= $i === 0 ? 'open' : '' ?>>
                    <summary>
                        <span><?= e($faq['tanya']) ?></span>
                        <span class="faq-tanda" aria-hidden="true">+</span>
                    </summary>
                    <div class="faq-jawab"><?= e($faq['jawab']) ?></div>
                </details>
            <?php endforeach; ?>
        </div>

        <div class="faq-kontak">
            <h2>Masih butuh bantuan?</h2>
            <?php if ($waAdmin !== ''): ?>
                <p>
                    Hubungi pengurus melalui WhatsApp
                    <strong><?= e($waAdmin) ?></strong>, atau kirim laporan kendala
                    dari dalam aplikasi. Target tanggapan pertama adalah 24 jam.
                </p>
                <a class="btn btn-primary"
                   href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', $waAdmin)) ?>">
                    Buka WhatsApp Pengurus
                </a>
            <?php else: ?>
                <p>
                    Nomor WhatsApp pengurus belum diatur. Silakan masuk ke aplikasi
                    dan gunakan menu <strong>Pengajuan &amp; Laporan</strong> untuk
                    menyampaikan kendala. Target tanggapan pertama adalah 24 jam.
                </p>
                <a class="btn btn-primary" href="<?= BASE_URL ?><?= e($kembali) ?>">
                    Masuk ke Aplikasi
                </a>
            <?php endif; ?>
        </div>

        <footer class="faq-footer">
            &copy; <?= date('Y') ?> <?= e($koperasi) ?>. Hak cipta dilindungi.
            Logo dan identitas koperasi merupakan karya orisinal pemilik.
        </footer>
    </main>
</body>
</html>
