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
    if ($key === 'theme' && empty($_SESSION['user']['id']) && !empty($_SESSION['guest_theme'])) {
        return (string)$_SESSION['guest_theme'];
    }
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

function generate_loan_code(PDO $pdo): string {
    $ym = date('Ym');
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE loan_code LIKE ?");
    $stmt->execute(["PJM-$ym-%"]);
    $next = ((int)$stmt->fetchColumn()) + 1;
    return sprintf("PJM-%s-%03d", $ym, $next);
}

function get_dashboard_stats(PDO $pdo): array {
    $totalArchives = (int)$pdo->query("SELECT COUNT(*) FROM archives")->fetchColumn();
    $totalExemplar = (int)$pdo->query("SELECT COALESCE(SUM(total_count), 0) FROM archives")->fetchColumn();
    $digitizedScan = (int)$pdo->query("SELECT COUNT(*) FROM archives WHERE (scan_image_path IS NOT NULL AND scan_image_path != '') OR (ocr_raw_text IS NOT NULL AND ocr_raw_text != '')")->fetchColumn();
    $totalDict     = (int)$pdo->query("SELECT COUNT(*) FROM master_dictionary")->fetchColumn();
    $totalLogs     = (int)$pdo->query("SELECT COUNT(*) FROM ocr_levenshtein_logs")->fetchColumn();

    $activeLoans = 0;
    try {
        $activeLoans = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status IN ('Dipinjam', 'Terlambat')")->fetchColumn();
    } catch (Exception $e) {
        $activeLoans = 0;
    }

    if ($totalLogs > 0) {
        $avgAccuracy = (float)$pdo->query("SELECT COALESCE(AVG(avg_similarity), 0) FROM ocr_levenshtein_logs")->fetchColumn();
    } else {
        $avgAccuracy = (float)$pdo->query("SELECT COALESCE(AVG(avg_similarity), 0) FROM archives")->fetchColumn();
    }

    return [
        'total_archives' => $totalArchives,
        'total_exemplar' => $totalExemplar,
        'digitized_scan' => $digitizedScan,
        'total_dict'     => $totalDict,
        'total_logs'     => $totalLogs,
        'active_loans'   => $activeLoans,
        'avg_accuracy'   => round($avgAccuracy, 2)
    ];
}