<?php
/**
 * Kelola dokumen persyaratan anggota: admin dapat menambah,
 * mengganti, mengubah keterangan, dan menghapus dokumen.
 * Setiap aksi wajib disertai pesan admin yang dikirim ke anggota
 * melalui notifikasi.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db     = db();
$idN    = istilah('nasabah');
$errors = [];

$idNasabah = (int)($_GET['id'] ?? $_POST['id_nasabah'] ?? 0);
$stmt = $db->prepare(
    'SELECT n.*, u.id_user, u.status AS status_user
     FROM nasabah n JOIN users u ON u.id_user = n.id_user
     WHERE n.id_nasabah = ?'
);
$stmt->execute([$idNasabah]);
$anggota = $stmt->fetch();

if (!$anggota) {
    flash_set('error', ucfirst($idN) . ' tidak ditemukan.');
    redirect('/admin/dokumen.php');
}

$labelDokumen = dokumen_wajib();
$dokumen      = dokumen_nasabah($idNasabah);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $aksi       = $_POST['aksi'] ?? '';
    $jenis      = $_POST['jenis'] ?? '';
    $pesan      = trim($_POST['pesan'] ?? '');
    $keterangan = trim($_POST['keterangan'] ?? '');

    if (!isset($labelDokumen[$jenis])) {
        $errors[] = 'Jenis dokumen tidak dikenal.';
    }
    $errPesan = validasi_pesan_admin($pesan);
    if ($errPesan !== null) {
        $errors[] = $errPesan;
    }
    if (mb_strlen($keterangan) > 255) {
        $errors[] = 'Keterangan maksimal 255 karakter.';
    }
    if ($jenis === 'jaminan' && $keterangan === '') {
        $errors[] = 'Jenis jaminan wajib diisi.';
    }

    if ($aksi === 'simpan' && !$errors) {
        $lama    = $dokumen[$jenis] ?? null;
        $fileBaru = null;
        $file     = $_FILES['berkas'] ?? [];
        $adaFile  = ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if (!$lama && !$adaFile) {
            $errors[] = 'Pilih berkas dokumen yang akan diunggah.';
        }

        if (!$errors && $adaFile) {
            [$ok, $hasil] = upload_dokumen($file, $jenis);
            if (!$ok) {
                $errors[] = $hasil;
            } else {
                $fileBaru = $hasil;
            }
        }

        if (!$errors) {
            $namaFile = $fileBaru ?: (string)$lama['nama_file'];
            $aksiTeks = $lama ? 'diperbarui' : 'ditambahkan';

            $db->beginTransaction();
            try {
                $db->prepare(
                    'INSERT INTO dokumen_nasabah (id_nasabah, jenis, nama_file, keterangan)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       nama_file = VALUES(nama_file),
                       keterangan = VALUES(keterangan)'
                )->execute([$idNasabah, $jenis, $namaFile, $keterangan ?: null]);

                notifikasi_kirim_wajib(
                    (int)$anggota['id_user'],
                    'dokumen',
                    'Dokumen ' . $labelDokumen[$jenis] . ' ' . $aksiTeks,
                    'Dokumen ' . $labelDokumen[$jenis] . ' telah ' . $aksiTeks
                        . ' oleh admin. Catatan admin: ' . $pesan,
                    '/nasabah/dokumen.php',
                    'dokumen_nasabah',
                    $idNasabah
                );

                $db->commit();

                if ($fileBaru && $lama && $lama['nama_file'] !== $fileBaru) {
                    hapus_dokumen_lama((string)$lama['nama_file']);
                }

                flash_set('success', 'Dokumen ' . $labelDokumen[$jenis]
                    . ' berhasil ' . $aksiTeks . ' dan notifikasi terkirim.');
                redirect('/admin/dokumen_kelola.php?id=' . $idNasabah);
            } catch (Throwable $ex) {
                $db->rollBack();
                if ($fileBaru) {
                    hapus_dokumen_lama($fileBaru);
                }
                $errors[] = 'Gagal menyimpan dokumen atau notifikasi. Perubahan dibatalkan.';
            }
        }
    }

    if ($aksi === 'hapus' && !$errors) {
        $lama = $dokumen[$jenis] ?? null;
        if (!$lama) {
            $errors[] = 'Dokumen yang akan dihapus tidak ditemukan.';
        } else {
            $db->beginTransaction();
            try {
                $db->prepare(
                    'DELETE FROM dokumen_nasabah WHERE id_dokumen = ? AND id_nasabah = ?'
                )->execute([(int)$lama['id_dokumen'], $idNasabah]);

                notifikasi_kirim_wajib(
                    (int)$anggota['id_user'],
                    'dokumen',
                    'Dokumen ' . $labelDokumen[$jenis] . ' dihapus',
                    'Dokumen ' . $labelDokumen[$jenis]
                        . ' telah dihapus oleh admin. Catatan admin: ' . $pesan,
                    '/nasabah/dokumen.php',
                    'dokumen_nasabah',
                    $idNasabah
                );

                $db->commit();
                hapus_dokumen_lama((string)$lama['nama_file']);

                flash_set('success', 'Dokumen ' . $labelDokumen[$jenis]
                    . ' berhasil dihapus dan notifikasi terkirim.');
                redirect('/admin/dokumen_kelola.php?id=' . $idNasabah);
            } catch (Throwable $ex) {
                $db->rollBack();
                $errors[] = 'Gagal menghapus dokumen atau mengirim notifikasi. Perubahan dibatalkan.';
            }
        }
    }
}

$dokumen = dokumen_nasabah($idNasabah);

$stmt = $db->prepare(
    "SELECT COUNT(*) FROM pengajuan
     WHERE id_nasabah = ? AND jenis = 'kredit' AND status = 'menunggu'"
);
$stmt->execute([$idNasabah]);
$kreditMenunggu = (int)$stmt->fetchColumn();

layout_admin_buka('Kelola Dokumen ' . $idN, 'dokumen');
?>

<div class="filter-bar">
    <a class="btn btn-outline" href="<?= BASE_URL ?>/admin/dokumen.php">&larr; Kembali ke daftar dokumen</a>
    <a class="btn btn-outline" href="<?= BASE_URL ?>/admin/nasabah.php?id=<?= $idNasabah ?>">Data <?= e($idN) ?></a>
</div>

<div class="kartu">
    <h2><?= e($anggota['nama_lengkap']) ?></h2>
    <p class="kartu-sub" style="margin-bottom:0">
        <?= e($anggota['kode_nasabah']) ?> &middot; NIK <?= e($anggota['nik']) ?>
        &middot; <?= e($anggota['no_telepon'] ?: 'tanpa telepon') ?>
    </p>
</div>

<?php if ($kreditMenunggu > 0): ?>
    <div class="catatan catatan-bahaya">
        Ada <strong><?= $kreditMenunggu ?> pengajuan kredit menunggu</strong>.
        Menghapus dokumen wajib akan membuat pengajuan tersebut tidak dapat disetujui
        sampai dokumen diunggah ulang.
    </div>
<?php endif; ?>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="catatan">
    Setiap tambah, ganti, atau hapus dokumen wajib disertai pesan untuk anggota.
    Pesan tersebut dikirim melalui notifikasi aplikasi. Berkas asli tetap disimpan
    di kantor koperasi.
</div>

<?php foreach ($labelDokumen as $jenis => $label): ?>
    <?php
    $d          = $dokumen[$jenis] ?? null;
    $fileAda    = $d ? dokumen_file_ada($d) : false;
    $berkasLama = $d ? (string)$d['nama_file'] : '';
    ?>
    <div class="kartu">
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;flex-wrap:wrap">
            <div>
                <h2 style="margin:0"><?= e($label) ?></h2>
                <p class="kartu-sub" style="margin:0">
                    <?= $d
                        ? 'Diperbarui ' . tanggal_waktu_id($d['diperbarui_pada'])
                        : 'Belum diunggah' ?>
                </p>
            </div>
            <span class="badge <?= $d && $fileAda ? 'badge-hijau' : 'badge-kuning' ?>">
                <?= $d && $fileAda ? 'Tersedia' : ($d ? 'Berkas hilang' : 'Belum ada') ?>
            </span>
        </div>

        <?php if ($d): ?>
            <div class="catatan">
                <?php if ($fileAda): ?>
                    <a href="<?= BASE_URL ?>/uploads/dokumen/<?= e(basename($berkasLama)) ?>"
                       target="_blank" rel="noopener">Lihat berkas</a>
                <?php else: ?>
                    <span class="badge badge-merah">Berkas tidak ditemukan di server</span>
                <?php endif; ?>
                <?php if ($d['keterangan']): ?>
                    <br>Keterangan: <?= e($d['keterangan']) ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" action="">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="id_nasabah" value="<?= $idNasabah ?>">
            <input type="hidden" name="aksi" value="simpan">
            <input type="hidden" name="jenis" value="<?= e($jenis) ?>">

            <div class="form-group">
                <label for="berkas_<?= e($jenis) ?>">
                    <?= $d ? 'Ganti berkas (kosongkan bila hanya mengubah keterangan)' : 'Pilih berkas' ?>
                </label>
                <input type="file" id="berkas_<?= e($jenis) ?>" name="berkas"
                       accept=".jpg,.jpeg,.png,.pdf"
                       <?= $d ? '' : 'required' ?>>
                <small style="display:block;margin-top:4px;color:var(--text-soft)">
                    JPG, PNG, atau PDF. Maksimal 5 MB.
                </small>
            </div>

            <div class="form-group">
                <label for="keterangan_<?= e($jenis) ?>">
                    Keterangan<?= $jenis === 'jaminan' ? ' / Jenis Jaminan' : ' (opsional)' ?>
                </label>
                <input type="text" id="keterangan_<?= e($jenis) ?>" name="keterangan"
                       maxlength="255" value="<?= e($d['keterangan'] ?? '') ?>"
                       placeholder="<?= $jenis === 'jaminan' ? 'Contoh: BPKB motor Honda Vario' : 'Keterangan tambahan' ?>"
                       <?= $jenis === 'jaminan' ? 'required' : '' ?>>
            </div>

            <div class="form-group">
                <label for="pesan_<?= e($jenis) ?>">Pesan untuk anggota (wajib)</label>
                <textarea id="pesan_<?= e($jenis) ?>" name="pesan" rows="3"
                          minlength="10" maxlength="500" required
                          placeholder="Jelaskan apa yang diubah dan alasannya. Pesan ini dikirim melalui notifikasi."></textarea>
            </div>

            <button type="submit" class="btn btn-primary">
                <?= $d ? 'Simpan Perubahan' : 'Unggah Dokumen' ?>
            </button>
        </form>

        <?php if ($d): ?>
            <details style="margin-top:12px">
                <summary style="cursor:pointer;font-weight:600;color:var(--red)">Hapus dokumen ini</summary>
                <form method="post" style="margin-top:10px"
                      onsubmit="return confirm('Hapus dokumen ini? Notifikasi dengan pesan admin akan dikirim ke anggota.');">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="id_nasabah" value="<?= $idNasabah ?>">
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
                    <div class="form-group">
                        <label for="pesan_hapus_<?= e($jenis) ?>">Pesan untuk anggota (wajib)</label>
                        <textarea id="pesan_hapus_<?= e($jenis) ?>" name="pesan" rows="3"
                                  minlength="10" maxlength="500" required
                                  placeholder="Jelaskan alasan dokumen dihapus. Pesan ini dikirim melalui notifikasi."></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger">Hapus dan Kirim Notifikasi</button>
                </form>
            </details>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<?php layout_admin_tutup(); ?>
