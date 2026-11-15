<?php
// index.php - Portal Katalog Publik (OPAC) SMP Negeri 3 Gunungsindur
require_once __DIR__ . '/includes/init.php';

$pdo = db();
$q   = trim($_GET['q'] ?? '');
$ddc = trim($_GET['ddc'] ?? '');
$cat = trim($_GET['cat'] ?? '');

$where  = ["verification_status = 'Terverifikasi'"];
$params = [];

if ($q !== '') {
    $where[]  = "(title LIKE ? OR author LIKE ? OR publisher LIKE ? OR no_induk LIKE ? OR archive_code LIKE ? OR isbn LIKE ?)";
    $like     = "%$q%";
    array_push($params, $like, $like, $like, $like, $like, $like);
}

if ($ddc !== '') {
    $ddcPrefix = substr($ddc, 0, 1);
    $where[]   = "dewey_no LIKE ?";
    $params[]  = $ddcPrefix . '%';
}

if ($cat !== '') {
    $where[]  = "category = ?";
    $params[] = $cat;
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
<html lang="id" data-theme="<?php echo esc($theme); ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Katalog Perpustakaan Publik - <?php echo esc($schoolName); ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="assets/css/style.modern.css?v=<?php echo time(); ?>">
</head>
<body class="app-layout <?php echo $theme === 'dark' ? 'dark' : ''; ?> d-flex flex-column min-vh-100">

  <!-- Navbar Publik -->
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
          <div class="fw-bold lh-sm">KATALOG PUSTAKA DIGITAL</div>
          <small class="text-muted d-block" style="font-size:0.75rem;"><?php echo esc($schoolName); ?></small>
        </div>
      </a>

      <div class="d-flex align-items-center gap-2">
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
    <!-- Hero Pencarian OPAC -->
    <div class="europeana-hero mb-4 shadow-sm">
      <div class="row align-items-center">
        <div class="col-lg-8">
          <span class="badge bg-warning text-dark mb-2">
            <i class="fa fa-book-reader me-1"></i> OPAC • Online Public Access Catalog
          </span>
          <h2 class="fw-bold mb-2">Cari Koleksi Buku Perpustakaan</h2>
          <p class="text-white-50 mb-3">
            Telusuri katalog buku paket, fiksi, referensi, dan koleksi hasil digitalisasi buku induk perpustakaan <?php echo esc($schoolName); ?>.
          </p>

          <form action="index.php" method="get" class="d-flex gap-2 mb-3" style="max-width: 640px;">
            <input type="text" name="q" value="<?php echo esc($q); ?>" class="form-control form-control-lg" placeholder="Ketik judul buku, nama pengarang, penerbit, atau nomor induk...">
            <?php if ($ddc !== ''): ?>
              <input type="hidden" name="ddc" value="<?php echo esc($ddc); ?>">
            <?php endif; ?>
            <button type="submit" class="btn btn-info fw-semibold px-4 text-dark">
              <i class="fa fa-search me-1"></i> Cari
            </button>
            <?php if ($q !== '' || $ddc !== '' || $cat !== ''): ?>
              <a href="index.php" class="btn btn-outline-light d-flex align-items-center" title="Reset Filter">
                <i class="fa fa-times"></i>
              </a>
            <?php endif; ?>
          </form>

          <div class="d-flex flex-wrap gap-2">
            <span class="small text-white-50 me-1 align-self-center">Klasifikasi DDC:</span>
            <a href="index.php?ddc=000" class="facet-pill <?php echo $ddc === '000' ? 'border border-warning' : ''; ?>"><i class="fa fa-laptop-code"></i> 000 Umum & Komputer</a>
            <a href="index.php?ddc=200" class="facet-pill <?php echo $ddc === '200' ? 'border border-warning' : ''; ?>"><i class="fa fa-mosque"></i> 200 Agama</a>
            <a href="index.php?ddc=300" class="facet-pill <?php echo $ddc === '300' ? 'border border-warning' : ''; ?>"><i class="fa fa-users"></i> 300 Ilmu Sosial</a>
            <a href="index.php?ddc=400" class="facet-pill <?php echo $ddc === '400' ? 'border border-warning' : ''; ?>"><i class="fa fa-language"></i> 400 Bahasa</a>
            <a href="index.php?ddc=500" class="facet-pill <?php echo $ddc === '500' ? 'border border-warning' : ''; ?>"><i class="fa fa-atom"></i> 500 Sains & Matematika</a>
            <a href="index.php?ddc=800" class="facet-pill <?php echo $ddc === '800' ? 'border border-warning' : ''; ?>"><i class="fa fa-feather"></i> 800 Sastra</a>
            <a href="index.php?ddc=900" class="facet-pill <?php echo $ddc === '900' ? 'border border-warning' : ''; ?>"><i class="fa fa-landmark"></i> 900 Sejarah</a>
          </div>
        </div>

        <div class="col-lg-4 mt-4 mt-lg-0">
          <div class="p-3 rounded-4" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.15);">
            <div class="row text-center g-2">
              <div class="col-6 border-end border-light border-opacity-25">
                <div class="fs-3 fw-bold text-warning"><?php echo number_format($stats['total_archives']); ?></div>
                <div class="small text-white-50">Judul Koleksi</div>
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

    <!-- Bar Informasi Filter & Kategori -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
      <div>
        <h5 class="fw-bold mb-0">
          <?php if ($q !== '' || $ddc !== '' || $cat !== ''): ?>
            Hasil Pencarian Katalog (<?php echo count($books); ?> ditemukan)
          <?php else: ?>
            Koleksi Buku Terbaru
          <?php endif; ?>
        </h5>
      </div>
      <div class="d-flex flex-wrap gap-1">
        <?php
        $categories = ['Koleksi Umum', 'Buku Paket', 'Referensi', 'Fiksi'];
        foreach ($categories as $c):
          $activeCat = ($cat === $c) ? 'btn-primary' : 'btn-outline-secondary';
        ?>
          <a href="index.php?cat=<?php echo urlencode($c); ?>" class="btn btn-sm <?php echo $activeCat; ?> rounded-pill">
            <?php echo esc($c); ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Daftar Kartu Buku -->
    <?php if (empty($books)): ?>
      <div class="card shadow-sm p-5 text-center">
        <div class="mb-2 text-muted"><i class="fa fa-book-open fa-3x opacity-50"></i></div>
        <h6 class="fw-bold">Koleksi buku tidak ditemukan</h6>
        <p class="small text-muted mb-3">Coba gunakan kata kunci judul atau nama pengarang yang lain, atau reset filter pencarian.</p>
        <div>
          <a href="index.php" class="btn btn-sm btn-primary rounded-pill px-4">Tampilkan Semua Buku</a>
        </div>
      </div>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($books as $b): ?>
          <?php
            $tersedia = ((int)$b['available_stock'] > 0 && $b['condition_status'] === 'Tersedia');
            $badgeClass = $tersedia ? 'bg-success' : 'bg-secondary';
            $badgeText  = $tersedia ? 'Tersedia (' . (int)$b['available_stock'] . ')' : $b['condition_status'];
          ?>
          <div class="col-md-6 col-lg-4">
            <div class="card shadow-sm h-100 p-3 d-flex flex-column justify-content-between">
              <div>
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                  <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">
                    <?php echo esc($b['category'] ?: 'Koleksi Umum'); ?>
                  </span>
                  <span class="badge <?php echo $badgeClass; ?>">
                    <?php echo esc($badgeText); ?>
                  </span>
                </div>

                <h6 class="fw-bold mb-1"><?php echo esc($b['title']); ?></h6>
                <p class="small text-muted mb-2">
                  <i class="fa fa-user-pen me-1"></i> <?php echo esc($b['author'] ?: 'Tanpa Pengarang'); ?>
                </p>

                <div class="small text-muted border-top pt-2 mt-2">
                  <div class="row g-1">
                    <div class="col-6">
                      <strong>No. Induk:</strong> <?php echo esc($b['no_induk']); ?>
                    </div>
                    <div class="col-6">
                      <strong>DDC:</strong> <?php echo esc($b['dewey_no'] ?: '-'); ?>
                    </div>
                    <div class="col-12">
                      <strong>Penerbit:</strong> <?php echo esc($b['publisher'] ?: '-'); ?>
                      <?php echo $b['publish_year'] ? '(' . esc($b['publish_year']) . ')' : ''; ?>
                    </div>
                    <?php if (!empty($b['call_number'])): ?>
                    <div class="col-12">
                      <strong>No. Panggil:</strong> <code class="text-primary"><?php echo esc($b['call_number']); ?></code>
                    </div>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <div class="mt-3 pt-2 border-top d-flex justify-content-between align-items-center small text-muted">
                <span><i class="fa fa-fingerprint me-1"></i> <?php echo esc($b['archive_code']); ?></span>
                <?php if (!empty($b['isbn'])): ?>
                  <span>ISBN: <?php echo esc($b['isbn']); ?></span>
                <?php endif; ?>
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
        &copy; <?php echo date('Y'); ?> <strong><?php echo esc($schoolName); ?></strong> • Portal Katalog Perpustakaan Publik
      </div>
      <div>
        <span class="badge bg-secondary bg-opacity-10 text-secondary border">INLISLite & Europeana Standard</span>
      </div>
    </div>
  </footer>

</body>
</html>