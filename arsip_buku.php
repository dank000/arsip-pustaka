<?php
$pageTitle = 'Data Arsip Buku Induk - Perpustakaan Aksara';
$active = 'arsip_buku';
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/ddc_data.php';
require_login();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_manual'])) {
    $archive_code = generate_archive_code($pdo);
    $no_induk     = trim($_POST['no_induk'] ?? '');
    $isbn         = substr(trim($_POST['isbn'] ?? ''), 0, 30);
    $title        = trim($_POST['title'] ?? '');
    $author       = trim($_POST['author'] ?? '-') ?: '-';
    $publisher    = trim($_POST['publisher'] ?? '-') ?: '-';
    $publish_year = trim($_POST['publish_year'] ?? '');
    $dewey_no     = trim($_POST['dewey_no'] ?? '');
    $call_number  = trim($_POST['call_number'] ?? '');
    $category     = trim($_POST['category'] ?? 'Buku Paket');
    $total_count  = max(1, (int)($_POST['total_count'] ?? 1));
    $userId       = current_user()['id'] ?? null;
    $coverPath    = '';

    if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === UPLOAD_ERR_OK) {
        if ($_FILES['cover_image']['size'] <= 5 * 1024 * 1024) {
            $rawBytes = file_get_contents($_FILES['cover_image']['tmp_name']);
            $imgInfo  = @getimagesizefromstring($rawBytes);
            $allowed  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime     = $imgInfo['mime'] ?? '';
            if ($imgInfo !== false && isset($allowed[$mime])) {
                $uploadDir = __DIR__ . '/uploads/arsip_scan/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $newFile = 'cover_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
                file_put_contents($uploadDir . $newFile, $rawBytes);
                $coverPath = 'uploads/arsip_scan/' . $newFile;
            }
        }
    }

    if ($no_induk !== '' && $title !== '' && $isbn !== '') {
        $stmtIns = $pdo->prepare("
            INSERT INTO archives (archive_code, no_induk, isbn, call_number, dewey_no, title, author, publisher, publish_year, category, total_count, available_stock, scan_image_path, digitized_by, verified_by, verification_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Terverifikasi')
        ");
        $stmtIns->execute([$archive_code, $no_induk, $isbn, $call_number, $dewey_no, $title, $author, $publisher, $publish_year, $category, $total_count, $total_count, $coverPath, $userId, $userId]);
        header("Location: arsip_buku.php?msg=added");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_buku'])) {
    $stmt = $pdo->prepare("DELETE FROM archives WHERE id=?");
    $stmt->execute([(int)$_POST['id']]);
    header("Location: arsip_buku.php?msg=deleted");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete_buku'])) {
    $ids = array_values(array_filter(array_map('intval', $_POST['selected_ids'] ?? []), fn($v) => $v > 0));
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmtDel = $pdo->prepare("DELETE FROM archives WHERE id IN ($placeholders)");
        $stmtDel->execute($ids);
        header("Location: arsip_buku.php?msg=bulk_deleted&count=" . count($ids));
        exit;
    }
    header("Location: arsip_buku.php");
    exit;
}

$incompleteCond = "(COALESCE(TRIM(author), '') IN ('', '-') OR COALESCE(TRIM(publisher), '') IN ('', '-') OR COALESCE(TRIM(isbn), '') IN ('', '-') OR COALESCE(TRIM(dewey_no), '') IN ('', '000') OR COALESCE(scan_image_path, '') NOT LIKE '%cover_%')";
$incompleteCount = 0;
$canSeeReminder = in_array(current_user()['role'] ?? '', ['admin', 'petugas'], true);
if ($canSeeReminder) {
    $incompleteCount = (int)$pdo->query("SELECT COUNT(*) FROM archives WHERE $incompleteCond")->fetchColumn();
}

$search     = isset($_GET['search']) ? trim($_GET['search']) : (isset($_GET['q']) ? trim($_GET['q']) : '');
$ddc        = isset($_GET['ddc']) ? trim($_GET['ddc']) : '';
$onlyIncomp = !empty($_GET['incomplete']);
$where      = [];
$params     = [];

if ($search !== '') {
    $where[] = "(title LIKE ? OR author LIKE ? OR no_induk LIKE ? OR archive_code LIKE ? OR publisher LIKE ?)";
    $searchTerm = "%$search%";
    array_push($params, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
}
if ($ddc !== '') {
    $where[] = "dewey_no LIKE ?";
    $params[] = substr($ddc, 0, 1) . '%';
}
if ($onlyIncomp) {
    $where[] = $incompleteCond;
}

$queryStr = "SELECT * FROM archives" . (!empty($where) ? " WHERE " . implode(" AND ", $where) : "") . " ORDER BY id DESC";

$stmt = db()->prepare($queryStr);
$stmt->execute($params);
$result = $stmt->fetchAll();

require_once 'partials/header.php';
require_once 'partials/sidebar.php';
?>

<main id="main" class="main-content">
    <nav class="top-navbar d-flex justify-content-between align-items-center">
        <div>
            <span class="fw-semibold">Data Katalog Arsip Buku Induk</span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" id="btnOpenBulkDelete" class="btn btn-sm btn-danger rounded-pill px-3 d-none" data-bs-toggle="modal" data-bs-target="#bulkDeleteModal">
                <i class="fa fa-trash-can me-1"></i> Hapus Terpilih (<span id="selectedBookCount">0</span>)
            </button>
            <a href="ajax_excel_handler.php?action=export_books_xlsx" class="btn btn-sm btn-outline-success rounded-pill px-3" title="Download Data & Template Excel">
                <i class="fa fa-file-excel me-1"></i> Download Excel
            </a>
            <button type="button" class="btn btn-sm btn-success rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalImportExcelBuku">
                <i class="fa fa-file-arrow-up me-1"></i> Upload Excel
            </button>
            <a href="cetak_label.php" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                <i class="fa fa-tags me-1"></i> Cetak Label
            </a>
            <button type="button" class="btn btn-sm btn-info text-white rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalAutoCover">
                <i class="fa fa-wand-magic-sparkles me-1"></i> Auto-Sampul OCR
            </button>
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalTambahManual">
                <i class="fa fa-plus-circle me-1"></i> Input Manual
            </button>
        </div>
    </nav>
    <div class="container-fluid p-4">
        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'added'): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                Data koleksi buku baru berhasil ditambahkan ke katalog!
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'imported'): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                <i class="fa fa-check-circle me-1"></i> Berhasil mengimpor / memperbarui <strong><?= (int)($_GET['count'] ?? 0); ?></strong> koleksi buku dari file Excel (.xlsx)!
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if(isset($_GET['msg'])): ?>
            <?php if($_GET['msg'] == 'deleted'): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm border-success" role="alert">
                    <i class="bi bi-check-circle-fill text-success me-2"></i>
                    Data arsip berhasil dihapus secara permanen!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif($_GET['msg'] == 'updated'): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm border-success" role="alert">
                    <i class="bi bi-check-circle-fill text-success me-2"></i>
                    Perubahan data arsip berhasil disimpan!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif($_GET['msg'] == 'notfound'): ?>
                <div class="alert alert-warning alert-dismissible fade show shadow-sm border-warning" role="alert">
                    <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>
                    Data arsip tidak ditemukan.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif($_GET['msg'] == 'saved_from_ocr'): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm border-success" role="alert">
                    <i class="bi bi-cloud-check-fill text-success me-2"></i>
                    Arsip baru dari hasil digitalisasi (OCR) berhasil disimpan ke katalog!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'bulk_deleted'): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                <i class="fa fa-check-circle me-1"></i> Berhasil menghapus <strong><?= (int)($_GET['count'] ?? 0); ?></strong> buku terpilih secara permanen.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($canSeeReminder && $incompleteCount > 0): ?>
            <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2 shadow-sm mb-3" role="alert">
                <div class="small">
                    <i class="fa fa-bell me-2"></i>
                    <strong>Pengingat Kelengkapan Data:</strong> Terdapat <strong><?= $incompleteCount; ?> buku</strong> yang keterangannya belum lengkap (sampul buku masih default, atau Pengarang / Penerbit / ISBN / DDC belum terisi).
                </div>
                <div class="d-flex gap-2">
                    <?php if ($onlyIncomp): ?>
                        <a href="arsip_buku.php" class="btn btn-sm btn-outline-dark">Tampilkan Semua Buku</a>
                    <?php else: ?>
                        <a href="arsip_buku.php?incomplete=1" class="btn btn-sm btn-warning fw-semibold">Lihat Buku Belum Lengkap</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Search & Filter -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-10">
                        <input type="text" name="search" class="form-control" placeholder="Cari berdasarkan No. Induk, Judul, atau Pengarang..." value="<?= htmlspecialchars($search); ?>">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-secondary w-100">Cari Data</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Tabel Data -->
        <div class="card shadow-sm border-0">
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 36px;" class="text-center">
                                <input type="checkbox" class="form-check-input" id="checkAllBooks" title="Pilih Semua">
                            </th>
                            <th>No</th>
                            <th>Kode & No. Induk</th>
                            <th>Judul Buku & Kategori</th>
                            <th>Pengarang</th>
                            <th>Penerbit & Tahun</th>
                            <th class="text-center">Stok</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        if (count($result) > 0):
                            $no = 1;
                            foreach($result as $row): 
                        ?>
                        <?php
                            $isBookIncomplete = (
                                in_array(trim((string)$row['author']), ['', '-'], true) ||
                                in_array(trim((string)$row['publisher']), ['', '-'], true) ||
                                in_array(trim((string)$row['isbn']), ['', '-'], true) ||
                                in_array(trim((string)$row['dewey_no']), ['', '000'], true) ||
                                !str_contains((string)($row['scan_image_path'] ?? ''), 'cover_')
                            );
                        ?>
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input book-checkbox" value="<?= (int)$row['id']; ?>">
                            </td>
                            <td><?= $no++; ?></td>
                            <td>
                                <strong><?= htmlspecialchars($row['no_induk']); ?></strong>
                                <div class="small text-muted"><code><?= htmlspecialchars($row['archive_code']); ?></code></div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= htmlspecialchars($row['title']); ?></div>
                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 small">
                                    <?= htmlspecialchars($row['category'] ?: 'Koleksi Umum'); ?>
                                </span>
                                <?php if (!empty($row['dewey_no'])): ?>
                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border small">DDC: <?= htmlspecialchars($row['dewey_no']); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($row['scan_image_path']) || !empty($row['ocr_raw_text'])): ?>
                                    <span class="badge bg-info text-dark small"><i class="fa fa-microchip me-1"></i>Hasil OCR (<?= htmlspecialchars((string)($row['avg_similarity'] ?? 100)); ?>%)</span>
                                <?php endif; ?>
                                <?php if ($canSeeReminder && $isBookIncomplete): ?>
                                    <span class="badge bg-warning text-dark small"><i class="fa fa-exclamation-circle me-1"></i>Belum Lengkap</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($row['author']); ?></td>
                            <td>
                                <?= htmlspecialchars($row['publisher']); ?>
                                <div class="small text-muted"><?= htmlspecialchars($row['publish_year']); ?></div>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= (int)$row['available_stock'] > 0 ? 'bg-success' : 'bg-secondary'; ?>">
                                    <?= (int)$row['available_stock']; ?> / <?= (int)$row['total_count']; ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div class="action-btn-group">
                                    <?php if ((int)$row['available_stock'] > 0): ?>
                                    <a href="sirkulasi.php?book_id=<?= (int)$row['id']; ?>" class="btn btn-success" title="Pinjamkan Buku Ini">
                                        <i class="fa fa-hand-holding-hand"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if (!empty($row['scan_image_path']) || !empty($row['ocr_raw_text'])): ?>
                                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ocrProofModal<?= $row['id']; ?>" title="Lihat Bukti Scan OCR">
                                        <i class="fa fa-eye"></i>
                                    </button>
                                    <?php endif; ?>
                                    <a href="cetak_label.php?id=<?= $row['id']; ?>" target="_blank" class="btn btn-outline-info" title="Cetak Label">
                                        <i class="fa fa-print"></i>
                                    </a>
                                    <a href="edit_buku.php?id=<?= $row['id']; ?>" class="btn btn-warning" title="Edit Buku">
                                        <i class="fa fa-pen"></i>
                                    </a>
                                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteBukuModal<?= $row['id']; ?>" title="Hapus">
                                        <i class="fa fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php 
                            endforeach;
                        else:
                        ?>
                        <tr>
                            <td colspan="8" class="text-center py-3 text-muted">Tidak ada data arsip yang ditemukan.</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- Modal Input Arsip Manual -->
