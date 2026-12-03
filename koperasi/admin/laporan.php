<?php
/**
 * Laporan: kas harian, arus kas, neraca, rekap simpanan anggota,
 * jurnal transaksi, dan jadwal angsuran. Semua laporan bisa
 * dicetak (Print / Save as PDF) dan diunduh CSV.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db  = db();
$idN = istilah('nasabah');

$labelJenis = [
    'setor'          => 'Setoran Tabungan',
    'tarik'          => 'Penarikan Saldo',
    'simpanan_wajib' => 'Simpanan Wajib',
    'simpanan_pokok' => 'Simpanan Pokok',
    'bagi_hasil'     => 'Bunga Tabungan (data lama)',
    'bunga_tabungan' => 'Bunga Tabungan',
];

$labelKategori = [
    'transaksi_tabungan'   => 'Transaksi Tabungan',
    'pembayaran_angsuran'  => 'Pembayaran Angsuran',
    'pencairan_kredit'     => 'Pencairan Pinjaman',
    'bunga_tabungan'       => 'Bunga Tabungan',
    'biaya_admin'          => 'Biaya Administrasi',
];

$jenis = $_GET['jenis'] ?? 'kas_harian';
if ($jenis === 'tabungan') {
    $jenis = 'simpanan';
}
if (!in_array($jenis, ['kas_harian', 'arus_kas', 'neraca', 'simpanan', 'transaksi', 'kredit'], true)) {
    $jenis = 'kas_harian';
}

$bulan = (int)($_GET['bulan'] ?? date('n'));
$tahun = (int)($_GET['tahun'] ?? date('Y'));
if ($bulan < 1 || $bulan > 12) {
    $bulan = (int)date('n');
}
if ($tahun < 2015 || $tahun > (int)date('Y') + 1) {
    $tahun = (int)date('Y');
}

$tanggal = $_GET['tanggal'] ?? date('Y-m-d');
$dt = DateTime::createFromFormat('Y-m-d', $tanggal);
if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
    $tanggal = date('Y-m-d');
}
if ($tanggal > date('Y-m-d')) {
    $tanggal = date('Y-m-d');
}

$namaBulan = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

$labelKas = function (array $j) use ($labelJenis, $labelKategori): string {
    if ($j['kategori'] === 'transaksi_tabungan' && !empty($j['jenis_tabungan'])) {
        return $labelJenis[$j['jenis_tabungan']] ?? 'Transaksi Tabungan';
    }
    return $labelKategori[$j['kategori']]
        ?? ucwords(str_replace('_', ' ', (string)$j['kategori']));
};

$baris       = [];
$masuk       = 0.0;
$keluar      = 0.0;
$judulLaporan = '';
$csvNama      = '';
$jurnalHarian = [];
$saldoAwal    = 0.0;
$saldoAkhir   = 0.0;
$arusMasuk    = [];
$arusKeluar   = [];
$neraca       = [];
$totalSimpanan = 0.0;

/* ---------- Siapkan data sesuai jenis laporan ---------- */

