<?php
// config/vision_config.php
require_once __DIR__ . '/../includes/init.php';

// Secara dinamis mengambil API Key dari database (Tabel settings).
// Anda dapat memasukkan API Key Google Cloud Vision Anda melalui menu Pengaturan nanti.
$vision_api_key = get_setting('google_vision_api_key', 'MASUKKAN_API_KEY_DISINI');

return [
    'api_key' => $vision_api_key,
    'api_url' => 'https://vision.googleapis.com/v1/images:annotate?key=' . $vision_api_key
];