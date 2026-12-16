<?php
/* Data master untuk halaman Ringkasan, Kasir, Produk, Kategori
   Tabel: kategori_produk, produk | View: v_produk, v_stok_rendah */
require 'koneksi.php';
wajib_login(['kasir_admin']);

$kategori = ambil_semua($koneksi,
    "SELECT k.id_kategori AS id, k.nama_kategori AS nama, COUNT(p.id_produk) AS jumlah
       FROM kategori_produk k LEFT JOIN produk p ON p.id_kategori = k.id_kategori
      GROUP BY k.id_kategori, k.nama_kategori ORDER BY k.id_kategori");
foreach ($kategori as &$k) { $k['id'] = (int)$k['id']; $k['jumlah'] = (int)$k['jumlah']; } unset($k);

$produk = ambil_semua($koneksi,
    "SELECT id_produk AS id, kode_produk AS code, nama_produk AS name, nama_kategori AS cat,
            id_kategori AS idk, harga AS price, stok AS stock, ikon AS icon
       FROM v_produk ORDER BY id_produk");
foreach ($produk as &$p) { $p['id'] = (int)$p['id']; $p['idk'] = (int)$p['idk'];
    $p['price'] = (int)$p['price']; $p['stock'] = (int)$p['stock']; } unset($p);

$rendah = ambil_semua($koneksi, "SELECT nama_produk AS name, stok AS stock FROM v_stok_rendah ORDER BY stok, nama_produk");
foreach ($rendah as &$r) { $r['stock'] = (int)$r['stock']; } unset($r);

keluar(['ok' => true, 'kategori' => $kategori, 'produk' => $produk,
        'stok_rendah' => $rendah, 'no_berikut' => nomor_berikut($koneksi)]);
