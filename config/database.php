<?php
// config/database.php - Koneksi PDO MySQL 8.0 Laragon
$DB_HOST = '127.0.0.1';
$DB_NAME = 'db_arsip_pustaka';
$DB_USER = 'root';
$DB_PASS = '';

try {
    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Exception $e) {
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(500);
    die("Koneksi database gagal. Pastikan database 'db_arsip_pustaka' sudah diimpor di HeidiSQL Laragon.");
}

function db(): PDO {
    global $pdo;
    return $pdo;
}