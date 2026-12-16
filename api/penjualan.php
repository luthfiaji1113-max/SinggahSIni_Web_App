<?php
/* Transaksi penjualan (FR-03, FR-04, FR-05, FR-06)
   Tabel: penjualan (header), detail_penjualan (item), produk (stok) */
require 'koneksi.php';
$pengguna = wajib_login(['kasir_admin']);

/* ---------- Ambil transaksi + itemnya dalam bentuk yang dipakai frontend ---------- */
function ambil_transaksi(mysqli $k, string $where, string $tipe, array $param) {
    $tx = ambil_semua($k,
        "SELECT pj.id_penjualan AS id, pj.no_transaksi AS no, UNIX_TIMESTAMP(pj.tanggal)*1000 AS ts,
                pj.total, pj.uang_diterima AS paid, pj.kembalian AS `change`,
                COALESCE(u.nama_lengkap,'-') AS cashier
           FROM penjualan pj LEFT JOIN pengguna u ON u.id_pengguna = pj.id_pengguna
          WHERE $where ORDER BY pj.tanggal, pj.id_penjualan LIMIT 500", $tipe, $param);
    if (!$tx) return [];
    $ids = implode(',', array_map(fn($t) => (int)$t['id'], $tx));
    $det = ambil_semua($k,
        "SELECT d.id_penjualan, d.id_produk AS pid, p.nama_produk AS name, d.harga AS price, d.qty
           FROM detail_penjualan d JOIN produk p ON p.id_produk = d.id_produk
          WHERE d.id_penjualan IN ($ids) ORDER BY d.id_detail");
    $map = [];
    foreach ($det as $d) {
        $map[$d['id_penjualan']][] = ['pid' => (int)$d['pid'], 'name' => $d['name'],
                                      'price' => (int)$d['price'], 'qty' => (int)$d['qty']];
    }
    foreach ($tx as &$t) {
        $t['id'] = (int)$t['id']; $t['ts'] = (int)$t['ts'];
        $t['total'] = (int)$t['total']; $t['paid'] = (int)$t['paid']; $t['change'] = (int)$t['change'];
        $t['items'] = $map[$t['id']] ?? [];
    }
    return $tx;
}

/* ---------- GET: riwayat / pencarian transaksi (FR-05) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = trim($_GET['q'] ?? '');
    if ($q !== '') {                       // cari berdasarkan nomor transaksi (semua tanggal)
        $like = '%' . $q . '%';
        $data = ambil_transaksi($koneksi, "pj.no_transaksi LIKE ?", 's', [$like]);
    } else {                               // atau berdasarkan tanggal
        $tgl = $_GET['tanggal'] ?? date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) gagal('Format tanggal tidak valid.');
        $data = ambil_transaksi($koneksi, "DATE(pj.tanggal) = ?", 's', [$tgl]);
    }
    keluar(['ok' => true, 'data' => $data]);
}

$in = input();
$aksi = $in['aksi'] ?? '';

/* ---------- POST simpan: buat transaksi baru ---------- */
if ($aksi === 'simpan') {
    $items = $in['items'] ?? [];
    $uang  = $in['uang_diterima'] ?? 0;
    if (!is_array($items) || !$items) gagal('Pilih minimal satu produk.');
    if (!is_numeric($uang)) gagal('Uang diterima harus berupa angka.');
    $uang = (int)$uang;

    // gabungkan item kembar & validasi qty > 0 (FR-06)
    $qtyPer = [];
    foreach ($items as $it) {
        $pid = (int)($it['id'] ?? 0); $qty = $it['qty'] ?? 0;
        if ($pid <= 0 || !is_numeric($qty) || (int)$qty != $qty || $qty <= 0) gagal('Jumlah (qty) harus lebih dari 0.');
        $qtyPer[$pid] = ($qtyPer[$pid] ?? 0) + (int)$qty;
    }
    ksort($qtyPer);   // urutan tetap -> menghindari deadlock

    $koneksi->begin_transaction();
    try {
        $baris = []; $total = 0;
        foreach ($qtyPer as $pid => $qty) {
            $r = ambil_semua($koneksi, "SELECT id_produk, nama_produk, harga, stok FROM produk WHERE id_produk = ? FOR UPDATE", 'i', [$pid]);
            if (!$r) throw new RuntimeException('Produk tidak ditemukan.');
            $p = $r[0];
            if ($qty > (int)$p['stok'])                       // qty tidak boleh melebihi stok (FR-06)
                throw new RuntimeException('Stok ' . $p['nama_produk'] . ' hanya ' . $p['stok'] . '.');
            $harga = (int)$p['harga'];
            $baris[] = ['pid' => $pid, 'name' => $p['nama_produk'], 'price' => $harga, 'qty' => $qty,
                        'sub' => $harga * $qty, 'before' => (int)$p['stok']];
            $total += $harga * $qty;
        }
        if ($uang < $total) throw new RuntimeException('Uang diterima belum cukup.');
        $kembali = $uang - $total;
        $no  = nomor_berikut($koneksi);
        $now = date('Y-m-d H:i:s');

        $st = $koneksi->prepare("INSERT INTO penjualan (id_pengguna, no_transaksi, tanggal, total, uang_diterima, kembalian) VALUES (?,?,?,?,?,?)");
        $st->bind_param('issiii', $pengguna['id'], $no, $now, $total, $uang, $kembali);
        $st->execute();
        $idp = $koneksi->insert_id;

        $sd = $koneksi->prepare("INSERT INTO detail_penjualan (id_penjualan, id_produk, qty, harga, subtotal) VALUES (?,?,?,?,?)");
        $su = $koneksi->prepare("UPDATE produk SET stok = stok - ? WHERE id_produk = ?");   // FR-04
        foreach ($baris as $b) {
            $sd->bind_param('iiiii', $idp, $b['pid'], $b['qty'], $b['price'], $b['sub']);
            $sd->execute();
            $su->bind_param('ii', $b['qty'], $b['pid']);
            $su->execute();
        }
        $koneksi->commit();
    } catch (RuntimeException $e) {
        $koneksi->rollback();
        gagal($e->getMessage());
    } catch (Throwable $e) {
        $koneksi->rollback();
        throw $e;
    }
    $data = ambil_transaksi($koneksi, "pj.id_penjualan = ?", 'i', [$idp])[0];
    foreach ($data['items'] as &$i) {          // info stok sebelum untuk catatan di riwayat
        foreach ($baris as $b) if ($b['pid'] === $i['pid']) $i['before'] = $b['before'];
    } unset($i);
    keluar(['ok' => true, 'data' => $data]);
}

/* ---------- POST hapus: batalkan transaksi salah, stok dikembalikan ---------- */
if ($aksi === 'hapus') {
    $id = (int)($in['id'] ?? 0);
    $koneksi->begin_transaction();
    try {
        $ada = ambil_semua($koneksi, "SELECT id_penjualan FROM penjualan WHERE id_penjualan = ? FOR UPDATE", 'i', [$id]);
        if (!$ada) throw new RuntimeException('Transaksi tidak ditemukan.');
        $su = $koneksi->prepare("UPDATE produk p JOIN detail_penjualan d ON d.id_produk = p.id_produk
                                    SET p.stok = p.stok + d.qty WHERE d.id_penjualan = ?");
        $su->bind_param('i', $id); $su->execute();
        $sh = $koneksi->prepare("DELETE FROM penjualan WHERE id_penjualan = ?");   // detail ikut terhapus (CASCADE)
        $sh->bind_param('i', $id); $sh->execute();
        $koneksi->commit();
    } catch (RuntimeException $e) {
        $koneksi->rollback(); gagal($e->getMessage());
    } catch (Throwable $e) {
        $koneksi->rollback(); throw $e;
    }
    keluar(['ok' => true]);
}
gagal('Aksi tidak dikenal.');
