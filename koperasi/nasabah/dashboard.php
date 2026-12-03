<?php
/**
 * Beranda nasabah: ringkasan tiga saldo, pemasukan/pengeluaran
 * bulan ini, mutasi terakhir, dan layanan cepat.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$idNasabah = (int)db()->query(
    'SELECT id_nasabah FROM nasabah WHERE id_user = ' . (int)$_SESSION['id_user']
)->fetchColumn();

// Rekening + tiga saldo.
$stmt = db()->prepare('SELECT * FROM rekening_tabungan WHERE id_nasabah = ?');
$stmt->execute([$idNasabah]);
$rekening = $stmt->fetch();

// Pemasukan / pengeluaran tabungan bulan berjalan.
$arus = db()->prepare(
    "SELECT
       COALESCE(SUM(CASE WHEN jenis IN ('setor','bagi_hasil','bunga_tabungan') THEN nominal END), 0) AS masuk,
       COALESCE(SUM(CASE WHEN jenis = 'tarik' THEN nominal END), 0)                 AS keluar
     FROM transaksi_tabungan
     WHERE id_rekening = ? AND YEAR(tanggal_transaksi) = YEAR(NOW())
       AND MONTH(tanggal_transaksi) = MONTH(NOW())"
);
$arus->execute([$rekening['id_rekening'] ?? 0]);
$arus = $arus->fetch();

// Mutasi terakhir (lima catatan).
$mutasi = db()->prepare(
    'SELECT * FROM transaksi_tabungan WHERE id_rekening = ?
     ORDER BY tanggal_transaksi DESC, id_transaksi DESC LIMIT 5'
);
$mutasi->execute([$rekening['id_rekening'] ?? 0]);
$mutasi = $mutasi->fetchAll();

// Kredit aktif terakhir (jika ada).
$kredit = db()->prepare(
    "SELECT k.*, (SELECT COUNT(*) FROM angsuran a
                  WHERE a.id_kredit = k.id_kredit AND a.status = 'belum_lunas') AS sisa_angsuran
     FROM kredit k WHERE k.id_nasabah = ? AND k.status = 'aktif'
     ORDER BY k.id_kredit DESC LIMIT 1"
);
$kredit->execute([$idNasabah]);
$kredit = $kredit->fetch();

$jenisIkon = [
    'setor'          => ['masuk',  'Saldo Masuk (Setoran)',  'saldo'],
    'tarik'          => ['keluar', 'Penarikan Saldo',        'keluar'],
    'simpanan_wajib' => ['wajib',  'Simpanan Wajib',         'wajib'],
    'simpanan_pokok' => ['pokok',  'Simpanan Pokok',         'pokok'],
    'bagi_hasil'     => ['masuk',  'Bunga Tabungan (lama)',  'kas'],
    'bunga_tabungan' => ['masuk',  'Bunga Tabungan',         'kas'],
];

layout_nasabah_buka('Beranda', 'beranda');
?>

<p class="kartu-sub">Selamat datang, <?= e($_SESSION['username']) ?>.
   Berikut ringkasan tabungan Anda.</p>

<?php if (!$rekening): ?>
    <div class="kosong">
        <strong>Rekening belum tersedia</strong>
        Rekening tabungan dibuat saat pendaftaran. Hubungi admin jika kolom ini kosong.
    </div>
<?php else: ?>

    <div class="kartu kartu-utama">
        <div class="stat-label">Saldo Tabungan</div>
        <div class="stat-nilai"><?= rupiah($rekening['saldo']) ?></div>
        <div class="stat-ket">Rekening <?= e($rekening['nomor_rekening']) ?></div>
        <div class="saldo-row">
            <div class="saldo-sel" style="background:rgba(255,255,255,.14)">
                <small style="color:#D9E0FA">Simpanan Pokok</small>
                <b style="color:#fff"><?= rupiah($rekening['simpanan_pokok']) ?></b>
            </div>
            <div class="saldo-sel" style="background:rgba(255,255,255,.14)">
                <small style="color:#D9E0FA">Simpanan Wajib</small>
                <b style="color:#fff"><?= rupiah($rekening['simpanan_wajib']) ?></b>
            </div>
        </div>
    </div>

    <div class="stat-grid" style="grid-template-columns:1fr 1fr">
        <div class="stat">
            <div class="stat-label">Masuk Bulan Ini</div>
            <div class="stat-nilai" style="color:var(--green)"><?= rupiah($arus['masuk']) ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">Keluar Bulan Ini</div>
            <div class="stat-nilai" style="color:var(--red)"><?= rupiah($arus['keluar']) ?></div>
        </div>
    </div>

    <?php if ($kredit): ?>
        <div class="kartu">
            <h2>Pinjaman Aktif</h2>
            <p class="kartu-sub">Angsuran bulan pertama <?= rupiah($kredit['angsuran_per_bulan']) ?>,
               menurun tiap bulan mengikuti sisa pokok. Masih ada
               <strong><?= (int)$kredit['sisa_angsuran'] ?></strong> angsuran belum lunas.</p>
            <a class="btn btn-outline btn-block" href="<?= BASE_URL ?>/nasabah/kredit.php">
                Lihat Jadwal Angsuran
            </a>
        </div>
    <?php endif; ?>

    <div class="kartu">
        <h2>Mutasi Terakhir</h2>
        <?php if (!$mutasi): ?>
            <div class="kosong">
                <strong>Belum ada transaksi</strong>
                Mutasi akan muncul setelah admin mencatat setoran atau penarikan pertama Anda.
            </div>
        <?php else: ?>
            <div class="daftar">
                <?php foreach ($mutasi as $m): [$arah, $label, $ikonNama] = $jenisIkon[$m['jenis']]; ?>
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
        <?php endif; ?>
        <p style="text-align:center;margin:12px 0 0">
            <a href="<?= BASE_URL ?>/nasabah/riwayat.php">Lihat semua mutasi transaksi</a>
        </p>
    </div>

<?php endif; ?>

<div class="kartu">
    <h2>Layanan <?= e(istilah('nasabah')) ?></h2>
    <div class="stat-grid" style="grid-template-columns:1fr 1fr;margin-bottom:0">
        <a class="btn btn-outline" href="<?= BASE_URL ?>/nasabah/pengajuan.php?jenis=kredit">
            Ajukan Pinjaman
        </a>
        <a class="btn btn-outline" href="<?= BASE_URL ?>/nasabah/tunggakan.php">Cek Tunggakan</a>
        <a class="btn btn-outline" href="<?= BASE_URL ?>/nasabah/riwayat.php">Riwayat Transaksi</a>
        <a class="btn btn-outline" href="<?= BASE_URL ?>/nasabah/pengajuan.php?jenis=kendala">
            Lapor Kendala
        </a>
    </div>
</div>

<?php layout_nasabah_tutup('beranda'); ?>
