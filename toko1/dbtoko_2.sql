-- =====================================================
-- DATABASE TOKO + GUDANG ELEKTRONIK (dbtoko) versi 2.0
-- Penjualan, pembayaran, supplier, stok, barang masuk
-- Cara pakai (CMD):  mysql -u root -p < dbtoko_2.sql
-- Atau di phpMyAdmin: menu Import, pilih file ini
-- PERHATIAN: file ini menghapus database dbtoko lama lalu membuat ulang.
-- =====================================================

DROP DATABASE IF EXISTS dbtoko;
CREATE DATABASE dbtoko CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE dbtoko;

-- ---------- TABEL ----------

CREATE TABLE pelanggan (
  id_pelanggan   INT PRIMARY KEY AUTO_INCREMENT,
  nama           VARCHAR(100) NOT NULL,
  telepon        VARCHAR(20),
  email          VARCHAR(100),
  alamat         TEXT,
  tanggal_daftar DATE
) ENGINE=InnoDB;

CREATE TABLE pegawai (
  id_pegawai INT PRIMARY KEY AUTO_INCREMENT,
  nama       VARCHAR(100) NOT NULL,
  jabatan    VARCHAR(50),
  telepon    VARCHAR(20)
) ENGINE=InnoDB;

-- Baru: pemasok barang
CREATE TABLE supplier (
  id_supplier INT PRIMARY KEY AUTO_INCREMENT,
  nama        VARCHAR(100) NOT NULL,
  kontak      VARCHAR(100),
  telepon     VARCHAR(20),
  email       VARCHAR(100),
  alamat      TEXT
) ENGINE=InnoDB;

