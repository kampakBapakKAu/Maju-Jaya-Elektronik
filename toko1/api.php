<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/koneksi.php';

define('DEBUG', true);   // ubah ke false kalau sudah dipakai sungguhan
set_exception_handler(function ($e) {
  error_log($e->getMessage());
  http_response_code(500);
  echo json_encode(['error' => DEBUG ? 'Kesalahan server: ' . $e->getMessage() : 'Kesalahan server']);
});

$in   = json_decode(file_get_contents('php://input'), true) ?? [];
$aksi = $_GET['aksi'] ?? '';

function out($d, $c = 200) { http_response_code($c); echo json_encode($d); exit; }
function wajibLogin() { if (empty($_SESSION['user'])) out(['error' => 'Belum login'], 401); }
function wajibAdmin() { wajibLogin(); if ($_SESSION['user']['role'] !== 'admin') out(['error' => 'Khusus admin'], 403); }
function isAdmin()    { return !empty($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'; }

// catat perubahan stok ke kartu stok
function catatStok($pdo, $idProduk, $tipe, $jumlah, $stokSesudah, $ket, $idPeg) {
  $pdo->prepare("INSERT INTO stok_log (id_produk,tipe,jumlah,stok_sesudah,keterangan,id_pegawai,tanggal)
                 VALUES (?,?,?,?,?,?,NOW())")
      ->execute([$idProduk, $tipe, $jumlah, $stokSesudah, $ket, $idPeg]);
}
function idPegawaiLogin() { return $_SESSION['user']['id_pegawai'] ?? null; }

switch ($aksi) {

/* ---------------- AKUN ---------------- */
case 'login':
  $s = $pdo->prepare("SELECT u.username, u.role, u.id_pegawai, p.nama
      FROM users u LEFT JOIN pegawai p ON p.id_pegawai = u.id_pegawai
      WHERE u.username = ? AND u.password = SHA2(?, 256)");
  $s->execute([$in['username'] ?? '', $in['password'] ?? '']);
  $u = $s->fetch();
  if (!$u) out(['error' => 'Username atau password salah'], 401);
  $_SESSION['user'] = $u;
  out($u);

case 'me':      // cek sesi login (supaya refresh halaman tidak logout)
  wajibLogin();
  out($_SESSION['user']);

case 'logout':
  session_destroy();
  out(['ok' => true]);

/* ---------------- DASHBOARD ---------------- */
case 'dashboard':
  wajibLogin();
  $d = [];
  $r = $pdo->query("SELECT COALESCE(SUM(total_bayar),0) AS omzet, COUNT(*) AS trx
                    FROM penjualan WHERE DATE(tanggal) = CURDATE()")->fetch();
  $d['omzet_hari'] = (float)$r['omzet']; $d['trx_hari'] = (int)$r['trx'];
  $r = $pdo->query("SELECT COALESCE(SUM(total_bayar),0) AS omzet, COUNT(*) AS trx
                    FROM penjualan WHERE YEAR(tanggal)=YEAR(CURDATE()) AND MONTH(tanggal)=MONTH(CURDATE())")->fetch();
  $d['omzet_bulan'] = (float)$r['omzet']; $d['trx_bulan'] = (int)$r['trx'];
  $d['jml_produk']  = (int)$pdo->query("SELECT COUNT(*) FROM produk")->fetchColumn();
  $d['stok_menipis'] = $pdo->query("SELECT p.id_produk, p.nama_produk, p.stok, p.stok_minimum, p.id_supplier, s.nama AS supplier
                                    FROM produk p LEFT JOIN supplier s ON s.id_supplier = p.id_supplier
                                    WHERE p.stok <= p.stok_minimum ORDER BY p.stok ASC, p.nama_produk")->fetchAll();
  $d['terlaris'] = $pdo->query("SELECT pr.nama_produk, SUM(dp.jumlah) AS terjual
                                FROM detail_penjualan dp
                                JOIN penjualan j ON j.id_penjualan = dp.id_penjualan
                                JOIN produk pr ON pr.id_produk = dp.id_produk
                                WHERE j.tanggal >= CURDATE() - INTERVAL 30 DAY
                                GROUP BY pr.id_produk, pr.nama_produk
                                ORDER BY terjual DESC LIMIT 5")->fetchAll();
  $d['grafik'] = $pdo->query("SELECT DATE(tanggal) AS hari, SUM(total_bayar) AS omzet
                              FROM penjualan WHERE tanggal >= CURDATE() - INTERVAL 6 DAY
                              GROUP BY DATE(tanggal) ORDER BY hari")->fetchAll();
  if (isAdmin()) {   // data modal dan laba hanya untuk admin
    $d['nilai_stok'] = (float)$pdo->query("SELECT COALESCE(SUM(stok*harga_beli),0) FROM produk")->fetchColumn();
    $m = (float)$pdo->query("SELECT COALESCE(SUM((dp.harga - dp.hpp) * dp.jumlah),0)
                             FROM detail_penjualan dp JOIN penjualan j ON j.id_penjualan = dp.id_penjualan
                             WHERE YEAR(j.tanggal)=YEAR(CURDATE()) AND MONTH(j.tanggal)=MONTH(CURDATE())")->fetchColumn();
    $x = (float)$pdo->query("SELECT COALESCE(SUM(diskon),0) FROM penjualan
                             WHERE YEAR(tanggal)=YEAR(CURDATE()) AND MONTH(tanggal)=MONTH(CURDATE())")->fetchColumn();
    $d['laba_bulan'] = $m - $x;
  }
  out($d);

/* ---------------- PELANGGAN ---------------- */
case 'pelanggan':
  wajibLogin();
  out($pdo->query("SELECT * FROM pelanggan ORDER BY id_pelanggan")->fetchAll());

case 'pelanggan_tambah':
  wajibLogin();
  if (trim($in['nama'] ?? '') === '') out(['error' => 'Nama wajib diisi'], 400);
  $pdo->prepare("INSERT INTO pelanggan (nama,telepon,email,alamat,tanggal_daftar)
                 VALUES (?,?,?,?,CURDATE())")
      ->execute([trim($in['nama']), $in['telepon'] ?? '', $in['email'] ?? '', $in['alamat'] ?? '']);
  out(['ok' => true]);

case 'pelanggan_hapus':
  wajibLogin();
  try {
    $pdo->prepare("DELETE FROM pelanggan WHERE id_pelanggan=?")->execute([$in['id'] ?? 0]);
    out(['ok' => true]);
  } catch (PDOException $e) {
    out(['error' => 'Tidak bisa dihapus: sudah punya transaksi'], 409);
  }

/* ---------------- SUPPLIER (admin) ---------------- */
case 'supplier':
  wajibAdmin();
  out($pdo->query("SELECT s.*, (SELECT COUNT(*) FROM produk p WHERE p.id_supplier = s.id_supplier) AS jml_produk
                   FROM supplier s ORDER BY s.nama")->fetchAll());

case 'supplier_simpan':   // id kosong = tambah baru, id ada = ubah
  wajibAdmin();
  $nama = trim($in['nama'] ?? '');
  if ($nama === '') out(['error' => 'Nama supplier wajib diisi'], 400);
  $v = [$nama, trim($in['kontak'] ?? ''), trim($in['telepon'] ?? ''), trim($in['email'] ?? ''), trim($in['alamat'] ?? '')];
  if (!empty($in['id'])) {
    $pdo->prepare("UPDATE supplier SET nama=?,kontak=?,telepon=?,email=?,alamat=? WHERE id_supplier=?")
        ->execute(array_merge($v, [(int)$in['id']]));
  } else {
    $pdo->prepare("INSERT INTO supplier (nama,kontak,telepon,email,alamat) VALUES (?,?,?,?,?)")->execute($v);
  }
  out(['ok' => true]);

case 'supplier_hapus':
  wajibAdmin();
  try {
    $pdo->prepare("DELETE FROM supplier WHERE id_supplier=?")->execute([$in['id'] ?? 0]);
    out(['ok' => true]);
  } catch (PDOException $e) {
    out(['error' => 'Tidak bisa dihapus: supplier sudah punya riwayat barang masuk'], 409);
  }

/* ---------------- PRODUK & STOK ---------------- */
case 'produk':
  wajibLogin();
  $kolom = isAdmin() ? 'p.harga_beli' : '0 AS harga_beli';   // kasir tidak melihat harga modal
  out($pdo->query("SELECT p.id_produk, p.kode_sku, p.nama_produk, p.kategori, p.id_supplier, p.harga_jual,
                          p.stok, p.stok_minimum, p.masa_garansi_bulan, $kolom, s.nama AS supplier
                   FROM produk p LEFT JOIN supplier s ON s.id_supplier = p.id_supplier
                   ORDER BY p.id_produk")->fetchAll());

case 'produk_simpan':   // id kosong = tambah baru, id ada = ubah (stok diubah lewat barang masuk / penyesuaian)
  wajibAdmin();
  $sku = trim($in['sku'] ?? ''); $nama = trim($in['nama'] ?? '');
  $harga = (float)($in['harga'] ?? 0); $beli = (float)($in['harga_beli'] ?? 0);
  $kat = trim($in['kategori'] ?? '') ?: 'Lainnya';
  $sup = (int)($in['id_supplier'] ?? 0) ?: null;
  $min = max(0, (int)($in['stok_min'] ?? 5)); $gar = max(0, (int)($in['garansi'] ?? 0));
  if ($sku === '' || $nama === '' || $harga <= 0) out(['error' => 'SKU, nama, dan harga jual wajib diisi'], 400);
  if ($beli < 0) out(['error' => 'Harga beli tidak valid'], 400);
  try {
    if (!empty($in['id'])) {
      $pdo->prepare("UPDATE produk SET kode_sku=?,nama_produk=?,kategori=?,id_supplier=?,harga_beli=?,harga_jual=?,
                            stok_minimum=?,masa_garansi_bulan=? WHERE id_produk=?")
          ->execute([$sku, $nama, $kat, $sup, $beli, $harga, $min, $gar, (int)$in['id']]);
    } else {
      $stok = max(0, (int)($in['stok'] ?? 0));
      $pdo->beginTransaction();
      $pdo->prepare("INSERT INTO produk (kode_sku,nama_produk,kategori,id_supplier,harga_beli,harga_jual,stok,stok_minimum,masa_garansi_bulan)
                     VALUES (?,?,?,?,?,?,?,?,?)")
          ->execute([$sku, $nama, $kat, $sup, $beli, $harga, $stok, $min, $gar]);
      if ($stok > 0) catatStok($pdo, $pdo->lastInsertId(), 'awal', $stok, $stok, 'Stok awal produk baru', idPegawaiLogin());
      $pdo->commit();
    }
    out(['ok' => true]);
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (($e->errorInfo[1] ?? 0) == 1062) out(['error' => 'Kode SKU sudah dipakai'], 409);
    throw $e;
  }

case 'produk_hapus':
  wajibAdmin();
  try {
    $pdo->prepare("DELETE FROM produk WHERE id_produk=?")->execute([$in['id'] ?? 0]);
    out(['ok' => true]);
  } catch (PDOException $e) {
    out(['error' => 'Produk sudah dipakai di transaksi atau barang masuk'], 409);
  }

case 'stok_sesuaikan':   // stok opname: samakan stok sistem dengan hitungan fisik
  wajibAdmin();
  $id = (int)($in['id'] ?? 0); $baru = (int)($in['stok_baru'] ?? -1);
  $ket = trim($in['keterangan'] ?? '');
  if ($id <= 0 || $baru < 0) out(['error' => 'Pilih produk dan isi stok fisik (0 atau lebih)'], 400);
  $pdo->beginTransaction();
  try {
    $q = $pdo->prepare("SELECT stok FROM produk WHERE id_produk=? FOR UPDATE");
    $q->execute([$id]);
    $lama = $q->fetchColumn();
    if ($lama === false) throw new Exception('Produk tidak ditemukan');
    $selisih = $baru - (int)$lama;
    if ($selisih === 0) throw new Exception('Stok fisik sama dengan stok di sistem');
    $pdo->prepare("UPDATE produk SET stok=? WHERE id_produk=?")->execute([$baru, $id]);
    catatStok($pdo, $id, 'penyesuaian', $selisih, $baru, $ket !== '' ? $ket : 'Stok opname', idPegawaiLogin());
    $pdo->commit();
    out(['ok' => true, 'selisih' => $selisih]);
  } catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    out(['error' => $e->getMessage()], 400);
  }

case 'stok_log':
  wajibAdmin();
  $idp = (int)($in['id'] ?? 0);
  $sql = "SELECT l.tanggal, pr.nama_produk, l.tipe, l.jumlah, l.stok_sesudah, l.keterangan, g.nama AS petugas
          FROM stok_log l
          JOIN produk pr ON pr.id_produk = l.id_produk
          LEFT JOIN pegawai g ON g.id_pegawai = l.id_pegawai"
       . ($idp ? " WHERE l.id_produk = ?" : "") . " ORDER BY l.id_log DESC LIMIT 300";
  $s = $pdo->prepare($sql);
  $s->execute($idp ? [$idp] : []);
  out($s->fetchAll());

/* ---------------- BARANG MASUK / PEMBELIAN (admin) ---------------- */
case 'pembelian':
  wajibAdmin();
  out($pdo->query("SELECT b.id_pembelian, b.no_pembelian, b.tanggal, s.nama AS supplier, g.nama AS petugas,
                          b.total, b.catatan,
                          (SELECT COALESCE(SUM(jumlah),0) FROM detail_pembelian d WHERE d.id_pembelian = b.id_pembelian) AS jml_unit
                   FROM pembelian b
                   JOIN supplier s ON s.id_supplier = b.id_supplier
                   JOIN pegawai  g ON g.id_pegawai  = b.id_pegawai
                   ORDER BY b.id_pembelian DESC LIMIT 100")->fetchAll());

case 'pembelian_detail':
  wajibAdmin();
  $s = $pdo->prepare("SELECT pr.nama_produk AS nama, d.jumlah AS qty, d.harga_beli
                      FROM detail_pembelian d JOIN produk pr ON pr.id_produk = d.id_produk
                      WHERE d.id_pembelian = ? ORDER BY d.id_detail");
  $s->execute([(int)($in['id'] ?? 0)]);
  out($s->fetchAll());

case 'pembelian_simpan':   // barang masuk: stok bertambah, harga beli diperbarui, semuanya atomik
  wajibAdmin();
  $sup = (int)($in['supplier'] ?? 0);
  $items = $in['items'] ?? [];
  if ($sup <= 0) out(['error' => 'Pilih supplier dulu'], 400);
  if (!$items)   out(['error' => 'Daftar barang masuk masih kosong'], 400);
  $idPeg = idPegawaiLogin();
  if (!$idPeg) out(['error' => 'Akun ini belum terhubung ke data pegawai'], 400);

  $pdo->beginTransaction();
  try {
    $cs = $pdo->prepare("SELECT 1 FROM supplier WHERE id_supplier=?");
    $cs->execute([$sup]);
    if (!$cs->fetchColumn()) throw new Exception('Supplier tidak ditemukan');

    $total = 0; $rows = [];
    $q = $pdo->prepare("SELECT id_produk FROM produk WHERE id_produk=? FOR UPDATE");
    foreach ($items as $it) {
      $q->execute([(int)($it['id'] ?? 0)]);
      if (!$q->fetchColumn()) throw new Exception('Produk tidak ditemukan');
      $jml = (int)($it['qty'] ?? 0); $hb = (float)($it['harga_beli'] ?? 0);
      if ($jml <= 0) throw new Exception('Jumlah barang masuk harus lebih dari 0');
      if ($hb <= 0)  throw new Exception('Harga beli harus lebih dari 0');
      $total += $jml * $hb;
      $rows[] = [(int)$it['id'], $jml, $hb];
    }
    $pdo->prepare("INSERT INTO pembelian (no_pembelian,tanggal,id_supplier,id_pegawai,total,catatan)
                   VALUES (?,NOW(),?,?,?,?)")
        ->execute([uniqid('P'), $sup, $idPeg, $total, trim($in['catatan'] ?? '')]);
    $id = $pdo->lastInsertId();
    $no = sprintf('PO-%04d', $id);
    $pdo->prepare("UPDATE pembelian SET no_pembelian=? WHERE id_pembelian=?")->execute([$no, $id]);

    $d  = $pdo->prepare("INSERT INTO detail_pembelian (id_pembelian,id_produk,jumlah,harga_beli) VALUES (?,?,?,?)");
    $up = $pdo->prepare("UPDATE produk SET stok = stok + ?, harga_beli = ? WHERE id_produk = ?");
    $sk = $pdo->prepare("SELECT stok FROM produk WHERE id_produk=?");
    foreach ($rows as $r) {
      $d->execute([$id, $r[0], $r[1], $r[2]]);
      $up->execute([$r[1], $r[2], $r[0]]);
      $sk->execute([$r[0]]);
      catatStok($pdo, $r[0], 'masuk', $r[1], (int)$sk->fetchColumn(), 'Barang masuk ' . $no, $idPeg);
    }
    $pdo->commit();
    out(['ok' => true, 'no_pembelian' => $no, 'total' => $total]);
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Simpan pembelian gagal: ' . $e->getMessage());
    out(['error' => 'Gagal menyimpan ke database'], 500);
  } catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    out(['error' => $e->getMessage()], 400);
  }

/* ---------------- PENJUALAN ---------------- */
case 'simpan':   // transaksi + detail + pembayaran + stok keluar, semuanya atomik
  wajibLogin();
  $items = $in['items'] ?? [];
  if (!$items) out(['error' => 'Keranjang kosong'], 400);
  $pel = (int)($in['pelanggan'] ?? 0);
  if ($pel <= 0) out(['error' => 'Pilih pelanggan dulu'], 400);
  $idPeg = idPegawaiLogin();
  if (!$idPeg) out(['error' => 'Akun ini belum terhubung ke data pegawai'], 400);
  $metode = $in['metode'] ?? 'tunai';
  if (!in_array($metode, ['tunai', 'transfer', 'kartu', 'e_wallet'], true)) out(['error' => 'Metode bayar tidak valid'], 400);
  if ($metode !== 'tunai' && trim($in['ref'] ?? '') === '') out(['error' => 'Isi nomor referensi'], 400);

  // gabungkan baris produk yang sama supaya pengecekan stok akurat
  $gab = [];
  foreach ($items as $it) {
    $pid = (int)($it['id'] ?? 0);
    $gab[$pid] = ($gab[$pid] ?? 0) + max(1, (int)($it['qty'] ?? 1));
  }

  $pdo->beginTransaction();
  try {
    $q = $pdo->prepare("SELECT id_produk, nama_produk, harga_jual, harga_beli, stok FROM produk WHERE id_produk=? FOR UPDATE");
    $sub = 0; $rows = [];
    foreach ($gab as $pid => $jml) {      // harga dan stok diambil dari DB, bukan dari browser
      $q->execute([$pid]);
      $p = $q->fetch();
      if (!$p) throw new Exception('Produk tidak ditemukan');
      if ($p['stok'] < $jml) throw new Exception("Stok {$p['nama_produk']} tidak cukup (sisa {$p['stok']})");
      $sub += $p['harga_jual'] * $jml;
      $rows[] = [$p['id_produk'], $jml, $p['harga_jual'], $p['harga_beli'], $p['stok'] - $jml];
    }
    $dis   = max(0, min((float)($in['diskon'] ?? 0), $sub));
    $pajak = round(($sub - $dis) * 0.11);
    $total = $sub - $dis + $pajak;

    $pdo->prepare("INSERT INTO penjualan (no_faktur,tanggal,id_pelanggan,id_pegawai,subtotal,diskon,pajak,total_bayar)
                   VALUES (?,NOW(),?,?,?,?,?,?)")
        ->execute([uniqid('T'), $pel, $idPeg, $sub, $dis, $pajak, $total]);
    $id = $pdo->lastInsertId();
    $faktur = sprintf('INV-%04d', $id);
    $pdo->prepare("UPDATE penjualan SET no_faktur=? WHERE id_penjualan=?")->execute([$faktur, $id]);

    $d  = $pdo->prepare("INSERT INTO detail_penjualan (id_penjualan,id_produk,jumlah,harga,hpp) VALUES (?,?,?,?,?)");
    $up = $pdo->prepare("UPDATE produk SET stok = ? WHERE id_produk = ?");
    foreach ($rows as $r) {
      $d->execute([$id, $r[0], $r[1], $r[2], $r[3]]);
      $up->execute([$r[4], $r[0]]);
      catatStok($pdo, $r[0], 'keluar', -$r[1], $r[4], 'Penjualan ' . $faktur, $idPeg);
    }

    $pdo->prepare("INSERT INTO pembayaran (id_penjualan,metode,jumlah_bayar,tanggal_bayar,no_referensi)
                   VALUES (?,?,?,NOW(),?)")
        ->execute([$id, $metode, $total, $metode === 'tunai' ? null : trim($in['ref'])]);

    $pdo->commit();
    out(['ok' => true, 'total' => $total, 'no_faktur' => $faktur]);
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Simpan transaksi gagal: ' . $e->getMessage());
    out(['error' => 'Gagal menyimpan ke database'], 500);
  } catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    out(['error' => $e->getMessage()], 400);
  }

case 'struk':    // data lengkap satu faktur untuk dicetak
  wajibLogin();
  $faktur = trim($in['faktur'] ?? '');
  $s = $pdo->prepare("SELECT j.id_penjualan, j.no_faktur, j.tanggal, p.nama AS pelanggan, g.nama AS kasir,
                             j.subtotal, j.diskon, j.pajak, j.total_bayar
                      FROM penjualan j
                      JOIN pelanggan p ON p.id_pelanggan = j.id_pelanggan
                      JOIN pegawai   g ON g.id_pegawai   = j.id_pegawai
                      WHERE j.no_faktur = ?");
  $s->execute([$faktur]);
  $h = $s->fetch();
  if (!$h) out(['error' => 'Faktur tidak ditemukan'], 404);

  $s = $pdo->prepare("SELECT pr.nama_produk AS nama, d.jumlah AS qty, d.harga
                      FROM detail_penjualan d JOIN produk pr ON pr.id_produk = d.id_produk
                      WHERE d.id_penjualan = ? ORDER BY d.id_detail");
  $s->execute([$h['id_penjualan']]);
  $h['items'] = $s->fetchAll();

  $s = $pdo->prepare("SELECT metode, no_referensi FROM pembayaran WHERE id_penjualan = ? ORDER BY id_pembayaran LIMIT 1");
  $s->execute([$h['id_penjualan']]);
  $b = $s->fetch() ?: ['metode' => '-', 'no_referensi' => null];
  $h['metode'] = $b['metode'];
  $h['no_referensi'] = $b['no_referensi'];
  out($h);

case 'laporan':
  wajibLogin();
  out($pdo->query("SELECT * FROM v_laporan_penjualan ORDER BY tanggal DESC")->fetchAll());

default:
  out(['error' => 'Aksi tidak dikenal'], 404);
}
