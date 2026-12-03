<?php
/**
 * Riwayat transaksi: semua jenis (tabungan + simpanan),
 * dengan filter jenis dan paginasi.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$idNasabah = (int)db()->query(
    'SELECT id_nasabah FROM nasabah WHERE id_user = ' . (int)$_SESSION['id_user']
)->fetchColumn();

$stmt = db()->prepare('SELECT * FROM rekening_tabungan WHERE id_nasabah = ?');
$stmt->execute([$idNasabah]);
$rekening = $stmt->fetch();

$jenisFilter = $_GET['jenis'] ?? 'semua';
$jenisSah    = ['setor', 'tarik', 'simpanan_wajib', 'simpanan_pokok', 'bagi_hasil', 'bunga_tabungan'];
if (!in_array($jenisFilter, $jenisSah, true)) {
    $jenisFilter = 'semua';
}

$petaJenis = [
    'setor'          => ['masuk',  'Setoran Tabungan',       'saldo'],
    'tarik'          => ['keluar', 'Penarikan Saldo',        'keluar'],
    'simpanan_wajib' => ['wajib',  'Simpanan Wajib',         'wajib'],
    'simpanan_pokok' => ['pokok',  'Simpanan Pokok',         'pokok'],
    'bagi_hasil'     => ['masuk',  'Bunga Tabungan (lama)',  'kas'],
    'bunga_tabungan' => ['masuk',  'Bunga Tabungan',         'kas'],
];

layout_nasabah_buka('Riwayat Transaksi', 'transaksi');
?>

<?php if (!$rekening): ?>
    <div class="kosong">
        <strong>Rekening belum tersedia</strong>
        Riwayat transaksi akan muncul setelah rekening Anda aktif.
    </div>
<?php else: ?>

    <form method="get" class="filter-bar" action="">
        <div class="form-group" style="flex:1">
            <label for="jenis">Saring jenis transaksi</label>
            <select id="jenis" name="jenis">
                <option value="semua" <?= $jenisFilter === 'semua' ? 'selected' : '' ?>>Semua jenis</option>
                <?php foreach ($petaJenis as $jenis => [, $label]): ?>
                    <option value="<?= $jenis ?>" <?= $jenisFilter === $jenis ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-outline">Tampilkan</button>
    </form>

    <?php
    $where  = 'id_rekening = ' . (int)$rekening['id_rekening'];
    $params = [];
    if ($jenisFilter !== 'semua') {
        $where .= ' AND jenis = ?';
        $params[] = $jenisFilter;
    }

    $perHalaman = 15;
    $c = db()->prepare("SELECT COUNT(*) FROM transaksi_tabungan WHERE $where");
    $c->execute($params);
    $total = (int)$c->fetchColumn();
    [$offset, $halaman] = paginasi($total, $perHalaman);

    $mutasi = db()->prepare(
        "SELECT * FROM transaksi_tabungan WHERE $where
         ORDER BY tanggal_transaksi DESC, id_transaksi DESC
         LIMIT $perHalaman OFFSET $offset"
    );
    $mutasi->execute($params);
    $mutasi = $mutasi->fetchAll();
    ?>

    <?php if (!$mutasi): ?>
        <div class="kosong">
            <strong>Belum ada transaksi</strong>
            <?= $jenisFilter !== 'semua'
                ? 'Tidak ada transaksi untuk jenis ini. Coba pilih "Semua jenis".'
                : 'Riwayat muncul setelah admin mencatat transaksi pertama Anda.' ?>
        </div>
    <?php else: ?>
        <div class="kartu">
            <div class="daftar">
                <?php foreach ($mutasi as $m): [$arah, $label, $ikonNama] = $petaJenis[$m['jenis']]; ?>
                    <div class="baris-item">
                        <span class="baris-ikon <?= $arah === 'masuk' ? 'masuk' : 'keluar' ?>">
                            <?= ikon($ikonNama, 18) ?>
                        </span>
                        <span class="baris-isi">
                            <strong><?= e($label) ?></strong>
                            <small><?= tanggal_waktu_id($m['tanggal_transaksi']) ?></small>
                            <?php if ($m['keterangan']): ?>
                                <small><?= e($m['keterangan']) ?></small>
                            <?php endif; ?>
                        </span>
                        <span class="baris-nominal <?= $arah === 'masuk' ? 'nominal-masuk' : 'nominal-keluar' ?>">
                            <?= ($arah === 'masuk' ? '+' : '-') . rupiah($m['nominal']) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php
            tautan_paginasi($total, $perHalaman, $halaman,
                $jenisFilter !== 'semua' ? ['jenis' => $jenisFilter] : []);
            ?>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php layout_nasabah_tutup('transaksi'); ?>
