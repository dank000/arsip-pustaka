CREATE DATABASE IF NOT EXISTS `db_arsip_pustaka` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `db_arsip_pustaka`;

-- 1. Tabel Users (Multi-User: Admin, Petugas Perpustakaan, Kepala Perpustakaan)
CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `fullname` VARCHAR(100) NOT NULL,
  `nip` VARCHAR(30) DEFAULT NULL,
  `role` ENUM('admin', 'petugas', 'kepala') NOT NULL DEFAULT 'petugas',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Password default semua akun di bawah ini adalah: admin123
INSERT INTO `users` (`username`, `password_hash`, `fullname`, `nip`, `role`) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Gabriel Othmar Danken Saskara', 'IT-SMPN3GS', 'admin'),
('petugas', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Petugas Perpustakaan SMPN 3', '19900101202012', 'petugas'),
('kepala', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Kepala Perpustakaan SMPN 3', '19820512201001', 'kepala');

-- 2. Tabel Pengaturan Sistem (termasuk API Key Cloud Vision & Tema)
CREATE TABLE `settings` (
  `k` VARCHAR(64) PRIMARY KEY,
  `v` TEXT DEFAULT NULL,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO `settings` (`k`, `v`) VALUES
('theme', 'light'),
('school_name', 'SMP Negeri 3 Gunungsindur'),
('google_vision_api_key', ''),
('levenshtein_threshold', '3');

-- 3. Tabel Kamus Master (Referensi Pencocokan Algoritma Levenshtein Distance)
CREATE TABLE `master_dictionary` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `word` VARCHAR(150) NOT NULL,
  `field_type` ENUM('umum', 'judul', 'pengarang', 'penerbit', 'kota', 'kategori') NOT NULL DEFAULT 'umum',
  `frequency` INT DEFAULT 1,
  UNIQUE KEY `uq_word_type` (`word`, `field_type`),
  INDEX `idx_word` (`word`)
) ENGINE=InnoDB;

INSERT INTO `master_dictionary` (`word`, `field_type`) VALUES
('Matematika', 'judul'), ('Bahasa', 'judul'), ('Indonesia', 'judul'), ('Inggris', 'judul'),
('Sunda', 'judul'), ('Pengetahuan', 'judul'), ('Alam', 'judul'), ('Sosial', 'judul'),
('Pendidikan', 'judul'), ('Pancasila', 'judul'), ('Kewarganegaraan', 'judul'), ('Agama', 'judul'),
('Islam', 'judul'), ('Prakarya', 'judul'), ('Informatika', 'judul'), ('Seni', 'judul'),
('Budaya', 'judul'), ('Jasmani', 'judul'), ('Olahraga', 'judul'), ('Kesehatan', 'judul'),
('Ensiklopedia', 'judul'), ('Kamus', 'judul'), ('Besar', 'judul'), ('Nusantara', 'judul'),
('Sejarah', 'judul'), ('Geografi', 'judul'), ('Biologi', 'judul'), ('Fisika', 'judul'),
('Erlangga', 'penerbit'), ('Yudhistira', 'penerbit'), ('Gramedia', 'penerbit'), ('Pustaka', 'penerbit'),
('Kemendikbud', 'penerbit'), ('Balai', 'penerbit'), ('Tiga', 'penerbit'), ('Serangkai', 'penerbit'),
('Mizan', 'penerbit'), ('kanisius', 'penerbit'), (' Intan', 'penerbit'), ('Pariwara', 'penerbit'),
('Jakarta', 'kota'), ('Bandung', 'kota'), ('Bogor', 'kota'), ('Yogyakarta', 'kota'), ('Surabaya', 'kota'),
('Solo', 'kota'), ('Semarang', 'kota'), ('Depok', 'kota');

-- 4. Tabel Utama Arsip Pustaka (Standar INLISLite + Metadata Europeana)
CREATE TABLE `archives` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `archive_code` VARCHAR(40) NOT NULL UNIQUE COMMENT 'Kode unik Europeana-style (misal: ARS-2026-0001)',
  `no_induk` VARCHAR(50) NOT NULL COMMENT 'Nomor Induk / Inventaris Buku Induk',
  `call_number` VARCHAR(100) DEFAULT NULL COMMENT 'Nomor Panggil',
  `dewey_no` VARCHAR(50) DEFAULT NULL COMMENT 'Klasifikasi DDC (000-900)',
  `title` VARCHAR(500) NOT NULL,
  `author` VARCHAR(300) DEFAULT NULL,
  `publisher` VARCHAR(200) DEFAULT NULL,
  `publish_location` VARCHAR(100) DEFAULT NULL,
  `publish_year` VARCHAR(10) DEFAULT NULL,
  `edition` VARCHAR(100) DEFAULT NULL,
  `isbn` VARCHAR(50) DEFAULT NULL,
  `physical_desc` VARCHAR(150) DEFAULT NULL COMMENT 'Halaman, ukuran cm (Standar INLISLite)',
  `category` VARCHAR(100) DEFAULT 'Koleksi Umum' COMMENT 'Koleksi Umum, Referensi, Fiksi, Buku Paket',
  `source_type` VARCHAR(100) DEFAULT 'Pembelian' COMMENT 'Pembelian, Hibah/BOS, Sumbangan',
  `total_count` INT NOT NULL DEFAULT 1,
  `available_stock` INT NOT NULL DEFAULT 1,
  `condition_status` ENUM('Tersedia', 'Rusak', 'Hilang', 'Tandon') DEFAULT 'Tersedia',
  `scan_image_path` VARCHAR(255) DEFAULT NULL COMMENT 'Path citra arsip tulisan tangan asli',
  `ocr_raw_text` TEXT DEFAULT NULL COMMENT 'Teks mentah hasil Cloud Vision API',
  `ocr_corrected_text` TEXT DEFAULT NULL COMMENT 'Teks setelah dikoreksi Levenshtein Distance',
  `avg_similarity` DECIMAL(5,2) DEFAULT 100.00 COMMENT 'Rata-rata kemiripan (%) hasil pengujian OCR',
  `digitized_by` INT DEFAULT NULL,
  `verified_by` INT DEFAULT NULL,
  `verification_status` ENUM('Draft', 'Terverifikasi') DEFAULT 'Terverifikasi',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_archives_digitized` FOREIGN KEY (`digitized_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 5. Tabel Log Pengujian OCR & Levenshtein Distance (Khusus Data Bab 4 Skripsi)
CREATE TABLE `ocr_levenshtein_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `archive_id` INT DEFAULT NULL,
  `image_path` VARCHAR(255) NOT NULL,
  `raw_text` TEXT NOT NULL,
  `corrected_text` TEXT NOT NULL,
  `total_words` INT NOT NULL DEFAULT 0,
  `corrected_words_count` INT NOT NULL DEFAULT 0,
  `avg_distance` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `avg_similarity` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
  `processing_time_ms` INT DEFAULT 0,
  `word_details_json` LONGTEXT DEFAULT NULL COMMENT 'JSON detail kata, kamus terpilih, distance, dan % similarity',
  `tested_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_logs_archive` FOREIGN KEY (`archive_id`) REFERENCES `archives`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_logs_user` FOREIGN KEY (`tested_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;