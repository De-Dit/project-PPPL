<?php
/**
 * Dokumen persyaratan anggota: unggah foto KTP, KK, dan jaminan.
 * Berkas asli tetap disimpan di kantor koperasi; unggahan ini
 * dipakai admin untuk memeriksa kelengkapan pengajuan.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$dataNasabah = db()->query(
    'SELECT id_nasabah, nama_lengkap, kode_nasabah
     FROM nasabah WHERE id_user = ' . (int)$_SESSION['id_user']
)->fetch();
$idNasabah = (int)($dataNasabah['id_nasabah'] ?? 0);

$labelDokumen = [
    'ktp'     => 'KTP',
    'kk'      => 'Kartu Keluarga (KK)',
    'jaminan' => 'Jaminan',
];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $jenis      = $_POST['jenis'] ?? '';
    $keterangan = trim($_POST['keterangan'] ?? '');

    if (!isset($labelDokumen[$jenis])) {
        $errors[] = 'Jenis dokumen tidak dikenal.';
    }
    if ($jenis === 'jaminan' && $keterangan === '') {
        $errors[] = 'Tuliskan jenis jaminan, misalnya BPKB motor atau sertifikat.';
    }
    if (mb_strlen($keterangan) > 255) {
        $errors[] = 'Keterangan maksimal 255 karakter.';
    }

    if (!$errors) {
        [$ok, $hasil] = upload_dokumen($_FILES['berkas'] ?? [], $jenis);
        if (!$ok) {
            $errors[] = $hasil;
        }
    }

    if (!$errors) {
        $lama = db()->prepare(
            'SELECT nama_file FROM dokumen_nasabah WHERE id_nasabah = ? AND jenis = ?'
        );
        $lama->execute([$idNasabah, $jenis]);
        $fileLama = (string)($lama->fetchColumn() ?: '');

        db()->prepare(
            'INSERT INTO dokumen_nasabah (id_nasabah, jenis, nama_file, keterangan)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               nama_file = VALUES(nama_file),
               keterangan = VALUES(keterangan)'
        )->execute([$idNasabah, $jenis, $hasil, $keterangan ?: null]);

        hapus_dokumen_lama($fileLama);

        notifikasi_kirim_admin(
            'dokumen',
            'Dokumen anggota diperbarui',
            'Dokumen ' . $labelDokumen[$jenis] . ' dari '
                . ($dataNasabah['nama_lengkap'] ?? 'anggota')
                . ' (' . ($dataNasabah['kode_nasabah'] ?? '-') . ') sudah diunggah.',
            '/admin/dokumen.php',
            'dokumen_nasabah',
            $idNasabah
        );
        notifikasi_kirim(
            (int)$_SESSION['id_user'],
            'dokumen',
            'Dokumen berhasil diunggah',
            'Dokumen ' . $labelDokumen[$jenis] . ' sudah tersimpan di aplikasi.',
            '/nasabah/dokumen.php',
            'dokumen_nasabah',
            $idNasabah
        );

        flash_set('success', $labelDokumen[$jenis] . ' berhasil diunggah.');
        redirect('/nasabah/dokumen.php');
    }
}

$stmt = db()->prepare('SELECT * FROM dokumen_nasabah WHERE id_nasabah = ?');
$stmt->execute([$idNasabah]);
$dokumen = [];
foreach ($stmt->fetchAll() as $d) {
    $dokumen[$d['jenis']] = $d;
}

layout_nasabah_buka('Dokumen Persyaratan', '');
?>

<div class="catatan">
    Unggah foto atau PDF yang jelas. Berkas asli tetap dibawa dan disimpan
    di kantor koperasi. Format JPG, PNG, atau PDF, maksimal 5 MB per berkas.
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<?php foreach ($labelDokumen as $jenis => $label): ?>
    <?php $d = $dokumen[$jenis] ?? null; ?>
    <div class="kartu">
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;flex-wrap:wrap">
            <div>
                <h2 style="margin:0"><?= e($label) ?></h2>
                <p class="kartu-sub" style="margin:0">
                    <?= $d
                        ? 'Diunggah ' . tanggal_waktu_id($d['diperbarui_pada'])
                        : 'Belum diunggah' ?>
                </p>
            </div>
            <span class="badge <?= $d ? 'badge-hijau' : 'badge-kuning' ?>">
                <?= $d ? 'Lengkap' : 'Menunggu' ?>
            </span>
        </div>

        <?php if ($d): ?>
            <div class="catatan">
                Berkas: <a href="<?= BASE_URL ?>/uploads/dokumen/<?= e($d['nama_file']) ?>"
                            target="_blank" rel="noopener">lihat dokumen</a>
                <?php if ($d['keterangan']): ?>
                    <br>Keterangan: <?= e($d['keterangan']) ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" action="">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="jenis" value="<?= e($jenis) ?>">

            <div class="form-group">
                <label for="berkas_<?= e($jenis) ?>">
                    <?= $d ? 'Ganti berkas' : 'Pilih berkas' ?>
                </label>
                <input type="file" id="berkas_<?= e($jenis) ?>" name="berkas"
                       accept=".jpg,.jpeg,.png,.pdf" required>
            </div>

            <?php if ($jenis === 'jaminan'): ?>
                <div class="form-group">
                    <label for="keterangan_jaminan">Jenis Jaminan</label>
                    <input type="text" id="keterangan_jaminan" name="keterangan"
                           maxlength="255" placeholder="Contoh: BPKB motor Honda Vario"
                           value="<?= e($d['keterangan'] ?? '') ?>">
                </div>
            <?php endif; ?>

            <button type="submit" class="btn btn-outline btn-block">
                <?= $d ? 'Ganti Dokumen' : 'Unggah Dokumen' ?>
            </button>
        </form>
    </div>
<?php endforeach; ?>

<?php layout_nasabah_tutup(''); ?>
