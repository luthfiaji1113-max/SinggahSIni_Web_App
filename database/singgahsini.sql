-- =====================================================================
--  SinggahSini - PRO-15 Aplikasi Penjualan Sederhana Warung/Kantin
--  Database : apk_singgahsini   (MySQL 8 / MariaDB 10.4+, XAMPP)
--  Cara pakai: phpMyAdmin > Import file ini.
--
--  Sesuai dokumen PRO-15 bagian 7 (Rancangan Basis Data):
--     kategori_produk, produk, penjualan, detail_penjualan
--  + tabel pengguna untuk login (2 akun saja: Kasir/Admin dan Pemilik)
-- =====================================================================
CREATE DATABASE IF NOT EXISTS apk_singgahsini
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE apk_singgahsini;

SET FOREIGN_KEY_CHECKS = 0;
DROP VIEW  IF EXISTS v_stok_rendah, v_produk_terjual, v_rekap_bulanan, v_rekap_harian, v_produk;
DROP TABLE IF EXISTS detail_penjualan, penjualan, produk, kategori_produk, pengguna;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. PENGGUNA  (login; hanya 2 akun: Kasir/Admin dan Pemilik)
--    UNIQUE pada kolom peran -> tidak bisa ada akun ketiga untuk peran yang sama.
-- ---------------------------------------------------------------------
CREATE TABLE pengguna (
  id_pengguna  INT NOT NULL AUTO_INCREMENT,
  nama_lengkap VARCHAR(100) NOT NULL,
  username     VARCHAR(50)  NOT NULL,
  password     VARCHAR(255) NOT NULL COMMENT 'hash bcrypt, cek dengan password_verify() PHP',
  peran        ENUM('kasir_admin','pemilik') NOT NULL,
  PRIMARY KEY (id_pengguna),
  UNIQUE KEY uq_pengguna_username (username),
  UNIQUE KEY uq_pengguna_peran (peran)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. KATEGORI_PRODUK  (FR-01)
-- ---------------------------------------------------------------------
CREATE TABLE kategori_produk (
  id_kategori   INT NOT NULL AUTO_INCREMENT,
  nama_kategori VARCHAR(50) NOT NULL,
  PRIMARY KEY (id_kategori),
  UNIQUE KEY uq_kategori_nama (nama_kategori)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. PRODUK  (FR-02: kode, nama, kategori, harga, stok)
--    Kategori yang masih dipakai produk tidak bisa dihapus (RESTRICT).
-- ---------------------------------------------------------------------
CREATE TABLE produk (
  id_produk   INT NOT NULL AUTO_INCREMENT,
  id_kategori INT NOT NULL,
  kode_produk VARCHAR(20)  NOT NULL,
  nama_produk VARCHAR(100) NOT NULL,
  harga       DECIMAL(10,2) NOT NULL,
  stok        INT NOT NULL DEFAULT 0,
  ikon        VARCHAR(40) NULL COMMENT 'nama ikon Font Awesome untuk kartu produk di kasir',
  PRIMARY KEY (id_produk),
  UNIQUE KEY uq_produk_kode (kode_produk),
  KEY idx_produk_nama (nama_produk),
  KEY idx_produk_kategori (id_kategori),
  CONSTRAINT fk_produk_kategori FOREIGN KEY (id_kategori)
    REFERENCES kategori_produk (id_kategori) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT ck_produk_harga CHECK (harga > 0),
  CONSTRAINT ck_produk_stok  CHECK (stok >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. PENJUALAN  (header transaksi, FR-03)
--    no_transaksi format TRX-DDMMYY-001
-- ---------------------------------------------------------------------
CREATE TABLE penjualan (
  id_penjualan  INT NOT NULL AUTO_INCREMENT,
  id_pengguna   INT NULL COMMENT 'kasir yang menyimpan transaksi',
  no_transaksi  VARCHAR(20) NOT NULL,
  tanggal       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  total         DECIMAL(12,2) NOT NULL,
  uang_diterima DECIMAL(12,2) NOT NULL,
  kembalian     DECIMAL(12,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (id_penjualan),
  UNIQUE KEY uq_penjualan_no (no_transaksi),
  KEY idx_penjualan_tanggal (tanggal),
  KEY idx_penjualan_pengguna (id_pengguna),
  CONSTRAINT fk_penjualan_pengguna FOREIGN KEY (id_pengguna)
    REFERENCES pengguna (id_pengguna) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT ck_penjualan_total CHECK (total > 0),
  CONSTRAINT ck_penjualan_bayar CHECK (uang_diterima >= total)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. DETAIL_PENJUALAN  (satu transaksi, satu atau beberapa item)
--    harga disalin dari produk saat transaksi, agar riwayat tidak berubah
--    walau harga produk diubah. Produk yang sudah pernah terjual tidak bisa
--    dihapus (RESTRICT). Menghapus transaksi menghapus detailnya (CASCADE).
-- ---------------------------------------------------------------------
CREATE TABLE detail_penjualan (
  id_detail    INT NOT NULL AUTO_INCREMENT,
  id_penjualan INT NOT NULL,
  id_produk    INT NOT NULL,
  qty          INT NOT NULL,
  harga        DECIMAL(10,2) NOT NULL,
  subtotal     DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id_detail),
  KEY idx_detail_penjualan (id_penjualan),
  KEY idx_detail_produk (id_produk),
  CONSTRAINT fk_detail_penjualan FOREIGN KEY (id_penjualan)
    REFERENCES penjualan (id_penjualan) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_detail_produk FOREIGN KEY (id_produk)
    REFERENCES produk (id_produk) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT ck_detail_qty CHECK (qty > 0)
) ENGINE=InnoDB;

-- =====================================================================
--  VIEW untuk Dashboard dan Laporan (FR-07) - dihitung dari data tersimpan
-- =====================================================================
-- Produk + status stok (aman / menipis / habis); stok rendah = stok <= 5
CREATE VIEW v_produk AS
SELECT p.id_produk, p.kode_produk, p.nama_produk, k.id_kategori, k.nama_kategori,
       p.harga, p.stok, p.ikon,
       CASE WHEN p.stok <= 0 THEN 'habis'
            WHEN p.stok <= 5 THEN 'menipis'
            ELSE 'aman' END AS status_stok
FROM produk p JOIN kategori_produk k ON k.id_kategori = p.id_kategori;

-- Dashboard: daftar stok rendah
CREATE VIEW v_stok_rendah AS
SELECT * FROM v_produk WHERE stok <= 5;

-- Rekap penjualan per hari (jumlah transaksi, omzet, jumlah item)
CREATE VIEW v_rekap_harian AS
SELECT DATE(pj.tanggal)          AS tanggal,
       COUNT(*)                  AS jumlah_transaksi,
       SUM(pj.total)             AS omzet,
       COALESCE(SUM(d.item), 0)  AS jumlah_item
FROM penjualan pj
LEFT JOIN (SELECT id_penjualan, SUM(qty) AS item FROM detail_penjualan GROUP BY id_penjualan) d
       ON d.id_penjualan = pj.id_penjualan
GROUP BY DATE(pj.tanggal);

-- Rekap penjualan per bulan
CREATE VIEW v_rekap_bulanan AS
SELECT DATE_FORMAT(tanggal, '%Y-%m') AS bulan,
       SUM(jumlah_transaksi) AS jumlah_transaksi,
       SUM(omzet)            AS omzet,
       SUM(jumlah_item)      AS jumlah_item
FROM v_rekap_harian
GROUP BY DATE_FORMAT(tanggal, '%Y-%m');

-- Produk terjual per hari (filter periode: WHERE tanggal BETWEEN ... AND ...)
CREATE VIEW v_produk_terjual AS
SELECT DATE(pj.tanggal) AS tanggal,
       p.id_produk, p.kode_produk, p.nama_produk, k.nama_kategori,
       SUM(d.qty)      AS jumlah_terjual,
       SUM(d.subtotal) AS total_penjualan
FROM detail_penjualan d
JOIN penjualan pj       ON pj.id_penjualan = d.id_penjualan
JOIN produk p           ON p.id_produk     = d.id_produk
JOIN kategori_produk k  ON k.id_kategori   = p.id_kategori
GROUP BY DATE(pj.tanggal), p.id_produk, p.kode_produk, p.nama_produk, k.nama_kategori;

-- =====================================================================
--  DATA UJI
--  Akun login (hanya 2):
--     Kasir/Admin : username  admin    | password  admin123
--     Pemilik     : username  pemilik  | password  1234
-- =====================================================================
INSERT INTO pengguna (nama_lengkap, username, password, peran) VALUES
 ('Rina Ayu',       'admin',   '$2y$10$VFONw3Dzsuzs8.Y0pphTUe.MeYRKbZWEnrK2qm4x/lr0.eJSL3N6K', 'kasir_admin'),
 ('Pemilik Warung', 'pemilik', '$2y$10$f5/7sWbLsgog8VTuix3m/uVZXlx9PjhovzXMA5vUrRRiO2H75CqbC', 'pemilik');

INSERT INTO kategori_produk (nama_kategori) VALUES ('Makanan'),('Minuman'),('Cemilan'),('Lainnya');

-- Stok di bawah adalah stok SAAT INI (sudah dikurangi penjualan pada data uji).
INSERT INTO produk (id_kategori, kode_produk, nama_produk, harga, stok, ikon) VALUES
 (1, 'MKN-001', 'Nasi goreng', 15000, 18, 'utensils'),
 (1, 'MKN-002', 'Mie goreng', 12000, 12, 'bowl-food'),
 (1, 'MKN-003', 'Nasi ayam geprek', 17000, 15, 'drumstick-bite'),
 (1, 'MKN-004', 'Nasi telur dadar', 10000, 20, 'egg'),
 (1, 'MKN-005', 'Soto ayam', 13000, 9, 'bowl-rice'),
 (1, 'MKN-006', 'Mie rebus', 9000, 14, 'bowl-food'),
 (2, 'MNM-001', 'Es teh manis', 5000, 28, 'glass-water'),
 (2, 'MNM-002', 'Kopi hitam', 6000, 3, 'mug-hot'),
 (2, 'MNM-003', 'Air mineral', 5000, 0, 'bottle-water'),
 (2, 'MNM-004', 'Es jeruk', 7000, 16, 'glass-water'),
 (2, 'MNM-005', 'Teh hangat', 4000, 22, 'mug-hot'),
 (2, 'MNM-006', 'Susu coklat', 8000, 11, 'glass-water'),
 (3, 'CML-001', 'Gorengan', 2000, 4, 'cookie'),
 (3, 'CML-002', 'Kerupuk', 1000, 30, 'cookie'),
 (3, 'CML-003', 'Roti bakar', 8000, 10, 'bread-slice'),
 (3, 'CML-004', 'Pisang goreng', 3000, 13, 'cookie'),
 (3, 'CML-005', 'Keripik singkong', 5000, 17, 'cookie'),
 (4, 'LNN-001', 'Tisu saku', 3000, 25, 'toilet-paper'),
 (4, 'LNN-002', 'Permen', 500, 60, 'candy-cane'),
 (4, 'LNN-003', 'Korek api', 2000, 2, 'fire');

-- 77 transaksi penjualan (kasir = id_pengguna 1)
INSERT INTO penjualan (id_pengguna, no_transaksi, tanggal, total, uang_diterima, kembalian) VALUES
 (1, 'TRX-241026-001', '2026-10-24 08:00:33', 6000, 10000, 4000),
 (1, 'TRX-241026-002', '2026-10-24 10:03:56', 8000, 10000, 2000),
 (1, 'TRX-241026-003', '2026-10-24 12:29:45', 13000, 20000, 7000),
 (1, 'TRX-261026-001', '2026-10-26 08:51:20', 7000, 10000, 3000),
 (1, 'TRX-261026-002', '2026-10-26 10:29:53', 25000, 30000, 5000),
 (1, 'TRX-261026-003', '2026-10-26 12:59:44', 50000, 50000, 0),
 (1, 'TRX-281026-001', '2026-10-28 08:39:50', 3000, 10000, 7000),
 (1, 'TRX-281026-002', '2026-10-28 10:56:54', 1000, 10000, 9000),
 (1, 'TRX-281026-003', '2026-10-28 12:04:29', 17000, 20000, 3000),
 (1, 'TRX-301026-001', '2026-10-30 08:05:15', 10000, 10000, 0),
 (1, 'TRX-301026-002', '2026-10-30 10:55:28', 14000, 20000, 6000),
 (1, 'TRX-301026-003', '2026-10-30 12:09:07', 37000, 40000, 3000),
 (1, 'TRX-021126-001', '2026-11-02 08:57:03', 7000, 10000, 3000),
 (1, 'TRX-021126-002', '2026-11-02 10:02:32', 34000, 40000, 6000),
 (1, 'TRX-021126-003', '2026-11-02 12:29:14', 69000, 70000, 1000),
 (1, 'TRX-021126-004', '2026-11-02 14:53:24', 24000, 30000, 6000),
 (1, 'TRX-041126-001', '2026-11-04 08:57:55', 15000, 20000, 5000),
 (1, 'TRX-041126-002', '2026-11-04 10:15:31', 7000, 10000, 3000),
 (1, 'TRX-041126-003', '2026-11-04 12:20:00', 44000, 50000, 6000),
 (1, 'TRX-041126-004', '2026-11-04 14:55:32', 4000, 10000, 6000),
 (1, 'TRX-061126-001', '2026-11-06 08:55:57', 14000, 20000, 6000),
 (1, 'TRX-061126-002', '2026-11-06 10:39:35', 56000, 60000, 4000),
 (1, 'TRX-061126-003', '2026-11-06 12:41:29', 5000, 10000, 5000),
 (1, 'TRX-091126-001', '2026-11-09 08:23:25', 36000, 40000, 4000),
 (1, 'TRX-091126-002', '2026-11-09 10:29:37', 22000, 30000, 8000),
 (1, 'TRX-091126-003', '2026-11-09 12:42:26', 13000, 20000, 7000),
 (1, 'TRX-111126-001', '2026-11-11 08:11:03', 27000, 30000, 3000),
 (1, 'TRX-111126-002', '2026-11-11 10:13:47', 6000, 10000, 4000),
 (1, 'TRX-111126-003', '2026-11-11 12:10:56', 26000, 30000, 4000),
 (1, 'TRX-131126-001', '2026-11-13 08:26:47', 14000, 20000, 6000),
 (1, 'TRX-131126-002', '2026-11-13 10:30:30', 53000, 60000, 7000),
 (1, 'TRX-131126-003', '2026-11-13 12:47:15', 6000, 10000, 4000),
 (1, 'TRX-161126-001', '2026-11-16 08:02:42', 6000, 10000, 4000),
 (1, 'TRX-161126-002', '2026-11-16 10:01:21', 25000, 30000, 5000),
 (1, 'TRX-161126-003', '2026-11-16 12:40:32', 8000, 10000, 2000),
 (1, 'TRX-181126-001', '2026-11-18 08:21:45', 40000, 40000, 0),
 (1, 'TRX-181126-002', '2026-11-18 10:42:06', 25000, 30000, 5000),
 (1, 'TRX-181126-003', '2026-11-18 12:07:19', 5500, 10000, 4500),
 (1, 'TRX-181126-004', '2026-11-18 14:28:42', 14000, 20000, 6000),
 (1, 'TRX-201126-001', '2026-11-20 08:50:13', 46000, 50000, 4000),
 (1, 'TRX-201126-002', '2026-11-20 10:41:40', 24000, 30000, 6000),
 (1, 'TRX-201126-003', '2026-11-20 12:24:21', 22000, 30000, 8000),
 (1, 'TRX-231126-001', '2026-11-23 08:36:42', 15000, 20000, 5000),
 (1, 'TRX-231126-002', '2026-11-23 10:19:16', 8000, 10000, 2000),
 (1, 'TRX-231126-003', '2026-11-23 12:53:51', 34000, 40000, 6000),
 (1, 'TRX-251126-001', '2026-11-25 08:39:07', 12000, 20000, 8000),
 (1, 'TRX-251126-002', '2026-11-25 10:02:22', 15500, 20000, 4500),
 (1, 'TRX-251126-003', '2026-11-25 12:41:35', 45000, 50000, 5000),
 (1, 'TRX-271126-001', '2026-11-27 08:27:08', 17000, 20000, 3000),
 (1, 'TRX-271126-002', '2026-11-27 10:40:24', 16000, 20000, 4000),
 (1, 'TRX-271126-003', '2026-11-27 12:22:33', 30000, 30000, 0),
 (1, 'TRX-301126-001', '2026-11-30 08:09:00', 47000, 50000, 3000),
 (1, 'TRX-301126-002', '2026-11-30 10:39:24', 30000, 30000, 0),
 (1, 'TRX-011226-001', '2026-12-01 08:03:07', 21500, 30000, 8500),
 (1, 'TRX-011226-002', '2026-12-01 10:06:56', 18000, 20000, 2000),
 (1, 'TRX-011226-003', '2026-12-01 12:28:09', 38000, 40000, 2000),
 (1, 'TRX-011226-004', '2026-12-01 14:03:46', 16000, 20000, 4000),
 (1, 'TRX-021226-001', '2026-12-02 08:43:11', 8000, 10000, 2000),
 (1, 'TRX-021226-002', '2026-12-02 10:36:30', 48000, 50000, 2000),
 (1, 'TRX-021226-003', '2026-12-02 12:48:53', 4000, 10000, 6000),
 (1, 'TRX-031226-001', '2026-12-03 08:30:21', 3500, 10000, 6500),
 (1, 'TRX-031226-002', '2026-12-03 10:41:29', 16000, 20000, 4000),
 (1, 'TRX-041226-001', '2026-12-04 08:49:15', 9000, 10000, 1000),
 (1, 'TRX-041226-002', '2026-12-04 10:17:43', 44000, 50000, 6000),
 (1, 'TRX-041226-003', '2026-12-04 12:13:20', 5000, 10000, 5000),
 (1, 'TRX-051226-001', '2026-12-05 08:44:12', 23500, 30000, 6500),
 (1, 'TRX-051226-002', '2026-12-05 10:06:30', 19000, 20000, 1000),
 (1, 'TRX-051226-003', '2026-12-05 12:02:07', 15000, 20000, 5000),
 (1, 'TRX-051226-004', '2026-12-05 14:31:18', 20000, 20000, 0),
 (1, 'TRX-071226-001', '2026-12-07 08:04:50', 17000, 20000, 3000),
 (1, 'TRX-071226-002', '2026-12-07 10:27:17', 13000, 20000, 7000),
 (1, 'TRX-071226-003', '2026-12-07 12:24:42', 22000, 30000, 8000),
 (1, 'TRX-081226-001', '2026-12-08 08:59:04', 28000, 30000, 2000),
 (1, 'TRX-081226-002', '2026-12-08 10:57:43', 40000, 40000, 0),
 (1, 'TRX-081226-003', '2026-12-08 12:03:42', 41000, 50000, 9000),
 (1, 'TRX-081226-004', '2026-12-08 14:38:57', 36000, 40000, 4000),
 (1, 'TRX-081226-005', '2026-12-08 16:57:41', 2000, 10000, 8000);

INSERT INTO detail_penjualan (id_penjualan, id_produk, qty, harga, subtotal) VALUES
 (1, 8, 1, 6000, 6000),
 (2, 13, 1, 2000, 2000),
 (2, 8, 1, 6000, 6000),
 (3, 9, 1, 5000, 5000),
 (3, 12, 1, 8000, 8000),
 (4, 17, 1, 5000, 5000),
 (4, 14, 2, 1000, 2000),
 (5, 15, 2, 8000, 16000),
 (5, 19, 2, 500, 1000),
 (5, 12, 1, 8000, 8000),
 (6, 3, 1, 17000, 17000),
 (6, 16, 1, 3000, 3000),
 (6, 1, 2, 15000, 30000),
 (7, 16, 1, 3000, 3000),
 (8, 14, 1, 1000, 1000),
 (9, 17, 1, 5000, 5000),
 (9, 8, 2, 6000, 12000),
 (10, 11, 2, 4000, 8000),
 (10, 13, 1, 2000, 2000),
 (11, 10, 2, 7000, 14000),
 (12, 1, 1, 15000, 15000),
 (12, 9, 1, 5000, 5000),
 (12, 3, 1, 17000, 17000),
 (13, 16, 2, 3000, 6000),
 (13, 19, 2, 500, 1000),
 (14, 3, 2, 17000, 34000),
 (15, 10, 1, 7000, 7000),
 (15, 3, 1, 17000, 17000),
 (15, 1, 3, 15000, 45000),
 (16, 20, 1, 2000, 2000),
 (16, 10, 2, 7000, 14000),
 (16, 15, 1, 8000, 8000),
 (17, 12, 1, 8000, 8000),
 (17, 13, 1, 2000, 2000),
 (17, 17, 1, 5000, 5000),
 (18, 8, 1, 6000, 6000),
 (18, 19, 2, 500, 1000),
 (19, 12, 1, 8000, 8000),
 (19, 2, 3, 12000, 36000),
 (20, 20, 2, 2000, 4000),
 (21, 11, 2, 4000, 8000),
 (21, 20, 3, 2000, 6000),
 (22, 4, 1, 10000, 10000),
 (22, 14, 1, 1000, 1000),
 (22, 1, 3, 15000, 45000),
 (23, 20, 2, 2000, 4000),
 (23, 19, 2, 500, 1000),
 (24, 18, 2, 3000, 6000),
 (24, 4, 3, 10000, 30000),
 (25, 12, 2, 8000, 16000),
 (25, 16, 2, 3000, 6000),
 (26, 5, 1, 13000, 13000),
 (27, 20, 1, 2000, 2000),
 (27, 7, 3, 5000, 15000),
 (27, 4, 1, 10000, 10000),
 (28, 16, 2, 3000, 6000),
 (29, 20, 1, 2000, 2000),
 (29, 2, 2, 12000, 24000),
 (30, 19, 2, 500, 1000),
 (30, 5, 1, 13000, 13000),
 (31, 6, 2, 9000, 18000),
 (31, 14, 1, 1000, 1000),
 (31, 3, 2, 17000, 34000),
 (32, 13, 3, 2000, 6000),
 (33, 16, 2, 3000, 6000),
 (34, 10, 2, 7000, 14000),
 (34, 14, 2, 1000, 2000),
 (34, 16, 3, 3000, 9000),
 (35, 11, 2, 4000, 8000),
 (36, 7, 2, 5000, 10000),
 (36, 8, 2, 6000, 12000),
 (36, 6, 2, 9000, 18000),
 (37, 12, 1, 8000, 8000),
 (37, 16, 1, 3000, 3000),
 (37, 10, 2, 7000, 14000),
 (38, 19, 1, 500, 500),
 (38, 9, 1, 5000, 5000),
 (39, 17, 1, 5000, 5000),
 (39, 18, 3, 3000, 9000),
 (40, 8, 3, 6000, 18000),
 (40, 11, 3, 4000, 12000),
 (40, 15, 2, 8000, 16000),
 (41, 17, 2, 5000, 10000),
 (41, 8, 1, 6000, 6000),
 (41, 12, 1, 8000, 8000),
 (42, 5, 1, 13000, 13000),
 (42, 16, 3, 3000, 9000),
 (43, 17, 3, 5000, 15000),
 (44, 9, 1, 5000, 5000),
 (44, 16, 1, 3000, 3000),
 (45, 6, 2, 9000, 18000),
 (45, 18, 2, 3000, 6000),
 (45, 7, 2, 5000, 10000),
 (46, 2, 1, 12000, 12000),
 (47, 10, 1, 7000, 7000),
 (47, 19, 1, 500, 500),
 (47, 11, 2, 4000, 8000),
 (48, 17, 3, 5000, 15000),
 (48, 8, 1, 6000, 6000),
 (48, 15, 3, 8000, 24000),
 (49, 3, 1, 17000, 17000),
 (50, 7, 1, 5000, 5000),
 (50, 18, 1, 3000, 3000),
 (50, 12, 1, 8000, 8000),
 (51, 18, 2, 3000, 6000),
 (51, 2, 2, 12000, 24000),
 (52, 17, 3, 5000, 15000),
 (52, 8, 1, 6000, 6000),
 (52, 5, 2, 13000, 26000),
 (53, 8, 1, 6000, 6000),
 (53, 15, 3, 8000, 24000),
 (54, 19, 1, 500, 500),
 (54, 10, 3, 7000, 21000),
 (55, 18, 1, 3000, 3000),
 (55, 1, 1, 15000, 15000),
 (56, 3, 1, 17000, 17000),
 (56, 17, 3, 5000, 15000),
 (56, 13, 3, 2000, 6000),
 (57, 6, 1, 9000, 9000),
 (57, 20, 1, 2000, 2000),
 (57, 7, 1, 5000, 5000),
 (58, 19, 2, 500, 1000),
 (58, 10, 1, 7000, 7000),
 (59, 5, 3, 13000, 39000),
 (59, 18, 3, 3000, 9000),
 (60, 13, 2, 2000, 4000),
 (61, 13, 1, 2000, 2000),
 (61, 19, 3, 500, 1500),
 (62, 12, 2, 8000, 16000),
 (63, 16, 2, 3000, 6000),
 (63, 14, 1, 1000, 1000),
 (63, 13, 1, 2000, 2000),
 (64, 4, 1, 10000, 10000),
 (64, 3, 2, 17000, 34000),
 (65, 7, 1, 5000, 5000),
 (66, 15, 1, 8000, 8000),
 (66, 1, 1, 15000, 15000),
 (66, 19, 1, 500, 500),
 (67, 14, 3, 1000, 3000),
 (67, 15, 2, 8000, 16000),
 (68, 1, 1, 15000, 15000),
 (69, 12, 2, 8000, 16000),
 (69, 13, 2, 2000, 4000),
 (70, 11, 2, 4000, 8000),
 (70, 18, 3, 3000, 9000),
 (71, 10, 1, 7000, 7000),
 (71, 8, 1, 6000, 6000),
 (72, 9, 1, 5000, 5000),
 (72, 3, 1, 17000, 17000),
 (73, 2, 2, 12000, 24000),
 (73, 11, 1, 4000, 4000),
 (74, 6, 3, 9000, 27000),
 (74, 5, 1, 13000, 13000),
 (75, 12, 3, 8000, 24000),
 (75, 3, 1, 17000, 17000),
 (76, 2, 2, 12000, 24000),
 (76, 8, 2, 6000, 12000),
 (77, 20, 1, 2000, 2000);
