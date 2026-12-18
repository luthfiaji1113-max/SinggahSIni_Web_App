<?php
/* =====================================================================
   penjualan_ubah.php - TAMBAHAN BARU (tidak mengubah file lama).
   Melengkapi CRUD transaksi penjualan: UPDATE (ubah transaksi).
   Create = penjualan.php (aksi simpan), Read = penjualan.php (GET),
   Delete = penjualan.php (aksi hapus), Update = file ini.

   Body JSON: { id, uang_diterima, items: [ {id: id_produk, qty} ... ] }

   Aturan:
   - Seluruh proses dalam SATU transaksi database (gagal = batal semua).
   - Stok lama dikembalikan, lalu stok baru dikurangi, sehingga stok
     selalu konsisten dengan detail transaksi (FR-04).
   - qty harus bilangan bulat > 0 dan tidak melebihi stok yang tersedia
     (stok sekarang + jumlah yang sudah ada di transaksi ini) (FR-06).
   - Item lama tetap memakai harga saat transaksi; item baru memakai
     harga produk saat ini.
   - Minimal satu item (untuk menghapus semuanya, pakai Batalkan transaksi).
   - Nomor transaksi, tanggal, dan kasir tidak berubah.
   ===================================================================== */
require 'koneksi.php';
wajib_login(['kasir_admin']);
$in = input();

$id    = (int)($in['id'] ?? 0);
$items = $in['items'] ?? [];
$uang  = $in['uang_diterima'] ?? 0;

if ($id <= 0) gagal('Transaksi tidak valid.');
if (!is_array($items) || !$items) gagal('Pilih minimal satu produk. Untuk menghapus seluruh transaksi, gunakan Batalkan transaksi.');
if (!is_numeric($uang)) gagal('Uang diterima harus berupa angka.');
$uang = (int)$uang;

/* gabungkan item kembar + validasi qty > 0 */
$baru = [];
foreach ($items as $it) {
    $pid = (int)($it['id'] ?? 0); $qty = $it['qty'] ?? 0;
    if ($pid <= 0 || !is_numeric($qty) || (int)$qty != $qty || $qty <= 0) gagal('Jumlah (qty) harus lebih dari 0.');
    $baru[$pid] = ($baru[$pid] ?? 0) + (int)$qty;
}

$koneksi->begin_transaction();
try {
    $ada = ambil_semua($koneksi, "SELECT id_penjualan FROM penjualan WHERE id_penjualan = ? FOR UPDATE", 'i', [$id]);
    if (!$ada) throw new RuntimeException('Transaksi tidak ditemukan.');

    /* detail lama */
    $lama = []; $hargaLama = [];
    foreach (ambil_semua($koneksi, "SELECT id_produk, qty, harga FROM detail_penjualan WHERE id_penjualan = ? FOR UPDATE", 'i', [$id]) as $d) {
        $lama[(int)$d['id_produk']]      = (int)$d['qty'];
        $hargaLama[(int)$d['id_produk']] = (int)$d['harga'];
    }

    /* semua produk yang terlibat, diurutkan agar tidak terjadi deadlock */
    $semua = array_unique(array_merge(array_keys($lama), array_keys($baru)));
    sort($semua);

    $baris = []; $total = 0; $perubahanStok = [];
    foreach ($semua as $pid) {
        $r = ambil_semua($koneksi, "SELECT nama_produk, harga, stok FROM produk WHERE id_produk = ? FOR UPDATE", 'i', [$pid]);
        if (!$r) throw new RuntimeException('Produk tidak ditemukan.');
        $p = $r[0];
        $qLama = $lama[$pid] ?? 0; $qBaru = $baru[$pid] ?? 0;
        $tersedia = (int)$p['stok'] + $qLama;                       // stok sekarang + yang sudah ada di transaksi ini
        if ($qBaru > $tersedia) throw new RuntimeException('Stok ' . $p['nama_produk'] . ' hanya ' . $tersedia . '.');
        $perubahanStok[$pid] = $qLama - $qBaru;                     // positif = stok bertambah
        if ($qBaru > 0) {
            $harga = $hargaLama[$pid] ?? (int)$p['harga'];
            $baris[] = ['pid' => $pid, 'qty' => $qBaru, 'harga' => $harga, 'sub' => $harga * $qBaru];
            $total += $harga * $qBaru;
        }
    }
    if ($total <= 0) throw new RuntimeException('Pilih minimal satu produk.');
    if ($uang < $total) throw new RuntimeException('Uang diterima belum cukup.');
    $kembali = $uang - $total;

    /* sesuaikan stok */
    $su = $koneksi->prepare("UPDATE produk SET stok = stok + ? WHERE id_produk = ?");
    foreach ($perubahanStok as $pid => $selisih) {
        if ($selisih === 0) continue;
        $su->bind_param('ii', $selisih, $pid); $su->execute();
    }

    /* tulis ulang detail */
    $sh = $koneksi->prepare("DELETE FROM detail_penjualan WHERE id_penjualan = ?");
    $sh->bind_param('i', $id); $sh->execute();
    $sd = $koneksi->prepare("INSERT INTO detail_penjualan (id_penjualan, id_produk, qty, harga, subtotal) VALUES (?,?,?,?,?)");
    foreach ($baris as $b) {
        $sd->bind_param('iiiii', $id, $b['pid'], $b['qty'], $b['harga'], $b['sub']); $sd->execute();
    }

    /* perbarui header */
    $sp = $koneksi->prepare("UPDATE penjualan SET total = ?, uang_diterima = ?, kembalian = ? WHERE id_penjualan = ?");
    $sp->bind_param('iiii', $total, $uang, $kembali, $id); $sp->execute();

    $koneksi->commit();
} catch (RuntimeException $e) {
    $koneksi->rollback(); gagal($e->getMessage());
} catch (Throwable $e) {
    $koneksi->rollback(); throw $e;
}
keluar(['ok' => true, 'data' => ['id' => $id, 'total' => $total, 'kembalian' => $kembali]]);