<div class="modal fade" id="modalTambahManual" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" enctype="multipart/form-data" class="modal-content">
            <input type="hidden" name="add_manual" value="1">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="fa fa-book-medical text-primary me-2"></i> Input Arsip Buku Manual</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">No. Induk / Inventaris <span class="text-danger">*</span></label>
                        <input type="text" name="no_induk" class="form-control" placeholder="Contoh: 00412/PUST/2026" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">ISBN <span class="text-danger">*</span></label>
                        <input type="text" name="isbn" class="form-control" placeholder="978-602-..." required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Jenis Buku</label>
                        <select name="category" class="form-select">
                            <?php foreach (get_book_categories() as $catOpt): ?>
                                <option value="<?= esc($catOpt); ?>"><?= esc($catOpt); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Judul Lengkap Buku <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nama Pengarang</label>
                        <input type="text" name="author" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Penerbit</label>
                        <input type="text" name="publisher" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Tahun Terbit</label>
                        <input type="text" name="publish_year" value="<?= date('Y'); ?>" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Kode DDC (e-DDC)</label>
                        <input type="text" name="dewey_no" list="ddcList" class="form-control" placeholder="Ketik kode / subjek...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Nomor Panggil</label>
                        <input type="text" name="call_number" class="form-control" placeholder="510 BUD m">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Jumlah Eksemplar</label>
                        <input type="number" name="total_count" value="1" min="1" class="form-control">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Gambar Sampul Buku (Opsional)</label>
                        <div class="d-flex align-items-center gap-3 p-2 border rounded">
                            <img id="manualCoverPreview" src="" alt="Preview Sampul" class="rounded border d-none" style="height: 76px; width: 58px; object-fit: cover;">
                            <div id="manualCoverPlaceholder" class="rounded border bg-light d-flex align-items-center justify-content-center text-muted small" style="height: 76px; width: 58px; flex-shrink: 0;">
                                <i class="fa fa-image"></i>
                            </div>
                            <div class="flex-grow-1">
                                <input type="file" name="cover_image" id="manualCoverInput" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                <div class="form-text small">Format JPG, PNG, atau WEBP (maks. 5 MB).</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary px-4">Simpan Koleksi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import Massal Buku dari Excel (.xlsx) -->
