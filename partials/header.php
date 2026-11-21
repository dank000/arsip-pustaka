<?php
// partials/header.php
$pageTitle = $pageTitle ?? 'Digitalisasi Arsip Pustaka - SMPN 3 Gunungsindur';
$theme = get_setting('theme', 'light');
?>
<!doctype html>
<html lang="id" data-theme="<?php echo esc($theme); ?>" data-bs-theme="<?php echo esc($theme); ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?php echo esc($pageTitle); ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <!-- Parameter time() memaksa browser memuat ulang CSS secara instan -->
  <link rel="stylesheet" href="assets/css/style.modern.css?v=<?php echo time(); ?>">
</head>
<body class="app-layout <?php echo $theme === 'dark' ? 'dark' : ''; ?>">