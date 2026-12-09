<?php
/* CRUD produk (FR-02). Tabel: produk */
require 'koneksi.php';
wajib_login(['kasir_admin']);
$in = input();
$aksi = $in['aksi'] ?? '';

if ($aksi === 'simpan') {
    $id    = (int)($in['id'] ?? 0);
    $kode  = strtoupper(trim($in['kode'] ?? ''));
    $nama  = trim($in['nama'] ?? '');
    $idk   = (int)($in['id_kategori'] ?? 0);
    $harga = $in['harga'] ?? '';
    $stok  = $in['stok'] ?? '';

    if ($kode === '' || $nama === '') gagal('Kode dan nama produk wajib diisi.');
    if (panjang($kode) > 20)  gagal('Kode produk maksimal 20 karakter.');
    if (panjang($nama) > 100) gagal('Nama produk maksimal 100 karakter.');
    if (!is_numeric($harga) || $harga <= 0) gagal('Harga jual harus berupa angka lebih dari 0.');
    if (!is_numeric($stok) || $stok < 0 || (int)$stok != $stok) gagal('Stok harus berupa bilangan bulat, tidak boleh negatif.');
    if ($idk <= 0) gagal('Kategori wajib dipilih.');
    $harga = (int)$harga; $stok = (int)$stok;

    try {
        if ($id > 0) {
            $st = $koneksi->prepare("UPDATE produk SET id_kategori=?, kode_produk=?, nama_produk=?, harga=?, stok=? WHERE id_produk=?");
            $st->bind_param('issiii', $idk, $kode, $nama, $harga, $stok, $id);
        } else {
            $st = $koneksi->prepare("INSERT INTO produk (id_kategori, kode_produk, nama_produk, harga, stok) VALUES (?,?,?,?,?)");
            $st->bind_param('issii', $idk, $kode, $nama, $harga, $stok);
        }
        $st->execute();
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) gagal('Kode produk sudah dipakai produk lain.');
        if ($e->getCode() === 1452) gagal('Kategori tidak valid.');
        throw $e;
    }
    keluar(['ok' => true]);
}

if ($aksi === 'hapus') {
    $id = (int)($in['id'] ?? 0);
    try {
        $st = $koneksi->prepare("DELETE FROM produk WHERE id_produk = ?");
        $st->bind_param('i', $id);
        $st->execute();
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1451) gagal('Produk sudah pernah terjual, tidak bisa dihapus. Ubah stok menjadi 0 jika tidak dijual lagi.');
        throw $e;
    }
    keluar(['ok' => true]);
}
gagal('Aksi tidak dikenal.');