<div class="modal fade" id="modalImportExcelBuku" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="ajax_excel_handler.php" enctype="multipart/form-data" class="modal-content">
            <input type="hidden" name="action" value="import_books_xlsx">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="fa fa-file-excel text-success me-2"></i> Upload Massal Data Buku (.xlsx)</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Gunakan template resmi agar kolom <strong>No. Induk, Judul Buku, Jenis Buku, Pengarang, Penerbit, dan Jumlah Stok</strong> langsung masuk dengan rapi. Jika No. Induk sudah ada, data otomatis diperbarui.
                </p>
                <div class="d-grid mb-3">
                    <a href="ajax_excel_handler.php?action=export_books_xlsx" class="btn btn-outline-primary btn-sm">
                        <i class="fa fa-download me-1"></i> Download Template / Data Buku Saat Ini (.xlsx)
                    </a>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Pilih File Excel (.xlsx)</label>
                    <input type="file" name="excel_file" accept=".xlsx,.xls" class="form-control form-control-sm" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success btn-sm px-4"><i class="fa fa-upload me-1"></i> Mulai Import</button>
            </div>
        </form>
    </div>
</div>

<!-- Looping Modal Delete Arsip Buku -->
<?php if (count($result) > 0): ?>
    <?php foreach($result as $row): ?>
    <div class="modal fade" id="deleteBukuModal<?= $row['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">Konfirmasi Hapus Arsip</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center p-4">
                    <input type="hidden" name="id" value="<?= $row['id']; ?>">
                    <h5 class="mt-2 mb-3">Yakin ingin menghapus arsip ini?</h5>
                    <div class="alert alert-secondary text-start mb-0">
                        <strong>No Induk:</strong> <?= htmlspecialchars($row['no_induk']); ?><br>
                        <strong>Judul:</strong> <?= htmlspecialchars($row['title']); ?>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-center">
                    <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="delete_buku" class="btn btn-danger px-4">Ya, Hapus Data</button>
                </div>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<!-- Modal Bukti Citra Fisik & Hasil OCR -->
