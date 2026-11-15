<?php
// sirkulasi.php - Modul Sirkulasi Simpan-Pinjam Perpustakaan
require_once __DIR__ . '/includes/init.php';
require_login();

$pdo = db();
$msg = '';
$err = '';

// Otomatis tandai 'Terlambat' jika sudah lewat due_date dan belum kembali
$pdo->query("UPDATE loans SET status = 'Terlambat' WHERE status = 'Dipinjam' AND due_date < CURDATE()");

// 1. Proses Tambah Peminjaman Baru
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
        $err = 'Pilih koleksi buku dan isi nama peminjam terlebih dahulu.';
    } else {
        try {
            $pdo->beginTransaction();

            // Cek stok buku
            $stmtBook = $pdo->prepare("SELECT id, title, available_stock FROM archives WHERE id = ? FOR UPDATE");
            $stmtBook->execute([$archive_id]);
            $book = $stmtBook->fetch();

            if (!$book || (int)$book['available_stock'] <= 0) {
                throw new Exception('Stok buku tidak mencukupi atau sedang dipinjam semua.');
            }

            $loan_code = generate_loan_code($pdo);
            $stmtIns = $pdo->prepare("
                INSERT INTO loans (loan_code, archive_id, borrower_name, borrower_id, borrower_role, class_name, loan_date, due_date, status, notes, served_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Dipinjam', ?, ?)
            ");
            $stmtIns->execute([
                $loan_code,
                $archive_id,
                $borrower_name,
                $borrower_id,
                $borrower_role,
                $class_name,
                $loan_date,
                $due_date,
                $notes,
                current_user()['id'] ?? null
            ]);

            // Kurangi stok tersedia (-1)
            $stmtUpd = $pdo->prepare("UPDATE archives SET available_stock = available_stock - 1 WHERE id = ?");
            $stmtUpd->execute([$archive_id]);

            $pdo->commit();
            header('Location: sirkulasi.php?msg=borrowed');
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $err = $e->getMessage();
        }
    }
}

// 2. Proses Pengembalian Buku
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'return') {
    $loan_id = (int)($_POST['loan_id'] ?? 0);
    try {
        $pdo->beginTransaction();

        $stmtLoan = $pdo->prepare("SELECT * FROM loans WHERE id = ? FOR UPDATE");
        $stmtLoan->execute([$loan_id]);
        $loan = $stmtLoan->fetch();

        if (!$loan || $loan['status'] === 'Kembali') {
            throw new Exception('Data peminjaman tidak valid atau buku sudah dikembalikan.');
        }

        $today = date('Y-m-d');
        $due   = $loan['due_date'];
        $lateDays = 0;
        if (strtotime($today) > strtotime($due)) {
            $lateDays = (int)floor((strtotime($today) - strtotime($due)) / 86400);
        }
        $fine = $lateDays * 1000; // Denda edukasi Rp 1.000 / hari terlambat

        $stmtRet = $pdo->prepare("UPDATE loans SET status = 'Kembali', return_date = ?, fine_amount = ? WHERE id = ?");
        $stmtRet->execute([$today, $fine, $loan_id]);

        // Kembalikan stok tersedia (+1)
        $stmtStock = $pdo->prepare("UPDATE archives SET available_stock = LEAST(total_count, available_stock + 1) WHERE id = ?");
        $stmtStock->execute([$loan['archive_id']]);

        $pdo->commit();
        header('Location: sirkulasi.php?msg=returned');
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $err = $e->getMessage();
    }
}

// 3. Proses Hapus Riwayat Transaksi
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

// Statistik Ringkas Sirkulasi
$statActive   = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'Dipinjam'")->fetchColumn();
$statOverdue  = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'Terlambat'")->fetchColumn();
$statReturned = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'Kembali'")->fetchColumn();
$statAvailBk  = (int)$pdo->query("SELECT COALESCE(SUM(available_stock), 0) FROM archives")->fetchColumn();

// Filter & Pencarian Tabel Sirkulasi
$filterStatus = trim($_GET['status'] ?? '');
$q            = trim($_GET['q'] ?? '');

