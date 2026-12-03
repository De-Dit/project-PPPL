<?php
/**
 * Dokumen Persyaratan: kelengkapan KTP, KK, dan jaminan per anggota.
 * Admin hanya memeriksa unggahan; berkas asli tetap di kantor.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db   = db();
$idN  = istilah('nasabah');
$cari = trim($_GET['cari'] ?? '');
$statusFilter = $_GET['status'] ?? 'semua';
if (!in_array($statusFilter, ['semua', 'lengkap', 'sebagian', 'belum'], true)) {
    $statusFilter = 'semua';
}

$labelDokumen = [
    'ktp'     => 'KTP',
    'kk'      => 'Kartu Keluarga',
    'jaminan' => 'Jaminan',
];

$where  = '1';
$params = [];
if ($cari !== '') {
    $where = '(n.nama_lengkap LIKE ? OR n.kode_nasabah LIKE ? OR n.nik LIKE ?)';
    $params = array_fill(0, 3, "%$cari%");
}

$stmt = $db->prepare(
    "SELECT n.id_nasabah, n.kode_nasabah, n.nama_lengkap, n.nik, n.no_telepon,
            u.status AS status_user,
            (SELECT COUNT(*) FROM kredit k WHERE k.id_nasabah = n.id_nasabah
               AND k.status IN ('aktif','macet')) AS kredit_jalan
     FROM nasabah n
     JOIN users u ON u.id_user = n.id_user
     WHERE $where
     ORDER BY n.nama_lengkap ASC"
);
$stmt->execute($params);
$semuaAnggota = $stmt->fetchAll();

$petaDokumen = [];
foreach ($db->query('SELECT * FROM dokumen_nasabah ORDER BY jenis ASC')->fetchAll() as $d) {
    $petaDokumen[(int)$d['id_nasabah']][$d['jenis']] = $d;
}

$ringkasan = ['lengkap' => 0, 'sebagian' => 0, 'belum' => 0];
foreach ($semuaAnggota as $n) {
    $jumlah = dokumen_terisi($petaDokumen[(int)$n['id_nasabah']] ?? []);
    if ($jumlah === 3) {
        $ringkasan['lengkap']++;
    } elseif ($jumlah > 0) {
        $ringkasan['sebagian']++;
    } else {
        $ringkasan['belum']++;
    }
}

$daftar = array_values(array_filter($semuaAnggota, function (array $n) use ($petaDokumen, $statusFilter): bool {
    if ($statusFilter === 'semua') {
        return true;
    }
    $jumlah = dokumen_terisi($petaDokumen[(int)$n['id_nasabah']] ?? []);
    if ($statusFilter === 'lengkap') {
        return $jumlah === 3;
    }
    if ($statusFilter === 'sebagian') {
        return $jumlah > 0 && $jumlah < 3;
    }
    return $jumlah === 0;
}));

layout_admin_buka('Dokumen ' . $idN, 'dokumen');
?>

<div class="stat-grid">
    <div class="stat">
        <div class="stat-label">Dokumen Lengkap</div>
        <div class="stat-nilai" style="color:var(--green)"><?= $ringkasan['lengkap'] ?></div>
        <div class="stat-ket">KTP, KK, dan jaminan sudah diunggah</div>
    </div>
    <div class="stat">
        <div class="stat-label">Belum Lengkap</div>
        <div class="stat-nilai" style="color:#8A5A14"><?= $ringkasan['sebagian'] ?></div>
        <div class="stat-ket">Sudah ada sebagian dokumen</div>
    </div>
    <div class="stat">
        <div class="stat-label">Belum Unggah</div>
        <div class="stat-nilai" style="color:var(--red)"><?= $ringkasan['belum'] ?></div>
        <div class="stat-ket">Belum ada dokumen yang masuk</div>
    </div>
</div>

<div class="catatan">
    Berkas asli KTP, KK, dan jaminan tetap dibawa ke kantor koperasi. Halaman ini
    hanya menampilkan salinan digital yang diunggah anggota. Format JPG, PNG,
    atau PDF, maksimal 5 MB per berkas.
</div>

<div class="filter-bar">
    <form method="get" style="display:flex;gap:10px;flex:1;align-items:end;flex-wrap:wrap">
        <div class="form-group" style="flex:1;min-width:180px">
            <label for="cari">Cari nama, kode, atau NIK</label>
            <input type="text" id="cari" name="cari" value="<?= e($cari) ?>">
        </div>
        <div class="form-group" style="min-width:170px">
            <label for="status">Kelengkapan</label>
            <select id="status" name="status">
                <option value="semua" <?= $statusFilter === 'semua' ? 'selected' : '' ?>>Semua</option>
                <option value="lengkap" <?= $statusFilter === 'lengkap' ? 'selected' : '' ?>>Lengkap</option>
                <option value="sebagian" <?= $statusFilter === 'sebagian' ? 'selected' : '' ?>>Belum lengkap</option>
                <option value="belum" <?= $statusFilter === 'belum' ? 'selected' : '' ?>>Belum unggah</option>
            </select>
        </div>
        <button type="submit" class="btn btn-outline"><?= ikon('cari', 18) ?> Cari</button>
    </form>
</div>

<?php if (!$daftar): ?>
    <div class="kosong">
        <strong>Tidak ada data dokumen</strong>
        <?= $cari !== '' || $statusFilter !== 'semua'
            ? 'Tidak ada anggota yang cocok dengan filter. Ubah kata pencarian atau kelengkapan.'
            : 'Belum ada anggota terdaftar.' ?>
    </div>
<?php else: ?>
    <div class="tabel-wrap">
        <table class="tabel">
            <thead>
                <tr>
                    <th><?= e($idN) ?></th>
                    <?php foreach ($labelDokumen as $label): ?>
                        <th><?= e($label) ?></th>
                    <?php endforeach; ?>
                    <th>Kelengkapan</th>
                    <th class="aksi-kolom">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($daftar as $n):
                    $idNasabah = (int)$n['id_nasabah'];
                    $dokumen   = $petaDokumen[$idNasabah] ?? [];
                    $jumlah    = dokumen_terisi($dokumen);
                    ?>
                    <tr>
                        <td>
                            <strong><?= e($n['nama_lengkap']) ?></strong>
                            <div style="font-size:12px;color:var(--text-soft)">
                                <?= e($n['kode_nasabah']) ?> &middot; <?= e($n['nik']) ?>
                                <?php if ((int)$n['kredit_jalan'] > 0): ?>
                                    &middot; <?= (int)$n['kredit_jalan'] ?> kredit jalan
                                <?php endif; ?>
                            </div>
                        </td>
                        <?php foreach ($labelDokumen as $jenis => $label): ?>
                            <td>
                                <?php if (!empty($dokumen[$jenis]) && dokumen_file_ada($dokumen[$jenis])): ?>
                                    <a href="<?= BASE_URL ?>/uploads/dokumen/<?= e(basename($dokumen[$jenis]['nama_file'])) ?>"
                                       target="_blank" rel="noopener">Lihat</a>
                                    <div style="font-size:12px;color:var(--text-soft);white-space:nowrap">
                                        <?= tanggal_id($dokumen[$jenis]['diperbarui_pada']) ?>
                                    </div>
                                    <?php if ($jenis === 'jaminan' && $dokumen[$jenis]['keterangan']): ?>
                                        <div style="font-size:12px;color:var(--text-soft);max-width:180px">
                                            <?= e($dokumen[$jenis]['keterangan']) ?>
                                        </div>
                                    <?php endif; ?>
                                <?php elseif (!empty($dokumen[$jenis])): ?>
                                    <span class="badge badge-merah">Berkas hilang</span>
                                <?php else: ?>
                                    <span class="badge badge-kuning">Belum</span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                        <td>
                            <span class="badge <?= $jumlah === 3 ? 'badge-hijau'
                                : ($jumlah > 0 ? 'badge-kuning' : 'badge-merah') ?>">
                                <?= $jumlah ?>/3
                            </span>
                        </td>
                        <td class="aksi-kolom">
                            <a class="tombol-kecil utama" href="dokumen_kelola.php?id=<?= $idNasabah ?>">Kelola</a>
                            <a class="tombol-kecil" href="nasabah.php?id=<?= $idNasabah ?>">Data</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php layout_admin_tutup(); ?>
