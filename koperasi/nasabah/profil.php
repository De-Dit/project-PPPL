<?php
/**
 * Profil: data diri nasabah (hanya baca, pembaruan oleh admin)
 * dan ganti kata sandi sendiri.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$idUser     = (int)$_SESSION['id_user'];
$idNasabah  = (int)db()->query(
    'SELECT id_nasabah FROM nasabah WHERE id_user = ' . $idUser
)->fetchColumn();

$stmt = db()->prepare('SELECT * FROM nasabah WHERE id_nasabah = ?');
$stmt->execute([$idNasabah]);
$nasabah = $stmt->fetch();

$rekening = db()->prepare('SELECT nomor_rekening FROM rekening_tabungan WHERE id_nasabah = ?');
$rekening->execute([$idNasabah]);
$rekening = $rekening->fetch();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $lama  = $_POST['password_lama'] ?? '';
    $baru  = $_POST['password_baru'] ?? '';
    $ulang = $_POST['password_confirm'] ?? '';

    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id_user = ?');
    $stmt->execute([$idUser]);
    $hash = (string)$stmt->fetchColumn();

    if (!password_verify($lama, $hash)) {
        $errors[] = 'Password lama tidak cocok.';
    }
    if (strlen($baru) < 6) {
        $errors[] = 'Password baru minimal 6 karakter.';
    }
    if ($baru !== $ulang) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }

    if (!$errors) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id_user = ?')
            ->execute([password_hash($baru, PASSWORD_DEFAULT), $idUser]);
        flash_set('success', 'Kata sandi berhasil diganti.');
        redirect('/nasabah/profil.php');
    }
}

layout_nasabah_buka('Profil Saya', '');
?>

<div class="kartu">
    <h2>Data Diri</h2>
    <div class="daftar">
        <div class="baris-item">
            <span class="baris-isi"><small>Kode <?= e(istilah('nasabah')) ?></small>
                <strong><?= e($nasabah['kode_nasabah'] ?? '-') ?></strong></span>
        </div>
        <div class="baris-item">
            <span class="baris-isi"><small>Nama Lengkap</small>
                <strong><?= e($nasabah['nama_lengkap'] ?? '-') ?></strong></span>
        </div>
        <div class="baris-item">
            <span class="baris-isi"><small>NIK</small>
                <strong><?= e($nasabah['nik'] ?? '-') ?></strong></span>
        </div>
        <div class="baris-item">
            <span class="baris-isi"><small>No. Telepon</small>
                <strong><?= e($nasabah['no_telepon'] ?: 'Belum diisi') ?></strong></span>
        </div>
        <div class="baris-item">
            <span class="baris-isi"><small>Alamat</small>
                <strong><?= e($nasabah['alamat'] ?: 'Belum diisi') ?></strong></span>
        </div>
        <div class="baris-item">
            <span class="baris-isi"><small>Nomor Rekening</small>
                <strong><?= e($rekening['nomor_rekening'] ?? '-') ?></strong></span>
        </div>
    </div>
    <p class="kartu-sub" style="margin-bottom:0">
        Data diri dijaga keakuratannya oleh admin koperasi. Ada perubahan data?
        Sampaikan lewat <a href="<?= BASE_URL ?>/nasabah/pengajuan.php?jenis=kendala">lapor kendala</a>.
    </p>
</div>

<div class="kartu">
    <h2>Ganti Kata Sandi</h2>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" action="" novalidate>
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

        <div class="form-group">
            <label for="password_lama">Kata Sandi Lama</label>
            <input type="password" id="password_lama" name="password_lama"
                   autocomplete="current-password" required>
        </div>
        <div class="form-group">
            <label for="password_baru">Kata Sandi Baru</label>
            <input type="password" id="password_baru" name="password_baru"
                   autocomplete="new-password" required>
        </div>
        <div class="form-group">
            <label for="password_confirm">Ulangi Kata Sandi Baru</label>
            <input type="password" id="password_confirm" name="password_confirm"
                   autocomplete="new-password" required>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Simpan Kata Sandi Baru</button>
    </form>
</div>

<?php layout_nasabah_tutup(''); ?>
