<?php
/**
 * Verifikasi Bukti Pembayaran (admin sekalian kasir):
 * - Periksa bukti transfer nasabah: terima -> alokasi ke angsuran
 *   saat ini dan berikutnya, tolak -> beri catatan.
 * - Pembayaran tunai di loket dicatat dengan nominal dan langsung
 *   dialokasikan ke angsuran.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db     = db();
$idN    = istilah('nasabah');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $aksi         = $_POST['aksi'] ?? '';
    $idPembayaran = (int)($_POST['id_pembayaran'] ?? 0);
    $idAngsuran   = (int)($_POST['id_angsuran'] ?? 0);

    if ($aksi === 'terima') {
        $catatan = trim($_POST['catatan'] ?? '');
        $errPesan = validasi_pesan_admin($catatan);
        if ($errPesan !== null) {
            flash_set('error', $errPesan);
            redirect('/admin/verifikasi_bukti.php');
        }

        $stmt = $db->prepare("SELECT * FROM pembayaran WHERE id_pembayaran = ? AND status = 'menunggu'");
        $stmt->execute([$idPembayaran]);
        $pembayaran = $stmt->fetch();

        if (!$pembayaran) {
            flash_set('error', 'Bukti tidak ditemukan atau sudah diproses.');
            redirect('/admin/verifikasi_bukti.php');
        }

        // Pengajuan transfer hanya boleh diterima jika berkas bukti ada.
        $bukti  = basename((string)($pembayaran['bukti_transfer'] ?? ''));
        $path   = UPLOAD_DIR . '/bukti_transfer/' . $bukti;
        $buktiSah = $pembayaran['metode'] === 'transfer'
            && $bukti !== ''
            && strcasecmp($bukti, 'TUNAI') !== 0
            && preg_match('/\.(jpe?g|png|pdf)$/i', $bukti) === 1
            && is_file($path)
            && filesize($path) > 0;

        if (!$buktiSah) {
            flash_set('error', 'Pembayaran tidak dapat diterima karena bukti transfer belum diunggah '
                . 'atau berkas tidak ditemukan. Minta anggota mengunggah ulang bukti.');
            redirect('/admin/verifikasi_bukti.php');
        }

        $db->beginTransaction();
        try {
            $hasil = alokasikan_pembayaran($db, $idPembayaran, (int)$_SESSION['id_user']);
            $db->prepare('UPDATE pembayaran SET catatan_admin = ? WHERE id_pembayaran = ?')
                ->execute([$catatan, $idPembayaran]);

            $info = $db->prepare(
                'SELECT n.id_user, n.nama_lengkap, a.angsuran_ke
                 FROM pembayaran p
                 JOIN angsuran a ON a.id_angsuran = p.id_angsuran
                 JOIN kredit k   ON k.id_kredit = a.id_kredit
                 JOIN nasabah n  ON n.id_nasabah = k.id_nasabah
                 WHERE p.id_pembayaran = ? LIMIT 1'
            );
            $info->execute([$idPembayaran]);
            $info = $info->fetch();

            if (!$info) {
                throw new RuntimeException('Data anggota pemilik pembayaran tidak ditemukan.');
            }

            $isiNotif = 'Pembayaran angsuran ke-' . (int)$info['angsuran_ke']
                . ' sebesar ' . rupiah((float)$pembayaran['nominal'])
                . ' telah diverifikasi.';
            if ($hasil['jumlah_lunas'] > 0) {
                $isiNotif .= ' ' . $hasil['jumlah_lunas'] . ' angsuran lunas.';
            }
            if ($hasil['sisa'] > 0) {
                $isiNotif .= ' Kelebihan ' . rupiah($hasil['sisa'])
                    . ' disimpan sebagai saldo lebih.';
            }
            $isiNotif .= ' Catatan admin: ' . $catatan;

            notifikasi_kirim_wajib(
                (int)$info['id_user'],
                'pembayaran',
                'Pembayaran diverifikasi',
                $isiNotif,
                '/nasabah/tunggakan.php',
                'pembayaran',
                $idPembayaran
            );

            $db->commit();

            $pesan = 'Pembayaran diterima. ' . $hasil['jumlah_lunas'] . ' angsuran lunas.';
            if ($hasil['sisa'] > 0) {
                $pesan .= ' Kelebihan ' . rupiah($hasil['sisa'])
                    . ' disimpan sebagai saldo lebih untuk angsuran berikutnya.';
            }
            flash_set('success', $pesan);
        } catch (RuntimeException $ex) {
            $db->rollBack();
            flash_set('error', $ex->getMessage());
        } catch (Throwable $ex) {
            $db->rollBack();
            flash_set('error', 'Gagal memproses verifikasi atau mengirim notifikasi. Perubahan dibatalkan.');
        }
        redirect('/admin/verifikasi_bukti.php');
    }

    if ($aksi === 'tolak') {
        $catatan  = trim($_POST['catatan'] ?? '');
        $errPesan = validasi_pesan_admin($catatan);
        if ($errPesan !== null) {
            flash_set('error', $errPesan);
            redirect('/admin/verifikasi_bukti.php');
        }

        $stmt = $db->prepare("SELECT * FROM pembayaran WHERE id_pembayaran = ? AND status = 'menunggu'");
        $stmt->execute([$idPembayaran]);
        $pembayaran = $stmt->fetch();

        if (!$pembayaran) {
            flash_set('error', 'Bukti tidak ditemukan atau sudah diproses.');
            redirect('/admin/verifikasi_bukti.php');
        }

        $info = $db->prepare(
            'SELECT n.id_user, a.angsuran_ke
             FROM pembayaran p
             JOIN angsuran a ON a.id_angsuran = p.id_angsuran
             JOIN kredit k   ON k.id_kredit = a.id_kredit
             JOIN nasabah n  ON n.id_nasabah = k.id_nasabah
             WHERE p.id_pembayaran = ? LIMIT 1'
        );
        $info->execute([$idPembayaran]);
        $info = $info->fetch();

        if (!$info) {
            flash_set('error', 'Data anggota pemilik pembayaran tidak ditemukan.');
            redirect('/admin/verifikasi_bukti.php');
        }

        $db->beginTransaction();
        try {
            $db->prepare("UPDATE pembayaran SET status = 'ditolak',
                          diverifikasi_oleh = ?, diverifikasi_pada = NOW(), catatan_admin = ?
                          WHERE id_pembayaran = ? AND status = 'menunggu'")
                ->execute([(int)$_SESSION['id_user'], $catatan, $idPembayaran]);

            notifikasi_kirim_wajib(
                (int)$info['id_user'],
                'pembayaran',
                'Bukti pembayaran ditolak',
                'Bukti pembayaran angsuran ke-' . (int)$info['angsuran_ke']
                    . ' ditolak. Catatan admin: ' . $catatan
                    . ' Silakan periksa dan kirim ulang bukti.',
                '/nasabah/tunggakan.php',
                'pembayaran',
                $idPembayaran
            );

            $db->commit();
            flash_set('success', 'Bukti ditolak dan alasan sudah dikirim ke anggota.');
        } catch (Throwable $ex) {
            $db->rollBack();
            flash_set('error', 'Gagal menolak bukti atau mengirim notifikasi. Perubahan dibatalkan.');
        }
        redirect('/admin/verifikasi_bukti.php');
    }

    if ($aksi === 'tunai') {
        $nominal = (float)str_replace(['.', ','], '', trim($_POST['nominal'] ?? '0'));
        $catatan = trim($_POST['catatan'] ?? '');
        $errPesan = validasi_pesan_admin($catatan);
        if ($errPesan !== null) {
            flash_set('error', $errPesan);
            redirect('/admin/verifikasi_bukti.php');
        }

        $angsuranCek = $db->prepare(
            'SELECT a.id_angsuran, a.jumlah
             FROM angsuran a
             JOIN kredit k ON k.id_kredit = a.id_kredit
             WHERE a.id_angsuran = ? AND a.status = "belum_lunas"
               AND k.status IN ("aktif","macet")'
        );
        $angsuranCek->execute([$idAngsuran]);
        $angsuranTunai = $angsuranCek->fetch();

        if (!$angsuranTunai) {
            flash_set('error', 'Angsuran tidak ditemukan atau sudah lunas.');
            redirect('/admin/verifikasi_bukti.php');
        }

        $cekPending = $db->prepare(
            "SELECT COUNT(*) FROM pembayaran WHERE id_angsuran = ? AND status = 'menunggu'"
        );
        $cekPending->execute([$idAngsuran]);
        if ((int)$cekPending->fetchColumn() > 0) {
            flash_set('error', 'Sudah ada bukti pembayaran menunggu untuk angsuran ini. '
                . 'Periksa bukti tersebut sebelum mencatat pembayaran tunai.');
            redirect('/admin/verifikasi_bukti.php');
        }

        $tagihan = tagihan_angsuran($db, $idAngsuran, date('Y-m-d'));
        if ($nominal <= 0) {
            flash_set('error', 'Nominal pembayaran tunai harus lebih besar dari nol.');
            redirect('/admin/verifikasi_bukti.php');
        }
        if ($tagihan && $nominal + 0.005 < $tagihan['total']) {
            flash_set('error', 'Nominal tunai kurang dari tagihan hari ini ('
                . rupiah($tagihan['total']) . ').');
            redirect('/admin/verifikasi_bukti.php');
        }

        $db->beginTransaction();
        try {
            $db->prepare(
                "INSERT INTO pembayaran
                 (id_angsuran, nominal, metode, tanggal_transfer, bukti_transfer, status, catatan_admin)
                 VALUES (?, ?, 'tunai', CURDATE(), 'TUNAI', 'menunggu', ?)"
            )->execute([$idAngsuran, $nominal, $catatan]);
            $idPembayaranTunai = (int)$db->lastInsertId();

            $hasil = alokasikan_pembayaran($db, $idPembayaranTunai, (int)$_SESSION['id_user']);

            $info = $db->prepare(
                'SELECT n.id_user, a.angsuran_ke
                 FROM angsuran a
                 JOIN kredit k  ON k.id_kredit = a.id_kredit
                 JOIN nasabah n ON n.id_nasabah = k.id_nasabah
                 WHERE a.id_angsuran = ? LIMIT 1'
            );
            $info->execute([$idAngsuran]);
            $info = $info->fetch();
            if (!$info) {
                throw new RuntimeException('Data anggota pemilik angsuran tidak ditemukan.');
            }

            $pesanNotif = 'Pembayaran tunai angsuran ke-' . (int)$info['angsuran_ke']
                . ' sebesar ' . rupiah($nominal) . ' telah diterima.';
            if ($hasil['jumlah_lunas'] > 0) {
                $pesanNotif .= ' ' . $hasil['jumlah_lunas'] . ' angsuran lunas.';
            }
            if ($hasil['sisa'] > 0) {
                $pesanNotif .= ' Kelebihan ' . rupiah($hasil['sisa'])
                    . ' disimpan sebagai saldo lebih.';
            }
            $pesanNotif .= ' Catatan admin: ' . $catatan;

            notifikasi_kirim_wajib(
                (int)$info['id_user'],
                'pembayaran',
                'Pembayaran tunai diterima',
                $pesanNotif,
                '/nasabah/tunggakan.php',
                'pembayaran',
                $idPembayaranTunai
            );

            $db->commit();

            $pesan = 'Pembayaran tunai ' . rupiah($nominal) . ' tercatat. '
                . $hasil['jumlah_lunas'] . ' angsuran lunas.';
            if ($hasil['sisa'] > 0) {
                $pesan .= ' Kelebihan ' . rupiah($hasil['sisa'])
                    . ' menjadi saldo lebih untuk angsuran berikutnya.';
            }
            flash_set('success', $pesan);
        } catch (RuntimeException $ex) {
            $db->rollBack();
            flash_set('error', $ex->getMessage());
        } catch (Throwable $ex) {
            $db->rollBack();
            flash_set('error', 'Gagal mencatat pembayaran tunai atau mengirim notifikasi. Perubahan dibatalkan.');
        }
        redirect('/admin/verifikasi_bukti.php');
    }
}

/* ---------- Daftar bukti menunggu ---------- */

