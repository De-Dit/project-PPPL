<?php
/**
 * Data Tabungan: daftar rekening beserta tiga saldonya.
 * Rekening dibuat otomatis saat anggota terdaftar, jadi halaman
 * ini fokus pemantauan dan tautan ke jurnal transaksinya.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db    = db();
$idN   = istilah('nasabah');
$cari  = trim($_GET['cari'] ?? '');

$where  = '1';
$params = [];
if ($cari !== '') {
    $where  = '(n.nama_lengkap LIKE ? OR n.kode_nasabah LIKE ? OR r.nomor_rekening LIKE ?)';
    $params = array_fill(0, 3, "%$cari%");
}

$c = $db->prepare("SELECT COUNT(*) FROM rekening_tabungan r
     JOIN nasabah n ON n.id_nasabah = r.id_nasabah WHERE $where");
$c->execute($params);
$total = (int)$c->fetchColumn();

$perHalaman = 15;
[$offset, $halaman] = paginasi($total, $perHalaman);

$daftar = $db->prepare(
    "SELECT r.*, n.nama_lengkap, n.kode_nasabah, u.status AS status_user
     FROM rekening_tabungan r
     JOIN nasabah n ON n.id_nasabah = r.id_nasabah
     JOIN users u ON u.id_user = n.id_user
     WHERE $where
     ORDER BY n.nama_lengkap ASC
     LIMIT $perHalaman OFFSET $offset"
);
$daftar->execute($params);
$daftar = $daftar->fetchAll();

$ringkas = $db->query(
    'SELECT COALESCE(SUM(saldo),0) AS total_saldo,
            COALESCE(SUM(simpanan_pokok),0) AS total_pokok,
            COALESCE(SUM(simpanan_wajib),0) AS total_wajib
     FROM rekening_tabungan'
)->fetch();

layout_admin_buka('Data Tabungan', 'tabungan');
?>

<div class="stat-grid">
    <div class="stat">
        <div class="stat-label">Total Saldo Tabungan</div>
        <div class="stat-nilai"><?= rupiah($ringkas['total_saldo']) ?></div>
    </div>
    <div class="stat">
        <div class="stat-label">Total Simpanan Pokok</div>
        <div class="stat-nilai"><?= rupiah($ringkas['total_pokok']) ?></div>
    </div>
    <div class="stat">
        <div class="stat-label">Total Simpanan Wajib</div>
        <div class="stat-nilai"><?= rupiah($ringkas['total_wajib']) ?></div>
    </div>
</div>

<div class="filter-bar">
    <form method="get" style="display:flex;gap:10px;flex:1;align-items:end;flex-wrap:wrap">
        <div class="form-group" style="flex:1;min-width:220px">
            <label for="cari">Cari nama, kode, atau nomor rekening</label>
            <input type="text" id="cari" name="cari" value="<?= e($cari) ?>">
        </div>
        <button type="submit" class="btn btn-outline">Cari</button>
    </form>
</div>

<?php if (!$daftar): ?>
    <div class="kosong">
        <strong>Tidak ada rekening</strong>
        <?= $cari !== ''
            ? 'Tidak ada rekening yang cocok dengan pencarian "' . e($cari) . '".'
            : 'Rekening dibuat otomatis saat ' . e($idN) . ' terdaftar. Belum ada anggota.' ?>
    </div>
<?php else: ?>
    <div class="tabel-wrap">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Rekening</th>
                    <th><?= e($idN) ?></th>
                    <th class="angka">Saldo</th>
                    <th class="angka">Pokok</th>
                    <th class="angka">Wajib</th>
                    <th>Status</th>
                    <th class="aksi-kolom">Mutasi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($daftar as $r): ?>
                    <tr>
                        <td>
                            <strong><?= e($r['nomor_rekening']) ?></strong>
                            <div style="font-size:12px;color:var(--text-soft)">
                                dibuka <?= tanggal_id($r['dibuka_pada']) ?>
                            </div>
                        </td>
                        <td>
                            <strong><?= e($r['nama_lengkap']) ?></strong>
                            <div style="font-size:12px;color:var(--text-soft)"><?= e($r['kode_nasabah']) ?></div>
                        </td>
                        <td class="angka"><strong><?= rupiah($r['saldo']) ?></strong></td>
                        <td class="angka"><?= rupiah($r['simpanan_pokok']) ?></td>
                        <td class="angka"><?= rupiah($r['simpanan_wajib']) ?></td>
                        <td>
                            <span class="badge <?= $r['status_user'] === 'aktif' ? 'badge-hijau' : 'badge-abu' ?>">
                                <?= $r['status_user'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td class="aksi-kolom">
                            <a class="tombol-kecil"
                               href="transaksi.php?rekening=<?= (int)$r['id_rekening'] ?>">Lihat</a>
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
