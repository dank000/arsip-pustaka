<?php
// scan_ocr.php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/ddc_data.php';
require_role(['admin', 'petugas']);

// Cek duplikasi foto arsip berdasarkan tag nama file + ukuran asli (tanpa ubah struktur DB)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['check_scan_tag'])) {
    header('Content-Type: application/json');
    $tag = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$_GET['check_scan_tag']);
    $tag = substr($tag, 0, 55);
    if ($tag === '') {
        echo json_encode(['found' => false]);
        exit;
    }
    $likePattern = 'uploads/arsip_scan/scan_' . $tag . '_%';
    $pdo = db();

    $stmtArc = $pdo->prepare("SELECT COUNT(*) AS total, MAX(created_at) AS last_at FROM archives WHERE scan_image_path LIKE ?");
    $stmtArc->execute([$likePattern]);
    $arcRow = $stmtArc->fetch(PDO::FETCH_ASSOC);

    $stmtLog = $pdo->prepare("SELECT COUNT(*) AS total, MAX(created_at) AS last_at FROM ocr_levenshtein_logs WHERE image_path LIKE ?");
    $stmtLog->execute([$likePattern]);
    $logRow = $stmtLog->fetch(PDO::FETCH_ASSOC);

    $savedCount = (int)($arcRow['total'] ?? 0);
    $scanCount  = (int)($logRow['total'] ?? 0);

    echo json_encode([
        'found'         => ($savedCount > 0 || $scanCount > 0),
        'saved_count'   => $savedCount,
        'last_saved_at' => $arcRow['last_at'] ?? null,
        'scan_count'    => $scanCount,
        'last_scan_at'  => $logRow['last_at'] ?? null
    ]);
    exit;
}

// Mode simpan arsip (Tunggal & Multi-Buku via Bagian 3)

// Proses Simpan ke Katalog Arsip (Mendukung Simpan Biasa & Simpan Multi-Buku via AJAX)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_arsip'])) {
    $isAjax = !empty($_POST['ajax_save']);
    if (!verify_csrf()) {
        if ($isAjax) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.']);
            exit;
        }
        $error_simpan = "Sesi tidak valid. Silakan muat ulang halaman dan coba lagi.";
    } else {
    try {
        $pdo = db();
        $archive_code     = generate_archive_code($pdo);
        $no_induk         = trim($_POST['no_induk'] ?? '') ?: ('SIM-' . time());
        $title            = trim($_POST['judul'] ?? '') ?: 'Tanpa Judul';
        $isbn             = trim($_POST['isbn'] ?? '');
        $author           = trim($_POST['pengarang'] ?? '-') ?: '-';
        $publisher        = trim($_POST['penerbit'] ?? '-') ?: '-';
        $publish_location = trim($_POST['kota_terbit'] ?? '');
        $publish_year     = trim($_POST['tahun'] ?? date('Y')) ?: date('Y');
        $dewey_no         = trim($_POST['dewey_no'] ?? '');
        $call_number      = trim($_POST['call_number'] ?? '');
        $category         = trim($_POST['kategori'] ?? 'Koleksi Umum') ?: 'Koleksi Umum';
        $total_count      = max(1, (int)($_POST['total_count'] ?? 1));
        $scan_image_path  = trim($_POST['scan_image_path'] ?? '');
        $ocr_raw_text     = trim($_POST['ocr_raw_text'] ?? '');
        $ocr_corrected    = trim($_POST['ocr_corrected_text'] ?? '');
        $avg_similarity   = (float)($_POST['avg_similarity'] ?? 100);
        $userId           = current_user()['id'] ?? null;

        $stmt = $pdo->prepare("
            INSERT INTO archives 
            (archive_code, no_induk, isbn, call_number, dewey_no, title, author, publisher, publish_location, publish_year, category, total_count, available_stock, scan_image_path, ocr_raw_text, ocr_corrected_text, avg_similarity, digitized_by, verified_by, verification_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Terverifikasi')
        ");
        $stmt->execute([
            $archive_code, $no_induk, $isbn, $call_number, $dewey_no, $title, $author, $publisher, $publish_location, $publish_year,
            $category, $total_count, $total_count, $scan_image_path, $ocr_raw_text, $ocr_corrected, $avg_similarity, $userId, $userId
        ]);
        $newArchiveId = (int)$pdo->lastInsertId();

        // Auto-Learn: Masukkan kosakata judul & penerbit yang sudah valid ke Kamus Master
        if (!empty($_POST['auto_learn'])) {
            $stmtDict = $pdo->prepare("INSERT IGNORE INTO master_dictionary (word, field_type) VALUES (?, ?)");
            foreach (preg_split('/\s+/', $title) as $w) {
                $cleanW = preg_replace('/[^a-zA-Z]/', '', $w);
                if (strlen($cleanW) >= 4) {
                    $stmtDict->execute([ucfirst(strtolower($cleanW)), 'judul']);
                }
            }
            if ($publisher !== '' && $publisher !== '-') {
                foreach (preg_split('/\s+/', $publisher) as $p) {
                    $cleanP = preg_replace('/[^a-zA-Z]/', '', $p);
                    if (strlen($cleanP) >= 4) {
                        $stmtDict->execute([ucfirst(strtolower($cleanP)), 'penerbit']);
                    }
                }
            }
        }

        if ($scan_image_path !== '' && $newArchiveId > 0) {
            $pdo->prepare("UPDATE ocr_levenshtein_logs SET archive_id = ? WHERE image_path = ? AND archive_id IS NULL")
                ->execute([$newArchiveId, $scan_image_path]);
        }

        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'archive_code' => $archive_code,
                'title' => $title
            ]);
            exit;
        }

        header("Location: arsip_buku.php?msg=saved_from_ocr");
        exit;
    } catch (PDOException $e) {
        error_log('Gagal simpan arsip OCR: ' . $e->getMessage());
        $friendlyErr = 'Terjadi kesalahan saat menyimpan data ke katalog.';
        if ($e->getCode() === '23000') {
            $friendlyErr = 'Nomor Induk Buku sudah terdaftar di katalog. Silakan ganti Nomor Induk.';
        } elseif ($e->getCode() === '22001') {
            $friendlyErr = 'Isian terlalu panjang (periksa panjang ISBN, Nomor Induk, atau Kode DDC).';
        }
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $friendlyErr]);
            exit;
        }
        $error_simpan = $friendlyErr;
    }
    }
}

// Pisahkan kamus saran berdasarkan field_type agar Pengarang tidak menerima saran kata umum
$dbDictRows = db()->query("SELECT word, field_type FROM master_dictionary WHERE CHAR_LENGTH(word) >= 4")->fetchAll(PDO::FETCH_ASSOC);
$staticDictFile = __DIR__ . '/includes/basic_dict_id_en.php';
$staticDictWords = file_exists($staticDictFile) ? (require $staticDictFile) : [];

$dictBuckets = ['judul' => [], 'penerbit' => [], 'pengarang' => []];
foreach ($dbDictRows as $row) {
    $clean = trim((string)($row['word'] ?? ''));
    $ft = strtolower(trim((string)($row['field_type'] ?? 'judul')));
    if ($clean === '') continue;
    $k = strtolower($clean);
    if ($ft === 'pengarang') {
        $dictBuckets['pengarang'][$k] = $clean;
    } elseif ($ft === 'penerbit') {
        $dictBuckets['penerbit'][$k] = $clean;
        $dictBuckets['judul'][$k] = $clean;
    } else {
        $dictBuckets['judul'][$k] = $clean;
    }
}
foreach ($staticDictWords as $w) {
    $clean = trim((string)$w);
    if ($clean === '') continue;
    $k = strtolower($clean);
    if (!isset($dictBuckets['judul'][$k])) $dictBuckets['judul'][$k] = $clean;
    if (!isset($dictBuckets['penerbit'][$k])) $dictBuckets['penerbit'][$k] = $clean;
}
$suggestDictsByField = [
    'judul'     => array_values($dictBuckets['judul']),
    'penerbit'  => array_values($dictBuckets['penerbit']),
    'pengarang' => array_values($dictBuckets['pengarang'])
];

// Daftar saran kata permanen (Autocomplete) dari riwayat katalog archives + master_dictionary
$ocrAcPools = ['pengarang' => [], 'penerbit' => []];
try {
    $acPdo = db();
    $arcAuthors = $acPdo->query("SELECT DISTINCT TRIM(author) FROM archives WHERE author IS NOT NULL AND TRIM(author) NOT IN ('', '-') ORDER BY author ASC LIMIT 1000")->fetchAll(PDO::FETCH_COLUMN);
    $arcPubs    = $acPdo->query("SELECT DISTINCT TRIM(publisher) FROM archives WHERE publisher IS NOT NULL AND TRIM(publisher) NOT IN ('', '-') ORDER BY publisher ASC LIMIT 1000")->fetchAll(PDO::FETCH_COLUMN);
    $dictAuth   = $acPdo->query("SELECT DISTINCT TRIM(word) FROM master_dictionary WHERE field_type = 'pengarang' AND CHAR_LENGTH(TRIM(word)) >= 3 ORDER BY word ASC LIMIT 500")->fetchAll(PDO::FETCH_COLUMN);
    $dictPub    = $acPdo->query("SELECT DISTINCT TRIM(word) FROM master_dictionary WHERE field_type = 'penerbit' AND CHAR_LENGTH(TRIM(word)) >= 3 ORDER BY word ASC LIMIT 500")->fetchAll(PDO::FETCH_COLUMN);

    $dedupPool = function (array $list): array {
        $out = [];
        $seen = [];
        foreach ($list as $it) {
            $clean = trim(preg_replace('/\s+/', ' ', (string)$it));
            $k = mb_strtolower($clean, 'UTF-8');
            if ($clean !== '' && $clean !== '-' && !isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $clean;
            }
        }
        return $out;
    };
    $ocrAcPools['pengarang'] = $dedupPool(array_merge($arcAuthors, $dictAuth));
    $ocrAcPools['penerbit']  = $dedupPool(array_merge($arcPubs, $dictPub));
} catch (Throwable $e) {
    $ocrAcPools = ['pengarang' => [], 'penerbit' => []];
}

$pageTitle = 'Scan OCR & Levenshtein - Perpustakaan Aksara';
$active = 'scan_ocr';
include __DIR__ . '/partials/header.php';
include __DIR__ . '/partials/sidebar.php';
?>

<div class="main-content">
  <nav class="top-navbar d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><i class="fa fa-camera-retro me-2"></i>Modul Digitalisasi & Ekstraksi Teks</span>
  </nav>

