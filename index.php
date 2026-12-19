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
        $where[] = "(category IN ('Buku Paket Siswa', 'Buku Paket', 'Buku Modul'))";
    } elseif ($cat === 'Buku Non-Pelajaran') {
        $where[] = "(category IN ('Buku Non-Pelajaran', 'Fiksi', 'Non-Fiksi', 'Koleksi Umum'))";
    } elseif ($cat === 'Referensi') {
        $where[] = "(category IN ('Referensi', 'Ensiklopedia'))";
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
  <title>Perpustakaan Aksara - <?php echo esc($schoolName); ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="assets/css/style.modern.css?v=<?php echo time(); ?>">
  <link rel="stylesheet" href="assets/css/motion.css?v=<?php echo @filemtime(__DIR__ . '/assets/css/motion.css') ?: 1; ?>">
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
          <div class="fw-bold lh-sm">PERPUSTAKAAN AKSARA</div>
          <small class="text-muted d-block" style="font-size:0.75rem;"><?php echo esc($schoolName); ?></small>
        </div>
      </a>

      <div class="d-flex align-items-center gap-3">
        <a href="#info-perpustakaan" class="btn btn-link btn-sm text-decoration-none d-none d-md-inline-block fw-semibold">
          <i class="fa fa-circle-info me-1"></i> Profil & Tata Tertib
        </a>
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
            <i class="fa fa-sign-in-alt me-1"></i> Login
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
                <div class="fs-3 fw-bold text-warning" data-roll="<?php echo (int)$stats['total_archives']; ?>"><?php echo number_format($stats['total_archives']); ?></div>
                <div class="small text-white-50">Judul Buku</div>
              </div>
              <div class="col-6">
                <div class="fs-3 fw-bold text-info" data-roll="<?php echo (int)$stats['total_exemplar']; ?>"><?php echo number_format($stats['total_exemplar']); ?></div>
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

            $hasImage = !empty($b['scan_image_path'])
                && str_contains($b['scan_image_path'], 'cover_')
                && file_exists(__DIR__ . '/' . $b['scan_image_path']);
          ?>
          <div class="col-md-6 col-lg-4" data-reveal>
            <div class="card book-showcase-card card-interactive shadow-sm h-100 p-3">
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

    <section id="info-perpustakaan" class="mt-5 pt-4 border-top">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h5 class="fw-bold mb-1"><i class="fa fa-landmark text-primary me-2"></i>Informasi Perpustakaan Aksara</h5>
          <p class="small text-muted mb-0">Struktur Organigram, Tata Tertib, Larangan, dan Sanksi Pelanggaran <?php echo esc($schoolName); ?></p>
        </div>
      </div>

      <div class="card shadow-sm border-0">
        <div class="card-header bg-transparent border-bottom px-3 pt-3 pb-0">
          <ul class="nav nav-tabs card-header-tabs" id="infoPerpusTab" role="tablist">
            <li class="nav-item" role="presentation">
              <button class="nav-link active fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabOrganigram" type="button" role="tab">
                <i class="fa fa-sitemap me-1"></i> Struktur Organigram
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabTataTertib" type="button" role="tab">
                <i class="fa fa-clipboard-list me-1"></i> Tata Tertib (11)
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabLarangan" type="button" role="tab">
                <i class="fa fa-ban me-1 text-danger"></i> Larangan (5)
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tabSanksi" type="button" role="tab">
                <i class="fa fa-scale-balanced me-1 text-warning"></i> Sanksi Pelanggaran
              </button>
            </li>
          </ul>
        </div>

        <div class="card-body p-4">
          <div class="tab-content">
            <div class="tab-pane fade show active" id="tabOrganigram" role="tabpanel">
              <div class="text-center mb-4">
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-2">
                  STRUKTUR ORGANIGRAM PERPUSTAKAAN AKSARA
                </span>
              </div>
              <div class="d-flex flex-column align-items-center">
                <div class="card border-primary shadow-sm text-center px-4 py-3" style="min-width: 280px; max-width: 340px;">
                  <div class="small text-uppercase fw-bold text-primary">Kepala Sekolah</div>
                  <div class="fw-bold mt-1">Wiwit Anggraini, S.Pd., MM.</div>
                  <small class="text-muted">NIP. 197805232003122007</small>
                </div>
                <div class="border-start border-2 border-primary" style="height: 24px;"></div>
                <div class="card border-info shadow-sm text-center px-4 py-3" style="min-width: 280px; max-width: 340px;">
                  <div class="small text-uppercase fw-bold text-info">Koordinator Perpustakaan</div>
                  <div class="fw-bold mt-1">Katharina Etyk Sumaryati, S.Pd., M.Pd.</div>
                  <small class="text-muted">NIP. 197205192008012002</small>
                </div>
                <div class="border-start border-2 border-info" style="height: 24px;"></div>
                <div class="card border-success shadow-sm text-center px-4 py-3" style="min-width: 280px; max-width: 340px;">
                  <div class="small text-uppercase fw-bold text-success">Pustakawan</div>
                  <div class="fw-bold mt-1">Winda Julianti</div>
                </div>
                <div class="border-start border-2 border-secondary" style="height: 20px;"></div>
                <div class="row g-3 justify-content-center w-100" style="max-width: 620px;">
                  <div class="col-sm-6">
                    <div class="card border shadow-sm text-center p-3 h-100">
                      <i class="fa fa-user-graduate text-primary fs-4 mb-1"></i>
                      <div class="fw-bold small">SISWA/SISWI</div>
                      <small class="text-muted"><?php echo esc($schoolName); ?></small>
                    </div>
                  </div>
                  <div class="col-sm-6">
                    <div class="card border shadow-sm text-center p-3 h-100">
                      <i class="fa fa-chalkboard-user text-success fs-4 mb-1"></i>
                      <div class="fw-bold small">GURU-GURU</div>
                      <small class="text-muted"><?php echo esc($schoolName); ?></small>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="tab-pane fade" id="tabTataTertib" role="tabpanel">
              <h6 class="fw-bold mb-3">Peraturan Tata Tertib Perpustakaan Aksara <?php echo esc($schoolName); ?></h6>
              <ol class="list-group list-group-numbered list-group-flush small">
                <li class="list-group-item bg-transparent">Siswa, Guru, Karyawan, serta pengunjung lain yang memasuki ruang perpustakaan diharapkan melapor kepada pengelola/petugas perpustakaan.</li>
                <li class="list-group-item bg-transparent">Selama berada di ruang perpustakaan harap menjaga kebersihan untuk mendapatkan kenyamanan bersama.</li>
                <li class="list-group-item bg-transparent">Selama berada di ruang perpustakaan harap menjaga kesopanan, ketertiban, dan ketenangan supaya tidak mengganggu orang lain yang sedang membaca/belajar.</li>
                <li class="list-group-item bg-transparent">Peminjam buku/bahan pustaka lainnya harus memperlihatkan kartu anggota perpustakaan.</li>
                <li class="list-group-item bg-transparent">Peminjam diperbolehkan mengambil sendiri buku-buku bahan pustaka yang akan dipinjam dan melaporkan kepada petugas perpustakaan.</li>
                <li class="list-group-item bg-transparent">Setelah membaca buku-buku dan bahan pustaka lainnya harus diletakkan kembali pada tempatnya semula.</li>
                <li class="list-group-item bg-transparent">Peminjam harus mengembalikan pinjaman buku/bahan pustaka lainnya sesuai waktu yang sudah ditetapkan oleh petugas perpustakaan.</li>
                <li class="list-group-item bg-transparent">Siswa-siswi diperbolehkan belajar di ruang perpustakaan setelah terlebih dahulu melapor kepada pengelola/petugas perpustakaan.</li>
                <li class="list-group-item bg-transparent">Anggota perpustakaan SMPN 3 Gunungsindur harus merawat buku-buku/bahan pustaka lainnya yang dipinjam supaya tidak rusak/kotor.</li>
                <li class="list-group-item bg-transparent">Buku-buku/bahan pustaka lainnya yang dipinjam kemudian hilang, harap segera melapor kepada petugas perpustakaan.</li>
                <li class="list-group-item bg-transparent">Pengunjung wajib mematuhi segala peraturan dan tata tertib perpustakaan.</li>
              </ol>
            </div>

            <div class="tab-pane fade" id="tabLarangan" role="tabpanel">
              <h6 class="fw-bold text-danger mb-3"><i class="fa fa-triangle-exclamation me-1"></i> Larangan yang Harus Diperhatikan</h6>
              <div class="row g-2">
                <?php
                  $laranganList = [
                    'Dilarang meminjam buku mempergunakan kartu anggota orang lain.',
                    'Dilarang memakai topi, jaket, serta membawa tas ke dalam ruang perpustakaan.',
                    'Dilarang membawa makanan/minuman serta benda lain yang tidak berhubungan dengan keperluan perpustakaan.',
                    'Dilarang makan, minum, merokok, atau hal-hal lain yang bisa menodai barang-barang di ruang perpustakaan.',
                    'Dilarang mencorat-coret, menggunting, atau merobek buku-buku/bahan pustaka lainnya.'
                  ];
                  foreach ($laranganList as $idx => $item):
                ?>
                  <div class="col-md-6">
                    <div class="d-flex align-items-start gap-2 p-3 rounded-3 border border-danger border-opacity-25 bg-danger bg-opacity-10 h-100 small">
                      <span class="badge bg-danger rounded-pill"><?php echo $idx + 1; ?></span>
                      <span><?php echo esc($item); ?></span>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="tab-pane fade" id="tabSanksi" role="tabpanel">
              <h6 class="fw-bold text-warning mb-3"><i class="fa fa-gavel me-1"></i> Sanksi Pelanggaran</h6>
              <div class="d-flex flex-column gap-2 small mb-4">
                <div class="p-3 rounded-3 border border-warning border-opacity-50 bg-warning bg-opacity-10">
                  <strong>1.</strong> Setiap pengunjung/peminjam yang tidak mematuhi ketentuan peraturan atau ketertiban perpustakaan SMPN 3 Gunungsindur akan dikenakan sanksi.
                </div>
                <div class="p-3 rounded-3 border border-warning border-opacity-50 bg-warning bg-opacity-10">
                  <strong>2.</strong> Buku-buku/bahan pustaka lainnya yang rusak akibat kelalaian peminjam maka harus dipertanggungjawabkan sesuai kebijakan dan ketentuan yang berlaku di perpustakaan.
                </div>
              </div>
              <div class="row text-center small text-muted pt-3 border-top">
                <div class="col-6">
                  <div>Mengetahui, Kepala Sekolah</div>
                  <div class="fw-bold text-body mt-2">Wiwit Anggraini, S.Pd., MM.</div>
                  <div>NIP. 197805232003122007</div>
                </div>
                <div class="col-6">
                  <div>Koordinator Perpustakaan</div>
                  <div class="fw-bold text-body mt-2">Katharina Etyk Sumaryati, S.Pd., M.Pd.</div>
                  <div>NIP. 197205192008012002</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  </main>

  <footer class="py-3 px-4 border-top text-muted small mt-auto" style="background: var(--bg-card);">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        &copy; <?php echo date('Y'); ?> <strong>Perpustakaan Aksara</strong> • <?php echo esc($schoolName); ?>
      </div>
      <div>
        <span>Sistem Informasi Perpustakaan Sekolah</span>
      </div>
    </div>
  </footer>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/motion.js?v=<?php echo @filemtime(__DIR__ . '/assets/js/motion.js') ?: 1; ?>"></script>
</body>
</html>