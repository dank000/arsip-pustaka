<?php
// process_ocr.php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/levenshtein_helper.php';
require_role(['admin', 'petugas']);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$config = require __DIR__ . '/config/vision_config.php';
if (empty($config['api_key']) || $config['api_key'] === 'MASUKKAN_API_KEY_DISINI') {
    echo json_encode(['success' => false, 'message' => 'API Key Cloud Vision belum diatur. Silakan atur di modul Pengaturan.']);
    exit;
}

$base64Image = '';

if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
    $base64Image = base64_encode(file_get_contents($_FILES['image_file']['tmp_name']));
} elseif (isset($_POST['image_base64'])) {
    $parts = explode(',', $_POST['image_base64']);
    $base64Image = isset($parts[1]) ? $parts[1] : $parts[0];
} else {
    echo json_encode(['success' => false, 'message' => 'Gambar tidak ditemukan.']);
    exit;
}

// Payload Dokumentasi Teks untuk Cloud Vision API
$payload = json_encode([
    'requests' => [
        [
            'image' => ['content' => $base64Image],
            'features' => [['type' => 'DOCUMENT_TEXT_DETECTION']]
        ]
    ]
]);

// Request cURL ke Google API
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $config['api_url']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    echo json_encode(['success' => false, 'message' => 'Gagal menghubungi Cloud Vision API (Kode HTTP: ' . $httpCode . '). Periksa kembali API Key Anda.']);
    exit;
}

$visionData = json_decode($response, true);
$rawText = $visionData['responses'][0]['fullTextAnnotation']['text'] ?? '';

if (empty($rawText)) {
    echo json_encode(['success' => false, 'message' => 'Tidak ada teks yang terdeteksi oleh OCR pada gambar tersebut.']);
    exit;
}

// Proses teks melalui Engine Levenshtein
$startTime = microtime(true);
$result = process_levenshtein_correction(db(), $rawText);
$endTime = microtime(true);
$processingTimeMs = round(($endTime - $startTime) * 1000);

// Simpan gambar secara lokal sebagai jejak digitalisasi
$uploadDir = __DIR__ . '/uploads/arsip_scan/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}
$fileName = 'scan_' . time() . '.jpg';
file_put_contents($uploadDir . $fileName, base64_decode($base64Image));

echo json_encode([
    'success' => true,
    'image_path' => 'uploads/arsip_scan/' . $fileName,
    'data' => [
        'raw_text' => $result['raw_text'],
        'corrected_text' => $result['corrected_text'],
        'metrics' => [
            'total_words' => $result['total_words'],
            'corrected_words_count' => $result['corrected_words_count'],
            'avg_distance' => $result['avg_distance'],
            'avg_similarity' => $result['avg_similarity'],
            'processing_time_ms' => $processingTimeMs,
            'matrix_details' => $result['matrix_details']
        ]
    ]
]);