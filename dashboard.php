<?php
// dashboard.php
require_once __DIR__ . '/includes/init.php';
require_login();

$pdo = db();
$stats = get_dashboard_stats($pdo);

$recentLogs = $pdo->query("
    SELECT l.*, u.fullname 
    FROM ocr_levenshtein_logs l 
    LEFT JOIN users u ON u.id = l.tested_by 
    ORDER BY l.id DESC LIMIT 5
")->fetchAll();

$pageTitle = 'Dashboard & Portal Arsip - SMPN 3 Gunungsindur';
$active = 'dashboard';
include __DIR__ . '/partials/header.php';
include __DIR__ . '/partials/sidebar.php';
?>

<div class="main-content">
  <nav class="top-navbar d-flex justify-content-between align-items-center">
    <div>
      <span class="fw-semibold">Portal Digitalisasi Arsip Pustaka</span>
      <span class="text-muted small ms-2 d-none d-md-inline">| Studi Kasus: SMP Negeri 3 Gunungsindur</span>
    </div>
    <div class="d-flex align-items-center gap-3">
      <a href="index.php" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3">
        <i class="fa fa-globe me-1"></i> Lihat Portal Publik
      </a>
      <span class="small">Halo, <strong><?php echo esc(current_user()['fullname']); ?></strong></span>
    </div>
  </nav>

  <div class="container-fluid py-4 px-4">
    <!-- Europeana-Inspired Discovery Hero Banner -->
    <div class="europeana-hero mb-4 shadow-sm">
      <div class="row align-items-center">
        <div class="col-lg-8">
          <span class="badge bg-warning text-dark mb-2"><i class="fa fa-microchip me-1"></i> Google Cloud Vision API + Levenshtein Distance</span>
          <h3 class="fw-bold mb-2">Eksplorasi & Digitalisasi Arsip Buku Induk Tulisan Tangan</h3>
          <p class="text-white-50 mb-3">
            Transformasi katalog fisik tulisan tangan menjadi repositori digital berstandar INLISLite & Europeana dengan koreksi ejaan otomatis.
          </p>
          <form action="arsip_buku.php" method="get" class="d-flex gap-2 mb-3" style="max-width: 600px;">
            <input type="text" name="q" class="form-control" placeholder="Cari judul buku, pengarang, nomor induk, atau kode DDC...">
            <button type="submit" class="btn btn-info fw-semibold px-4 text-dark"><i class="fa fa-search me-1"></i> Cari</button>
          </form>
          <div class="d-flex flex-wrap gap-2">
            <span class="small text-white-50 me-1 align-self-center">Filter Cepat DDC:</span>
            <a href="arsip_buku.php?ddc=000" class="facet-pill"><i class="fa fa-laptop-code"></i> 000 Karya Umum & Komputer</a>
            <a href="arsip_buku.php?ddc=400" class="facet-pill"><i class="fa fa-language"></i> 400 Bahasa & Sastra</a>
            <a href="arsip_buku.php?ddc=500" class="facet-pill"><i class="fa fa-atom"></i> 500 Sains & Matematika</a>
            <a href="arsip_buku.php?ddc=900" class="facet-pill"><i class="fa fa-landmark"></i> 900 Sejarah & Geografi</a>
          </div>
        </div>
        <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">
          <?php if (in_array(current_user()['role'], ['admin', 'petugas'], true)): ?>
          <a href="scan_ocr.php" class="btn btn-light btn-lg fw-bold shadow-sm">
            <i class="fa fa-camera-retro text-primary me-2"></i> Mulai Scan Arsip Baru
          </a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- 4 Kartu Statistik Utama -->
    <div class="row g-3 mb-4">
      <div class="col-md-3">
        <div class="card shadow-sm p-3">
          <i class="fa fa-book card-stat-icon text-info"></i>
          <h6 class="text-muted small mb-1">Total Arsip Buku Induk</h6>
          <h3 class="fw-bold mb-0"><?php echo number_format($stats['total_archives']); ?></h3>
          <small class="text-success">
            <i class="fa fa-layer-group me-1"></i> <?php echo number_format($stats['total_exemplar']); ?> eks
            (<?php echo number_format($stats['active_loans'] ?? 0); ?> dipinjam)
          </small>
        </div>
      </div>
      <div class="col-md-3">
        <div class="card shadow-sm p-3">
          <i class="fa fa-file-image card-stat-icon text-warning"></i>
          <h6 class="text-muted small mb-1">Arsip Hasil Scan OCR</h6>
          <h3 class="fw-bold mb-0"><?php echo number_format($stats['digitized_scan']); ?></h3>
          <small class="text-muted">Dari <?php echo number_format($stats['total_archives']); ?> koleksi terdaftar</small>
        </div>
      </div>
      <div class="col-md-3">
        <div class="card shadow-sm p-3">
          <i class="fa fa-spell-check card-stat-icon text-primary"></i>
          <h6 class="text-muted small mb-1">Kosakata Kamus Master</h6>
          <h3 class="fw-bold mb-0"><?php echo number_format($stats['total_dict']); ?></h3>
          <small class="text-muted">Basis pencocokan Levenshtein</small>
        </div>
      </div>
      <div class="col-md-3">
        <div class="card shadow-sm p-3">
          <i class="fa fa-chart-line card-stat-icon text-success"></i>
          <h6 class="text-muted small mb-1">Rata-rata Similarity OCR</h6>
          <h3 class="fw-bold mb-0"><?php echo number_format((float)$stats['avg_accuracy'], 2); ?>%</h3>
          <small class="text-muted">Dari <?php echo number_format($stats['total_logs']); ?> riwayat uji OCR</small>
        </div>
      </div>
    </div>

    <!-- Log Pengujian Terakhir & Visi Misi Perpustakaan -->
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="card shadow-sm p-4 h-100">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold mb-0"><i class="fa fa-history text-primary me-2"></i> Riwayat Ekstraksi OCR & Koreksi Levenshtein Terakhir</h5>
            <a href="laporan.php" class="btn btn-sm btn-outline-primary">Lihat Detail Bab 4</a>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Waktu</th>
                  <th>Teks Mentah (OCR)</th>
                  <th>Hasil Koreksi Levenshtein</th>
                  <th class="text-center">Jarak Rata2</th>
                  <th class="text-center">Similarity</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($recentLogs)): ?>
                  <tr>
                    <td colspan="5" class="text-center text-muted py-4">
                      Belum ada pengujian ekstraksi OCR. Klik <strong>Mulai Scan Arsip Baru</strong> untuk menguji gambar tulisan tangan.
                    </td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($recentLogs as $log): ?>
                    <tr>
                      <td class="small text-muted"><?php echo date('d/m/Y H:i', strtotime($log['created_at'])); ?></td>
                      <td class="small text-danger"><?php echo esc(mb_strimwidth($log['raw_text'], 0, 45, '...')); ?></td>
                      <td class="small fw-semibold text-success"><?php echo esc(mb_strimwidth($log['corrected_text'], 0, 45, '...')); ?></td>
                      <td class="text-center"><span class="badge bg-secondary"><?php echo esc((string)$log['avg_distance']); ?></span></td>
                      <td class="text-center"><span class="badge bg-success"><?php echo esc((string)$log['avg_similarity']); ?>%</span></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card shadow-sm p-4 h-100">
          <h5 class="fw-bold mb-2">Visi & Misi Perpustakaan</h5>
          <p class="small text-muted mb-2"><strong>Visi:</strong> Menjadi perpustakaan sekolah digital yang memudahkan akses literasi dan pelestarian arsip pustaka untuk setiap sivitas akademika SMP Negeri 3 Gunungsindur.</p>
          <hr class="my-2">
          <p class="small fw-semibold mb-1">Alur Kerja Digitalisasi Arsip:</p>
          <ol class="small text-muted ps-3 mb-0">
            <li class="mb-1">Unggah / foto lembaran buku induk tulisan tangan.</li>
            <li class="mb-1">Ekstraksi otomatis karakter via <strong>Google Cloud Vision API</strong>.</li>
            <li class="mb-1">Normalisasi dan koreksi ejaan kata <em>typo</em> menggunakan <strong>Algoritma Levenshtein Distance</strong>.</li>
            <li>Simpan ke Katalog Arsip & cetak matriks pengujian Bab 4.</li>
          </ol>
        </div>
      </div>
    </div>
  </div>

<?php include __DIR__ . '/partials/footer.php'; ?>