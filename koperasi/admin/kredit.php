<?php
/**
 * Data Kredit: portofolio semua pinjaman dengan filter status
 * dan pencarian. Penyetujuan pengajuan dilakukan di menu
 * Verifikasi Kredit agar alurnya tetap satu pintu.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db     = db();
$idN    = istilah('nasabah');
$status = $_GET['status'] ?? 'semua';
$cari   = trim($_GET['cari'] ?? '');

$statusSah = ['diajukan', 'disetujui', 'ditolak', 'aktif', 'lunas', 'macet'];
if (!in_array($status, $statusSah + ['semua'], true)) {
    $status = 'semua';
}

$where  = '1';
$params = [];
if ($status !== 'semua') {
    $where   .= ' AND k.status = ?';
    $params[] = $status;
}
if ($cari !== '') {
    $where   .= ' AND (n.nama_lengkap LIKE ? OR n.kode_nasabah LIKE ?)';
    array_push($params, "%$cari%", "%$cari%");
}

$c = $db->prepare("SELECT COUNT(*) FROM kredit k JOIN nasabah n ON n.id_nasabah = k.id_nasabah WHERE $where");
$c->execute($params);
$total = (int)$c->fetchColumn();

$perHalaman = 15;
[$offset, $halaman] = paginasi($total, $perHalaman);

$daftar = $db->prepare(
    "SELECT k.*, n.nama_lengkap, n.kode_nasabah,
            (SELECT COUNT(*) FROM angsuran a WHERE a.id_kredit = k.id_kredit
                AND a.status = 'belum_lunas') AS sisa_angsuran
     FROM kredit k JOIN nasabah n ON n.id_nasabah = k.id_nasabah
     WHERE $where
     ORDER BY k.id_kredit DESC
     LIMIT $perHalaman OFFSET $offset"
);
$daftar->execute($params);
$daftar = $daftar->fetchAll();

$portofolio = (float)$db->query(
    "SELECT COALESCE(SUM(jumlah_pinjaman),0) FROM kredit WHERE status = 'aktif'"
)->fetchColumn();

layout_admin_buka('Data Kredit', 'kredit');
?>

<div class="stat-grid">
    <div class="stat">
        <div class="stat-label">Portofolio Kredit Aktif</div>
        <div class="stat-nilai"><?= rupiah($portofolio) ?></div>
        <div class="stat-ket">Total pokok yang sedang berjalan</div>
    </div>
</div>

<div class="filter-bar">
    <form method="get" style="display:flex;gap:10px;flex:1;align-items:end;flex-wrap:wrap">
        <div class="form-group" style="min-width:180px">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="semua" <?= $status === 'semua' ? 'selected' : '' ?>>Semua status</option>
                <?php foreach ($statusSah as $s): ?>
                    <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>>
                        <?= e(label_status_kredit($s)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="flex:1;min-width:180px">
            <label for="cari">Cari nama atau kode</label>
            <input type="text" id="cari" name="cari" value="<?= e($cari) ?>">
        </div>
        <button type="submit" class="btn btn-outline">Tampilkan</button>
    </form>
    <a class="btn btn-primary" href="verifikasi_kredit.php">Verifikasi Pengajuan</a>
</div>

<?php if (!$daftar): ?>
    <div class="kosong">
        <strong>Tidak ada data kredit</strong>
        <?= $cari !== '' || $status !== 'semua'
            ? 'Tidak ada kredit yang cocok dengan filter. Coba ubah status atau kata pencarian.'
            : 'Belum ada pengajuan pinjaman.' ?>
    </div>
<?php else: ?>
    <div class="tabel-wrap">
        <table class="tabel">
            <thead>
                <tr>
                    <th><?= e($idN) ?></th>
                    <th class="angka">Pokok</th>
                    <th class="angka">Bunga</th>
                    <th class="angka">Tenor</th>
                    <th class="angka">Angsuran ke-1</th>
                    <th class="angka">Sisa Angsuran</th>
                    <th>Status</th>
                    <th>Diajukan</th>
                    <th class="aksi-kolom">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($daftar as $k): ?>
                    <tr>
                        <td>
                            <strong><?= e($k['nama_lengkap']) ?></strong>
                            <div style="font-size:12px;color:var(--text-soft)">
                                <?= e($k['kode_nasabah']) ?> &middot; #<?= (int)$k['id_kredit'] ?>
                            </div>
                        </td>
                        <td class="angka"><?= rupiah($k['jumlah_pinjaman']) ?></td>
                        <td class="angka"><?= rtrim(rtrim((string)$k['bunga_persen'], '0'), '.') ?>%</td>
                        <td class="angka"><?= (int)$k['tenor_bulan'] ?> bln</td>
                        <td class="angka"><?= rupiah($k['angsuran_per_bulan']) ?></td>
                        <td class="angka"><?= (int)$k['sisa_angsuran'] ?> bulan</td>
                        <td>
                            <span class="badge <?= warna_status_kredit($k['status']) ?>">
                                <?= e(label_status_kredit($k['status'])) ?>
                            </span>
                        </td>
                        <td style="white-space:nowrap"><?= tanggal_id($k['tanggal_pengajuan']) ?></td>
                        <td class="aksi-kolom">
                            <?php if (in_array($k['status'], ['disetujui', 'aktif', 'lunas', 'macet'], true)): ?>
                                <a class="tombol-kecil" href="sp3k.php?id_kredit=<?= (int)$k['id_kredit'] ?>">
                                    SP3K
                                </a>
                            <?php else: ?>
                                <span style="color:var(--text-soft)">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tambahan = [];
    if ($cari !== '')   $tambahan['cari'] = $cari;
    if ($status !== 'semua') $tambahan['status'] = $status;
    tautan_paginasi($total, $perHalaman, $halaman, $tambahan);
    ?>
<?php endif; ?>

<?php layout_admin_tutup(); ?>
