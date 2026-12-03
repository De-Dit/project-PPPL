<?php
/**
 * Menu: kumpulan halaman lain untuk nasabah (di luar 4 tab utama).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$notifBelum = notifikasi_belum_dibaca((int)$_SESSION['id_user']);

layout_nasabah_buka('Menu', 'menu');
?>

<div class="kartu">
    <h2>Layanan Lainnya</h2>
    <div class="daftar">
        <a class="baris-item" href="<?= BASE_URL ?>/nasabah/kredit.php" style="text-decoration:none;color:var(--text)">
            <span class="baris-ikon"><?= ikon('kredit', 18) ?></span>
            <span class="baris-isi">
                <strong>Pinjaman Saya</strong>
                <small>Daftar pinjaman dan jadwal angsuran</small>
            </span>
            <?= ikon('kembali', 16) ?>
        </a>
        <a class="baris-item" href="<?= BASE_URL ?>/nasabah/notifikasi.php" style="text-decoration:none;color:var(--text)">
            <span class="baris-ikon"><?= ikon('lonceng', 18) ?></span>
            <span class="baris-isi">
                <strong>
                    Notifikasi
                    <?php if ($notifBelum > 0): ?>
                        <span class="badge badge-merah"><?= $notifBelum > 99 ? '99+' : $notifBelum ?></span>
                    <?php endif; ?>
                </strong>
                <small>Kabar pembayaran, pinjaman, dan laporan</small>
            </span>
            <?= ikon('kembali', 16) ?>
        </a>
        <a class="baris-item" href="<?= BASE_URL ?>/nasabah/dokumen.php" style="text-decoration:none;color:var(--text)">
            <span class="baris-ikon"><?= ikon('dokumen', 18) ?></span>
            <span class="baris-isi">
                <strong>Dokumen Persyaratan</strong>
                <small>Unggah KTP, KK, dan jaminan</small>
            </span>
            <?= ikon('kembali', 16) ?>
        </a>
        <a class="baris-item" href="<?= BASE_URL ?>/faq.php" style="text-decoration:none;color:var(--text)">
            <span class="baris-ikon"><?= ikon('pengaduan', 18) ?></span>
            <span class="baris-isi">
                <strong>Pertanyaan Umum</strong>
                <small>Penjelasan simpanan, pinjaman, dan layanan</small>
            </span>
            <?= ikon('kembali', 16) ?>
        </a>
        <a class="baris-item" href="<?= BASE_URL ?>/nasabah/pengajuan.php" style="text-decoration:none;color:var(--text)">
            <span class="baris-ikon"><?= ikon('pengajuan', 18) ?></span>
            <span class="baris-isi">
                <strong>Pengajuan & Laporan</strong>
                <small>Ajukan pinjaman atau sampaikan kendala</small>
            </span>
            <?= ikon('kembali', 16) ?>
        </a>
        <a class="baris-item" href="<?= BASE_URL ?>/nasabah/profil.php" style="text-decoration:none;color:var(--text)">
            <span class="baris-ikon"><?= ikon('profil', 18) ?></span>
            <span class="baris-isi">
                <strong>Profil & Ganti Sandi</strong>
                <small>Data diri dan keamanan akun</small>
            </span>
            <?= ikon('kembali', 16) ?>
        </a>
    </div>
</div>

<div class="kartu">
    <h2>Butuh Bantuan?</h2>
    <?php $waAdmin = pengaturan('no_whatsapp_admin'); ?>
    <?php if ($waAdmin !== ''): ?>
        <p class="kartu-sub">
            Hubungi admin koperasi melalui WhatsApp
            <strong><?= e($waAdmin) ?></strong> atau gunakan formulir lapor kendala.
        </p>
        <a class="btn btn-outline btn-block"
           href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', $waAdmin)) ?>">
            Buka WhatsApp Admin
        </a>
    <?php else: ?>
        <p class="kartu-sub">
            Nomor WhatsApp admin belum diatur oleh koperasi. Gunakan formulir
            <a href="<?= BASE_URL ?>/nasabah/pengajuan.php?jenis=kendala">lapor kendala</a>
            untuk menyampaikan pertanyaan Anda.
        </p>
    <?php endif; ?>
</div>

<a class="btn btn-danger btn-block" href="<?= BASE_URL ?>/auth/logout.php">Keluar dari Akun</a>

<?php layout_nasabah_tutup('menu'); ?>