<?php if (count($result) > 0): ?>
    <?php foreach($result as $row): ?>
    <?php if (!empty($row['scan_image_path']) || !empty($row['ocr_raw_text'])): ?>
    <div class="modal fade" id="ocrProofModal<?= $row['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">
                        <i class="fa fa-file-shield text-primary me-2"></i> Jejak Digitalisasi Arsip: <?= htmlspecialchars($row['title']); ?>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-5 text-center">
                            <div class="border rounded p-2 bg-light">
                                <?php if (!empty($row['scan_image_path']) && file_exists(__DIR__ . '/' . $row['scan_image_path'])): ?>
                                    <img src="<?= htmlspecialchars($row['scan_image_path']); ?>" alt="Scan Buku Induk" class="img-fluid rounded" style="max-height:260px;">
                                <?php else: ?>
                                    <div class="py-5 text-muted small">Citra fisik tersimpan di log pengujian</div>
                                <?php endif; ?>
                            </div>
                            <span class="badge bg-success mt-2">Similarity Levenshtein: <?= htmlspecialchars((string)($row['avg_similarity'] ?? 100)); ?>%</span>
                        </div>
                        <div class="col-md-7">
                            <div class="mb-2">
                                <label class="small fw-bold text-danger">Teks Mentah Hasil Ekstraksi OCR:</label>
                                <pre class="p-2 border rounded small mb-0" style="white-space:pre-wrap;"><?= htmlspecialchars($row['ocr_raw_text'] ?: '-'); ?></pre>
                            </div>
                            <div>
                                <label class="small fw-bold text-success">Teks Setelah Koreksi Levenshtein Distance:</label>
                                <pre class="p-2 border rounded small mb-0" style="white-space:pre-wrap;"><?= htmlspecialchars($row['ocr_corrected_text'] ?: '-'); ?></pre>
                            </div>
                        </div>
                        <div class="col-12">
                        <label class="form-label small fw-semibold">Gambar Sampul Buku (Opsional)</label>
                        <div class="d-flex align-items-center gap-3 p-2 border rounded">
                            <img id="manualCoverPreview" src="" alt="Preview Sampul" class="rounded border d-none" style="height: 76px; width: 58px; object-fit: cover;">
                            <div id="manualCoverPlaceholder" class="rounded border bg-light d-flex align-items-center justify-content-center text-muted small" style="height: 76px; width: 58px; flex-shrink: 0;">
                                <i class="fa fa-image"></i>
                            </div>
                            <div class="flex-grow-1">
                                <input type="file" name="cover_image" id="manualCoverInput" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                <div class="form-text small">Format JPG, PNG, atau WEBP (maks. 5 MB).</div>
                            </div>
                        </div>
                    </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>

