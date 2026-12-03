<?php
/**
 * Data Nasabah: daftar + pencarian, tambah, edit,
 * aktif/nonaktif akun, dan reset password.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db      = db();
$idN     = istilah('nasabah');
$errors  = [];
$edit    = null;
$nilai   = ['nama' => '', 'nik' => '', 'telepon' => '', 'alamat' => '',
            'username' => '', 'status' => 'aktif', 'password' => '', 'pesan' => ''];

/* ---------- Aksi POST ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah' || $aksi === 'edit') {
        foreach ($nilai as $k => $_) {
            $nilai[$k] = trim($_POST[$k] ?? '');
        }
        $idEdit = (int)($_POST['id'] ?? 0);

        $errPesan = validasi_pesan_admin($nilai['pesan']);
        if ($errPesan !== null) {
            $errors['pesan'] = $errPesan;
        }

        if (!nama_valid($nilai['nama'])) {
            $errors['nama'] = 'Nama hanya boleh berisi huruf, titik, dan tanda petik.';
        }
        if (!preg_match('/^\d{16}$/', $nilai['nik'])) {
            $errors['nik'] = 'NIK harus 16 digit angka.';
        }
        if ($nilai['telepon'] !== '' && !preg_match('/^08\d{7,12}$/', $nilai['telepon'])) {
            $errors['telepon'] = 'Nomor telepon mulai 08 dan 9-14 digit.';
        }

        if ($aksi === 'tambah') {
            if (!preg_match('/^[A-Za-z0-9_.]{4,50}$/', $nilai['username'])) {
                $errors['username'] = 'Username 4-50 karakter: huruf, angka, titik, underscore.';
            }
            if (strlen($_POST['password'] ?? '') < 6) {
                $errors['password'] = 'Password awal minimal 6 karakter.';
            }
        }

        // NIK tidak boleh dipakai nasabah lain.
        if (!$errors) {
            $stmt = $db->prepare('SELECT id_nasabah FROM nasabah
                 WHERE nik = ? AND id_nasabah <> ?');
            $stmt->execute([$nilai['nik'], $aksi === 'edit' ? $idEdit : 0]);
            if ($stmt->fetch()) {
                $errors['nik'] = 'NIK sudah terdaftar untuk anggota lain.';
            }
        }

        // Username unik.
        if ($aksi === 'tambah' && !$errors) {
            $stmt = $db->prepare('SELECT id_user FROM users WHERE username = ?');
            $stmt->execute([$nilai['username']]);
            if ($stmt->fetch()) {
                $errors['username'] = 'Username sudah dipakai, gunakan yang lain.';
            }
        }

        if (!$errors && $aksi === 'tambah') {
            $db->beginTransaction();
            try {
                $db->prepare('INSERT INTO users (username, password_hash, role)
                              VALUES (?, ?, "nasabah")')
                    ->execute([$nilai['username'], password_hash($_POST['password'], PASSWORD_DEFAULT)]);
                $idUser = (int)$db->lastInsertId();

                $kode = kode_nasabah_berikutnya();

                $db->prepare('INSERT INTO nasabah
                              (id_user, kode_nasabah, nama_lengkap, nik, alamat, no_telepon)
                              VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$idUser, $kode, $nilai['nama'], $nilai['nik'],
                               $nilai['alamat'] ?: null, $nilai['telepon'] ?: null]);
                $idNasabahBaru = (int)$db->lastInsertId();

                $noRek = '890' . str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $db->prepare('INSERT INTO rekening_tabungan (id_nasabah, nomor_rekening)
                              VALUES (?, ?)')
                    ->execute([$idNasabahBaru, $noRek]);

                notifikasi_kirim_wajib(
                    $idUser,
                    'akun',
                    'Akun anggota dibuat',
                    'Akun Anda telah dibuat oleh admin dengan kode anggota ' . $kode
                        . '. Catatan admin: ' . $nilai['pesan'],
                    '/nasabah/profil.php',
                    'nasabah',
                    $idNasabahBaru
                );

                $db->commit();
                flash_set('success', "$idN baru ditambahkan ($kode) dan notifikasi terkirim.");
                redirect('/admin/nasabah.php');
            } catch (Throwable $ex) {
                $db->rollBack();
                $errors[] = 'Gagal menyimpan data. NIK atau username mungkin duplikat, coba lagi.';
            }
        }

        if (!$errors && $aksi === 'edit') {
            $stmt = $db->prepare(
                'SELECT n.*, u.id_user, u.status AS status_user
                 FROM nasabah n JOIN users u ON u.id_user = n.id_user
                 WHERE n.id_nasabah = ?'
            );
            $stmt->execute([$idEdit]);
            $lama = $stmt->fetch();

            if (!$lama) {
                $errors[] = 'Data anggota yang akan diubah tidak ditemukan.';
            } else {
                $statusBaru = $nilai['status'] === 'nonaktif' ? 'nonaktif' : 'aktif';
                $perubahan  = [];
                if ($lama['nama_lengkap'] !== $nilai['nama']) {
                    $perubahan[] = 'nama';
                }
                if ($lama['nik'] !== $nilai['nik']) {
                    $perubahan[] = 'NIK';
                }
                if ((string)($lama['alamat'] ?? '') !== (string)$nilai['alamat']) {
                    $perubahan[] = 'alamat';
                }
                if ((string)($lama['no_telepon'] ?? '') !== (string)$nilai['telepon']) {
                    $perubahan[] = 'nomor telepon';
                }
                if ($lama['status_user'] !== $statusBaru) {
                    $perubahan[] = 'status akun menjadi ' . $statusBaru;
                }

                $db->beginTransaction();
                try {
                    $db->prepare('UPDATE nasabah SET nama_lengkap = ?, nik = ?, alamat = ?, no_telepon = ?
                                  WHERE id_nasabah = ?')
                        ->execute([$nilai['nama'], $nilai['nik'], $nilai['alamat'] ?: null,
                                   $nilai['telepon'] ?: null, $idEdit]);
                    $db->prepare('UPDATE users SET status = ? WHERE id_user = ?')
                        ->execute([$statusBaru, (int)$lama['id_user']]);

                    $ringkasan = $perubahan
                        ? 'Data yang diubah: ' . implode(', ', $perubahan) . '.'
                        : 'Data anggota diperbarui tanpa perubahan field utama.';
                    notifikasi_kirim_wajib(
                        (int)$lama['id_user'],
                        'akun',
                        'Data anggota diperbarui',
                        $ringkasan . ' Catatan admin: ' . $nilai['pesan'],
                        '/nasabah/profil.php',
                        'nasabah',
                        $idEdit
                    );

                    $db->commit();
                    flash_set('success', 'Data berhasil diperbarui dan notifikasi terkirim.');
                    redirect('/admin/nasabah.php');
                } catch (Throwable $ex) {
                    $db->rollBack();
                    $errors[] = 'Gagal memperbarui data atau mengirim notifikasi. Perubahan dibatalkan.';
                }
            }
        }
    }

    // Setelah validasi gagal, tampilkan lagi form tambah/edit.
    if ($errors && in_array($aksi, ['tambah', 'edit'], true)) {
        $edit        = $aksi;
        $idEditAktif = (int)($_POST['id'] ?? 0);
    }

    if ($aksi === 'status' && !$errors) {
        $idEdit  = (int)($_POST['id'] ?? 0);
        $status  = ($_POST['status'] ?? '') === 'nonaktif' ? 'nonaktif' : 'aktif';
        $pesan   = trim($_POST['pesan'] ?? '');

        $errPesan = validasi_pesan_admin($pesan);
        if ($errPesan !== null) {
            flash_set('error', $errPesan);
            redirect('/admin/nasabah.php');
        }

        $stmt = $db->prepare(
            'SELECT n.nama_lengkap, u.id_user FROM nasabah n
             JOIN users u ON u.id_user = n.id_user WHERE n.id_nasabah = ?'
        );
        $stmt->execute([$idEdit]);
        $anggota = $stmt->fetch();

        if (!$anggota) {
            flash_set('error', 'Data anggota tidak ditemukan.');
            redirect('/admin/nasabah.php');
        }

        $db->beginTransaction();
        try {
            $db->prepare('UPDATE users SET status = ? WHERE id_user = ?')
                ->execute([$status, (int)$anggota['id_user']]);

            notifikasi_kirim_wajib(
                (int)$anggota['id_user'],
                'akun',
                $status === 'aktif' ? 'Akun diaktifkan kembali' : 'Akun dinonaktifkan',
                $status === 'aktif'
                    ? 'Akun Anda telah diaktifkan kembali oleh admin. Catatan admin: ' . $pesan
                    : 'Akun Anda dinonaktifkan oleh admin. Catatan admin: ' . $pesan,
                '/nasabah/profil.php',
                'nasabah',
                $idEdit
            );

            $db->commit();
            flash_set('success', $status === 'aktif'
                ? 'Akun diaktifkan kembali dan notifikasi terkirim.'
                : 'Akun dinonaktifkan dan notifikasi terkirim.');
        } catch (Throwable $ex) {
            $db->rollBack();
            flash_set('error', 'Gagal mengubah status akun atau mengirim notifikasi. Perubahan dibatalkan.');
        }
        redirect('/admin/nasabah.php');
    }

    if ($aksi === 'reset_password' && !$errors) {
        $idEdit = (int)($_POST['id'] ?? 0);
        $sandi  = trim($_POST['password'] ?? '');
        $pesan  = trim($_POST['pesan'] ?? '');

        $errPesan = validasi_pesan_admin($pesan);
        if ($errPesan !== null) {
            flash_set('error', $errPesan);
            redirect('/admin/nasabah.php?id=' . $idEdit);
        }

        if (strlen($sandi) < 6) {
            flash_set('error', 'Password baru minimal 6 karakter.');
            redirect('/admin/nasabah.php?id=' . $idEdit);
        }

        $stmt = $db->prepare(
            'SELECT n.nama_lengkap, u.id_user FROM nasabah n
             JOIN users u ON u.id_user = n.id_user WHERE n.id_nasabah = ?'
        );
        $stmt->execute([$idEdit]);
        $anggota = $stmt->fetch();

        if (!$anggota) {
            flash_set('error', 'Data anggota tidak ditemukan.');
            redirect('/admin/nasabah.php');
        }

        $db->beginTransaction();
        try {
            $db->prepare('UPDATE users SET password_hash = ? WHERE id_user = ?')
                ->execute([password_hash($sandi, PASSWORD_DEFAULT), (int)$anggota['id_user']]);

            notifikasi_kirim_wajib(
                (int)$anggota['id_user'],
                'akun',
                'Kata sandi direset',
                'Kata sandi akun Anda telah direset oleh admin. Catatan admin: ' . $pesan
                    . ' Segera masuk dan ganti kata sandi bila perlu.',
                '/nasabah/profil.php',
                'nasabah',
                $idEdit
            );

            $db->commit();
            flash_set('success', 'Password anggota berhasil direset dan notifikasi terkirim.');
        } catch (Throwable $ex) {
            $db->rollBack();
            flash_set('error', 'Gagal mereset password atau mengirim notifikasi. Perubahan dibatalkan.');
        }
        redirect('/admin/nasabah.php');
    }
}

/* ---------- Mode edit / tambah ---------- */

