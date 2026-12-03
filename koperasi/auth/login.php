<?php
require_once __DIR__ . '/../config/config.php';

if (is_logged_in()) {
    redirect(current_role() === 'admin' ? '/admin/dashboard.php' : '/nasabah/dashboard.php');
}

$errors = [];
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $errors[] = 'Username dan password wajib diisi.';
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && $user['status'] === 'aktif' && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['id_user']  = (int)$user['id_user'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role']     = $user['role'];
            redirect($user['role'] === 'admin' ? '/admin/dashboard.php' : '/nasabah/dashboard.php');
        }
        $errors[] = 'Username atau password salah, login gagal.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - <?= e(pengaturan('nama_koperasi')) ?></title>
    <meta name="copyright" content="© <?= date('Y') ?> <?= e(pengaturan('nama_koperasi')) ?>. Hak cipta dilindungi.">
    <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/img/logo-kdp.svg">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body class="auth-body">
    <main class="auth-card">
        <header class="auth-brand">
            <div class="auth-logo">
                <img src="<?= BASE_URL ?>/assets/img/logo-kdp.svg"
                     alt="Logo <?= e(pengaturan('nama_koperasi')) ?>" width="64" height="64">
            </div>
            <h1>Selamat Datang</h1>
            <p><?= e(pengaturan('nama_koperasi')) ?> &middot; <?= e(istilah('banjar')) ?></p>
            <p>Masuk untuk melihat tabungan, kredit, dan tunggakan Anda.</p>
        </header>

        <?php $flash = flash_get(); ?>
        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <?php foreach ($errors as $err): ?>
            <div class="alert alert-error"><?= e($err) ?></div>
        <?php endforeach; ?>

        <form method="post" action="" novalidate>
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" value="<?= e($username) ?>"
                       autocomplete="username" required>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password"
                       autocomplete="current-password" required>
            </div>

            <div class="auth-links">
                <a href="<?= BASE_URL ?>/auth/lupa-password.php">Lupa password?</a>
                <a href="<?= BASE_URL ?>/faq.php">Pertanyaan umum</a>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Masuk</button>
        </form>

        <p class="auth-footer">Belum jadi anggota? <a href="<?= BASE_URL ?>/auth/register.php">Daftar anggota baru</a></p>
    </main>
</body>
</html>
