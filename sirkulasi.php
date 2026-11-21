<?php
// sirkulasi.php - Modul Sirkulasi Simpan-Pinjam + Auto-Fill Data Siswa/Guru TU
require_once __DIR__ . '/includes/init.php';
require_login();

$pdo = db();
$err = '';

$pdo->query("UPDATE loans SET status = 'Terlambat' WHERE status = 'Dipinjam' AND due_date < CURDATE()");

// 1. Proses Tambah Peminjaman Baru (beserta simpan otomatis anggota baru ke tabel members)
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

            // Simpan/update otomatis ke master members jika ada NIS/NIP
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

// 2. Proses Pengembalian Buku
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

// 3. Proses Hapus Transaksi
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

$statActive   = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'Dipinjam'")->fetchColumn();
$statOverdue  = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'Terlambat'")->fetchColumn();
$statReturned = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'Kembali'")->fetchColumn();
$totalMembers = 0;
try { $totalMembers = (int)$pdo->query("SELECT COUNT(*) FROM members")->fetchColumn(); } catch (Exception $e) {}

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
    ORDER BY FIELD(l.status, 'Terlambat', 'Dipinjam', 'Kembali'), l.id DESC
");
$stmtList->execute($params);
$loans = $stmtList->fetchAll();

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
      <span class="text-muted small ms-2 d-none d-md-inline">| Terintegrasi Database Siswa & Guru (TU)</span>
    </div>
    <div class="d-flex align-items-center gap-2">
      <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalDataAnggotaTU">
        <i class="fa fa-file-excel me-1"></i> Data Siswa/Guru (<?php echo number_format($totalMembers); ?>)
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
          elseif ($_GET['msg'] === 'member_imported') echo 'Berhasil mengimpor ' . (int)($_GET['count'] ?? 0) . ' data Siswa/Guru ke database perpustakaan!';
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
          <h6 class="text-muted small mb-1">Database Anggota TU</h6>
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
              <th class="text-center" style="width: 150px;">Aksi</th>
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
                  <td class="fw-semibold small text-nowrap"><code><?php echo esc($l['loan_code']); ?></code></td>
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
                  <td class="small text-nowrap"><?php echo date('d/m/Y', strtotime($l['loan_date'])); ?></td>
                  <td class="small fw-semibold text-nowrap"><?php echo date('d/m/Y', strtotime($l['due_date'])); ?></td>
                  <td class="small text-nowrap">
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
                    <span class="badge rounded-pill <?php echo $badge; ?>"><?php echo esc($l['status']); ?></span>
                  </td>
                  <td class="text-center">
                    <div class="action-btn-group">
                      <?php if ($l['status'] !== 'Kembali'): ?>
                        <form method="post" class="d-inline" onsubmit="return confirm('Konfirmasi buku ini telah dikembalikan?');">
                          <input type="hidden" name="action" value="return">
                          <input type="hidden" name="loan_id" value="<?php echo (int)$l['id']; ?>">
                          <button type="submit" class="btn btn-success" title="Kembalikan Buku">
                            <i class="fa fa-check me-1"></i> Selesai
                          </button>
                        </form>
                      <?php endif; ?>
                      <form method="post" class="d-inline" onsubmit="return confirm('Hapus catatan transaksi ini?');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="loan_id" value="<?php echo (int)$l['id']; ?>">
                        <button type="submit" class="btn btn-outline-danger" title="Hapus Transaksi">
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
          <!-- 1. Pencarian Buku Cerdas (Bukan Dropdown Panjang) -->
          <div class="col-12 position-relative">
            <label class="form-label fw-semibold">
              1. Cari & Pilih Buku <span class="text-muted fw-normal small">(Ketik judul, pengarang, atau nomor induk)</span>
            </label>
            <div class="input-group">
              <span class="input-group-text"><i class="fa fa-search"></i></span>
              <input type="text" id="bookSearchInput" class="form-control" autocomplete="off"
                     placeholder="Ketik minimal 1 huruf untuk mencari koleksi buku yang tersedia..."
                     value="<?php echo $preselectedBook ? esc('[' . $preselectedBook['no_induk'] . '] ' . $preselectedBook['title']) : ''; ?>" required>
              <button type="button" class="btn btn-outline-secondary" id="clearBookBtn" title="Ganti Buku"><i class="fa fa-times"></i></button>
            </div>
            <input type="hidden" name="archive_id" id="selectedArchiveId" value="<?php echo $preselectedBook ? (int)$preselectedBook['id'] : ''; ?>">
            <div id="bookSearchResults" class="search-Result-box"></div>
          </div>

          <!-- 2. Pencarian Cepat Auto-Fill Siswa / Guru dari Wadah TU -->
          <div class="col-12 position-relative">
            <label class="form-label fw-semibold text-info">
              <i class="fa fa-bolt me-1"></i> 2. Cari Cepat Siswa / Guru (Auto-Fill dari Data TU)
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
            <input type="text" name="class_name" id="inputClassName" class="form-control" placeholder="Contoh: Kelas 8.3 / Guru Bahasa Sunda">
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

<!-- Modal Wadah Database Siswa & Guru (Tata Usaha) -->
<div class="modal fade" id="modalDataAnggotaTU" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="ajax_excel_handler.php" enctype="multipart/form-data" class="modal-content">
      <input type="hidden" name="action" value="import_members_xlsx">
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="fa fa-users-rectangle text-success me-2"></i> Database Siswa & Guru (Wadah Data TU)</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted mb-3">
          Unggah file Excel (<code>.xlsx</code>) data induk siswa/guru dari Tata Usaha agar saat transaksi peminjaman cukup mengetik potongan Nama/NIS/NISN dan kolom lainnya terisi otomatis.
        </p>
        <div class="d-grid mb-3">
          <a href="ajax_excel_handler.php?action=export_members_xlsx" class="btn btn-outline-primary btn-sm">
            <i class="fa fa-download me-1"></i> Download Template / Data Siswa & Guru (.xlsx)
          </a>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Upload File Excel Data Siswa/Guru (.xlsx)</label>
          <input type="file" name="member_excel" accept=".xlsx,.xls" class="form-control form-control-sm" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
        <button type="submit" class="btn btn-success btn-sm px-3"><i class="fa fa-upload me-1"></i> Import Data TU</button>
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

  <?php if ($preselectedBook): ?>
  new bootstrap.Modal(document.getElementById('modalPinjamBaru')).show();
  <?php endif; ?>
});
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>