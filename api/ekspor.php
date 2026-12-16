<?php
/* =====================================================================
   ekspor.php - TAMBAHAN BARU (tidak mengubah file lama).
   Ekspor data ke Excel (.xlsx) dan PDF, sesuai PRO-15 (Penjualan
   Sederhana Warung/Kantin): rekap penjualan harian/bulanan, omzet,
   produk terjual + stok saat ini, riwayat transaksi, daftar produk.

   Pemakaian (GET):
     api/ekspor.php?jenis=laporan&format=xlsx|pdf&periode=harian|bulanan&tanggal=YYYY-MM-DD
     api/ekspor.php?jenis=riwayat&format=xlsx|pdf&tanggal=YYYY-MM-DD   (atau &q=nomor transaksi)
     api/ekspor.php?jenis=produk&format=xlsx|pdf[&q=kata kunci][&kategori=Nama]

   Hak akses sama dengan fitur aslinya:
     laporan -> kasir_admin & pemilik | riwayat, produk -> kasir_admin
   Semua angka diambil dari database (view yang sudah ada), bukan diketik manual.
   ===================================================================== */
require 'koneksi.php';
require __DIR__ . '/ekspor_xlsx.php';
require __DIR__ . '/ekspor_pdf.php';

const EKS_BULAN = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
const EKS_HARI  = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];

function eks_tgl(string $ymd): string { [$y, $m, $d] = explode('-', substr($ymd, 0, 10)); return (int)$d . ' ' . EKS_BULAN[(int)$m - 1] . ' ' . $y; }
function eks_jam(string $dt): string { return date('H.i', strtotime($dt)); }

