<?php
// scan_ocr.php
require_once __DIR__ . '/includes/init.php';
require_role(['admin', 'petugas']);

$pageTitle = 'Scan OCR & Levenshtein - Arsip Pustaka';
$active = 'scan_ocr';
include __DIR__ . '/partials/header.php';
include __DIR__ . '/partials/sidebar.php';
?>

<div class="main-content">
  <nav class="top-navbar d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><i class="fa fa-camera-retro me-2"></i>Modul Digitalisasi & Ekstraksi Teks</span>
  </nav>

  <div class="container-fluid py-4 px-4">
    <div class="row g-4">
      <!-- Sisi Kiri: Upload & Preview Gambar -->
      <div class="col-lg-5">
        <div class="card shadow-sm mb-4">
          <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold">1. Input Citra Arsip Fisik</h6>
          </div>
          <div class="card-body">
            <form id="ocrForm">
              <div class="mb-3">
                <label class="form-label small fw-semibold">Pilih File Gambar (Buku Induk Tulisan Tangan)</label>
                <input class="form-control" type="file" id="imageInput" accept="image/*" required>
              </div>
              <div class="d-grid">
                <button type="submit" class="btn btn-primary fw-semibold" id="btnProcess">
                  <i class="fa fa-bolt me-2"></i>Proses Ekstraksi OCR & Levenshtein
                </button>
              </div>
            </form>

            <div class="mt-4 border rounded p-2 bg-light text-center" style="min-height: 250px; display: flex; align-items: center; justify-content: center;">
              <img id="imagePreview" src="" alt="Pratinjau" style="max-width: 100%; max-height: 400px; display: none; border-radius: 8px;">
              <span id="previewPlaceholder" class="text-muted small"><i class="fa fa-image fa-2x mb-2 d-block"></i>Pratinjau Gambar</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Sisi Kanan: Hasil OCR & Matriks -->
      <div class="col-lg-7">
        <div class="card shadow-sm h-100">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold">2. Output Ekstraksi & Matriks Koreksi</h6>
            <span class="badge bg-success" id="statusBadge" style="display:none;"><i class="fa fa-check-circle me-1"></i>Selesai</span>
          </div>
          <div class="card-body" style="overflow-y: auto; max-height: 75vh;">
            
            <!-- Loading Indicator -->
            <div id="loadingIndicator" class="text-center py-5" style="display: none;">
              <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;"></div>
              <h6 class="text-primary fw-bold">Mengirim citra ke Google Cloud Vision API...</h6>
              <p class="small text-muted">Menghitung matriks Levenshtein Distance</p>
            </div>

            <div id="resultContainer" style="display: none;">
              <div class="row g-3 mb-4">
                <div class="col-md-6">
                  <label class="form-label small fw-semibold text-danger">Teks Mentah (Raw OCR Vision API)</label>
                  <textarea class="form-control" id="rawText" rows="6" readonly style="font-size: 0.85rem; background: #fff5f5;"></textarea>
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-semibold text-success">Hasil Koreksi (Levenshtein Distance)</label>
                  <textarea class="form-control" id="correctedText" rows="6" readonly style="font-size: 0.85rem; background: #f0fdf4;"></textarea>
                </div>
              </div>

              <!-- Matriks Data Bab 4 -->
              <h6 class="fw-bold mb-3 border-bottom pb-2">Matriks Pengujian Jarak Edit (Bab 4)</h6>
              <div class="row g-2 mb-3">
                <div class="col-6 col-md-3">
                  <div class="border rounded p-2 text-center bg-light">
                    <small class="d-block text-muted" style="font-size:0.7rem;">Waktu Proses</small>
                    <strong id="metricTime">0 ms</strong>
                  </div>
                </div>
                <div class="col-6 col-md-3">
                  <div class="border rounded p-2 text-center bg-light">
                    <small class="d-block text-muted" style="font-size:0.7rem;">Kata Dikoreksi</small>
                    <strong id="metricWords">0 / 0</strong>
                  </div>
                </div>
                <div class="col-6 col-md-3">
                  <div class="border rounded p-2 text-center bg-light">
                    <small class="d-block text-muted" style="font-size:0.7rem;">Rata-rata Distance</small>
                    <strong id="metricDistance">0</strong>
                  </div>
                </div>
                <div class="col-6 col-md-3">
                  <div class="border rounded p-2 text-center bg-light">
                    <small class="d-block text-muted" style="font-size:0.7rem;">Akurasi Similarity</small>
                    <strong id="metricSimilarity" class="text-success">0%</strong>
                  </div>
                </div>
              </div>

              <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover mt-2" style="font-size: 0.8rem;">
                  <thead class="table-light">
                    <tr>
                      <th>Kata Deteksi OCR</th>
                      <th>Koreksi Kamus Master</th>
                      <th class="text-center">Edit Distance</th>
                      <th class="text-center">Similarity (%)</th>
                    </tr>
                  </thead>
                  <tbody id="matrixTableBody">
                    <!-- Data matriks dimasukkan via JS -->
                  </tbody>
                </table>
              </div>

              <div class="text-end mt-4">
                <button class="btn btn-outline-secondary btn-sm me-2"><i class="fa fa-print me-1"></i> Cetak Matriks</button>
                <button class="btn btn-primary btn-sm"><i class="fa fa-save me-1"></i> Simpan ke Katalog Arsip</button>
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