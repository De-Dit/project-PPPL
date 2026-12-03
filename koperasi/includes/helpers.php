<?php
/**
 * Helper bisnis: format tanggal Indonesia, saran angsuran,
 * label status, dan paginasi. Di-require lewat config.php
 * oleh halaman yang membutuhkan.
 */

/* ---------- Format tanggal ---------- */

function tanggal_id(?string $tanggal): string
{
    if (!$tanggal) {
        return '-';
    }
    $bulan = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
    $ts = strtotime($tanggal);
    if ($ts === false) {
        return '-';
    }
    return date('j', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

function tanggal_waktu_id(?string $tanggal): string
{
    if (!$tanggal) {
        return '-';
    }
    return tanggal_id($tanggal) . ', ' . date('H:i', strtotime($tanggal));
}

/* ---------- Kredit ---------- */

/**
 * Nilai pengaturan numerik dengan fallback.
 */
function persen_aturan(string $kunci, float $default = 0.0): float
{
    $nilai = pengaturan($kunci);
    return $nilai === '' ? $default : (float)$nilai;
}

/**
 * Tambah bulan tanpa melompati akhir bulan.
 * Contoh: 31 Jan + 1 bulan = 28/29 Feb.
 */
function tambah_bulan_clamp(string $tanggal, int $bulan): string
{
    $d = new DateTime($tanggal);
    $hari = (int)$d->format('j');
    $d->setDate((int)$d->format('Y'), (int)$d->format('n'), 1);
    $d->modify('+' . $bulan . ' month');
    $akhir = (int)$d->format('t');
    $d->setDate((int)$d->format('Y'), (int)$d->format('n'), min($hari, $akhir));
    return $d->format('Y-m-d');
}

/**
 * Jadwal angsuran metode efektif: pokok tetap per bulan,
 * bunga dihitung dari sisa pokok. Angsuran terakhir menyesuaikan
 * sisa pembulatan agar total pokok tepat.
 *
 * @return array<int, array{angsuran_ke:int,jatuh_tempo:string,pokok:float,bunga:float,jumlah:float,sisa_pokok:float}>
 */
function jadwal_angsuran_efektif(
    float $pokok,
    float $bungaPersen,
    int $tenor,
    string $tanggalPencairan
): array {
    if ($tenor < 1 || $pokok <= 0) {
        return [];
    }

    $pokokPerBulan = round($pokok / $tenor, 2);
    $sisa = $pokok;
    $jadwal = [];

    for ($ke = 1; $ke <= $tenor; $ke++) {
        $pokokBaris = $ke === $tenor ? round($sisa, 2) : $pokokPerBulan;
        $bungaBaris = round($sisa * $bungaPersen / 100, 2);
        $jumlahBaris = round($pokokBaris + $bungaBaris, 2);
        $sisa = round($sisa - $pokokBaris, 2);

        $jadwal[] = [
            'angsuran_ke' => $ke,
            'jatuh_tempo' => tambah_bulan_clamp($tanggalPencairan, $ke),
            'pokok'       => $pokokBaris,
            'bunga'       => $bungaBaris,
            'jumlah'      => $jumlahBaris,
            'sisa_pokok'  => max(0.0, $sisa),
        ];
    }

    return $jadwal;
}

/**
 * Denda keterlambatan: jumlah angsuran x persen per hari x hari terlambat.
 */
function hitung_denda(float $jumlahAngsuran, int $hariTerlambat, ?float $persen = null): float
{
    if ($hariTerlambat <= 0) {
        return 0.0;
    }
    $persen ??= persen_aturan('denda_persen_per_hari', 0.5);
    return round($jumlahAngsuran * $persen / 100 * $hariTerlambat, 2);
}

/**
 * Tagihan satu angsuran pada tanggal tertentu (default hari ini).
 * Denda dihitung sampai tanggal acuan, bukan tanggal verifikasi.
 */
function tagihan_angsuran(PDO $db, int $idAngsuran, ?string $tanggal = null): ?array
{
    $stmt = $db->prepare(
        'SELECT a.*, k.id_kredit, k.id_nasabah, k.status AS status_kredit
         FROM angsuran a
         JOIN kredit k ON k.id_kredit = a.id_kredit
         WHERE a.id_angsuran = ? LIMIT 1'
    );
    $stmt->execute([$idAngsuran]);
    $a = $stmt->fetch();
    if (!$a) {
        return null;
    }

    $tanggal ??= date('Y-m-d');
    $jatuhTempo = new DateTime($a['jatuh_tempo']);
    $acuan = new DateTime($tanggal);
    $hari = $acuan > $jatuhTempo ? (int)$jatuhTempo->diff($acuan)->format('%a') : 0;
    $denda = hitung_denda((float)$a['jumlah'], $hari);

    return [
        'angsuran'        => $a,
        'hari_terlambat'  => $hari,
        'denda'           => $denda,
        'total'           => round((float)$a['jumlah'] + $denda, 2),
    ];
}

/**
 * Rata-rata saldo tabungan harian dalam satu bulan (YYYY-MM).
 * Hanya transaksi yang memengaruhi saldo tabungan yang dihitung.
 */
function saldo_rata_rata_bulanan(PDO $db, int $idRekening, string $periode): float
{
    $awalBulan = $periode . '-01';
    $hariDalamBulan = (int)date('t', strtotime($awalBulan));
    $akhirBulan = date('Y-m-t', strtotime($awalBulan));

    $stmt = $db->prepare('SELECT saldo, dibuka_pada FROM rekening_tabungan WHERE id_rekening = ?');
    $stmt->execute([$idRekening]);
    $rek = $stmt->fetch();
    if (!$rek) {
        return 0.0;
    }

    $mulaiHari = 1;
    if (date('Y-m', strtotime($rek['dibuka_pada'])) === $periode) {
        $mulaiHari = max(1, (int)date('j', strtotime($rek['dibuka_pada'])));
    }

    $signed = "CASE WHEN jenis = 'tarik' THEN -nominal ELSE nominal END";
    $filter = "jenis IN ('setor','tarik','bunga_tabungan')";

    $stmt = $db->prepare(
        "SELECT COALESCE(SUM($signed), 0) FROM transaksi_tabungan
         WHERE id_rekening = ? AND $filter AND tanggal_transaksi >= ?"
    );
    $stmt->execute([$idRekening, $awalBulan . ' 00:00:00']);
    $totalSejakAwal = (float)$stmt->fetchColumn();
    $saldoAwal = (float)$rek['saldo'] - $totalSejakAwal;

    $stmt = $db->prepare(
        "SELECT DATE(tanggal_transaksi) AS hari, SUM($signed) AS total
         FROM transaksi_tabungan
         WHERE id_rekening = ? AND $filter
           AND tanggal_transaksi >= ? AND tanggal_transaksi <= ?
         GROUP BY DATE(tanggal_transaksi)"
    );
    $stmt->execute([$idRekening, $awalBulan . ' 00:00:00', $akhirBulan . ' 23:59:59']);
    $perHari = [];
    foreach ($stmt->fetchAll() as $r) {
        $perHari[$r['hari']] = (float)$r['total'];
    }

    $saldo = $saldoAwal;
    $jumlah = 0.0;
    for ($d = $mulaiHari; $d <= $hariDalamBulan; $d++) {
        $tgl = sprintf('%s-%02d', $periode, $d);
        $saldo += $perHari[$tgl] ?? 0.0;
        $jumlah += $saldo;
    }

    $n = $hariDalamBulan - $mulaiHari + 1;
    return $n > 0 ? round($jumlah / $n, 2) : 0.0;
}

/**
 * Proses bunga tabungan bulanan yang belum tercatat.
 * Default: semua bulan penuh sampai bulan lalu. Idempoten.
 *
 * @return array<int, array{id_rekening:int,periode:string,saldo_rata_rata:float,nominal:float}>
 */
function proses_bunga_tabungan_bulanan(PDO $db, ?string $sampaiPeriode = null): array
{
    $sampaiPeriode ??= date('Y-m', strtotime('first day of last month'));
    $persen = persen_aturan('bunga_tabungan_persen', 0.5);
    $diproses = [];

    $rekening = $db->query('SELECT id_rekening, dibuka_pada FROM rekening_tabungan')->fetchAll();
    foreach ($rekening as $rek) {
        $periode = date('Y-m', strtotime($rek['dibuka_pada']));
        while ($periode <= $sampaiPeriode) {
            $cek = $db->prepare(
                'SELECT COUNT(*) FROM bunga_tabungan_bulanan WHERE id_rekening = ? AND periode = ?'
            );
            $cek->execute([(int)$rek['id_rekening'], $periode]);
            if ((int)$cek->fetchColumn() > 0) {
                $periode = date('Y-m', strtotime($periode . '-01 +1 month'));
                continue;
            }

            $rata = saldo_rata_rata_bulanan($db, (int)$rek['id_rekening'], $periode);
            $bunga = round($rata * $persen / 100, 2);

            $db->beginTransaction();
            try {
                $db->prepare(
                    'INSERT INTO bunga_tabungan_bulanan
                     (id_rekening, periode, saldo_rata_rata, persen, nominal)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([(int)$rek['id_rekening'], $periode, $rata, $persen, $bunga]);
                $idBunga = (int)$db->lastInsertId();

                if ($bunga > 0) {
                    $db->prepare(
                        "INSERT INTO transaksi_tabungan
                         (id_rekening, jenis, nominal, keterangan)
                         VALUES (?, 'bunga_tabungan', ?, ?)"
                    )->execute([
                        (int)$rek['id_rekening'],
                        $bunga,
                        'Bunga tabungan periode ' . $periode,
                    ]);
                    $idTransaksi = (int)$db->lastInsertId();

                    $db->prepare('UPDATE rekening_tabungan SET saldo = saldo + ? WHERE id_rekening = ?')
                        ->execute([$bunga, (int)$rek['id_rekening']]);

                    $db->prepare('UPDATE bunga_tabungan_bulanan SET id_transaksi = ? WHERE id_bunga = ?')
                        ->execute([$idTransaksi, $idBunga]);

                    catat_jurnal(
                        $db,
                        $akhir = date('Y-m-t', strtotime($periode . '-01')),
                        'akrual',
                        'masuk',
                        'bunga_tabungan',
                        $bunga,
                        'bunga_tabungan_bulanan',
                        $idBunga,
                        'Bunga tabungan periode ' . $periode
                    );
                }

                $db->commit();
                $diproses[] = [
                    'id_rekening'      => (int)$rek['id_rekening'],
                    'periode'          => $periode,
                    'saldo_rata_rata'  => $rata,
                    'nominal'          => $bunga,
                ];
            } catch (Throwable $ex) {
                $db->rollBack();
                throw $ex;
            }

            $periode = date('Y-m', strtotime($periode . '-01 +1 month'));
        }
    }

    return $diproses;
}

/**
 * Catat satu baris ledger internal. Tidak ada menu jurnal;
 * ledger dipakai untuk laporan kas dan neraca.
 */
function catat_jurnal(
    PDO $db,
    string $tanggal,
    string $sifat,
    string $jenis,
    string $kategori,
    float $nominal,
    ?string $referensiTabel = null,
    ?int $referensiId = null,
    ?string $keterangan = null
): void {
    if ($nominal <= 0) {
        return;
    }
    $db->prepare(
        'INSERT IGNORE INTO jurnal_kas
         (tanggal, sifat, jenis, kategori, referensi_tabel, referensi_id, nominal, keterangan)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $tanggal, $sifat, $jenis, $kategori,
        $referensiTabel, $referensiId, $nominal, $keterangan,
    ]);
}

/**
 * Alokasikan pembayaran ke angsuran saat ini dan berikutnya.
 * Pembayaran harus menutup penuh satu angsuran. Kelebihan yang
 * belum cukup menutup angsuran berikutnya disimpan di saldo_lebih.
 *
 * @return array{nominal:float,alokasi:array,sisa:float,jumlah_lunas:int}
 */
function alokasikan_pembayaran(PDO $db, int $idPembayaran, int $idUser): array
{
    $stmt = $db->prepare(
        "SELECT p.*, a.id_kredit, a.angsuran_ke
         FROM pembayaran p
         JOIN angsuran a ON a.id_angsuran = p.id_angsuran
         WHERE p.id_pembayaran = ? AND p.status = 'menunggu'
           AND a.status = 'belum_lunas'
         LIMIT 1
         FOR UPDATE"
    );
    $stmt->execute([$idPembayaran]);
    $p = $stmt->fetch();
    if (!$p) {
        throw new RuntimeException('Pembayaran tidak ditemukan atau sudah diproses.');
    }

    $tanggal = $p['tanggal_transfer'] ?: date('Y-m-d');
    $nominal = (float)$p['nominal'];

    $tagihanPertama = tagihan_angsuran($db, (int)$p['id_angsuran'], $tanggal);
    if (!$tagihanPertama) {
        throw new RuntimeException('Angsuran tidak ditemukan.');
    }

    if ($nominal <= 0) {
        $nominal = $tagihanPertama['total'];
        $db->prepare('UPDATE pembayaran SET nominal = ? WHERE id_pembayaran = ?')
            ->execute([$nominal, $idPembayaran]);
    }

    $stmt = $db->prepare('SELECT saldo_lebih FROM kredit WHERE id_kredit = ? FOR UPDATE');
    $stmt->execute([(int)$p['id_kredit']]);
    $saldoLebih = (float)$stmt->fetchColumn();
    $tersedia = round($nominal + $saldoLebih, 2);

    $stmt = $db->prepare(
        "SELECT id_angsuran FROM angsuran
         WHERE id_kredit = ? AND status = 'belum_lunas' AND angsuran_ke >= ?
         ORDER BY angsuran_ke ASC"
    );
    $stmt->execute([(int)$p['id_kredit'], (int)$p['angsuran_ke']]);
    $daftar = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $alokasi = [];
    foreach ($daftar as $idAngsuran) {
        $tagihan = tagihan_angsuran($db, (int)$idAngsuran, $tanggal);
        if (!$tagihan) {
            continue;
        }
        if ($tersedia + 0.005 < $tagihan['total']) {
            break;
        }

        $a = $tagihan['angsuran'];
        $pokok = (float)$a['pokok'];
        $bunga = (float)$a['bunga'];
        if ($pokok <= 0 && $bunga <= 0) {
            $pokok = (float)$a['jumlah'];
        }

        $db->prepare("UPDATE angsuran SET status = 'lunas', denda = ? WHERE id_angsuran = ?")
            ->execute([$tagihan['denda'], (int)$idAngsuran]);

        $db->prepare(
            'INSERT INTO pembayaran_alokasi
             (id_pembayaran, id_angsuran, nominal_pokok, nominal_bunga, nominal_denda)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$idPembayaran, (int)$idAngsuran, $pokok, $bunga, $tagihan['denda']]);

        $alokasi[] = [
            'id_angsuran' => (int)$idAngsuran,
            'angsuran_ke' => (int)$a['angsuran_ke'],
            'pokok'       => $pokok,
            'bunga'       => $bunga,
            'denda'       => $tagihan['denda'],
            'total'       => $tagihan['total'],
        ];
        $tersedia = round($tersedia - $tagihan['total'], 2);
    }

    if (!$alokasi) {
        throw new RuntimeException(
            'Nominal pembayaran kurang dari tagihan. Minimal ' . rupiah($tagihanPertama['total']) . '.'
        );
    }

    $sisa = max(0.0, round($tersedia, 2));
    $db->prepare('UPDATE kredit SET saldo_lebih = ? WHERE id_kredit = ?')
        ->execute([$sisa, (int)$p['id_kredit']]);
    $db->prepare(
        "UPDATE pembayaran
         SET status = 'diterima', kelebihan = ?, diverifikasi_oleh = ?, diverifikasi_pada = NOW()
         WHERE id_pembayaran = ?"
    )->execute([$sisa, $idUser, $idPembayaran]);

    catat_jurnal(
        $db,
        $tanggal,
        'kas',
        'masuk',
        'pembayaran_angsuran',
        $nominal,
        'pembayaran',
        $idPembayaran,
        'Pembayaran angsuran #' . (int)$p['angsuran_ke'] . ' kredit #' . (int)$p['id_kredit']
    );

    $db->prepare(
        "UPDATE kredit k SET k.status = 'lunas'
         WHERE k.id_kredit = ? AND k.status IN ('aktif','macet')
           AND NOT EXISTS (SELECT 1 FROM angsuran a
                           WHERE a.id_kredit = k.id_kredit AND a.status = 'belum_lunas')"
    )->execute([(int)$p['id_kredit']]);

    return [
        'nominal'      => $nominal,
        'alokasi'      => $alokasi,
        'sisa'         => $sisa,
        'jumlah_lunas' => count($alokasi),
    ];
}

function label_status_kredit(string $status): string
{
    $peta = [
        'diajukan'  => 'Menunggu Verifikasi',
        'disetujui' => 'Disetujui',
        'ditolak'   => 'Ditolak',
        'aktif'     => 'Aktif',
        'lunas'     => 'Lunas',
        'macet'     => 'Macet',
    ];
    return $peta[$status] ?? $status;
}

function warna_status_kredit(string $status): string
{
    $peta = [
        'diajukan'  => 'badge-kuning',
        'disetujui' => 'badge-biru',
        'ditolak'   => 'badge-merah',
        'aktif'     => 'badge-hijau',
        'lunas'     => 'badge-abu',
        'macet'     => 'badge-merah',
    ];
    return $peta[$status] ?? 'badge-abu';
}

function label_status_pembayaran(string $status): string
{
    $peta = ['menunggu' => 'Menunggu Verifikasi', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak'];
    return $peta[$status] ?? $status;
}

function warna_status_pembayaran(string $status): string
{
    $peta = ['menunggu' => 'badge-kuning', 'diterima' => 'badge-hijau', 'ditolak' => 'badge-merah'];
    return $peta[$status] ?? 'badge-abu';
}

/* ---------- Paginasi ---------- */

/**
 * Kembalikan [offset, perHalaman] untuk query + nomor halaman dari GET.
 */
function paginasi(int $total, int $perHalaman = 15): array
{
    $halaman = max(1, (int)($_GET['halaman'] ?? 1));
    $offset  = ($halaman - 1) * $perHalaman;
    if ($offset >= $total && $total > 0) {
        $halaman = (int)ceil($total / $perHalaman);
        $offset  = ($halaman - 1) * $perHalaman;
    }
    return [$offset, $halaman];
}

/**
 * Tampilkan tautan halaman. $tambahan = parameter GET lain yang dipertahankan.
 */
function tautan_paginasi(int $total, int $perHalaman, int $halamanAktif, array $tambahan = []): void
{
    $totalHalaman = (int)ceil($total / $perHalaman);
    if ($totalHalaman <= 1) {
        return;
    }
    $url = function ($h) use ($tambahan) {
        return '?' . http_build_query($tambahan + ['halaman' => $h]);
    };
    echo '<nav class="paginasi" aria-label="Halaman">';
    if ($halamanAktif > 1) {
        echo '<a href="' . e($url($halamanAktif - 1)) . '">Sebelumnya</a>';
    }
    echo '<span>Halaman ' . $halamanAktif . ' dari ' . $totalHalaman . '</span>';
    if ($halamanAktif < $totalHalaman) {
        echo '<a href="' . e($url($halamanAktif + 1)) . '">Berikutnya</a>';
    }
    echo '</nav>';
}

/* ---------- Kode nasabah ---------- */

/**
 * Nomor urut berikutnya berdasarkan kode terbesar yang ada.
 * Tidak memakai COUNT(*) agar kode tidak bentrok setelah data dihapus.
 */
function kode_nasabah_berikutnya(): string
{
    $max = (int)db()->query(
        'SELECT COALESCE(MAX(CAST(SUBSTRING(kode_nasabah, 5) AS UNSIGNED)), 0) FROM nasabah'
    )->fetchColumn();

    return 'NSB-' . str_pad((string)($max + 1), 4, '0', STR_PAD_LEFT);
}

/* ---------- Notifikasi in-app ---------- */

/**
 * Bungkus isi notifikasi dengan template formal yang bisa diubah
 * lewat Pengaturan. Placeholder: {koperasi} dan {pesan}.
 */
function notifikasi_pesan(string $pesan): string
{
    $template = pengaturan('template_notifikasi');
    if ($template === '') {
        $template = '[{koperasi}] {pesan} Terima kasih.';
    }
    return strtr($template, [
        '{koperasi}' => pengaturan('nama_koperasi'),
        '{pesan}'    => trim($pesan),
    ]);
}

/**
 * Validasi pesan wajib yang ditulis admin untuk nasabah.
 * Mengembalikan pesan error, atau null bila valid.
 */
function validasi_pesan_admin(string $pesan, int $min = 10, int $max = 500): ?string
{
    $pesan = trim($pesan);
    if (mb_strlen($pesan) < $min) {
        return 'Pesan untuk nasabah wajib diisi minimal ' . $min . ' karakter.';
    }
    if (mb_strlen($pesan) > $max) {
        return 'Pesan untuk nasabah maksimal ' . $max . ' karakter.';
    }
    return null;
}

/**
 * Simpan satu notifikasi. Melempar exception bila gagal, sehingga
 * pemanggil bisa memasukkan notifikasi ke transaksi database yang sama.
 */
function notifikasi_simpan(
    int $idUser,
    string $jenis,
    string $judul,
    string $isi,
    ?string $tautan = null,
    ?string $refTabel = null,
    ?int $refId = null
): void {
    db()->prepare(
        'INSERT INTO notifikasi
         (id_user, jenis, judul, pesan, tautan, referensi_tabel, referensi_id)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $idUser,
        $jenis,
        mb_substr($judul, 0, 150),
        notifikasi_pesan($isi),
        $tautan,
        $refTabel,
        $refId,
    ]);
}

/**
 * Kirim satu notifikasi tanpa menggagalkan transaksi bisnis.
 */
function notifikasi_kirim(
    int $idUser,
    string $jenis,
    string $judul,
    string $isi,
    ?string $tautan = null,
    ?string $refTabel = null,
    ?int $refId = null
): bool {
    try {
        notifikasi_simpan($idUser, $jenis, $judul, $isi, $tautan, $refTabel, $refId);
        return true;
    } catch (Throwable $ex) {
        return false;
    }
}

/**
 * Notifikasi wajib: dipakai untuk aksi admin yang harus memberi tahu
 * nasabah. Kegagalan akan melempar exception agar transaksi rollback.
 */
function notifikasi_kirim_wajib(
    int $idUser,
    string $jenis,
    string $judul,
    string $isi,
    ?string $tautan = null,
    ?string $refTabel = null,
    ?int $refId = null
): void {
    notifikasi_simpan($idUser, $jenis, $judul, $isi, $tautan, $refTabel, $refId);
}

/**
 * Kirim notifikasi ke semua admin aktif. Saat ini hanya satu admin,
 * tetapi loop ini tetap benar bila suatu saat ada admin lain.
 */
function notifikasi_kirim_admin(
    string $jenis,
    string $judul,
    string $isi,
    ?string $tautan = null,
    ?string $refTabel = null,
    ?int $refId = null
): void {
    try {
        $admins = db()->query(
            "SELECT id_user FROM users WHERE role = 'admin' AND status = 'aktif'"
        )->fetchAll();
        foreach ($admins as $admin) {
            notifikasi_kirim((int)$admin['id_user'], $jenis, $judul, $isi,
                $tautan, $refTabel, $refId);
        }
    } catch (Throwable $ex) {
        // Diamkan: notifikasi bukan jalur kritis.
    }
}

function notifikasi_belum_dibaca(int $idUser): int
{
    try {
        $stmt = db()->prepare(
            'SELECT COUNT(*) FROM notifikasi WHERE id_user = ? AND dibaca_pada IS NULL'
        );
        $stmt->execute([$idUser]);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}

/**
 * Buat pengingat in-app untuk angsuran yang mendekati atau sudah
 * melewati jatuh tempo. Satu pengingat per angsuran per anggota.
 */
function notifikasi_jatuh_tempo(int $idUser, int $idNasabah): void
{
    try {
        $batas = max(1, (int)pengaturan('batas_notifikasi_hari'));
        $stmt = db()->prepare(
            "SELECT a.id_angsuran, a.angsuran_ke, a.jumlah, a.jatuh_tempo
             FROM angsuran a
             JOIN kredit k ON k.id_kredit = a.id_kredit
             WHERE k.id_nasabah = ?
               AND a.status = 'belum_lunas'
               AND k.status IN ('aktif','macet')
               AND a.jatuh_tempo <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
               AND NOT EXISTS (
                   SELECT 1 FROM notifikasi n
                   WHERE n.id_user = ? AND n.jenis = 'jatuh_tempo'
                     AND n.referensi_tabel = 'angsuran'
                     AND n.referensi_id = a.id_angsuran
               )
             ORDER BY a.jatuh_tempo ASC
             LIMIT 5"
        );
        $stmt->execute([$idNasabah, $batas, $idUser]);

        foreach ($stmt->fetchAll() as $a) {
            $lewat = $a['jatuh_tempo'] < date('Y-m-d');
            notifikasi_kirim(
                $idUser,
                'jatuh_tempo',
                'Pengingat angsuran ke-' . (int)$a['angsuran_ke'],
                ($lewat ? 'Angsuran ke-' : 'Angsuran ke-') . (int)$a['angsuran_ke']
                    . ' sebesar ' . rupiah($a['jumlah'])
                    . ($lewat ? ' telah melewati jatuh tempo ' : ' akan jatuh tempo pada ')
                    . tanggal_id($a['jatuh_tempo']) . '.',
                '/nasabah/tunggakan.php',
                'angsuran',
                (int)$a['id_angsuran']
            );
        }
    } catch (Throwable $ex) {
        // Diamkan bila tabel belum dimigrasikan.
    }
}

/* ---------- Dokumen anggota ---------- */

/**
 * Simpan foto/PDF dokumen anggota. Folder: uploads/dokumen.
 * Jenis yang diizinkan: ktp, kk, jaminan.
 */
function upload_dokumen(array $file, string $jenis): array
{
    if (!in_array($jenis, ['ktp', 'kk', 'jaminan'], true)) {
        return [false, 'Jenis dokumen tidak dikenal.'];
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [false, 'Pilih berkas dokumen terlebih dahulu.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [false, 'Gagal membaca berkas, coba lagi.'];
    }
    if ($file['size'] > MAX_DOKUMEN_BYTES) {
        return [false, 'Ukuran berkas maksimal ' . (MAX_DOKUMEN_BYTES / 1024 / 1024) . ' MB.'];
    }

    $allowed = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'application/pdf' => 'pdf',
    ];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        return [false, 'Format berkas harus JPG, PNG, atau PDF.'];
    }

    $folder = UPLOAD_DIR . '/dokumen';
    if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
        return [false, 'Folder dokumen tidak bisa dibuat di server.'];
    }

    $nama = 'dokumen-' . $jenis . '-' . date('Ymd-His') . '-'
        . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $folder . '/' . $nama)) {
        return [false, 'Berkas gagal disimpan, coba lagi.'];
    }
    return [true, $nama];
}

