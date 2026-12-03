<?php
/**
 * Kredit: daftar pinjaman milik nasabah beserta jadwal
 * angsuran tiap pinjaman (elemen details, bisa dibuka-tutup).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$idNasabah = (int)db()->query(
    'SELECT id_nasabah FROM nasabah WHERE id_user = ' . (int)$_SESSION['id_user']
)->fetchColumn();

$kredit = db()->prepare(
    'SELECT * FROM kredit WHERE id_nasabah = ? ORDER BY id_kredit DESC'
);
$kredit->execute([$idNasabah]);
$kredit = $kredit->fetchAll();

layout_nasabah_buka('Pinjaman Saya', '');
?>

<?php if (!$kredit): ?>
    <div class="kosong">
        <strong>Belum ada pinjaman</strong>
        Ajukan pinjaman pertama Anda melalui
        <a href="<?= BASE_URL ?>/nasabah/pengajuan.php?jenis=kredit">formulir pengajuan</a>.
    </div>
<?php else: ?>

    <?php foreach ($kredit as $k):
        $angsuranList = db()->prepare(
            'SELECT * FROM angsuran WHERE id_kredit = ? ORDER BY angsuran_ke ASC'
        );
        $angsuranList->execute([(int)$k['id_kredit']]);
        $angsuranList = $angsuranList->fetchAll();

        $sisa = db()->prepare(
            "SELECT COALESCE(SUM(jumlah),0) FROM angsuran
             WHERE id_kredit = ? AND status = 'belum_lunas'"
        );
        $sisa->execute([(int)$k['id_kredit']]);
        $sisa = (float)$sisa->fetchColumn();
        $biayaAdmin = (float)$k['biaya_admin'];
        $diterima   = (float)$k['pokok_diterima'];
        ?>

        <div class="kartu">
            <div style="display:flex;justify-content:space-between;gap:10px;align-items:start">
                <div>
                    <strong>Pinjaman #<?= (int)$k['id_kredit'] ?></strong>
                    <div class="kartu-sub" style="margin:0">
                        Diajukan <?= tanggal_id($k['tanggal_pengajuan']) ?>
                        <?php if ($k['tanggal_pencairan']): ?>
                            &middot; cair <?= tanggal_id($k['tanggal_pencairan']) ?>
                        <?php endif; ?>
                    </div>
                </div>
                <span class="badge <?= warna_status_kredit($k['status']) ?>">
                    <?= e(label_status_kredit($k['status'])) ?>
                </span>
            </div>

            <div class="saldo-row">
                <div class="saldo-sel">
                    <small>Pokok</small><b><?= rupiah($k['jumlah_pinjaman']) ?></b>
                </div>
                <div class="saldo-sel">
                    <small>Bunga</small><b><?= rtrim(rtrim((string)$k['bunga_persen'], '0'), '.') ?>% / bulan</b>
                </div>
                <div class="saldo-sel">
                    <small>Tenor</small><b><?= (int)$k['tenor_bulan'] ?> bulan</b>
                </div>
                <?php if ($diterima > 0): ?>
                    <div class="saldo-sel">
                        <small>Diterima Tunai</small><b><?= rupiah($diterima) ?></b>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($biayaAdmin > 0): ?>
                <div class="catatan">
                    Biaya admin <?= rupiah($biayaAdmin) ?> dipotong dari pencairan.
                    Bunga dihitung dari sisa pokok, sehingga angsuran tiap bulan menurun.
                </div>
            <?php endif; ?>

            <?php if (in_array($k['status'], ['aktif', 'lunas', 'macet'], true)): ?>
                <div class="catatan">
                    Sisa angsuran belum lunas: <strong><?= rupiah($sisa) ?></strong>
                    <?php if ($k['status'] === 'aktif'): ?>
                        &middot; angsuran bulan pertama <?= rupiah($k['angsuran_per_bulan']) ?>
                    <?php endif; ?>
                </div>
            <?php elseif ($k['status'] === 'disetujui'): ?>
                <div class="catatan">Pinjaman disetujui dan menunggu pencairan oleh admin.</div>
            <?php elseif ($k['status'] === 'diajukan'): ?>
                <div class="catatan">Pengajuan sedang ditinjau admin.</div>
            <?php elseif ($k['status'] === 'ditolak'): ?>
                <div class="catatan catatan-penting">
                    Pengajuan ditolak.<?= $k['catatan_admin'] ? ' Catatan admin: ' . e($k['catatan_admin']) : '' ?>
                </div>
            <?php endif; ?>

            <?php if (in_array($k['status'], ['disetujui', 'aktif', 'lunas', 'macet'], true)): ?>
                <div style="margin-top:10px">
                    <a class="btn btn-outline btn-block"
                       href="<?= BASE_URL ?>/nasabah/sp3k.php?id_kredit=<?= (int)$k['id_kredit'] ?>">
                        <?= ikon('dokumen', 18) ?> Lihat / Cetak SP3K
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($angsuranList): ?>
                <details style="margin-top:10px">
                    <summary style="cursor:pointer;font-weight:600;color:var(--primary-dark)">
                        Lihat jadwal angsuran (<?= count($angsuranList) ?> bulan)
                    </summary>
                    <div class="tabel-wrap" style="margin-top:10px">
                        <table class="tabel" style="min-width:520px">
                            <thead>
                                <tr>
                                    <th>Ke</th>
                                    <th>Jatuh Tempo</th>
                                    <th class="angka">Pokok</th>
                                    <th class="angka">Bunga</th>
                                    <th class="angka">Jumlah</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($angsuranList as $a):
                                    $pokokBaris = (float)$a['pokok'];
                                    $bungaBaris = (float)$a['bunga'];
                                    if ($pokokBaris <= 0 && $bungaBaris <= 0) {
                                        $pokokBaris = (float)$a['jumlah'];
                                    }
                                    ?>
                                    <tr>
                                        <td><?= (int)$a['angsuran_ke'] ?></td>
                                        <td><?= tanggal_id($a['jatuh_tempo']) ?></td>
                                        <td class="angka"><?= rupiah($pokokBaris) ?></td>
                                        <td class="angka"><?= $bungaBaris > 0 ? rupiah($bungaBaris) : '-' ?></td>
                                        <td class="angka"><strong><?= rupiah($a['jumlah']) ?></strong></td>
                                        <td>
                                            <span class="badge <?= $a['status'] === 'lunas' ? 'badge-hijau' : 'badge-kuning' ?>">
                                                <?= $a['status'] === 'lunas' ? 'Lunas' : 'Belum lunas' ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </details>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <a class="btn btn-primary btn-block" href="<?= BASE_URL ?>/nasabah/pengajuan.php?jenis=kredit">
        Ajukan Pinjaman Baru
    </a>

<?php endif; ?>

<?php layout_nasabah_tutup(''); ?>
