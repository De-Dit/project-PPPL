<?php
/**
 * Surat Persetujuan Pemberian Pinjaman (SP3K).
 * Dipakai oleh halaman admin dan nasabah; halaman pemanggil yang
 * mengatur hak akses. Cetak PDF lewat dialog cetak peramban.
 */

require_once __DIR__ . '/../config/config.php';

function sp3k_data(PDO $db, int $idKredit): ?array
{
    $stmt = $db->prepare('SELECT * FROM kredit WHERE id_kredit = ? LIMIT 1');
    $stmt->execute([$idKredit]);
    $kredit = $stmt->fetch();
    if (!$kredit) {
        return null;
    }

    $stmt = $db->prepare('SELECT * FROM nasabah WHERE id_nasabah = ? LIMIT 1');
    $stmt->execute([(int)$kredit['id_nasabah']]);
    $nasabah = $stmt->fetch();
    if (!$nasabah) {
        return null;
    }

    $stmt = $db->prepare(
        'SELECT * FROM angsuran WHERE id_kredit = ? ORDER BY angsuran_ke ASC'
    );
    $stmt->execute([$idKredit]);
    $angsuran = $stmt->fetchAll();

    return ['kredit' => $kredit, 'nasabah' => $nasabah, 'angsuran' => $angsuran];
}

