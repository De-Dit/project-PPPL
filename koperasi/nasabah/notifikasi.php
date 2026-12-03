<?php
/**
 * Notifikasi in-app nasabah. Membuka notifikasi akan menandainya
 * sudah dibaca lalu mengarahkan ke halaman terkait.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$idUser = (int)$_SESSION['id_user'];
$idNasabah = (int)db()->query(
    'SELECT id_nasabah FROM nasabah WHERE id_user = ' . $idUser
)->fetchColumn();

notifikasi_jatuh_tempo($idUser, $idNasabah);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['aksi'] ?? '') === 'tandai_semua') {
        db()->prepare(
            'UPDATE notifikasi SET dibaca_pada = NOW()
             WHERE id_user = ? AND dibaca_pada IS NULL'
        )->execute([$idUser]);
        flash_set('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
    redirect('/nasabah/notifikasi.php');
}

if (isset($_GET['buka'])) {
    $token = $_GET['token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        flash_set('error', 'Tautan notifikasi tidak valid. Buka ulang dari daftar.');
        redirect('/nasabah/notifikasi.php');
    }

    $stmt = db()->prepare(
        'SELECT * FROM notifikasi WHERE id_notifikasi = ? AND id_user = ? LIMIT 1'
    );
    $stmt->execute([(int)$_GET['buka'], $idUser]);
    $notif = $stmt->fetch();

    if (!$notif) {
        flash_set('error', 'Notifikasi tidak ditemukan.');
        redirect('/nasabah/notifikasi.php');
    }

    db()->prepare('UPDATE notifikasi SET dibaca_pada = NOW()
                   WHERE id_notifikasi = ? AND dibaca_pada IS NULL')
        ->execute([(int)$notif['id_notifikasi']]);

    redirect($notif['tautan'] ?: '/nasabah/notifikasi.php');
}

$daftar = db()->prepare(
    'SELECT * FROM notifikasi WHERE id_user = ?
     ORDER BY dibaca_pada IS NULL DESC, dibuat_pada DESC
     LIMIT 60'
);
$daftar->execute([$idUser]);
$daftar = $daftar->fetchAll();

$belumDibaca = notifikasi_belum_dibaca($idUser);

layout_nasabah_buka('Notifikasi', '');
?>

<div class="notif-tandai">
    <p class="kartu-sub" style="margin:0">
        <?= $belumDibaca > 0
            ? $belumDibaca . ' notifikasi belum dibaca.'
            : 'Semua notifikasi sudah dibaca.' ?>
    </p>
    <?php if ($belumDibaca > 0): ?>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="aksi" value="tandai_semua">
            <button type="submit" class="tombol-kecil">Tandai semua dibaca</button>
        </form>
    <?php endif; ?>
</div>

<?php if (!$daftar): ?>
    <div class="kosong">
        <strong>Belum ada notifikasi</strong>
        Kabar pembayaran, pinjaman, dan laporan Anda akan tampil di sini.
    </div>
<?php else: ?>
    <?php
    $petaIkonNotif = [
        'jatuh_tempo' => 'tunggakan',
        'pembayaran'  => 'kirim',
        'kredit'      => 'kredit',
        'pengaduan'   => 'pengaduan',
        'dokumen'     => 'dokumen',
        'akun'        => 'profil',
        'tabungan'    => 'saldo',
    ];
    ?>
    <?php foreach ($daftar as $n): ?>
        <a class="notif-item <?= $n['dibaca_pada'] === null ? 'baru' : '' ?>"
           href="<?= BASE_URL ?>/nasabah/notifikasi.php?buka=<?= (int)$n['id_notifikasi'] ?>&amp;token=<?= e(csrf_token()) ?>">
            <span class="baris-ikon <?= $n['dibaca_pada'] === null ? 'masuk' : '' ?>">
                <?= ikon($petaIkonNotif[$n['jenis']] ?? 'lonceng', 18) ?>
            </span>
            <span class="notif-isi">
                <strong><?= e($n['judul']) ?></strong>
                <p><?= e($n['pesan']) ?></p>
            </span>
            <span class="notif-waktu"><?= tanggal_waktu_id($n['dibuat_pada']) ?></span>
        </a>
    <?php endforeach; ?>
<?php endif; ?>

<?php layout_nasabah_tutup(''); ?>
