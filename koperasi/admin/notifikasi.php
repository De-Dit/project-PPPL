<?php
/**
 * Notifikasi in-app admin: antrean bukti, pengajuan, dan
 * tindakan anggota. Membuka notifikasi menandainya dibaca.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$idUser = (int)$_SESSION['id_user'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['aksi'] ?? '') === 'tandai_semua') {
        db()->prepare(
            'UPDATE notifikasi SET dibaca_pada = NOW()
             WHERE id_user = ? AND dibaca_pada IS NULL'
        )->execute([$idUser]);
        flash_set('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
    redirect('/admin/notifikasi.php');
}

if (isset($_GET['buka'])) {
    $token = $_GET['token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        flash_set('error', 'Tautan notifikasi tidak valid. Buka ulang dari daftar.');
        redirect('/admin/notifikasi.php');
    }

    $stmt = db()->prepare(
        'SELECT * FROM notifikasi WHERE id_notifikasi = ? AND id_user = ? LIMIT 1'
    );
    $stmt->execute([(int)$_GET['buka'], $idUser]);
    $notif = $stmt->fetch();

    if (!$notif) {
        flash_set('error', 'Notifikasi tidak ditemukan.');
        redirect('/admin/notifikasi.php');
    }

    db()->prepare('UPDATE notifikasi SET dibaca_pada = NOW()
                   WHERE id_notifikasi = ? AND dibaca_pada IS NULL')
        ->execute([(int)$notif['id_notifikasi']]);

    redirect($notif['tautan'] ?: '/admin/notifikasi.php');
}

$daftar = db()->prepare(
    'SELECT * FROM notifikasi WHERE id_user = ?
     ORDER BY dibaca_pada IS NULL DESC, dibuat_pada DESC
     LIMIT 100'
);
$daftar->execute([$idUser]);
$daftar = $daftar->fetchAll();

$belumDibaca = notifikasi_belum_dibaca($idUser);

layout_admin_buka('Notifikasi', 'notifikasi');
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
            <button type="submit" class="btn btn-outline">Tandai semua dibaca</button>
        </form>
    <?php endif; ?>
</div>

<?php if (!$daftar): ?>
    <div class="kosong">
        <strong>Belum ada notifikasi</strong>
        Bukti pembayaran, pengajuan pinjaman, dan laporan kendala baru akan
        muncul di sini.
    </div>
<?php else: ?>
    <?php foreach ($daftar as $n): ?>
        <a class="notif-item <?= $n['dibaca_pada'] === null ? 'baru' : '' ?>"
           href="<?= BASE_URL ?>/admin/notifikasi.php?buka=<?= (int)$n['id_notifikasi'] ?>&amp;token=<?= e(csrf_token()) ?>">
            <span class="baris-ikon <?= $n['dibaca_pada'] === null ? 'masuk' : '' ?>">
                <?= ikon($n['jenis'] === 'pembayaran' ? 'kirim'
                        : ($n['jenis'] === 'kredit' ? 'kredit'
                        : ($n['jenis'] === 'pengaduan' ? 'pengaduan'
                        : ($n['jenis'] === 'dokumen' ? 'dokumen' : 'lonceng'))), 18) ?>
            </span>
            <span class="notif-isi">
                <strong><?= e($n['judul']) ?></strong>
                <p><?= e($n['pesan']) ?></p>
            </span>
            <span class="notif-waktu"><?= tanggal_waktu_id($n['dibuat_pada']) ?></span>
        </a>
    <?php endforeach; ?>
<?php endif; ?>

<?php layout_admin_tutup(); ?>
