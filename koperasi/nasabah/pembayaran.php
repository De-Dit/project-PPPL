<?php
/**
 * Pembayaran angsuran: tampilkan nomor rekening koperasi,
 * nasabah transfer lalu unggah bukti. Bukti masuk ke tabel
 * pembayaran dengan status "menunggu", diverifikasi admin.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$dataNasabah = db()->query(
    'SELECT id_nasabah, nama_lengkap, kode_nasabah
     FROM nasabah WHERE id_user = ' . (int)$_SESSION['id_user']
)->fetch();
$idNasabah = (int)($dataNasabah['id_nasabah'] ?? 0);

$idAngsuran = (int)($_GET['id_angsuran'] ?? 0);

// Angsuran harus milik nasabah ini dan belum lunas.
$stmt = db()->prepare(
    'SELECT a.*, k.id_nasabah, k.id_kredit, k.saldo_lebih
     FROM angsuran a
     JOIN kredit k ON k.id_kredit = a.id_kredit
     WHERE a.id_angsuran = ? AND k.id_nasabah = ? AND a.status = "belum_lunas"
     LIMIT 1'
);
$stmt->execute([$idAngsuran, $idNasabah]);
$angsuran = $stmt->fetch();

if (!$angsuran) {
    layout_nasabah_buka('Pembayaran', '');
    echo '<div class="kosong"><strong>Angsuran tidak ditemukan</strong>'
       . 'Angsuran sudah lunas, tidak ada, atau bukan milik akun Anda. '
       . 'Periksa kembali dari <a href="' . BASE_URL . '/nasabah/tunggakan.php">halaman tunggakan</a>.</div>';
    layout_nasabah_tutup('');
    exit;
}

$tagihan = tagihan_angsuran(db(), $idAngsuran, date('Y-m-d'));
$denda   = (float)($tagihan['denda'] ?? 0);
$total   = (float)($tagihan['total'] ?? $angsuran['jumlah']);

$sudahMenunggu = db()->prepare(
    'SELECT COUNT(*) FROM pembayaran WHERE id_angsuran = ? AND status = "menunggu"'
);
$sudahMenunggu->execute([$idAngsuran]);
$sudahMenunggu = (int)$sudahMenunggu->fetchColumn() > 0;

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$sudahMenunggu) {
    csrf_check();

    $nominal         = (float)str_replace(['.', ','], '', trim($_POST['nominal'] ?? '0'));
    $bankPengirim    = trim($_POST['bank_pengirim'] ?? '');
    $namaPengirim    = trim($_POST['nama_pengirim'] ?? '');
    $tanggalTransfer = trim($_POST['tanggal_transfer'] ?? date('Y-m-d'));
    $nomorReferensi  = trim($_POST['nomor_referensi'] ?? '');

    $tanggalValid = DateTime::createFromFormat('Y-m-d', $tanggalTransfer);
    if (!$tanggalValid || $tanggalValid->format('Y-m-d') !== $tanggalTransfer) {
        $errors[] = 'Tanggal transfer tidak valid.';
    } elseif ($tanggalTransfer > date('Y-m-d')) {
        $errors[] = 'Tanggal transfer tidak boleh melebihi hari ini.';
    }

    // Tagihan dihitung pada tanggal transfer, bukan tanggal hari ini.
    $tagihanTransfer = $tanggalValid
        ? tagihan_angsuran(db(), $idAngsuran, $tanggalTransfer)
        : null;
    $minimal = (float)($tagihanTransfer['total'] ?? $total);

    if ($nominal < $minimal) {
        $errors[] = 'Nominal transfer minimal ' . rupiah($minimal) . '.';
    }
    if ($bankPengirim === '') {
        $errors[] = 'Bank pengirim wajib diisi.';
    }
    if ($namaPengirim === '') {
        $errors[] = 'Nama pengirim wajib diisi.';
    }
    if (mb_strlen($nomorReferensi) > 100) {
        $errors[] = 'Nomor referensi maksimal 100 karakter.';
    }

    if (!$errors) {
        [$ok, $hasil] = upload_bukti_transfer($_FILES['bukti'] ?? []);
        if (!$ok) {
            $errors[] = $hasil;
        }
    }

    if (!$errors) {
        db()->prepare(
            'INSERT INTO pembayaran
             (id_angsuran, nominal, metode, bank_pengirim, nama_pengirim,
              tanggal_transfer, nomor_referensi, bukti_transfer)
             VALUES (?, ?, "transfer", ?, ?, ?, ?, ?)'
        )->execute([
            $idAngsuran, $nominal, $bankPengirim, $namaPengirim,
            $tanggalTransfer, $nomorReferensi ?: null, $hasil,
        ]);
        $idPembayaran = (int)db()->lastInsertId();

        notifikasi_kirim_admin(
            'pembayaran',
            'Bukti pembayaran baru',
            'Bukti pembayaran angsuran ke-' . (int)$angsuran['angsuran_ke']
                . ' dari ' . ($dataNasabah['nama_lengkap'] ?? 'anggota')
                . ' (' . ($dataNasabah['kode_nasabah'] ?? '-') . ') sebesar '
                . rupiah($nominal) . ' menunggu verifikasi.',
            '/admin/verifikasi_bukti.php',
            'pembayaran',
            $idPembayaran
        );
        notifikasi_kirim(
            (int)$_SESSION['id_user'],
            'pembayaran',
            'Bukti pembayaran diterima',
            'Bukti pembayaran angsuran ke-' . (int)$angsuran['angsuran_ke']
                . ' sebesar ' . rupiah($nominal)
                . ' sudah diterima dan menunggu verifikasi admin.',
            '/nasabah/tunggakan.php',
            'pembayaran',
            $idPembayaran
        );

        flash_set('success', 'Bukti transfer terkirim dan sedang menunggu konfirmasi admin.');
        redirect('/nasabah/tunggakan.php');
    }
}

layout_nasabah_buka('Pembayaran', '');
?>

<div class="kartu">
    <h2>Tagihan Angsuran ke-<?= (int)$angsuran['angsuran_ke'] ?></h2>
    <div class="saldo-row">
        <div class="saldo-sel">
            <small>Angsuran</small><b><?= rupiah($angsuran['jumlah']) ?></b>
        </div>
        <div class="saldo-sel">
            <small>Denda</small><b><?= rupiah($denda) ?></b>
        </div>
        <div class="saldo-sel">
            <small>Total hari ini</small><b><?= rupiah($total) ?></b>
        </div>
    </div>
    <p class="kartu-sub" style="margin-bottom:0">
        Denda dihitung 0,5% per hari dari jumlah angsuran, mulai sehari setelah jatuh tempo.
        Tagihan final mengikuti tanggal transfer yang Anda isi.
    </p>
</div>

<?php if ((float)$angsuran['saldo_lebih'] > 0): ?>
    <div class="catatan catatan-suka">
        Anda memiliki saldo lebih bayar <strong><?= rupiah($angsuran['saldo_lebih']) ?></strong>.
        Saldo ini otomatis dipakai untuk pembayaran berikutnya.
    </div>
<?php endif; ?>

<div class="info-rek">
    <div class="rek-bank">Rekening Tujuan Koperasi</div>
    <div class="rek-nomor"><?= e(pengaturan('no_rekening_koperasi')) ?></div>
    <div style="font-size:13px">
        Transfer <strong>minimal <?= rupiah($total) ?></strong>. Boleh lebih;
        kelebihan masuk ke angsuran berikutnya. Verifikasi dilakukan admin maksimal 1x24 jam.
    </div>
</div>

<?php if ($sudahMenunggu): ?>
    <div class="catatan catatan-suka">
        Bukti pembayaran untuk angsuran ini sudah dikirim dan sedang menunggu
        verifikasi. Tunggu hasilnya di <a href="<?= BASE_URL ?>/nasabah/tunggakan.php">
        halaman tunggakan</a>.
    </div>
<?php else: ?>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" enctype="multipart/form-data" action="">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

        <div class="filter-bar">
            <div class="form-group" style="flex:1;min-width:220px">
                <label for="nominal">Nominal Transfer (Rp)</label>
                <input type="text" id="nominal" name="nominal" inputmode="numeric"
                       value="<?= (int)round($total) ?>" required>
                <small style="display:block;margin-top:4px;color:var(--text-soft)">
                    Minimal <?= rupiah($total) ?>. Boleh lebih.
                </small>
            </div>
            <div class="form-group" style="flex:1;min-width:220px">
                <label for="tanggal_transfer">Tanggal Transfer</label>
                <input type="date" id="tanggal_transfer" name="tanggal_transfer"
                       value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required>
            </div>
        </div>

        <div class="filter-bar">
            <div class="form-group" style="flex:1;min-width:220px">
                <label for="bank_pengirim">Bank Pengirim</label>
                <input type="text" id="bank_pengirim" name="bank_pengirim"
                       list="daftar-bank" placeholder="Contoh: BRI, BCA, Mandiri" required>
                <datalist id="daftar-bank">
                    <option value="BRI"></option>
                    <option value="BCA"></option>
                    <option value="BNI"></option>
                    <option value="Mandiri"></option>
                    <option value="BSI"></option>
                    <option value="BTN"></option>
                    <option value="CIMB Niaga"></option>
                    <option value="Permata"></option>
                </datalist>
            </div>
            <div class="form-group" style="flex:1;min-width:220px">
                <label for="nama_pengirim">Nama Pengirim</label>
                <input type="text" id="nama_pengirim" name="nama_pengirim"
                       placeholder="Nama sesuai rekening pengirim" required>
            </div>
        </div>

        <div class="form-group">
            <label for="nomor_referensi">Nomor Referensi (opsional)</label>
            <input type="text" id="nomor_referensi" name="nomor_referensi" maxlength="100"
                   placeholder="Nomor transaksi atau berita transfer">
        </div>

        <div class="form-group">
            <label for="bukti">Bukti Transfer (JPG, PNG, atau PDF, maks 2 MB)</label>
            <input type="file" id="bukti" name="bukti" accept=".jpg,.jpeg,.png,.pdf" required>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Kirim Bukti Pembayaran</button>
    </form>
<?php endif; ?>

<?php layout_nasabah_tutup(''); ?>
