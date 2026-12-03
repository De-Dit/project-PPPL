<?php
/**
 * Layout sisi nasabah: header ringkas + bottom-nav,
 * mobile-first mengikuti prototipe. Pemakaian:
 *
 *   layout_nasabah_buka('Beranda', 'beranda');
 *   // ... isi halaman ...
 *   layout_nasabah_tutup();
 */

function layout_nasabah_buka(string $judul, string $aktif = ''): void
{
    require_login('nasabah');
    $nama   = istilah('nasabah');
    $koperasi = pengaturan('nama_koperasi');
    $banjar = istilah('banjar');
    $notifBelum = notifikasi_belum_dibaca((int)($_SESSION['id_user'] ?? 0));
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($judul) ?> - <?= e($koperasi) ?></title>
    <meta name="copyright" content="© <?= date('Y') ?> <?= e($koperasi) ?>. Hak cipta dilindungi.">
    <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/img/logo-kdp.svg">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body class="app-nasabah">
<header class="n-header">
    <a class="n-brand" href="<?= BASE_URL ?>/nasabah/dashboard.php">
        <img class="n-logo" src="<?= BASE_URL ?>/assets/img/logo-kdp.svg"
             alt="Logo <?= e($koperasi) ?>" width="42" height="42">
        <span>
            <strong><?= e($koperasi) ?></strong>
            <small>Banjar <?= e($banjar) ?></small>
        </span>
    </a>
    <div class="n-header-aksi-grup">
        <a class="n-header-aksi" href="<?= BASE_URL ?>/nasabah/notifikasi.php"
           aria-label="Notifikasi<?= $notifBelum > 0 ? ', ' . $notifBelum . ' belum dibaca' : '' ?>">
            <?= ikon('lonceng', 22) ?>
            <?php if ($notifBelum > 0): ?>
                <b class="n-lencana"><?= $notifBelum > 99 ? '99+' : $notifBelum ?></b>
            <?php endif; ?>
        </a>
        <a class="n-header-aksi" href="<?= BASE_URL ?>/nasabah/profil.php" aria-label="Profil saya">
            <?= ikon('profil', 22) ?>
        </a>
    </div>
</header>

<main class="n-main">
    <h1 class="n-judul"><?= e($judul) ?></h1>
    <?php if ($flash = flash_get()): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
<?php
}

function layout_nasabah_tutup(string $aktif = ''): void
{
    $menu = [
        'beranda'   => ['dashboard.php', 'beranda', 'Beranda'],
        'saldo'     => ['saldo.php', 'saldo', 'Saldo'],
        'transaksi' => ['riwayat.php', 'transaksi', 'Transaksi'],
        'tunggakan' => ['tunggakan.php', 'tunggakan', 'Tunggakan'],
        'menu'      => ['menu.php', 'menu', 'Menu'],
    ];
    ?>
</main>

<nav class="n-nav" aria-label="Menu utama">
    <?php foreach ($menu as $kunci => [$file, $ikonNama, $label]): ?>
        <a href="<?= BASE_URL ?>/nasabah/<?= $file ?>"
           class="<?= $aktif === $kunci ? 'aktif' : '' ?>"
           <?= $aktif === $kunci ? 'aria-current="page"' : '' ?>>
            <?= ikon($ikonNama, 22) ?>
            <span><?= e($label) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
</body>
</html>
<?php
}