$where  = ['1=1'];
$params = [];

if ($filterStatus !== '' && in_array($filterStatus, ['Dipinjam', 'Terlambat', 'Kembali'], true)) {
    $where[]  = 'l.status = ?';
    $params[] = $filterStatus;
}
if ($q !== '') {
    $where[]  = '(l.loan_code LIKE ? OR l.borrower_name LIKE ? OR l.borrower_id LIKE ? OR a.title LIKE ? OR a.no_induk LIKE ?)';
    $like     = "%$q%";
    array_push($params, $like, $like, $like, $like, $like);
}

$sqlLoans = "
    SELECT l.*, a.title, a.no_induk, a.call_number
    FROM loans l
    JOIN archives a ON a.id = l.archive_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY FIELD(l.status, 'Terlambat', 'Dipinjam', 'Kembali'), l.id DESC
";
$stmtList = $pdo->prepare($sqlLoans);
$stmtList->execute($params);
$loans = $stmtList->fetchAll();

// Daftar buku yang stoknya tersedia untuk dropdown modal pinjam
$availBooks = $pdo->query("
    SELECT id, no_induk, title, author, available_stock
    FROM archives
    WHERE available_stock > 0 AND condition_status = 'Tersedia'
    ORDER BY title ASC
")->fetchAll();

$pageTitle = 'Sirkulasi Peminjaman Buku - SMPN 3 Gunungsindur';
$active = 'sirkulasi';
include __DIR__ . '/partials/header.php';
include __DIR__ . '/partials/sidebar.php';
?>

<div class="main-content">
  <nav class="top-navbar d-flex justify-content-between align-items-center">
    <div>
      <span class="fw-semibold">Sirkulasi Simpan-Pinjam Pustaka</span>
      <span class="text-muted small ms-2 d-none d-md-inline">| Administrasi Peminjaman & Pengembalian Buku</span>
    </div>
    <div class="d-flex align-items-center gap-2">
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
          if ($_GET['msg'] === 'borrowed') echo 'Transaksi peminjaman berhasil disimpan dan stok buku otomatis dikurangi.';
          elseif ($_GET['msg'] === 'returned') echo 'Buku telah dikembalikan dan stok tersedia otomatis diperbarui.';
          elseif ($_GET['msg'] === 'deleted') echo 'Data riwayat sirkulasi berhasil dihapus.';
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

    <!-- 4 Kartu Ringkasan Sirkulasi -->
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
          <i class="fa fa-boxes-stacked card-stat-icon text-info"></i>
          <h6 class="text-muted small mb-1">Eksemplar Siap Pinjam</h6>
          <h3 class="fw-bold mb-0"><?php echo number_format($statAvailBk); ?></h3>
          <small class="text-muted">Stok tersedia di rak</small>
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

    <!-- Tabel Daftar Sirkulasi -->
    <div class="card shadow-sm p-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0"><i class="fa fa-list-check text-primary me-2"></i> Daftar Transaksi Peminjaman & Pengembalian</h5>
        <span class="badge bg-secondary"><?php echo count($loans); ?> Transaksi</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Kode Pinjam</th>
              <th>Peminjam</th>
              <th>Koleksi Buku</th>
              <th>Tgl Pinjam</th>
              <th>Batas Kembali</th>
              <th>Tgl Kembali</th>
              <th class="text-center">Status</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($loans)): ?>
              <tr>
                <td colspan="8" class="text-center text-muted py-4">
                  Belum ada data transaksi peminjaman buku. Klik <strong>Transaksi Pinjam Baru</strong> di kanan atas untuk memulai.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($loans as $l): ?>
                <?php
                  $badge = 'bg-primary';
                  if ($l['status'] === 'Terlambat') $badge = 'bg-danger';
                  elseif ($l['status'] === 'Kembali') $badge = 'bg-success';
                ?>
                <tr>
                  <td class="fw-semibold small"><code><?php echo esc($l['loan_code']); ?></code></td>
                  <td>
                    <div class="fw-semibold"><?php echo esc($l['borrower_name']); ?></div>
                    <small class="text-muted">
                      <?php echo esc($l['borrower_role']); ?>
                      <?php echo $l['class_name'] ? ' • ' . esc($l['class_name']) : ''; ?>
                      <?php echo $l['borrower_id'] ? ' (' . esc($l['borrower_id']) . ')' : ''; ?>
                    </small>
                  </td>
                  <td>
                    <div class="fw-semibold"><?php echo esc($l['title']); ?></div>
                    <small class="text-muted">No. Induk: <?php echo esc($l['no_induk']); ?></small>
                  </td>
                  <td class="small"><?php echo date('d/m/Y', strtotime($l['loan_date'])); ?></td>
                  <td class="small fw-semibold"><?php echo date('d/m/Y', strtotime($l['due_date'])); ?></td>
                  <td class="small">
                    <?php if ($l['return_date']): ?>
                      <?php echo date('d/m/Y', strtotime($l['return_date'])); ?>
                      <?php if ((int)$l['fine_amount'] > 0): ?>
                        <div class="text-danger small">Denda: Rp <?php echo number_format((int)$l['fine_amount'], 0, ',', '.'); ?></div>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="text-muted">-</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-center">
                    <span class="badge <?php echo $badge; ?>"><?php echo esc($l['status']); ?></span>
                  </td>
                  <td class="text-center">
                    <div class="d-flex justify-content-center gap-1">
                      <?php if ($l['status'] !== 'Kembali'): ?>
                        <form method="post" onsubmit="return confirm('Konfirmasi buku ini telah dikembalikan ke perpustakaan?');">
                          <input type="hidden" name="action" value="return">
                          <input type="hidden" name="loan_id" value="<?php echo (int)$l['id']; ?>">
                          <button type="submit" class="btn btn-sm btn-success" title="Tandai Kembali">
                            <i class="fa fa-rotate-left me-1"></i> Kembali
                          </button>
                        </form>
                      <?php endif; ?>
                      <form method="post" onsubmit="return confirm('Hapus catatan transaksi ini?');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="loan_id" value="<?php echo (int)$l['id']; ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus">
                          <i class="fa fa-trash"></i>
                        </button>
                      </form>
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