if ($jenis === 'kas_harian') {
    $stmt = $db->prepare(
        'SELECT COALESCE(SUM(CASE WHEN jenis = "masuk" THEN nominal ELSE -nominal END), 0)
         FROM jurnal_kas WHERE sifat = "kas" AND tanggal < ?'
    );
    $stmt->execute([$tanggal]);
    $saldoAwal = (float)$stmt->fetchColumn();

    $stmt = $db->prepare(
        "SELECT j.*, t.jenis AS jenis_tabungan
         FROM jurnal_kas j
         LEFT JOIN transaksi_tabungan t
           ON j.referensi_tabel = 'transaksi_tabungan'
          AND t.id_transaksi = j.referensi_id
         WHERE j.sifat = 'kas' AND j.tanggal = ?
         ORDER BY j.id_jurnal ASC"
    );
    $stmt->execute([$tanggal]);
    $jurnalHarian = $stmt->fetchAll();

    foreach ($jurnalHarian as $j) {
        if ($j['jenis'] === 'masuk') {
            $masuk += (float)$j['nominal'];
        } else {
            $keluar += (float)$j['nominal'];
        }
    }
    $saldoAkhir = $saldoAwal + $masuk - $keluar;

    $judulLaporan = 'Laporan Kas Harian ' . tanggal_id($tanggal);
    $csvNama      = 'kas-harian-' . $tanggal;
} elseif ($jenis === 'arus_kas') {
    $mulai   = sprintf('%04d-%02d-01', $tahun, $bulan);
    $selesai = date('Y-m-t', strtotime($mulai));

    $stmt = $db->prepare(
        'SELECT COALESCE(SUM(CASE WHEN jenis = "masuk" THEN nominal ELSE -nominal END), 0)
         FROM jurnal_kas WHERE sifat = "kas" AND tanggal < ?'
    );
    $stmt->execute([$mulai]);
    $saldoAwal = (float)$stmt->fetchColumn();

    $stmt = $db->prepare(
        "SELECT j.kategori, j.jenis, t.jenis AS jenis_tabungan,
                SUM(j.nominal) AS total, COUNT(*) AS jumlah
         FROM jurnal_kas j
         LEFT JOIN transaksi_tabungan t
           ON j.referensi_tabel = 'transaksi_tabungan'
          AND t.id_transaksi = j.referensi_id
         WHERE j.sifat = 'kas' AND j.tanggal BETWEEN ? AND ?
         GROUP BY j.kategori, j.jenis, t.jenis
         ORDER BY j.jenis ASC, j.kategori ASC"
    );
    $stmt->execute([$mulai, $selesai]);

    $kelompokMasuk  = [];
    $kelompokKeluar = [];
    foreach ($stmt->fetchAll() as $a) {
        $label = $labelKas($a);
        if ($a['jenis'] === 'masuk') {
            $kelompokMasuk[$label] ??= ['total' => 0.0, 'jumlah' => 0];
            $kelompokMasuk[$label]['total'] += (float)$a['total'];
            $kelompokMasuk[$label]['jumlah'] += (int)$a['jumlah'];
            $masuk += (float)$a['total'];
        } else {
            $kelompokKeluar[$label] ??= ['total' => 0.0, 'jumlah' => 0];
            $kelompokKeluar[$label]['total'] += (float)$a['total'];
            $kelompokKeluar[$label]['jumlah'] += (int)$a['jumlah'];
            $keluar += (float)$a['total'];
        }
    }

    $urutMasuk  = ['Pembayaran Angsuran', 'Setoran Tabungan', 'Simpanan Pokok', 'Simpanan Wajib'];
    $urutKeluar = ['Pencairan Pinjaman', 'Penarikan Saldo', 'Penarikan Tabungan'];
    $susun = function (array $sumber, array $urut): array {
        $hasil = [];
        foreach ($urut as $label) {
            if (!empty($sumber[$label])) {
                $hasil[$label] = $sumber[$label];
                unset($sumber[$label]);
            }
        }
        foreach ($sumber as $label => $nilai) {
            $hasil[$label] = $nilai;
        }
        return $hasil;
    };
    $arusMasuk  = $susun($kelompokMasuk, $urutMasuk);
    $arusKeluar = $susun($kelompokKeluar, $urutKeluar);
    $saldoAkhir = $saldoAwal + $masuk - $keluar;

    $judulLaporan = "Laporan Arus Kas {$namaBulan[$bulan]} $tahun";
    $csvNama      = "arus-kas-{$tahun}-" . str_pad((string)$bulan, 2, '0', STR_PAD_LEFT);
} elseif ($jenis === 'neraca') {
    $kas = (float)$db->query(
        "SELECT COALESCE(SUM(CASE WHEN jenis = 'masuk' THEN nominal ELSE -nominal END), 0)
         FROM jurnal_kas WHERE sifat = 'kas'"
    )->fetchColumn();

    $piutang = (float)$db->query(
        "SELECT COALESCE(SUM(CASE WHEN a.pokok > 0 THEN a.pokok ELSE a.jumlah END), 0)
         FROM angsuran a
         JOIN kredit k ON k.id_kredit = a.id_kredit
         WHERE a.status = 'belum_lunas' AND k.status IN ('aktif','macet')"
    )->fetchColumn();

    $simpananTabungan = (float)$db->query(
        'SELECT COALESCE(SUM(saldo), 0) FROM rekening_tabungan'
    )->fetchColumn();
    $simpananPokok = (float)$db->query(
        'SELECT COALESCE(SUM(simpanan_pokok), 0) FROM rekening_tabungan'
    )->fetchColumn();
    $simpananWajib = (float)$db->query(
        'SELECT COALESCE(SUM(simpanan_wajib), 0) FROM rekening_tabungan'
    )->fetchColumn();

    $totalAset      = $kas + $piutang;
    $totalKewajiban = $simpananTabungan;
    $shu            = $totalAset - $totalKewajiban - $simpananPokok - $simpananWajib;
    $totalEkuitas   = $simpananPokok + $simpananWajib + $shu;

    $neraca = [
        'kas'                => $kas,
        'piutang'            => $piutang,
        'total_aset'         => $totalAset,
        'simpanan_tabungan'  => $simpananTabungan,
        'total_kewajiban'    => $totalKewajiban,
        'simpanan_pokok'     => $simpananPokok,
        'simpanan_wajib'     => $simpananWajib,
        'shu'                => $shu,
        'total_ekuitas'      => $totalEkuitas,
        'total_pasiva'       => $totalKewajiban + $totalEkuitas,
    ];

    $judulLaporan = 'Neraca per ' . tanggal_id(date('Y-m-d'));
    $csvNama      = 'neraca-' . date('Ymd');
} elseif ($jenis === 'simpanan') {
    $baris = $db->query(
        "SELECT r.*, n.nama_lengkap, n.kode_nasabah, u.status AS status_user,
                (SELECT MAX(t.tanggal_transaksi) FROM transaksi_tabungan t
                  WHERE t.id_rekening = r.id_rekening) AS transaksi_terakhir
         FROM rekening_tabungan r
         JOIN nasabah n ON n.id_nasabah = r.id_nasabah
         JOIN users u ON u.id_user = n.id_user
         ORDER BY n.nama_lengkap ASC"
    )->fetchAll();

    foreach ($baris as $b) {
        $totalSimpanan += (float)$b['saldo']
            + (float)$b['simpanan_pokok'] + (float)$b['simpanan_wajib'];
    }

    $judulLaporan = 'Rekap Simpanan Anggota per ' . tanggal_id(date('Y-m-d'));
    $csvNama      = 'rekap-simpanan-' . date('Ymd');
} elseif ($jenis === 'transaksi') {
    $stmt = $db->prepare(
        "SELECT t.*, n.nama_lengkap, n.kode_nasabah, r.nomor_rekening
         FROM transaksi_tabungan t
         JOIN rekening_tabungan r ON r.id_rekening = t.id_rekening
         JOIN nasabah n ON n.id_nasabah = r.id_nasabah
         WHERE YEAR(t.tanggal_transaksi) = ? AND MONTH(t.tanggal_transaksi) = ?
         ORDER BY t.tanggal_transaksi ASC, t.id_transaksi ASC"
    );
    $stmt->execute([$tahun, $bulan]);
    $baris = $stmt->fetchAll();

    foreach ($baris as $b) {
        if ($b['jenis'] === 'tarik') {
            $keluar += (float)$b['nominal'];
        } else {
            $masuk += (float)$b['nominal'];
        }
    }
    $judulLaporan = "Jurnal Transaksi {$namaBulan[$bulan]} $tahun";
    $csvNama      = "jurnal-transaksi-{$tahun}-" . str_pad((string)$bulan, 2, '0', STR_PAD_LEFT);
} else {
    $stmt = $db->prepare(
        "SELECT a.*, k.jumlah_pinjaman, k.status AS status_kredit,
                n.nama_lengkap, n.kode_nasabah,
                COALESCE(t.status_tunggakan, 'tidak_ada') AS status_tunggakan
         FROM angsuran a
         JOIN kredit k  ON k.id_kredit = a.id_kredit
         JOIN nasabah n ON n.id_nasabah = k.id_nasabah
         LEFT JOIN v_tunggakan t ON t.id_angsuran = a.id_angsuran
         WHERE YEAR(a.jatuh_tempo) = ? AND MONTH(a.jatuh_tempo) = ?
           AND k.status IN ('aktif','macet')
         ORDER BY a.jatuh_tempo ASC"
    );
    $stmt->execute([$tahun, $bulan]);
    $baris = $stmt->fetchAll();

    $judulLaporan = "Jadwal Angsuran {$namaBulan[$bulan]} $tahun";
    $csvNama      = "angsuran-{$tahun}-" . str_pad((string)$bulan, 2, '0', STR_PAD_LEFT);
}

