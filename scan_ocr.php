<?php
// scan_ocr.php
require_once __DIR__ . '/includes/init.php';
require_role(['admin', 'petugas']);

// Proses Simpan ke Katalog Arsip
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_arsip'])) {
    try {
        $pdo = db();
        $archive_code     = generate_archive_code($pdo);
        $no_induk         = trim($_POST['no_induk'] ?? '') ?: ('SIM-' . time());
        $title            = trim($_POST['judul'] ?? '') ?: 'Tanpa Judul';
        $author           = trim($_POST['pengarang'] ?? '-');
        $publisher        = trim($_POST['penerbit'] ?? '-');
        $publish_location = trim($_POST['kota_terbit'] ?? '');
        $publish_year     = trim($_POST['tahun'] ?? date('Y'));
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
            (archive_code, no_induk, call_number, dewey_no, title, author, publisher, publish_location, publish_year, category, total_count, available_stock, scan_image_path, ocr_raw_text, ocr_corrected_text, avg_similarity, digitized_by, verified_by, verification_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Terverifikasi')
        ");
        $stmt->execute([
            $archive_code, $no_induk, $call_number, $dewey_no, $title, $author, $publisher, $publish_location, $publish_year,
            $category, $total_count, $total_count, $scan_image_path, $ocr_raw_text, $ocr_corrected, $avg_similarity, $userId, $userId
        ]);
        $newArchiveId = (int)$pdo->lastInsertId();

        // Auto-Learn: Masukkan kosakata judul & penerbit yang sudah valid ke Kamus Master
        if (!empty($_POST['auto_learn'])) {
            $stmtDict = $pdo->prepare("INSERT IGNORE INTO master_dictionary (word, field_type) VALUES (?, ?)");
            foreach (preg_split('/\s+/', $title) as $w) {
                $cleanW = preg_replace('/[^a-zA-Z]/', '', $w);
                if ( strlen($cleanW) >= 4 ) {
                    $stmtDict->execute([ucfirst(strtolower($cleanW)), 'judul']);
                }
            }
            if ($publisher !== '' && $publisher !== '-') {
                foreach (preg_split('/\s+/', $publisher) as $p) {
                    $cleanP = preg_replace('/[^a-zA-Z]/', '', $p);
                    if ( strlen($cleanP) >= 4 ) {
                        $stmtDict->execute([ucfirst(strtolower($cleanP)), 'penerbit']);
                    }
                }
            }
        }

        if ($scan_image_path !== '' && $newArchiveId > 0) {
            $pdo->prepare("UPDATE ocr_levenshtein_logs SET archive_id = ? WHERE image_path = ?")
                ->execute([$newArchiveId, $scan_image_path]);
        }

        header("Location: arsip_buku.php?msg=saved_from_ocr");
        exit;
    } catch (PDOException $e) {
        $error_simpan = "Gagal menyimpan arsip: " . $e->getMessage();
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
      
      <!-- Sisi Kiri: Upload & Preview Gambar -->
      <div class="col-xl-4 col-lg-5 col-12">
        <div class="card shadow-sm mb-4">
          <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold">1. Input Citra Arsip Fisik</h6>
          </div>
          <div class="card-body">
            <form id="ocrForm">
              <div class="mb-3">
                <label class="form-label small fw-semibold">Pilih File Gambar (Buku Induk)</label>
                <input class="form-control form-control-sm" type="file" id="imageInput" accept="image/*" required>
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Mode Pemrosesan OCR</label>
                <select class="form-select form-select-sm" id="ocrMode" name="ocr_mode">
                  <option value="simulasi" selected>Mode Simulasi / Uji Levenshtein</option>
                  <option value="vision">Google Cloud Vision API (Real OCR)</option>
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

            <div class="mt-4 border rounded p-2 bg-light text-center" style="height: 220px; display: flex; align-items: center; justify-content: center; overflow: hidden;">
              <img id="imagePreview" src="" alt="Pratinjau" style="max-width: 100%; max-height: 100%; object-fit: contain; display: none; border-radius: 6px;">
              <span id="previewPlaceholder" class="text-muted small"><i class="fa fa-image fa-2x mb-2 d-block"></i>Pratinjau Gambar</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Sisi Kanan: Hasil OCR & Matriks -->
      <div class="col-xl-8 col-lg-7 col-12">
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
                <h6 class="fw-bold mb-2 text-primary">
                  <i class="fa fa-file-Pen me-1"></i> 3. Verifikasi & Pemetaan Data Buku Induk (Auto-Fill dari Levenshtein)
                </h6>
                <p class="small text-muted mb-3">
                  Data di bawah ini diekstrak otomatis dari teks hasil koreksi Levenshtein. Anda dapat melengkapi DDC, Nomor Panggil, atau jumlah stok sebelum menyimpannya ke database katalog.
                </p>

                <form method="POST" action="">
                  <input type="hidden" name="scan_image_path" id="input_scan_image_path" value="">
                  <input type="hidden" name="ocr_raw_text" id="input_ocr_raw_text" value="">
                  <input type="hidden" name="ocr_corrected_text" id="input_ocr_corrected_text" value="">
                  <input type="hidden" name="avg_similarity" id="input_avg_similarity" value="100">

                  <div class="row g-2 mb-3">
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Nomor Induk Buku</label>
                      <input type="text" name="no_induk" id="input_no_induk" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-8">
                      <label class="form-label small fw-semibold mb-1">Judul Buku (Hasil Koreksi)</label>
                      <input type="text" name="judul" id="input_judul" class="form-control form-control-sm fw-semibold" required>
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
                        <option value="Koleksi Umum">Koleksi Umum</option>
                        <option value="Buku Paket">Buku Paket</option>
                        <option value="Referensi">Referensi</option>
                        <option value="Fiksi">Fiksi</option>
                      </select>
                    </div>
                    <div class="col-md-3">
                      <label class="form-label small fw-semibold mb-1">Stok Fisik (Eks)</label>
                      <input type="number" name="total_count" value="1" min="1" class="form-control form-control-sm" required>
                    </div>
                  </div>

                  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="auto_learn" value="1" id="autoLearnCheck" checked>
                      <label class="form-check-label small text-muted" for="autoLearnCheck">
                        Pelajari kata baru dari judul/penerbit ini ke <strong>Kamus Master</strong> secara otomatis
                      </label>
                    </div>
                    <div class="d-flex gap-2">
                      <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                        <i class="fa fa-print me-1"></i> Cetak Matriks
                      </button>
                      <button type="submit" name="simpan_arsip" class="btn btn-primary btn-sm px-4 fw-semibold">
                        <i class="fa fa-save me-1"></i> Simpan ke Katalog Arsip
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
document.getElementById('imageInput').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('imagePreview').src = e.target.result;
            document.getElementById('imagePreview').style.display = 'block';
            document.getElementById('previewPlaceholder').style.display = 'none';
        }
        reader.readAsDataURL(file);
    }
});