<!-- Menggunakan container-fluid dengan padding lebar agar konten tidak bertumpuk -->
<div class="container-fluid p-4">
    <?php if (isset($error_simpan)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-4" role="alert">
            <i class="bi bi-x-circle-fill me-2"></i><strong>Gagal Menyimpan Arsip:</strong> <?= htmlspecialchars($error_simpan); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <!-- Script agar panel hasil tetap terbuka jika sebelumnya terjadi error -->
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                document.getElementById('resultContainer').style.display = 'block';
            });
        </script>
    <?php endif; ?>

    <div class="row g-4">
      
      <!-- Sisi Kiri: Upload & Preview Gambar (Sticky + Scrollbar Mandiri agar selalu sejajar dengan Bagian 3 & 4) -->
      <div class="col-xl-5 col-lg-5 col-12">
        <div class="card shadow-sm ocr-split-card">
          <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold">1. Input Citra Arsip Fisik</h6>
          </div>
          <div class="card-body">
            <div id="ocrErrorAlert" class="alert alert-danger py-2 small d-none mb-3" role="alert"></div>
            <div id="duplicatePhotoAlert" class="alert alert-warning py-2 small d-none mb-3" role="alert"></div>
            <form id="ocrForm" novalidate>
              <?= csrf_field(); ?>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Pilih File Gambar (Buku Induk)</label>
                <input class="form-control form-control-sm" type="file" id="imageInput" accept="image/*" required>
                <div class="invalid-feedback">Silakan pilih file gambar arsip terlebih dahulu.</div>
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Mode Pemrosesan OCR</label>
                <select class="form-select form-select-sm" id="ocrMode" name="ocr_mode">
                  <option value="vision" selected>Google Cloud Vision API (Real OCR)</option>
                  <option value="simulasi">Mode Simulasi / Uji Levenshtein</option>
                </select>
              </div>
              <div class="mb-3" id="customSimulationBox">
                <label class="form-label small fw-semibold">Teks Simulasi OCR (Opsional)</label>
                <textarea class="form-control form-control-sm" id="customRawText" rows="4" placeholder="Kosongkan untuk memakai sampel buku induk acak, atau ketik teks dengan ejaan typo di sini (contoh:&#10;No Induk: 00415/PUST/2026&#10;Judul Buku: Ensiklopedi Sejrah Nusntara&#10;Pengarang: Moh. Yamin&#10;Penerbit: Erlanga&#10;Kota Terbit: Jakrta&#10;Tahun: 2025)"></textarea>
                <div class="form-text text-muted mt-1" style="font-size:0.7rem; line-height: 1.2;">
                  Gunakan mode ini untuk menguji koreksi ejaan Levenshtein Distance secara manual.
                </div>
              </div>
              <div class="d-grid">
                <button type="submit" class="btn btn-primary btn-sm fw-semibold" id="btnProcess">
                  <i class="fa fa-bolt me-2"></i>Ekstrak & Koreksi
                </button>
              </div>
            </form>

            <style>
              @media (min-width: 992px) {
                .ocr-split-card { height: calc(100vh - 115px); overflow-y: auto; scrollbar-width: thin; }
              }
              .ocr-lens-viewport { position: relative; min-height: 220px; max-height: 460px; overflow: auto; border-radius: 8px; }
              .ocr-lens-viewport.has-image { min-height: auto; }
              .ocr-lens-placeholder { min-height: 200px; }
              .ocr-lens-wrapper { position: relative; display: inline-block; width: 100%; line-height: 0; vertical-align: middle; }
              .ocr-lens-wrapper img { width: 100%; height: auto; display: block; user-select: none; -webkit-user-drag: none; pointer-events: none; border-radius: 6px; }
              .ocr-overlay-layer { position: absolute; inset: 0; cursor: crosshair; user-select: none; -webkit-user-select: none; }
              .ocr-word-box {
                position: absolute; color: transparent; background: rgba(59, 130, 246, 0.14);
                border: 1px solid rgba(59, 130, 246, 0.22); border-radius: 2px;
                line-height: 1; white-space: pre; overflow: hidden; user-select: none; -webkit-user-select: none;
              }
              .ocr-word-box:hover { background: rgba(59, 130, 246, 0.28); }
              .ocr-word-box.used { background: rgba(16, 185, 129, 0.30); border-color: rgba(5, 150, 105, 0.78); }
              .ocr-word-box.selected { background: rgba(37, 99, 235, 0.48) !important; border-color: rgba(37, 99, 235, 0.90) !important; }
              .ocr-drag-rect {
                position: absolute; border: 1.5px dashed #2563eb; background: rgba(37, 99, 235, 0.15);
                pointer-events: none; z-index: 5; display: none;
              }
              .ocr-overlay-layer.hide-boxes .ocr-word-box:not(.selected):not(.used) { background: transparent; border-color: transparent; }
              .ocr-lens-viewport.is-panning, .ocr-lens-viewport.is-panning .ocr-overlay-layer { cursor: grabbing !important; user-select: none; }
              .ocr-ac-box {
                position: absolute;
                bottom: calc(100% + 4px);
                left: 0;
                right: 0;
                z-index: 1055;
                max-height: 185px;
                overflow-y: auto;
                font-size: 0.8rem;
              }
              .ocr-ac-item {
                padding: 5px 10px;
                cursor: pointer;
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 8px;
              }
              .ocr-ac-item:hover { background-color: var(--bs-tertiary-bg); }
              .ocr-ac-item.active { background-color: var(--bs-primary); color: #fff; }
              .ocr-ac-item.active .ocr-ac-hint { color: rgba(255, 255, 255, 0.85) !important; }
            </style>

            <!-- Kontrol Zoom & Highlight Mode Lens -->
            <div class="mt-3 d-flex justify-content-between align-items-center mb-2">
              <span class="small fw-semibold text-muted"><i class="fa fa-highlighter me-1"></i> Pratinjau & Blok Teks</span>
              <div class="btn-group btn-group-sm" id="lensControls" style="display:none;">
                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btnRotateLeft" title="Putar Kiri 90°"><i class="fa fa-rotate-left"></i></button>
                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btnRotateRight" title="Putar Kanan 90°"><i class="fa fa-rotate-right"></i></button>
                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btnZoomOut" title="Perkecil"><i class="fa fa-magnifying-glass-minus"></i></button>
                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btnZoomReset" title="Reset Zoom">100%</button>
                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btnZoomIn" title="Perbesar"><i class="fa fa-magnifying-glass-plus"></i></button>
                <button type="button" class="btn btn-outline-primary py-0 px-2 active" id="btnToggleBoxes" title="Tampilkan/Sembunyikan Kotak Teks"><i class="fa fa-border-all"></i></button>
                <button type="button" class="btn btn-outline-success py-0 px-2" id="btnClearUsedMarks" title="Hapus Tanda Hijau pada Kotak yang Dipilih"><i class="fa fa-eraser"></i></button>
              </div>
            </div>

            <div class="border rounded p-2 bg-light ocr-lens-viewport text-center" id="ocrLensViewport">
              <div id="ocrImageWrapper" class="ocr-lens-wrapper" style="display:none;">
                <img id="imagePreview" src="" alt="Pratinjau Arsip">
                <div id="ocrOverlayLayer" class="ocr-overlay-layer"></div>
              </div>
              <div id="previewPlaceholder" class="text-muted small d-flex flex-column align-items-center justify-content-center ocr-lens-placeholder">
                <i class="fa fa-image fa-2x mb-2"></i>Pratinjau Gambar
              </div>  
            </div>

            <!-- 1 Baris Toolbar Kirim Teks yang Diblok -->
            <div id="selectionToolbar" class="mt-2 p-2 border rounded" style="display:none;">
              <div class="small text-muted mb-1 text-truncate" style="font-size:0.74rem;">
                <i class="fa fa-i-cursor text-primary me-1"></i>
                <span id="selectedTextPreview">Blok teks di atas gambar (atau kotak hasil koreksi), lalu Ctrl+C atau klik tombol tujuan:</span>
              </div>
              <div class="d-flex flex-wrap gap-1">
                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-assign-sel" data-target="judul" onmousedown="event.preventDefault()">+Judul</button>
                <button type="button" class="btn btn-outline-info btn-sm py-0 px-2 btn-assign-sel" data-target="pengarang" onmousedown="event.preventDefault()">+Pengarang</button>
                <button type="button" class="btn btn-outline-success btn-sm py-0 px-2 btn-assign-sel" data-target="penerbit" onmousedown="event.preventDefault()">Penerbit</button>
                <button type="button" class="btn btn-outline-warning btn-sm py-0 px-2 btn-assign-sel" data-target="tahun" onmousedown="event.preventDefault()">Tahun</button>
                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 btn-assign-sel" data-target="isbn" onmousedown="event.preventDefault()">ISBN</button>
                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 btn-assign-sel" data-target="stok" onmousedown="event.preventDefault()">Stok</button>
                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 ms-auto" id="btnResetFormBuku" title="Kosongkan Judul/Pengarang/ISBN"><i class="fa fa-rotate-left"></i></button>
              </div>
            </div>
          </div>
        </div>
      </div>

     <div class="col-xl-7 col-lg-7 col-12">
        <div class="card shadow-sm ocr-split-card">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold">2. Output Ekstraksi & Matriks Koreksi</h6>
            <span class="badge bg-success" id="statusBadge" style="display:none;"><i class="fa fa-check-circle me-1"></i>Selesai</span>
          </div>
          <div class="card-body">
            
            <!-- Loading Indicator -->
            <div id="loadingIndicator" class="text-center py-5" style="display: none;">
              <div class="spinner-border text-primary mb-3" role="status" style="width: 2.5rem; height: 2.5rem;"></div>
              <h6 class="text-primary fw-bold">Memproses citra...</h6>
              <p class="small text-muted">Menghitung matriks Levenshtein Distance</p>
            </div>

            <div id="resultContainer" style="display: none;">
              <div class="row g-3 mb-4">
                <div class="col-6">
                  <label class="form-label small fw-semibold text-danger">Teks Mentah (Raw OCR)</label>
                  <textarea class="form-control" id="rawText" rows="5" readonly style="font-size: 0.8rem; background: #fff5f5; resize: none;"></textarea>
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold text-success">Hasil Koreksi (Levenshtein)</label>
                  <textarea class="form-control" id="correctedText" rows="5" readonly style="font-size: 0.8rem; background: #f0fdf4; resize: none;"></textarea>
                </div>
              </div>

              <!-- Matriks Data Bab 4 -->
              <h6 class="fw-bold mb-3 border-bottom pb-2" style="font-size: 0.9rem;">Ringkasan & Matriks Koreksi Ejaan</h6>
              <div class="row g-2 mb-3">
                <div class="col-3">
                  <div class="border rounded p-2 text-center bg-light">
                    <small class="d-block text-muted" style="font-size:0.65rem;">Waktu Proses</small>
                    <strong id="metricTime" style="font-size:0.9rem;">0 ms</strong>
                  </div>
                </div>
                <div class="col-3">
                  <div class="border rounded p-2 text-center bg-light">
                    <small class="d-block text-muted" style="font-size:0.65rem;">Kata Dikoreksi</small>
                    <strong id="metricWords" style="font-size:0.9rem;">0 / 0</strong>
                  </div>
                </div>
                <div class="col-3">
                  <div class="border rounded p-2 text-center bg-light">
                    <small class="d-block text-muted" style="font-size:0.65rem;">Rata-rata Distance</small>
                    <strong id="metricDistance" style="font-size:0.9rem;">0</strong>
                  </div>
                </div>
                <div class="col-3">
                  <div class="border rounded p-2 text-center bg-light">
                    <small class="d-block text-muted" style="font-size:0.65rem;">Akurasi Similarity</small>
                    <strong id="metricSimilarity" class="text-success" style="font-size:0.9rem;">0%</strong>
                  </div>
                </div>
              </div>

              <!-- Pembungkus tabel dengan scroll vertical -->
              <div class="table-responsive border rounded" style="max-height: 250px; overflow-y: auto;">
                <table class="table table-sm table-hover mb-0" style="font-size: 0.75rem;">
                  <thead class="table-light sticky-top">
                    <tr>
                      <th class="ps-3">Kata Deteksi OCR</th>
                      <th>Koreksi Kamus Master</th>
                      <th class="text-center">Edit Distance</th>
                      <th class="text-center pe-3">Similarity (%)</th>
                    </tr>
                  </thead>
                  <tbody id="matrixTableBody">
                    <!-- Data matriks dimasukkan via JS -->
                  </tbody>
                </table>
              </div>

              <!-- Form Verifikasi Metadata Buku Sebelum Masuk Katalog -->
              <div class="mt-4 pt-3 border-top">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                  <h6 class="fw-bold mb-0 text-primary">
                    <i class="fa fa-file-pen me-1"></i> 3. Verifikasi & Pemetaan Data Buku Induk
                  </h6>
                  <div class="d-flex align-items-center gap-2">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Ubah Format Huruf">
                      <button type="button" class="btn btn-outline-secondary py-0 px-2 btn-case-convert" data-case="upper" onmousedown="event.preventDefault()" title="HURUF BESAR SEMUA (Klik di kolom dulu untuk 1 kolom, atau langsung klik untuk semua kolom teks)">AA</button>
                      <button type="button" class="btn btn-outline-secondary py-0 px-2 btn-case-convert" data-case="lower" onmousedown="event.preventDefault()" title="huruf kecil semua (Klik di kolom dulu untuk 1 kolom, atau langsung klik untuk semua kolom teks)">aa</button>
                      <button type="button" class="btn btn-outline-secondary py-0 px-2 btn-case-convert" data-case="title" onmousedown="event.preventDefault()" title="Huruf Besar Setiap Kata (Klik di kolom dulu untuk 1 kolom, atau langsung klik untuk semua kolom teks)">Aa</button>
                    </div>
                    <span class="badge bg-success d-none" id="savedCounterBadge">0 Buku Tersimpan dari Foto Ini</span>
                  </div>
                </div>
                <div id="multiSaveAlert" class="alert alert-success py-2 small d-none mb-3"></div>

                <form method="POST" action="" id="formSimpanArsip" novalidate>
                  <?= csrf_field(); ?>
                  <input type="hidden" name="scan_image_path" id="input_scan_image_path" value="">
                  <input type="hidden" name="ocr_raw_text" id="input_ocr_raw_text" value="">
                  <input type="hidden" name="ocr_corrected_text" id="input_ocr_corrected_text" value="">
                  <input type="hidden" name="avg_similarity" id="input_avg_similarity" value="100">

                  <input type="hidden" name="call_number" id="input_call_number" value="">

                  <div class="row g-2 align-items-start mb-2">
                    <div class="col-12">
                      <label class="form-label small fw-semibold mb-1">Judul Buku <span class="text-danger">*</span></label>
                      <input type="text" name="judul" id="input_judul" spellcheck="true" class="form-control form-control-sm fw-semibold" required>
                      <div class="invalid-feedback">Judul buku wajib diisi.</div>
                      <div id="suggest_judul" class="d-none mt-1 p-1 px-2 border rounded bg-body-tertiary small" style="font-size:0.75rem;"></div>
                    </div>
                    <div class="col-sm-6">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">Pengarang</label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none d-none btn-ditto-field" data-ditto="pengarang" style="font-size:0.8rem; line-height:1;" title="Salin Pengarang dari buku sebelumnya" aria-label="Salin Pengarang">
                          <i class="fa fa-clone"></i>
                        </button>
                      </div>
                      <div class="position-relative">
                        <div id="ac_pengarang" class="ocr-ac-box d-none bg-body border rounded-3 shadow py-1"></div>
                        <input type="text" name="pengarang" id="input_pengarang" autocomplete="off" spellcheck="false" class="form-control form-control-sm">
                      </div>
                      <div id="suggest_pengarang" class="d-none mt-1 p-1 px-2 border rounded bg-body-tertiary small" style="font-size:0.75rem;"></div>
                    </div>
                    <div class="col-sm-6">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">Penerbit</label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none d-none btn-ditto-field" data-ditto="penerbit" style="font-size:0.8rem; line-height:1;" title="Salin Penerbit dari buku sebelumnya" aria-label="Salin Penerbit">
                          <i class="fa fa-clone"></i>
                        </button>
                      </div>
                      <div class="position-relative">
                        <div id="ac_penerbit" class="ocr-ac-box d-none bg-body border rounded-3 shadow py-1"></div>
                        <input type="text" name="penerbit" id="input_penerbit" autocomplete="off" spellcheck="true" class="form-control form-control-sm">
                      </div>
                      <div id="suggest_penerbit" class="d-none mt-1 p-1 px-2 border rounded bg-body-tertiary small" style="font-size:0.75rem;"></div>
                    </div>
                    <div class="col-sm-6">
                      <label class="form-label small fw-semibold mb-1">ISBN / ISSN <span class="text-danger">*</span></label>
                      <input type="text" name="isbn" id="input_isbn" maxlength="30" class="form-control form-control-sm" placeholder="978-..." required>
                      <div class="invalid-feedback">ISBN / ISSN wajib diisi (ketik "-" jika tidak tercantum).</div>
                    </div>
                    <div class="col-sm-3 col-6">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">Tahun</label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none d-none btn-ditto-field" data-ditto="tahun" style="font-size:0.8rem; line-height:1;" title="Salin Tahun dari buku sebelumnya" aria-label="Salin Tahun">
                          <i class="fa fa-clone"></i>
                        </button>
                      </div>
                      <input type="text" name="tahun" id="input_tahun" class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-3 col-6">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">Stok (Eks)</label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none d-none btn-ditto-field" data-ditto="stok" style="font-size:0.8rem; line-height:1;" title="Salin Stok dari buku sebelumnya" aria-label="Salin Stok">
                          <i class="fa fa-clone"></i>
                        </button>
                      </div>
                      <input type="number" name="total_count" id="input_total_count" value="1" min="1" class="form-control form-control-sm" required>
                      <div class="invalid-feedback">Stok minimal 1 eksemplar.</div>
                    </div>
                    <div class="col-sm-6">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">Kategori</label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="modal" data-bs-target="#modalPanduanOcrKategoriDdc" style="font-size:0.8rem; line-height:1;" title="Panduan Memilih Kategori Buku & Kode DDC">
                          <i class="fa fa-circle-question"></i>
                        </button>
                      </div>
                      <select name="kategori" id="input_kategori" class="form-select form-select-sm">
                        <?php foreach (get_book_categories() as $catOpt): ?>
                          <option value="<?= esc($catOpt); ?>"><?= esc($catOpt); ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-sm-6">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">Klasifikasi DDC</label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="modal" data-bs-target="#modalPanduanOcrKategoriDdc" style="font-size:0.8rem; line-height:1;" title="Panduan Kode DDC & Kategori Buku">
                          <i class="fa fa-circle-question"></i>
                        </button>
                      </div>
                      <input type="text" name="dewey_no" id="input_dewey_no" list="ddcList" class="form-control form-control-sm" value="500" placeholder="Ketik kode/subjek">
                      <?php render_ddc_datalist(); ?>
                    </div>
                  </div>

                  <div class="mb-3">
                    <a class="small text-decoration-none text-muted" data-bs-toggle="collapse" href="#opsiTambahanBuku" role="button" aria-expanded="false">
                      <i class="fa fa-sliders me-1"></i> Opsi Tambahan (No. Induk Otomatis & Kota Terbit)
                    </a>
                    <div class="collapse mt-2" id="opsiTambahanBuku">
                      <div class="row g-2 align-items-end p-2 border rounded">
                        <div class="col-sm-6">
                          <label class="form-label small fw-semibold mb-1">No. Induk (Otomatis)</label>
                          <input type="text" name="no_induk" id="input_no_induk" class="form-control form-control-sm">
                        </div>
                        <div class="col-sm-6">
                          <label class="form-label small fw-semibold mb-1">Kota Terbit</label>
                          <input type="text" name="kota_terbit" id="input_kota_terbit" class="form-control form-control-sm" placeholder="Opsional">
                        </div>
                      </div>
                    </div>
                  </div>

                  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="auto_learn" value="1" id="autoLearnCheck" checked>
                      <label class="form-check-label small text-muted" for="autoLearnCheck">
                        Pelajari kata baru dari judul/penerbit ini ke <strong>Kamus Master</strong>
                      </label>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                      <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                        <i class="fa fa-print me-1"></i> Cetak
                      </button>
                      <button type="button" id="btnSaveNext" class="btn btn-success btn-sm px-3 fw-semibold">
                        <i class="fa fa-forward me-1"></i> Simpan & Lanjut Buku Berikutnya
                      </button>
                      <button type="submit" name="simpan_arsip" class="btn btn-primary btn-sm px-3 fw-semibold">
                        <i class="fa fa-save me-1"></i> Simpan & Selesai
                      </button>
                      <a href="arsip_buku.php?msg=saved_from_ocr" id="btnFinishAfterBatch" class="btn btn-outline-success btn-sm px-3 fw-semibold d-none">
                        <i class="fa fa-check-double me-1"></i> Selesai & Lihat Katalog
                      </a>
                    </div>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- Modal Panduan Kategori & Klasifikasi DDC -->
<div class="modal fade" id="modalPanduanOcrKategoriDdc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">
                    <i class="fa fa-circle-question text-primary me-2"></i> Panduan Memilih Kategori Buku &amp; Kode DDC
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <h6 class="fw-bold mb-2">1. Perbedaan 8 Kategori Buku</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 24%;">Kategori</th>
                                <th>Ciri Utama &amp; Contoh</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td class="fw-semibold">Buku Paket</td><td>Buku teks pelajaran wajib siswa (contoh: <em>Matematika SMP Kelas IX</em>, <em>Bahasa Indonesia VII</em>).</td></tr>
                            <tr><td class="fw-semibold">Buku Guru</td><td>Buku pegangan khusus guru (tertulis <em>Buku Panduan Guru</em>).</td></tr>
                            <tr><td class="fw-semibold">Buku Modul</td><td>LKS, lembar aktivitas, atau modul pendamping semester (contoh: <em>Modul Cerdas Siswa / MCS</em>).</td></tr>
                            <tr><td class="fw-semibold">Ensiklopedia</td><td>Kumpulan informasi ringkas berbagai topik disusun menurut abjad/tema (biasanya berjilid).</td></tr>
                            <tr><td class="fw-semibold">Referensi</td><td>Buku rujukan cepat dibaca di tempat (contoh: <em>KBBI</em>, <em>Kamus Inggris-Indonesia</em>, <em>Atlas</em>).</td></tr>
                            <tr><td class="fw-semibold">Fiksi</td><td>Buku cerita rekaan/imajinasi (contoh: novel, cerpen, dongeng, cerita rakyat, komik cerita).</td></tr>
                            <tr><td class="fw-semibold">Non-Fiksi</td><td>Buku literasi/pengayaan berbasis fakta &amp; pengetahuan (contoh: <em>Ecopreneur</em>, <em>Aneka Batuan di Alam</em>, <em>Cuaca dan Iklim</em>).</td></tr>
                            <tr><td class="fw-semibold">Koleksi Umum</td><td>Kategori cadangan jika bersifat campuran atau tidak masuk 7 kategori di atas.</td></tr>
                        </tbody>
                    </table>
                </div>

                <h6 class="fw-bold mb-2">2. Ringkasan 10 Kelas Utama DDC</h6>
                <div class="row g-2">
                    <div class="col-sm-6">
                        <ul class="list-group list-group-flush border rounded">
                            <li class="list-group-item py-1"><code>000</code> — Karya Umum, Komputer, Informatika</li>
                            <li class="list-group-item py-1"><code>100</code> — Filsafat, Psikologi, Karakter</li>
                            <li class="list-group-item py-1"><code>200</code> — Agama</li>
                            <li class="list-group-item py-1"><code>300</code> — Ilmu Sosial, IPS, PPKn, Ekonomi/Bisnis</li>
                            <li class="list-group-item py-1"><code>400</code> — Bahasa &amp; Kamus</li>
                        </ul>
                    </div>
                    <div class="col-sm-6">
                        <ul class="list-group list-group-flush border rounded">
                            <li class="list-group-item py-1"><code>500</code> — Sains, Matematika, IPA, Alam/Cuaca</li>
                            <li class="list-group-item py-1"><code>600</code> — Teknologi, Kesehatan, Pertanian, Terapan</li>
                            <li class="list-group-item py-1"><code>700</code> — Kesenian, Musik, Olahraga, Prakarya</li>
                            <li class="list-group-item py-1"><code>800</code> — Kesusastraan, Novel, Puisi, Cerita</li>
                            <li class="list-group-item py-1"><code>900</code> — Sejarah, Geografi, Biografi</li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
function escHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function generateAutoNoInduk() {
    return '00' + Math.floor(100 + Math.random() * 899) + '/PUST/' + new Date().getFullYear();
}

function updateAutoDdcAndCall() {
    const judul = document.getElementById('input_judul').value || '';
    const pengarang = document.getElementById('input_pengarang').value || '';
    const jLower = judul.toLowerCase();
    let autoDdc = '000';
    if (jLower.includes('agama') || jLower.includes('islam') || jLower.includes('ramadhan')) autoDdc = '200';
    else if (jLower.includes('pancasila') || jLower.includes('kewarganegaraan') || jLower.includes('sosial') || jLower.includes('ips')) autoDdc = '300';
    else if (jLower.includes('bahasa') || jLower.includes('kamus') || jLower.includes('inggris') || jLower.includes('english') || jLower.includes('sunda')) autoDdc = '400';
    else if (jLower.includes('matematika') || jLower.includes('alam') || jLower.includes('ipa') || jLower.includes('sains') || jLower.includes('fisika') || jLower.includes('biologi')) autoDdc = '500';
    else if (jLower.includes('seni') || jLower.includes('musik') || jLower.includes('olahraga') || jLower.includes('prakarya')) autoDdc = '700';
    else if (jLower.includes('sastra') || jLower.includes('novel')) autoDdc = '800';
    else if (jLower.includes('sejarah') || jLower.includes('geografi') || jLower.includes('nusantara')) autoDdc = '900';

    document.getElementById('input_dewey_no').value = autoDdc;
    const authorClean = pengarang.replace(/[^a-zA-Z]/g, '');
    const authorInit  = (pengarang && pengarang !== '-' && authorClean) ? authorClean.substring(0, 3).toUpperCase() : 'PUS';
    const titleInit   = (judul.replace(/[^a-zA-Z]/g, '').substring(0, 1) || 'a').toLowerCase();
    document.getElementById('input_call_number').value = autoDdc + ' ' + authorInit + ' ' + titleInit;
}

// Sembunyikan kotak simulasi saat mode Real OCR dipilih
const ocrModeEl = document.getElementById('ocrMode');
const simBoxEl  = document.getElementById('customSimulationBox');
function toggleSimBox() {
    simBoxEl.style.display = (ocrModeEl.value === 'simulasi') ? 'block' : 'none';
}
ocrModeEl.addEventListener('change', toggleSimBox);
toggleSimBox();

// Kontrol Zoom & Overlay Mode Lens
let currentZoom = 100;
const lensViewport = document.getElementById('ocrLensViewport');
const imgWrapper   = document.getElementById('ocrImageWrapper');
const overlayLayer = document.getElementById('ocrOverlayLayer');
const zoomResetBtn = document.getElementById('btnZoomReset');

function applyZoom(val) {
    currentZoom = Math.max(100, Math.min(300, val));
    imgWrapper.style.width = currentZoom + '%';
    zoomResetBtn.textContent = currentZoom + '%';
}
document.getElementById('btnZoomIn').addEventListener('click', () => applyZoom(currentZoom + 50));
document.getElementById('btnZoomOut').addEventListener('click', () => applyZoom(currentZoom - 50));
zoomResetBtn.addEventListener('click', () => applyZoom(currentZoom < 300 ? 300 : 100));

// Scroll biasa = geser atas/bawah/kiri/kanan; Pinch-to-zoom touchpad (ctrlKey) = zoom
lensViewport?.addEventListener('wheel', function(e) {
    if (imgWrapper.style.display === 'none' || !e.ctrlKey) return;
    e.preventDefault();
    const delta = e.deltaY < 0 ? 20 : -20;
    applyZoom(currentZoom + delta);
}, { passive: false });

// Geser gambar (Pan) saat Zoom > 100% menggunakan Shift + Klik Kiri atau Klik Tengah
let isLensPanning = false, lensPanStartX = 0, lensPanStartY = 0, lensPanScrollL = 0, lensPanScrollT = 0;
lensViewport?.addEventListener('mousedown', function(e) {
    if (currentZoom <= 100) return;
    if (e.button === 1 || (e.button === 0 && e.shiftKey)) {
        e.preventDefault();
        isLensPanning = true;
        lensPanStartX = e.clientX;
        lensPanStartY = e.clientY;
        lensPanScrollL = lensViewport.scrollLeft;
        lensPanScrollT = lensViewport.scrollTop;
        lensViewport.classList.add('is-panning');
    }
});
document.addEventListener('mousemove', function(e) {
    if (!isLensPanning || !lensViewport) return;
    lensViewport.scrollLeft = lensPanScrollL - (e.clientX - lensPanStartX);
    lensViewport.scrollTop  = lensPanScrollT - (e.clientY - lensPanStartY);
});
document.addEventListener('mouseup', function() {
    if (!isLensPanning) return;
    isLensPanning = false;
    lensViewport?.classList.remove('is-panning');
});
document.getElementById('btnToggleBoxes').addEventListener('click', function() {
    overlayLayer.classList.toggle('hide-boxes');
    this.classList.toggle('active');
});

let originalImageObj = null;
let currentRotation = 0;
let rotatedImageBlob = null;

function rotatePreviewImage(deltaDeg) {
    if (!originalImageObj) return;
    currentRotation = (currentRotation + deltaDeg + 360) % 360;
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');
    const isSideways = (currentRotation === 90 || currentRotation === 270);

    canvas.width = isSideways ? originalImageObj.naturalHeight : originalImageObj.naturalWidth;
    canvas.height = isSideways ? originalImageObj.naturalWidth : originalImageObj.naturalHeight;

    ctx.translate(canvas.width / 2, canvas.height / 2);
    ctx.rotate((currentRotation * Math.PI) / 180);
    ctx.drawImage(originalImageObj, -originalImageObj.naturalWidth / 2, -originalImageObj.naturalHeight / 2);

    document.getElementById('imagePreview').src = canvas.toDataURL('image/jpeg', 0.92);
    overlayLayer.innerHTML = '';
    window.lastOcrBoxes = [];
    applyZoom(100);

    const btnProcess = document.getElementById('btnProcess');
    btnProcess.disabled = true;
    canvas.toBlob(function(blob) {
        rotatedImageBlob = blob;
        btnProcess.disabled = false;
    }, 'image/jpeg', 0.92);
}

document.getElementById('btnRotateLeft').addEventListener('click', () => rotatePreviewImage(-90));
document.getElementById('btnRotateRight').addEventListener('click', () => rotatePreviewImage(90));

let currentOrigFileTag = '';

function buildOrigFileTag(file) {
    if (!file) return '';
    const base = (file.name || '').replace(/\.[^.]+$/, '').replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 40);
    return (base || 'img') + '_s' + (file.size || 0);
}

