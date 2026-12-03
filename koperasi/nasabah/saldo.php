<?php
/**
 * Saldo: rincian tiga saldo + mutasi tabungan
 * (setoran, penarikan, bunga tabungan).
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

layout_nasabah_buka('Saldo Tabungan', 'saldo');
?>

<?php if (!$rekening): ?>
    <div class="kosong">
        <strong>Rekening belum tersedia</strong>
        Rekening tabungan dibuat saat pendaftaran. Hubungi admin jika kolom ini kosong.
    </div>
<?php else: ?>

    <div class="kartu kartu-utama">
        <div class="stat-label">Saldo Tabungan Utama</div>
        <div class="stat-nilai"><?= rupiah($rekening['saldo']) ?></div>
        <div class="stat-ket">Rekening <?= e($rekening['nomor_rekening']) ?>
            &middot; dibuka <?= tanggal_id($rekening['dibuka_pada']) ?></div>
    </div>

    <div class="stat-grid" style="grid-template-columns:1fr 1fr">
        <div class="stat">
            <div class="stat-label">Simpanan Pokok</div>
            <div class="stat-nilai"><?= rupiah($rekening['simpanan_pokok']) ?></div>
            <div class="stat-ket">Modal awal keanggotaan</div>
        </div>
        <div class="stat">
            <div class="stat-label">Simpanan Wajib</div>
            <div class="stat-nilai"><?= rupiah($rekening['simpanan_wajib']) ?></div>
            <div class="stat-ket">Iuran bulanan</div>
        </div>
    </div>

    <div class="kartu">
        <h2>Mutasi Saldo Tabungan</h2>
        <p class="kartu-sub">Catatan setoran, penarikan, dan bunga tabungan.
           Simpanan pokok dan wajib tercantum di halaman Transaksi.</p>
        <?php
        $perHalaman = 15;
        $c = db()->prepare('SELECT COUNT(*) FROM transaksi_tabungan
             WHERE id_rekening = ? AND jenis IN ("setor","tarik","bagi_hasil","bunga_tabungan")');
        $c->execute([$rekening['id_rekening']]);
        $total = (int)$c->fetchColumn();

        [$offset, $halaman] = paginasi($total, $perHalaman);

        $mutasi = db()->prepare(
            'SELECT * FROM transaksi_tabungan
             WHERE id_rekening = ? AND jenis IN ("setor","tarik","bagi_hasil","bunga_tabungan")
             ORDER BY tanggal_transaksi DESC, id_transaksi DESC
             LIMIT ' . $perHalaman . ' OFFSET ' . $offset
        );
        $mutasi->execute([$rekening['id_rekening']]);
        $mutasi = $mutasi->fetchAll();

        $peta = [
            'setor'          => ['masuk',  'Setoran Tabungan',       'saldo'],
            'tarik'          => ['keluar', 'Penarikan Saldo',        'keluar'],
            'bagi_hasil'     => ['masuk',  'Bunga Tabungan (lama)',  'kas'],
            'bunga_tabungan' => ['masuk',  'Bunga Tabungan',         'kas'],
        ];
        ?>

        <?php if (!$mutasi): ?>
            <div class="kosong">
                <strong>Belum ada transaksi</strong>
                Mutasi muncul setelah ada setoran atau penarikan yang dicatat admin.
            </div>
        <?php else: ?>
            <div class="daftar">
                <?php foreach ($mutasi as $m): [$arah, $label, $ikonNama] = $peta[$m['jenis']]; ?>
                    <div class="baris-item">
                        <span class="baris-ikon <?= $arah === 'masuk' ? 'masuk' : 'keluar' ?>">
                            <?= ikon($ikonNama, 18) ?>
                        </span>
                        <span class="baris-isi">
                            <strong><?= e($label) ?></strong>
                            <small><?= tanggal_waktu_id($m['tanggal_transaksi']) ?></small>
                        </span>
                        <span class="baris-nominal <?= $arah === 'masuk' ? 'nominal-masuk' : 'nominal-keluar' ?>">
                            <?= ($arah === 'masuk' ? '+' : '-') . rupiah($m['nominal']) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php tautan_paginasi($total, $perHalaman, $halaman); ?>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php layout_nasabah_tutup('saldo'); ?>