<!-- Modal Tambah Transaksi Peminjaman -->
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
          <div class="col-12">
            <label class="form-label fw-semibold">Pilih Buku dari Katalog (Hanya menampilkan stok > 0)</label>
            <select name="archive_id" class="form-select" required>
              <option value="">-- Pilih Judul / Nomor Induk Buku --</option>
              <?php foreach ($availBooks as $ab): ?>
                <option value="<?php echo (int)$ab['id']; ?>">
                  [<?php echo esc($ab['no_induk']); ?>] <?php echo esc($ab['title']); ?> — (Tersedia: <?php echo (int)$ab['available_stock']; ?> eks)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Nama Lengkap Peminjam</label>
            <input type="text" name="borrower_name" class="form-control" placeholder="Nama Siswa atau Guru" required>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">NIS / NIP</label>
            <input type="text" name="borrower_id" class="form-control" placeholder="Nomor Induk Siswa / NIP">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Kategori Peminjam</label>
            <select name="borrower_role" class="form-select">
              <option value="Siswa">Siswa</option>
              <option value="Guru">Guru / Staf</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Kelas / Jabatan</label>
            <input type="text" name="class_name" class="form-control" placeholder="Contoh: Kelas 8.3 / Guru Bahasa Sunda">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Tanggal Pinjam</label>
            <input type="date" name="loan_date" value="<?php echo date('Y-m-d'); ?>" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Batas Tanggal Kembali</label>
            <input type="date" name="due_date" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" class="form-control" required>
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold">CatatanKondisi Buku (Opsional)</label>
            <input type="text" name="notes" class="form-control" placeholder="Contoh: Dipinjam untuk referensi tugas sekolah">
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

<?php include __DIR__ . '/partials/footer.php'; ?>