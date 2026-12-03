<?php
/**
 * Data Transaksi: jurnal kas semua rekening + form pencatatan
 * setor / tarik / simpanan wajib / simpanan pokok. Bunga tabungan
 * diproses otomatis bulanan sebesar persentase dari saldo rata-rata.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db      = db();
$idN     = istilah('nasabah');
$errors  = [];
$jenisSah = ['setor', 'tarik', 'simpanan_wajib', 'simpanan_pokok'];

$jenisLabel = [
    'setor'          => ['masuk',  'Setoran Tabungan'],
    'tarik'          => ['keluar', 'Penarikan Saldo'],
    'simpanan_wajib' => ['masuk',  'Simpanan Wajib'],
    'simpanan_pokok' => ['masuk',  'Simpanan Pokok'],
    'bagi_hasil'     => ['masuk',  'Bunga Tabungan (data lama)'],
    'bunga_tabungan' => ['masuk',  'Bunga Tabungan'],
];

/* ---------- Proses bunga tabungan bulanan ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'proses_bunga') {
    csrf_check();
    try {
        $diproses = proses_bunga_tabungan_bulanan($db);
        $total    = array_sum(array_column($diproses, 'nominal'));

        // Notifikasi otomatis per anggota terdampak (proses batch).
        // Kegagalan notifikasi tidak membatalkan bunga yang sudah tersimpan.
        try {
            $perRekening = [];
            foreach ($diproses as $baris) {
                $idRekeningBunga = (int)$baris['id_rekening'];
                if (!isset($perRekening[$idRekeningBunga])) {
                    $perRekening[$idRekeningBunga] = [
                        'nominal' => 0.0,
                        'periode' => [],
                    ];
                }
                $perRekening[$idRekeningBunga]['nominal'] += (float)$baris['nominal'];
                $perRekening[$idRekeningBunga]['periode'][] = $baris['periode'];
            }
            foreach ($perRekening as $idRekBunga => $ringkas) {
                if ($ringkas['nominal'] <= 0) {
                    continue;
                }
                $stmt = $db->prepare(
                    'SELECT n.id_user FROM rekening_tabungan r
                     JOIN nasabah n ON n.id_nasabah = r.id_nasabah
                     WHERE r.id_rekening = ?'
                );
                $stmt->execute([$idRekBunga]);
                $idUserBunga = (int)$stmt->fetchColumn();
                if ($idUserBunga > 0) {
                    notifikasi_kirim(
                        $idUserBunga,
                        'tabungan',
                        'Bunga tabungan ditambahkan',
                        'Bunga tabungan sebesar ' . rupiah($ringkas['nominal'])
                            . ' untuk periode ' . implode(', ', $ringkas['periode'])
                            . ' telah ditambahkan ke saldo tabungan Anda.',
                        '/nasabah/riwayat.php'
                    );
                }
            }
        } catch (Throwable $ex) {
            // Bunga sudah tersimpan; notifikasi hanya pelengkap.
        }

        if (!$diproses) {
            flash_set('info', 'Semua periode bunga tabungan sudah diproses.');
        } else {
            flash_set('success', count($diproses) . ' rekening-periode diproses. '
                . 'Total bunga tabungan ' . rupiah($total) . '.');
        }
    } catch (Throwable $ex) {
        flash_set('error', 'Gagal memproses bunga tabungan. Coba lagi.');
    }
    redirect('/admin/transaksi.php');
}

/* ---------- Simpan transaksi ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $idRekening = (int)($_POST['id_rekening'] ?? 0);
    $jenis      = $_POST['jenis'] ?? '';
    $nominal    = (float)str_replace(['.', ','], '', trim($_POST['nominal'] ?? '0'));
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($jenis === '' || !in_array($jenis, $jenisSah, true)) {
        $errors[] = 'Pilih jenis transaksi.';
    }
    if ($nominal <= 0) {
        $errors[] = 'Nominal harus lebih besar dari nol.';
    }
    $errPesan = validasi_pesan_admin($keterangan, 10, 255);
    if ($errPesan !== null) {
        $errors[] = str_replace('Pesan untuk nasabah', 'Keterangan untuk anggota', $errPesan);
    }

    $rekening = null;
    if (!$errors) {
        $stmt = $db->prepare(
            'SELECT r.*, n.id_user, n.nama_lengkap
             FROM rekening_tabungan r
             JOIN nasabah n ON n.id_nasabah = r.id_nasabah
             WHERE r.id_rekening = ?'
        );
        $stmt->execute([$idRekening]);
        $rekening = $stmt->fetch();
        if (!$rekening) {
            $errors[] = 'Rekening tidak ditemukan.';
        }
    }

    // Simpanan pokok hanya boleh sekali per rekening.
    if (!$errors && $jenis === 'simpanan_pokok') {
        $c = $db->prepare(
            "SELECT COUNT(*) FROM transaksi_tabungan
             WHERE id_rekening = ? AND jenis = 'simpanan_pokok'"
        );
        $c->execute([$idRekening]);
        if ((int)$c->fetchColumn() > 0) {
            $errors[] = 'Simpanan pokok untuk rekening ini sudah pernah dicatat.';
        }
    }

    // Penarikan tidak boleh melebihi saldo.
    if (!$errors && $jenis === 'tarik') {
        $c = $db->prepare('SELECT saldo FROM rekening_tabungan WHERE id_rekening = ?');
        $c->execute([$idRekening]);
        if ((float)$c->fetchColumn() < $nominal) {
            $errors[] = 'Saldo tabungan tidak cukup untuk penarikan sebesar itu.';
        }
    }

    if (!$errors) {
        // Kolom saldo yang berubah tergantung jenis transaksi.
        if ($jenis === 'tarik') {
            $kolomSaldo = 'saldo';
            $tambah     = false;
        } elseif ($jenis === 'simpanan_wajib') {
            $kolomSaldo = 'simpanan_wajib';
            $tambah     = true;
        } elseif ($jenis === 'simpanan_pokok') {
            $kolomSaldo = 'simpanan_pokok';
            $tambah     = true;
        } else { // setor
            $kolomSaldo = 'saldo';
            $tambah     = true;
        }

        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO transaksi_tabungan
                          (id_rekening, jenis, nominal, keterangan, dicatat_oleh)
                          VALUES (?, ?, ?, ?, ?)')
                ->execute([$idRekening, $jenis, $nominal,
                           $keterangan ?: null, (int)$_SESSION['id_user']]);
            $idTransaksi = (int)$db->lastInsertId();

            $db->prepare("UPDATE rekening_tabungan SET $kolomSaldo = $kolomSaldo "
                       . ($tambah ? '+ ?' : '- ?') . ' WHERE id_rekening = ?')
                ->execute([$nominal, $idRekening]);

            catat_jurnal(
                $db,
                date('Y-m-d'),
                'kas',
                $tambah ? 'masuk' : 'keluar',
                'transaksi_tabungan',
                $nominal,
                'transaksi_tabungan',
                $idTransaksi,
                $keterangan ?: 'Transaksi ' . $jenis . ' rekening #' . $idRekening
            );

            $labelTransaksi = $jenisLabel[$jenis][1] ?? $jenis;
            notifikasi_kirim_wajib(
                (int)$rekening['id_user'],
                'tabungan',
                $labelTransaksi . ' dicatat',
                $labelTransaksi . ' sebesar ' . rupiah($nominal)
                    . ' telah dicatat oleh admin. Catatan admin: ' . $keterangan,
                '/nasabah/riwayat.php',
                'transaksi_tabungan',
                $idTransaksi
            );

            $db->commit();
            flash_set('success', 'Transaksi tercatat, saldo diperbarui, dan notifikasi terkirim.');
            redirect('/admin/transaksi.php' . (isset($_GET['rekening'])
                ? '?rekening=' . (int)$_GET['rekening'] : ''));
        } catch (Throwable $ex) {
            $db->rollBack();
            $errors[] = 'Gagal menyimpan transaksi. Coba lagi.';
        }
    }
}

/* ---------- Jurnal ---------- */

