# SinggahSini Web App

Aplikasi Point of Sale (POS) untuk mengelola operasional kantin dan makanan rumahan. Aplikasi menyediakan antarmuka kasir dan dashboard pemilik dengan data yang disimpan di MySQL.

## Fitur

- Login dengan akses admin/kasir dan pemilik.
- Transaksi penjualan, perhitungan pembayaran tunai, kembalian, dan cetak struk.
- Pengelolaan produk, kategori, dan stok.
- Riwayat transaksi serta pembatalan transaksi.
- Laporan penjualan dan ekspor data.
- Ringkasan performa penjualan untuk pemilik.

## Menjalankan secara lokal

1. Pasang dan jalankan Apache serta MySQL melalui XAMPP.
2. Salin repository ini ke folder `htdocs`.
3. Buka phpMyAdmin, lalu impor `database/singgahsini.sql`.
4. Pastikan nama database adalah `apk_singgahsini`. Pengaturan koneksi lokal ada di `api/koneksi.php`.
5. Buka `http://localhost/singgahsini_appp/` di browser.

Aplikasi membutuhkan PHP dengan ekstensi `mysqli`. Antarmuka menggunakan Bootstrap dan Font Awesome dari CDN, sehingga koneksi internet diperlukan untuk memuat aset tersebut.

## Struktur utama

- `index.html` — halaman utama aplikasi.
- `assets/` — stylesheet dan JavaScript antarmuka.
- `api/` — endpoint PHP untuk autentikasi, produk, transaksi, laporan, dan ekspor.
- `database/singgahsini.sql` — skema dan data awal database.
