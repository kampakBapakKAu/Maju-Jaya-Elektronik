<?php
// Pengaturan koneksi MySQL (default XAMPP: user root, password kosong)
$DB_HOST = 'localhost';
$DB_NAME = 'dbtoko';
$DB_USER = 'root';
$DB_PASS = '';

try {
  $pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER, $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
     PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
  );
} catch (PDOException $e) {
  error_log('Koneksi DB gagal: ' . $e->getMessage());
  http_response_code(500);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['error' => 'Gagal koneksi database. Pastikan MySQL di XAMPP sudah Start dan database dbtoko sudah diimport.']);
  exit;
}