/* ---------- LAPORAN PENJUALAN (FR-07) ---------- */
function doc_laporan(mysqli $k, array $u): array {
    $per = ($_GET['periode'] ?? 'harian') === 'bulanan' ? 'bulanan' : 'harian';
    $tgl = $_GET['tanggal'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) gagal('Format tanggal tidak valid.');
    $bulan = substr($tgl, 0, 7); $awal = $bulan . '-01'; $akhir = date('Y-m-t', strtotime($awal));
    [$dari, $sampai] = $per === 'bulanan' ? [$awal, $akhir] : [$tgl, $tgl];

    $r = $per === 'bulanan'
        ? ambil_semua($k, "SELECT jumlah_transaksi, omzet, jumlah_item FROM v_rekap_bulanan WHERE bulan = ?", 's', [$bulan])
        : ambil_semua($k, "SELECT jumlah_transaksi, omzet, jumlah_item FROM v_rekap_harian WHERE tanggal = ?", 's', [$tgl]);
    $n = $r ? (int)$r[0]['jumlah_transaksi'] : 0; $omzet = $r ? (int)$r[0]['omzet'] : 0; $item = $r ? (int)$r[0]['jumlah_item'] : 0;

    $label = $per === 'harian' ? EKS_HARI[(int)date('w', strtotime($tgl))] . ', ' . eks_tgl($tgl)
                               : EKS_BULAN[(int)substr($tgl, 5, 2) - 1] . ' ' . substr($tgl, 0, 4);

    $prod = ambil_semua($k,
        "SELECT vt.kode_produk, vt.nama_produk, vt.nama_kategori, SUM(vt.jumlah_terjual) AS q, SUM(vt.total_penjualan) AS t, p.stok
           FROM v_produk_terjual vt JOIN produk p ON p.id_produk = vt.id_produk
          WHERE vt.tanggal BETWEEN ? AND ?
          GROUP BY vt.id_produk, vt.kode_produk, vt.nama_produk, vt.nama_kategori, p.stok
          ORDER BY q DESC, vt.nama_produk", 'ss', [$dari, $sampai]);
    $baris = []; $no = 1; $sq = 0; $st = 0;
    foreach ($prod as $p) {
        $baris[] = [$no++, $p['kode_produk'], $p['nama_produk'], $p['nama_kategori'], (int)$p['q'], (int)$p['t'], (int)$p['stok']];
        $sq += (int)$p['q']; $st += (int)$p['t'];
    }
    $sheets = [[
        'nama' => 'Produk Terjual', 'judul' => 'Rincian Produk Terjual (urut jumlah terjual)',
        'kolom' => [['l'=>'No','w'=>4,'t'=>'no'], ['l'=>'Kode','w'=>9,'t'=>'teks'], ['l'=>'Nama Produk','w'=>22,'t'=>'teks'], ['l'=>'Kategori','w'=>12,'t'=>'teks'],
                    ['l'=>'Jumlah Terjual','w'=>11,'t'=>'int'], ['l'=>'Total Penjualan','w'=>14,'t'=>'rp'], ['l'=>'Stok Saat Ini','w'=>10,'t'=>'int']],
        'baris' => $baris, 'foot' => $baris ? ['Total', '', count($baris) . ' produk', '', $sq, $st, ''] : null,
    ]];

    if ($per === 'bulanan') {
        $h = ambil_semua($k, "SELECT tanggal, jumlah_transaksi, jumlah_item, omzet FROM v_rekap_harian WHERE tanggal BETWEEN ? AND ? ORDER BY tanggal", 'ss', [$dari, $sampai]);
        $b = []; $no = 1; $a = 0; $c = 0; $d = 0;
        foreach ($h as $x) {
            $b[] = [$no++, eks_tgl($x['tanggal']), (int)$x['jumlah_transaksi'], (int)$x['jumlah_item'], (int)$x['omzet']];
            $a += (int)$x['jumlah_transaksi']; $c += (int)$x['jumlah_item']; $d += (int)$x['omzet'];
        }
        $sheets[] = [
            'nama' => 'Rekap Harian', 'judul' => 'Rekap Penjualan per Hari',
            'kolom' => [['l'=>'No','w'=>4,'t'=>'no'], ['l'=>'Tanggal','w'=>18,'t'=>'teks'], ['l'=>'Jumlah Transaksi','w'=>12,'t'=>'int'], ['l'=>'Produk Terjual','w'=>12,'t'=>'int'], ['l'=>'Omzet','w'=>16,'t'=>'rp']],
            'baris' => $b, 'foot' => $b ? ['Total', '', $a, $c, $d] : null,
        ];
    } else {
        $t = ambil_semua($k,
            "SELECT pj.no_transaksi, pj.tanggal, COALESCE(u.nama_lengkap,'-') AS kasir, pj.total,
                    (SELECT COALESCE(SUM(qty),0) FROM detail_penjualan WHERE id_penjualan = pj.id_penjualan) AS item
               FROM penjualan pj LEFT JOIN pengguna u ON u.id_pengguna = pj.id_pengguna
              WHERE DATE(pj.tanggal) = ? ORDER BY pj.tanggal, pj.id_penjualan", 's', [$tgl]);
        $b = []; $no = 1; $ti = 0; $tt = 0;
        foreach ($t as $x) { $b[] = [$no++, $x['no_transaksi'], eks_jam($x['tanggal']), $x['kasir'], (int)$x['item'], (int)$x['total']]; $ti += (int)$x['item']; $tt += (int)$x['total']; }
        $sheets[] = [
            'nama' => 'Daftar Transaksi', 'judul' => 'Daftar Transaksi pada Tanggal Ini',
            'kolom' => [['l'=>'No','w'=>4,'t'=>'no'], ['l'=>'No. Transaksi','w'=>16,'t'=>'teks'], ['l'=>'Waktu','w'=>8,'t'=>'tengah'], ['l'=>'Kasir','w'=>16,'t'=>'teks'], ['l'=>'Item','w'=>8,'t'=>'int'], ['l'=>'Total','w'=>14,'t'=>'rp']],
            'baris' => $b, 'foot' => $b ? ['Total', '', '', '', $ti, $tt] : null,
        ];
    }
    return [
        'judul' => 'Laporan Penjualan ' . ($per === 'harian' ? 'Harian' : 'Bulanan'), 'sub' => 'Periode: ' . $label,
        'file'  => 'Laporan_Penjualan_' . ($per === 'harian' ? 'Harian_' . $tgl : 'Bulanan_' . $bulan),
        'kv'    => [['Total penjualan (omzet)', $omzet, 'rp'], ['Jumlah transaksi', $n, 'int'], ['Produk terjual (item)', $item, 'int'], ['Jenis produk terjual', count($prod), 'int']],
        'sheets' => $sheets,
    ];
}

/* ---------- RIWAYAT TRANSAKSI (FR-05) ---------- */
function doc_riwayat(mysqli $k, array $u): array {
    $q = trim($_GET['q'] ?? '');
    if ($q !== '') { $where = 'pj.no_transaksi LIKE ?'; $tipe = 's'; $par = ['%' . $q . '%']; $sub = 'Pencarian nomor transaksi: "' . $q . '"'; $nf = 'Pencarian'; }
    else {
        $tgl = $_GET['tanggal'] ?? date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) gagal('Format tanggal tidak valid.');
        $where = 'DATE(pj.tanggal) = ?'; $tipe = 's'; $par = [$tgl]; $sub = 'Tanggal penjualan: ' . eks_tgl($tgl); $nf = $tgl;
    }
    $tx = ambil_semua($k,
        "SELECT pj.id_penjualan AS id, pj.no_transaksi, pj.tanggal, pj.total, pj.uang_diterima, pj.kembalian,
                COALESCE(u.nama_lengkap,'-') AS kasir,
                (SELECT COALESCE(SUM(qty),0) FROM detail_penjualan WHERE id_penjualan = pj.id_penjualan) AS item
           FROM penjualan pj LEFT JOIN pengguna u ON u.id_pengguna = pj.id_pengguna
          WHERE $where ORDER BY pj.tanggal, pj.id_penjualan LIMIT 500", $tipe, $par);
    $b = []; $no = 1; $ti = 0; $tt = 0; $ids = [];
    foreach ($tx as $x) {
        $b[] = [$no++, $x['no_transaksi'], eks_tgl($x['tanggal']), eks_jam($x['tanggal']), $x['kasir'], (int)$x['item'], (int)$x['total'], (int)$x['uang_diterima'], (int)$x['kembalian']];
        $ti += (int)$x['item']; $tt += (int)$x['total']; $ids[] = (int)$x['id'];
    }
    $sheets = [[
        'nama' => 'Transaksi', 'judul' => 'Daftar Transaksi',
        'kolom' => [['l'=>'No','w'=>4,'t'=>'no'], ['l'=>'No. Transaksi','w'=>15,'t'=>'teks'], ['l'=>'Tanggal','w'=>14,'t'=>'teks'], ['l'=>'Waktu','w'=>7,'t'=>'tengah'], ['l'=>'Kasir','w'=>14,'t'=>'teks'],
                    ['l'=>'Item','w'=>6,'t'=>'int'], ['l'=>'Total','w'=>12,'t'=>'rp'], ['l'=>'Uang Diterima','w'=>12,'t'=>'rp'], ['l'=>'Kembalian','w'=>11,'t'=>'rp']],
        'baris' => $b, 'foot' => $b ? ['Total', '', '', '', '', $ti, $tt, '', ''] : null,
    ]];
    if ($ids) {
        $det = ambil_semua($k,
            "SELECT pj.no_transaksi, p.kode_produk, p.nama_produk, d.harga, d.qty, d.subtotal
               FROM detail_penjualan d JOIN penjualan pj ON pj.id_penjualan = d.id_penjualan JOIN produk p ON p.id_produk = d.id_produk
              WHERE d.id_penjualan IN (" . implode(',', $ids) . ") ORDER BY pj.tanggal, pj.id_penjualan, d.id_detail");
        $d = []; $no = 1; $sq = 0; $ss = 0;
        foreach ($det as $x) { $d[] = [$no++, $x['no_transaksi'], $x['kode_produk'], $x['nama_produk'], (int)$x['harga'], (int)$x['qty'], (int)$x['subtotal']]; $sq += (int)$x['qty']; $ss += (int)$x['subtotal']; }
        $sheets[] = [
            'nama' => 'Detail Item', 'judul' => 'Detail Item per Transaksi',
            'kolom' => [['l'=>'No','w'=>4,'t'=>'no'], ['l'=>'No. Transaksi','w'=>15,'t'=>'teks'], ['l'=>'Kode','w'=>9,'t'=>'teks'], ['l'=>'Produk','w'=>20,'t'=>'teks'], ['l'=>'Harga','w'=>11,'t'=>'rp'], ['l'=>'Qty','w'=>6,'t'=>'int'], ['l'=>'Subtotal','w'=>12,'t'=>'rp']],
            'baris' => $d, 'foot' => ['Total', '', '', '', '', $sq, $ss],
        ];
    }
    return [
        'judul' => 'Riwayat Transaksi Penjualan', 'sub' => $sub, 'file' => 'Riwayat_Transaksi_' . $nf,
        'kv' => [['Jumlah transaksi', count($tx), 'int'], ['Total penjualan', $tt, 'rp'], ['Total item terjual', $ti, 'int']],
        'sheets' => $sheets,
    ];
}

/* ---------- DAFTAR PRODUK & STOK (FR-01, FR-02) ---------- */
function doc_produk(mysqli $k, array $u): array {
    $q = trim($_GET['q'] ?? ''); $kat = trim($_GET['kategori'] ?? '');
    $sql = "SELECT kode_produk, nama_produk, nama_kategori, harga, stok, status_stok FROM v_produk WHERE 1=1";
    $tipe = ''; $par = [];
    if ($kat !== '') { $sql .= " AND nama_kategori = ?"; $tipe .= 's'; $par[] = $kat; }
    if ($q !== '')   { $sql .= " AND CONCAT(kode_produk, nama_produk, nama_kategori) LIKE ?"; $tipe .= 's'; $par[] = '%' . $q . '%'; }
    $sql .= " ORDER BY nama_kategori, kode_produk";
    $pr = ambil_semua($k, $sql, $tipe, $par);
    $b = []; $no = 1; $ts = 0; $men = 0; $hab = 0;
    foreach ($pr as $p) {
        $b[] = [$no++, $p['kode_produk'], $p['nama_produk'], $p['nama_kategori'], (int)$p['harga'], (int)$p['stok'], ucfirst($p['status_stok'])];
        $ts += (int)$p['stok']; if ($p['status_stok'] === 'menipis') $men++; if ($p['status_stok'] === 'habis') $hab++;
    }
    $rk = ambil_semua($k, "SELECT k.nama_kategori, COUNT(p.id_produk) AS jml, COALESCE(SUM(p.stok),0) AS stok
                             FROM kategori_produk k LEFT JOIN produk p ON p.id_kategori = k.id_kategori
                            GROUP BY k.id_kategori, k.nama_kategori ORDER BY k.nama_kategori");
    $c = []; $no = 1; $sj = 0; $ss = 0;
    foreach ($rk as $x) { $c[] = [$no++, $x['nama_kategori'], (int)$x['jml'], (int)$x['stok']]; $sj += (int)$x['jml']; $ss += (int)$x['stok']; }
    $ket = []; if ($kat !== '') $ket[] = 'Kategori: ' . $kat; if ($q !== '') $ket[] = 'Pencarian: "' . $q . '"';
    return [
        'judul' => 'Daftar Produk dan Stok', 'sub' => 'Per ' . eks_tgl(date('Y-m-d')) . ($ket ? ' | ' . implode(' | ', $ket) : ''),
        'file' => 'Daftar_Produk_Stok_' . date('Y-m-d'),
        'kv' => [['Jumlah produk', count($pr), 'int'], ['Total stok', $ts, 'int'], ['Stok menipis (<= 5)', $men, 'int'], ['Stok habis', $hab, 'int']],
        'sheets' => [
            [
                'nama' => 'Daftar Produk', 'judul' => 'Daftar Produk',
                'kolom' => [['l'=>'No','w'=>4,'t'=>'no'], ['l'=>'Kode','w'=>10,'t'=>'teks'], ['l'=>'Nama Produk','w'=>22,'t'=>'teks'], ['l'=>'Kategori','w'=>13,'t'=>'teks'], ['l'=>'Harga Jual','w'=>12,'t'=>'rp'], ['l'=>'Stok','w'=>8,'t'=>'int'], ['l'=>'Status Stok','w'=>11,'t'=>'tengah']],
                'baris' => $b, 'foot' => $b ? ['Total', '', '', '', '', $ts, ''] : null,
            ],
            [
                'nama' => 'Rekap Kategori', 'judul' => 'Rekap Stok per Kategori (semua produk)',
                'kolom' => [['l'=>'No','w'=>4,'t'=>'no'], ['l'=>'Kategori','w'=>20,'t'=>'teks'], ['l'=>'Jumlah Produk','w'=>12,'t'=>'int'], ['l'=>'Total Stok','w'=>12,'t'=>'int']],
                'baris' => $c, 'foot' => $c ? ['Total', '', $sj, $ss] : null,
            ],
        ],
    ];
}

/* ---------- PROSES ---------- */
$jenis  = $_GET['jenis'] ?? '';
$format = $_GET['format'] ?? '';
if (!in_array($jenis, ['laporan', 'riwayat', 'produk'], true)) gagal('Jenis ekspor tidak dikenal.');
if (!in_array($format, ['xlsx', 'pdf'], true)) gagal('Format ekspor harus xlsx atau pdf.');
$pengguna = wajib_login($jenis === 'laporan' ? ['kasir_admin', 'pemilik'] : ['kasir_admin']);

try {
    $doc = ['laporan' => 'doc_laporan', 'riwayat' => 'doc_riwayat', 'produk' => 'doc_produk'][$jenis]($koneksi, $pengguna);
    $doc['meta'] = 'Dicetak ' . eks_tgl(date('Y-m-d')) . ' ' . date('H.i') . ' WIB oleh ' . $pengguna['nama'] . ($pengguna['peran'] === 'pemilik' ? ' (Pemilik)' : ' (Admin / Kasir)');
    $nama = preg_replace('/[^A-Za-z0-9_\-]/', '_', $doc['file']);

    header('Cache-Control: no-store');
    if ($format === 'pdf') {
        $pdf = pdf_buat($doc);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nama . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    } else {
        $tmp = xlsx_buat($doc);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nama . '.xlsx"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp); @unlink($tmp);
    }
} catch (Throwable $e) {
    header('Content-Type: application/json; charset=utf-8');
    gagal('Gagal membuat file ekspor.', 500);
}
