<?php
/**
 * Konfigurasi & fungsi bantu global.
 * Satu file ini di-require oleh semua halaman.
 */

declare(strict_types=1);

// Kredensial database (default XAMPP)
// KOPERASI_DB bisa diisi untuk mengarahkan aplikasi ke database uji,
// misalnya: set KOPERASI_DB=koperasi_dev sebelum menjalankan server.
define('DB_HOST', 'localhost');
define('DB_NAME', getenv('KOPERASI_DB') ?: 'koperasi');
define('DB_USER', 'root');
define('DB_PASS', '');

// Jalankan dengan:  php -S localhost:8000 -t <folder-proyek>  ->  biarkan ''
// Bila memakai Apache/XAMPP di htdocs/koperasi -> isi '/koperasi'
define('BASE_URL', '');

define('UPLOAD_DIR', __DIR__ . '/../uploads');
define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024); // 2 MB
define('MAX_DOKUMEN_BYTES', 5 * 1024 * 1024); // 5 MB untuk foto KTP/KK/jaminan

// Gateway WhatsApp untuk kirim OTP (mis. Fonnte / Wablas).
// Kosong = mode demo: OTP ditampilkan di layar saat lupa password.
// Isi URL + token untuk mengaktifkan pengiriman beneran nanti.
define('WA_GATEWAY_URL',   '');
define('WA_GATEWAY_TOKEN', '');

define('OTP_BERLAKU_MENIT', 5);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // Samakan collation literal dengan tabel/view (utf8mb4_unicode_ci).
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
    }
    return $pdo;
}

/* ---------- Session & akses ---------- */

function is_logged_in(): bool
{
    return isset($_SESSION['id_user']);
}

function current_role(): ?string
{
    return $_SESSION['role'] ?? null;
}

function require_login(string $role): void
{
    if (!is_logged_in() || current_role() !== $role) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }
}

function redirect(string $path): never
{
    header('Location: ' . BASE_URL . $path);
    exit;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_check(): void
{
    $posted = $_POST['csrf_token'] ?? '';
    if (!is_string($posted) || !hash_equals($_SESSION['csrf_token'] ?? '', $posted)) {
        http_response_code(403);
        exit('Sesi tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

/* ---------- Pesan flash (muncul sekali di halaman berikutnya) ---------- */

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/* ---------- Format ---------- */

function rupiah(float|int|string $angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function e(?string $teks): string
{
    return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}

/* ---------- Validasi ---------- */

function nama_valid(string $nama): bool
{
    // Nama hanya huruf, spasi, titik, dan tanda petik (mencegah "nama berisi nomor")
    return (bool)preg_match('/^[A-Za-z\.\' ]+$/', $nama);
}

function upload_bukti_transfer(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [false, 'Bukti transfer belum dipilih.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [false, 'Gagal membaca file, coba lagi.'];
    }
    if ($file['size'] > MAX_UPLOAD_BYTES) {
        return [false, 'Ukuran file maksimal 2 MB.'];
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
    $mime    = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        return [false, 'Format harus JPG, PNG, atau PDF.'];
    }

    if (!is_dir(UPLOAD_DIR . '/bukti_transfer')) {
        mkdir(UPLOAD_DIR . '/bukti_transfer', 0775, true);
    }
    $nama = 'bukti-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/bukti_transfer/' . $nama)) {
        return [false, 'Gagal menyimpan file, coba lagi.'];
    }
    return [true, $nama];
}

/* ---------- Pengaturan koperasi ---------- */

function pengaturan(string $kunci): string
{
    $stmt = db()->prepare('SELECT nilai FROM pengaturan WHERE kunci = ?');
    $stmt->execute([$kunci]);
    return (string)($stmt->fetchColumn() ?: '');
}

require_once __DIR__ . '/../includes/helpers.php';

/* ---------- Istilah (label yang bisa diubah dari Pengaturan) ---------- */

function istilah(string $kunci): string
{
    $default = [
        'nasabah' => 'Nasabah',
        'admin'   => 'Admin',
        'banjar'  => 'Banjar',
    ];
    return pengaturan('istilah_' . $kunci) ?: $default[$kunci];
}

/* ---------- OTP lupa password ---------- */

function otp_buat(int $id_user): string
{
    $kode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    // OTP lama yang belum dipakai dianggap batal.
    db()->prepare('DELETE FROM otp_reset WHERE id_user = ? AND dipakai = 0')
        ->execute([$id_user]);

    db()->prepare(
        'INSERT INTO otp_reset (id_user, kode_hash, kadaluarsa)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))'
    )->execute([$id_user, password_hash($kode, PASSWORD_DEFAULT), OTP_BERLAKU_MENIT]);

    return $kode;
}

function otp_periksa(int $id_user, string $kode): bool
{
    $stmt = db()->prepare(
        'SELECT id_otp, kode_hash FROM otp_reset
         WHERE id_user = ? AND dipakai = 0 AND kadaluarsa > NOW()
         ORDER BY id_otp DESC LIMIT 1'
    );
    $stmt->execute([$id_user]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($kode, $row['kode_hash'])) {
        return false;
    }
    db()->prepare('UPDATE otp_reset SET dipakai = 1 WHERE id_otp = ?')
        ->execute([(int)$row['id_otp']]);
    return true;
}

function wa_kirim(string $tujuan, string $pesan): bool
{
    // Tanpa gateway terpasang, kirim dianggap tidak tersedia
    // dan pemanggil beralih ke mode demo.
    if (WA_GATEWAY_URL === '' || WA_GATEWAY_TOKEN === '') {
        return false;
    }
    $ch = curl_init(WA_GATEWAY_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'target'  => $tujuan,
            'message' => $pesan,
            'token'   => WA_GATEWAY_TOKEN,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    curl_exec($ch);
    $ok = curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200;
    curl_close($ch);
    return $ok;
}
