<?php
require_once __DIR__ . '/../config/config.php';

if (is_logged_in()) {
    redirect(current_role() === 'admin' ? '/admin/dashboard.php' : '/nasabah/dashboard.php');
}

$errors = [];
$nilai  = ['nama' => '', 'username' => '', 'nik' => '', 'telepon' => '', 'alamat' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    foreach ($nilai as $k => $_) {
        $nilai[$k] = trim($_POST[$k] ?? '');
    }
    $password = $_POST['password'] ?? '';
    $konfirm  = $_POST['password_confirm'] ?? '';

    if (!nama_valid($nilai['nama'])) {
        $errors['nama'] = 'Nama hanya boleh berisi huruf.';
    }
    if (!preg_match('/^\d{16}$/', $nilai['nik'])) {
        $errors['nik'] = 'NIK harus 16 digit angka.';
    }
    if (!preg_match('/^[A-Za-z0-9_.]{4,50}$/', $nilai['username'])) {
        $errors['username'] = 'Username 4-50 karakter, hanya huruf, angka, titik, dan underscore.';
    }
    if (strlen($password) < 6) {
        $errors['password'] = 'Password minimal 6 karakter.';
    }
    if ($password !== $konfirm) {
        $errors['password_confirm'] = 'Konfirmasi password tidak sama.';
    }
    if ($nilai['telepon'] !== '' && !preg_match('/^08\d{7,12}$/', $nilai['telepon'])) {
        $errors['telepon'] = 'Nomor telepon mulai 08 dan 9-14 digit.';
    }

    if (!$errors) {
        $stmt = db()->prepare('SELECT id_user FROM users WHERE username = ?');
        $stmt->execute([$nilai['username']]);
        if ($stmt->fetch()) {
            $errors['username'] = 'Username sudah dipakai, gunakan yang lain.';
        }

        $stmt = db()->prepare('SELECT id_nasabah FROM nasabah WHERE nik = ?');
        $stmt->execute([$nilai['nik']]);
        if ($stmt->fetch()) {
            $errors['nik'] = 'NIK sudah terdaftar. Gunakan NIK lain atau hubungi admin.';
        }
    }

    if (!$errors) {
        $db = db();
        try {
            $db->beginTransaction();

            $stmt = $db->prepare(
                'INSERT INTO users (username, password_hash, role) VALUES (?, ?, "nasabah")'
            );
            $stmt->execute([$nilai['username'], password_hash($password, PASSWORD_DEFAULT)]);
            $idUser = (int)$db->lastInsertId();

            $kode = kode_nasabah_berikutnya();

            $stmt = $db->prepare(
                'INSERT INTO nasabah (id_user, kode_nasabah, nama_lengkap, nik, alamat, no_telepon)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $idUser, $kode, $nilai['nama'], $nilai['nik'],
                $nilai['alamat'] ?: null, $nilai['telepon'] ?: null,
            ]);
            $idNasabah = (int)$db->lastInsertId();

            $noRek = '890' . str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $stmt  = $db->prepare(
                'INSERT INTO rekening_tabungan (id_nasabah, nomor_rekening) VALUES (?, ?)'
            );
            $stmt->execute([$idNasabah, $noRek]);

            $db->commit();
            flash_set('success', 'Registrasi berhasil. Silakan masuk dengan username Anda.');
            redirect('/auth/login.php');
        } catch (PDOException $ex) {
            $db->rollBack();
            $errors[] = $ex->getCode() === '23000'
                ? 'NIK atau username sudah terdaftar, atau data bentrok. Periksa kembali.'
                : 'Terjadi kesalahan saat menyimpan data. Coba lagi.';
        } catch (Throwable $ex) {
            $db->rollBack();
            $errors[] = 'Terjadi kesalahan saat menyimpan data. Coba lagi.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Anggota - <?= e(pengaturan('nama_koperasi')) ?></title>
    <meta name="copyright" content="© <?= date('Y') ?> <?= e(pengaturan('nama_koperasi')) ?>. Hak cipta dilindungi.">
    <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/img/logo-kdp.svg">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body class="auth-body">
    <main class="auth-card auth-card-wide">
        <header class="auth-brand">
            <div class="auth-logo">
                <img src="<?= BASE_URL ?>/assets/img/logo-kdp.svg"
                     alt="Logo <?= e(pengaturan('nama_koperasi')) ?>" width="64" height="64">
            </div>
            <h1>Formulir Anggota Baru</h1>
            <p><?= e(pengaturan('nama_koperasi')) ?> &middot; Banjar <?= e(istilah('banjar')) ?>.
               Isi data sesuai KTP. Rekening tabungan dibuat otomatis setelah daftar.</p>
        </header>

        <?php $flash = flash_get(); ?>
        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <?php foreach ($errors as $key => $err): ?>
            <?php if (is_int($key)): ?><div class="alert alert-error"><?= e($err) ?></div><?php endif; ?>
        <?php endforeach; ?>

        <form method="post" action="" novalidate>
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

            <div class="form-group">
                <label for="nama">Nama Lengkap</label>
                <input type="text" id="nama" name="nama" value="<?= e($nilai['nama']) ?>" required>
                <?php if (isset($errors['nama'])): ?><p class="field-error"><?= e($errors['nama']) ?></p><?php endif; ?>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" value="<?= e($nilai['username']) ?>" required>
                    <?php if (isset($errors['username'])): ?><p class="field-error"><?= e($errors['username']) ?></p><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="nik">NIK</label>
                    <input type="text" id="nik" name="nik" inputmode="numeric" maxlength="16" value="<?= e($nilai['nik']) ?>" required>
                    <?php if (isset($errors['nik'])): ?><p class="field-error"><?= e($errors['nik']) ?></p><?php endif; ?>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="telepon">No. Telepon (opsional)</label>
                    <input type="text" id="telepon" name="telepon" inputmode="numeric" value="<?= e($nilai['telepon']) ?>">
                    <?php if (isset($errors['telepon'])): ?><p class="field-error"><?= e($errors['telepon']) ?></p><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="alamat">Alamat (opsional)</label>
                    <input type="text" id="alamat" name="alamat" value="<?= e($nilai['alamat']) ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" autocomplete="new-password" required>
                    <?php if (isset($errors['password'])): ?><p class="field-error"><?= e($errors['password']) ?></p><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="password_confirm">Ulangi Password</label>
                    <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required>
                    <?php if (isset($errors['password_confirm'])): ?><p class="field-error"><?= e($errors['password_confirm']) ?></p><?php endif; ?>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Daftar Anggota Baru</button>
        </form>

        <p class="auth-footer">Sudah punya akun? <a href="<?= BASE_URL ?>/auth/login.php">Masuk</a>
            &middot; <a href="<?= BASE_URL ?>/faq.php">Pertanyaan umum</a></p>
    </main>
</body>
</html>
