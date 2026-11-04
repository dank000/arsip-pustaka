<?php
// includes/functions.php

function esc(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function get_school_logo(): ?string {
    $root = realpath(__DIR__ . '/..');
    // Prioritaskan pencarian file .png transparan terlebih dahulu
    $candidates = [
        'assets/img/logo_smpn3_gunung_sindur.png',
        'assets/img/logo.png',
        'logo_smpn3_gunung_sindur.png',
        'logo.png',
        'assets/img/logo_smpn3_gunung_sindur.jpg',
        'logo_smpn3_gunung_sindur.jpg'
    ];
    foreach ($candidates as $relPath) {
        $fullPath = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        if (file_exists($fullPath)) {
            return $relPath;
        }
    }
    // Jika Anda menamai file .png dengan nama lain di dalam folder assets/img/, ambil otomatis:
    $imgDir = $root . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img';
    if (is_dir($imgDir)) {
        $files = glob($imgDir . DIRECTORY_SEPARATOR . '*.{png,PNG,webp,jpg,jpeg}', GLOB_BRACE);
        if (!empty($files)) {
            return 'assets/img/' . basename($files[0]);
        }
    }
    return null;
}

function get_setting(string $key, string $default = ''): string {
    try {
        $stmt = db()->prepare("SELECT v FROM settings WHERE k = ? LIMIT 1");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        return $row ? (string)$row['v'] : $default;
    } catch (Exception $e) {
        return $default;
    }
}

function set_setting(string $key, string $value): bool {
    $stmt = db()->prepare("INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
    return $stmt->execute([$key, $value]);
}

function generate_archive_code(PDO $pdo): string {
    $year = date('Y');
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM archives WHERE archive_code LIKE ?");
    $stmt->execute(["ARS-$year-%"]);
    $next = ((int)$stmt->fetchColumn()) + 1;
    return sprintf("ARS-%s-%04d", $year, $next);
}

function get_dashboard_stats(PDO $pdo): array {
    $totalArchives = (int)$pdo->query("SELECT COUNT(*) FROM archives")->fetchColumn();
    $digitizedScan = (int)$pdo->query("SELECT COUNT(*) FROM archives WHERE scan_image_path IS NOT NULL AND scan_image_path != ''")->fetchColumn();
    $totalDict     = (int)$pdo->query("SELECT COUNT(*) FROM master_dictionary")->fetchColumn();
    $avgAccuracy   = (float)$pdo->query("SELECT COALESCE(AVG(avg_similarity), 0) FROM ocr_levenshtein_logs")->fetchColumn();

    return [
        'total_archives' => $totalArchives,
        'digitized_scan' => $digitizedScan,
        'total_dict'     => $totalDict,
        'avg_accuracy'   => round($avgAccuracy, 2)
    ];
}