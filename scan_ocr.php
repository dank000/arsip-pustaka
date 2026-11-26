<?php
// scan_ocr.php
require_once __DIR__ . '/includes/init.php';
require_role(['admin', 'petugas']);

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
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan saat menyimpan data ke katalog.']);
            exit;
        }
        $error_simpan = "Terjadi kesalahan saat menyimpan data ke katalog. Pastikan Nomor Induk belum duplikat.";
    }
    }
}

$pageTitle = 'Scan OCR & Levenshtein - Arsip Pustaka';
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
      
      <!-- Sisi Kiri: Upload & Preview Gambar (Sticky agar selalu bersebelahan dengan Form) -->
      <div class="col-xl-5 col-lg-5 col-12">
        <div class="card shadow-sm mb-4 sticky-lg-top" style="top: 1rem; z-index: 10;">
          <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold">1. Input Citra Arsip Fisik</h6>
          </div>
          <div class="card-body">
            <div id="ocrErrorAlert" class="alert alert-danger py-2 small d-none mb-3" role="alert"></div>
            <form id="ocrForm">
              <?= csrf_field(); ?>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Pilih File Gambar (Buku Induk)</label>
                <input class="form-control form-control-sm" type="file" id="imageInput" accept="image/*" required>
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
              .ocr-lens-viewport { position: relative; min-height: 220px; max-height: 480px; overflow: auto; border-radius: 8px; }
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
              .ocr-word-box.selected { background: rgba(37, 99, 235, 0.45) !important; border-color: rgba(37, 99, 235, 0.85) !important; }
              .ocr-drag-rect {
                position: absolute; border: 1.5px dashed #2563eb; background: rgba(37, 99, 235, 0.15);
                pointer-events: none; z-index: 5; display: none;
              }
              .ocr-overlay-layer.hide-boxes .ocr-word-box:not(.selected) { background: transparent; border-color: transparent; }
            </style>

            <!-- Kontrol Zoom & Highlight Mode Lens -->
            <div class="mt-3 d-flex justify-content-between align-items-center mb-2">
              <span class="small fw-semibold text-muted"><i class="fa fa-highlighter me-1"></i> Pratinjau & Blok Teks</span>
              <div class="btn-group btn-group-sm" id="lensControls" style="display:none;">
                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btnZoomOut" title="Perkecil"><i class="fa fa-magnifying-glass-minus"></i></button>
                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btnZoomReset" title="Reset Zoom">100%</button>
                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btnZoomIn" title="Perbesar"><i class="fa fa-magnifying-glass-plus"></i></button>
                <button type="button" class="btn btn-outline-primary py-0 px-2 active" id="btnToggleBoxes" title="Tampilkan/Sembunyikan Kotak Teks"><i class="fa fa-border-all"></i></button>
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

     <!-- Sisi Kanan: Hasil OCR & Matriks -->
      <div class="col-xl-7 col-lg-7 col-12">
        <div class="card shadow-sm h-100">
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

                <form method="POST" action="" id="formSimpanArsip">
                  <?= csrf_field(); ?>
                  <input type="hidden" name="scan_image_path" id="input_scan_image_path" value="">
                  <input type="hidden" name="ocr_raw_text" id="input_ocr_raw_text" value="">
                  <input type="hidden" name="ocr_corrected_text" id="input_ocr_corrected_text" value="">
                  <input type="hidden" name="avg_similarity" id="input_avg_similarity" value="100">

                  <div class="row g-2 mb-3">
                    <div class="col-md-3">
                      <label class="form-label small fw-semibold mb-1">Nomor Induk Buku</label>
                      <input type="text" name="no_induk" id="input_no_induk" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label small fw-semibold mb-1">Judul Buku (Hasil Koreksi)</label>
                      <input type="text" name="judul" id="input_judul" class="form-control form-control-sm fw-semibold" required>
                    </div>
                    <div class="col-md-3">
                      <label class="form-label small fw-semibold mb-1">ISBN (Opsional)</label>
                      <input type="text" name="isbn" id="input_isbn" class="form-control form-control-sm" placeholder="978-...">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Pengarang</label>
                      <input type="text" name="pengarang" id="input_pengarang" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Penerbit</label>
                      <input type="text" name="penerbit" id="input_penerbit" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2">
                      <label class="form-label small fw-semibold mb-1">Kota Terbit</label>
                      <input type="text" name="kota_terbit" id="input_kota_terbit" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2">
                      <label class="form-label small fw-semibold mb-1">Tahun</label>
                      <input type="text" name="tahun" id="input_tahun" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                      <label class="form-label small fw-semibold mb-1">Klasifikasi DDC</label>
                      <select name="dewey_no" id="input_dewey_no" class="form-select form-select-sm">
                        <option value="000">000 - Umum & Komputer</option>
                        <option value="100">100 - Filsafat & Psikologi</option>
                        <option value="200">200 - Agama</option>
                        <option value="300">300 - Ilmu Sosial & PPKn</option>
                        <option value="400">400 - Bahasa</option>
                        <option value="500" selected>500 - Sains & Matematika</option>
                        <option value="600">600 - Teknologi & Terapan</option>
                        <option value="700">700 - Seni & Olahraga</option>
                        <option value="800">800 - Sastra</option>
                        <option value="900">900 - Sejarah & Geografi</option>
                      </select>
                    </div>
                    <div class="col-md-3">
                      <label class="form-label small fw-semibold mb-1">Nomor Panggil</label>
                      <input type="text" name="call_number" id="input_call_number" class="form-control form-control-sm" placeholder="Otomatis / Manual">
                    </div>
                    <div class="col-md-3">
                      <label class="form-label small fw-semibold mb-1">Kategori Koleksi</label>
                      <select name="kategori" id="input_kategori" class="form-select form-select-sm">
                        <option value="Buku Paket">Buku Paket</option>
                        <option value="Buku Guru">Buku Guru</option>
                        <option value="Koleksi Umum">Koleksi Umum</option>
                        <option value="Referensi">Referensi</option>
                        <option value="Fiksi">Fiksi</option>
                      </select>
                    </div>
                    <div class="col-md-3">
                      <label class="form-label small fw-semibold mb-1">Stok Fisik (Eks)</label>
                      <input type="number" name="total_count" id="input_total_count" value="1" min="1" class="form-control form-control-sm" required>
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
const imgWrapper   = document.getElementById('ocrImageWrapper');
const overlayLayer = document.getElementById('ocrOverlayLayer');
const zoomResetBtn = document.getElementById('btnZoomReset');