document.getElementById('btnClearUsedMarks')?.addEventListener('click', function() {
    const selectedBoxes = overlayLayer.querySelectorAll('.ocr-word-box.selected');
    if (!selectedBoxes.length) {
        document.getElementById('selectedTextPreview').innerHTML =
            '<span class="text-warning">Blok dulu kotak hijau yang ingin dihapus tandanya, lalu klik ikon penghapus ini.</span>';
        return;
    }
    selectedBoxes.forEach(el => {
        el.classList.remove('used', 'selected');
    });
    document.getElementById('selectedTextPreview').innerHTML =
        `<span class="text-success">Tanda hijau dihapus pada ${selectedBoxes.length} kotak terpilih.</span>`;
});

document.getElementById('imageInput').addEventListener('change', function(e) {
    this.classList.remove('is-invalid');
    const dupAlert = document.getElementById('duplicatePhotoAlert');
    if (dupAlert) { dupAlert.classList.add('d-none'); dupAlert.innerHTML = ''; }

    const file = e.target.files[0];
    currentOrigFileTag = buildOrigFileTag(file);
    if (file && currentOrigFileTag) {
        fetch('scan_ocr.php?check_scan_tag=' + encodeURIComponent(currentOrigFileTag))
            .then(r => r.json())
            .then(info => {
                if (!info || !info.found || !dupAlert) return;
                if (info.saved_count > 0) {
                    dupAlert.className = 'alert alert-warning py-2 small mb-3';
                    dupAlert.innerHTML = `<i class="fa fa-triangle-exclamation me-1"></i><strong>Foto Pernah Diinput:</strong> File <code>${escHtml(file.name)}</code> sudah pernah digunakan untuk menyimpan <strong>${info.saved_count} buku</strong> ke katalog (terakhir: ${escHtml(info.last_saved_at || '-')}). Lanjutkan hanya jika masih ada buku lain di halaman ini yang belum masuk.`;
                } else {
                    dupAlert.className = 'alert alert-info py-2 small mb-3';
                    dupAlert.innerHTML = `<i class="fa fa-circle-info me-1"></i><strong>Foto Pernah Di-scan:</strong> File <code>${escHtml(file.name)}</code> sudah pernah diproses OCR (${escHtml(info.last_scan_at || '-')}), namun belum ada buku yang tersimpan.`;
                }
            })
            .catch(() => {});
    }

    if (file) {
        const reader = new FileReader();
        reader.onload = function(ev) {
            currentRotation = 0;
            rotatedImageBlob = null;
            const img = new Image();
            img.onload = function() {
                originalImageObj = img;
                rotatePreviewImage(0);
            };
            img.src = ev.target.result;

            document.getElementById('imagePreview').src = ev.target.result;
            imgWrapper.style.display = 'inline-block';
            overlayLayer.innerHTML = '';
            const placeholder = document.getElementById('previewPlaceholder');
            placeholder.classList.remove('d-flex');
            placeholder.classList.add('d-none');
            document.getElementById('ocrLensViewport').classList.add('has-image');
            document.getElementById('lensControls').style.display = 'inline-flex';
            applyZoom(100);
        };
        reader.readAsDataURL(file);
    }
});