$rekeningFilter = (int)($_GET['rekening'] ?? 0);
$cari           = trim($_GET['cari'] ?? '');

$joins  = 'FROM transaksi_tabungan t
     JOIN rekening_tabungan r ON r.id_rekening = t.id_rekening
     JOIN nasabah n ON n.id_nasabah = r.id_nasabah
     LEFT JOIN users u ON u.id_user = t.dicatat_oleh';
$where  = '1';
$params = [];

if ($rekeningFilter > 0) {
    $where   .= ' AND t.id_rekening = ?';
    $params[] = $rekeningFilter;
}
if ($cari !== '') {
    $where   .= ' AND (n.nama_lengkap LIKE ? OR n.kode_nasabah LIKE ? OR r.nomor_rekening LIKE ?)';
    array_push($params, "%$cari%", "%$cari%", "%$cari%");
}

$c = $db->prepare("SELECT COUNT(*) $joins WHERE $where");
$c->execute($params);
$total = (int)$c->fetchColumn();

$perHalaman = 20;
[$offset, $halaman] = paginasi($total, $perHalaman);

$jurnal = $db->prepare(
    "SELECT t.*, n.nama_lengkap, n.kode_nasabah, r.nomor_rekening, u.username AS pencatat
     $joins WHERE $where
     ORDER BY t.tanggal_transaksi DESC, t.id_transaksi DESC
     LIMIT $perHalaman OFFSET $offset"
);
$jurnal->execute($params);
$jurnal = $jurnal->fetchAll();

// Pilihan rekening untuk form.
$opsi = $db->query(
    "SELECT r.id_rekening, r.nomor_rekening, n.nama_lengkap, n.kode_nasabah
     FROM rekening_tabungan r JOIN nasabah n ON n.id_nasabah = r.id_nasabah
     ORDER BY n.nama_lengkap ASC"
)->fetchAll();

layout_admin_buka('Data Transaksi', 'transaksi');
?>