$menunggu = $db->query(
    "SELECT p.*, a.angsuran_ke, a.jumlah, a.jatuh_tempo,
            k.id_kredit, n.nama_lengkap, n.kode_nasabah
     FROM pembayaran p
     JOIN angsuran a ON a.id_angsuran = p.id_angsuran
     JOIN kredit k   ON k.id_kredit = a.id_kredit
     JOIN nasabah n  ON n.id_nasabah = k.id_nasabah
     WHERE p.status = 'menunggu' AND a.status = 'belum_lunas'
     ORDER BY p.id_pembayaran ASC"
)->fetchAll();

/* ---------- Tunggakan untuk pembayaran tunai ---------- */

$tunggakan = $db->query(
    "SELECT t.*, n.nama_lengkap, n.kode_nasabah, k.status AS status_kredit
     FROM v_tunggakan t
     JOIN kredit k  ON k.id_kredit = t.id_kredit
     JOIN nasabah n ON n.id_nasabah = k.id_nasabah
     ORDER BY t.jatuh_tempo ASC
     LIMIT 50"
)->fetchAll();

layout_admin_buka('Verifikasi Bukti Pembayaran', 'verifikasi_bukti');
?>

<?php if (!empty($errors)): ?>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="kartu">
    <h2>Bukti Transfer Menunggu Verifikasi</h2>
    <?php if (!$menunggu): ?>
        <div class="kosong">
            <strong>Tidak ada bukti menunggu</strong>
            Bukti transfer dari <?= e($idN) ?> akan masuk ke sini.
        </div>
    <?php else: ?>
        <?php foreach ($menunggu as $p):
            $tanggalAcuan = $p['tanggal_transfer'] ?: date('Y-m-d', strtotime($p['diajukan_pada']));
            $tagihan      = tagihan_angsuran($db, (int)$p['id_angsuran'], $tanggalAcuan);
            $denda        = (float)($tagihan['denda'] ?? 0);
            $total        = (float)($tagihan['total'] ?? $p['jumlah']);
            $nominal      = (float)$p['nominal'] > 0 ? (float)$p['nominal'] : $total;
            $selisih      = round($nominal - $total, 2);
            $fileBukti    = UPLOAD_DIR . '/bukti_transfer/' . basename((string)$p['bukti_transfer']);
            $buktiSah     = $p['metode'] === 'transfer'
                && basename((string)$p['bukti_transfer']) !== ''
                && strcasecmp((string)$p['bukti_transfer'], 'TUNAI') !== 0
                && preg_match('/\.(jpe?g|png|pdf)$/i', (string)$p['bukti_transfer']) === 1
                && is_file($fileBukti)
                && filesize($fileBukti) > 0;
            ?>
            <div class="kartu" id="p<?= (int)$p['id_pembayaran'] ?>"
                 style="border:1px solid var(--border);margin-bottom:12px">
                <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
                    <div>
                        <strong><?= e($p['nama_lengkap']) ?></strong>
                        <span style="font-size:12px;color:var(--text-soft)">
                            (<?= e($p['kode_nasabah']) ?>)
                        </span>
                        <div class="kartu-sub" style="margin:0">
                            Angsuran ke-<?= (int)$p['angsuran_ke'] ?> kredit #<?= (int)$p['id_kredit'] ?>
                            &middot; jatuh tempo <?= tanggal_id($p['jatuh_tempo']) ?>
                        </div>
                    </div>
                    <div style="text-align:right">
                        <div><strong><?= rupiah($nominal) ?></strong></div>
                        <small style="color:var(--text-soft)">transfer diterima</small>
                        <div style="font-size:13px;color:var(--text-soft)">
                            tagihan per <?= tanggal_id($tanggalAcuan) ?>: <?= rupiah($total) ?>
                        </div>
                    </div>
                </div>

                <div class="filter-bar" style="margin-top:10px;margin-bottom:0">
                    <div class="form-group" style="flex:1;min-width:180px;margin:0">
                        <label>Bank Pengirim</label>
                        <div><?= e($p['bank_pengirim'] ?: '-') ?></div>
                    </div>
                    <div class="form-group" style="flex:1;min-width:180px;margin:0">
                        <label>Nama Pengirim</label>
                        <div><?= e($p['nama_pengirim'] ?: '-') ?></div>
                    </div>
                    <div class="form-group" style="flex:1;min-width:180px;margin:0">
                        <label>Tanggal Transfer</label>
                        <div><?= tanggal_id($p['tanggal_transfer']) ?></div>
                    </div>
                    <div class="form-group" style="flex:1;min-width:180px;margin:0">
                        <label>Nomor Referensi</label>
                        <div><?= e($p['nomor_referensi'] ?: '-') ?></div>
                    </div>
                </div>

                <div class="catatan">
                    Dikirim <?= tanggal_waktu_id($p['diajukan_pada']) ?>.
                    <?php if ($denda > 0): ?>
                        Denda per tanggal transfer <strong><?= rupiah($denda) ?></strong>.
                    <?php endif; ?>
                    <?php if ($selisih > 0.005): ?>
                        Kelebihan <strong><?= rupiah($selisih) ?></strong> akan dialokasikan
                        ke angsuran berikutnya, sisa yang belum cukup menjadi saldo lebih.
                    <?php endif; ?>
                    Bukti:
                    <a href="<?= BASE_URL ?>/uploads/bukti_transfer/<?= e(basename((string)$p['bukti_transfer'])) ?>"
                       target="_blank" rel="noopener"><?= e($p['bukti_transfer']) ?></a>
                    <?php if (!$buktiSah): ?>
                        <span class="badge badge-merah">bukti transfer tidak valid</span>
                    <?php endif; ?>
                </div>

                <?php if (!$buktiSah): ?>
                    <div class="catatan catatan-bahaya">
                        Pembayaran ini <strong>tidak dapat diterima</strong> karena bukti transfer
                        belum diunggah atau berkasnya tidak ditemukan. Minta anggota mengunggah
                        ulang bukti, atau tolak dengan alasan yang jelas.
                    </div>
                <?php endif; ?>

                <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="id_pembayaran" value="<?= (int)$p['id_pembayaran'] ?>">
                    <div class="form-group" style="flex:1;min-width:220px;margin:0">
                        <label for="catatan<?= (int)$p['id_pembayaran'] ?>">
                            Pesan untuk anggota (wajib)
                        </label>
                        <input type="text" id="catatan<?= (int)$p['id_pembayaran'] ?>" name="catatan"
                               minlength="10" maxlength="500" required
                               placeholder="Jelaskan hasil verifikasi. Pesan ini dikirim melalui notifikasi.">
                    </div>
                    <button type="submit" name="aksi" value="terima" class="btn btn-primary"
                            <?= $buktiSah ? '' : 'disabled' ?>>
                        <?= ikon('verifikasi', 18) ?> Terima, Alokasikan
                    </button>
                    <button type="submit" name="aksi" value="tolak" class="btn btn-danger">Tolak</button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<div class="kartu">
    <h2>Pembayaran Tunai di Loket</h2>
    <p class="kartu-sub">
        <?= e(istilah('admin')) ?> menerima pembayaran langsung di kantor: masukkan nominal,
        sistem mengalokasikan ke angsuran saat ini dan berikutnya. Denda dihitung sampai hari ini.
    </p>
    <?php if (!$tunggakan): ?>
        <div class="kosong">
            <strong>Tidak ada angsuran belum lunas</strong>
            Angsuran yang belum lunas akan tampil di sini untuk pembayaran tunai.
        </div>
    <?php else: ?>
        <div class="tabel-wrap">
            <table class="tabel">
                <thead>
                    <tr>
                        <th><?= e($idN) ?></th>
                        <th>Angsuran</th>
                        <th class="angka">Jumlah</th>
                        <th class="angka">Denda</th>
                        <th class="angka">Total</th>
                        <th class="aksi-kolom">Bayar Tunai</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tunggakan as $t):
                        $totalTunai = (float)$t['jumlah'] + (float)$t['denda'];
                        ?>
                        <tr id="t<?= (int)$t['id_angsuran'] ?>">
                            <td>
                                <strong><?= e($t['nama_lengkap']) ?></strong>
                                <div style="font-size:12px;color:var(--text-soft)">
                                    <?= e($t['kode_nasabah']) ?>
                                </div>
                            </td>
                            <td>
                                ke-<?= (int)$t['angsuran_ke'] ?>
                                <div style="font-size:12px;color:var(--text-soft)">
                                    tempo <?= tanggal_id($t['jatuh_tempo']) ?>
                                    <?php if ((int)$t['hari_terlambat'] > 0): ?>
                                        &middot; terlambat <?= (int)$t['hari_terlambat'] ?> hari
                                    <?php else: ?>
                                        &middot; belum jatuh tempo
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="angka"><?= rupiah($t['jumlah']) ?></td>
                            <td class="angka" style="color:var(--red)"><?= rupiah($t['denda']) ?></td>
                            <td class="angka"><strong><?= rupiah($totalTunai) ?></strong></td>
                            <td class="aksi-kolom">
                                <form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="aksi" value="tunai">
                                    <input type="hidden" name="id_angsuran" value="<?= (int)$t['id_angsuran'] ?>">
                                    <input type="text" name="nominal" inputmode="numeric"
                                           value="<?= (int)round($totalTunai) ?>"
                                           style="width:130px" required>
                                    <input type="text" name="catatan" minlength="10" maxlength="500"
                                           placeholder="Pesan wajib untuk anggota"
                                           style="width:220px" required>
                                    <button type="submit" class="tombol-kecil utama">
                                        <?= ikon('kas', 16) ?> Terima
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php layout_admin_tutup(); ?>