$queryLaporan = ['jenis' => $jenis];
if ($jenis === 'kas_harian') {
    $queryLaporan['tanggal'] = $tanggal;
} elseif (in_array($jenis, ['arus_kas', 'transaksi', 'kredit'], true)) {
    $queryLaporan['bulan'] = $bulan;
    $queryLaporan['tahun'] = $tahun;
}

/* ---------- Ekspor CSV ---------- */

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $csvNama . '.csv"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8

    if ($jenis === 'kas_harian') {
        fputcsv($out, ['Tanggal', 'Uraian', 'Kategori', 'Keterangan', 'Masuk', 'Keluar'], ',', '"', '');
        foreach ($jurnalHarian as $j) {
            fputcsv($out, [
                $j['tanggal'],
                $labelKas($j),
                $j['kategori'],
                $j['keterangan'],
                $j['jenis'] === 'masuk' ? $j['nominal'] : '',
                $j['jenis'] === 'keluar' ? $j['nominal'] : '',
            ], ',', '"', '');
        }
        fputcsv($out, ['', 'SALDO AWAL', '', '', '', $saldoAwal], ',', '"', '');
        fputcsv($out, ['', 'TOTAL MUTASI', '', '', $masuk, $keluar], ',', '"', '');
        fputcsv($out, ['', 'SALDO AKHIR', '', '', '', $saldoAkhir], ',', '"', '');
    } elseif ($jenis === 'arus_kas') {
        fputcsv($out, ['Kelompok', 'Uraian', 'Jumlah Transaksi', 'Nominal'], ',', '"', '');
        fputcsv($out, ['Saldo Awal', '', '', $saldoAwal], ',', '"', '');
        foreach ($arusMasuk as $label => $a) {
            fputcsv($out, ['Kas Masuk', $label, $a['jumlah'], $a['total']], ',', '"', '');
        }
        fputcsv($out, ['Kas Masuk', 'TOTAL KAS MASUK', '', $masuk], ',', '"', '');
        foreach ($arusKeluar as $label => $a) {
            fputcsv($out, ['Kas Keluar', $label, $a['jumlah'], $a['total']], ',', '"', '');
        }
        fputcsv($out, ['Kas Keluar', 'TOTAL KAS KELUAR', '', $keluar], ',', '"', '');
        fputcsv($out, ['Saldo Akhir', '', '', $saldoAkhir], ',', '"', '');
    } elseif ($jenis === 'neraca') {
        fputcsv($out, ['Kelompok', 'Akun', 'Nominal'], ',', '"', '');
        fputcsv($out, ['Aset', 'Kas', $neraca['kas']], ',', '"', '');
        fputcsv($out, ['Aset', 'Piutang Pinjaman', $neraca['piutang']], ',', '"', '');
        fputcsv($out, ['Aset', 'TOTAL ASET', $neraca['total_aset']], ',', '"', '');
        fputcsv($out, ['Kewajiban', 'Simpanan Tabungan', $neraca['simpanan_tabungan']], ',', '"', '');
        fputcsv($out, ['Kewajiban', 'TOTAL KEWAJIBAN', $neraca['total_kewajiban']], ',', '"', '');
        fputcsv($out, ['Ekuitas', 'Simpanan Pokok', $neraca['simpanan_pokok']], ',', '"', '');
        fputcsv($out, ['Ekuitas', 'Simpanan Wajib', $neraca['simpanan_wajib']], ',', '"', '');
        fputcsv($out, ['Ekuitas', 'Sisa Hasil Usaha', $neraca['shu']], ',', '"', '');
        fputcsv($out, ['Ekuitas', 'TOTAL EKUITAS', $neraca['total_ekuitas']], ',', '"', '');
        fputcsv($out, ['', 'TOTAL KEWAJIBAN + EKUITAS', $neraca['total_pasiva']], ',', '"', '');
    } elseif ($jenis === 'simpanan') {
        fputcsv($out, ['Kode', 'Nama', 'Rekening', 'Tabungan', 'Simpanan Pokok', 'Simpanan Wajib', 'Total Simpanan', 'Status', 'Transaksi Terakhir'], ',', '"', '');
        foreach ($baris as $b) {
            $totalBaris = (float)$b['saldo'] + (float)$b['simpanan_pokok'] + (float)$b['simpanan_wajib'];
            fputcsv($out, [
                $b['kode_nasabah'], $b['nama_lengkap'], $b['nomor_rekening'],
                $b['saldo'], $b['simpanan_pokok'], $b['simpanan_wajib'],
                $totalBaris, $b['status_user'], $b['transaksi_terakhir'],
            ], ',', '"', '');
        }
        fputcsv($out, ['TOTAL', '', '', '', '', '', $totalSimpanan, '', ''], ',', '"', '');
    } elseif ($jenis === 'transaksi') {
        fputcsv($out, ['Waktu', 'Kode', 'Nama', 'Rekening', 'Jenis', 'Nominal', 'Keterangan', 'Masuk', 'Keluar'], ',', '"', '');
        foreach ($baris as $b) {
            $keluarBaris = $b['jenis'] === 'tarik' ? (float)$b['nominal'] : 0;
            $masukBaris  = $b['jenis'] === 'tarik' ? 0 : (float)$b['nominal'];
            fputcsv($out, [
                $b['tanggal_transaksi'], $b['kode_nasabah'], $b['nama_lengkap'],
                $b['nomor_rekening'], $labelJenis[$b['jenis']] ?? $b['jenis'],
                $b['nominal'], $b['keterangan'],
                $masukBaris ?: '', $keluarBaris ?: '',
            ], ',', '"', '');
        }
        fputcsv($out, ['TOTAL', '', '', '', '', '', '', $masuk ?: 0, $keluar ?: 0], ',', '"', '');
    } else {
        fputcsv($out, ['Jatuh Tempo', 'Kode', 'Nama', 'Angsuran Ke', 'Pokok', 'Bunga', 'Jumlah', 'Denda', 'Status'], ',', '"', '');
        foreach ($baris as $b) {
            $pokokBaris = (float)$b['pokok'];
            $bungaBaris = (float)$b['bunga'];
            if ($pokokBaris <= 0 && $bungaBaris <= 0) {
                $pokokBaris = (float)$b['jumlah'];
            }
            fputcsv($out, [
                $b['jatuh_tempo'], $b['kode_nasabah'], $b['nama_lengkap'],
                $b['angsuran_ke'], $pokokBaris, $bungaBaris, $b['jumlah'],
                $b['status_tunggakan'] === 'terlambat' ? $b['denda'] : 0,
                $b['status'] === 'lunas' ? 'Lunas' : 'Belum lunas',
            ], ',', '"', '');
        }
    }

    fclose($out);
    exit;
}

