<?php
/* CRUD kategori (FR-01). Tabel: kategori_produk */
require 'koneksi.php';
wajib_login(['kasir_admin']);
$in = input();
$aksi = $in['aksi'] ?? '';

if ($aksi === 'simpan') {
    $id   = (int)($in['id'] ?? 0);
    $nama = trim($in['nama'] ?? '');
    if ($nama === '') gagal('Nama kategori wajib diisi.');
    if (panjang($nama) > 50) gagal('Nama kategori maksimal 50 karakter.');
    try {
        if ($id > 0) {
            $st = $koneksi->prepare("UPDATE kategori_produk SET nama_kategori = ? WHERE id_kategori = ?");
            $st->bind_param('si', $nama, $id);
        } else {
            $st = $koneksi->prepare("INSERT INTO kategori_produk (nama_kategori) VALUES (?)");
            $st->bind_param('s', $nama);
        }
        $st->execute();
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) gagal('Nama kategori sudah ada.');
        throw $e;
    }
    keluar(['ok' => true]);
}

if ($aksi === 'hapus') {
    $id = (int)($in['id'] ?? 0);
    try {
        $st = $koneksi->prepare("DELETE FROM kategori_produk WHERE id_kategori = ?");
        $st->bind_param('i', $id);
        $st->execute();
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1451) gagal('Kategori masih dipakai produk, tidak bisa dihapus.');
        throw $e;
    }
    keluar(['ok' => true]);
}
gagal('Aksi tidak dikenal.');