document.getElementById('ocrForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const fileInput = document.getElementById('imageInput');
    if (!fileInput.files[0]) return alert('Pilih gambar terlebih dahulu.');

    const formData = new FormData();
    formData.append('image_file', fileInput.files[0]);
    formData.append('ocr_mode', document.getElementById('ocrMode').value);
    const customRaw = document.getElementById('customRawText');
    if (customRaw && customRaw.value.trim() !== '') {
        formData.append('custom_raw_text', customRaw.value.trim());
    }

    document.getElementById('loadingIndicator').style.display = 'block';
    document.getElementById('resultContainer').style.display = 'none';
    document.getElementById('btnProcess').disabled = true;

    fetch('process_ocr.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(res => {
        document.getElementById('loadingIndicator').style.display = 'none';
        document.getElementById('btnProcess').disabled = false;

        if (res.success) {
            document.getElementById('resultContainer').style.display = 'block';
            document.getElementById('statusBadge').style.display = 'inline-block';
            
            // Set Teks
            document.getElementById('rawText').value = res.data.raw_text;
            document.getElementById('correctedText').value = res.data.corrected_text;
            
            // Set Metrics
            document.getElementById('metricTime').textContent = res.data.metrics.processing_time_ms + ' ms';
            document.getElementById('metricWords').textContent = res.data.metrics.corrected_words_count + ' / ' + res.data.metrics.total_words;
            document.getElementById('metricDistance').textContent = res.data.metrics.avg_distance;
            document.getElementById('metricSimilarity').textContent = res.data.metrics.avg_similarity + '%';

            // Populate Table
            const tbody = document.getElementById('matrixTableBody');
            tbody.innerHTML = '';
            
            if (res.data.metrics.matrix_details.length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted">Tidak ada kata typo yang dikoreksi (Sesuai kamus).</td></tr>';
            } else {
                res.data.metrics.matrix_details.forEach(item => {
                    tbody.innerHTML += `
                        <tr>
                            <td class="text-danger"><s>${item.original}</s></td>
                            <td class="text-success fw-bold">${item.corrected}</td>
                            <td class="text-center">${item.distance}</td>
                            <td class="text-center">${item.similarity}%</td>
                        </tr>
                    `;
                });
            }

            // Ekstrak data spesifik dari teks hasil koreksi untuk dimasukkan ke Database
            const lines = res.data.corrected_text.split('\n');
            let extracted = { no_induk: '', judul: '', pengarang: '', penerbit: '', kota: '', tahun: '', kategori: 'Koleksi Umum' };
            
            lines.forEach(line => {
                const idx = line.indexOf(':');
                if (idx === -1) return;
                const key = line.substring(0, idx).toLowerCase().trim();
                const val = line.substring(idx + 1).trim();
                if (key.includes('no induk')) extracted.no_induk = val;
                else if (key.includes('judul')) extracted.judul = val;
                else if (key.includes('pengarang')) extracted.pengarang = val;
                else if (key.includes('penerbit')) extracted.penerbit = val;
                else if (key.includes('kota')) extracted.kota = val;
                else if (key.includes('tahun')) extracted.tahun = val;
                else if (key.includes('kategori')) extracted.kategori = val;
            });

            // Jika teks OCR bebas (tidak memakai format "Judul Buku:"), ambil baris pertama/kedua sebagai judul
            const nonEmptyLines = lines.map(l => l.trim()).filter(l => l !== '');
            if (!extracted.judul && nonEmptyLines.length > 0) {
                extracted.judul = nonEmptyLines.join(' ').substring(0, 150);
            }

            // Deteksi otomatis klasifikasi DDC berdasarkan kata kunci judul
            const jLower = (extracted.judul || '').toLowerCase();
            let autoDdc = '000';
            if (jLower.includes('agama') || jLower.includes('islam')) autoDdc = '200';
            else if (jLower.includes('pancasila') || jLower.includes('kewarganegaraan') || jLower.includes('sosial')) autoDdc = '300';
            else if (jLower.includes('bahasa') || jLower.includes('kamus') || jLower.includes('inggris') || jLower.includes('sunda')) autoDdc = '400';
            else if (jLower.includes('matematika') || jLower.includes('alam') || jLower.includes('sains') || jLower.includes('fisika') || jLower.includes('biologi')) autoDdc = '500';
            else if (jLower.includes('seni') || jLower.includes('olahraga') || jLower.includes('prakarya')) autoDdc = '700';
            else if (jLower.includes('sastra') || jLower.includes('novel')) autoDdc = '800';
            else if (jLower.includes('sejarah') || jLower.includes('geografi') || jLower.includes('nusantara')) autoDdc = '900';

            const authorInit = (extracted.pengarang && extracted.pengarang !== '-')
                ? extracted.pengarang.replace(/[^a-zA-Z]/g, '').substring(0, 3).toUpperCase()
                : 'PUS';
            const titleInit = (extracted.judul || 'a').replace(/[^a-zA-Z]/g, '').substring(0, 1).toLowerCase();

            document.getElementById('input_no_induk').value = extracted.no_induk || ('00' + Math.floor(100 + Math.random()*899) + '/PUST/' + new Date().getFullYear());
            document.getElementById('input_judul').value = extracted.judul || 'Tanpa Judul';
            document.getElementById('input_pengarang').value = extracted.pengarang || '-';
            document.getElementById('input_penerbit').value = extracted.penerbit || '-';
            document.getElementById('input_kota_terbit').value = extracted.kota || 'Jakarta';
            document.getElementById('input_tahun').value = extracted.tahun || new Date().getFullYear();
            document.getElementById('input_dewey_no').value = autoDdc;
            document.getElementById('input_call_number').value = autoDdc + ' ' + authorInit + ' ' + titleInit;
            document.getElementById('input_kategori').value = ['Koleksi Umum', 'Buku Paket', 'Referensi', 'Fiksi'].includes(extracted.kategori) ? extracted.kategori : 'Koleksi Umum';
            document.getElementById('input_scan_image_path').value = res.image_path || '';
            document.getElementById('input_ocr_raw_text').value = res.data.raw_text || '';
            document.getElementById('input_ocr_corrected_text').value = res.data.corrected_text || '';
            document.getElementById('input_avg_similarity').value = res.data.metrics.avg_similarity || 100;

        } else {
            alert('Error: ' + res.message);
        }
    })
    .catch(error => {
        document.getElementById('loadingIndicator').style.display = 'none';
        document.getElementById('btnProcess').disabled = false;
        alert('Terjadi kesalahan jaringan atau server gagal merespons.');
    });
});
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>