<?php
/**
 * Monitoring Tunggakan: semua angsuran terlambat dari view
 * v_tunggakan, dengan denda otomatis. Pembayaran tunai
 * dilakukan dari menu Verifikasi Bukti (admin = kasir).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db   = db();
$idN  = istilah('nasabah');
$cari = trim($_GET['cari'] ?? '');

$where  = '1';
$params = [];
if ($cari !== '') {
    $where  = '(n.nama_lengkap LIKE ? OR n.kode_nasabah LIKE ?)';
    $params = ["%$cari%", "%$cari%"];
}

$c = $db->prepare(
    "SELECT COUNT(*) FROM v_tunggakan t
     JOIN kredit k ON k.id_kredit = t.id_kredit
     JOIN nasabah n ON n.id_nasabah = k.id_nasabah
     WHERE t.status_tunggakan = 'terlambat' AND $where"
);
$c->execute($params);
$total = (int)$c->fetchColumn();

$ringkas = $db->query(
    "SELECT COUNT(*) AS kasus, COALESCE(SUM(jumlah),0) AS total_angsuran,
            COALESCE(SUM(denda),0) AS total_denda
     FROM v_tunggakan WHERE status_tunggakan = 'terlambat'"
)->fetch();

layout_admin_buka('Monitoring Tunggakan', 'tunggakan');
?>

<div class="stat-grid">
    <div class="stat stat-tekanan">
        <div class="stat-label">Total Tunggakan Terlambat</div>
        <div class="stat-nilai"><?= rupiah($ringkas['total_angsuran']) ?></div>
        <div class="stat-ket"><?= (int)$ringkas['kasus'] ?> angsuran melewati jatuh tempo</div>
    </div>
    <div class="stat">
        <div class="stat-label">Akumulasi Denda</div>
        <div class="stat-nilai"><?= rupiah($ringkas['total_denda']) ?></div>
        <div class="stat-ket"><?= e(rtrim(rtrim((string)pengaturan('denda_persen_per_hari'), '0'), '.')) ?>%
            per hari dari jumlah angsuran</div>
    </div>
</div>

<div class="filter-bar">
    <form method="get" style="display:flex;gap:10px;flex:1;align-items:end;flex-wrap:wrap">
        <div class="form-group" style="flex:1;min-width:220px">
            <label for="cari">Cari nama atau kode anggota</label>
            <input type="text" id="cari" name="cari" value="<?= e($cari) ?>">
        </div>
        <button type="submit" class="btn btn-outline">Cari</button>
    </form>
    <a class="btn btn-primary" href="verifikasi_bukti.php">
        <?= ikon('kas', 18) ?> Terima Pembayaran Tunai
    </a>
</div>

<?php
$perHalaman = 15;
[$offset, $halaman] = paginasi($total, $perHalaman);

$daftar = $db->prepare(
    "SELECT t.*, n.nama_lengkap, n.kode_nasabah, n.no_telepon, k.status AS status_kredit,
            (SELECT p.id_pembayaran FROM pembayaran p
             WHERE p.id_angsuran = t.id_angsuran AND p.status = 'menunggu'
             ORDER BY p.id_pembayaran DESC LIMIT 1) AS id_pembayaran_menunggu
     FROM v_tunggakan t
     JOIN kredit k ON k.id_kredit = t.id_kredit
     JOIN nasabah n ON n.id_nasabah = k.id_nasabah
     WHERE t.status_tunggakan = 'terlambat' AND $where
     ORDER BY t.jatuh_tempo ASC
     LIMIT $perHalaman OFFSET $offset"
);
$daftar->execute($params);
$daftar = $daftar->fetchAll();
?>

<?php if (!$daftar): ?>
    <div class="kosong">
        <strong>Tidak ada tunggakan terlambat</strong>
        <?= $cari !== ''
            ? 'Tidak ada kasus yang cocok dengan pencarian "' . e($cari) . '".'
            : 'Semua angsuran berjalan tepat waktu. Angsuran yang lewat jatuh tempo akan tampil di sini.' ?>
    </div>
<?php else: ?>
    <div class="tabel-wrap">
        <table class="tabel">
            <thead>
                <tr>
                    <th><?= e($idN) ?></th>
                    <th>Angsuran</th>
                    <th class="angka">Jumlah</th>
                    <th class="angka">Denda</th>
                    <th class="angka">Total</th>
                    <th>Terlambat</th>
                    <th>Kontak</th>
                    <th class="aksi-kolom">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($daftar as $t): ?>
                    <tr>
                        <td>
                            <strong><?= e($t['nama_lengkap']) ?></strong>
                            <div style="font-size:12px;color:var(--text-soft)">
                                <?= e($t['kode_nasabah']) ?>
                                <?php if ($t['status_kredit'] === 'macet'): ?>
                                    &middot; kredit macet
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            ke-<?= (int)$t['angsuran_ke'] ?>
                            <div style="font-size:12px;color:var(--text-soft)">
                                tempo <?= tanggal_id($t['jatuh_tempo']) ?>
                            </div>
                        </td>
                        <td class="angka"><?= rupiah($t['jumlah']) ?></td>
                        <td class="angka" style="color:var(--red)"><?= rupiah($t['denda']) ?></td>
                        <td class="angka"><strong><?= rupiah((float)$t['jumlah'] + (float)$t['denda']) ?></strong></td>
                        <td><span class="badge badge-merah"><?= (int)$t['hari_terlambat'] ?> hari</span></td>
                        <td><?= e($t['no_telepon'] ?: '-') ?></td>
                        <td class="aksi-kolom">
                            <?php if ($t['id_pembayaran_menunggu']): ?>
                                <a class="tombol-kecil"
                                   href="verifikasi_bukti.php#p<?= (int)$t['id_pembayaran_menunggu'] ?>">Periksa Bukti</a>
                            <?php else: ?>
                                <a class="tombol-kecil"
                                   href="verifikasi_bukti.php#t<?= (int)$t['id_angsuran'] ?>">Terima Tunai</a>
                            <?php endif; ?>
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

<?php layout_admin_tutup(); ?>
