<?php
require_once __DIR__ . '/includes/init.php';
http_response_code(404);
$theme = get_setting('theme', 'light');
$schoolName = get_setting('school_name', 'SMP Negeri 3 Gunungsindur');
?>
<!doctype html>
<html lang="id" data-theme="<?php echo esc($theme); ?>" data-bs-theme="<?php echo esc($theme); ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>404 - Halaman Tidak Ditemukan | <?php echo esc($schoolName); ?></title>
  <link rel="icon" type="image/png" href="/assets/img/logo.png">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100">
  <div class="text-center p-4" style="max-width: 460px;">
    <div class="display-1 fw-bold text-primary mb-2">404</div>
    <h4 class="fw-bold mb-2">Halaman Tidak Ditemukan</h4>
    <p class="text-muted small mb-4">
      Maaf, alamat halaman yang Anda tuju tidak tersedia atau telah dipindahkan di Sistem Arsip Pustaka <?php echo esc($schoolName); ?>.
    </p>
    <div class="d-flex justify-content-center gap-2">
      <a href="/index.php" class="btn btn-outline-primary btn-sm rounded-pill px-4">
        <i class="fa fa-book-open me-1"></i> Katalog Publik
      </a>
      <a href="/dashboard.php" class="btn btn-primary btn-sm rounded-pill px-4">
        <i class="fa fa-home me-1"></i> Dashboard
      </a>
    </div>
  </div>
</body>
</html>