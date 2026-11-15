<?php
// scan_ocr.php
require_once __DIR__ . '/includes/init.php';
require_role(['admin', 'petugas']);

// Proses Simpan ke Katalog Arsip
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_arsip'])) {
    try {
        // Generate archive_code otomatis karena kolom ini wajib diisi di database
        $archive_code = 'ARC-' . time();
        
        $no_induk = $_POST['no_induk'] ?? 'SIM-' . time();
        $title = trim($_POST['judul']);
        $author = trim($_POST['pengarang']);
        $publisher = trim($_POST['penerbit']);
        $publish_year = trim($_POST['tahun']);

        // Tambahkan archive_code ke dalam query eksekusi
        $stmt = db()->prepare("INSERT INTO archives (archive_code, no_induk, title, author, publisher, publish_year) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$archive_code, $no_induk, $title, $author, $publisher, $publish_year]);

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
                  <option value="simulasi" selected>Mode Simulasi (Tanpa API Key)</option>
                  <option value="vision">Google Cloud Vision API</option>
                </select>
                <div class="form-text text-muted mt-1" style="font-size:0.7rem; line-height: 1.2;">
                  Mode Simulasi akan mengabaikan gambar yang diunggah dan menampilkan teks sampel acak (typo) untuk menguji rumus Levenshtein Distance.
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
              <h6 class="fw-bold mb-3 border-bottom pb-2" style="font-size: 0.9rem;">Matriks Pengujian Jarak Edit (Bab 4)</h6>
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

              <div class="text-end mt-4">
                <form method="POST" action="" class="d-inline-flex gap-2 justify-content-end w-100 mt-3">
                    <!-- Input hidden ini akan diisi secara otomatis oleh JavaScript dari hasil ekstraksi OCR -->
                    <input type="hidden" name="no_induk" id="input_no_induk" value="">
                    <input type="hidden" name="judul" id="input_judul" value="">
                    <input type="hidden" name="pengarang" id="input_pengarang" value="">
                    <input type="hidden" name="penerbit" id="input_penerbit" value="">
                    <input type="hidden" name="tahun" id="input_tahun" value="">

                    <!-- Tombol Cetak menggunakan fungsi window.print() JavaScript -->
                    <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
                        <i class="bi bi-printer"></i> Cetak Matriks
                    </button>
                    
                    <!-- Tombol Simpan (tipe submit agar form terkirim) -->
                    <button type="submit" name="simpan_arsip" class="btn btn-primary" style="background-color: #800000; border-color: #800000;">
                        <i class="bi bi-save"></i> Simpan ke Katalog Arsip
                    </button>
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
            let extracted = { no_induk: '', judul: '', pengarang: '', penerbit: '', tahun: '' };
            
            lines.forEach(line => {
                const textLower = line.toLowerCase();
                if (textLower.includes('no induk:')) extracted.no_induk = line.split(':')[1].trim();
                if (textLower.includes('judul buku:')) extracted.judul = line.split(':')[1].trim();
                if (textLower.includes('pengarang:')) extracted.pengarang = line.split(':')[1].trim();
                if (textLower.includes('penerbit:')) extracted.penerbit = line.split(':')[1].trim();
                if (textLower.includes('tahun:')) extracted.tahun = line.split(':')[1].trim();
            });

            // Injeksi hasil ekstraksi ke form input tersembunyi
            document.getElementById('input_no_induk').value = extracted.no_induk || ('SIM-' + Math.floor(Math.random()*1000));
            document.getElementById('input_judul').value = extracted.judul || 'Tanpa Judul';
            document.getElementById('input_pengarang').value = extracted.pengarang || '-';
            document.getElementById('input_penerbit').value = extracted.penerbit || '-';
            document.getElementById('input_tahun').value = extracted.tahun || new Date().getFullYear();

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