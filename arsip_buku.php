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
    $isbn         = trim($_POST['isbn'] ?? '');
    $title        = trim($_POST['title'] ?? '');
    $author       = trim($_POST['author'] ?? '-') ?: '-';
    $publisher    = trim($_POST['publisher'] ?? '-') ?: '-';
    $publish_year = trim($_POST['publish_year'] ?? '');
    $dewey_no     = trim($_POST['dewey_no'] ?? '');
    $call_number  = trim($_POST['call_number'] ?? '');
    $category     = trim($_POST['category'] ?? 'Buku Paket');
    $total_count  = max(1, (int)($_POST['total_count'] ?? 1));
    $userId       = current_user()['id'] ?? null;

    if ($no_induk !== '' && $title !== '' && $isbn !== '') {
        $stmtIns = $pdo->prepare("
            INSERT INTO archives (archive_code, no_induk, isbn, call_number, dewey_no, title, author, publisher, publish_year, category, total_count, available_stock, digitized_by, verified_by, verification_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Terverifikasi')
        ");
        $stmtIns->execute([$archive_code, $no_induk, $isbn, $call_number, $dewey_no, $title, $author, $publisher, $publish_year, $category, $total_count, $total_count, $userId, $userId]);
        header("Location: arsip_buku.php?msg=added");
        exit;
    }
}

// 2. Proses Hapus Data Buku menggunakan PDO
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_buku'])) {
    $stmt = $pdo->prepare("DELETE FROM archives WHERE id=?");
    $stmt->execute([$_POST['id']]);
    header("Location: arsip_buku.php?msg=deleted");
    exit;
}

// 3. Fitur Pencarian & Filter DDC menggunakan PDO
$search = isset($_GET['search']) ? trim($_GET['search']) : (isset($_GET['q']) ? trim($_GET['q']) : '');
$ddc    = isset($_GET['ddc']) ? trim($_GET['ddc']) : '';
$where  = [];
$params = [];

if ($search !== '') {
    $where[] = "(title LIKE ? OR author LIKE ? OR no_induk LIKE ? OR archive_code LIKE ? OR publisher LIKE ?)";
    $searchTerm = "%$search%";
    array_push($params, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
}
if ($ddc !== '') {
    $where[] = "dewey_no LIKE ?";
    $params[] = substr($ddc, 0, 1) . '%';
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
            <span class="text-muted small ms-2 d-none d-md-inline">| Standar Metadata INLISLite & Europeana</span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="ajax_excel_handler.php?action=export_books_xlsx" class="btn btn-sm btn-outline-success rounded-pill px-3" title="Download Data & Template Excel">
                <i class="fa fa-file-excel me-1"></i> Download Excel
            </a>
            <button type="button" class="btn btn-sm btn-success rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalImportExcelBuku">
                <i class="fa fa-file-arrow-up me-1"></i> Upload Excel
            </button>
            <a href="cetak_label.php" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                <i class="fa fa-tags me-1"></i> Cetak Label
            </a>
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
                        <tr>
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
                            <td colspan="7" class="text-center py-3 text-muted">Tidak ada data arsip yang ditemukan.</td>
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
        <form method="POST" class="modal-content">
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
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php render_ddc_datalist(); ?>
<?php require_once 'partials/footer.php'; ?>