<?php
// cetak_label.php - Cetak Label Punggung Buku Standar INLISLite
require_once __DIR__ . '/includes/init.php';
require_login();

$pdo = db();
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM archives WHERE id = ?");
    $stmt->execute([$id]);
    $books = $stmt->fetchAll();
} else {
    $books = $pdo->query("SELECT * FROM archives ORDER BY id DESC LIMIT 30")->fetchAll();
}

$schoolName = get_setting('school_name', 'SMP Negeri 3 Gunungsindur');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Cetak Label Punggung Buku - <?php echo esc($schoolName); ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background: #f8fafc; font-family: Arial, sans-serif; }
    .label-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 14px;
    }
    .spine-label {
      background: #fff;
      border: 2px solid #0f172a;
      border-radius: 6px;
      overflow: hidden;
      page-break-inside: avoid;
      text-align: center;
    }
    .spine-header {
      background: #1e3a8a;
      color: #fff;
      font-size: 10px;
      font-weight: bold;
      padding: 4px 6px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .spine-body { padding: 8px 6px; }
    .call-line { font-size: 15px; font-weight: 800; line-height: 1.25; color: #000; }
    .spine-footer {
      border-top: 1px dashed #94a3b8;
      padding: 4px 6px;
      font-size: 10px;
      background: #f1f5f9;
    }
    @media print {
      body { background: #fff; }
      .no-print { display: none !important; }
      .spine-header { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body class="p-4">
  <div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
      <div>
        <h5 class="fw-bold mb-0">Cetak Label Punggung Buku (Standar Perpustakaan)</h5>
        <small class="text-muted">Menampilkan <?php echo count($books); ?> label siap cetak untuk ditempel pada punggung buku fisik.</small>
      </div>
      <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-primary btn-sm px-3">🖨️ Cetak Sekarang</button>
        <button onclick="window.close()" class="btn btn-outline-secondary btn-sm">Tutup</button>
      </div>
    </div>

    <div class="label-grid">
      <?php foreach ($books as $b): ?>
        <?php
          $ddc = $b['dewey_no'] ?: '000';
          $cleanAuthor = preg_replace('/[^a-zA-Z]/', '', $b['author'] ?? '');
          $authorCode  = strtoupper(substr($cleanAuthor !== '' ? $cleanAuthor : 'PUS', 0, 3));
          $cleanTitle  = preg_replace('/[^a-zA-Z]/', '', $b['title'] ?? '');
          $titleCode   = strtolower(substr($cleanTitle !== '' ? $cleanTitle : 'a', 0, 1));
        ?>
        <div class="spine-label">
          <div class="spine-header">PERPUSTAKAAN <?php echo esc($schoolName); ?></div>
          <div class="spine-body">
            <?php if (!empty($b['call_number'])): ?>
              <?php foreach (preg_split('/[\s\r\n]+/', trim($b['call_number'])) as $line): ?>
                <div class="call-line"><?php echo esc($line); ?></div>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="call-line"><?php echo esc($ddc); ?></div>
              <div class="call-line"><?php echo esc($authorCode); ?></div>
              <div class="call-line"><?php echo esc($titleCode); ?></div>
            <?php endif; ?>
            <div class="small text-muted text-truncate mt-1" style="font-size:10px;"><?php echo esc($b['title']); ?></div>
          </div>
          <div class="spine-footer">
            <strong><?php echo esc($b['no_induk']); ?></strong> • <?php echo esc($b['archive_code']); ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</body>
</html>