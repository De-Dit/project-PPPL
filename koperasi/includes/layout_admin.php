<?php
/**
 * Layout sisi admin: sidebar desktop, drawer di ponsel.
 * Pemakaian:
 *
 *   layout_admin_buka('Dashboard', 'dashboard');
 *   // ... isi halaman ...
 *   layout_admin_tutup();
 */

function layout_admin_buka(string $judul, string $aktif = ''): void
{
    require_login('admin');

    $koperasi = pengaturan('nama_koperasi');
    $banjar   = istilah('banjar');
    $istilahN = istilah('nasabah');
    $istilahA = istilah('admin');
    $notifBelum = notifikasi_belum_dibaca((int)($_SESSION['id_user'] ?? 0));

    // Angka pengingat di menu, dihitung dari data nyata.
    $q = db();
    $menungguKredit = (int)$q->query(
        "SELECT COUNT(*) FROM pengajuan WHERE jenis = 'kredit' AND status = 'menunggu'"
    )->fetchColumn();
    $menungguBukti  = (int)$q->query(
        "SELECT COUNT(*) FROM pembayaran WHERE status = 'menunggu'")->fetchColumn();
    $menungguLapor  = (int)$q->query(
        "SELECT COUNT(*) FROM pengajuan WHERE jenis = 'kendala'
         AND status IN ('menunggu','ditinjau')")->fetchColumn();

    $menu = [
        ['dashboard.php',         'beranda',    'Dashboard',         'dashboard',         0],
        ['notifikasi.php',        'lonceng',    'Notifikasi',        'notifikasi',        $notifBelum],
        ['nasabah.php',           'users',      'Data ' . $istilahN, 'nasabah',           0],
        ['dokumen.php',           'dokumen',    'Dokumen ' . $istilahN, 'dokumen',         0],
        ['tabungan.php',          'rekening',   'Data Tabungan',     'tabungan',          0],
        ['transaksi.php',         'kas',        'Data Transaksi',    'transaksi',         0],
        ['kredit.php',            'kredit',     'Data Kredit',       'kredit',            0],
        ['verifikasi_kredit.php', 'verifikasi', 'Verifikasi Kredit', 'verifikasi_kredit', $menungguKredit],
        ['verifikasi_bukti.php',  'kirim',      'Verifikasi Bukti',  'verifikasi_bukti',  $menungguBukti],
        ['tunggakan.php',         'tunggakan',  'Tunggakan',         'tunggakan',         0],
        ['pengaduan.php',         'pengaduan',  'Laporan & Kendala', 'pengaduan',         $menungguLapor],
        ['laporan.php',           'laporan',    'Laporan',           'laporan',           0],
        ['pengaturan.php',        'pengaturan', 'Pengaturan',        'pengaturan',        0],
        ['akun.php',              'profil',     'Akun ' . $istilahA, 'akun',              0],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul) ?> - <?= e($koperasi) ?></title>
    <meta name="copyright" content="© <?= date('Y') ?> <?= e($koperasi) ?>. Hak cipta dilindungi.">
    <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/img/logo-kdp.svg">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body class="app-admin">
<div class="a-shell">
    <input type="checkbox" id="drawer" class="drawer-tombol" aria-hidden="true">

    <aside class="a-sidebar">
        <div class="a-brand">
            <img class="a-logo" src="<?= BASE_URL ?>/assets/img/logo-kdp.svg"
                 alt="Logo <?= e($koperasi) ?>" width="42" height="42">
            <span>
                <strong><?= e($koperasi) ?></strong>
                <small>Banjar <?= e($banjar) ?></small>
            </span>
        </div>
        <nav class="a-menu" aria-label="Menu admin">
            <?php foreach ($menu as [$file, $ikonNama, $label, $kunci, $jumlah]): ?>
                <a href="<?= BASE_URL ?>/admin/<?= $file ?>"
                   class="<?= $aktif === $kunci ? 'aktif' : '' ?>"
                   <?= $aktif === $kunci ? 'aria-current="page"' : '' ?>>
                    <?= ikon($ikonNama, 20) ?>
                    <span><?= e($label) ?></span>
                    <?php if ($jumlah > 0): ?>
                        <b class="a-lencana"><?= $jumlah ?></b>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
            <a href="<?= BASE_URL ?>/faq.php" target="_blank" rel="noopener">
                <?= ikon('pengaduan', 20) ?>
                <span>Pertanyaan Umum</span>
            </a>
        </nav>
        <div class="a-user">
            <span class="a-user-ava" aria-hidden="true"><?= e(strtoupper(substr($_SESSION['username'] ?? 'A', 0, 1))) ?></span>
            <span>
                <strong><?= e($_SESSION['username'] ?? '') ?></strong>
                <a href="<?= BASE_URL ?>/admin/akun.php"><?= e($istilahA) ?></a> &middot;
                <a href="<?= BASE_URL ?>/auth/logout.php">Keluar</a>
            </span>
        </div>
    </aside>

    <div class="a-area">
        <header class="a-topbar">
            <label for="drawer" class="a-drawer-ikon" aria-label="Buka menu">
                <?= ikon('menu', 22) ?><span>Menu</span>
            </label>
            <h1><?= e($judul) ?></h1>
            <a class="a-topbar-aksi" href="<?= BASE_URL ?>/admin/notifikasi.php"
               aria-label="Notifikasi<?= $notifBelum > 0 ? ', ' . $notifBelum . ' belum dibaca' : '' ?>">
                <?= ikon('lonceng', 21) ?>
                <?php if ($notifBelum > 0): ?>
                    <b class="a-topbar-lencana"><?= $notifBelum > 99 ? '99+' : $notifBelum ?></b>
                <?php endif; ?>
            </a>
        </header>

        <main class="a-main">
            <?php if ($flash = flash_get()): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>
<?php
}

function layout_admin_tutup(): void
{
    ?>
        </main>
    </div>
</div>
<script>
// Drawer ponsel: tutup saat tautan menu dipilih.
document.addEventListener('click', function (e) {
    if (e.target.closest('.a-menu a')) {
        document.getElementById('drawer').checked = false;
    }
});
</script>
</body>
</html>
<?php
}
