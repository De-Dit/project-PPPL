<?php
/**
 * Dashboard admin: ringkasan kas, kredit, tunggakan, dan
 * antrean verifikasi yang menunggu tindakan.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db = db();

// Proses bunga tabungan periode yang sudah tutup (idempoten).
try {
    proses_bunga_tabungan_bulanan($db);
} catch (Throwable $ex) {
    // Jangan gagalkan dashboard bila proses bunga bermasalah.
}

// Ringkasan kas tabungan bulan berjalan.
$kas = $db->query(
    "SELECT
       COALESCE(SUM(CASE WHEN jenis IN ('setor','simpanan_wajib','simpanan_pokok','bagi_hasil','bunga_tabungan')
                         THEN nominal END), 0) AS masuk,
       COALESCE(SUM(CASE WHEN jenis = 'tarik' THEN nominal END), 0) AS keluar
     FROM transaksi_tabungan
     WHERE YEAR(tanggal_transaksi) = YEAR(NOW())
       AND MONTH(tanggal_transaksi) = MONTH(NOW())"
)->fetch();

$totalNasabah   = (int)$db->query('SELECT COUNT(*) FROM nasabah')->fetchColumn();
$rekeningAktif  = (int)$db->query('SELECT COUNT(*) FROM rekening_tabungan')->fetchColumn();
$portofolio     = (float)$db->query(
    "SELECT COALESCE(SUM(jumlah_pinjaman),0) FROM kredit WHERE status = 'aktif'"
)->fetchColumn();
$tunggakan      = (float)$db->query(
    'SELECT COALESCE(SUM(jumlah),0) FROM v_tunggakan WHERE status_tunggakan = "terlambat"'
)->fetchColumn();
$kasusTunggakan = (int)$db->query(
    'SELECT COUNT(*) FROM v_tunggakan WHERE status_tunggakan = "terlambat"'
)->fetchColumn();

// Antrean yang menunggu tindakan admin.
$kreditMenunggu = $db->query(
    "SELECT p.*, n.nama_lengkap, n.kode_nasabah
     FROM pengajuan p JOIN nasabah n ON n.id_nasabah = p.id_nasabah
     WHERE p.jenis = 'kredit' AND p.status = 'menunggu'
     ORDER BY p.id_pengajuan ASC LIMIT 5"
)->fetchAll();

$buktiMenunggu = $db->query(
    "SELECT p.*, a.angsuran_ke, a.jumlah, n.nama_lengkap
     FROM pembayaran p
     JOIN angsuran a ON a.id_angsuran = p.id_angsuran
     JOIN kredit k   ON k.id_kredit = a.id_kredit
     JOIN nasabah n  ON n.id_nasabah = k.id_nasabah
     WHERE p.status = 'menunggu' AND a.status = 'belum_lunas'
     ORDER BY p.id_pembayaran ASC LIMIT 5"
)->fetchAll();

// Transaksi terakhir yang dicatat.
$transaksiTerakhir = $db->query(
    "SELECT t.*, n.nama_lengkap
     FROM transaksi_tabungan t
     JOIN rekening_tabungan r ON r.id_rekening = t.id_rekening
     JOIN nasabah n ON n.id_nasabah = r.id_nasabah
     ORDER BY t.tanggal_transaksi DESC, t.id_transaksi DESC LIMIT 5"
)->fetchAll();

$jenisLabel = [
    'setor'          => ['masuk',  'Setoran Tabungan'],
    'tarik'          => ['keluar', 'Penarikan Saldo'],
    'simpanan_wajib' => ['masuk',  'Simpanan Wajib'],
    'simpanan_pokok' => ['masuk',  'Simpanan Pokok'],
    'bagi_hasil'     => ['masuk',  'Bunga Tabungan (data lama)'],
    'bunga_tabungan' => ['masuk',  'Bunga Tabungan'],
];

layout_admin_buka('Dashboard', 'dashboard');
?>

<div class="stat-grid" style="grid-template-columns:repeat(auto-fit,minmax(210px,1fr))">
    <div class="stat">
        <div class="stat-label"><?= e(istilah('nasabah')) ?> Terdaftar</div>
        <div class="stat-nilai"><?= $totalNasabah ?></div>
        <div class="stat-ket"><?= $rekeningAktif ?> rekening tabungan</div>
    </div>
    <div class="stat">
        <div class="stat-label">Kas Masuk Bulan Ini</div>
        <div class="stat-nilai" style="color:var(--green)"><?= rupiah($kas['masuk']) ?></div>
        <div class="stat-ket">Setoran, simpanan, dan bunga tabungan</div>
    </div>
    <div class="stat">
        <div class="stat-label">Kas Keluar Bulan Ini</div>
        <div class="stat-nilai" style="color:var(--red)"><?= rupiah($kas['keluar']) ?></div>
        <div class="stat-ket">Penarikan tabungan</div>
    </div>
    <div class="stat">
        <div class="stat-label">Portofolio Kredit Aktif</div>
        <div class="stat-nilai"><?= rupiah($portofolio) ?></div>
        <div class="stat-ket">Total pokok yang sedang berjalan</div>
    </div>
    <div class="stat <?= $kasusTunggakan > 0 ? 'stat-tekanan' : '' ?>">
        <div class="stat-label">Tunggakan Terlambat</div>
        <div class="stat-nilai"><?= rupiah($tunggakan) ?></div>
        <div class="stat-ket"><?= $kasusTunggakan ?> angsuran lewat jatuh tempo</div>
    </div>
</div>

<div class="kartu">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <h2 style="margin:0">Verifikasi Pengajuan Kredit</h2>
        <a class="tombol-kecil" href="<?= BASE_URL ?>/admin/verifikasi_kredit.php">Buka semua</a>
    </div>
    <?php if (!$kreditMenunggu): ?>
        <div class="kosong">
            <strong>Tidak ada pengajuan menunggu</strong>
            Pengajuan pinjaman baru dari <?= e(istilah('nasabah')) ?> akan muncul di sini.
        </div>
    <?php else: ?>
        <div class="tabel-wrap" style="margin-top:12px">
            <table class="tabel">
                <thead>
                    <tr>
                        <th><?= e(istilah('nasabah')) ?></th>
                        <th>Pengajuan</th>
                        <th class="aksi-kolom">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kreditMenunggu as $p): ?>
                        <tr>
                            <td>
                                <strong><?= e($p['nama_lengkap']) ?></strong>
                                <div style="font-size:12px;color:var(--text-soft)">
                                    <?= e($p['kode_nasabah']) ?>
                                </div>
                            </td>
                            <td>
                                <strong><?= e($p['judul']) ?></strong>
                                <div style="font-size:12px;color:var(--text-soft)">
                                    <?= e(mb_strimwidth($p['isi'], 0, 60, '...')) ?>
                                </div>
                            </td>
                            <td class="aksi-kolom">
                                <a class="tombol-kecil utama"
                                   href="<?= BASE_URL ?>/admin/verifikasi_kredit.php#k<?= (int)$p['id_pengajuan'] ?>">
                                    Verifikasi
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="kartu">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <h2 style="margin:0">Bukti Pembayaran Menunggu</h2>
        <a class="tombol-kecil" href="<?= BASE_URL ?>/admin/verifikasi_bukti.php">Buka semua</a>
    </div>
    <?php if (!$buktiMenunggu): ?>
        <div class="kosong">
            <strong>Tidak ada bukti menunggu</strong>
            Bukti transfer dari <?= e(istilah('nasabah')) ?> akan muncul di sini.
        </div>
    <?php else: ?>
        <div class="tabel-wrap" style="margin-top:12px">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Pengirim</th>
                        <th>Angsuran</th>
                        <th class="angka">Nominal</th>
                        <th class="aksi-kolom">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($buktiMenunggu as $p): ?>
                        <tr>
                            <td>
                                <strong><?= e($p['nama_lengkap']) ?></strong>
                                <div style="font-size:12px;color:var(--text-soft)">
                                    <?= $p['metode'] === 'tunai' ? 'Tunai' : 'Transfer' ?>
                                </div>
                            </td>
                            <td>Angsuran ke-<?= (int)$p['angsuran_ke'] ?></td>
                            <td class="angka">
                                <?= rupiah((float)$p['nominal'] > 0 ? $p['nominal'] : $p['jumlah']) ?>
                            </td>
                            <td class="aksi-kolom">
                                <a class="tombol-kecil utama"
                                   href="<?= BASE_URL ?>/admin/verifikasi_bukti.php#p<?= (int)$p['id_pembayaran'] ?>">
                                    Periksa
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="kartu">
    <h2>Transaksi Terakhir</h2>
    <?php if (!$transaksiTerakhir): ?>
        <div class="kosong">
            <strong>Belum ada transaksi</strong>
            Catat transaksi pertama di menu Data Transaksi.
        </div>
    <?php else: ?>
        <div class="daftar">
            <?php foreach ($transaksiTerakhir as $t): [$arah, $label] = $jenisLabel[$t['jenis']]; ?>
                <div class="baris-item">
                    <span class="baris-ikon <?= $arah === 'keluar' ? 'keluar' : 'masuk' ?>">
                        <?= ikon('kas', 18) ?>
                    </span>
                    <span class="baris-isi">
                        <strong><?= e($label) ?> &middot; <?= e($t['nama_lengkap']) ?></strong>
                        <small><?= tanggal_waktu_id($t['tanggal_transaksi']) ?></small>
                    </span>
                    <span class="baris-nominal <?= $arah === 'keluar' ? 'nominal-keluar' : 'nominal-masuk' ?>">
                        <?= ($arah === 'keluar' ? '-' : '+') . rupiah($t['nominal']) ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
        <p style="text-align:center;margin:10px 0 0">
            <a href="<?= BASE_URL ?>/admin/transaksi.php">Buka jurnal transaksi</a>
        </p>
    <?php endif; ?>
</div>

<?php layout_admin_tutup(); ?>