layout_admin_buka('Laporan', 'laporan');
?>

<div class="filter-bar">
    <form method="get" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
        <div class="form-group" style="min-width:210px">
            <label for="jenis">Jenis Laporan</label>
            <select id="jenis" name="jenis">
                <option value="kas_harian" <?= $jenis === 'kas_harian' ? 'selected' : '' ?>>Kas Harian</option>
                <option value="arus_kas"   <?= $jenis === 'arus_kas'   ? 'selected' : '' ?>>Arus Kas</option>
                <option value="neraca"     <?= $jenis === 'neraca'     ? 'selected' : '' ?>>Neraca</option>
                <option value="simpanan"   <?= $jenis === 'simpanan'   ? 'selected' : '' ?>>Rekap Simpanan Anggota</option>
                <option value="transaksi"  <?= $jenis === 'transaksi'  ? 'selected' : '' ?>>Jurnal Transaksi</option>
                <option value="kredit"     <?= $jenis === 'kredit'     ? 'selected' : '' ?>>Jadwal Angsuran</option>
            </select>
        </div>

        <?php if ($jenis === 'kas_harian'): ?>
            <div class="form-group">
                <label for="tanggal">Tanggal</label>
                <input type="date" id="tanggal" name="tanggal" max="<?= date('Y-m-d') ?>"
                       value="<?= e($tanggal) ?>">
            </div>
        <?php elseif (in_array($jenis, ['arus_kas', 'transaksi', 'kredit'], true)): ?>
            <div class="form-group">
                <label for="bulan">Bulan</label>
                <select id="bulan" name="bulan">
                    <?php foreach ($namaBulan as $n => $nm): ?>
                        <option value="<?= $n ?>" <?= $bulan === $n ? 'selected' : '' ?>><?= $nm ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="tahun">Tahun</label>
                <input type="number" id="tahun" name="tahun" min="2015" max="<?= (int)date('Y') + 1 ?>"
                       value="<?= $tahun ?>" style="width:110px">
            </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-outline">Tampilkan</button>
    </form>
    <div style="display:flex;gap:10px">
        <a class="btn btn-primary" href="?<?= e(http_build_query($queryLaporan + ['csv' => 1])) ?>">
            <?= ikon('unduh', 18) ?> Unduh CSV
        </a>
        <button type="button" class="btn btn-outline" onclick="window.print()">
            <?= ikon('cetak', 18) ?> Cetak / Simpan PDF
        </button>
    </div>
