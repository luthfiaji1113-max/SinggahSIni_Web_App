<?php
/* Laporan & Ringkasan Pemilik (FR-07)
   Semua angka diambil dari VIEW: v_rekap_harian, v_rekap_bulanan, v_produk_terjual
   Boleh diakses kasir_admin DAN pemilik (pemilik hanya lihat). */
require 'koneksi.php';
wajib_login(['kasir_admin', 'pemilik']);

$tgl = $_GET['tanggal'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) gagal('Format tanggal tidak valid.');
$bulan = substr($tgl, 0, 7);
$awal  = $bulan . '-01';
$akhir = date('Y-m-t', strtotime($awal));

function ringkas_harian(mysqli $k, string $tgl) {
    $r = ambil_semua($k, "SELECT jumlah_transaksi, omzet, jumlah_item FROM v_rekap_harian WHERE tanggal = ?", 's', [$tgl]);
    return $r ? ['n' => (int)$r[0]['jumlah_transaksi'], 'total' => (int)$r[0]['omzet'], 'items' => (int)$r[0]['jumlah_item']]
              : ['n' => 0, 'total' => 0, 'items' => 0];
}
function ringkas_bulanan(mysqli $k, string $bulan) {
    $r = ambil_semua($k, "SELECT jumlah_transaksi, omzet, jumlah_item FROM v_rekap_bulanan WHERE bulan = ?", 's', [$bulan]);
    return $r ? ['n' => (int)$r[0]['jumlah_transaksi'], 'total' => (int)$r[0]['omzet'], 'items' => (int)$r[0]['jumlah_item']]
              : ['n' => 0, 'total' => 0, 'items' => 0];
}
function produk_terjual(mysqli $k, string $dari, string $sampai) {
    $r = ambil_semua($k,
        "SELECT nama_produk AS n, nama_kategori AS c, SUM(jumlah_terjual) AS q, SUM(total_penjualan) AS t
           FROM v_produk_terjual WHERE tanggal BETWEEN ? AND ?
          GROUP BY id_produk, nama_produk, nama_kategori ORDER BY q DESC, n", 'ss', [$dari, $sampai]);
    foreach ($r as &$x) { $x['q'] = (int)$x['q']; $x['t'] = (int)$x['t']; } unset($x);
    return $r;
}

$mode = $_GET['mode'] ?? 'rekap';

if ($mode === 'rekap') {                     // halaman Laporan penjualan
    if (($_GET['periode'] ?? 'harian') === 'bulanan') {
        $s = ringkas_bulanan($koneksi, $bulan);
        $rows = produk_terjual($koneksi, $awal, $akhir);
    } else {
        $s = ringkas_harian($koneksi, $tgl);
        $rows = produk_terjual($koneksi, $tgl, $tgl);
    }
    keluar(['ok' => true] + $s + ['rows' => $rows]);
}

if ($mode === 'pemilik') {                   // halaman Ringkasan Pemilik
    $mulai = date('Y-m-d', strtotime($tgl . ' -6 days'));
    $mg = ambil_semua($koneksi, "SELECT tanggal, omzet FROM v_rekap_harian WHERE tanggal BETWEEN ? AND ?", 'ss', [$mulai, $tgl]);
    $minggu = [];
    foreach ($mg as $m) $minggu[$m['tanggal']] = (int)$m['omzet'];
    keluar(['ok' => true, 'hari' => ringkas_harian($koneksi, $tgl), 'bulan' => ringkas_bulanan($koneksi, $bulan),
            'minggu' => (object)$minggu, 'top' => produk_terjual($koneksi, $tgl, $tgl)]);
}
gagal('Mode tidak dikenal.');