CREATE TABLE produk (
  id_produk          INT PRIMARY KEY AUTO_INCREMENT,
  kode_sku           VARCHAR(30) NOT NULL UNIQUE,
  nama_produk        VARCHAR(150) NOT NULL,
  kategori           VARCHAR(50)  NOT NULL DEFAULT 'Lainnya',
  id_supplier        INT NULL,
  harga_beli         DECIMAL(15,2) NOT NULL DEFAULT 0,
  harga_jual         DECIMAL(15,2) NOT NULL,
  stok               INT NOT NULL DEFAULT 0,
  stok_minimum       INT NOT NULL DEFAULT 5,
  masa_garansi_bulan TINYINT DEFAULT 0,
  FOREIGN KEY (id_supplier) REFERENCES supplier(id_supplier) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE penjualan (
  id_penjualan INT PRIMARY KEY AUTO_INCREMENT,
  no_faktur    VARCHAR(30) NOT NULL UNIQUE,
  tanggal      DATETIME NOT NULL,
  id_pelanggan INT NOT NULL,
  id_pegawai   INT NOT NULL,
  subtotal     DECIMAL(15,2) DEFAULT 0,
  diskon       DECIMAL(15,2) DEFAULT 0,
  pajak        DECIMAL(15,2) DEFAULT 0,
  total_bayar  DECIMAL(15,2) DEFAULT 0,
  FOREIGN KEY (id_pelanggan) REFERENCES pelanggan(id_pelanggan),
  FOREIGN KEY (id_pegawai)   REFERENCES pegawai(id_pegawai)
) ENGINE=InnoDB;

-- hpp = harga pokok (harga beli) saat barang terjual, dipakai untuk hitung laba
CREATE TABLE detail_penjualan (
  id_detail    INT PRIMARY KEY AUTO_INCREMENT,
  id_penjualan INT NOT NULL,
  id_produk    INT NOT NULL,
  jumlah       INT NOT NULL DEFAULT 1,
  harga        DECIMAL(15,2) NOT NULL,
  hpp          DECIMAL(15,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (id_penjualan) REFERENCES penjualan(id_penjualan),
  FOREIGN KEY (id_produk)    REFERENCES produk(id_produk)
) ENGINE=InnoDB;

CREATE TABLE pembayaran (
  id_pembayaran INT PRIMARY KEY AUTO_INCREMENT,
  id_penjualan  INT NOT NULL,
  metode        ENUM('tunai','transfer','kartu','e_wallet') NOT NULL,
  jumlah_bayar  DECIMAL(15,2) NOT NULL,
  tanggal_bayar DATETIME,
  no_referensi  VARCHAR(50),
  FOREIGN KEY (id_penjualan) REFERENCES penjualan(id_penjualan)
) ENGINE=InnoDB;

-- Baru: barang masuk dari supplier (pembelian / restock)
CREATE TABLE pembelian (
  id_pembelian INT PRIMARY KEY AUTO_INCREMENT,
  no_pembelian VARCHAR(30) NOT NULL UNIQUE,
  tanggal      DATETIME NOT NULL,
  id_supplier  INT NOT NULL,
  id_pegawai   INT NOT NULL,
  total        DECIMAL(15,2) NOT NULL DEFAULT 0,
  catatan      VARCHAR(200),
  FOREIGN KEY (id_supplier) REFERENCES supplier(id_supplier),
  FOREIGN KEY (id_pegawai)  REFERENCES pegawai(id_pegawai)
) ENGINE=InnoDB;

CREATE TABLE detail_pembelian (
  id_detail    INT PRIMARY KEY AUTO_INCREMENT,
  id_pembelian INT NOT NULL,
  id_produk    INT NOT NULL,
  jumlah       INT NOT NULL,
  harga_beli   DECIMAL(15,2) NOT NULL,
  FOREIGN KEY (id_pembelian) REFERENCES pembelian(id_pembelian),
  FOREIGN KEY (id_produk)    REFERENCES produk(id_produk)
) ENGINE=InnoDB;

-- Baru: kartu stok, semua perubahan stok tercatat di sini
CREATE TABLE stok_log (
  id_log       INT PRIMARY KEY AUTO_INCREMENT,
  id_produk    INT NOT NULL,
  tipe         ENUM('awal','masuk','keluar','penyesuaian') NOT NULL,
  jumlah       INT NOT NULL,              -- bertanda: + menambah, - mengurangi
  stok_sesudah INT NOT NULL,
  keterangan   VARCHAR(150),
  id_pegawai   INT NULL,
  tanggal      DATETIME NOT NULL,
  FOREIGN KEY (id_produk) REFERENCES produk(id_produk) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
  id_user    INT PRIMARY KEY AUTO_INCREMENT,
  username   VARCHAR(30) NOT NULL UNIQUE,
  password   CHAR(64) NOT NULL,            -- hash SHA-256
  role       ENUM('admin','kasir') NOT NULL,
  id_pegawai INT,
  FOREIGN KEY (id_pegawai) REFERENCES pegawai(id_pegawai)
) ENGINE=InnoDB;

-- ---------- DATA CONTOH ----------

INSERT INTO pelanggan (nama, telepon, email, alamat, tanggal_daftar) VALUES
('Budi Santoso', '081234567890', 'budi@mail.com', 'Jl. Merdeka No. 1, Medan',   '2026-01-10'),
('Siti Aminah',  '082345678901', 'siti@mail.com', 'Jl. Sudirman No. 5, Medan', '2026-02-15');

INSERT INTO pegawai (nama, jabatan, telepon) VALUES
('Andi Pratama', 'Kasir',   '085211112222'),
('Micholas',     'Admin',   '085211113333');

INSERT INTO supplier (nama, kontak, telepon, email, alamat) VALUES
('PT Sumber Elektra Medan',  'Pak Hendra', '061-7001234',  'sales@sumberelektra.example', 'Jl. Gatot Subroto No. 88, Medan'),
('CV Digital Nusantara',     'Bu Rina',    '081377001122', 'order@digitalnusantara.example', 'Jl. Asia No. 21, Medan'),
('UD Mitra Teknologi',       'Pak Ahmad',  '082166003344', 'mitratek@mail.example', 'Jl. Imam Bonjol No. 5, Rantauprapat'),
('PT Jaya Gadget Indonesia', 'Bu Linda',   '021-5559876',  'b2b@jayagadget.example', 'Jl. Mangga Dua Raya Blok C, Jakarta');

-- kolom: sku, nama, kategori, supplier, harga beli, harga jual, stok, stok minimum, garansi (bulan)
INSERT INTO produk (kode_sku, nama_produk, kategori, id_supplier, harga_beli, harga_jual, stok, stok_minimum, masa_garansi_bulan) VALUES
('SKU-001', 'Mouse Wireless',               'Aksesoris Komputer', 1,  95000,  150000, 40, 10, 12),
('SKU-002', 'Keyboard Mekanik',             'Aksesoris Komputer', 1, 320000,  450000, 18,  5, 24),
('SKU-003', 'Mouse Gaming RGB 7200 DPI',    'Aksesoris Komputer', 1,  85000,  135000, 25,  8, 12),
('SKU-004', 'Webcam Full HD 1080p',         'Aksesoris Komputer', 1, 210000,  320000,  4,  5, 12),
('SKU-005', 'Monitor LED 24 Inci',          'Monitor & Printer',  1,1250000, 1650000,  3,  3, 36),
('SKU-006', 'Printer Inkjet All-in-One',    'Monitor & Printer',  1,1100000, 1450000,  6,  3, 12),
('SKU-007', 'Headset Gaming 7.1',           'Audio',              3, 180000,  285000, 14,  5, 12),
('SKU-008', 'Speaker Bluetooth Portable',   'Audio',              3, 130000,  215000, 20,  6, 12),
('SKU-009', 'Earphone TWS Bluetooth 5.3',   'Audio',              3,  95000,  165000, 32, 10,  6),
('SKU-010', 'Powerbank 20000 mAh',          'Power & Charger',    3, 180000,  275000, 16,  5, 12),
('SKU-011', 'Charger Fast Charging 33W',    'Power & Charger',    3,  65000,  110000, 45, 15,  6),
('SKU-012', 'Kabel USB-C ke USB-C 1 m',     'Power & Charger',    3,  20000,   45000, 90, 25,  3),
('SKU-013', 'Stop Kontak 4 Lubang 5 m',     'Power & Charger',    3,  45000,   75000, 28, 10,  6),
('SKU-014', 'Router WiFi 6 AX1800',         'Jaringan',           2, 420000,  599000,  9,  4, 24),
('SKU-015', 'Kabel LAN Cat6 10 m',          'Jaringan',           2,  45000,   75000, 35, 10,  3),
('SKU-016', 'CCTV IP Camera 2 MP',          'Jaringan',           2, 250000,  380000,  2,  4, 12),
('SKU-017', 'Flashdisk 64 GB USB 3.0',      'Penyimpanan',        4,  55000,   90000, 60, 20, 12),
('SKU-018', 'MicroSD 128 GB',               'Penyimpanan',        4,  95000,  150000, 38, 15, 12),
('SKU-019', 'SSD SATA 480 GB',              'Penyimpanan',        4, 380000,  520000, 12,  5, 36),
('SKU-020', 'Hardisk Eksternal 1 TB',       'Penyimpanan',        4, 650000,  850000,  7,  4, 24),
('SKU-021', 'Lampu LED Smart WiFi 9 W',     'Elektronik Rumah',   2,  55000,   95000, 24,  8, 12),
('SKU-022', 'Kipas Angin Mini USB',         'Elektronik Rumah',   3,  35000,   65000, 30, 10,  3);

INSERT INTO penjualan (no_faktur, tanggal, id_pelanggan, id_pegawai, subtotal, diskon, pajak, total_bayar) VALUES
('INV-0001', '2026-10-01 10:00:00', 1, 1, 150000, 10000, 15400, 155400),
('INV-0002', '2026-10-02 14:30:00', 2, 2, 450000,     0, 49500, 499500);

INSERT INTO detail_penjualan (id_penjualan, id_produk, jumlah, harga, hpp) VALUES
(1, 1, 1, 150000,  95000),
(2, 2, 1, 450000, 320000);

INSERT INTO pembayaran (id_penjualan, metode, jumlah_bayar, tanggal_bayar, no_referensi) VALUES
(1, 'tunai',    155400, '2026-10-01 10:05:00', NULL),
(2, 'transfer', 499500, '2026-10-02 14:35:00', 'TRF-20261002-01');

-- contoh satu barang masuk
INSERT INTO pembelian (no_pembelian, tanggal, id_supplier, id_pegawai, total, catatan) VALUES
('PO-0001', '2026-09-28 09:00:00', 1, 2, 9550000, 'Stok awal aksesoris');
INSERT INTO detail_pembelian (id_pembelian, id_produk, jumlah, harga_beli) VALUES
(1, 1, 50,  95000),
(1, 2, 15, 320000);

INSERT INTO users (username, password, role, id_pegawai) VALUES
('admin', SHA2('admin123', 256), 'admin', 2),
('kasir', SHA2('kasir123', 256), 'kasir', 1);

-- catat stok awal semua produk ke kartu stok
INSERT INTO stok_log (id_produk, tipe, jumlah, stok_sesudah, keterangan, id_pegawai, tanggal)
SELECT id_produk, 'awal', stok, stok, 'Stok awal (data contoh)', NULL, NOW() FROM produk;

-- ---------- VIEW LAPORAN ----------

CREATE VIEW v_laporan_penjualan AS
SELECT j.no_faktur, j.tanggal, p.nama AS pelanggan, g.nama AS kasir,
       j.subtotal, j.diskon, j.pajak, j.total_bayar,
       GROUP_CONCAT(DISTINCT b.metode) AS metode_bayar
FROM penjualan j
JOIN pelanggan p ON p.id_pelanggan = j.id_pelanggan
JOIN pegawai   g ON g.id_pegawai   = j.id_pegawai
LEFT JOIN pembayaran b ON b.id_penjualan = j.id_penjualan
GROUP BY j.id_penjualan;

-- ---------- CEK HASIL (hapus tanda -- untuk menjalankan) ----------
-- SHOW TABLES;
-- SELECT nama_produk, stok, stok_minimum FROM produk WHERE stok <= stok_minimum;
