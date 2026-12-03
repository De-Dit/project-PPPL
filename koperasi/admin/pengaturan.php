<?php
/**
 * Pengaturan: semua nilai yang bisa diubah admin tanpa menyentuh
 * database, termasuk nama koperasi, istilah, denda, rekening.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$kolom = [
    'Identitas' => [
        'nama_koperasi'  => 'Nama Koperasi',
        'istilah_banjar' => 'Nama Banjar',
        'istilah_nasabah' => 'Istilah untuk nasabah (mis. Krama)',
        'istilah_admin'  => 'Istilah untuk admin (mis. Prajuru)',
    ],
    'Aturan Simpan Pinjam' => [
        'bunga_pinjaman_persen'  => 'Bunga pinjaman (% per bulan)',
        'bunga_tabungan_persen'  => 'Bunga tabungan (% per bulan)',
        'denda_persen_per_hari'  => 'Denda keterlambatan (% per hari dari jumlah angsuran)',
        'biaya_admin_persen'     => 'Biaya admin pencairan (% dari pokok)',
        'simpanan_pokok_default' => 'Simpanan pokok awal (Rp)',
        'simpanan_wajib_bulanan' => 'Simpanan wajib bulanan (Rp)',
        'batas_notifikasi_hari'  => 'Pengingat sebelum jatuh tempo (hari)',
    ],
    'Kontak & Rekening' => [
        'no_rekening_koperasi' => 'Nomor rekening tujuan koperasi',
        'no_whatsapp_admin'    => 'Nomor WhatsApp admin (boleh kosong)',
    ],
    'Notifikasi' => [
        'template_notifikasi' => 'Template pesan notifikasi',
    ],
];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $angkaWajib = ['simpanan_pokok_default', 'simpanan_wajib_bulanan',
                   'batas_notifikasi_hari'];
    $persenWajib = ['bunga_pinjaman_persen', 'bunga_tabungan_persen',
                    'denda_persen_per_hari', 'biaya_admin_persen'];
    $baru = [];

    foreach ($kolom as $grup => $items) {
        foreach ($items as $kunci => $label) {
            $nilai = trim($_POST[$kunci] ?? '');
            if (in_array($kunci, $angkaWajib, true) && !preg_match('/^\d+$/', $nilai)) {
                $errors[] = "$label harus berupa angka.";
            }
            if (in_array($kunci, $persenWajib, true)) {
                $nilai = str_replace(',', '.', $nilai);
                if (!preg_match('/^\d+(?:\.\d+)?$/', $nilai)) {
                    $errors[] = "$label harus berupa angka persen (contoh: 0.5).";
                } elseif ((float)$nilai > 100) {
                    $errors[] = "$label maksimal 100 persen.";
                }
            }
            if ($kunci === 'no_whatsapp_admin' && $nilai !== ''
                && !preg_match('/^(\+62|62|0)8\d{7,12}$/', $nilai)) {
                $errors[] = 'Nomor WhatsApp admin tidak valid (contoh: 081234567890).';
            }
            if ($kunci === 'template_notifikasi') {
                if (!str_contains($nilai, '{pesan}')) {
                    $errors[] = 'Template notifikasi wajib memuat placeholder {pesan}.';
                }
                if (!str_contains($nilai, '{koperasi}')) {
                    $errors[] = 'Template notifikasi wajib memuat placeholder {koperasi}.';
                }
                if (mb_strlen($nilai) > 255) {
                    $errors[] = 'Template notifikasi maksimal 255 karakter.';
                }
            }
            $baru[$kunci] = $nilai;
        }
    }

    if (!$errors) {
        foreach ($baru as $kunci => $nilai) {
            db()->prepare(
                'INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
            )->execute([$kunci, $nilai]);
        }
        flash_set('success', 'Pengaturan tersimpan dan langsung berlaku.');
        redirect('/admin/pengaturan.php');
    }
}

layout_admin_buka('Pengaturan', 'pengaturan');
?>

<?php if ($errors): ?>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>
<?php endif; ?>

<form method="post" action="">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

    <?php foreach ($kolom as $grup => $items): ?>
        <div class="kartu">
            <h2><?= e($grup) ?></h2>
            <?php foreach ($items as $kunci => $label): ?>
                <div class="form-group">
                    <label for="<?= e($kunci) ?>"><?= e($label) ?></label>
                    <?php if ($kunci === 'template_notifikasi'): ?>
                        <textarea id="<?= e($kunci) ?>" name="<?= e($kunci) ?>" rows="3"
                                  maxlength="255"><?= e(pengaturan($kunci)) ?></textarea>
                        <small style="display:block;margin-top:4px;color:var(--text-soft)">
                            Placeholder <code>{koperasi}</code> diganti nama koperasi dan
                            <code>{pesan}</code> diganti isi notifikasi.
                        </small>
                    <?php else: ?>
                        <input type="text" id="<?= e($kunci) ?>" name="<?= e($kunci) ?>"
                               value="<?= e(pengaturan($kunci)) ?>">
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
</form>

<div class="kartu">
    <h2>Cara Kerja Pengaturan</h2>
    <p class="kartu-sub" style="margin-bottom:0">
        Istilah (Krama, Prajuru) dipakai di seluruh tampilan dan bisa diganti kapan saja,
        misalnya menyesuaikan adat setempat. Bunga pinjaman dihitung dari sisa pokok
        (pokok tetap + bunga menurun), bunga tabungan dari saldo rata-rata harian,
        denda dari jumlah angsuran per hari keterlambatan, dan biaya admin dipotong
        dari pencairan tunai. Nomor rekening tujuan muncul di halaman pembayaran anggota,
        jadi pastikan nilainya benar sebelum dipakai.
    </p>
</div>

<?php layout_admin_tutup(); ?>
