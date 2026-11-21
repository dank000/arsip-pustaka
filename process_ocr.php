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

$config = file_exists(__DIR__ . '/config/vision_config.php') ? (require __DIR__ . '/config/vision_config.php') : [];
$dbApiKey = get_setting('google_vision_api_key', '');
if ($dbApiKey !== '') {
    $config['api_key'] = $dbApiKey;
    $config['api_url'] = 'https://vision.googleapis.com/v1/images:annotate?key=' . urlencode($dbApiKey);
}
$ocrMode = $_POST['ocr_mode'] ?? 'vision'; // 'vision' atau 'simulasi'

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

$rawText = '';

if ($ocrMode === 'simulasi') {
    // Mode Simulasi Tulisan Tangan Buku Induk (mengandung typo khas OCR tulisan tangan untuk diuji oleh Levenshtein)
    $samples = [
        "No Induk: 00142/PUST/2024\nJudul Buku: Matemtika Dasar dan Pengethuan Alam\nPengarang: Dr. Budi Santoso\nPenerbit: Erlanga\nKota Terbit: Jakrta\nTahun: 2023\nKategori: Koleksi Umum",
        "No Induk: 00218/PUST/2024\nJudul Buku: Kamus Besar Bahsa Indonsia dan Sastra Sunda\nPengarang: Siti Aminah\nPenerbit: Gramdia Pustka\nKota Terbit: Bandng\nTahun: 2022\nKategori: Referensi",
        "No Induk: 00309/PUST/2024\nJudul Buku: Penddikan Pancsila dan Kewarganegaran\nPengarang: Ahmad Dahlan\nPenerbit: Yudistira\nKota Terbit: Bogr\nTahun: 2024\nKategori: Buku Paket"
    ];
    $rawText = !empty($_POST['custom_raw_text']) ? trim($_POST['custom_raw_text']) : $samples[array_rand($samples)];
} else {
    if (empty($config['api_key']) || $config['api_key'] === 'MASUKKAN_API_KEY_DISINI') {
        echo json_encode([
            'success' => false,
            'message' => 'API Key Cloud Vision belum diisi. Pilih "Mode Simulasi / Uji Levenshtein" pada opsi mode di atas tombol proses untuk mencoba aplikasi tanpa API Key!'
        ]);
        exit;
    }

    $payload = json_encode([
        'requests' => [
            [
                'image' => ['content' => $base64Image],
                'features' => [['type' => 'DOCUMENT_TEXT_DETECTION']]
            ]
        ]
    ]);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $config['api_url']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    // Penting untuk Laragon Windows agar tidak gagal SSL certificate
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        $errDetail = json_decode($response, true)['error']['message'] ?? $curlErr;
        echo json_encode(['success' => false, 'message' => "Gagal menghubungi Cloud Vision API (HTTP $httpCode): $errDetail"]);
        exit;
    }

    $visionData = json_decode($response, true);
    $rawText = $visionData['responses'][0]['fullTextAnnotation']['text'] ?? '';
}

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
$relImagePath = 'uploads/arsip_scan/' . $fileName;
file_put_contents($uploadDir . $fileName, base64_decode($base64Image));

// Simpan otomatis ke tabel ocr_levenshtein_logs untuk Bab 4 & Dashboard
$stmtLog = db()->prepare("
    INSERT INTO ocr_levenshtein_logs 
    (image_path, raw_text, corrected_text, total_words, corrected_words_count, avg_distance, avg_similarity, processing_time_ms, word_details_json, tested_by)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");
$stmtLog->execute([
    $relImagePath,
    $result['raw_text'],
    $result['corrected_text'],
    $result['total_words'],
    $result['corrected_words_count'],
    $result['avg_distance'],
    $result['avg_similarity'],
    $processingTimeMs,
    json_encode($result['matrix_details'], JSON_UNESCAPED_UNICODE),
    current_user()['id'] ?? null
]);

echo json_encode([
    'success' => true,
    'image_path' => $relImagePath,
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