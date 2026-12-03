<?php
/**
 * SP3K admin: surat persetujuan pinjaman siap cetak / simpan PDF.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';
require_once __DIR__ . '/../includes/sp3k.php';

require_login('admin');

$idKredit = (int)($_GET['id_kredit'] ?? $_GET['id'] ?? 0);
$data = sp3k_data(db(), $idKredit);

if (!$data) {
    flash_set('error', 'Data pinjaman tidak ditemukan.');
    redirect('/admin/kredit.php');
}
if (in_array($data['kredit']['status'], ['diajukan', 'ditolak'], true)) {
    flash_set('error', 'SP3K hanya tersedia untuk pinjaman yang sudah disetujui.');
    redirect('/admin/kredit.php');
}

layout_admin_buka('SP3K #' . $idKredit, 'kredit');
?>

<div class="filter-bar">
    <a class="btn btn-outline" href="kredit.php"><?= ikon('kembali', 18) ?> Kembali</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">
        <?= ikon('cetak', 18) ?> Cetak / Simpan PDF
    </button>
</div>

<?php sp3k_surat($data['kredit'], $data['nasabah'], $data['angsuran']); ?>

<?php layout_admin_tutup(); ?>
