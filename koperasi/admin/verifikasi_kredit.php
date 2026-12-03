<?php
/**
 * Verifikasi Pengajuan Kredit: antrean pengajuan dari tabel
 * pengajuan (jenis kredit). Menyetujui = membuat kredit aktif
 * + jadwal angsuran otomatis. Menolak = memberi catatan balasan.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db     = db();
$idN    = istilah('nasabah');
$errors = [];

/* ---------- Proses keputusan ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $idPengajuan = (int)($_POST['id_pengajuan'] ?? 0);
    $keputusan   = $_POST['keputusan'] ?? '';

    $stmt = $db->prepare(
        "SELECT p.*, n.nama_lengkap, n.kode_nasabah, u.id_user
         FROM pengajuan p
         JOIN nasabah n ON n.id_nasabah = p.id_nasabah
         JOIN users u   ON u.id_user = n.id_user
         WHERE p.id_pengajuan = ? AND p.jenis = 'kredit' AND p.status = 'menunggu'"
    );
    $stmt->execute([$idPengajuan]);
    $p = $stmt->fetch();

    if (!$p) {
        flash_set('error', 'Pengajuan tidak ditemukan atau sudah diproses.');
        redirect('/admin/verifikasi_kredit.php');
    }

    if ($keputusan === 'tolak') {
        $catatan  = trim($_POST['catatan'] ?? '');
        $errPesan = validasi_pesan_admin($catatan);
        if ($errPesan !== null) {
            flash_set('error', $errPesan);
            redirect('/admin/verifikasi_kredit.php');
        }

        $db->beginTransaction();
        try {
            $db->prepare("UPDATE pengajuan
                          SET status = 'ditolak', balasan_admin = ?, ditindaklanjuti_pada = NOW()
                          WHERE id_pengajuan = ? AND status = 'menunggu'")
                ->execute([$catatan, $idPengajuan]);

            notifikasi_kirim_wajib(
                (int)$p['id_user'],
                'kredit',
                'Pengajuan pinjaman ditolak',
                'Pengajuan pinjaman "' . $p['judul'] . '" ditolak. Catatan admin: '
                    . $catatan,
                '/nasabah/pengajuan.php',
                'pengajuan',
                $idPengajuan
            );

            $db->commit();
            flash_set('success', 'Pengajuan ditolak dan alasan sudah dikirim ke anggota.');
        } catch (Throwable $ex) {
            $db->rollBack();
            flash_set('error', 'Gagal menolak pengajuan atau mengirim notifikasi. Perubahan dibatalkan.');
        }
        redirect('/admin/verifikasi_kredit.php');
    }

    if ($keputusan === 'setujui') {
        $nominal   = (float)str_replace(['.', ','], '', trim($_POST['nominal'] ?? '0'));
        $bungaInput = trim($_POST['bunga'] ?? '');
        $bunga     = $bungaInput === ''
            ? persen_aturan('bunga_pinjaman_persen', 0.5)
            : (float)str_replace(',', '.', $bungaInput);
        $tenor     = (int)($_POST['tenor'] ?? 0);
        $pesan     = trim($_POST['pesan'] ?? '');

        $errPesan = validasi_pesan_admin($pesan);
        if ($errPesan !== null) {
            $errors[] = $errPesan;
        }

        $dokumenKurang = dokumen_kurang((int)$p['id_nasabah']);
        if ($dokumenKurang) {
            $errors[] = 'Pengajuan tidak dapat disetujui karena dokumen wajib belum lengkap: '
                . implode(', ', $dokumenKurang)
                . '. Minta anggota mengunggah dokumen terlebih dahulu.';
        }

        $tanggalPencairan = date('Y-m-d');
        $persenAdmin      = persen_aturan('biaya_admin_persen', 0.5);
        $biayaAdmin       = round($nominal * $persenAdmin / 100, 2);
        $pokokDiterima    = round($nominal - $biayaAdmin, 2);
        $jadwal           = jadwal_angsuran_efektif($nominal, $bunga, $tenor, $tanggalPencairan);
        $angsuranPertama  = $jadwal ? $jadwal[0]['jumlah'] : 0.0;

        if ($nominal < 100000) {
            $errors[] = 'Nominal pinjaman minimal Rp 100.000.';
        }
        if ($bunga < 0 || $bunga > 100) {
            $errors[] = 'Bunga harus 0 sampai 100 persen.';
        }
        if ($tenor < 1 || $tenor > 60) {
            $errors[] = 'Tenor harus 1 sampai 60 bulan.';
        }
        if (!$jadwal) {
            $errors[] = 'Jadwal angsuran gagal dihitung. Periksa pokok, bunga, dan tenor.';
        }
        if ($pokokDiterima <= 0) {
            $errors[] = 'Biaya admin terlalu besar sehingga dana yang diterima tidak valid.';
        }

        if (!$errors) {
            $db->beginTransaction();
            try {
                $db->prepare(
                    'INSERT INTO kredit
                     (id_nasabah, jumlah_pinjaman, bunga_persen, metode_bunga, tenor_bulan,
                      angsuran_per_bulan, biaya_admin, pokok_diterima, saldo_lebih,
                      tujuan, status, tanggal_disetujui, tanggal_pencairan)
                     VALUES (?, ?, ?, "efektif", ?, ?, ?, ?, 0, ?, "aktif", NOW(), ?)'
                )->execute([
                    (int)$p['id_nasabah'], $nominal, $bunga, $tenor,
                    $angsuranPertama, $biayaAdmin, $pokokDiterima,
                    $p['judul'], $tanggalPencairan,
                ]);
                $idKredit = (int)$db->lastInsertId();

                // Jadwal angsuran: pokok tetap + bunga menurun dari sisa pokok.
                $isiJadwal = $db->prepare(
                    'INSERT INTO angsuran
                     (id_kredit, angsuran_ke, jatuh_tempo, pokok, bunga, jumlah, sisa_pokok)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                foreach ($jadwal as $baris) {
                    $isiJadwal->execute([
                        $idKredit,
                        $baris['angsuran_ke'],
                        $baris['jatuh_tempo'],
                        $baris['pokok'],
                        $baris['bunga'],
                        $baris['jumlah'],
                        $baris['sisa_pokok'],
                    ]);
                }

                // Pencairan tunai bersih + pendapatan biaya admin (non-kas).
                catat_jurnal(
                    $db,
                    $tanggalPencairan,
                    'kas',
                    'keluar',
                    'pencairan_kredit',
                    $pokokDiterima,
                    'kredit',
                    $idKredit,
                    'Pencairan pinjaman #' . $idKredit . ' (pokok ' . rupiah($nominal)
                        . ', biaya admin ' . rupiah($biayaAdmin) . ')'
                );
                catat_jurnal(
                    $db,
                    $tanggalPencairan,
                    'akrual',
                    'masuk',
                    'biaya_admin',
                    $biayaAdmin,
                    'kredit',
                    $idKredit,
                    'Biaya admin pinjaman #' . $idKredit
                );

                $db->prepare(
                    "UPDATE pengajuan
                     SET status = 'diterima',
                         balasan_admin = ?,
                         ditindaklanjuti_pada = NOW()
                     WHERE id_pengajuan = ? AND status = 'menunggu'"
                )->execute([
                    "Pinjaman disetujui: " . rupiah($nominal)
                    . ", tenor $tenor bulan, bunga " . rtrim(rtrim((string)$bunga, '0'), '.')
                    . "% per bulan, metode efektif (pokok tetap + bunga menurun). "
                    . "Angsuran pertama " . rupiah($angsuranPertama)
                    . ", biaya admin " . rupiah($biayaAdmin)
                    . ", dana diterima tunai " . rupiah($pokokDiterima)
                    . ". Pesan admin: " . $pesan,
                    $idPengajuan,
                ]);

                notifikasi_kirim_wajib(
                    (int)$p['id_user'],
                    'kredit',
                    'Pinjaman disetujui dan dicairkan',
                    'Pinjaman ' . rupiah($nominal) . ' telah disetujui. '
                        . 'Angsuran pertama ' . rupiah($angsuranPertama)
                        . ', dana diterima tunai ' . rupiah($pokokDiterima)
                        . '. Jadwal angsuran dapat dilihat di halaman Pinjaman Saya.'
                        . ' Catatan admin: ' . $pesan,
                    '/nasabah/kredit.php',
                    'kredit',
                    $idKredit
                );

                $db->commit();
                flash_set('success', 'Pinjaman disetujui. Jadwal angsuran dan pencairan tunai '
                    . rupiah($pokokDiterima) . ' sudah dicatat.');
                redirect('/admin/verifikasi_kredit.php');
            } catch (Throwable $ex) {
                $db->rollBack();
                $errors[] = 'Gagal menyimpan persetujuan atau mengirim notifikasi. Perubahan dibatalkan.';
            }
        }
    }
}

/* ---------- Antrean ---------- */