</div>

<div class="judul-cetak">
    <h2 style="margin:0"><?= e(pengaturan('nama_koperasi')) ?></h2>
    <p style="margin:0"><?= e($judulLaporan) ?> &middot; dicetak <?= tanggal_id(date('Y-m-d')) ?></p>
    <hr>
</div>

<?php if ($jenis === 'kas_harian'): ?>
    <div class="stat-grid">
        <div class="stat">
            <div class="stat-label">Saldo Awal</div>
            <div class="stat-nilai"><?= rupiah($saldoAwal) ?></div>
            <div class="stat-ket">Kas sebelum <?= tanggal_id($tanggal) ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">Kas Masuk</div>
            <div class="stat-nilai" style="color:var(--green)"><?= rupiah($masuk) ?></div>
            <div class="stat-ket">Penerimaan pada tanggal ini</div>
        </div>
        <div class="stat">
            <div class="stat-label">Kas Keluar</div>
            <div class="stat-nilai" style="color:var(--red)"><?= rupiah($keluar) ?></div>
            <div class="stat-ket">Pengeluaran pada tanggal ini</div>
        </div>
        <div class="stat">
            <div class="stat-label">Saldo Akhir</div>
            <div class="stat-nilai"><?= rupiah($saldoAkhir) ?></div>
            <div class="stat-ket">Saldo kas setelah mutasi</div>
        </div>
    </div>

    <?php if (!$jurnalHarian): ?>
        <div class="kosong">
            <strong>Tidak ada mutasi kas</strong>
            Tidak ada penerimaan atau pengeluaran kas yang tercatat pada
            <?= tanggal_id($tanggal) ?>.
        </div>
    <?php else: ?>
        <div class="tabel-wrap">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Waktu</th><th>Uraian</th><th>Keterangan</th>
                        <th class="angka">Masuk</th><th class="angka">Keluar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jurnalHarian as $j): ?>
                        <tr>
                            <td style="white-space:nowrap"><?= tanggal_waktu_id($j['dibuat_pada']) ?></td>
                            <td>
                                <strong><?= e($labelKas($j)) ?></strong>
                                <div style="font-size:12px;color:var(--text-soft)">
                                    <?= e($j['kategori']) ?>
                                    <?php if ($j['referensi_id']): ?>
                                        &middot; #<?= (int)$j['referensi_id'] ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><?= e($j['keterangan'] ?: '-') ?></td>
                            <td class="angka" style="color:var(--green);font-weight:700">
                                <?= $j['jenis'] === 'masuk' ? rupiah($j['nominal']) : '-' ?>
                            </td>
                            <td class="angka" style="color:var(--red);font-weight:700">
                                <?= $j['jenis'] === 'keluar' ? rupiah($j['nominal']) : '-' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3">Total Mutasi</th>
                        <th class="angka"><?= rupiah($masuk) ?></th>
                        <th class="angka"><?= rupiah($keluar) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="catatan">
            Saldo akhir kas: <strong><?= rupiah($saldoAkhir) ?></strong>.
            Perhitungan: saldo awal <?= rupiah($saldoAwal) ?> + kas masuk
            <?= rupiah($masuk) ?> - kas keluar <?= rupiah($keluar) ?>.
        </div>
    <?php endif; ?>