function hapus_dokumen_lama(?string $namaFile): void
{
    if (!$namaFile) {
        return;
    }
    $path = UPLOAD_DIR . '/dokumen/' . basename($namaFile);
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Ambil dokumen satu anggota, diindeks per jenis (ktp/kk/jaminan).
 *
 * @return array<string, array<string, mixed>>
 */
function dokumen_nasabah(int $idNasabah): array
{
    try {
        $stmt = db()->prepare(
            'SELECT * FROM dokumen_nasabah WHERE id_nasabah = ? ORDER BY jenis ASC'
        );
        $stmt->execute([$idNasabah]);
        $hasil = [];
        foreach ($stmt->fetchAll() as $d) {
            $hasil[$d['jenis']] = $d;
        }
        return $hasil;
    } catch (Throwable $ex) {
        return [];
    }
}

/**
 * Daftar dokumen wajib untuk pengajuan kredit.
 *
 * @return array<string, string>
 */
function dokumen_wajib(): array
{
    return [
        'ktp'     => 'KTP',
        'kk'      => 'Kartu Keluarga',
        'jaminan' => 'Jaminan',
    ];
}

/**
 * Cek apakah berkas fisik dokumen benar-benar ada.
 */
function dokumen_file_ada(array $dokumen): bool
{
    $nama = basename((string)($dokumen['nama_file'] ?? ''));
    if ($nama === '') {
        return false;
    }
    $path = UPLOAD_DIR . '/dokumen/' . $nama;
    return is_file($path) && filesize($path) > 0;
}

/**
 * Jumlah dokumen wajib yang sudah lengkap dan berkasnya ada (maksimal 3).
 */
function dokumen_terisi(array $dokumen): int
{
    $jumlah = 0;
    foreach (array_keys(dokumen_wajib()) as $jenis) {
        if (!empty($dokumen[$jenis]) && dokumen_file_ada($dokumen[$jenis])) {
            $jumlah++;
        }
    }
    return $jumlah;
}

/**
 * Daftar dokumen wajib yang belum ada atau berkasnya hilang.
 *
 * @return array<string, string> jenis => label
 */
function dokumen_kurang(int $idNasabah): array
{
    $dimiliki = dokumen_nasabah($idNasabah);
    $kurang = [];
    foreach (dokumen_wajib() as $jenis => $label) {
        $dokumen = $dimiliki[$jenis] ?? null;
        if (!$dokumen || !dokumen_file_ada($dokumen)) {
            $kurang[$jenis] = $label;
        }
    }
    return $kurang;
}

/* ---------- Lampiran laporan kendala ---------- */

/**
 * Normalisasi $_FILES['lampiran'] yang berupa array (multiple upload)
 * menjadi daftar file biasa.
 *
 * @return array<int, array{name:string,type:string,tmp_name:string,error:int,size:int}>
 */
function normalisasi_upload_array(array $files): array
{
    if (!isset($files['name'])) {
        return [];
    }
    if (!is_array($files['name'])) {
        return [$files];
    }

    $hasil = [];
    foreach ($files['name'] as $i => $nama) {
        $hasil[] = [
            'name'     => $nama,
            'type'     => $files['type'][$i] ?? '',
            'tmp_name' => $files['tmp_name'][$i] ?? '',
            'error'    => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $files['size'][$i] ?? 0,
        ];
    }
    return $hasil;
}

/**
 * Simpan satu lampiran laporan kendala. Folder: uploads/lampiran_pengaduan.
 * Format JPG, PNG, atau PDF, maksimal 5 MB.
 *
 * @return array{0: bool, 1: string}
 */
function upload_lampiran_pengaduan(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [false, 'Tidak ada berkas lampiran.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [false, 'Gagal membaca berkas lampiran, coba lagi.'];
    }
    if ($file['size'] > MAX_DOKUMEN_BYTES) {
        return [false, 'Ukuran setiap lampiran maksimal ' . (MAX_DOKUMEN_BYTES / 1024 / 1024) . ' MB.'];
    }

    $allowed = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'application/pdf' => 'pdf',
    ];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        return [false, 'Lampiran harus berupa JPG, PNG, atau PDF.'];
    }

    $folder = UPLOAD_DIR . '/lampiran_pengaduan';
    if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
        return [false, 'Folder lampiran tidak bisa dibuat di server.'];
    }

    $nama = 'lampiran-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $folder . '/' . $nama)) {
        return [false, 'Berkas lampiran gagal disimpan, coba lagi.'];
    }
    return [true, $nama];
}