<div class="modal fade" id="modalAutoCover" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">
                    <i class="fa fa-wand-magic-sparkles text-info me-2"></i> Pencocokan Otomatis Sampul Buku (OCR + Levenshtein)
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="autoCoverAlert" class="alert py-2 small d-none mb-3"></div>
                <div class="row g-3">
                    <div class="col-md-4 text-center">
                        <div class="border rounded p-2 mb-2 d-flex align-items-center justify-content-center bg-light" style="height: 220px; overflow: hidden;">
                            <img id="autoCoverPreview" src="" alt="Preview Sampul" class="img-fluid rounded d-none" style="max-height: 205px; object-fit: contain;">
                            <div id="autoCoverEmpty" class="text-muted small">
                                <i class="fa fa-camera fa-2x mb-2 d-block opacity-50"></i>
                                Pilih / foto sampul depan buku
                            </div>
                        </div>
                        <label for="autoCoverFile" class="btn btn-primary btn-sm w-100 mb-1">
                            <i class="fa fa-upload me-1"></i> Pilih / Foto Sampul
                        </label>
                        <input type="file" id="autoCoverFile" accept="image/jpeg,image/png,image/webp" capture="environment" class="d-none">
                        <div class="small text-muted">Otomatis membaca judul & mencari buku paling mirip</div>
                    </div>

                    <div class="col-md-8">
                        <div id="autoCoverLoading" class="text-center py-5 d-none">
                            <div class="spinner-border text-primary spinner-border-sm mb-2"></div>
                            <div class="small fw-semibold">Membaca judul sampul & menghitung kemiripan...</div>
                        </div>

                        <div id="autoCoverResultWrap" class="d-none">
                            <div class="small text-muted mb-2 p-2 border rounded">
                                <strong>Teks Terbaca di Sampul:</strong>
                                <span id="autoCoverOcrText"></span>
                            </div>

                            <label class="form-label small fw-bold mb-1">Rekomendasi Buku Paling Mirip (Pilih 1):</label>
                            <div id="autoCoverList" class="list-group mb-3"></div>

                            <div class="border-top pt-2">
                                <label class="form-label small text-muted mb-1">Atau pilih manual dari semua buku jika belum cocok:</label>
                                <select id="autoCoverManualSelect" class="form-select form-select-sm">
                                    <option value="">-- Gunakan pilihan rekomendasi di atas --</option>
                                    <?php foreach ($result as $optBook): ?>
                                        <option value="<?= (int)$optBook['id']; ?>">
                                            [<?= htmlspecialchars($optBook['no_induk']); ?>] <?= htmlspecialchars($optBook['title']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div id="autoCoverIdleHint" class="text-muted small py-5 text-center">
                            Unggah foto sampul buku di sebelah kiri untuk melihat rekomendasi judul buku yang cocok secara otomatis.
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                <button type="button" id="btnAssignAutoCover" class="btn btn-success btn-sm px-4 fw-semibold" disabled>
                    <i class="fa fa-check me-1"></i> Pasang Sampul ke Buku Terpilih
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const fileInput    = document.getElementById('autoCoverFile');
    const previewImg   = document.getElementById('autoCoverPreview');
    const emptyBox     = document.getElementById('autoCoverEmpty');
    const loadingBox   = document.getElementById('autoCoverLoading');
    const resultWrap   = document.getElementById('autoCoverResultWrap');
    const idleHint     = document.getElementById('autoCoverIdleHint');
    const ocrTextEl    = document.getElementById('autoCoverOcrText');
    const listWrap     = document.getElementById('autoCoverList');
    const manualSelect = document.getElementById('autoCoverManualSelect');
    const btnAssign    = document.getElementById('btnAssignAutoCover');
    const alertEl      = document.getElementById('autoCoverAlert');
    const modalEl      = document.getElementById('modalAutoCover');
    let savedCoverCount = 0;

    if (!fileInput) return;

    function escCoverHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }

    fileInput.addEventListener('change', function () {
        const file = this.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = ev => {
            previewImg.src = ev.target.result;
            previewImg.classList.remove('d-none');
            emptyBox.classList.add('d-none');
        };
        reader.readAsDataURL(file);

        alertEl.classList.add('d-none');
        idleHint.classList.add('d-none');
        resultWrap.classList.add('d-none');
        loadingBox.classList.remove('d-none');
        btnAssign.disabled = true;
        manualSelect.value = '';

        const fd = new FormData();
        fd.append('action', 'match_cover_ocr');
        fd.append('cover_photo', file);

        fetch('ajax_excel_handler.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                loadingBox.classList.add('d-none');
                if (!res.success) {
                    alertEl.className = 'alert alert-danger py-2 small mb-3';
                    alertEl.textContent = res.message || 'Gagal membaca sampul buku.';
                    idleHint.classList.remove('d-none');
                    return;
                }

                ocrTextEl.textContent = res.ocr_text;
                listWrap.innerHTML = '';
                (res.recommendations || []).forEach((b, idx) => {
                    const badgeClass = b.score >= 70 ? 'bg-success' : (b.score >= 40 ? 'bg-warning text-dark' : 'bg-secondary');
                    const item = document.createElement('label');
                    item.className = 'list-group-item list-group-item-action d-flex align-items-start gap-2 py-2 small';
                    item.innerHTML = `
                        <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="auto_cover_book_id" value="${b.id}" ${idx === 0 ? 'checked' : ''}>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <strong class="text-truncate">${escCoverHtml(b.title)}</strong>
                                <span class="badge ${badgeClass} flex-shrink-0">${b.score}% Cocok</span>
                            </div>
                            <div class="text-muted" style="font-size:0.74rem;">
                                No. Induk: ${escCoverHtml(b.no_induk)} • ${escCoverHtml(b.author)}
                                ${b.has_cover ? ' • <span class="text-info">Sudah ada sampul</span>' : ' • <span class="text-warning">Belum ada sampul</span>'}
                            </div>
                        </div>
                    `;
                    listWrap.appendChild(item);
                });

                resultWrap.classList.remove('d-none');
                btnAssign.disabled = false;
            })
            .catch(() => {
                loadingBox.classList.add('d-none');
                alertEl.className = 'alert alert-danger py-2 small mb-3';
                alertEl.textContent = 'Gagal menghubungi server OCR.';
            });
    });

    btnAssign.addEventListener('click', function () {
        const file = fileInput.files[0];
        const checkedRadio = listWrap.querySelector('input[name="auto_cover_book_id"]:checked');
        const targetId = manualSelect.value || (checkedRadio ? checkedRadio.value : '');
        if (!file || !targetId) return;

        const oldHtml = btnAssign.innerHTML;
        btnAssign.disabled = true;
        btnAssign.innerHTML = '<i class="fa fa-spinner fa-spin me-1"></i> Menyimpan...';

        const fd = new FormData();
        fd.append('action', 'assign_cover_photo');
        fd.append('archive_id', targetId);
        fd.append('cover_photo', file);

        fetch('ajax_excel_handler.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                btnAssign.innerHTML = oldHtml;
                if (res.success) {
                    savedCoverCount++;
                    alertEl.className = 'alert alert-success py-2 small mb-3';
                    alertEl.innerHTML = `<i class="fa fa-check-circle me-1"></i> Sampul berhasil dipasang pada buku <strong>${escCoverHtml(res.title)}</strong>! Silakan pilih foto sampul berikutnya.`;
                    fileInput.value = '';
                    previewImg.classList.add('d-none');
                    emptyBox.classList.remove('d-none');
                    resultWrap.classList.add('d-none');
                    idleHint.classList.remove('d-none');
                    btnAssign.disabled = true;
                } else {
                    btnAssign.disabled = false;
                    alertEl.className = 'alert alert-danger py-2 small mb-3';
                    alertEl.textContent = res.message || 'Gagal memasang sampul.';
                }
            })
            .catch(() => {
                btnAssign.disabled = false;
                btnAssign.innerHTML = oldHtml;
                alertEl.className = 'alert alert-danger py-2 small mb-3';
                alertEl.textContent = 'Gagal menghubungi server.';
            });
    });

    if (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', function () {
            if (savedCoverCount > 0) {
                window.location.reload();
            }
        });
    }
});
</script>

