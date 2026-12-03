<?php
/**
 * SP3K nasabah: surat persetujuan pinjaman milik sendiri,
 * siap cetak / simpan PDF.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';
require_once __DIR__ . '/../includes/sp3k.php';

require_login('nasabah');

$idKredit = (int)($_GET['id_kredit'] ?? $_GET['id'] ?? 0);
$data = sp3k_data(db(), $idKredit);

if (!$data || (int)$data['nasabah']['id_user'] !== (int)$_SESSION['id_user']) {
    flash_set('error', 'Data pinjaman tidak ditemukan atau bukan milik Anda.');
    redirect('/nasabah/kredit.php');
}
if (in_array($data['kredit']['status'], ['diajukan', 'ditolak'], true)) {
    flash_set('error', 'SP3K tersedia setelah pinjaman disetujui.');
    redirect('/nasabah/kredit.php');
}

layout_nasabah_buka('SP3K', '');
?>

<div class="filter-bar">
    <a class="btn btn-outline" href="kredit.php"><?= ikon('kembali', 18) ?> Kembali</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">
        <?= ikon('cetak', 18) ?> Cetak / Simpan PDF
    </button>
</div>

<?php sp3k_surat($data['kredit'], $data['nasabah'], $data['angsuran']); ?>

<?php layout_nasabah_tutup(''); ?>