function sp3k_romawi(int $bulan): string
{
    $romawi = ['I', 'II', 'III', 'IV', 'V', 'VI',
               'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
    return $romawi[max(0, min(11, $bulan - 1))];
}

function sp3k_nomor(array $kredit): string
{
    $tanggal = $kredit['tanggal_disetujui']
        ?: ($kredit['tanggal_pencairan'] ?: date('Y-m-d'));
    $bulan = (int)date('n', strtotime($tanggal));
    $tahun = date('Y', strtotime($tanggal));
    return 'SP3K/' . str_pad((string)(int)$kredit['id_kredit'], 3, '0', STR_PAD_LEFT)
        . '/KDP-BB/' . sp3k_romawi($bulan) . '/' . $tahun;
}

/**
 * Tampilkan badan surat. Pemanggil sudah menyiapkan layout aplikasi.
 */
function sp3k_surat(array $kredit, array $nasabah, array $angsuran): void
{
    $koperasi = pengaturan('nama_koperasi');
    $banjar   = istilah('banjar');
    $nomor    = sp3k_nomor($kredit);

    if (!$angsuran) {
        $tanggalJadwal = $kredit['tanggal_pencairan'] ?: date('Y-m-d');
        $angsuran = jadwal_angsuran_efektif(
            (float)$kredit['jumlah_pinjaman'],
            (float)$kredit['bunga_persen'],
            (int)$kredit['tenor_bulan'],
            $tanggalJadwal
        );
    }

    $totalBunga = 0.0;
    $totalBayar = 0.0;
    foreach ($angsuran as $a) {
        $totalBunga += (float)$a['bunga'];
        $totalBayar += (float)$a['jumlah'];
    }

    $tanggalSurat = $kredit['tanggal_disetujui']
        ?: ($kredit['tanggal_pencairan'] ?: date('Y-m-d'));

    $biayaAdmin   = (float)$kredit['biaya_admin'];
    $diterima     = (float)$kredit['pokok_diterima'];
    $angsuranAwal = (float)$kredit['angsuran_per_bulan'];
    if ($angsuranAwal <= 0 && $angsuran) {
        $angsuranAwal = (float)$angsuran[0]['jumlah'];
    }
    ?>
    <div class="surat">
        <div class="surat-kop">
            <img src="<?= BASE_URL ?>/assets/img/logo-kdp.svg"
                 alt="Logo <?= e($koperasi) ?>" width="64" height="64">
            <div>
                <strong><?= e(strtoupper($koperasi)) ?></strong>
                <span>Banjar <?= e($banjar) ?></span>
                <span>Koperasi Simpan Pinjam</span>
            </div>
        </div>
        <hr class="surat-garis">

        <h2 class="surat-judul">SURAT PERSETUJUAN PEMBERIAN PINJAMAN</h2>
        <p class="surat-nomor">Nomor: <?= e($nomor) ?></p>

        <p>
            Yang bertanda tangan di bawah ini, Pengurus <?= e($koperasi) ?> Banjar
            <?= e($banjar) ?>, dengan ini menerangkan bahwa anggota tersebut di bawah
            ini telah disetujui untuk menerima pinjaman dengan rincian sebagai berikut.
        </p>

        <table class="surat-tabel surat-data">
            <tbody>
                <tr>
                    <th>Nama Anggota</th>
                    <td><?= e($nasabah['nama_lengkap']) ?></td>
                    <th>Kode Anggota</th>
                    <td><?= e($nasabah['kode_nasabah']) ?></td>
                </tr>
                <tr>
                    <th>NIK</th>
                    <td><?= e($nasabah['nik']) ?></td>
                    <th>No. Telepon</th>
                    <td><?= e($nasabah['no_telepon'] ?: '-') ?></td>
                </tr>
                <tr>
                    <th>Alamat</th>
                    <td colspan="3"><?= e($nasabah['alamat'] ?: '-') ?></td>
                </tr>
            </tbody>
        </table>

        <table class="surat-tabel">
            <tbody>
                <tr>
                    <th>Pokok Pinjaman</th>
                    <td><?= rupiah($kredit['jumlah_pinjaman']) ?></td>
                </tr>
                <tr>
                    <th>Bunga per Bulan</th>
                    <td><?= rtrim(rtrim((string)$kredit['bunga_persen'], '0'), '.') ?>% efektif
                        dari sisa pokok</td>
                </tr>
                <tr>
                    <th>Tenor</th>
                    <td><?= (int)$kredit['tenor_bulan'] ?> bulan</td>
                </tr>
                <tr>
                    <th>Angsuran Bulan Pertama</th>
                    <td><?= rupiah($angsuranAwal) ?></td>
                </tr>
                <tr>
                    <th>Biaya Administrasi</th>
                    <td><?= rupiah($biayaAdmin) ?></td>
                </tr>
                <tr>
                    <th>Dana Diterima Tunai</th>
                    <td><strong><?= rupiah($diterima) ?></strong></td>
                </tr>
                <tr>
                    <th>Total Bunga</th>
                    <td><?= rupiah($totalBunga) ?></td>
                </tr>
                <tr>
                    <th>Total Pembayaran</th>
                    <td><strong><?= rupiah($totalBayar) ?></strong></td>
                </tr>
                <tr>
                    <th>Tujuan Pinjaman</th>
                    <td><?= e($kredit['tujuan'] ?: '-') ?></td>
                </tr>
                <tr>
                    <th>Tanggal Pencairan</th>
                    <td><?= $kredit['tanggal_pencairan']
                        ? tanggal_id($kredit['tanggal_pencairan']) : '-' ?></td>
                </tr>
            </tbody>
        </table>

        <p>
            Jumlah pinjaman tersebut di atas dibayar dalam
            <?= (int)$kredit['tenor_bulan'] ?> kali angsuran sesuai jadwal berikut.
        </p>

        <table class="surat-tabel surat-jadwal">
            <thead>
                <tr>
                    <th>Ke</th>
                    <th>Jatuh Tempo</th>
                    <th class="angka">Pokok</th>
                    <th class="angka">Bunga</th>
                    <th class="angka">Jumlah Angsuran</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($angsuran as $a):
                    $pokokBaris = (float)$a['pokok'];
                    $bungaBaris = (float)$a['bunga'];
                    if ($pokokBaris <= 0 && $bungaBaris <= 0) {
                        $pokokBaris = (float)$a['jumlah'];
                    }
                    ?>
                    <tr>
                        <td><?= (int)$a['angsuran_ke'] ?></td>
                        <td><?= tanggal_id($a['jatuh_tempo']) ?></td>
                        <td class="angka"><?= rupiah($pokokBaris) ?></td>
                        <td class="angka"><?= $bungaBaris > 0 ? rupiah($bungaBaris) : '-' ?></td>
                        <td class="angka"><?= rupiah($a['jumlah']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <p class="surat-terbilang">
            Jumlah pinjaman: <strong><?= e(terbilang_rupiah($kredit['jumlah_pinjaman'])) ?></strong>.
        </p>

        <ol class="surat-ketentuan">
            <li>Bunga pinjaman dihitung dari sisa pokok, sehingga jumlah angsuran
                menurun setiap bulan.</li>
            <li>Denda keterlambatan sebesar <?= rtrim(rtrim((string)pengaturan('denda_persen_per_hari'), '0'), '.') ?>%
                per hari dari jumlah angsuran, dihitung mulai hari berikutnya setelah
                tanggal jatuh tempo.</li>
            <li>Pembayaran dilakukan melalui transfer ke rekening koperasi atau tunai
                di kantor, kemudian diverifikasi oleh Pengurus.</li>
            <li>Kelebihan pembayaran dialokasikan ke angsuran berikutnya; sisa yang
                belum cukup disimpan sebagai saldo lebih anggota.</li>
        </ol>

        <p>
            Demikian Surat Persetujuan Pemberian Pinjaman ini dibuat dengan sebenarnya
            untuk dipergunakan sebagaimana mestinya.
        </p>

        <div class="surat-ttd">
            <div>
                <span>Anggota</span>
                <div class="surat-ttd-ruang"></div>
                <strong><?= e($nasabah['nama_lengkap']) ?></strong>
            </div>
            <div>
                <span>Banjar <?= e($banjar) ?>, <?= tanggal_id($tanggalSurat) ?></span>
                <span>Pengurus <?= e($koperasi) ?></span>
                <div class="surat-ttd-ruang"></div>
                <strong><?= e(istilah('admin')) ?></strong>
            </div>
        </div>
    </div>
    <?php
}