$antrean = $db->query(
    "SELECT p.*, n.nama_lengkap, n.kode_nasabah
     FROM pengajuan p JOIN nasabah n ON n.id_nasabah = p.id_nasabah
     WHERE p.jenis = 'kredit' AND p.status = 'menunggu'
     ORDER BY p.id_pengajuan ASC"
)->fetchAll();

$riwayat = $db->query(
    "SELECT p.*, n.nama_lengkap
     FROM pengajuan p JOIN nasabah n ON n.id_nasabah = p.id_nasabah
     WHERE p.jenis = 'kredit' AND p.status <> 'menunggu'
     ORDER BY p.id_pengajuan DESC LIMIT 10"
)->fetchAll();

layout_admin_buka('Verifikasi Kredit', 'verifikasi_kredit');
?>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<?php if (!$antrean): ?>
    <div class="kosong">
        <strong>Tidak ada pengajuan menunggu</strong>
        Pengajuan pinjaman baru dari <?= e($idN) ?> akan masuk ke sini untuk ditinjau.
    </div>
<?php else: ?>
    <?php foreach ($antrean as $p):
        // Ambil nominal & tenor yang dicantumkan anggota di isi pengajuan.
        $prefillNominal = '';
        $prefillTenor   = '';
        if (preg_match('/\[Nominal diajukan: Rp ([\d\.,]+) \| Tenor: (\d+) bulan\]/',
                       $p['isi'], $m)) {
            $prefillNominal = str_replace('.', '', $m[1]);
            $prefillTenor   = $m[2];
        }
        ?>

        <div class="kartu" id="k<?= (int)$p['id_pengajuan'] ?>">
            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
                <div>
                    <h2 style="margin:0"><?= e($p['judul']) ?></h2>
                    <p class="kartu-sub" style="margin:0">
                        <strong><?= e($p['nama_lengkap']) ?></strong>
                        &middot; <?= e($p['kode_nasabah']) ?>
                        &middot; diajukan <?= tanggal_id($p['tanggal_pengajuan']) ?>
                    </p>
                </div>
                <span class="badge badge-kuning">Menunggu verifikasi</span>
            </div>

            <div class="catatan" style="white-space:pre-line"><?= e($p['isi']) ?></div>

            <?php
            $dokVerifikasi = dokumen_nasabah((int)$p['id_nasabah']);
            $jumlahDokVerifikasi = dokumen_terisi($dokVerifikasi);
            $dokKurang = dokumen_kurang((int)$p['id_nasabah']);
            ?>
            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
                <?php foreach (dokumen_wajib() as $jenisDok => $labelDok):
                    $fileDokAda = !empty($dokVerifikasi[$jenisDok])
                        && dokumen_file_ada($dokVerifikasi[$jenisDok]);
                    ?>
                    <span class="badge <?= $fileDokAda ? 'badge-hijau' : 'badge-merah' ?>">
                        <?= e($labelDok) ?> <?= $fileDokAda ? 'lengkap' : 'belum' ?>
                    </span>
                <?php endforeach; ?>
                <a class="tombol-kecil" target="_blank" rel="noopener"
                   href="dokumen.php?cari=<?= e(urlencode($p['kode_nasabah'])) ?>">
                    Periksa dokumen (<?= $jumlahDokVerifikasi ?>/3)
                </a>
            </div>

            <?php if ($dokKurang): ?>
                <div class="catatan catatan-bahaya">
                    Pengajuan ini <strong>belum dapat disetujui</strong>.
                    Dokumen wajib belum lengkap atau berkasnya tidak ditemukan:
                    <strong><?= e(implode(', ', $dokKurang)) ?></strong>.
                    Minta anggota mengunggah dokumen terlebih dahulu.
                </div>
            <?php endif; ?>

            <form method="post" action="">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="id_pengajuan" value="<?= (int)$p['id_pengajuan'] ?>">
                <input type="hidden" name="keputusan" value="setujui">

                <div class="filter-bar">
                    <div class="form-group">
                        <label for="nominal<?= (int)$p['id_pengajuan'] ?>">Pokok Pinjaman (Rp)</label>
                        <input type="text" inputmode="numeric" name="nominal" id="nominal<?= (int)$p['id_pengajuan'] ?>"
                               class="anggota-nominal" placeholder="5000000"
                               value="<?= e($prefillNominal) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="bunga<?= (int)$p['id_pengajuan'] ?>">Bunga (% / bulan)</label>
                        <input type="text" inputmode="decimal" name="bunga" id="bunga<?= (int)$p['id_pengajuan'] ?>"
                               class="anggota-bunga" placeholder="contoh: 0.5"
                               value="<?= e(pengaturan('bunga_pinjaman_persen')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="tenor<?= (int)$p['id_pengajuan'] ?>">Tenor (bulan)</label>
                        <input type="number" min="1" max="60" name="tenor" id="tenor<?= (int)$p['id_pengajuan'] ?>"
                               class="anggota-tenor" placeholder="12" value="<?= e($prefillTenor) ?>" required>
                    </div>
                </div>

                <div class="filter-bar">
                    <div class="form-group" style="flex:1;min-width:220px">
                        <label for="angsuran<?= (int)$p['id_pengajuan'] ?>">
                            Angsuran Bulan Pertama (Rp) &middot; otomatis
                        </label>
                        <input type="text" id="angsuran<?= (int)$p['id_pengajuan'] ?>"
                               class="anggota-angsuran" readonly
                               placeholder="dihitung otomatis">
                        <small style="display:block;margin-top:4px;color:var(--text-soft)">
                            Pokok tetap + bunga menurun dari sisa pokok.
                            Angsuran berikutnya lebih kecil.
                        </small>
                    </div>
                    <div class="form-group" style="flex:1;min-width:220px">
                        <label>Biaya admin &amp; dana diterima</label>
                        <div class="catatan" style="margin:0;padding:8px 10px">
                            Biaya admin <strong class="anggota-admin">Rp 0</strong><br>
                            Diterima tunai <strong class="anggota-diterima">Rp 0</strong>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="pesan<?= (int)$p['id_pengajuan'] ?>">
                        Pesan untuk anggota (wajib)
                    </label>
                    <textarea id="pesan<?= (int)$p['id_pengajuan'] ?>" name="pesan" rows="2"
                              minlength="10" maxlength="500" required
                              placeholder="Jelaskan dasar persetujuan. Pesan ini dikirim melalui notifikasi."></textarea>
                </div>

                <div class="filter-bar" style="align-items:center">
                    <button type="submit" class="btn btn-primary" <?= $dokKurang ? 'disabled' : '' ?>>
                        <?= ikon('verifikasi', 18) ?> Setujui &amp; Aktifkan
                    </button>
                </div>
            </form>

            <details style="margin-top:6px">
                <summary style="cursor:pointer;font-weight:600;color:var(--red)">
                    Tolak pengajuan ini
                </summary>
                <form method="post" style="margin-top:10px">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="id_pengajuan" value="<?= (int)$p['id_pengajuan'] ?>">
                    <input type="hidden" name="keputusan" value="tolak">
                    <div class="form-group">
                        <label for="catatan<?= (int)$p['id_pengajuan'] ?>">
                            Pesan penolakan untuk anggota (wajib)
                        </label>
                        <textarea id="catatan<?= (int)$p['id_pengajuan'] ?>" name="catatan" rows="3"
                                  minlength="10" maxlength="500"
                                  placeholder="Jelaskan alasan penolakan agar anggota paham. Pesan ini dikirim melalui notifikasi."
                                  required></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger">Kirim Penolakan</button>
                </form>
            </details>
        </div>
    <?php endforeach; ?>

    <script>
    // Pratinjau angsuran pertama dan biaya admin.
    // Nilai final tetap dihitung ulang oleh server saat disimpan.
    document.querySelectorAll('.kartu').forEach(function (kartu) {
        var nominal  = kartu.querySelector('.anggota-nominal');
        var bunga    = kartu.querySelector('.anggota-bunga');
        var tenor    = kartu.querySelector('.anggota-tenor');
        var angsuran = kartu.querySelector('.anggota-angsuran');
        var adminEl  = kartu.querySelector('.anggota-admin');
        var terimaEl = kartu.querySelector('.anggota-diterima');
        if (!nominal || !bunga || !tenor || !angsuran) return;

        var persenAdmin = <?= json_encode((float)pengaturan('biaya_admin_persen')) ?>;

        function angkaNominal(el) {
            return parseFloat((el.value || '').replace(/[^\d]/g, '')) || 0;
        }
        function angkaDesimal(el) {
            return parseFloat((el.value || '').replace(',', '.').replace(/[^\d.]/g, '')) || 0;
        }
        function rupiah(n) {
            return 'Rp ' + Math.round(n).toLocaleString('id-ID');
        }
        function hitung() {
            var pokok = angkaNominal(nominal);
            var persen = angkaDesimal(bunga);
            var bulan = parseInt(tenor.value, 10) || 0;
            if (pokok > 0 && bulan > 0 && persen >= 0) {
                angsuran.value = rupiah(pokok / bulan + pokok * persen / 100);
                var admin = pokok * persenAdmin / 100;
                if (adminEl) adminEl.textContent = rupiah(admin);
                if (terimaEl) terimaEl.textContent = rupiah(pokok - admin);
            }
        }
        [nominal, bunga, tenor].forEach(function (el) { el.addEventListener('input', hitung); });
        hitung();
    });
    </script>