if (($_GET['aksi'] ?? '') === 'tambah') {
    $edit = 'tambah';
} elseif (isset($_GET['id'])) {
    $stmt = $db->prepare(
        'SELECT n.*, u.status AS status_user, u.username
         FROM nasabah n JOIN users u ON u.id_user = n.id_user
         WHERE n.id_nasabah = ?'
    );
    $stmt->execute([(int)$_GET['id']]);
    if ($row = $stmt->fetch()) {
        $edit            = 'edit';
        $nilai           = [
            'nama'     => $row['nama_lengkap'],
            'nik'      => $row['nik'],
            'telepon'  => $row['no_telepon'] ?? '',
            'alamat'   => $row['alamat'] ?? '',
            'username' => $row['username'],
            'status'   => $row['status_user'],
        ];
        $idEditAktif = (int)$row['id_nasabah'];
    }
}

/* ---------- Daftar + pencarian ---------- */

$cari = trim($_GET['cari'] ?? '');
$where  = '1';
$params = [];
if ($cari !== '') {
    $where = '(n.nama_lengkap LIKE ? OR n.kode_nasabah LIKE ? OR n.nik LIKE ? OR n.no_telepon LIKE ?)';
    $params = array_fill(0, 4, "%$cari%");
}

$c = $db->prepare("SELECT COUNT(*) FROM nasabah n WHERE $where");
$c->execute($params);
$total = (int)$c->fetchColumn();

