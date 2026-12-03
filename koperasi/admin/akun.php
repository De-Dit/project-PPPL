<?php
/**
 * Akun Prajuru: ganti nama akun dan kata sandi admin
 * yang sedang login.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$idUser = (int)$_SESSION['id_user'];
$errors = [];

$stmt = db()->prepare('SELECT username, role FROM users WHERE id_user = ?');
$stmt->execute([$idUser]);
$akun = $stmt->fetch();

if (!$akun) {
    redirect('/auth/logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'username') {
        $usernameBaru = trim($_POST['username'] ?? '');
        $sandi        = $_POST['password'] ?? '';

        if (!preg_match('/^[A-Za-z0-9_.]{4,50}$/', $usernameBaru)) {
            $errors[] = 'Nama akun 4-50 karakter: huruf, angka, titik, dan underscore.';
        }

        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id_user = ?');
        $stmt->execute([$idUser]);
        $hash = (string)$stmt->fetchColumn();

        if (!password_verify($sandi, $hash)) {
            $errors[] = 'Kata sandi saat ini tidak cocok.';
        }

        if (!$errors && $usernameBaru !== $akun['username']) {
            $stmt = db()->prepare('SELECT id_user FROM users WHERE username = ? AND id_user <> ?');
            $stmt->execute([$usernameBaru, $idUser]);
            if ($stmt->fetch()) {
                $errors[] = 'Nama akun sudah dipakai akun lain.';
            }
        }

        if (!$errors) {
            db()->prepare('UPDATE users SET username = ? WHERE id_user = ?')
                ->execute([$usernameBaru, $idUser]);
            $_SESSION['username'] = $usernameBaru;
            flash_set('success', 'Nama akun berhasil diganti.');
            redirect('/admin/akun.php');
        }
    }

    if ($aksi === 'password') {
        $lama  = $_POST['password_lama'] ?? '';
        $baru  = $_POST['password_baru'] ?? '';
        $ulang = $_POST['password_confirm'] ?? '';

        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id_user = ?');
        $stmt->execute([$idUser]);
        $hash = (string)$stmt->fetchColumn();

        if (!password_verify($lama, $hash)) {
            $errors[] = 'Kata sandi lama tidak cocok.';
        }
        if (strlen($baru) < 6) {
            $errors[] = 'Kata sandi baru minimal 6 karakter.';
        }
        if ($baru !== $ulang) {
            $errors[] = 'Konfirmasi kata sandi tidak sama.';
        }

        if (!$errors) {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id_user = ?')
                ->execute([password_hash($baru, PASSWORD_DEFAULT), $idUser]);
            session_regenerate_id(true);
            flash_set('success', 'Kata sandi berhasil diganti.');
            redirect('/admin/akun.php');
        }
    }
}

layout_admin_buka('Akun ' . istilah('admin'), 'akun');
?>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="kartu">
    <h2>Identitas Akun</h2>
    <div class="daftar">
        <div class="baris-item">
            <span class="baris-isi"><small>Nama Akun</small>
                <strong><?= e($akun['username']) ?></strong></span>
        </div>
        <div class="baris-item">
            <span class="baris-isi"><small>Peran</small>
                <strong><?= e(istilah('admin')) ?></strong></span>
        </div>
    </div>
</div>

<div class="kartu">
    <h2>Ganti Nama Akun</h2>
    <p class="kartu-sub">Nama ini dipakai untuk masuk ke halaman admin.</p>
    <form method="post" action="" novalidate>
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="aksi" value="username">

        <div class="form-group">
            <label for="username">Nama Akun Baru</label>
            <input type="text" id="username" name="username"
                   value="<?= e($akun['username']) ?>"
                   autocomplete="username" required>
        </div>
        <div class="form-group">
            <label for="password_username">Kata Sandi Saat Ini</label>
            <input type="password" id="password_username" name="password"
                   autocomplete="current-password" required>
        </div>

        <button type="submit" class="btn btn-primary">Simpan Nama Akun</button>
    </form>
</div>

<div class="kartu">
    <h2>Ganti Kata Sandi</h2>
    <form method="post" action="" novalidate>
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="aksi" value="password">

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

        <button type="submit" class="btn btn-primary">Simpan Kata Sandi Baru</button>
    </form>
</div>

<?php layout_admin_tutup(); ?>
