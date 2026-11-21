<?php
// index.php - Portal Katalog Perpustakaan Publik (OPAC Visual Modern)
require_once __DIR__ . '/includes/init.php';

$pdo = db();
$q   = trim($_GET['q'] ?? '');
$cat = trim($_GET['cat'] ?? '');

$where  = ["verification_status = 'Terverifikasi'"];
$params = [];

if ($q !== '') {
    $where[]  = "(title LIKE ? OR author LIKE ? OR publisher LIKE ? OR no_induk LIKE ? OR category LIKE ?)";
    $like     = "%$q%";
    array_push($params, $like, $like, $like, $like, $like);
}

if ($cat !== '') {
    if ($cat === 'Buku Paket Siswa') {
        $where[] = "(category = 'Buku Paket Siswa' OR category = 'Buku Paket')";
    } elseif ($cat === 'Buku Non-Pelajaran') {
        $where[] = "(category = 'Buku Non-Pelajaran' OR category = 'Fiksi' OR category = 'Koleksi Umum')";
    } else {
        $where[]  = "category = ?";
        $params[] = $cat;
    }
}

$sql = "SELECT * FROM archives WHERE " . implode(' AND ', $where) . " ORDER BY id DESC LIMIT 60";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

$stats = get_dashboard_stats($pdo);
$logoUrl = get_school_logo();
$schoolName = get_setting('school_name', 'SMP Negeri 3 Gunungsindur');
$theme = get_setting('theme', 'light');
?>
<!doctype html>
<html lang="id" data-theme="<?php echo esc($theme); ?>" data-bs-theme="<?php echo esc($theme); ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Katalog Perpustakaan - <?php echo esc($schoolName); ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="assets/css/style.modern.css?v=<?php echo time(); ?>">
</head>
<body class="app-layout <?php echo $theme === 'dark' ? 'dark' : ''; ?> d-flex flex-column min-vh-100">

  <!-- Navbar Publik dengan Swipe Toggle Switch -->
  <nav class="top-navbar sticky-top shadow-sm">
    <div class="container d-flex justify-content-between align-items-center">
      <a href="index.php" class="d-flex align-items-center text-decoration-none text-reset">
        <?php if ($logoUrl): ?>
          <img src="<?php echo esc($logoUrl); ?>" alt="Logo" class="me-2" style="height:40px;width:40px;object-fit:contain;">
        <?php else: ?>
          <div class="rounded-3 bg-primary text-white d-flex align-items-center justify-content-center me-2" style="height:38px;width:38px;">
            <i class="fa fa-book-open"></i>
          </div>
        <?php endif; ?>
        <div>
          <div class="fw-bold lh-sm">PERPUSTAKAAN DIGITAL</div>
          <small class="text-muted d-block" style="font-size:0.75rem;"><?php echo esc($schoolName); ?></small>
        </div>
      </a>

      <div class="d-flex align-items-center gap-3">
        <!-- Swipe Toggle Switch Tema -->
        <div class="theme-switch-wrapper" title="Geser untuk mengubah mode Terang / Gelap">
          <a href="index.php?toggle_theme=1" class="theme-swipe-switch" aria-label="Toggle Theme">
            <span class="swipe-icon text-warning"><i class="fa fa-sun"></i></span>
            <span class="swipe-icon text-info"><i class="fa fa-moon"></i></span>
            <span class="swipe-thumb"></span>
          </a>
        </div>

        <?php if (is_logged_in()): ?>
          <a href="dashboard.php" class="btn btn-primary btn-sm rounded-pill px-3">
            <i class="fa fa-compass me-1"></i> Dashboard Petugas
          </a>
        <?php else: ?>
          <a href="login.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">
            <i class="fa fa-sign-in-alt me-1"></i> Login Petugas
          </a>
        <?php endif; ?>
      </div>
    </div>
  </nav>

  <main class="container py-4 flex-grow-1">
    <!-- Hero Pencarian -->
    <div class="europeana-hero mb-4 shadow-sm">
      <div class="row align-items-center">
        <div class="col-lg-8">
          <span class="badge bg-warning text-dark mb-2">
            <i class="fa fa-sparkles me-1"></i> Katalog Buku Siswa & Guru
          </span>
          <h2 class="fw-bold mb-2">Temukan Buku Pelajaran & Bacaan Favoritmu</h2>
          <p class="text-white-50 mb-3">
            Cek ketersediaan stok buku paket siswa, buku pegangan guru, novel, dan referensi di perpustakaan <?php echo esc($schoolName); ?>.
          </p>

          <form action="index.php" method="get" class="d-flex gap-2 mb-3" style="max-width: 640px;">
            <input type="text" name="q" value="<?php echo esc($q); ?>" class="form-control form-control-lg" placeholder="Ketik judul buku, mata pelajaran, atau pengarang...">
            <?php if ($cat !== ''): ?>
              <input type="hidden" name="cat" value="<?php echo esc($cat); ?>">
            <?php endif; ?>
            <button type="submit" class="btn btn-info fw-semibold px-4 text-dark">
              <i class="fa fa-search me-1"></i> Cari
            </button>
            <?php if ($q !== '' || $cat !== ''): ?>
              <a href="index.php" class="btn btn-outline-light d-flex align-items-center" title="Reset Pencarian">
                <i class="fa fa-times"></i>
              </a>
            <?php endif; ?>
          </form>

          <!-- Filter Jenis Buku -->
          <div class="d-flex flex-wrap gap-2">
            <a href="index.php" class="facet-pill <?php echo $cat === '' ? 'border border-warning' : ''; ?>">
              <i class="fa fa-layer-group"></i> Semua Jenis Buku
            </a>
            <a href="index.php?cat=<?php echo urlencode('Buku Paket Siswa'); ?>" class="facet-pill <?php echo $cat === 'Buku Paket Siswa' ? 'border border-warning' : ''; ?>">
              <i class="fa fa-user-graduate"></i> Buku Paket / Pelajaran Siswa
            </a>
            <a href="index.php?cat=<?php echo urlencode('Buku Guru'); ?>" class="facet-pill <?php echo $cat === 'Buku Guru' ? 'border border-warning' : ''; ?>">
              <i class="fa fa-chalkboard-user"></i> Buku Guru
            </a>
            <a href="index.php?cat=<?php echo urlencode('Buku Non-Pelajaran'); ?>" class="facet-pill <?php echo $cat === 'Buku Non-Pelajaran' ? 'border border-warning' : ''; ?>">
              <i class="fa fa-book-open"></i> Buku Non-Pelajaran (Novel / Bacaan)
            </a>
            <a href="index.php?cat=<?php echo urlencode('Referensi'); ?>" class="facet-pill <?php echo $cat === 'Referensi' ? 'border border-warning' : ''; ?>">
              <i class="fa fa-bookmark"></i> Referensi & Kamus
            </a>
          </div>
        </div>

        <div class="col-lg-4 mt-4 mt-lg-0">
          <div class="p-3 rounded-4" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.15);">
            <div class="row text-center g-2">
              <div class="col-6 border-end border-light border-opacity-25">
                <div class="fs-3 fw-bold text-warning"><?php echo number_format($stats['total_archives']); ?></div>
                <div class="small text-white-50">Judul Buku</div>
              </div>
              <div class="col-6">
                <div class="fs-3 fw-bold text-info"><?php echo number_format($stats['total_exemplar']); ?></div>
                <div class="small text-white-50">Total Eksemplar</div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Header Daftar Buku -->
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="fw-bold mb-0">
        <?php echo ($q !== '' || $cat !== '') ? 'Hasil Pencarian (' . count($books) . ' Buku)' : 'Koleksi Buku Perpustakaan'; ?>
      </h5>
      <?php if ($cat !== ''): ?>
        <span class="badge bg-primary rounded-pill px-3 py-2"><?php echo esc($cat); ?></span>
      <?php endif; ?>
    </div>

    <!-- Grid Kartu Buku Visual & Ramah Pengguna -->
    <?php if (empty($books)): ?>
      <div class="card shadow-sm p-5 text-center">
        <div class="mb-2 text-muted"><i class="fa fa-book-open fa-3x opacity-50"></i></div>
        <h6 class="fw-bold">Buku yang dicari belum ditemukan</h6>
        <p class="small text-muted mb-3">Coba gunakan kata kunci lain atau tampilkan seluruh jenis buku.</p>
        <div>
          <a href="index.php" class="btn btn-sm btn-primary rounded-pill px-4">Tampilkan Semua Buku</a>
        </div>
      </div>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($books as $b): ?>
          <?php
            $totalBuku = max(1, (int)$b['total_count']);
            $stokAda   = max(0, (int)$b['available_stock']);
            $tersedia  = ($stokAda > 0 && $b['condition_status'] === 'Tersedia');

            // Normalisasi nama jenis buku agar ramah dilihat siswa/guru
            $rawCat = $b['category'] ?: 'Buku Paket Siswa';
            if ($rawCat === 'Buku Paket') $jenisBuku = 'Buku Paket Siswa';
            elseif ($rawCat === 'Fiksi' || $rawCat === 'Koleksi Umum') $jenisBuku = 'Buku Non-Pelajaran';
            else $jenisBuku = $rawCat;

            // Warna sampul visual berdasarkan jenis buku
            $coverGradient = 'linear-gradient(135deg, #2563eb, #1d4ed8)';
            $coverIcon     = 'fa-book';
            if ($jenisBuku === 'Buku Guru') {
                $coverGradient = 'linear-gradient(135deg, #0d9488, #0f766e)';
                $coverIcon     = 'fa-chalkboard-user';
            } elseif ($jenisBuku === 'Buku Non-Pelajaran') {
                $coverGradient = 'linear-gradient(135deg, #7c3aed, #5b21b6)';
                $coverIcon     = 'fa-feather-pointed';
            } elseif ($jenisBuku === 'Referensi') {
                $coverGradient = 'linear-gradient(135deg, #d97706, #b45309)';
                $coverIcon     = 'fa-book-atlas';
            }

            $hasImage = !empty($b['scan_image_path']) && file_exists(__DIR__ . '/' . $b['scan_image_path']);
          ?>
          <div class="col-md-6 col-lg-4">
            <div class="card book-showcase-card shadow-sm h-100 p-3">
              <div class="d-flex gap-3 h-100">
                <!-- Gambar / Sampul Buku -->
                <div class="book-cover-box text-white" style="background: <?php echo $coverGradient; ?>;">
                  <?php if ($hasImage): ?>
                    <img src="<?php echo esc($b['scan_image_path']); ?>" alt="Sampul" style="width:100%;height:100%;object-fit:cover;position:absolute;inset:0;">
                  <?php else: ?>
                    <i class="fa <?php echo $coverIcon; ?> fa-2x mb-2 opacity-75"></i>
                    <span style="font-size:0.62rem;line-height:1.15;font-weight:600;opacity:0.9;">
                      <?php echo esc(mb_strimwidth($b['title'], 0, 28, '...')); ?>
                    </span>
                  <?php endif; ?>
                </div>

                <!-- Informasi Inti Buku -->
                <div class="flex-grow-1 d-flex flex-column justify-content-between">
                  <div>
                    <div class="d-flex justify-content-between align-items-center gap-1 mb-1">
                      <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" style="font-size:0.7rem;">
                        <?php echo esc($jenisBuku); ?>
                      </span>
                      <?php if ($tersedia): ?>
                        <span class="badge bg-success rounded-pill" style="font-size:0.7rem;">
                          <i class="fa fa-check-circle me-1"></i> Tersedia
                        </span>
                      <?php else: ?>
                        <span class="badge bg-danger rounded-pill" style="font-size:0.7rem;">
                          <i class="fa fa-clock me-1"></i> Stok Habis
                        </span>
                      <?php endif; ?>
                    </div>

                    <h6 class="fw-bold mb-1" style="line-height:1.35;"><?php echo esc($b['title']); ?></h6>
                    <div class="small text-muted mb-2">
                      <?php echo esc($b['author'] && $b['author'] !== '-' ? $b['author'] : $b['publisher']); ?>
                      <?php echo $b['publish_year'] ? ' (' . esc($b['publish_year']) . ')' : ''; ?>
                    </div>
                  </div>

                  <!-- Kotak Ringkas Jumlah Buku & Stok -->
                  <div class="d-flex align-items-center justify-content-between p-2 rounded-3 border" style="background: rgba(148,163,184,0.08);">
                    <div class="text-center flex-fill border-end pe-2">
                      <div class="text-muted" style="font-size:0.68rem;">Jumlah Buku</div>
                      <div class="fw-bold small"><?php echo $totalBuku; ?> Eks</div>
                    </div>
                    <div class="text-center flex-fill ps-2">
                      <div class="text-muted" style="font-size:0.68rem;">Stok Tersedia</div>
                      <div class="fw-bold small <?php echo $tersedia ? 'text-success' : 'text-danger'; ?>">
                        <?php echo $stokAda; ?> Eks
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <footer class="py-3 px-4 border-top text-muted small mt-auto" style="background: var(--bg-card);">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        &copy; <?php echo date('Y'); ?> <strong><?php echo esc($schoolName); ?></strong> • Perpustakaan Sekolah Digital
      </div>
      <div>
        <span class="badge bg-secondary bg-opacity-10 text-secondary border">Cloud Vision OCR & Levenshtein Distance</span>
      </div>
    </div>
  </footer>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/animejs/3.2.1/anime.min.js"></script>
  <script>
    if (window.anime) {
      anime({
        targets: '.book-showcase-card',
        translateY: [18, 0],
        opacity: [0, 1],
        delay: anime.stagger(45),
        duration: 480,
        easing: 'easeOutQuad'
      });
    }
  </script>
</body>
</html>