<?php elseif ($jenis === 'arus_kas'): ?>
    <div class="stat-grid">
        <div class="stat">
            <div class="stat-label">Saldo Awal</div>
            <div class="stat-nilai"><?= rupiah($saldoAwal) ?></div>
            <div class="stat-ket">Posisi awal <?= e($namaBulan[$bulan]) ?> <?= $tahun ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">Kas Masuk</div>
            <div class="stat-nilai" style="color:var(--green)"><?= rupiah($masuk) ?></div>
            <div class="stat-ket">Total penerimaan periode</div>
        </div>
        <div class="stat">
            <div class="stat-label">Kas Keluar</div>
            <div class="stat-nilai" style="color:var(--red)"><?= rupiah($keluar) ?></div>
            <div class="stat-ket">Total pengeluaran periode</div>
        </div>
        <div class="stat">
            <div class="stat-label">Saldo Akhir</div>
            <div class="stat-nilai"><?= rupiah($saldoAkhir) ?></div>
            <div class="stat-ket">Posisi akhir <?= e($namaBulan[$bulan]) ?> <?= $tahun ?></div>
        </div>
    </div>

    <div class="tabel-wrap">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Kelompok</th><th>Uraian</th>
                    <th class="angka">Transaksi</th><th class="angka">Nominal</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="2"><strong>Saldo Awal</strong></td>
                    <td class="angka">-</td>
                    <td class="angka"><strong><?= rupiah($saldoAwal) ?></strong></td>
                </tr>
                <tr>
                    <td colspan="4"><span class="badge badge-hijau">Kas Masuk</span></td>
                </tr>
                <?php if (!$arusMasuk): ?>
                    <tr>
                        <td></td><td>Tidak ada penerimaan</td>
                        <td class="angka">0</td><td class="angka"><?= rupiah(0) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($arusMasuk as $label => $a): ?>
                        <tr>
                            <td></td>
                            <td><?= e($label) ?></td>
                            <td class="angka"><?= (int)$a['jumlah'] ?></td>
                            <td class="angka" style="color:var(--green)"><?= rupiah($a['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr>
                    <td colspan="2"><strong>Total Kas Masuk</strong></td>
                    <td class="angka">-</td>
                    <td class="angka" style="color:var(--green)"><strong><?= rupiah($masuk) ?></strong></td>
                </tr>
                <tr>
                    <td colspan="4"><span class="badge badge-merah">Kas Keluar</span></td>
                </tr>
                <?php if (!$arusKeluar): ?>
                    <tr>
                        <td></td><td>Tidak ada pengeluaran</td>
                        <td class="angka">0</td><td class="angka"><?= rupiah(0) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($arusKeluar as $label => $a): ?>
                        <tr>
                            <td></td>
                            <td><?= e($label) ?></td>
                            <td class="angka"><?= (int)$a['jumlah'] ?></td>
                            <td class="angka" style="color:var(--red)"><?= rupiah($a['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr>
                    <td colspan="2"><strong>Total Kas Keluar</strong></td>
                    <td class="angka">-</td>
                    <td class="angka" style="color:var(--red)"><strong><?= rupiah($keluar) ?></strong></td>
                </tr>
                <tr>
                    <td colspan="2"><strong>Saldo Akhir</strong></td>
                    <td class="angka">-</td>
                    <td class="angka"><strong><?= rupiah($saldoAkhir) ?></strong></td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="catatan">
        Arus kas disusun dari jurnal kas internal. Saldo akhir =
        saldo awal <?= rupiah($saldoAwal) ?> + kas masuk <?= rupiah($masuk) ?>
        - kas keluar <?= rupiah($keluar) ?> = <strong><?= rupiah($saldoAkhir) ?></strong>.
    </div>

<?php elseif ($jenis === 'neraca'): ?>
    <div class="stat-grid" style="grid-template-columns:1fr 1fr 1fr">
        <div class="stat">
            <div class="stat-label">Total Aset</div>
            <div class="stat-nilai"><?= rupiah($neraca['total_aset']) ?></div>
            <div class="stat-ket">Kas + piutang pinjaman</div>
        </div>
        <div class="stat">
            <div class="stat-label">Total Kewajiban</div>
            <div class="stat-nilai"><?= rupiah($neraca['total_kewajiban']) ?></div>
            <div class="stat-ket">Simpanan tabungan anggota</div>
        </div>
        <div class="stat">
            <div class="stat-label">Total Ekuitas</div>
            <div class="stat-nilai"><?= rupiah($neraca['total_ekuitas']) ?></div>
            <div class="stat-ket">Simpanan pokok, wajib, dan SHU</div>
        </div>
    </div>

    <div class="tabel-wrap">
        <table class="tabel">
            <thead>
                <tr><th>Kelompok</th><th>Akun</th><th class="angka">Nominal</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td rowspan="3" style="vertical-align:top"><span class="badge badge-biru">Aset</span></td>
                    <td>Kas</td><td class="angka"><?= rupiah($neraca['kas']) ?></td>
                </tr>
                <tr><td>Piutang Pinjaman</td><td class="angka"><?= rupiah($neraca['piutang']) ?></td></tr>
                <tr>
                    <td><strong>Total Aset</strong></td>
                    <td class="angka"><strong><?= rupiah($neraca['total_aset']) ?></strong></td>
                </tr>

                <tr>
                    <td rowspan="2" style="vertical-align:top"><span class="badge badge-kuning">Kewajiban</span></td>
                    <td>Simpanan Tabungan Anggota</td>
                    <td class="angka"><?= rupiah($neraca['simpanan_tabungan']) ?></td>
                </tr>
                <tr>
                    <td><strong>Total Kewajiban</strong></td>
                    <td class="angka"><strong><?= rupiah($neraca['total_kewajiban']) ?></strong></td>
                </tr>

                <tr>
                    <td rowspan="4" style="vertical-align:top"><span class="badge badge-hijau">Ekuitas</span></td>
                    <td>Simpanan Pokok</td><td class="angka"><?= rupiah($neraca['simpanan_pokok']) ?></td>
                </tr>
                <tr><td>Simpanan Wajib</td><td class="angka"><?= rupiah($neraca['simpanan_wajib']) ?></td></tr>
                <tr>
                    <td>Sisa Hasil Usaha (akumulasi)</td>
                    <td class="angka" style="color:<?= $neraca['shu'] < 0 ? 'var(--red)' : 'var(--green)' ?>">
                        <?= rupiah($neraca['shu']) ?>
                    </td>
                </tr>
                <tr>
                    <td><strong>Total Ekuitas</strong></td>
                    <td class="angka"><strong><?= rupiah($neraca['total_ekuitas']) ?></strong></td>
                </tr>

                <tr>
                    <th colspan="2">Total Kewajiban + Ekuitas</th>
                    <th class="angka"><?= rupiah($neraca['total_pasiva']) ?></th>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="catatan">
        Neraca dimulai dari saldo nol dan dibentuk oleh transaksi yang tercatat.
        Kas berasal dari jurnal kas, piutang dari sisa pokok angsuran yang belum
        lunas, simpanan dari saldo rekening anggota, dan Sisa Hasil Usaha adalah
        selisih penyeimbang antara aset dengan kewajiban serta simpanan pokok/wajib.
        <?php if (abs($neraca['total_aset'] - $neraca['total_pasiva']) > 0.01): ?>
            <strong style="color:var(--red)">Terdapat selisih
            <?= rupiah($neraca['total_aset'] - $neraca['total_pasiva']) ?>.</strong>
        <?php endif; ?>
    </div>

<?php elseif ($jenis === 'simpanan'): ?>
    <div class="stat-grid">
        <div class="stat">
            <div class="stat-label">Total Simpanan</div>
            <div class="stat-nilai"><?= rupiah($totalSimpanan) ?></div>
            <div class="stat-ket">Tabungan + pokok + wajib</div>
        </div>
        <div class="stat">
            <div class="stat-label">Jumlah Anggota</div>
            <div class="stat-nilai"><?= count($baris) ?></div>
            <div class="stat-ket">Rekening simpanan terdaftar</div>
        </div>
    </div>

    <?php if (!$baris): ?>
        <div class="kosong">
            <strong>Tidak ada rekening simpanan</strong>
            Belum ada anggota dengan rekening tabungan.
        </div>
    <?php else: ?>
        <div class="tabel-wrap">
            <table class="tabel">
                <thead>
                    <tr>
                        <th><?= e($idN) ?></th>
                        <th>Rekening</th>
                        <th class="angka">Tabungan</th>
                        <th class="angka">Simpanan Pokok</th>
                        <th class="angka">Simpanan Wajib</th>
                        <th class="angka">Total</th>
                        <th>Status</th>
                        <th>Transaksi Terakhir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($baris as $b):
                        $totalBaris = (float)$b['saldo'] + (float)$b['simpanan_pokok'] + (float)$b['simpanan_wajib'];
                        ?>
                        <tr>
                            <td>
                                <strong><?= e($b['nama_lengkap']) ?></strong>
                                <div style="font-size:12px;color:var(--text-soft)"><?= e($b['kode_nasabah']) ?></div>
                            </td>
                            <td><?= e($b['nomor_rekening']) ?></td>
                            <td class="angka"><?= rupiah($b['saldo']) ?></td>
                            <td class="angka"><?= rupiah($b['simpanan_pokok']) ?></td>
                            <td class="angka"><?= rupiah($b['simpanan_wajib']) ?></td>
                            <td class="angka"><strong><?= rupiah($totalBaris) ?></strong></td>
                            <td>
                                <span class="badge <?= $b['status_user'] === 'aktif' ? 'badge-hijau' : 'badge-abu' ?>">
                                    <?= $b['status_user'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td style="white-space:nowrap">
                                <?= $b['transaksi_terakhir']
                                    ? tanggal_waktu_id($b['transaksi_terakhir']) : '-' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="5">Total Simpanan Anggota</th>
                        <th class="angka"><?= rupiah($totalSimpanan) ?></th>
                        <th colspan="2"></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>

<?php elseif ($jenis === 'transaksi'): ?>
    <div class="stat-grid" style="grid-template-columns:1fr 1fr">
        <div class="stat">
            <div class="stat-label">Kas Masuk <?= e($namaBulan[$bulan]) . ' ' . $tahun ?></div>
            <div class="stat-nilai" style="color:var(--green)"><?= rupiah($masuk) ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">Kas Keluar <?= e($namaBulan[$bulan]) . ' ' . $tahun ?></div>
            <div class="stat-nilai" style="color:var(--red)"><?= rupiah($keluar) ?></div>
        </div>
    </div>

    <?php if (!$baris): ?>
        <div class="kosong">
            <strong>Tidak ada data untuk periode ini</strong>
            Ubah bulan atau tahun pada filter, atau pilih jenis laporan lain.
        </div>
    <?php else: ?>
        <div class="tabel-wrap">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Waktu</th><th><?= e($idN) ?></th><th>Jenis</th>
                        <th class="angka">Nominal</th><th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($baris as $b): $keluarBaris = $b['jenis'] === 'tarik'; ?>
                        <tr>
                            <td style="white-space:nowrap"><?= tanggal_waktu_id($b['tanggal_transaksi']) ?></td>
                            <td>
                                <strong><?= e($b['nama_lengkap']) ?></strong>
                                <div style="font-size:12px;color:var(--text-soft)"><?= e($b['nomor_rekening']) ?></div>
                            </td>
                            <td><?= e($labelJenis[$b['jenis']] ?? $b['jenis']) ?></td>
                            <td class="angka" style="color:var(--<?= $keluarBaris ? 'red' : 'green' ?>);font-weight:700">
                                <?= ($keluarBaris ? '-' : '+') . rupiah($b['nominal']) ?>
                            </td>
                            <td><?= e($b['keterangan'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

<?php else: ?>
    <?php if (!$baris): ?>
        <div class="kosong">
            <strong>Tidak ada data untuk periode ini</strong>
            Belum ada jadwal angsuran pada bulan dan tahun yang dipilih.
        </div>
    <?php else: ?>
        <div class="tabel-wrap">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Jatuh Tempo</th><th><?= e($idN) ?></th>
                        <th class="angka">Ke</th><th class="angka">Pokok</th>
                        <th class="angka">Bunga</th><th class="angka">Jumlah</th>
                        <th class="angka">Denda</th><th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($baris as $b):
                        $terlambat = $b['status_tunggakan'] === 'terlambat';
                        $pokokBaris = (float)$b['pokok'];
                        $bungaBaris = (float)$b['bunga'];
                        if ($pokokBaris <= 0 && $bungaBaris <= 0) {
                            $pokokBaris = (float)$b['jumlah'];
                        }
                        ?>
                        <tr>
                            <td style="white-space:nowrap"><?= tanggal_id($b['jatuh_tempo']) ?></td>
                            <td>
                                <strong><?= e($b['nama_lengkap']) ?></strong>
                                <div style="font-size:12px;color:var(--text-soft)"><?= e($b['kode_nasabah']) ?></div>
                            </td>
                            <td class="angka"><?= (int)$b['angsuran_ke'] ?></td>
                            <td class="angka"><?= rupiah($pokokBaris) ?></td>
                            <td class="angka"><?= $bungaBaris > 0 ? rupiah($bungaBaris) : '-' ?></td>
                            <td class="angka"><strong><?= rupiah($b['jumlah']) ?></strong></td>
                            <td class="angka" style="color:var(--red)">
                                <?= $terlambat ? rupiah($b['denda']) : '-' ?>
                            </td>
                            <td>
                                <span class="badge <?= $b['status'] === 'lunas'
                                    ? 'badge-hijau' : ($terlambat ? 'badge-merah' : 'badge-kuning') ?>">
                                    <?= $b['status'] === 'lunas' ? 'Lunas'
                                        : ($terlambat ? 'Terlambat' : 'Belum lunas') ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php layout_admin_tutup(); ?>
