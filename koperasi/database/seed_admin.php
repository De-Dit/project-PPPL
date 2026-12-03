<?php
/**
 * Menambahkan akun admin pertama.
 * Jalankan sekali dari browser:  http://localhost/koperasi/database/seed_admin.php
 * Password default: admin123 (GANTI setelah login pertama).
 */

require_once __DIR__ . '/../config/config.php';

$stmt = db()->prepare('SELECT id_user FROM users WHERE username = ?');
$stmt->execute(['admin']);

if ($stmt->fetch()) {
    exit('Akun admin sudah ada. Hapus atau batasi file ini setelah setup.');
}

$stmt = db()->prepare('INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)');
$stmt->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT), 'admin']);

exit('Admin berhasil dibuat. Username: admin / Password: admin123. Hapus file ini setelah setup!');
