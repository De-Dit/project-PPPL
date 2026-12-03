<?php
/**
 * Tunggakan: angsuran belum lunas milik nasabah, dari view
 * v_tunggakan (termasuk denda otomatis). Tombol bayar membuka
 * halaman pembayaran bukti transfer.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$idNasabah = (int)db()->query(
    'SELECT id_nasabah FROM nasabah WHERE id_user = ' . (int)$_SESSION['id_user']
)->fetchColumn();

// Semua angsuran belum lunas dari kredit aktif/macet milik nasabah.
$angsuran = db()->prepare(
    'SELECT t.*, a.pokok, a.bunga, k.jumlah_pinjaman, k.tenor_bulan
     FROM v_tunggakan t
     JOIN angsuran a ON a.id_angsuran = t.id_angsuran
     JOIN kredit k ON k.id_kredit = t.id_kredit
     WHERE t.id_nasabah = ?
     ORDER BY t.jatuh_tempo ASC'
);
$angsuran->execute([$idNasabah]);
$angsuran = $angsuran->fetchAll();

$batasNotifikasi = max(1, (int)pengaturan('batas_notifikasi_hari'));

layout_nasabah_buka('Tunggakan', 'tunggakan');
?>

<?php if (!$angsuran): ?>
    <div class="kosong">
        <strong>Tidak ada tunggakan</strong>
        Semua angsuran Anda lunas, atau Anda belum memiliki pinjaman aktif.
    </div>
<?php else: ?>

    <?php
    $totalTunggakan = 0;
    $totalDenda     = 0;
    foreach ($angsuran as $a) {
        if ($a['status_tunggakan'] === 'terlambat') {
            $totalTunggakan += (float)$a['jumlah'];
            $totalDenda     += (float)$a['denda'];
        }
    }
    ?>

    <?php if ($totalTunggakan > 0): ?>
        <div class="stat stat-tekanan">
            <div class="stat-label">Total Tunggakan Terlambat</div>
            <div class="stat-nilai"><?= rupiah($totalTunggakan) ?></div>
            <div class="stat-ket">Termasuk denda <?= rupiah($totalDenda) ?>
                (<?= e(rtrim(rtrim((string)pengaturan('denda_persen_per_hari'), '0'), '.')) ?>%
                per hari dari jumlah angsuran)</div>
        </div>
    <?php endif; ?>

    <?php foreach ($angsuran as $a):
        $terlambat = $a['status_tunggakan'] === 'terlambat';
        $hampir    = !$terlambat
            && (strtotime($a['jatuh_tempo']) - time()) / 86400 <= $batasNotifikasi;
        // Cek bukti yang sedang menunggu verifikasi agar tidak dobel kirim.
        $c = db()->prepare('SELECT COUNT(*) FROM pembayaran
             WHERE id_angsuran = ? AND status = "menunggu"');
        $c->execute([(int)$a['id_angsuran']]);
        $menungguVerifikasi = (int)$c->fetchColumn() > 0;
        ?>

        <div class="kartu" <?= $terlambat ? 'style="border-color:var(--red)"' : '' ?>>
            <div style="display:flex;justify-content:space-between;gap:10px;align-items:start">
                <div>
                    <strong>Angsuran ke-<?= (int)$a['angsuran_ke'] ?></strong>
                    <div class="kartu-sub" style="margin:0">
                        Jatuh tempo <?= tanggal_id($a['jatuh_tempo']) ?>
                    </div>
                </div>
                <?php if ($terlambat): ?>
                    <span class="badge badge-merah">Terlambat <?= (int)$a['hari_terlambat'] ?> hari</span>
                <?php elseif ($hampir): ?>
                    <span class="badge badge-kuning">Segera jatuh tempo</span>
                <?php else: ?>
                    <span class="badge badge-biru">Belum jatuh tempo</span>
                <?php endif; ?>
            </div>

            <div class="saldo-row">
                <?php
                $pokokBaris = (float)$a['pokok'];
                $bungaBaris = (float)$a['bunga'];
                if ($pokokBaris <= 0 && $bungaBaris <= 0) {
                    $pokokBaris = (float)$a['jumlah'];
                }
                ?>
                <div class="saldo-sel">
                    <small>Pokok</small><b><?= rupiah($pokokBaris) ?></b>
                </div>
                <div class="saldo-sel">
                    <small>Bunga</small><b><?= $bungaBaris > 0 ? rupiah($bungaBaris) : '-' ?></b>
                </div>
                <div class="saldo-sel">
                    <small>Angsuran</small><b><?= rupiah($a['jumlah']) ?></b>
                </div>
                <?php if ((float)$a['denda'] > 0): ?>
                    <div class="saldo-sel">
                        <small>Denda</small><b style="color:var(--red)"><?= rupiah($a['denda']) ?></b>
                    </div>
                <?php endif; ?>
                <div class="saldo-sel">
                    <small>Total dibayar</small>
                    <b><?= rupiah((float)$a['jumlah'] + (float)$a['denda']) ?></b>
                </div>
            </div>

            <?php if ($menungguVerifikasi): ?>
                <div class="catatan catatan-suka">
                    Bukti pembayaran untuk angsuran ini sudah dikirim dan sedang
                    menunggu verifikasi admin (maksimal 1x24 jam).
                </div>
            <?php else: ?>
                <a class="btn btn-primary btn-block" style="margin-top:12px"
                   href="<?= BASE_URL ?>/nasabah/pembayaran.php?id_angsuran=<?= (int)$a['id_angsuran'] ?>">
                    Bayar Sekarang
                </a>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <p class="kartu-sub" style="text-align:center">
        Terkendala membayar? Sampaikan lewat
        <a href="<?= BASE_URL ?>/nasabah/pengajuan.php?jenis=kendala">lapor kendala</a>.
    </p>

<?php endif; ?>

<?php layout_nasabah_tutup('tunggakan'); ?>
