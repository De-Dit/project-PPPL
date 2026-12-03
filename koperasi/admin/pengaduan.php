<?php
/**
 * Laporan & Kendala: tiket pengaduan dari anggota (tabel
 * pengajuan, jenis kendala). Admin menindaklanjuti dengan
 * balasan dan status baru.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/layout_admin.php';

require_login('admin');

$db   = db();
$idN  = istilah('nasabah');
$prog = $_GET['status'] ?? 'aktif';

$statusSah = ['menunggu', 'ditinjau', 'diterima', 'ditolak', 'selesai'];
$petaStatusLabel = [
    'menunggu' => 'Menunggu',
    'ditinjau' => 'Ditinjau',
    'diterima' => 'Diterima',
    'ditolak'  => 'Ditolak',
    'selesai'  => 'Selesai',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $idTiket   = (int)($_POST['id_pengajuan'] ?? 0);
    $balasan   = trim($_POST['balasan'] ?? '');
    $statusBar = $_POST['status'] ?? '';

    if (!in_array($statusBar, ['ditinjau', 'diterima', 'ditolak', 'selesai'], true)) {
        flash_set('error', 'Pilih status tindak lanjut yang benar.');
        redirect('/admin/pengaduan.php');
    }
    $errPesan = validasi_pesan_admin($balasan, 10, 2000);
    if ($errPesan !== null) {
        flash_set('error', str_replace('Pesan untuk nasabah', 'Balasan untuk anggota', $errPesan));
        redirect('/admin/pengaduan.php');
    }

    $stmt = $db->prepare(
        "SELECT p.*, n.id_user, n.nama_lengkap
         FROM pengajuan p
         JOIN nasabah n ON n.id_nasabah = p.id_nasabah
         WHERE p.id_pengajuan = ? AND p.jenis = 'kendala'
           AND p.status IN ('menunggu','ditinjau')"
    );
    $stmt->execute([$idTiket]);
    $tiket = $stmt->fetch();
    if (!$tiket) {
        flash_set('error', 'Tiket tidak ditemukan atau sudah ditutup.');
        redirect('/admin/pengaduan.php');
    }

    $db->beginTransaction();
    try {
        $db->prepare(
            'UPDATE pengajuan SET balasan_admin = ?, status = ?,
             ditindaklanjuti_pada = NOW() WHERE id_pengajuan = ?'
        )->execute([$balasan, $statusBar, $idTiket]);

        notifikasi_kirim_wajib(
            (int)$tiket['id_user'],
            'pengaduan',
            'Laporan kendala ditanggapi',
            'Laporan "' . $tiket['judul'] . '" kini berstatus '
                . $petaStatusLabel[$statusBar] . '. Balasan admin: ' . $balasan,
            '/nasabah/pengajuan.php?jenis=kendala',
            'pengajuan',
            $idTiket
        );

        $db->commit();
        flash_set('success', 'Tindak lanjut tercatat, status diperbarui, dan notifikasi terkirim.');
    } catch (Throwable $ex) {
        $db->rollBack();
        flash_set('error', 'Gagal menyimpan tindak lanjut atau mengirim notifikasi. Perubahan dibatalkan.');
    }
    redirect('/admin/pengaduan.php');
}

$where  = '1';
$params = [];
if ($prog === 'aktif') {
    $where   = "p.status IN ('menunggu','ditinjau')";
} elseif (in_array($prog, $statusSah, true)) {
    $where   = 'p.status = ?';
    $params[] = $prog;
}

$daftar = $db->prepare(
    "SELECT p.*, n.nama_lengkap, n.kode_nasabah,
            DATE_ADD(p.tanggal_pengajuan, INTERVAL 24 HOUR) AS batas_tanggapan
     FROM pengajuan p JOIN nasabah n ON n.id_nasabah = p.id_nasabah
     WHERE p.jenis = 'kendala' AND $where
     ORDER BY p.tanggal_pengajuan ASC, p.id_pengajuan ASC
     LIMIT 50"
);
$daftar->execute($params);
$daftar = $daftar->fetchAll();

$jumlahAktif = (int)$db->query(
    "SELECT COUNT(*) FROM pengajuan
     WHERE jenis = 'kendala' AND status IN ('menunggu','ditinjau')"
)->fetchColumn();

$jumlahTerlambat = (int)$db->query(
    "SELECT COUNT(*) FROM pengajuan
     WHERE jenis = 'kendala' AND status IN ('menunggu','ditinjau')
       AND DATE_ADD(tanggal_pengajuan, INTERVAL 24 HOUR) < NOW()"
)->fetchColumn();

$petaStatus = [
    'menunggu' => ['badge-kuning', 'Menunggu'],
    'ditinjau' => ['badge-biru',   'Ditinjau'],
    'diterima' => ['badge-hijau',  'Diterima'],
    'ditolak'  => ['badge-merah',  'Ditolak'],
    'selesai'  => ['badge-abu',    'Selesai'],
];

layout_admin_buka('Laporan & Kendala', 'pengaduan');
?>

<div class="stat-grid" style="grid-template-columns:1fr 1fr">
    <div class="stat">
        <div class="stat-label">Tiket Aktif</div>
        <div class="stat-nilai"><?= $jumlahAktif ?></div>
        <div class="stat-ket">Semua laporan diprioritaskan sama, ditangani urut FIFO</div>
    </div>
    <div class="stat">
        <div class="stat-label">Lewat Target 24 Jam</div>
        <div class="stat-nilai" style="color:<?= $jumlahTerlambat > 0 ? 'var(--red)' : 'var(--green)' ?>">
            <?= $jumlahTerlambat ?>
        </div>
        <div class="stat-ket">Target tanggapan pertama maksimal 24 jam</div>
    </div>
</div>

<div class="catatan">
    Semua laporan kendala diperlakukan dengan prioritas yang sama dan ditangani
    berurutan dari yang paling lama (FIFO). Target tanggapan pertama adalah
    24 jam sejak laporan dikirim. Tidak ada mediasi tunggakan di menu ini.
</div>

<div class="filter-bar">
    <form method="get" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
        <div class="form-group">
            <label for="status">Tampilkan</label>
            <select id="status" name="status">
                <option value="aktif" <?= $prog === 'aktif' ? 'selected' : '' ?>>
                    Tiket aktif (<?= $jumlahAktif ?>)
                </option>
                <?php foreach ($statusSah as $s): ?>
                    <option value="<?= $s ?>" <?= $prog === $s ? 'selected' : '' ?>>
                        <?= e($petaStatus[$s][1]) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-outline">Tampilkan</button>
    </form>
</div>

<?php if (!$daftar): ?>
    <div class="kosong">
        <strong>Tidak ada tiket</strong>
        Laporan kendala dari <?= e($idN) ?> akan tampil di sini untuk ditindaklanjuti.
    </div>
<?php else: ?>
    <?php foreach ($daftar as $p):
        [$warna, $label] = $petaStatus[$p['status']];
        $lampiran  = lampiran_pengajuan((int)$p['id_pengajuan']);
        $batasTs   = strtotime($p['batas_tanggapan']);
        $aktif     = in_array($p['status'], ['menunggu', 'ditinjau'], true);
        $lewat     = $batasTs < time();
        $sisaJam   = (int)ceil(abs($batasTs - time()) / 3600);
        if ($aktif) {
            $targetWarna = $lewat ? 'badge-merah' : ($sisaJam <= 6 ? 'badge-kuning' : 'badge-biru');
            $targetTeks  = $lewat
                ? 'Lewat target ' . $sisaJam . ' jam'
                : 'Sisa ' . $sisaJam . ' jam';
        } else {
            $tepat = $p['ditindaklanjuti_pada']
                && strtotime($p['ditindaklanjuti_pada']) <= $batasTs;
            $targetWarna = $tepat ? 'badge-hijau' : 'badge-merah';
            $targetTeks  = $tepat ? 'Ditanggapi tepat waktu' : 'Ditanggapi lewat target';
        }
        ?>
        <div class="kartu">
            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
                <div>
                    <h2 style="margin:0"><?= e($p['judul']) ?></h2>
                    <p class="kartu-sub" style="margin:0">
                        <strong><?= e($p['nama_lengkap']) ?></strong>
                        (<?= e($p['kode_nasabah']) ?>)
                        &middot; <?= tanggal_waktu_id($p['tanggal_pengajuan']) ?>
                        &middot; target <?= tanggal_waktu_id($p['batas_tanggapan']) ?>
                    </p>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:flex-start">
                    <span class="badge <?= $warna ?>"><?= e($label) ?></span>
                    <span class="badge <?= $targetWarna ?>"><?= e($targetTeks) ?></span>
                </div>
            </div>

            <div class="catatan" style="white-space:pre-line"><?= e($p['isi']) ?></div>

            <?php if ($lampiran): ?>
                <div class="catatan">
                    <strong>Lampiran bukti (<?= count($lampiran) ?>):</strong>
                    <ul style="margin:6px 0 0 18px">
                        <?php foreach ($lampiran as $l): ?>
                            <li>
                                <a href="<?= BASE_URL ?>/uploads/lampiran_pengaduan/<?= e(basename($l['nama_file'])) ?>"
                                   target="_blank" rel="noopener">
                                    <?= e($l['nama_file']) ?>
                                </a>
                                <small style="color:var(--text-soft)">
                                    &middot; diunggah <?= tanggal_waktu_id($l['diunggah_pada']) ?>
                                </small>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($p['balasan_admin']): ?>
                <div class="catatan catatan-suka">
                    <strong>Balasan admin (<?= tanggal_id($p['ditindaklanjuti_pada']) ?>):</strong><br>
                    <?= nl2br(e($p['balasan_admin'])) ?>
                </div>
            <?php endif; ?>

            <?php if (in_array($p['status'], ['menunggu', 'ditinjau'], true)): ?>
                <details>
                    <summary style="cursor:pointer;font-weight:600;color:var(--primary-dark)">
                        Tindak lanjut tiket ini
                    </summary>
                    <form method="post" style="margin-top:10px">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="id_pengajuan" value="<?= (int)$p['id_pengajuan'] ?>">

                        <div class="form-group">
                            <label for="balasan<?= (int)$p['id_pengajuan'] ?>">
                                Balasan untuk anggota (wajib)
                            </label>
                            <textarea id="balasan<?= (int)$p['id_pengajuan'] ?>" name="balasan" rows="3"
                                minlength="10" maxlength="2000" required
                                placeholder="Jelaskan hasil pemeriksaan atau langkah yang diambil. Balasan ini dikirim melalui notifikasi."></textarea>
                        </div>
                        <div class="filter-bar">
                            <div class="form-group">
                                <label for="status<?= (int)$p['id_pengajuan'] ?>">Status baru</label>
                                <select id="status<?= (int)$p['id_pengajuan'] ?>" name="status">
                                    <option value="ditinjau">Sedang ditinjau</option>
                                    <option value="diterima">Diterima / ditangani</option>
                                    <option value="ditolak">Ditolak</option>
                                    <option value="selesai">Selesai</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">Kirim Tindak Lanjut</button>
                        </div>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php layout_admin_tutup(); ?>
