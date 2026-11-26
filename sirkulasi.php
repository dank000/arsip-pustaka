<?php
// sirkulasi.php - Modul Sirkulasi Simpan-Pinjam + Auto-Fill Data Siswa/Guru TU
require_once __DIR__ . '/includes/init.php';
require_login();

$pdo = db();
$err = '';

$pdo->query("UPDATE loans SET status = 'Terlambat' WHERE status = 'Dipinjam' AND due_date < CURDATE()");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'borrow') {
    $archive_id    = (int)($_POST['archive_id'] ?? 0);
    $borrower_name = trim($_POST['borrower_name'] ?? '');
    $borrower_id   = trim($_POST['borrower_id'] ?? '');
    $borrower_role = ($_POST['borrower_role'] ?? 'Siswa') === 'Guru' ? 'Guru' : 'Siswa';
    $class_name    = trim($_POST['class_name'] ?? '');
    $loan_date     = $_POST['loan_date'] ?: date('Y-m-d');
    $due_date      = $_POST['due_date'] ?: date('Y-m-d', strtotime('+7 days'));
    $notes         = trim($_POST['notes'] ?? '');

    if ($archive_id <= 0 || $borrower_name === '') {
        $err = 'Pilih buku melalui kotak pencarian dan isi nama peminjam terlebih dahulu.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmtBook = $pdo->prepare("SELECT id, title, available_stock FROM archives WHERE id = ? FOR UPDATE");
            $stmtBook->execute([$archive_id]);
            $book = $stmtBook->fetch();

            if (!$book || (int)$book['available_stock'] <= 0) {
                throw new Exception('Stok buku ini sedang habis / dipinjam.');
            }

            $loan_code = generate_loan_code($pdo);
            $stmtIns = $pdo->prepare("
                INSERT INTO loans (loan_code, archive_id, borrower_name, borrower_id, borrower_role, class_name, loan_date, due_date, status, notes, served_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Dipinjam', ?, ?)
            ");
            $stmtIns->execute([
                $loan_code, $archive_id, $borrower_name, $borrower_id, $borrower_role,
                $class_name, $loan_date, $due_date, $notes, current_user()['id'] ?? null
            ]);

            $pdo->prepare("UPDATE archives SET available_stock = available_stock - 1 WHERE id = ?")->execute([$archive_id]);

            if ($borrower_id !== '') {
                $pdo->prepare("
                    INSERT INTO members (nis_nip, fullname, member_type, class_name)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE fullname = VALUES(fullname), class_name = VALUES(class_name)
                ")->execute([$borrower_id, $borrower_name, $borrower_role, $class_name]);
            }

            $pdo->commit();
            header('Location: sirkulasi.php?msg=borrowed');
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $err = $e->getMessage();
        }
    }
}

// 1. Proses Pengembalian Buku
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'return') {
    $loan_id = (int)($_POST['loan_id'] ?? 0);
    try {
        $pdo->beginTransaction();
        $stmtLoan = $pdo->prepare("SELECT * FROM loans WHERE id = ? FOR UPDATE");
        $stmtLoan->execute([$loan_id]);
        $loan = $stmtLoan->fetch();

        if ($loan && $loan['status'] !== 'Kembali') {
            $today = date('Y-m-d');
            $lateDays = strtotime($today) > strtotime($loan['due_date'])
                ? (int)floor((strtotime($today) - strtotime($loan['due_date'])) / 86400) : 0;
            $fine = $lateDays * 1000;

            $pdo->prepare("UPDATE loans SET status = 'Kembali', return_date = ?, fine_amount = ? WHERE id = ?")
                ->execute([$today, $fine, $loan_id]);
            $pdo->prepare("UPDATE archives SET available_stock = LEAST(total_count, available_stock + 1) WHERE id = ?")
                ->execute([$loan['archive_id']]);
        }
        $pdo->commit();
        header('Location: sirkulasi.php?msg=returned');
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e->getMessage();
    }
}

// 2. Proses Hapus Transaksi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $loan_id = (int)($_POST['loan_id'] ?? 0);
    $stmtLoan = $pdo->prepare("SELECT * FROM loans WHERE id = ?");
    $stmtLoan->execute([$loan_id]);
    $loan = $stmtLoan->fetch();
    if ($loan) {
        if ($loan['status'] !== 'Kembali') {
            $pdo->prepare("UPDATE archives SET available_stock = LEAST(total_count, available_stock + 1) WHERE id = ?")
                ->execute([$loan['archive_id']]);
        }
        $pdo->prepare("DELETE FROM loans WHERE id = ?")->execute([$loan_id]);
    }
    header('Location: sirkulasi.php?msg=deleted');
    exit;
}

