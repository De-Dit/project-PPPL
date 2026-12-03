<?php
/**
 * Pengajuan: form pengajuan kredit / laporan kendala,
 * di bawahnya daftar pengajuan milik nasabah + balasan admin.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_nasabah.php';

require_login('nasabah');

$dataNasabah = db()->query(
    'SELECT id_nasabah, nama_lengkap, kode_nasabah
     FROM nasabah WHERE id_user = ' . (int)$_SESSION['id_user']
)->fetch();
$idNasabah = (int)($dataNasabah['id_nasabah'] ?? 0);
$dokumenKurang = dokumen_kurang($idNasabah);

$jenis  = ($_GET['jenis'] ?? '') === 'kendala' ? 'kendala' : 'kredit';
$errors = [];
$nilai  = ['judul' => '', 'isi' => '', 'nominal' => '', 'tenor' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $jenis = ($_POST['jenis'] ?? '') === 'kendala' ? 'kendala' : 'kredit';
    foreach ($nilai as $k => $_) {
        $nilai[$k] = trim($_POST[$k] ?? '');
    }

    if ($nilai['judul'] === '') {
        $errors['judul'] = $jenis === 'kredit'
            ? 'Judul pengajuan wajib diisi.'
            : 'Apa yang akan dilaporkan wajib diisi.';
    } elseif (mb_strlen($nilai['judul']) < 5) {
        $errors['judul'] = 'Judul minimal 5 karakter agar admin memahami laporan.';
    } elseif (mb_strlen($nilai['judul']) > 150) {
        $errors['judul'] = 'Judul maksimal 150 karakter.';
    }

    if ($nilai['isi'] === '') {
        $errors['isi'] = $jenis === 'kredit'
            ? 'Uraian kebutuhan wajib diisi.'
            : 'Keterangan laporan wajib diisi.';
    } elseif ($jenis === 'kendala' && mb_strlen($nilai['isi']) < 30) {
        $errors['isi'] = 'Keterangan laporan minimal 30 karakter agar tidak dianggap laporan palsu.';
    } elseif (mb_strlen($nilai['isi']) > 2000) {
        $errors['isi'] = 'Uraian maksimal 2.000 karakter.';
    }

    if ($jenis === 'kendala' && empty($_POST['tanggung_jawab'])) {
        $errors['tanggung_jawab'] = 'Centang pernyataan tanggung jawab sebelum mengirim laporan.';
    }

    $nominal = 0.0;
    $tenor   = 0;
    if ($jenis === 'kredit') {
        $nominal = (float)str_replace(['.', ','], '', $nilai['nominal'] ?: '0');
        $tenor   = (int)$nilai['tenor'];
        if ($nominal < 100000 || $nominal > 100000000) {
            $errors['nominal'] = 'Nominal pengajuan Rp 100.000 sampai Rp 100.000.000.';
        }
        if ($tenor < 1 || $tenor > 60) {
            $errors['tenor'] = 'Tenor 1 sampai 60 bulan.';
        }
        if ($dokumenKurang) {
            $errors['dokumen'] = 'Dokumen wajib belum lengkap: '
                . implode(', ', $dokumenKurang)
                . '. Unggah dokumen terlebih dahulu di menu Dokumen.';
        }
    }

    // Lampiran hanya untuk laporan kendala: maksimal 3 berkas.
    $berkasLampiran = [];
    if ($jenis === 'kendala' && !$errors) {
        $semuaFile = normalisasi_upload_array($_FILES['lampiran'] ?? []);
        foreach ($semuaFile as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $berkasLampiran[] = $file;
        }
        if (count($berkasLampiran) > 3) {
            $errors['lampiran'] = 'Lampiran maksimal 3 berkas.';
        }
    }

    if (!$errors) {
        $namaLampiran = [];
        foreach ($berkasLampiran as $file) {
            [$okUpload, $hasilUpload] = upload_lampiran_pengaduan($file);
            if (!$okUpload) {
                $errors['lampiran'] = $hasilUpload;
                break;
            }
            $namaLampiran[] = $hasilUpload;
        }

        if ($errors) {
            foreach ($namaLampiran as $nama) {
                hapus_lampiran_pengaduan($nama);
            }
        }
    }

    if (!$errors) {
        $isi = $nilai['isi'];
        if ($jenis === 'kredit') {
            $isi .= "\n\n[Nominal diajukan: " . rupiah($nominal)
                  . " | Tenor: $tenor bulan]";
        }

        $db = db();
        $db->beginTransaction();
        try {
            $db->prepare(
                'INSERT INTO pengajuan (id_nasabah, jenis, judul, isi) VALUES (?, ?, ?, ?)'
            )->execute([$idNasabah, $jenis, $nilai['judul'], $isi]);
            $idPengajuan = (int)$db->lastInsertId();

            if ($namaLampiran) {
                $isiLampiran = $db->prepare(
                    'INSERT INTO pengajuan_lampiran (id_pengajuan, nama_file) VALUES (?, ?)'
                );
                foreach ($namaLampiran as $namaFile) {
                    $isiLampiran->execute([$idPengajuan, $namaFile]);
                }
            }

            $db->commit();
        } catch (Throwable $ex) {
            $db->rollBack();
            foreach ($namaLampiran as $nama) {
                hapus_lampiran_pengaduan($nama);
            }
            $errors['umum'] = 'Pengajuan gagal disimpan. Coba lagi.';
        }
    }

    if (!$errors) {
        $tautanAdmin = $jenis === 'kredit'
            ? '/admin/verifikasi_kredit.php'
            : '/admin/pengaduan.php';
        notifikasi_kirim_admin(
            $jenis === 'kredit' ? 'kredit' : 'pengaduan',
            $jenis === 'kredit' ? 'Pengajuan pinjaman baru' : 'Laporan kendala baru',
            ($jenis === 'kredit' ? 'Pengajuan pinjaman' : 'Laporan kendala')
                . ' dari ' . ($dataNasabah['nama_lengkap'] ?? 'anggota')
                . ' (' . ($dataNasabah['kode_nasabah'] ?? '-') . '): '
                . $nilai['judul'] . '.',
            $tautanAdmin,
            'pengajuan',
            $idPengajuan
        );
        notifikasi_kirim(
            (int)$_SESSION['id_user'],
            $jenis === 'kredit' ? 'kredit' : 'pengaduan',
            $jenis === 'kredit' ? 'Pengajuan pinjaman terkirim' : 'Laporan kendala terkirim',
            ($jenis === 'kredit' ? 'Pengajuan pinjaman' : 'Laporan kendala')
                . ' "' . $nilai['judul'] . '" sudah diterima dan akan ditinjau admin.',
            '/nasabah/pengajuan.php' . ($jenis === 'kendala' ? '?jenis=kendala' : ''),
            'pengajuan',
            $idPengajuan
        );

        flash_set('success', $jenis === 'kendala'
            ? 'Laporan kendala terkirim' . ($namaLampiran ? ' dengan ' . count($namaLampiran) . ' lampiran' : '')
                . ' dan akan ditinjau admin.'
            : 'Pengajuan pinjaman telah terkirim dan sedang ditinjau admin.');
        redirect('/nasabah/pengajuan.php' . ($jenis === 'kendala' ? '?jenis=kendala' : ''));
    }
}

$pengajuan = db()->prepare(
    'SELECT * FROM pengajuan WHERE id_nasabah = ? ORDER BY id_pengajuan DESC LIMIT 20'
);
$pengajuan->execute([$idNasabah]);
$pengajuan = $pengajuan->fetchAll();

$petaStatus = [
    'menunggu'  => ['badge-kuning', 'Menunggu'],
    'ditinjau'  => ['badge-biru',   'Ditinjau'],
    'diterima'  => ['badge-hijau',  'Diterima'],
    'ditolak'   => ['badge-merah',  'Ditolak'],
    'selesai'   => ['badge-abu',    'Selesai'],
];

layout_nasabah_buka('Pengajuan & Laporan', '');
?>

<div class="kartu">
    <h2><?= $jenis === 'kredit' ? 'Ajukan Pinjaman' : 'Sampaikan Laporan Kendala' ?></h2>

    <div class="filter-bar">
        <a class="tombol-kecil <?= $jenis === 'kredit' ? 'utama' : '' ?>"
           href="?jenis=kredit">Pengajuan Pinjaman</a>
        <a class="tombol-kecil <?= $jenis === 'kendala' ? 'utama' : '' ?>"
           href="?jenis=kendala">Laporan Kendala</a>
    </div>

    <?php foreach ($errors as $err): ?>
        <p class="field-error"><?= e($err) ?></p>
    <?php endforeach; ?>

    <?php if ($jenis === 'kredit'): ?>
        <?php if ($dokumenKurang): ?>
            <div class="catatan catatan-bahaya">
                <strong>Pengajuan pinjaman belum dapat dikirim.</strong>
                Dokumen wajib berikut belum lengkap atau berkasnya tidak ditemukan:
                <strong><?= e(implode(', ', $dokumenKurang)) ?></strong>.
                <a href="<?= BASE_URL ?>/nasabah/dokumen.php">Unggah dokumen sekarang</a>.
            </div>
        <?php else: ?>
            <div class="catatan catatan-suka">
                Dokumen wajib (KTP, Kartu Keluarga, dan Jaminan) sudah lengkap.
                Pengajuan pinjaman dapat dikirim.
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <form method="post" action="" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="jenis" value="<?= e($jenis) ?>">

        <div class="form-group">
            <label for="judul">
                <?= $jenis === 'kredit' ? 'Judul Pengajuan' : 'Apa yang akan dilaporkan' ?>
            </label>
            <input type="text" id="judul" name="judul" minlength="5" maxlength="150" required
                   placeholder="<?= $jenis === 'kredit' ? 'Contoh: Modal tambahan warung' : 'Contoh: Kesalahan catatan setoran bulan ini' ?>"
                   value="<?= e($nilai['judul']) ?>">
        </div>

        <?php if ($jenis === 'kredit'): ?>
            <div class="form-row">
                <div class="form-group">
                    <label for="nominal">Nominal Diajukan (Rp)</label>
                    <input type="text" id="nominal" name="nominal" inputmode="numeric"
                           placeholder="5000000" value="<?= e($nilai['nominal']) ?>">
                </div>
                <div class="form-group">
                    <label for="tenor">Tenor (bulan)</label>
                    <input type="number" id="tenor" name="tenor" min="1" max="60"
                           value="<?= e($nilai['tenor']) ?>">
                </div>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="isi">
                <?= $jenis === 'kredit' ? 'Tujuan & Uraian Kebutuhan' : 'Keterangan laporan' ?>
            </label>
            <textarea id="isi" name="isi" rows="5" required
                maxlength="2000"
                <?= $jenis === 'kendala' ? 'minlength="30"' : '' ?>
                placeholder="<?= $jenis === 'kredit'
                    ? 'Ceritakan kebutuhan dana dan rencana penggunaannya.'
                    : 'Jelaskan kendala yang Anda alami, lengkap dengan tanggal dan nominal bila ada. Minimal 30 karakter.' ?>"
            ><?= e($nilai['isi']) ?></textarea>
            <?php if ($jenis === 'kendala'): ?>
                <small style="display:block;margin-top:4px;color:var(--text-soft)">
                    Minimal 30 karakter. Laporan yang tidak jelas dan tidak dapat
                    dipertanggungjawabkan dapat ditolak.
                </small>
            <?php endif; ?>
        </div>

        <?php if ($jenis === 'kendala'): ?>
            <div class="form-group">
                <label for="lampiran">Lampiran bukti (opsional)</label>
                <input type="file" id="lampiran" name="lampiran[]" multiple
                       accept=".jpg,.jpeg,.png,.pdf">
                <small style="display:block;margin-top:4px;color:var(--text-soft)">
                    Maksimal 3 berkas. Format JPG, PNG, atau PDF, maksimal 5 MB per berkas.
                </small>
            </div>

            <div class="form-group">
                <label style="display:flex;gap:8px;align-items:flex-start;font-weight:400">
                    <input type="checkbox" name="tanggung_jawab" value="1" required
                           style="margin-top:3px"
                           <?= !empty($_POST['tanggung_jawab']) ? 'checked' : '' ?>>
                    <span>
                        Saya menyatakan laporan ini benar dan dapat dipertanggungjawabkan.
                        Saya memahami laporan palsu dapat dikenai sanksi sesuai aturan koperasi.
                    </span>
                </label>
            </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary btn-block"
                <?= $jenis === 'kredit' && $dokumenKurang ? 'disabled' : '' ?>>
            <?= $jenis === 'kredit' ? 'Kirim Pengajuan Pinjaman' : 'Kirim Laporan Kendala' ?>
        </button>
    </form>
</div>

<div class="kartu">
    <h2>Pengajuan Saya</h2>
    <?php if (!$pengajuan): ?>
        <div class="kosong">
            <strong>Belum ada pengajuan</strong>
            Pengajuan pinjaman atau laporan kendala yang Anda kirim akan tercatat di sini
            beserta balasan admin.
        </div>
    <?php else: ?>
        <?php foreach ($pengajuan as $p):
            [$warna, $label] = $petaStatus[$p['status']];
            $lampiranRiwayat = lampiran_pengajuan((int)$p['id_pengajuan']);
            ?>
            <div class="baris-item" style="align-items:flex-start">
                <span class="baris-ikon"><?= ikon($p['jenis'] === 'kredit' ? 'kredit' : 'pengaduan', 18) ?></span>
                <span class="baris-isi">
                    <strong><?= e($p['judul']) ?></strong>
                    <small><?= $p['jenis'] === 'kredit' ? 'Pengajuan pinjaman' : 'Laporan kendala' ?>
                        &middot; <?= tanggal_id($p['tanggal_pengajuan']) ?></small>
                    <?php if ($p['balasan_admin']): ?>
                        <small style="display:block;margin-top:4px;color:var(--text)">
                            <strong>Balasan admin:</strong> <?= e($p['balasan_admin']) ?>
                        </small>
                    <?php endif; ?>
                    <?php if ($lampiranRiwayat): ?>
                        <small style="display:block;margin-top:4px">
                            <strong>Lampiran:</strong>
                            <?php foreach ($lampiranRiwayat as $l): ?>
                                <a href="<?= BASE_URL ?>/uploads/lampiran_pengaduan/<?= e(basename($l['nama_file'])) ?>"
                                   target="_blank" rel="noopener"><?= e($l['nama_file']) ?></a><?= $l !== end($lampiranRiwayat) ? ', ' : '' ?>
                            <?php endforeach; ?>
                        </small>
                    <?php endif; ?>
                </span>
                <span class="badge <?= $warna ?>"><?= e($label) ?></span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php layout_nasabah_tutup(''); ?>