<?php render_ddc_datalist(); ?>

<div class="modal fade" id="bulkDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form method="POST" id="bulkDeleteForm" class="modal-content border-0 shadow">
            <input type="hidden" name="bulk_delete_buku" value="1">
            <div id="bulkDeleteInputs"></div>
            <div class="modal-body text-center p-4">
                <i class="fa fa-trash-can fa-3x text-danger mb-3"></i>
                <h6 class="fw-bold mb-2">Hapus Banyak Buku?</h6>
                <p class="small text-muted mb-3">
                    Sebanyak <strong id="bulkDeleteCountText">0</strong> buku terpilih akan dihapus permanen dari katalog.
                </p>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger btn-sm px-3 fw-semibold">Ya, Hapus Semua</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const checkAll = document.getElementById('checkAllBooks');
    const boxes = document.querySelectorAll('.book-checkbox');
    const btnBulk = document.getElementById('btnOpenBulkDelete');
    const countSpan = document.getElementById('selectedBookCount');
    const countModal = document.getElementById('bulkDeleteCountText');
    const inputsWrap = document.getElementById('bulkDeleteInputs');

    function updateBulkState() {
        const checked = Array.from(boxes).filter(b => b.checked);
        countSpan.textContent = checked.length;
        countModal.textContent = checked.length;
        btnBulk.classList.toggle('d-none', checked.length === 0);
        inputsWrap.innerHTML = '';
        checked.forEach(b => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'selected_ids[]';
            inp.value = b.value;
            inputsWrap.appendChild(inp);
        });
    }

    if (checkAll) {
        checkAll.addEventListener('change', function () {
            boxes.forEach(b => b.checked = checkAll.checked);
            updateBulkState();
        });
    }
    boxes.forEach(b => b.addEventListener('change', updateBulkState));

    const manualCoverInput = document.getElementById('manualCoverInput');
    const manualCoverPreview = document.getElementById('manualCoverPreview');
    const manualCoverPlaceholder = document.getElementById('manualCoverPlaceholder');
    if (manualCoverInput) {
        manualCoverInput.addEventListener('change', function (e) {
            const file = e.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function (ev) {
                manualCoverPreview.src = ev.target.result;
                manualCoverPreview.classList.remove('d-none');
                manualCoverPlaceholder.classList.add('d-none');
            };
            reader.readAsDataURL(file);
        });
    }
});
</script>

<?php require_once 'partials/footer.php'; ?>