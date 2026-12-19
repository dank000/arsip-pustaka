<?php
// process_ocr.php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/levenshtein_helper.php';
require_role(['admin', 'petugas']);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Metode permintaan tidak valid.']);
    exit;
}

if (!verify_csrf()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.']);
    exit;
}

$config = file_exists(__DIR__ . '/config/vision_config.php') ? (require __DIR__ . '/config/vision_config.php') : [];
$dbApiKey = get_setting('google_vision_api_key', '');
if ($dbApiKey !== '') {
    $config['api_key'] = $dbApiKey;
    $config['api_url'] = 'https://vision.googleapis.com/v1/images:annotate?key=' . urlencode($dbApiKey);
}
$ocrMode = $_POST['ocr_mode'] ?? 'vision';

$maxBytes = 5 * 1024 * 1024;
$allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$rawImageBytes = '';

if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
    if ($_FILES['image_file']['size'] > $maxBytes) {
        echo json_encode(['success' => false, 'message' => 'Ukuran gambar maksimal 5 MB.']);
        exit;
    }
    $rawImageBytes = file_get_contents($_FILES['image_file']['tmp_name']);
} elseif (isset($_POST['image_base64'])) {
    $parts = explode(',', $_POST['image_base64']);
    $rawImageBytes = base64_decode(isset($parts[1]) ? $parts[1] : $parts[0], true) ?: '';
    if (strlen($rawImageBytes) > $maxBytes) {
        echo json_encode(['success' => false, 'message' => 'Ukuran gambar maksimal 5 MB.']);
        exit;
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Gambar tidak ditemukan.']);
    exit;
}

$imgInfo = @getimagesizefromstring($rawImageBytes);
$mimeType = $imgInfo['mime'] ?? '';
if ($imgInfo === false || !isset($allowedMimes[$mimeType])) {
    echo json_encode(['success' => false, 'message' => 'Format file tidak didukung. Gunakan gambar JPG, PNG, atau WEBP.']);
    exit;
}
$fileExt = $allowedMimes[$mimeType];
$base64Image = base64_encode($rawImageBytes);

$rawText = '';
$visionData = null;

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
    $isLocalEnv = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', 'arsip-pustaka.test'], true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, !$isLocalEnv);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $isLocalEnv ? 0 : 2);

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

$uploadDir = __DIR__ . '/uploads/arsip_scan/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}
$origTag = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['orig_file_tag'] ?? ''));
$origTag = substr($origTag, 0, 55);
$filePrefix = $origTag !== '' ? ('scan_' . $origTag . '_') : 'scan_';
$fileName = $filePrefix . time() . '_' . bin2hex(random_bytes(3)) . '.' . $fileExt;
$relImagePath = 'uploads/arsip_scan/' . $fileName;
file_put_contents($uploadDir . $fileName, $rawImageBytes);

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

// Ekstrak koordinat kata (boundingPoly) dari Cloud Vision untuk fitur blok teks di atas gambar
$ocrBoxes = [];
if (!empty($visionData['responses'][0]['textAnnotations'])) {
    $page = $visionData['responses'][0]['fullTextAnnotation']['pages'][0] ?? null;
    $imgW = (int)($page['width'] ?? 0);
    $imgH = (int)($page['height'] ?? 0);
    if ($imgW <= 0 || $imgH <= 0) {
        $imgInfo = @getimagesizefromstring(base64_decode($base64Image));
        $imgW = (int)($imgInfo[0] ?? 1000);
        $imgH = (int)($imgInfo[1] ?? 1000);
    }

    // Peta koreksi Levenshtein agar teks yang diblok di atas gambar sudah terkoreksi
    $corrMap = [];
    foreach ($result['matrix_details'] as $md) {
        $corrMap[strtolower($md['original'])] = $md['corrected'];
    }

    $annotations = $visionData['responses'][0]['textAnnotations'];
    for ($i = 1; $i < count($annotations); $i++) {
        $ann   = $annotations[$i];
        $word  = trim($ann['description'] ?? '');
        $verts = $ann['boundingPoly']['vertices'] ?? [];
        if ($word === '' || count($verts) < 4) continue;

        $xs = array_map(fn($v) => (int)($v['x'] ?? 0), $verts);
        $ys = array_map(fn($v) => (int)($v['y'] ?? 0), $verts);
        $minX = max(0, min($xs));
        $maxX = min($imgW, max($xs));
        $minY = max(0, min($ys));
        $maxY = min($imgH, max($ys));

        $cleanKey    = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $word));
        $displayWord = $corrMap[strtolower($word)] ?? ($corrMap[$cleanKey] ?? $word);

        $ocrBoxes[] = [
            'text' => $displayWord,
            'x'    => round(($minX / $imgW) * 100, 3),
            'y'    => round(($minY / $imgH) * 100, 3),
            'w'    => round((max(1, $maxX - $minX) / $imgW) * 100, 3),
            'h'    => round((max(1, $maxY - $minY) / $imgH) * 100, 3),
        ];
    }
}

// Ambil hint penerbit & kota dari master_dictionary untuk Auto-Fill dinamis
$dictPenerbit = db()->query("SELECT word FROM master_dictionary WHERE field_type = 'penerbit'")->fetchAll(PDO::FETCH_COLUMN);
$dictKota     = db()->query("SELECT word FROM master_dictionary WHERE field_type = 'kota'")->fetchAll(PDO::FETCH_COLUMN);

echo json_encode([
    'success' => true,
    'image_path' => $relImagePath,
    'data' => [
        'raw_text' => $result['raw_text'],
        'corrected_text' => $result['corrected_text'],
        'ocr_boxes' => $ocrBoxes,
        'dict_hints' => [
            'penerbit' => $dictPenerbit,
            'kota' => $dictKota
        ],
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