function hapus_lampiran_pengaduan(?string $namaFile): void
{
    if (!$namaFile) {
        return;
    }
    $path = UPLOAD_DIR . '/lampiran_pengaduan/' . basename($namaFile);
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Ambil semua lampiran satu pengajuan.
 *
 * @return array<int, array<string, mixed>>
 */
function lampiran_pengajuan(int $idPengajuan): array
{
    try {
        $stmt = db()->prepare(
            'SELECT * FROM pengajuan_lampiran WHERE id_pengajuan = ? ORDER BY id_lampiran ASC'
        );
        $stmt->execute([$idPengajuan]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/* ---------- Terbilang untuk dokumen resmi ---------- */

function terbilang(float|int $angka): string
{
    $angka = (int)round((float)$angka);
    if ($angka < 0) {
        return 'minus ' . terbilang(-$angka);
    }
    if ($angka === 0) {
        return 'nol';
    }

    $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh',
               'delapan', 'sembilan', 'sepuluh', 'sebelas'];
    if ($angka < 12) {
        return $satuan[$angka];
    }
    if ($angka < 20) {
        return terbilang($angka - 10) . ' belas';
    }
    if ($angka < 100) {
        return terbilang(intdiv($angka, 10)) . ' puluh'
            . ($angka % 10 ? ' ' . terbilang($angka % 10) : '');
    }
    if ($angka < 200) {
        return 'seratus' . ($angka % 100 ? ' ' . terbilang($angka % 100) : '');
    }
    if ($angka < 1000) {
        return terbilang(intdiv($angka, 100)) . ' ratus'
            . ($angka % 100 ? ' ' . terbilang($angka % 100) : '');
    }
    if ($angka < 2000) {
        return 'seribu' . ($angka % 1000 ? ' ' . terbilang($angka % 1000) : '');
    }
    if ($angka < 1000000) {
        return terbilang(intdiv($angka, 1000)) . ' ribu'
            . ($angka % 1000 ? ' ' . terbilang($angka % 1000) : '');
    }
    if ($angka < 1000000000) {
        return terbilang(intdiv($angka, 1000000)) . ' juta'
            . ($angka % 1000000 ? ' ' . terbilang($angka % 1000000) : '');
    }
    if ($angka < 1000000000000) {
        return terbilang(intdiv($angka, 1000000000)) . ' miliar'
            . ($angka % 1000000000 ? ' ' . terbilang($angka % 1000000000) : '');
    }
    return terbilang(intdiv($angka, 1000000000000)) . ' triliun'
        . ($angka % 1000000000000 ? ' ' . terbilang($angka % 1000000000000) : '');
}

function terbilang_rupiah(float|int $angka): string
{
    return ucfirst(trim(terbilang($angka))) . ' rupiah';
}

/* ---------- Ikon (SVG inline, satu set stroke konsisten) ----------
   Satu set ikon garis tipis dipilih agar tampilan cocok dengan
   prototipe; glyph-nya relevan dengan isi tiap menu.             */

function ikon(string $nama, int $ukuran = 20): string
{
    static $ikon = [
        'beranda'    => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/>',
        'saldo'      => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><circle cx="16.5" cy="14.5" r="1.5"/>',
        'transaksi'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'tunggakan'  => '<path d="M12 4 2.5 20h19z"/><path d="M12 10v4"/><circle cx="12" cy="17" r=".6" fill="currentColor"/>',
        'menu'       => '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
        'kredit'     => '<path d="M3 10h14a3 3 0 0 1 0 6H8"/><path d="M3 10l4-4M3 10l4 4"/>',
        'pengajuan'  => '<path d="M14 3H7a1.5 1.5 0 0 0-1.5 1.5v15A1.5 1.5 0 0 0 7 21h10a1.5 1.5 0 0 0 1.5-1.5V7.5z"/><path d="M14 3v4.5h4.5"/><path d="M12 11v6M9 14h6"/>',
        'profil'     => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c1.5-3.5 4-5 7-5s5.5 1.5 7 5"/>',
        'dokumen'    => '<path d="M14 3H7a1.5 1.5 0 0 0-1.5 1.5v15A1.5 1.5 0 0 0 7 21h10a1.5 1.5 0 0 0 1.5-1.5V7.5z"/><path d="M14 3v4.5h4.5"/><path d="m8.5 14 2 2 4-4"/>',
        'keluar'     => '<path d="M9 4H5.5A1.5 1.5 0 0 0 4 5.5v13A1.5 1.5 0 0 0 5.5 20H9"/><path d="M14 8l4 4-4 4M18 12H8"/>',
        'users'      => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c1.3-3.3 3.4-5 6-5s4.7 1.7 6 5"/><path d="M16 5a3.5 3.5 0 0 1 0 6M17.5 15.4c2 .6 3.3 2 4 4.6"/>',
        'rekening'   => '<path d="M4 9h16v11H4z"/><path d="M4 9l8-5 8 5"/><path d="M8 13h8"/>',
        'kas'        => '<rect x="3" y="7" width="18" height="12" rx="2"/><path d="M3 11h18"/><path d="M7 15h4"/>',
        'verifikasi' => '<circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 5-5"/>',
        'pengaduan'  => '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9h8M8 12.5h5"/>',
        'laporan'    => '<path d="M4 20h16"/><path d="M7 20V10M12 20V4M17 20v-7"/>',
        'pengaturan' => '<circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1.2l2-1.5-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.7a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.5a7 7 0 0 0 0 2.4l-2 1.5 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.7a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.5c.06-.4.1-.8.1-1.2z"/>',
        'lonceng'    => '<path d="M6 16v-5a6 6 0 0 1 12 0v5l1.5 2.5h-15z"/><path d="M10 21a2 2 0 0 0 4 0"/>',
        'kembali'    => '<path d="M10 19l-7-7 7-7"/><path d="M3 12h18"/>',
        'tambah'     => '<path d="M12 5v14M5 12h14"/>',
        'edit'       => '<path d="M4 20h4L20 8l-4-4L4 16z"/><path d="M13.5 6.5 17.5 10.5"/>',
        'kirim'      => '<path d="M3 11 21 4l-6 16-4-7z"/><path d="M11 13l10-9"/>',
        'cari'       => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'unduh'      => '<path d="M12 4v11"/><path d="m7 11 5 5 5-5"/><path d="M4 20h16"/>',
        'cetak'      => '<path d="M7 8V3h10v5"/><rect x="4" y="8" width="16" height="8" rx="1.5"/><path d="M7 13h10v8H7z"/>',
        'wajib'      => '<path d="M12 3a9 9 0 1 0 9 9"/><path d="M12 7v5l3 3"/><path d="M17 3h4v4"/><path d="M21 3l-4.5 4.5"/>',
        'pokok'      => '<path d="M12 3 4 7v6c0 4.5 3.5 7.5 8 8 4.5-.5 8-3.5 8-8V7z"/><path d="m9 12 2 2 4-4"/>',
    ];
    $d = $ikon[$nama] ?? $ikon['menu'];
    return '<svg class="ikon" width="' . $ukuran . '" height="' . $ukuran
        . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}