<div class="kartu">
    <h2>Bunga Tabungan Bulanan</h2>
    <p class="kartu-sub" style="margin-bottom:12px">
        Bunga <?= e(rtrim(rtrim((string)pengaturan('bunga_tabungan_persen'), '0'), '.')) ?>% per bulan
        dihitung dari saldo rata-rata harian tiap rekening. Periode yang sudah diproses
        tidak akan diproses dua kali.
    </p>
    <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="aksi" value="proses_bunga">
        <button type="submit" class="btn btn-outline">
            <?= ikon('transaksi', 18) ?> Proses Bunga Tabungan
        </button>
    </form>
</div>

<div class="kartu">
    <h2>Catat Transaksi Baru</h2>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

        <div class="filter-bar">
            <div class="form-group" style="flex:1;min-width:220px">
                <label for="id_rekening">Rekening</label>
                <select id="id_rekening" name="id_rekening" required>
                    <option value="">Pilih rekening</option>
                    <?php foreach ($opsi as $o): ?>
                        <option value="<?= (int)$o['id_rekening'] ?>">
                            <?= e($o['nama_lengkap']) ?> (<?= e($o['kode_nasabah']) ?>)
                            &middot; <?= e($o['nomor_rekening']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="jenis">Jenis</label>
                <select id="jenis" name="jenis" required>
                    <option value="">Pilih jenis</option>
                    <?php foreach ($jenisLabel as $jenis => [, $label]): ?>
                        <?php if ($jenis === 'bagi_hasil' || $jenis === 'bunga_tabungan') continue; ?>
                        <option value="<?= $jenis ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="nominal">Nominal (Rp)</label>
                <input type="text" id="nominal" name="nominal" inputmode="numeric"
                       placeholder="1000000" required>
            </div>
        </div>
        <div class="filter-bar">
            <div class="form-group" style="flex:1;min-width:220px">
                <label for="keterangan">Pesan untuk anggota / keterangan (wajib)</label>
                <input type="text" id="keterangan" name="keterangan" minlength="10" maxlength="255"
                       value="<?= e($_POST['keterangan'] ?? '') ?>" required
                       placeholder="Jelaskan transaksi dan alasannya. Pesan ini dikirim melalui notifikasi.">
                <small style="display:block;margin-top:4px;color:var(--text-soft)">
                    Minimal 10 karakter. Keterangan ini tersimpan di jurnal dan dikirim ke anggota.
                </small>
            </div>
            <button type="submit" class="btn btn-primary"><?= ikon('tambah', 18) ?> Catat Transaksi</button>
        </div>
    </form>
    <p class="kartu-sub" style="margin-bottom:0">
        Setoran menambah saldo tabungan; penarikan mengurangi saldo
        (tidak boleh melebihi saldo); simpanan pokok hanya sekali per rekening;
        simpanan wajib menambah saldo simpanan wajib. Semua transaksi
        dicatat ke buku kas internal untuk laporan.
    </p>
</div>

<div class="filter-bar">
    <form method="get" style="display:flex;gap:10px;flex:1;align-items:end;flex-wrap:wrap">
        <div class="form-group" style="flex:1;min-width:220px">
            <label for="cari">Cari nama, kode, atau nomor rekening</label>
            <input type="text" id="cari" name="cari" value="<?= e($cari) ?>">
        </div>
        <?php if ($rekeningFilter > 0): ?>
            <input type="hidden" name="rekening" value="<?= $rekeningFilter ?>">
        <?php endif; ?>
        <button type="submit" class="btn btn-outline">Cari</button>
    </form>
</div>

<?php if (!$jurnal): ?>
    <div class="kosong">
        <strong>Belum ada transaksi tercatat</strong>
        Catat transaksi pertama lewat formulir di atas.
    </div>
<?php else: ?>
    <div class="tabel-wrap">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th><?= e($idN) ?></th>
                    <th>Jenis</th>
                    <th class="angka">Nominal</th>
                    <th>Keterangan</th>
                    <th>Pencatat</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jurnal as $t): [$arah, $label] = $jenisLabel[$t['jenis']]; ?>
                    <tr>
                        <td style="white-space:nowrap"><?= tanggal_waktu_id($t['tanggal_transaksi']) ?></td>
                        <td>
                            <strong><?= e($t['nama_lengkap']) ?></strong>
                            <div style="font-size:12px;color:var(--text-soft)">
                                <?= e($t['nomor_rekening']) ?>
                            </div>
                        </td>
                        <td><?= e($label) ?></td>
                        <td class="angka" style="color:var(--<?= $arah === 'keluar' ? 'red' : 'green' ?>);font-weight:700">
                            <?= ($arah === 'keluar' ? '-' : '+') . rupiah($t['nominal']) ?>
                        </td>
                        <td><?= e($t['keterangan'] ?: '-') ?></td>
                        <td><?= e($t['pencatat'] ?: 'Sistem') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tambahan = [];
    if ($cari !== '') $tambahan['cari'] = $cari;
    if ($rekeningFilter > 0) $tambahan['rekening'] = $rekeningFilter;
    tautan_paginasi($total, $perHalaman, $halaman, $tambahan);
    ?>
<?php endif; ?>

<?php layout_admin_tutup(); ?>