function applyZoom(val) {
    currentZoom = Math.max(100, Math.min(300, val));
    imgWrapper.style.width = currentZoom + '%';
    zoomResetBtn.textContent = currentZoom + '%';
}
document.getElementById('btnZoomIn').addEventListener('click', () => applyZoom(currentZoom + 30));
document.getElementById('btnZoomOut').addEventListener('click', () => applyZoom(currentZoom - 30));
zoomResetBtn.addEventListener('click', () => applyZoom(100));
document.getElementById('btnToggleBoxes').addEventListener('click', function() {
    overlayLayer.classList.toggle('hide-boxes');
    this.classList.toggle('active');
});

document.getElementById('imageInput').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(ev) {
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

// Fitur Ubah Format Huruf (UPPERCASE, lowercase, Title Case)
const caseTargetIds = ['input_judul', 'input_pengarang', 'input_penerbit', 'input_kota_terbit'];
function convertTextCase(str, mode) {
    if (mode === 'upper') return str.toUpperCase();
    if (mode === 'lower') return str.toLowerCase();
    return str.toLowerCase().replace(/(^|[\s(\["'\/.-])([a-z\u00C0-\u024F])/g, (_, sep, ch) => sep + ch.toUpperCase());
}

document.querySelectorAll('.btn-case-convert').forEach(btn => {
    btn.addEventListener('click', function() {
        const mode = this.dataset.case;
        const activeId = document.activeElement ? document.activeElement.id : '';
        const targets = caseTargetIds.includes(activeId)
            ? [document.getElementById(activeId)]
            : caseTargetIds.map(id => document.getElementById(id)).filter(Boolean);

        targets.forEach(el => {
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
    if (e.button !== 0) return;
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
        const target = this.dataset.target;
        if (target === 'judul') {
            const el = document.getElementById('input_judul');
            const cur = el.value.trim();
            el.value = (!cur || cur === 'Tanpa Judul') ? txt : (cur + ' ' + txt);
            updateAutoDdcAndCall();
        } else if (target === 'pengarang') {
            const el = document.getElementById('input_pengarang');
            const cur = el.value.trim();
            el.value = (!cur || cur === '-') ? txt : (cur + ', ' + txt);
            updateAutoDdcAndCall();
        } else if (target === 'penerbit') {
            document.getElementById('input_penerbit').value = txt;
        } else if (target === 'tahun') {
            const m4 = txt.match(/\b(19\d{2}|20\d{2})\b/);
            const m2 = txt.match(/'(\d{2})\b/);
            document.getElementById('input_tahun').value = m4 ? m4[1] : (m2 ? '20' + m2[1] : txt);
        } else if (target === 'isbn') {
            document.getElementById('input_isbn').value = txt;
        } else if (target === 'stok') {
            const num = txt.match(/\d+/);
            if (num) document.getElementById('input_total_count').value = Math.max(1, parseInt(num[0], 10));
        }
    });
});

document.getElementById('btnResetFormBuku').addEventListener('click', function() {
    document.getElementById('input_no_induk').value = generateAutoNoInduk();
    document.getElementById('input_judul').value = '';
    document.getElementById('input_isbn').value = '';
    document.getElementById('input_pengarang').value = '-';
    document.getElementById('input_total_count').value = 1;
    document.getElementById('input_judul').focus();
});

let savedFromThisPhoto = 0;

document.getElementById('ocrForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const fileInput = document.getElementById('imageInput');
    if (!fileInput.files[0]) return;

    const ocrErrEl = document.getElementById('ocrErrorAlert');
    ocrErrEl.classList.add('d-none');
    ocrErrEl.textContent = '';

    const formData = new FormData();
    formData.append('csrf_token', document.querySelector('#ocrForm input[name="csrf_token"]').value);
    formData.append('image_file', fileInput.files[0]);
    formData.append('ocr_mode', ocrModeEl.value);
    const customRaw = document.getElementById('customRawText');
    if (ocrModeEl.value === 'simulasi' && customRaw && customRaw.value.trim() !== '') {
        formData.append('custom_raw_text', customRaw.value.trim());
    }

    document.getElementById('loadingIndicator').style.display = 'block';
    document.getElementById('resultContainer').style.display = 'none';
    document.getElementById('btnProcess').disabled = true;
    savedFromThisPhoto = 0;
    lastSelectedText = '';
    document.getElementById('savedCounterBadge').classList.add('d-none');
    document.getElementById('multiSaveAlert').classList.add('d-none');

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

        document.getElementById('resultContainer').style.display = 'block';
        document.getElementById('statusBadge').style.display = 'inline-block';
        document.getElementById('selectionToolbar').style.display = 'block';

        // 1. Render Overlay Google Lens di atas foto
        renderOcrOverlay(res.data.ocr_boxes || []);

        // 2. Set Teks & Metrics
        document.getElementById('rawText').value = res.data.raw_text;
        document.getElementById('correctedText').value = res.data.corrected_text;
        document.getElementById('metricTime').textContent = res.data.metrics.processing_time_ms + ' ms';
        document.getElementById('metricWords').textContent = res.data.metrics.corrected_words_count + ' / ' + res.data.metrics.total_words;
        document.getElementById('metricDistance').textContent = res.data.metrics.avg_distance;
        document.getElementById('metricSimilarity').textContent = res.data.metrics.avg_similarity + '%';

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
    })
    .catch(() => {
        document.getElementById('loadingIndicator').style.display = 'none';
        document.getElementById('btnProcess').disabled = false;
        ocrErrEl.textContent = 'Terjadi kesalahan jaringan atau server gagal merespons.';
        ocrErrEl.classList.remove('d-none');
    });
});

// 5. Tombol "Simpan & Lanjut Buku Berikutnya" (AJAX tanpa reload)
document.getElementById('btnSaveNext').addEventListener('click', function() {
    const form = document.getElementById('formSimpanArsip');
    if (!form.reportValidity()) return;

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

            const alertEl = document.getElementById('multiSaveAlert');
            alertEl.innerHTML = `<i class="fa fa-check-circle me-1"></i> Tersimpan: <strong>${escHtml(res.title)}</strong> (<code>${escHtml(res.archive_code)}</code>). Silakan blok teks buku berikutnya di gambar.`;
            alertEl.className = 'alert alert-success py-2 small mb-3';
            alertEl.classList.remove('d-none');

            document.getElementById('input_no_induk').value = generateAutoNoInduk();
            document.getElementById('input_judul').value = '';
            document.getElementById('input_isbn').value = '';
            document.getElementById('input_pengarang').value = '-';
            document.getElementById('input_total_count').value = 1;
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
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>