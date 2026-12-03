<?php
/**
 * Lupa password via OTP WhatsApp.
 * Tahap 1: verifikasi NIK + nomor telepon -> OTP 6 dibuat.
 * Tahap 2: masukkan OTP + password baru.
 *
 * Tanpa gateway WhatsApp (WA_GATEWAY_URL kosong), sistem berjalan
 * mode demo: kode OTP ditampilkan di layar agar bisa diuji lokal.
 */

require_once __DIR__ . '/../config/config.php';

if (is_logged_in()) {
    redirect(current_role() === 'admin' ? '/admin/dashboard.php' : '/nasabah/dashboard.php');
}

$errors  = [];
$tahap   = isset($_SESSION['lupa_id_user']) ? 2 : 1;
$nik     = '';
$telepon = '';
$otpDemo = '';
$koperasiNamaAnda = pengaturan('nama_koperasi');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (isset($_POST['batal'])) {
        unset($_SESSION['lupa_id_user']);
        redirect('/auth/lupa-password.php');
    }

    if ($tahap === 1) {
        $nik     = trim($_POST['nik'] ?? '');
        $telepon = trim($_POST['telepon'] ?? '');

        if (!preg_match('/^\d{16}$/', $nik)) {
            $errors[] = 'NIK harus 16 digit angka.';
        }
        if (!preg_match('/^08\d{7,12}$/', $telepon)) {
            $errors[] = 'Nomor telepon harus diawali 08 (9 sampai 14 digit).';
        }

        if (!$errors) {
            $stmt = db()->prepare(
                'SELECT n.id_nasabah, n.id_user
                 FROM nasabah n
                 JOIN users u ON u.id_user = n.id_user
                 WHERE n.nik = ? AND n.no_telepon = ? AND u.role = "nasabah" AND u.status = "aktif"
                 LIMIT 1'
            );
            $stmt->execute([$nik, $telepon]);
            $nasabah = $stmt->fetch();

            if (!$nasabah) {
                $errors[] = 'NIK dan nomor telepon tidak cocok dengan data yang terdaftar.';
            } else {
                $kode = otp_buat((int)$nasabah['id_user']);
                $_SESSION['lupa_id_user'] = (int)$nasabah['id_user'];
                $tahap = 2;

                $terkirim = wa_kirim(
                    $telepon,
                    "Kode OTP reset password {$koperasiNamaAnda} Anda: $kode. "
                    . "Berlaku " . OTP_BERLAKU_MENIT . " menit. Jangan bagikan ke siapa pun."
                );

                // Mode demo: gateway belum terpasang, tampilkan kode agar bisa diuji.
                if (!$terkirim) {
                    $otpDemo = $kode;
                }
            }
        }
    } else {
        $idUser   = (int)$_SESSION['lupa_id_user'];
        $otp      = trim($_POST['otp'] ?? '');
        $password = $_POST['password'] ?? '';
        $konfirm  = $_POST['password_confirm'] ?? '';

        if (!preg_match('/^\d{6}$/', $otp)) {
            $errors[] = 'OTP harus 6 digit angka.';
        }
        if (strlen($password) < 6) {
            $errors[] = 'Password baru minimal 6 karakter.';
        }
        if ($password !== $konfirm) {
            $errors[] = 'Konfirmasi password tidak sama.';
        }

        if (!$errors && otp_periksa($idUser, $otp)) {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id_user = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $idUser]);
            unset($_SESSION['lupa_id_user']);
            flash_set('success', 'Password berhasil diganti. Silakan masuk dengan password baru.');
            redirect('/auth/login.php');
        }
        if (!$errors) {
            $errors[] = 'OTP salah atau sudah kedaluwarsa. Minta kode baru.';
        }
    }
}

// Nama koperasi untuk pesan OTP sudah diambil di bagian atas.

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password - <?= e(pengaturan('nama_koperasi')) ?></title>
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
            <h1><?= $tahap === 1 ? 'Lupa Password' : 'Masukkan OTP' ?></h1>
            <p>
                <?= $tahap === 1
                    ? 'Verifikasi identitas dengan NIK dan nomor telepon terdaftar.'
                    : 'Kode 6 digit sudah dibuat. Berlaku ' . OTP_BERLAKU_MENIT . ' menit.' ?>
            </p>
        </header>

        <?php if ($otpDemo !== ''): ?>
            <div class="alert alert-info">
                <strong>Mode demo:</strong> gateway WhatsApp belum terpasang, jadi kode
                OTP ditampilkan di layar. Kode Anda: <strong><?= e($otpDemo) ?></strong>
            </div>
        <?php endif; ?>
        <?php foreach ($errors as $err): ?>
            <div class="alert alert-error"><?= e($err) ?></div>
        <?php endforeach; ?>

        <?php if ($tahap === 1): ?>
            <form method="post" action="" novalidate>
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

                <div class="form-group">
                    <label for="nik">NIK (16 digit)</label>
                    <input type="text" id="nik" name="nik" inputmode="numeric" maxlength="16"
                           value="<?= e($nik) ?>" required>
                </div>
                <div class="form-group">
                    <label for="telepon">Nomor Telepon Terdaftar</label>
                    <input type="text" id="telepon" name="telepon" inputmode="numeric"
                           placeholder="08xxxxxxxxxx" value="<?= e($telepon) ?>" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Kirim Kode OTP</button>
                <p class="auth-footer">Tidak punya akses ke nomor telepon?
                    <a href="<?= BASE_URL ?>/auth/login.php">Hubungi admin koperasi</a></p>
            </form>
        <?php else: ?>
            <form method="post" action="" novalidate>
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

                <div class="form-group">
                    <label for="otp">Kode OTP</label>
                    <input type="text" id="otp" name="otp" inputmode="numeric"
                           maxlength="6" autocomplete="one-time-code" required>
                </div>
                <div class="form-group">
                    <label for="password">Password Baru</label>
                    <input type="password" id="password" name="password"
                           autocomplete="new-password" required>
                </div>
                <div class="form-group">
                    <label for="password_confirm">Ulangi Password Baru</label>
                    <input type="password" id="password_confirm" name="password_confirm"
                           autocomplete="new-password" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Ganti Password</button>
                <button type="submit" name="batal" value="1" class="btn btn-outline btn-block">
                    Batalkan, kirim ulang OTP
                </button>
            </form>
        <?php endif; ?>

        <p class="auth-footer"><a href="<?= BASE_URL ?>/auth/login.php">Kembali ke halaman masuk</a>
            &middot; <a href="<?= BASE_URL ?>/faq.php">Pertanyaan umum</a></p>
    </main>
</body>
</html>
