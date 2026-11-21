<?php
// includes/init.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Muat autoloader Composer untuk PhpSpreadsheet
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool {
    return isset($_SESSION['user']) && !empty($_SESSION['user']['id']);
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function require_role(array $allowed_roles): void {
    require_login();
    $user = current_user();
    if (!in_array($user['role'], $allowed_roles, true)) {
        http_response_code(403);
        die('Akses ditolak: Hak akses (' . esc($user['role']) . ') tidak diizinkan membuka modul ini.');
    }
}

// Handler Global Toggle Tema (Light / Dark Mode)
if (isset($_GET['toggle_theme'])) {
    $currentTheme = get_setting('theme', 'light');
    set_setting('theme', $currentTheme === 'dark' ? 'light' : 'dark');
    $backUrl = strtok($_SERVER['HTTP_REFERER'] ?? 'dashboard.php', '?');
    header('Location: ' . $backUrl);
    exit;
}