$perHalaman   = 15;
[$offset, $halaman] = paginasi($total, $perHalaman);

$daftar = $db->prepare(
    "SELECT n.*, u.status AS status_user,
            r.saldo, r.simpanan_pokok, r.simpanan_wajib,
            (SELECT COUNT(*) FROM kredit k WHERE k.id_nasabah = n.id_nasabah
               AND k.status IN ('aktif','macet')) AS kredit_jalan,
            (SELECT COUNT(*) FROM dokumen_nasabah d WHERE d.id_nasabah = n.id_nasabah)
               AS jumlah_dokumen
     FROM nasabah n
     JOIN users u ON u.id_user = n.id_user
     LEFT JOIN rekening_tabungan r ON r.id_nasabah = n.id_nasabah
     WHERE $where
     ORDER BY n.nama_lengkap ASC
     LIMIT $perHalaman OFFSET $offset"
);
$daftar->execute($params);
$daftar = $daftar->fetchAll();

layout_admin_buka('Data ' . $idN, 'nasabah');
?>

<?php if ($edit === 'tambah' || $edit === 'edit'): ?>
    <div class="kartu">
        <h2><?= $edit === 'tambah' ? "Tambah $idN Baru" : "Edit Data $idN" ?></h2>
        <?php foreach ($errors as $err): ?>
            <div class="alert alert-error"><?= e($err) ?></div>
        <?php endforeach; ?>

        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="aksi" value="<?= e($edit) ?>">
            <input type="hidden" name="id" value="<?= e((string)($idEditAktif ?? 0)) ?>">

            <div class="form-row">
                <div class="form-group">
                    <label for="nama">Nama Lengkap</label>
                    <input type="text" id="nama" name="nama" value="<?= e($nilai['nama']) ?>" required>
                </div>
                <div class="form-group">
                    <label for="nik">NIK (16 digit)</label>
                    <input type="text" id="nik" name="nik" inputmode="numeric" maxlength="16"
                           value="<?= e($nilai['nik']) ?>" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="telepon">No. Telepon (opsional)</label>
                    <input type="text" id="telepon" name="telepon" inputmode="numeric"
                           placeholder="08xxxxxxxxxx" value="<?= e($nilai['telepon']) ?>">
                </div>
                <div class="form-group">
                    <label for="alamat">Alamat (opsional)</label>
                    <input type="text" id="alamat" name="alamat" value="<?= e($nilai['alamat']) ?>">
                </div>
            </div>

            <?php if ($edit === 'tambah'): ?>
                <div class="form-row">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" value="<?= e($nilai['username']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="password">Password Awal</label>
                        <input type="password" id="password" name="password" required>
                    </div>
                </div>
            <?php else: ?>
                <div class="form-group">
                    <label for="status">Status Akun</label>
                    <select id="status" name="status">
                        <option value="aktif" <?= $nilai['status'] === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="nonaktif" <?= $nilai['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="pesan">Pesan untuk anggota (wajib)</label>
                <textarea id="pesan" name="pesan" rows="3" minlength="10" maxlength="500" required
                          placeholder="Jelaskan apa yang ditambahkan atau diubah dan alasannya. Pesan ini dikirim melalui notifikasi."><?= e($nilai['pesan'] ?? '') ?></textarea>
                <small style="display:block;margin-top:4px;color:var(--text-soft)">
                    Pesan ini disimpan sebagai notifikasi untuk anggota yang bersangkutan.
                </small>
            </div>

            <div class="filter-bar">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a class="btn btn-outline" href="nasabah.php">Batal</a>
            </div>
        </form>

        <details style="margin-top:8px">
            <summary style="cursor:pointer;font-weight:600;color:var(--primary-dark)">
                Reset password anggota ini
            </summary>
            <form method="post" style="margin-top:10px">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="aksi" value="reset_password">
                <input type="hidden" name="id" value="<?= e((string)($idEditAktif ?? 0)) ?>">
                <div class="form-group">
                    <label for="pesan_reset">Pesan untuk anggota (wajib)</label>
                    <textarea id="pesan_reset" name="pesan" rows="2" minlength="10" maxlength="500" required
                              placeholder="Jelaskan alasan reset kata sandi. Kata sandi baru tidak dikirim melalui notifikasi."></textarea>
                </div>
                <div class="filter-bar">
                    <div class="form-group">
                        <label for="reset">Password Baru (min. 6 karakter)</label>
                        <input type="password" id="reset" name="password" required>
                    </div>
                    <button type="submit" class="tombol-kecil utama">Simpan Password Baru</button>
                </div>
            </form>
        </details>
    </div>
<?php endif; ?>

<?php if (!$edit): ?>
    <div class="filter-bar">
        <form method="get" style="display:flex;gap:10px;flex:1;align-items:end;flex-wrap:wrap">
            <div class="form-group" style="flex:1;min-width:220px">
                <label for="cari">Cari nama, kode, NIK, atau telepon</label>
                <input type="text" id="cari" name="cari" value="<?= e($cari) ?>">
            </div>
            <button type="submit" class="btn btn-outline">Cari</button>
        </form>
        <a class="btn btn-primary" href="?aksi=tambah"><?= ikon('tambah', 18) ?> Tambah <?= e($idN) ?></a>
    </div>

    <?php if (!$daftar): ?>
        <div class="kosong">
            <strong>Tidak ada data</strong>
            <?= $cari !== ''
                ? 'Tidak ada anggota yang cocok dengan pencarian "' . e($cari) . '".'
                : "Belum ada $idN terdaftar. Gunakan tombol Tambah atau arahkan mereka ke halaman pendaftaran." ?>
        </div>
    <?php else: ?>
        <div class="tabel-wrap">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Kode &amp; Nama</th>
                        <th>NIK</th>
                        <th class="angka">Tabungan</th>
                        <th class="angka">Pokok</th>
                        <th class="angka">Wajib</th>
                        <th>Status</th>
                        <th>Dokumen</th>
                        <th class="aksi-kolom">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar as $n): ?>
                        <tr>
                            <td>
                                <strong><?= e($n['nama_lengkap']) ?></strong>
                                <div style="font-size:12px;color:var(--text-soft)">
                                    <?= e($n['kode_nasabah']) ?>
                                    <?php if ((int)$n['kredit_jalan'] > 0): ?>
                                        &middot; <?= (int)$n['kredit_jalan'] ?> kredit jalan
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="font-size:13px"><?= e($n['nik']) ?></td>
                            <td class="angka"><?= rupiah($n['saldo'] ?? 0) ?></td>
                            <td class="angka"><?= rupiah($n['simpanan_pokok'] ?? 0) ?></td>
                            <td class="angka"><?= rupiah($n['simpanan_wajib'] ?? 0) ?></td>
                            <td>
                                <span class="badge <?= $n['status_user'] === 'aktif' ? 'badge-hijau' : 'badge-abu' ?>">
                                    <?= $n['status_user'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td>
                                <?php $jmlDok = (int)$n['jumlah_dokumen']; ?>
                                <a class="badge <?= $jmlDok === 3 ? 'badge-hijau' : ($jmlDok > 0 ? 'badge-kuning' : 'badge-merah') ?>"
                                   href="dokumen.php?cari=<?= e(urlencode($n['kode_nasabah'])) ?>"
                                   style="text-decoration:none"><?= $jmlDok ?>/3</a>
                            </td>
                            <td class="aksi-kolom">
                                <a class="tombol-kecil" href="?id=<?= (int)$n['id_nasabah'] ?>">Edit</a>
                                <form method="post" style="display:inline-flex;gap:4px;align-items:center;flex-wrap:wrap">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="aksi" value="status">
                                    <input type="hidden" name="id" value="<?= (int)$n['id_nasabah'] ?>">
                                    <input type="hidden" name="status"
                                           value="<?= $n['status_user'] === 'aktif' ? 'nonaktif' : 'aktif' ?>">
                                    <input type="text" name="pesan" minlength="10" maxlength="500" required
                                           placeholder="Pesan wajib" style="width:120px;font-size:12px">
                                    <button type="submit" class="tombol-kecil">
                                        <?= $n['status_user'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tambahan = $cari !== '' ? ['cari' => $cari] : [];
        tautan_paginasi($total, $perHalaman, $halaman, $tambahan);
        ?>
    <?php endif; ?>
<?php endif; ?>

<?php layout_admin_tutup(); ?>