// 3. Proses Tambah / Edit Anggota Manual
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_member') {
    $member_id = (int)($_POST['member_id'] ?? 0);
    $nis_nip   = trim($_POST['nis_nip'] ?? '');
    $nisn      = '-';
    $fullname  = trim($_POST['fullname'] ?? '');
    $type      = ($_POST['member_type'] ?? 'Siswa') === 'Guru' ? 'Guru' : 'Siswa';
    $class     = trim($_POST['class_name'] ?? '');

    if ($fullname === '') {
        $err = 'Nama lengkap anggota wajib diisi.';
    } else {
        if ($nis_nip === '' || $nis_nip === '-') {
            $prefix  = ($type === 'Guru') ? 'PEG-' : 'SIS-';
            $nis_nip = $prefix . strtoupper(substr(md5(strtolower($fullname . '|' . $class)), 0, 6));
        }
        try {
            if ($member_id > 0) {
                $pdo->prepare("UPDATE members SET nis_nip=?, nisn=?, fullname=?, member_type=?, class_name=? WHERE id=?")
                    ->execute([$nis_nip, $nisn, $fullname, $type, $class, $member_id]);
            } else {
                $pdo->prepare("INSERT INTO members (nis_nip, nisn, fullname, member_type, class_name) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE nisn=VALUES(nisn), fullname=VALUES(fullname), member_type=VALUES(member_type), class_name=VALUES(class_name)")
                    ->execute([$nis_nip, $nisn, $fullname, $type, $class]);
            }
            header('Location: sirkulasi.php?msg=member_saved');
            exit;
        } catch (Exception $e) {
            $err = 'Gagal menyimpan anggota (pastikan NIS/NIP tidak duplikat): ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_member') {
    $member_id = (int)($_POST['member_id'] ?? 0);
    if ($member_id > 0) {
        $pdo->prepare("DELETE FROM members WHERE id = ?")->execute([$member_id]);
    }
    header('Location: sirkulasi.php?msg=member_deleted');
    exit;
}


$statActive   = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'Dipinjam'")->fetchColumn();
$statOverdue  = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'Terlambat'")->fetchColumn();
$statReturned = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'Kembali'")->fetchColumn();
$membersList  = [];
try { $membersList = $pdo->query("SELECT * FROM members ORDER BY member_type, class_name, fullname ASC")->fetchAll(); } catch (Exception $e) {}
$totalMembers = count($membersList);

$filterStatus = trim($_GET['status'] ?? '');
$q            = trim($_GET['q'] ?? '');
$where        = ['1=1'];
$params       = [];

if ($filterStatus !== '' && in_array($filterStatus, ['Dipinjam', 'Terlambat', 'Kembali'], true)) {
    $where[]  = 'l.status = ?';
    $params[] = $filterStatus;
}
if ($q !== '') {
    $where[]  = '(l.loan_code LIKE ? OR l.borrower_name LIKE ? OR l.borrower_id LIKE ? OR a.title LIKE ? OR a.no_induk LIKE ?)';
    $like     = "%$q%";
    array_push($params, $like, $like, $like, $like, $like);
}

$stmtList = $pdo->prepare("
    SELECT l.*, a.title, a.no_induk
    FROM loans l
    JOIN archives a ON a.id = l.archive_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY l.id DESC
");
$stmtList->execute($params);
$loans = $stmtList->fetchAll();

$displayGroups = [];
$activeGroupIdx = [];
foreach ($loans as $l) {
    $isActive = ($l['status'] !== 'Kembali');
    if ($isActive) {
        $key = strtolower(trim($l['borrower_name'])) . '|' . strtolower(trim((string)$l['class_name']));
        if (isset($activeGroupIdx[$key])) {
            $displayGroups[$activeGroupIdx[$key]]['items'][] = $l;
        } else {
            $activeGroupIdx[$key] = count($displayGroups);
            $displayGroups[] = [
                'is_active_group' => true,
                'borrower_name'   => $l['borrower_name'],
                'borrower_role'   => $l['borrower_role'],
                'class_name'      => $l['class_name'],
                'borrower_id'     => $l['borrower_id'],
                'items'           => [$l]
            ];
        }
    } else {
        $displayGroups[] = [
            'is_active_group' => false,
            'borrower_name'   => $l['borrower_name'],
            'borrower_role'   => $l['borrower_role'],
            'class_name'      => $l['class_name'],
            'borrower_id'     => $l['borrower_id'],
            'items'           => [$l]
        ];
    }
}

// Jika diarahkan dari tombol Pinjam di arsip_buku.php (?book_id=X)
$preselectedBook = null;
if (!empty($_GET['book_id'])) {
    $stmtPre = $pdo->prepare("SELECT id, no_induk, title, available_stock FROM archives WHERE id = ?");
    $stmtPre->execute([(int)$_GET['book_id']]);
    $preselectedBook = $stmtPre->fetch();
}

$pageTitle = 'Sirkulasi Peminjaman Buku - SMPN 3 Gunungsindur';
$active = 'sirkulasi';
include __DIR__ . '/partials/header.php';
include __DIR__ . '/partials/sidebar.php';
?>

<div class="main-content">
  <nav class="top-navbar d-flex justify-content-between align-items-center">
    <div>
      <span class="fw-semibold">Sirkulasi Simpan-Pinjam Pustaka</span>
      <span class="text-muted small ms-2 d-none d-md-inline">| Terintegrasi Database Siswa & Guru</span>
    </div>
    <div class="d-flex align-items-center gap-2">
      <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalDataAnggotaTU">
        <i class="fa fa-users me-1"></i> Database Anggota (<?php echo number_format($totalMembers); ?>)
      </button>
      <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalPinjamBaru">
        <i class="fa fa-plus-circle me-1"></i> Transaksi Pinjam Baru
      </button>
    </div>
  </nav>

  <div class="container-fluid py-4 px-4">
    <?php if (isset($_GET['msg'])): ?>
      <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
        <i class="fa fa-check-circle me-1"></i>
        <?php
          if ($_GET['msg'] === 'borrowed') echo 'Transaksi peminjaman berhasil disimpan & stok buku otomatis dikurangi.';
          elseif ($_GET['msg'] === 'returned') echo 'Buku telah dikembalikan & stok tersedia otomatis diperbarui.';
          elseif ($_GET['msg'] === 'deleted') echo 'Data riwayat sirkulasi berhasil dihapus.';
          elseif ($_GET['msg'] === 'member_imported') echo 'Berhasil mengimpor ' . (int)($_GET['count'] ?? 0) . ' data ke Database Anggota!';
          elseif ($_GET['msg'] === 'member_saved') echo 'Data anggota berhasil disimpan ke Database Anggota.';
          elseif ($_GET['msg'] === 'member_deleted') echo 'Data anggota berhasil dihapus dari Database Anggota.';
          elseif ($_GET['msg'] === 'promoted') echo 'Berhasil memperbarui kelas untuk ' . (int)($_GET['count'] ?? 0) . ' siswa. Riwayat peminjaman kelas lama tetap terjaga.';
          elseif ($_GET['msg'] === 'promote_err') echo 'Gagal memproses file Excel kenaikan kelas. Pastikan format sesuai template.';
        ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

    <?php if ($err !== ''): ?>
      <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
        <i class="fa fa-exclamation-triangle me-1"></i> <?php echo esc($err); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

    <!-- 4 Kartu Ringkasan -->
    <div class="row g-3 mb-4">
      <div class="col-md-3">
        <div class="card shadow-sm p-3">
          <i class="fa fa-book-open-reader card-stat-icon text-primary"></i>
          <h6 class="text-muted small mb-1">Sedang Dipinjam</h6>
          <h3 class="fw-bold mb-0"><?php echo number_format($statActive); ?></h3>
          <small class="text-primary">Transaksi aktif berjalan</small>
        </div>
      </div>
      <div class="col-md-3">
        <div class="card shadow-sm p-3">
          <i class="fa fa-clock card-stat-icon text-danger"></i>
          <h6 class="text-muted small mb-1">Melewati Jatuh Tempo</h6>
          <h3 class="fw-bold mb-0 text-danger"><?php echo number_format($statOverdue); ?></h3>
          <small class="text-muted">Perlu penagihan pengembalian</small>
        </div>
      </div>
      <div class="col-md-3">
        <div class="card shadow-sm p-3">
          <i class="fa fa-check-double card-stat-icon text-success"></i>
          <h6 class="text-muted small mb-1">Telah Dikembalikan</h6>
          <h3 class="fw-bold mb-0 text-success"><?php echo number_format($statReturned); ?></h3>
          <small class="text-muted">Total sirkulasi selesai</small>
        </div>
      </div>
      <div class="col-md-3">
        <div class="card shadow-sm p-3">
          <i class="fa fa-id-card card-stat-icon text-info"></i>
          <h6 class="text-muted small mb-1">Database Anggota</h6>
          <h3 class="fw-bold mb-0"><?php echo number_format($totalMembers); ?></h3>
          <small class="text-muted">Siswa & Guru terdaftar</small>
        </div>
      </div>
    </div>

    <!-- Filter & Pencarian -->
    <div class="card shadow-sm p-3 mb-4">
      <form method="get" class="row g-2 align-items-center">
        <div class="col-md-6">
          <input type="text" name="q" value="<?php echo esc($q); ?>" class="form-control" placeholder="Cari kode pinjam, nama siswa/guru, NIS/NIP, atau judul buku...">
        </div>
        <div class="col-md-3">
          <select name="status" class="form-select">
            <option value="">-- Semua Status Sirkulasi --</option>
            <option value="Dipinjam" <?php echo $filterStatus === 'Dipinjam' ? 'selected' : ''; ?>>Sedang Dipinjam</option>
            <option value="Terlambat" <?php echo $filterStatus === 'Terlambat' ? 'selected' : ''; ?>>Terlambat</option>
            <option value="Kembali" <?php echo $filterStatus === 'Kembali' ? 'selected' : ''; ?>>Sudah Dikembalikan</option>
          </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-primary w-100"><i class="fa fa-filter me-1"></i> Terapkan</button>
          <?php if ($q !== '' || $filterStatus !== ''): ?>
            <a href="sirkulasi.php" class="btn btn-outline-secondary">Reset</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <div class="card shadow-sm p-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h5 class="fw-bold mb-0"><i class="fa fa-list-check text-primary me-2"></i> Riwayat Peminjaman & Pengembalian</h5>
        <div class="d-flex align-items-center gap-2">
          <a href="ajax_excel_handler.php?action=export_unreturned_xlsx" class="btn btn-outline-danger btn-sm rounded-pill px-3">
            <i class="fa fa-file-excel me-1"></i> Download Belum Kembali (.xlsx)
          </a>
          <span class="badge bg-secondary"><?php echo count($loans); ?> Transaksi</span>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th style="width: 24%;">Peminjam</th>
              <th>Rincian Buku & Riwayat Pinjaman (Terbaru di Atas)</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($displayGroups)): ?>
              <tr>
                <td colspan="2" class="text-center text-muted py-4">
                  Belum ada data transaksi peminjaman buku. Klik <strong>Transaksi Pinjam Baru</strong> di kanan atas untuk memulai.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($displayGroups as $grp): ?>
                <?php $activeCount = count($grp['items']); ?>
                <tr>
                  <td class="align-top">
                    <div class="fw-bold"><?php echo esc($grp['borrower_name']); ?></div>
                    <small class="text-muted d-block">
                      <?php echo esc($grp['borrower_role']); ?>
                      <?php echo $grp['class_name'] ? ' • ' . esc($grp['class_name']) : ''; ?>
                      <?php echo $grp['borrower_id'] ? ' (' . esc($grp['borrower_id']) . ')' : ''; ?>
                    </small>
                    <?php if ($grp['is_active_group'] && $activeCount > 1): ?>
                      <span class="badge bg-warning text-dark mt-1">
                        <i class="fa fa-layer-group me-1"></i> <?php echo $activeCount; ?> Buku Belum Kembali
                      </span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="d-flex flex-column gap-2">
                      <?php foreach ($grp['items'] as $idx => $l): ?>
                        <?php
                          $badge = 'bg-primary';
                          if ($l['status'] === 'Terlambat') $badge = 'bg-danger';
                          elseif ($l['status'] === 'Kembali') $badge = 'bg-success';
                        ?>
                        <div class="d-flex flex-nowrap justify-content-between align-items-start gap-3 <?php echo $idx > 0 ? 'pt-2 border-top' : ''; ?>">
                          <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                              <code class="small flex-shrink-0"><?php echo esc($l['loan_code']); ?></code>
                              <span class="badge rounded-pill <?php echo $badge; ?> flex-shrink-0"><?php echo esc($l['status']); ?></span>
                            </div>
                            <div class="fw-semibold text-break" style="line-height: 1.35;"><?php echo esc($l['title']); ?></div>
                            <small class="text-muted d-block mt-1">
                              No. Induk: <?php echo esc($l['no_induk']); ?>
                              • Pinjam: <?php echo date('d/m/Y', strtotime($l['loan_date'])); ?>
                              • Batas: <strong><?php echo date('d/m/Y', strtotime($l['due_date'])); ?></strong>
                              <?php if ($l['return_date']): ?>
                                • Kembali: <?php echo date('d/m/Y', strtotime($l['return_date'])); ?>
                                <?php if ((int)$l['fine_amount'] > 0): ?>
                                  <span class="text-danger fw-semibold">(Denda: Rp <?php echo number_format((int)$l['fine_amount'], 0, ',', '.'); ?>)</span>
                                <?php endif; ?>
                              <?php endif; ?>
                            </small>
                          </div>
                          <div class="action-btn-group flex-shrink-0 pt-1">
                            <?php if ($l['status'] !== 'Kembali'): ?>
                              <button type="button" class="btn btn-success btn-sm btn-confirm-loan"
                                      title="Kembalikan Buku"
                                      data-action="return"
                                      data-id="<?php echo (int)$l['id']; ?>"
                                      data-code="<?php echo esc($l['loan_code']); ?>"
                                      data-borrower="<?php echo esc($l['borrower_name']); ?>"
                                      data-title="<?php echo esc($l['title']); ?>"
                                      data-status="<?php echo esc($l['status']); ?>">
                                <i class="fa fa-check me-1"></i> Selesai
                              </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline-danger btn-sm btn-confirm-loan"
                                    title="Hapus Transaksi"
                                    data-action="delete"
                                    data-id="<?php echo (int)$l['id']; ?>"
                                    data-code="<?php echo esc($l['loan_code']); ?>"
                                    data-borrower="<?php echo esc($l['borrower_name']); ?>"
                                    data-title="<?php echo esc($l['title']); ?>"
                                    data-status="<?php echo esc($l['status']); ?>">
                              <i class="fa fa-trash"></i>
                            </button>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

<!-- Modal Tambah Transaksi Peminjaman (Dengan Live-Search Buku & Auto-Fill Siswa/Guru) -->
<div class="modal fade" id="modalPinjamBaru" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="post" class="modal-content">
      <input type="hidden" name="action" value="borrow">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="fa fa-hand-holding-hand text-primary me-2"></i> Catat Peminjaman Buku Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12 position-relative">
            <label class="form-label fw-semibold">
              1. Cari / Scan Barcode ISBN Buku <span class="text-muted fw-normal small">(Judul, No. Induk, atau tembak barcode ISBN)</span>
            </label>
            <div class="input-group">
              <span class="input-group-text"><i class="fa fa-barcode"></i></span>
              <input type="text" id="bookSearchInput" class="form-control" autocomplete="off"
                     placeholder="Ketik judul / No. Induk / scan barcode ISBN lalu Enter..."
                     value="<?php echo $preselectedBook ? esc('[' . $preselectedBook['no_induk'] . '] ' . $preselectedBook['title']) : ''; ?>" required>
              <label for="isbnPhotoInput" class="btn btn-outline-primary mb-0" id="btnPhotoIsbn" title="Foto / Upload Gambar Barcode ISBN">
                <i class="fa fa-camera me-1"></i> Foto ISBN
              </label>
              <input type="file" id="isbnPhotoInput" accept="image/*" capture="environment" class="d-none">
              <button type="button" class="btn btn-outline-secondary" id="clearBookBtn" title="Ganti Buku"><i class="fa fa-times"></i></button>
            </div>
            <div id="isbnScanStatus" class="small mt-1 d-none"></div>
            <input type="hidden" name="archive_id" id="selectedArchiveId" value="<?php echo $preselectedBook ? (int)$preselectedBook['id'] : ''; ?>">
            <div id="bookSearchResults" class="search-Result-box"></div>
          </div>

          <!-- 2. Pencarian Cepat Auto-Fill Siswa / Guru dari Wadah TU -->
          <div class="col-12 position-relative">
            <label class="form-label fw-semibold text-info">
              <i class="fa fa-bolt me-1"></i> 2. Cari Cepat Anggota (Auto-Fill Database Anggota)
            </label>
            <input type="text" id="memberSearchInput" class="form-control" autocomplete="off"
                   placeholder="Ketik Nama Siswa/Guru, NIS, NISN, atau Kelas (data di bawah akan terisi otomatis)...">
            <div id="memberSearchResults" class="search-Result-box"></div>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold small">Nama Lengkap Peminjam</label>
            <input type="text" name="borrower_name" id="inputBorrowerName" class="form-control" placeholder="Terisi otomatis / ketik manual" required>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold small">NIS / NISN / NIP</label>
            <input type="text" name="borrower_id" id="inputBorrowerId" class="form-control" placeholder="Nomor Induk Siswa / NIP">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold small">Kategori Peminjam</label>
            <select name="borrower_role" id="inputBorrowerRole" class="form-select">
              <option value="Siswa">Siswa</option>
              <option value="Guru">Guru / Staf TU</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold small">Kelas / Jabatan</label>
            <input type="text" name="class_name" id="inputClassName" class="form-control" placeholder="Contoh: 8.3 / Guru Bahasa Sunda">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold small">Tanggal Pinjam</label>
            <input type="date" name="loan_date" value="<?php echo date('Y-m-d'); ?>" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold small">Batas Tanggal Kembali</label>
            <input type="date" name="due_date" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" class="form-control" required>
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold small">Catatan Peminjaman (Opsional)</label>
            <input type="text" name="notes" class="form-control" placeholder="Contoh: Dipinjam untuk referensi pelajaran">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary px-4"><i class="fa fa-save me-1"></i> Simpan Peminjaman</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Kelola Database Anggota (Manual CRUD + Import Excel) -->
<div class="modal fade" id="modalDataAnggotaTU" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="fa fa-users-rectangle text-success me-2"></i> Database Anggota (Siswa & Guru)</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <ul class="nav nav-tabs mb-3" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active small fw-semibold" data-bs-toggle="tab" data-bs-target="#tabAnggotaManual" type="button">
              <i class="fa fa-user-pen me-1"></i> Kelola & Edit Manual (<?php echo $totalMembers; ?>)
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link small fw-semibold" data-bs-toggle="tab" data-bs-target="#tabAnggotaExcel" type="button">
              <i class="fa fa-file-excel me-1"></i> Import Massal (.xlsx)
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link small fw-semibold" data-bs-toggle="tab" data-bs-target="#tabKenaikanKelas" type="button">
              <i class="fa fa-arrow-up-right-dots me-1 text-primary"></i> Kenaikan Kelas
            </button>
          </li>
        </ul>

        <div class="tab-content">
          <!-- TAB 1: TAMBAH / EDIT / HAPUS MANUAL -->
          <div class="tab-pane fade show active" id="tabAnggotaManual">
            <form method="post" id="formKelolaAnggota" class="border rounded p-3 mb-3">
              <input type="hidden" name="action" value="save_member">
              <input type="hidden" name="member_id" id="m_id" value="0">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <strong class="small text-primary" id="m_formTitle"><i class="fa fa-user-plus me-1"></i> Tambah Anggota Baru</strong>
                <button type="button" class="btn btn-link btn-sm text-muted p-0 d-none" id="m_resetBtn">Batal Edit</button>
              </div>
              <div class="row g-2 align-items-center">
                <div class="col-md-4">
                  <input type="text" name="fullname" id="m_fullname" class="form-control form-control-sm" placeholder="Nama Lengkap (Wajib)" required>
                </div>
                <div class="col-md-3">
                  <input type="text" name="nis_nip" id="m_nis_nip" class="form-control form-control-sm" placeholder="NIS / NISN / NIP (Opsional)">
                </div>
                <div class="col-md-2">
                  <select name="member_type" id="m_type" class="form-select form-select-sm">
                    <option value="Siswa">Siswa</option>
                    <option value="Guru">Guru</option>
                  </select>
                </div>
                <div class="col-md-3">
                  <input type="text" name="class_name" id="m_class" class="form-control form-control-sm" placeholder="Kelas / Jabatan">
                </div>
                <div class="col-12 d-flex justify-content-end">
                  <button type="submit" class="btn btn-primary btn-sm px-3" id="m_submitBtn"><i class="fa fa-save me-1"></i> Simpan Anggota</button>
                </div>
              </div>
            </form>

            <input type="text" id="filterAnggotaModal" class="form-control form-control-sm mb-2" placeholder="Cari nama, NIS/NIP, atau kelas di daftar anggota...">

            <div class="table-responsive border rounded" style="max-height: 260px; overflow-y: auto;">
              <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light sticky-top">
                  <tr>
                    <th>NIS / NIP / Kode</th>
                    <th>Nama Lengkap</th>
                    <th>Kategori</th>
                    <th>Kelas / Jabatan</th>
                    <th class="text-center" style="width: 90px;">Aksi</th>
                  </tr>
                </thead>
                <tbody id="tbodyDaftarAnggota">
                  <?php if (empty($membersList)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">Belum ada data anggota.</td></tr>
                  <?php else: ?>
                    <?php foreach ($membersList as $m): ?>
                      <tr>
                        <td><code><?php echo esc($m['nis_nip']); ?></code></td>
                        <td class="fw-semibold"><?php echo esc($m['fullname']); ?></td>
                        <td><span class="badge <?php echo $m['member_type'] === 'Guru' ? 'bg-info text-dark' : 'bg-secondary'; ?>"><?php echo esc($m['member_type']); ?></span></td>
                        <td><?php echo esc($m['class_name']); ?></td>
                        <td class="text-center text-nowrap">
                          <a href="cetak_kartu.php?member_id=<?php echo (int)$m['id']; ?>" target="_blank" class="btn btn-outline-info btn-sm py-0 px-2" title="Cetak Kartu Anggota">
                            <i class="fa fa-id-card"></i>
                          </a>
                          <button type="button" class="btn btn-outline-warning btn-sm py-0 px-2 btn-edit-member"
                                  data-id="<?php echo (int)$m['id']; ?>"
                                  data-nis="<?php echo esc($m['nis_nip']); ?>"
                                  data-nisn="<?php echo esc($m['nisn']); ?>"
                                  data-name="<?php echo esc($m['fullname']); ?>"
                                  data-type="<?php echo esc($m['member_type']); ?>"
                                  data-class="<?php echo esc($m['class_name']); ?>"
                                  title="Edit Anggota"><i class="fa fa-pen"></i></button>
                          <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-delete-member"
                                  data-id="<?php echo (int)$m['id']; ?>"
                                  data-nis="<?php echo esc($m['nis_nip']); ?>"
                                  data-name="<?php echo esc($m['fullname']); ?>"
                                  data-class="<?php echo esc($m['class_name'] ?: $m['member_type']); ?>"
                                  title="Hapus Anggota"><i class="fa fa-trash"></i></button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <!-- TAB 2: IMPORT MASSAL EXCEL -->
          <div class="tab-pane fade" id="tabAnggotaExcel">
            <form method="post" action="ajax_excel_handler.php" enctype="multipart/form-data">
              <input type="hidden" name="action" value="import_members_xlsx">
              <p class="small text-muted mb-3">
                Unggah file Excel (<code>.xlsx</code>) untuk memasukkan banyak data siswa/guru sekaligus ke Database Anggota.
              </p>
              <div class="d-grid mb-3">
                <a href="ajax_excel_handler.php?action=export_members_xlsx" class="btn btn-outline-primary btn-sm">
                  <i class="fa fa-download me-1"></i> Download Template Input Anggota (.xlsx)
                </a>
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Upload File Excel Data Anggota (.xlsx)</label>
                <input type="file" name="member_excel" accept=".xlsx,.xls" class="form-control form-control-sm" required>
              </div>
              <div class="text-end">
                <button type="submit" class="btn btn-success btn-sm px-3"><i class="fa fa-upload me-1"></i> Import Excel</button>
              </div>
            </form>
          </div>

          <div class="tab-pane fade" id="tabKenaikanKelas">
            <form method="post" action="ajax_excel_handler.php" enctype="multipart/form-data" class="border rounded p-3">
              <input type="hidden" name="action" value="import_promotion_xlsx">
              <h6 class="fw-bold small mb-1"><i class="fa fa-file-excel text-success me-1"></i> Sinkronisasi Kenaikan / Perpindahan Kelas via Excel</h6>
              <p class="small text-muted mb-2">
                Cocokkan berdasarkan <strong>Nama Lengkap</strong> siswa agar langsung berpindah ke kelas barunya (termasuk jika rombel diacak ulang).
              </p>
              <div class="d-grid mb-2">
                <a href="ajax_excel_handler.php?action=export_promotion_template_xlsx" class="btn btn-outline-primary btn-sm">
                  <i class="fa fa-download me-1"></i> Download Template Kenaikan Kelas (.xlsx)
                </a>
              </div>
              <div class="mb-2">
                <input type="file" name="promotion_excel" accept=".xlsx,.xls" class="form-control form-control-sm" required>
              </div>
              <div class="text-end">
                <button type="submit" class="btn btn-primary btn-sm px-3"><i class="fa fa-sync me-1"></i> Sinkronkan Kelas Baru</button>
              </div>
            </form>
          </div>
        </div>
      </div>
      <div class="modal-footer py-2">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal Konfirmasi Pengembalian / Hapus Transaksi -->
<div class="modal fade" id="modalKonfirmasiSirkulasi" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <form method="post" class="modal-content border-0 shadow">
      <input type="hidden" name="action" id="confirmActionInput" value="">
      <input type="hidden" name="loan_id" id="confirmLoanIdInput" value="">
      <input type="hidden" name="member_id" id="confirmMemberIdInput" value="">
      <div class="modal-body text-center p-4">
        <div id="confirmIconWrap" class="mb-3"></div>
        <h6 class="fw-bold mb-2" id="confirmModalTitle">Konfirmasi</h6>
        <p class="small text-muted mb-3" id="confirmModalDesc"></p>
        <div class="border rounded p-2 mb-3 text-start small">
          <div class="text-truncate"><strong>Kode:</strong> <span id="confirmLoanCode"></span></div>
          <div class="text-truncate"><strong>Peminjam:</strong> <span id="confirmBorrower"></span></div>
          <div class="text-truncate"><strong>Buku:</strong> <span id="confirmBookTitle"></span></div>
        </div>
        <div class="d-flex justify-content-center gap-2">
          <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-sm px-3 fw-semibold" id="confirmSubmitBtn">Ya, Lanjutkan</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  // 1. Live Search Buku
  const bookInput = document.getElementById('bookSearchInput');
  const bookBox   = document.getElementById('bookSearchResults');
  const bookIdEl  = document.getElementById('selectedArchiveId');
  const clearBtn  = document.getElementById('clearBookBtn');

  function fetchBooks(query) {
    fetch('ajax_excel_handler.php?action=search_books&q=' + encodeURIComponent(query))
      .then(r => r.json())
      .then(list => {
        bookBox.innerHTML = '';
        if (!list.length) {
          bookBox.innerHTML = '<div class="p-2 small text-muted text-center">Buku tidak ditemukan / stok sedang dipinjam semua.</div>';
        } else {
          list.forEach(b => {
            const div = document.createElement('div');
            div.className = 'search-result-item';
            div.innerHTML = `
              <div class="d-flex justify-content-between align-items-center">
                <strong class="small">${b.title}</strong>
                <span class="badge bg-success">Stok: ${b.available_stock}/${b.total_count}</span>
              </div>
              <small class="text-muted">No. Induk: ${b.no_induk} • ${b.category || 'Koleksi Umum'}</small>
            `;
            div.addEventListener('click', function () {
              bookIdEl.value = b.id;
              bookInput.value = `[${b.no_induk}] ${b.title} (Stok: ${b.available_stock})`;
              bookBox.style.display = 'none';
            });
            bookBox.appendChild(div);
          });
        }
        bookBox.style.display = 'block';
      });
  }

  bookInput.addEventListener('focus', () => fetchBooks(bookInput.value.replace(/^\[.*?\]\s*/, '')));
  bookInput.addEventListener('input', () => {
    bookIdEl.value = '';
    fetchBooks(bookInput.value);
  });
  clearBtn.addEventListener('click', () => {
    bookInput.value = '';
    bookIdEl.value = '';
    bookInput.focus();
  });

  // 2. Live Search & Auto-Fill Siswa/Guru dari Database TU
  const memInput = document.getElementById('memberSearchInput');
  const memBox   = document.getElementById('memberSearchResults');

  function fetchMembers(query) {
    fetch('ajax_excel_handler.php?action=search_members&q=' + encodeURIComponent(query))
      .then(r => r.json())
      .then(list => {
        memBox.innerHTML = '';
        if (!list.length) {
          memBox.innerHTML = '<div class="p-2 small text-muted text-center">Tidak ditemukan di database TU. Silakan isi langsung di bawah (otomatis tersimpan).</div>';
        } else {
          list.forEach(m => {
            const div = document.createElement('div');
            div.className = 'search-result-item';
            div.innerHTML = `
              <div class="d-flex justify-content-between">
                <strong class="small">${m.fullname}</strong>
                <span class="badge bg-info text-dark">${m.class_name}</span>
              </div>
              <small class="text-muted">NIS/NIP: ${m.nis_nip} ${m.nisn && m.nisn !== '-' ? '• NISN: ' + m.nisn : ''} (${m.member_type})</small>
            `;
            div.addEventListener('click', function () {
              document.getElementById('inputBorrowerName').value = m.fullname;
              document.getElementById('inputBorrowerId').value   = m.nis_nip;
              document.getElementById('inputBorrowerRole').value = m.member_type;
              document.getElementById('inputClassName').value    = m.class_name;
              memInput.value = `${m.fullname} (${m.class_name})`;
              memBox.style.display = 'none';
            });
            memBox.appendChild(div);
          });
        }
        memBox.style.display = 'block';
      });
  }

  memInput.addEventListener('focus', () => fetchMembers(memInput.value));
  memInput.addEventListener('input', () => fetchMembers(memInput.value));

  document.addEventListener('click', function (e) {
    if (!bookInput.contains(e.target) && !bookBox.contains(e.target)) bookBox.style.display = 'none';
    if (!memInput.contains(e.target) && !memBox.contains(e.target)) memBox.style.display = 'none';
  });

  // 3. Modal Konfirmasi Pengembalian & Hapus
  const confirmModalEl = document.getElementById('modalKonfirmasiSirkulasi');
  const confirmModal   = new bootstrap.Modal(confirmModalEl);

  document.querySelectorAll('.btn-confirm-loan').forEach(btn => {
    btn.addEventListener('click', function () {
      const action   = this.dataset.action;
      const isReturn = action === 'return';

      document.getElementById('confirmActionInput').value = action;
      document.getElementById('confirmLoanIdInput').value = this.dataset.id;
      document.getElementById('confirmLoanCode').textContent = this.dataset.code;
      document.getElementById('confirmBorrower').textContent = this.dataset.borrower;
      document.getElementById('confirmBookTitle').textContent = this.dataset.title;

      const iconWrap  = document.getElementById('confirmIconWrap');
      const titleEl   = document.getElementById('confirmModalTitle');
      const descEl    = document.getElementById('confirmModalDesc');
      const submitBtn = document.getElementById('confirmSubmitBtn');

      if (isReturn) {
        iconWrap.innerHTML = '<i class="fa fa-circle-check fa-3x text-success"></i>';
        titleEl.textContent = 'Konfirmasi Pengembalian';
        descEl.textContent  = this.dataset.status === 'Terlambat'
          ? 'Buku melewati jatuh tempo. Denda keterlambatan akan dihitung otomatis & stok dikembalikan.'
          : 'Pastikan buku fisik sudah diterima. Stok buku akan otomatis bertambah.';
        submitBtn.className = 'btn btn-success btn-sm px-3 fw-semibold';
        submitBtn.innerHTML = '<i class="fa fa-check me-1"></i> Ya, Kembalikan';
      } else {
        iconWrap.innerHTML = '<i class="fa fa-triangle-exclamation fa-3x text-danger"></i>';
        titleEl.textContent = 'Hapus Transaksi?';
        descEl.textContent  = 'Catatan transaksi ini akan dihapus permanen. Jika masih dipinjam, stok akan dipulihkan.';
        submitBtn.className = 'btn btn-danger btn-sm px-3 fw-semibold';
        submitBtn.innerHTML = '<i class="fa fa-trash me-1"></i> Ya, Hapus';
      }

      confirmModal.show();
    });
  });

  // 4. Filter & Mode Edit di Modal Database Anggota
  const filterAnggota = document.getElementById('filterAnggotaModal');
  if (filterAnggota) {
    filterAnggota.addEventListener('input', function () {
      const q = this.value.toLowerCase();
      document.querySelectorAll('#tbodyDaftarAnggota tr').forEach(tr => {
        tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
      });
    });
  }

  document.querySelectorAll('.btn-edit-member').forEach(btn => {
    btn.addEventListener('click', function () {
      document.getElementById('m_id').value       = this.dataset.id;
      document.getElementById('m_fullname').value = this.dataset.name;
      document.getElementById('m_nis_nip').value  = this.dataset.nis;
      document.getElementById('m_type').value     = this.dataset.type;
      document.getElementById('m_class').value    = this.dataset.class;
      document.getElementById('m_formTitle').innerHTML = '<i class="fa fa-pen text-warning me-1"></i> Edit Data Anggota';
      document.getElementById('m_submitBtn').innerHTML = '<i class="fa fa-check me-1"></i> Update Anggota';
      document.getElementById('m_resetBtn').classList.remove('d-none');
      document.getElementById('m_fullname').focus();
    });
  });

  const resetBtn = document.getElementById('m_resetBtn');
  if (resetBtn) {
    resetBtn.addEventListener('click', function () {
      document.getElementById('formKelolaAnggota').reset();
      document.getElementById('m_id').value = '0';
      document.getElementById('m_formTitle').innerHTML = '<i class="fa fa-user-plus me-1"></i> Tambah Anggota Baru';
      document.getElementById('m_submitBtn').innerHTML = '<i class="fa fa-save me-1"></i> Simpan Anggota';
      this.classList.add('d-none');
    });
  }

  // 5. Modal Konfirmasi Hapus Anggota (Reuse Modal Konfirmasi Sirkulasi)
  document.querySelectorAll('.btn-delete-member').forEach(btn => {
    btn.addEventListener('click', function () {
      document.getElementById('confirmActionInput').value = 'delete_member';
      document.getElementById('confirmLoanIdInput').value = '';
      document.getElementById('confirmMemberIdInput').value = this.dataset.id;

      document.getElementById('confirmLoanCode').textContent = this.dataset.nis;
      document.getElementById('confirmBorrower').textContent = this.dataset.name;
      document.getElementById('confirmBookTitle').textContent = this.dataset.class;

      document.getElementById('confirmIconWrap').innerHTML = '<i class="fa fa-user-xmark fa-3x text-danger"></i>';
      document.getElementById('confirmModalTitle').textContent = 'Hapus Anggota?';
      document.getElementById('confirmModalDesc').textContent = 'Data anggota ini akan dihapus permanen dari Database Anggota.';
      const submitBtn = document.getElementById('confirmSubmitBtn');
      submitBtn.className = 'btn btn-danger btn-sm px-3 fw-semibold';
      submitBtn.innerHTML = '<i class="fa fa-trash me-1"></i> Ya, Hapus';

      const anggotaModal = bootstrap.Modal.getInstance(document.getElementById('modalDataAnggotaTU'));
      if (anggotaModal) anggotaModal.hide();
      confirmModal.show();
    });
  });
  
bookInput.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !bookIdEl.value && bookInput.value.trim() !== '') {
      e.preventDefault();
      const q = bookInput.value.trim();
      fetch('ajax_excel_handler.php?action=search_books&q=' + encodeURIComponent(q))
        .then(r => r.json())
        .then(list => {
          if (list.length === 1) {
            const b = list[0];
            bookIdEl.value = b.id;
            bookInput.value = `[${b.no_induk}] ${b.title} (Stok: ${b.available_stock})`;
            bookBox.style.display = 'none';
            memInput.focus();
          } else {
            fetchBooks(q);
          }
        });
    }
  });

  const isbnPhotoInput = document.getElementById('isbnPhotoInput');
  const isbnScanStatus = document.getElementById('isbnScanStatus');
  if (isbnPhotoInput && isbnScanStatus) {
    isbnPhotoInput.addEventListener('change', function () {
      const file = this.files[0];
      if (!file) return;

      isbnScanStatus.className = 'small text-primary mt-1';
      isbnScanStatus.innerHTML = '<i class="fa fa-spinner fa-spin me-1"></i> Membaca barcode ISBN dari foto...';

      const fd = new FormData();
      fd.append('action', 'scan_isbn_photo');
      fd.append('isbn_photo', file);

      fetch('ajax_excel_handler.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
          isbnPhotoInput.value = '';
          if (!res.success) {
            isbnScanStatus.className = 'small text-danger mt-1';
            isbnScanStatus.textContent = res.message || 'ISBN tidak terbaca.';
            return;
          }
          bookInput.value = res.isbn;
          if (res.books && res.books.length === 1) {
            const b = list = res.books[0];
            bookIdEl.value = b.id;
            bookInput.value = `[${b.no_induk}] ${b.title} (Stok: ${b.available_stock})`;
            bookBox.style.display = 'none';
            isbnScanStatus.className = 'small text-success mt-1';
            isbnScanStatus.innerHTML = `<i class="fa fa-check-circle me-1"></i> ISBN <strong>${res.isbn}</strong> cocok! Silakan pilih nama peminjam.`;
            memInput.focus();
          } else if (res.books && res.books.length > 1) {
            isbnScanStatus.className = 'small text-info mt-1';
            isbnScanStatus.textContent = `ISBN ${res.isbn} ditemukan di beberapa koleksi. Pilih salah satu dari daftar.`;
            fetchBooks(res.isbn);
          } else {
            isbnScanStatus.className = 'small text-warning mt-1';
            isbnScanStatus.textContent = `ISBN ${res.isbn} terbaca, tetapi belum terdaftar di Data Arsip Buku atau stok sedang kosong.`;
          }
        })
        .catch(() => {
          isbnPhotoInput.value = '';
          isbnScanStatus.className = 'small text-danger mt-1';
          isbnScanStatus.textContent = 'Gagal memproses foto ISBN.';
        });
    });
  }

  <?php if ($preselectedBook): ?>
  new bootstrap.Modal(document.getElementById('modalPinjamBaru')).show();
  <?php endif; ?>
});
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>