<?php endif; ?>

<div class="kartu">
    <h2>Riwayat Keputusan Terakhir</h2>
    <?php if (!$riwayat): ?>
        <div class="kosong">
            <strong>Belum ada keputusan</strong>
            Pengajuan yang sudah disetujui atau ditolak tercatat di sini.
        </div>
    <?php else: ?>
        <div class="daftar">
            <?php foreach ($riwayat as $p):
                $warna = $p['status'] === 'diterima' ? 'badge-hijau' : 'badge-merah';
                $label = $p['status'] === 'diterima' ? 'Disetujui' : 'Ditolak';
                ?>
                <div class="baris-item" style="align-items:flex-start">
                    <span class="baris-ikon"><?= ikon('kredit', 18) ?></span>
                    <span class="baris-isi">
                        <strong><?= e($p['judul']) ?></strong>
                        <small><?= e($p['nama_lengkap']) ?>
                            &middot; <?= tanggal_id($p['ditindaklanjuti_pada']) ?></small>
                        <?php if ($p['balasan_admin']): ?>
                            <small style="display:block;color:var(--text)"><?= e($p['balasan_admin']) ?></small>
                        <?php endif; ?>
                    </span>
                    <span class="badge <?= $warna ?>"><?= $label ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php layout_admin_tutup(); ?>