// Fitur Ubah Format Huruf (UPPERCASE, lowercase, Title Case) - Berlaku ke semua kolom & tersimpan sebagai mode aktif
const caseTargetIds = ['input_judul', 'input_pengarang', 'input_penerbit', 'input_kota_terbit'];
let activeCaseMode = '';

function convertTextCase(str, mode) {
    if (!mode) return str;
    if (mode === 'upper') return str.toUpperCase();
    if (mode === 'lower') return str.toLowerCase();
    return str.toLowerCase().replace(/(^|[\s(\["'\/.-])([a-z\u00C0-\u024F])/g, (_, sep, ch) => sep + ch.toUpperCase());
}

function applyPreferredCase(str) {
    return activeCaseMode ? convertTextCase(str, activeCaseMode) : str;
}

document.querySelectorAll('.btn-case-convert').forEach(btn => {
    btn.addEventListener('click', function() {
        const mode = this.dataset.case;
        activeCaseMode = (activeCaseMode === mode) ? '' : mode;

        document.querySelectorAll('.btn-case-convert').forEach(b => {
            b.classList.toggle('active', b.dataset.case === activeCaseMode);
        });

        caseTargetIds.map(id => document.getElementById(id)).filter(Boolean).forEach(el => {
            if (el.value && el.value !== '-') {
                el.value = convertTextCase(el.value, mode);
            }
        });
        updateAutoDdcAndCall();
    });
});

// Render kotak teks transparan di atas gambar (Seleksi Area Kotak presisi untuk tabel)
function renderOcrOverlay(boxes) {
    overlayLayer.innerHTML = '';
    if (!Array.isArray(boxes) || !boxes.length) return;
    boxes.forEach(b => {
        const span = document.createElement('span');
        span.className    = 'ocr-word-box';
        span.style.left   = b.x + '%';
        span.style.top    = b.y + '%';
        span.style.width  = b.w + '%';
        span.style.height = b.h + '%';
        span.dataset.text = b.text;
        span.dataset.x    = b.x;
        span.dataset.y    = b.y;
        span.dataset.h    = b.h;
        span.title        = b.text;
        overlayLayer.appendChild(span);
    });
    const dragRect = document.createElement('div');
    dragRect.id = 'ocrDragRect';
    dragRect.className = 'ocr-drag-rect';
    overlayLayer.appendChild(dragRect);
}

// Kumpulkan & urutkan kata terpilih berdasarkan baris (atas-bawah, kiri-kanan)
function collectSelectedBoxText() {
    const selected = Array.from(overlayLayer.querySelectorAll('.ocr-word-box.selected')).map(el => ({
        text: el.dataset.text || '',
        x: parseFloat(el.dataset.x || 0),
        y: parseFloat(el.dataset.y || 0),
        h: parseFloat(el.dataset.h || 1)
    }));
    if (!selected.length) return '';

    selected.sort((a, b) => a.y - b.y);
    const rows = [];
    selected.forEach(item => {
        const cy = item.y + item.h / 2;
        const row = rows.find(r => Math.abs(cy - r.cy) <= Math.max(item.h, r.h) * 0.65);
        if (row) {
            row.items.push(item);
        } else {
            rows.push({ cy, h: item.h, items: [item] });
        }
    });
    return rows.map(r => r.items.sort((a, b) => a.x - b.x).map(i => i.text).join(' ')).join(' ').trim();
}

// Event Drag Area Kotak di atas gambar
let isDraggingBox = false, dragStartX = 0, dragStartY = 0;

overlayLayer.addEventListener('mousedown', function(e) {
    if (e.button !== 0 || e.shiftKey) return;
    const dragRect = document.getElementById('ocrDragRect');
    if (!dragRect) return;

    e.preventDefault();
    const layerRect = overlayLayer.getBoundingClientRect();
    dragStartX = e.clientX - layerRect.left;
    dragStartY = e.clientY - layerRect.top;
    isDraggingBox = true;

    if (!e.ctrlKey) {
        overlayLayer.querySelectorAll('.ocr-word-box.selected').forEach(el => el.classList.remove('selected'));
    }
    dragRect.style.left = dragStartX + 'px';
    dragRect.style.top = dragStartY + 'px';
    dragRect.style.width = '0px';
    dragRect.style.height = '0px';
    dragRect.style.display = 'block';
});

document.addEventListener('mousemove', function(e) {
    if (!isDraggingBox) return;
    const dragRect = document.getElementById('ocrDragRect');
    if (!dragRect) return;

    const layerRect = overlayLayer.getBoundingClientRect();
    const curX = Math.max(0, Math.min(layerRect.width, e.clientX - layerRect.left));
    const curY = Math.max(0, Math.min(layerRect.height, e.clientY - layerRect.top));

    const rx1 = Math.min(dragStartX, curX), ry1 = Math.min(dragStartY, curY);
    const rx2 = Math.max(dragStartX, curX), ry2 = Math.max(dragStartY, curY);

    dragRect.style.left = rx1 + 'px';
    dragRect.style.top = ry1 + 'px';
    dragRect.style.width = (rx2 - rx1) + 'px';
    dragRect.style.height = (ry2 - ry1) + 'px';

    if (rx2 - rx1 > 4 || ry2 - ry1 > 4) {
        overlayLayer.querySelectorAll('.ocr-word-box').forEach(box => {
            const br = box.getBoundingClientRect();
            const bx1 = br.left - layerRect.left + 2, by1 = br.top - layerRect.top + 2;
            const bx2 = br.right - layerRect.left - 2, by2 = br.bottom - layerRect.top - 2;
            const hit = (bx1 < rx2 && bx2 > rx1 && by1 < ry2 && by2 > ry1);
            if (hit) box.classList.add('selected');
            else if (!e.ctrlKey) box.classList.remove('selected');
        });
    }
});

document.addEventListener('mouseup', function(e) {
    if (!isDraggingBox) return;
    isDraggingBox = false;
    const dragRect = document.getElementById('ocrDragRect');
    if (dragRect) {
        const w = parseFloat(dragRect.style.width || 0);
        const h = parseFloat(dragRect.style.height || 0);
        dragRect.style.display = 'none';
        // Jika hanya klik 1 kata tanpa menyeret
        if (w <= 4 && h <= 4 && e.target.classList.contains('ocr-word-box')) {
            e.target.classList.toggle('selected');
        }
    }
    const txt = collectSelectedBoxText();
    if (txt) {
        lastSelectedText = txt;
        document.getElementById('selectedTextPreview').innerHTML =
            'Terpilih: <strong class="text-primary">' + escHtml(txt.substring(0, 70)) + (txt.length > 70 ? '...' : '') + '</strong>';
    }
});

// Dukung Ctrl+C langsung dari hasil blok kotak di gambar
document.addEventListener('keydown', function(e) {
    const tag = document.activeElement ? document.activeElement.tagName : '';
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'c' && tag !== 'INPUT' && tag !== 'TEXTAREA' && lastSelectedText) {
        if (!window.getSelection || !window.getSelection().toString()) {
            navigator.clipboard?.writeText(lastSelectedText);
        }
    }
});


// Tangkap teks yang diblok (dari overlay gambar maupun dari textarea Hasil Koreksi)
let lastSelectedText = '';
function getActiveSelectionText() {
    const activeEl = document.activeElement;
    if (activeEl && (activeEl.id === 'correctedText' || activeEl.id === 'rawText')) {
        const sel = activeEl.value.substring(activeEl.selectionStart, activeEl.selectionEnd).trim();
        if (sel) return sel.replace(/\s+/g, ' ');
    }
    const winSel = window.getSelection ? window.getSelection().toString().trim() : '';
    return winSel ? winSel.replace(/\s+/g, ' ') : '';
}

function updateSelectionPreview() {
    const txt = getActiveSelectionText();
    if (txt) {
        lastSelectedText = txt;
        document.getElementById('selectedTextPreview').innerHTML =
            'Terpilih: <strong class="text-primary">' + escHtml(txt.substring(0, 70)) + (txt.length > 70 ? '...' : '') + '</strong>';
    }
}
document.addEventListener('mouseup', updateSelectionPreview);
document.addEventListener('keyup', updateSelectionPreview);

// 1 Baris Tombol Kirim Cepat ke Form
document.querySelectorAll('.btn-assign-sel').forEach(btn => {
    btn.addEventListener('click', function() {
        const txt = getActiveSelectionText() || lastSelectedText;
        if (!txt) {
            document.getElementById('selectedTextPreview').innerHTML =
                '<span class="text-warning">Blok dulu teks di atas gambar atau di kotak Hasil Koreksi.</span>';
            return;
        }
        const isDittoToken = (s, targetField) => {
            const t = String(s || '').trim();
            if (!t) return false;
            if (targetField === 'stok' && /^\d+$/.test(t)) return false;
            return /^[\s\-–—_.,'":;|\/\\=]+([I1l|7uvUV]{1,3}|["',]{1,3}|\/\/)[\s\-–—_.,'":;|\/\\=]*$/.test(t)
                || /^[\s\-–—_.,]*([I1l|]{2,3}|["',]{2,3}|\/\/)[\s\-–—_.,]*$/.test(t);
        };
        const cleanLeadingDash = (s) => s.replace(/^\s*[-–—]+\s*/, '').trim();
        const markSelectedBoxesAsUsed = () => {
            overlayLayer.querySelectorAll('.ocr-word-box.selected').forEach(el => {
                el.classList.remove('selected');
                el.classList.add('used');
            });
        };
        const formatAuthorDashes = (s) => s
            .replace(/^\s*[-–—]+\s*/g, '')
            .replace(/\s*[-–—]+\s*$/g, '')
            .replace(/(?:\s+[-–—]+\s*|\s*[-–—]+\s+)/g, ', ')
            .replace(/\b(?:dkc|okk|okc|ekk|eokk|0kk|dkk\.?)\b/gi, 'DKK')
            .replace(/\s*,\s*/g, ', ')
            .replace(/,{2,}/g, ',')
            .replace(/^,\s*|,\s*$/g, '')
            .trim();

        const target = this.dataset.target;

        // Ditto Guard: jika teks yang diblok adalah tanda -II- / -,,-, gunakan nilai buku sebelumnya
        if (isDittoToken(txt, target)) {
            if (target === 'pengarang' && lastSavedMeta.pengarang && lastSavedMeta.pengarang !== '-') {
                document.getElementById('input_pengarang').value = lastSavedMeta.pengarang;
                updateAutoDdcAndCall();
                document.getElementById('selectedTextPreview').innerHTML =
                    '<span class="text-success">Tanda <code>-II-</code> terdeteksi: menyalin Pengarang dari buku sebelumnya.</span>';
            } else if (target === 'penerbit' && lastSavedMeta.penerbit && lastSavedMeta.penerbit !== '-') {
                document.getElementById('input_penerbit').value = lastSavedMeta.penerbit;
                document.getElementById('selectedTextPreview').innerHTML =
                    '<span class="text-success">Tanda <code>-II-</code> terdeteksi: mempertahankan Penerbit buku sebelumnya.</span>';
            } else if (target === 'tahun' && lastSavedMeta.tahun) {
                document.getElementById('input_tahun').value = lastSavedMeta.tahun;
                document.getElementById('selectedTextPreview').innerHTML =
                    '<span class="text-success">Tanda <code>-II-</code> terdeteksi: mempertahankan Tahun buku sebelumnya.</span>';
            } else if (target === 'stok' && lastSavedMeta.stok) {
                document.getElementById('input_total_count').value = lastSavedMeta.stok;
                document.getElementById('selectedTextPreview').innerHTML =
                    '<span class="text-success">Tanda <code>-II-</code> terdeteksi: mempertahankan Stok buku sebelumnya.</span>';
            } else {
                document.getElementById('selectedTextPreview').innerHTML =
                    '<span class="text-info">Tanda <code>-II-</code> diabaikan agar teks yang sudah rapi tidak tertimpa.</span>';
            }
            markSelectedBoxesAsUsed();
            return;
        }

        if (target === 'judul') {
            const cleanTxt = applyPreferredCase(cleanLeadingDash(txt));
            const el = document.getElementById('input_judul');
            const cur = el.value.trim();
            el.value = (!cur || cur === 'Tanpa Judul') ? cleanTxt : (cur + ' ' + cleanTxt);
            el.classList.remove('is-invalid');
            updateAutoDdcAndCall();
            if (document.activeElement === el) checkFieldSuggestions('input_judul', 'suggest_judul', 'judul');
            markSelectedBoxesAsUsed();
        } else if (target === 'pengarang') {
            const cleanTxt = applyPreferredCase(formatAuthorDashes(txt));
            if (!cleanTxt) return;
            const el = document.getElementById('input_pengarang');
            const cur = el.value.trim();
            el.value = (!cur || cur === '-') ? cleanTxt : (cur + ', ' + cleanTxt);
            updateAutoDdcAndCall();
            if (document.activeElement === el) checkFieldSuggestions('input_pengarang', 'suggest_pengarang', 'pengarang');
            markSelectedBoxesAsUsed();
        } else if (target === 'penerbit') {
            const el = document.getElementById('input_penerbit');
            el.value = applyPreferredCase(cleanLeadingDash(txt));
            if (document.activeElement === el) checkFieldSuggestions('input_penerbit', 'suggest_penerbit', 'penerbit');
            markSelectedBoxesAsUsed();
        } else if (target === 'tahun') {
            const m4 = txt.match(/\b(19\d{2}|20\d{2})\b/);
            const m2 = txt.match(/'(\d{2})\b/);
            document.getElementById('input_tahun').value = m4 ? m4[1] : (m2 ? '20' + m2[1] : txt);
            markSelectedBoxesAsUsed();
        } else if (target === 'isbn') {
            const normIsbn = txt.replace(/\s*[-–—]\s*/g, '-').replace(/\s+/g, ' ').trim();
            const isbnMatch = normIsbn.match(/\b(97[89][-\s]?\d{1,5}[-\s]?\d{1,7}[-\s]?\d{1,7}[-\s]?\d|\d{9}[\dXx]|\d{4}-\d{3}[\dXx])\b/);
            const el = document.getElementById('input_isbn');
            el.value = (isbnMatch ? isbnMatch[1].replace(/\s+/g, '-') : normIsbn).substring(0, 30);
            el.classList.remove('is-invalid');
            markSelectedBoxesAsUsed();
        } else if (target === 'stok') {
            const num = txt.match(/\d+/);
            if (num) {
                const el = document.getElementById('input_total_count');
                el.value = Math.max(1, parseInt(num[0], 10));
                el.classList.remove('is-invalid');
                markSelectedBoxesAsUsed();
            } else {
                document.getElementById('selectedTextPreview').innerHTML =
                    `<span class="text-warning">Teks terpilih ("${escHtml(txt)}") tidak terbaca sebagai angka. Ketik angka stok manual.</span>`;
            }
        }
    });
});

document.getElementById('btnResetFormBuku').addEventListener('click', function() {
    document.getElementById('input_no_induk').value = generateAutoNoInduk();
    document.getElementById('input_judul').value = '';
    document.getElementById('input_isbn').value = '';
    document.getElementById('input_pengarang').value = '-';
    document.getElementById('input_total_count').value = 1;
    clearAllSuggestions();
    document.getElementById('input_judul').focus();
});

let savedFromThisPhoto = 0;
let lastSavedMeta = { pengarang: '', penerbit: '', tahun: '', stok: '' };

document.getElementById('ocrForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const fileInput = document.getElementById('imageInput');
    if (!fileInput.files[0]) {
        fileInput.classList.add('is-invalid');
        fileInput.focus();
        return;
    }
    fileInput.classList.remove('is-invalid');

    const ocrErrEl = document.getElementById('ocrErrorAlert');
    ocrErrEl.classList.add('d-none');
    ocrErrEl.textContent = '';

    const formData = new FormData();
    formData.append('csrf_token', document.querySelector('#ocrForm input[name="csrf_token"]').value);
    formData.append('orig_file_tag', currentOrigFileTag);
    if (rotatedImageBlob) {
        formData.append('image_file', rotatedImageBlob, 'scan_normalized.jpg');
    } else {
        formData.append('image_file', fileInput.files[0]);
    }
    formData.append('ocr_mode', ocrModeEl.value);
    const customRaw = document.getElementById('customRawText');
    if (ocrModeEl.value === 'simulasi' && customRaw && customRaw.value.trim() !== '') {
        formData.append('custom_raw_text', customRaw.value.trim());
    }

    document.getElementById('loadingIndicator').style.display = 'block';
    document.getElementById('resultContainer').style.display = 'none';
    document.getElementById('btnProcess').disabled = true;
    savedFromThisPhoto = 0;
    lastSavedMeta = { pengarang: '', penerbit: '', tahun: '', stok: '' };
    lastSelectedText = '';
    document.getElementById('savedCounterBadge').classList.add('d-none');
    document.getElementById('multiSaveAlert').classList.add('d-none');
    document.getElementById('btnFinishAfterBatch')?.classList.add('d-none');
    document.querySelectorAll('.btn-ditto-field').forEach(b => b.classList.add('d-none'));

    fetch('process_ocr.php', { method: 'POST', body: formData })
    .then(response => response.json())
    .then(res => {
        document.getElementById('loadingIndicator').style.display = 'none';
        document.getElementById('btnProcess').disabled = false;

        if (!res.success) {
            ocrErrEl.textContent = res.message || 'Gagal memproses gambar.';
            ocrErrEl.classList.remove('d-none');
            return;
        }

        const resultWrap = document.getElementById('resultContainer');
        resultWrap.style.display = 'block';
        resultWrap.classList.remove('motion-stagger-in');
        void resultWrap.offsetWidth;
        resultWrap.classList.add('motion-stagger-in');

        document.getElementById('statusBadge').style.display = 'inline-block';
        document.getElementById('selectionToolbar').style.display = 'block';

        // 1. Render Overlay Google Lens di atas foto
        window.lastOcrBoxes = res.data.ocr_boxes || [];
        renderOcrOverlay(res.data.ocr_boxes || []);

        // 2. Set Teks & Metrics (dengan Rolling Numbers)
        document.getElementById('rawText').value = res.data.raw_text;
        document.getElementById('correctedText').value = res.data.corrected_text;

        const mTime = document.getElementById('metricTime');
        const mWords = document.getElementById('metricWords');
        const mDist = document.getElementById('metricDistance');
        const mSim = document.getElementById('metricSimilarity');

        if (window.AksaraMotion) {
            const distVal = Number(res.data.metrics.avg_distance || 0);
            const distDec = String(res.data.metrics.avg_distance).includes('.') ? 2 : 0;
            window.AksaraMotion.rollNumber(mTime, res.data.metrics.processing_time_ms, { decimals: 0, suffix: ' ms', locale: false, duration: 450 });
            window.AksaraMotion.rollNumber(mWords, res.data.metrics.corrected_words_count, { decimals: 0, suffix: ' / ' + res.data.metrics.total_words, locale: false, duration: 450 });
            window.AksaraMotion.rollNumber(mDist, distVal, { decimals: distDec, locale: false, duration: 450 });
            window.AksaraMotion.rollNumber(mSim, res.data.metrics.avg_similarity, { decimals: 2, suffix: '%', locale: false, duration: 600 });
        } else {
            mTime.textContent = res.data.metrics.processing_time_ms + ' ms';
            mWords.textContent = res.data.metrics.corrected_words_count + ' / ' + res.data.metrics.total_words;
            mDist.textContent = res.data.metrics.avg_distance;
            mSim.textContent = res.data.metrics.avg_similarity + '%';
        }

        // 3. Tabel Matriks (aman dari karakter khusus)
        const tbody = document.getElementById('matrixTableBody');
        tbody.innerHTML = '';
        if (res.data.metrics.matrix_details.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted">Tidak ada kata typo yang dikoreksi (Sesuai kamus).</td></tr>';
        } else {
            res.data.metrics.matrix_details.forEach(item => {
                tbody.innerHTML += `
                    <tr>
                        <td class="text-danger"><s>${escHtml(item.original)}</s></td>
                        <td class="text-success fw-bold">${escHtml(item.corrected)}</td>
                        <td class="text-center">${escHtml(item.distance)}</td>
                        <td class="text-center">${escHtml(item.similarity)}%</td>
                    </tr>
                `;
            });
        }

        // 4. Auto-Fill Cerdas (Key:Value + Kamus Master Database)
        const lines = res.data.corrected_text.split('\n');
        const nonEmptyLines = lines.map(l => l.trim()).filter(l => l !== '');
        let extracted = { no_induk: '', judul: '', isbn: '', pengarang: '', penerbit: '', kota: '', tahun: '', kategori: 'Koleksi Umum' };

        lines.forEach(line => {
            const idx = line.indexOf(':');
            if (idx === -1) return;
            const key = line.substring(0, idx).toLowerCase().trim();
            const val = line.substring(idx + 1).trim();
            if (key.includes('no induk')) extracted.no_induk = val;
            else if (key.includes('judul')) extracted.judul = val;
            else if (key.includes('isbn')) extracted.isbn = val;
            else if (key.includes('pengarang')) extracted.pengarang = val;
            else if (key.includes('penerbit')) extracted.penerbit = val;
            else if (key.includes('kota')) extracted.kota = val;
            else if (key.includes('tahun')) extracted.tahun = val;
            else if (key.includes('kategori')) extracted.kategori = val;
        });

        const fullText  = res.data.corrected_text;
        const fullLower = fullText.toLowerCase();
        const hints     = res.data.dict_hints || { penerbit: [], kota: [] };
        const maxYear   = new Date().getFullYear() + 1;

        if (!extracted.tahun) {
            const years = fullText.match(/\b(19\d{2}|20\d{2})\b/g) || [];
            const validYear = years.find(y => parseInt(y, 10) >= 1950 && parseInt(y, 10) <= maxYear);
            if (validYear) extracted.tahun = validYear;
        }
        if (!extracted.isbn) {
            const im = fullText.match(/\b(97[89][-\s]?\d{1,5}[-\s]?\d{1,7}[-\s]?\d{1,7}[-\s]?\d)\b/);
            if (im) extracted.isbn = im[1];
        }
        if (!extracted.penerbit && hints.penerbit.length) {
            for (const pub of hints.penerbit) {
                if (pub.length >= 4 && fullLower.includes(pub.toLowerCase())) {
                    extracted.penerbit = pub;
                    break;
                }
            }
        }
        if (!extracted.kota && hints.kota.length) {
            for (const kt of hints.kota) {
                if (kt.length >= 4 && fullLower.includes(kt.toLowerCase())) {
                    extracted.kota = kt;
                    break;
                }
            }
        }
        if (!extracted.judul && nonEmptyLines.length > 0 && nonEmptyLines.length <= 8) {
            const cleanLines = nonEmptyLines.filter(l => !/^\d{4}$/.test(l) && !l.toLowerCase().includes('kementerian') && !l.toLowerCase().includes('republik indonesia'));
            extracted.judul = (cleanLines.length ? cleanLines : nonEmptyLines).join(' ').substring(0, 150);
        }

        document.getElementById('input_no_induk').value = extracted.no_induk || generateAutoNoInduk();
        document.getElementById('input_judul').value = extracted.judul || '';
        document.getElementById('input_isbn').value = extracted.isbn || '';
        document.getElementById('input_pengarang').value = extracted.pengarang || '-';
        document.getElementById('input_penerbit').value = extracted.penerbit || '-';
        document.getElementById('input_kota_terbit').value = extracted.kota || '';
        document.getElementById('input_tahun').value = extracted.tahun || new Date().getFullYear();
        document.getElementById('input_kategori').value = ['Buku Paket', 'Buku Guru', 'Koleksi Umum', 'Referensi', 'Fiksi'].includes(extracted.kategori) ? extracted.kategori : 'Buku Paket';
        document.getElementById('input_total_count').value = 1;
        document.getElementById('input_scan_image_path').value = res.image_path || '';
        document.getElementById('input_ocr_raw_text').value = res.data.raw_text || '';
        document.getElementById('input_ocr_corrected_text').value = res.data.corrected_text || '';
        document.getElementById('input_avg_similarity').value = res.data.metrics.avg_similarity || 100;
        updateAutoDdcAndCall();
        refreshAllSuggestions();
    })
    .catch(() => {
        document.getElementById('loadingIndicator').style.display = 'none';
        document.getElementById('btnProcess').disabled = false;
        ocrErrEl.textContent = 'Terjadi kesalahan jaringan atau server gagal merespons.';
        ocrErrEl.classList.remove('d-none');
    });
});

function validateArsipForm() {
    const checks = [
        { el: document.getElementById('input_judul'), ok: (el) => el.value.trim() !== '' },
        { el: document.getElementById('input_isbn'), ok: (el) => el.value.trim() !== '' },
        { el: document.getElementById('input_total_count'), ok: (el) => parseInt(el.value, 10) >= 1 }
    ];
    let firstInvalid = null;
    checks.forEach(({ el, ok }) => {
        if (!el) return;
        const valid = ok(el);
        el.classList.toggle('is-invalid', !valid);
        if (!valid && !firstInvalid) firstInvalid = el;
    });
    if (firstInvalid) {
        firstInvalid.focus();
        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return false;
    }
    return true;
}

['input_judul', 'input_isbn', 'input_total_count'].forEach(id => {
    document.getElementById(id)?.addEventListener('input', function() {
        if (this.value.trim() !== '') this.classList.remove('is-invalid');
    });
});

document.getElementById('formSimpanArsip')?.addEventListener('submit', function(e) {
    const judulKosong = document.getElementById('input_judul')?.value.trim() === '';
    const isbnKosong = document.getElementById('input_isbn')?.value.trim() === '';
    if (savedFromThisPhoto > 0 && judulKosong && isbnKosong) {
        e.preventDefault();
        window.location.href = 'arsip_buku.php?msg=saved_from_ocr';
        return;
    }
    if (!validateArsipForm()) e.preventDefault();
});

document.querySelectorAll('.btn-ditto-field').forEach(btn => {
    btn.addEventListener('click', function() {
        const key = this.dataset.ditto;
        const val = lastSavedMeta[key];
        if (!val || val === '-') return;
        const targetMap = {
            pengarang: 'input_pengarang',
            penerbit: 'input_penerbit',
            tahun: 'input_tahun',
            stok: 'input_total_count'
        };
        const el = document.getElementById(targetMap[key]);
        if (!el) return;
        el.value = val;
        el.classList.remove('is-invalid');
        if (key === 'pengarang') updateAutoDdcAndCall();
    });
});

// 5. Tombol "Simpan & Lanjut Buku Berikutnya" (AJAX tanpa reload)
document.getElementById('btnSaveNext').addEventListener('click', function() {
    const form = document.getElementById('formSimpanArsip');
    if (!validateArsipForm()) return;

    const btn = this;
    const oldHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin me-1"></i> Menyimpan...';

    const fd = new FormData(form);
    fd.append('simpan_arsip', '1');
    fd.append('ajax_save', '1');

    fetch('scan_ocr.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
        btn.disabled = false;
        btn.innerHTML = oldHtml;
        if (res.success) {
            savedFromThisPhoto++;
            const badge = document.getElementById('savedCounterBadge');
            badge.textContent = savedFromThisPhoto + ' Buku Tersimpan dari Foto Ini';
            badge.classList.remove('d-none');
            document.getElementById('btnFinishAfterBatch')?.classList.remove('d-none');

            const savedAuthor = document.getElementById('input_pengarang').value.trim();
            const savedPub = document.getElementById('input_penerbit').value.trim();
            lastSavedMeta = {
                pengarang: (savedAuthor && savedAuthor !== '-') ? savedAuthor : lastSavedMeta.pengarang,
                penerbit: (savedPub && savedPub !== '-') ? savedPub : lastSavedMeta.penerbit,
                tahun: document.getElementById('input_tahun').value.trim() || lastSavedMeta.tahun,
                stok: document.getElementById('input_total_count').value || lastSavedMeta.stok
            };
            document.querySelectorAll('.btn-ditto-field').forEach(btn => {
                const key = btn.dataset.ditto;
                const val = lastSavedMeta[key];
                const hasVal = Boolean(val && val !== '-');
                btn.classList.remove('d-none');
                btn.disabled = !hasVal;
                btn.classList.toggle('opacity-25', !hasVal);
                btn.title = hasVal ? ('Salin dari buku sebelumnya: ' + val) : 'Belum ada riwayat nilai dari buku sebelumnya';
            });

            const alertEl = document.getElementById('multiSaveAlert');
            alertEl.innerHTML = `<i class="fa fa-check-circle me-1"></i> Tersimpan: <strong>${escHtml(res.title)}</strong> (<code>${escHtml(res.archive_code)}</code>). Penerbit, Tahun, Kategori, & Stok dipertahankan otomatis untuk baris bertanda <code>-II-</code>.`;
            alertEl.className = 'alert alert-success py-2 small mb-3';
            alertEl.classList.remove('d-none');

            document.getElementById('input_no_induk').value = generateAutoNoInduk();
            document.getElementById('input_judul').value = '';
            document.getElementById('input_isbn').value = '';
            document.getElementById('input_pengarang').value = '-';
            clearAllSuggestions();
            document.getElementById('input_judul').focus();
        } else {
            const alertEl = document.getElementById('multiSaveAlert');
            alertEl.className = 'alert alert-danger py-2 small mb-3';
            alertEl.textContent = res.message || 'Gagal menyimpan data.';
        }
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = oldHtml;
        const alertEl = document.getElementById('multiSaveAlert');
        alertEl.className = 'alert alert-danger py-2 small mb-3';
        alertEl.textContent = 'Gagal menghubungi server saat menyimpan.';
    });
});

window.lastOcrBoxes = [];

// Saran Koreksi Interaktif Levenshtein per Field (Zona Ragu 55% - 79%, DB field_type + ID/EN)
const SUGGEST_RAW = <?= json_encode($suggestDictsByField, JSON_UNESCAPED_UNICODE); ?>;
const SUGGEST_STORE = {};
Object.keys(SUGGEST_RAW).forEach(k => {
    const words = SUGGEST_RAW[k] || [];
    const lower = words.map(w => w.toLowerCase());
    SUGGEST_STORE[k] = { words, lower, set: new Set(lower) };
});

function jsLevenshtein(a, b, maxAllowed) {
    const la = a.length, lb = b.length;
    if (Math.abs(la - lb) > maxAllowed) return maxAllowed + 1;
    const prev = new Array(lb + 1);
    const curr = new Array(lb + 1);
    for (let j = 0; j <= lb; j++) prev[j] = j;
    for (let i = 1; i <= la; i++) {
        curr[0] = i;
        let rowMin = i;
        const ca = a.charCodeAt(i - 1);
        for (let j = 1; j <= lb; j++) {
            const cost = ca === b.charCodeAt(j - 1) ? 0 : 1;
            const val = Math.min(prev[j] + 1, curr[j - 1] + 1, prev[j - 1] + cost);
            curr[j] = val;
            if (val < rowMin) rowMin = val;
        }
        if (rowMin > maxAllowed) return maxAllowed + 1;
        for (let j = 0; j <= lb; j++) prev[j] = curr[j];
    }
    return prev[lb];
}

function findTopSuggestions(word, fieldKey) {
    const store = SUGGEST_STORE[fieldKey];
    if (!store || !store.words.length) return [];
    const low = word.toLowerCase();
    if (low.length < 4 || store.set.has(low)) return [];
    const matches = [];

    for (let i = 0; i < store.lower.length; i++) {
        const candLow = store.lower[i];
        const maxLen = Math.max(low.length, candLow.length);
        const allow = Math.floor(maxLen * 0.45);
        if (Math.abs(low.length - candLow.length) > allow) continue;

        const dist = jsLevenshtein(low, candLow, allow);
        if (dist > 0 && dist <= allow) {
            const sim = ((maxLen - dist) / maxLen) * 100;
            if (sim >= 55) {
                const sameFirst = low[0] === candLow[0] ? 1 : 0;
                matches.push({ word: store.words[i], sim, sameFirst, dist });
            }
        }
    }
    matches.sort((x, y) => (y.sim - x.sim) || (y.sameFirst - x.sameFirst) || (x.dist - y.dist));
    return matches.slice(0, 3);
}

function matchWordCase(original, replacement) {
    if (original === original.toUpperCase()) return replacement.toUpperCase();
    if (original === original.toLowerCase()) return replacement.toLowerCase();
    return replacement.charAt(0).toUpperCase() + replacement.slice(1).toLowerCase();
}

function checkFieldSuggestions(inputId, boxId, fieldKey = 'judul') {
    const inputEl = document.getElementById(inputId);
    const boxEl = document.getElementById(boxId);
    const store = SUGGEST_STORE[fieldKey];
    if (!inputEl || !boxEl || !store || !store.words.length) {
        if (boxEl) { boxEl.classList.add('d-none'); boxEl.innerHTML = ''; }
        return;
    }

    const raw = inputEl.value || '';
    if (!raw.trim() || raw.trim() === '-') {
        boxEl.classList.add('d-none');
        boxEl.innerHTML = '';
        return;
    }

    const tokens = raw.split(/\s+/);
    const findings = [];
    const seen = new Set();

    for (let idx = 0; idx < tokens.length; idx++) {
        const m = tokens[idx].match(/^([^a-zA-Z\u00C0-\u024F]*)([a-zA-Z\u00C0-\u024F]{4,})([^a-zA-Z\u00C0-\u024F]*)$/);
        if (!m) continue;
        const core = m[2];
        const low = core.toLowerCase();
        if (seen.has(low) || store.set.has(low)) continue;
        seen.add(low);

        const cands = findTopSuggestions(core, fieldKey);
        if (cands.length) {
            findings.push({ tokenIdx: idx, prefix: m[1], core, suffix: m[3], cands });
            if (findings.length >= 3) break;
        }
    }

    if (!findings.length) {
        boxEl.classList.add('d-none');
        boxEl.innerHTML = '';
        return;
    }

    boxEl.innerHTML = '<div class="d-flex flex-wrap align-items-center gap-1">' +
        '<span class="text-muted me-1"><i class="fa fa-wand-magic-sparkles text-warning me-1"></i>Saran:</span>' +
        findings.map((f, fi) => {
            const btns = f.cands.map(c =>
                `<button type="button" onmousedown="event.preventDefault()" class="btn btn-outline-primary btn-sm py-0 px-1 btn-apply-suggest" style="font-size:0.72rem;" data-fi="${fi}" data-rep="${escHtml(c.word)}">${escHtml(c.word)}</button>`
            ).join(' ');
            return `<span class="d-inline-flex align-items-center gap-1 me-2"><span class="text-danger text-decoration-line-through">${escHtml(f.core)}</span>&rarr;${btns}</span>`;
        }).join('') +
        '<button type="button" onmousedown="event.preventDefault()" class="btn-close ms-auto" style="font-size:0.55rem;" aria-label="Tutup saran"></button></div>';

    boxEl.querySelectorAll('.btn-apply-suggest').forEach(btn => {
        btn.addEventListener('click', function() {
            const f = findings[parseInt(this.dataset.fi, 10)];
            const rep = this.dataset.rep;
            const curTokens = inputEl.value.split(/\s+/);
            if (curTokens[f.tokenIdx] !== undefined) {
                curTokens[f.tokenIdx] = f.prefix + matchWordCase(f.core, rep) + f.suffix;
                inputEl.value = curTokens.join(' ');
                if (inputId === 'input_judul' || inputId === 'input_pengarang') updateAutoDdcAndCall();
                checkFieldSuggestions(inputId, boxId, fieldKey);
            }
        });
    });

    boxEl.querySelector('.btn-close')?.addEventListener('click', () => {
        boxEl.classList.add('d-none');
    });
    boxEl.classList.remove('d-none');
}

function clearAllSuggestions() {
    ['suggest_judul', 'suggest_pengarang', 'suggest_penerbit'].forEach(id => {
        const el = document.getElementById(id);
        if (el) { el.classList.add('d-none'); el.innerHTML = ''; }
    });
}

function refreshAllSuggestions() {
    clearAllSuggestions();
}

let suggestDebounce = null;
[
    ['input_judul', 'suggest_judul', 'judul'],
    ['input_pengarang', 'suggest_pengarang', 'pengarang'],
    ['input_penerbit', 'suggest_penerbit', 'penerbit']
].forEach(([inpId, boxId, fieldKey]) => {
    const inp = document.getElementById(inpId);
    const box = document.getElementById(boxId);
    if (!inp || !box) return;

    inp.addEventListener('focus', () => {
        clearAllSuggestions();
        checkFieldSuggestions(inpId, boxId, fieldKey);
    });
    inp.addEventListener('blur', () => {
        box.classList.add('d-none');
    });
    inp.addEventListener('input', () => {
        clearTimeout(suggestDebounce);
        suggestDebounce = setTimeout(() => {
            if (document.activeElement === inp) {
                checkFieldSuggestions(inpId, boxId, fieldKey);
            }
        }, 250);
    });
});

// Autocomplete Saran Kata Permanen (Database archives + master_dictionary + localStorage)
const OCR_AC_DB = <?= json_encode($ocrAcPools, JSON_UNESCAPED_UNICODE); ?>;
const OCR_AC_STORAGE_KEYS = {
    pengarang: 'aksara_ocr_ac_pengarang',
    penerbit:  'aksara_ocr_ac_penerbit'
};
const OCR_AC_POOLS = { pengarang: [], penerbit: [] };

['pengarang', 'penerbit'].forEach(field => {
    let localItems = [];
    try {
        const raw = localStorage.getItem(OCR_AC_STORAGE_KEYS[field]);
        const parsed = raw ? JSON.parse(raw) : [];
        if (Array.isArray(parsed)) localItems = parsed;
    } catch (e) {}

    const seen = new Set();
    [...localItems, ...(OCR_AC_DB[field] || [])].forEach(it => {
        const clean = String(it || '').trim().replace(/\s+/g, ' ');
        const low = clean.toLowerCase();
        if (clean.length >= 3 && clean !== '-' && !seen.has(low)) {
            seen.add(low);
            OCR_AC_POOLS[field].push(clean);
        }
    });
});

function rememberOcrAcValue(field, val) {
    const clean = String(val || '').trim().replace(/\s+/g, ' ');
    if (clean.length < 3 || clean === '-' || !OCR_AC_POOLS[field]) return;
    const low = clean.toLowerCase();
    if (!OCR_AC_POOLS[field].some(it => it.toLowerCase() === low)) {
        OCR_AC_POOLS[field].unshift(clean);
    }
    try {
        const key = OCR_AC_STORAGE_KEYS[field];
        const raw = localStorage.getItem(key);
        const arr = raw ? JSON.parse(raw) : [];
        const list = Array.isArray(arr) ? arr : [];
        if (!list.some(it => String(it).toLowerCase() === low)) {
            list.unshift(clean);
            if (list.length > 400) list.length = 400;
            localStorage.setItem(key, JSON.stringify(list));
        }
    } catch (e) {}
}

function attachOcrAutocomplete(inputId, boxId, field) {
    const inp = document.getElementById(inputId);
    const box = document.getElementById(boxId);
    if (!inp || !box) return;

    let matches = [];
    let activeIdx = -1;

    function hide() {
        matches = [];
        activeIdx = -1;
        box.classList.add('d-none');
        box.innerHTML = '';
    }

    function apply(idx) {
        if (idx < 0 || idx >= matches.length) return;
        inp.value = matches[idx];
        hide();
        if (field === 'pengarang') updateAutoDdcAndCall();
        inp.focus();
    }

    function highlight() {
        box.querySelectorAll('.ocr-ac-item').forEach((el, i) => {
            const isAct = i === activeIdx;
            el.classList.toggle('active', isAct);
            const hint = el.querySelector('.ocr-ac-hint');
            if (hint) hint.textContent = isAct ? 'Tab' : '';
            if (isAct) el.scrollIntoView({ block: 'nearest' });
        });
    }

    function render(query) {
        const q = String(query || '').trim().toLowerCase();
        if (q.length < 2) { hide(); return; }

        const starts = [], contains = [];
        for (const item of OCR_AC_POOLS[field]) {
            const low = item.toLowerCase();
            if (low === q) continue;
            if (low.startsWith(q)) starts.push(item);
            else if (low.includes(q)) contains.push(item);
        }
        matches = starts.concat(contains).slice(0, 8);
        if (!matches.length) { hide(); return; }

        activeIdx = 0;
        box.innerHTML = '';
        matches.forEach((txt, idx) => {
            const row = document.createElement('div');
            row.className = 'ocr-ac-item' + (idx === 0 ? ' active' : '');
            const spTxt = document.createElement('span');
            spTxt.className = 'text-truncate';
            spTxt.textContent = txt;
            const spHint = document.createElement('span');
            spHint.className = 'ocr-ac-hint small text-muted flex-shrink-0';
            spHint.style.fontSize = '0.7rem';
            spHint.textContent = idx === 0 ? 'Tab' : '';
            row.appendChild(spTxt);
            row.appendChild(spHint);
            row.addEventListener('mousedown', ev => { ev.preventDefault(); apply(idx); });
            box.appendChild(row);
        });
        box.classList.remove('d-none');
    }

    inp.addEventListener('input', () => render(inp.value));
    inp.addEventListener('keydown', e => {
        if (!matches.length) return;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            activeIdx = (activeIdx + 1) % matches.length;
            highlight();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            activeIdx = (activeIdx - 1 + matches.length) % matches.length;
            highlight();
        } else if (e.key === 'Tab' || e.key === 'Enter') {
            e.preventDefault();
            apply(activeIdx >= 0 ? activeIdx : 0);
        } else if (e.key === 'Escape') {
            e.preventDefault();
            hide();
        }
    });
    inp.addEventListener('blur', () => setTimeout(hide, 120));
}

attachOcrAutocomplete('input_pengarang', 'ac_pengarang', 'pengarang');
attachOcrAutocomplete('input_penerbit', 'ac_penerbit', 'penerbit');

// Simpan otomatis Pengarang & Penerbit baru ke memori saran saat klik Simpan
document.getElementById('formSimpanArsip')?.addEventListener('submit', function() {
    rememberOcrAcValue('pengarang', document.getElementById('input_pengarang')?.value);
    rememberOcrAcValue('penerbit', document.getElementById('input_penerbit')?.value);
});
document.getElementById('btnSaveNext')?.addEventListener('click', function() {
    rememberOcrAcValue('pengarang', document.getElementById('input_pengarang')?.value);
    rememberOcrAcValue('penerbit', document.getElementById('input_penerbit')?.value);
});
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>