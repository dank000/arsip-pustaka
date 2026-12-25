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

$canSeeReminder = in_array(current_user()['role'] ?? '', ['admin', 'petugas'], true);

$rawCompleted = get_setting('completed_archive_ids', '[]');
$completedIds = json_decode($rawCompleted, true);
if (!is_array($completedIds)) $completedIds = [];
$completedIds = array_values(array_unique(array_filter(array_map('intval', $completedIds), fn($v) => $v > 0)));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_mark_complete']) && $canSeeReminder) {
    $targetId = (int)($_POST['archive_id'] ?? 0);
    if ($targetId > 0) {
        if (in_array($targetId, $completedIds, true)) {
            $completedIds = array_values(array_diff($completedIds, [$targetId]));
            $msgFlag = 'unmarked_complete';
        } else {
            $completedIds[] = $targetId;
            $completedIds = array_values(array_unique($completedIds));
            $msgFlag = 'marked_complete';
        }
        $stmtSet = $pdo->prepare("INSERT INTO settings (k, v, updated_at) VALUES ('completed_archive_ids', ?, NOW()) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = NOW()");
        $stmtSet->execute([json_encode($completedIds)]);
        $redir = !empty($_POST['return_incomplete']) ? 'arsip_buku.php?incomplete=1&msg=' . $msgFlag : 'arsip_buku.php?msg=' . $msgFlag;
        header("Location: $redir");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_mark_complete']) && $canSeeReminder) {
    $ids = array_values(array_filter(array_map('intval', $_POST['selected_ids'] ?? []), fn($v) => $v > 0));
    if (!empty($ids)) {
        $completedIds = array_values(array_unique(array_merge($completedIds, $ids)));
        $stmtSet = $pdo->prepare("INSERT INTO settings (k, v, updated_at) VALUES ('completed_archive_ids', ?, NOW()) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = NOW()");
        $stmtSet->execute([json_encode($completedIds)]);
        $redir = !empty($_POST['return_incomplete'])
            ? 'arsip_buku.php?incomplete=1&msg=bulk_marked_complete&count=' . count($ids)
            : 'arsip_buku.php?msg=bulk_marked_complete&count=' . count($ids);
        header("Location: $redir");
        exit;
    }
    header("Location: arsip_buku.php" . (!empty($_POST['return_incomplete']) ? '?incomplete=1' : ''));
    exit;
}

$baseIncompleteCond = "(COALESCE(TRIM(author), '') IN ('', '-') OR COALESCE(TRIM(publisher), '') IN ('', '-') OR COALESCE(TRIM(isbn), '') IN ('', '-') OR COALESCE(TRIM(dewey_no), '') IN ('', '000') OR COALESCE(scan_image_path, '') NOT LIKE '%cover_%')";
$incompleteCond = !empty($completedIds)
    ? "($baseIncompleteCond AND id NOT IN (" . implode(',', $completedIds) . "))"
    : $baseIncompleteCond;
$incompleteCount = 0;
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

$allowedViews = ['input_manual', 'auto_cover', 'batch_cover'];
$reqView  = $_GET['view'] ?? 'list';
$viewMode = in_array($reqView, $allowedViews, true) ? $reqView : 'list';

if ($viewMode === 'input_manual') {
    $pageTitle = 'Input Arsip Buku Manual - Perpustakaan Aksara';
} elseif ($viewMode === 'auto_cover') {
    $pageTitle = 'Auto-Sampul OCR - Perpustakaan Aksara';
} elseif ($viewMode === 'batch_cover') {
    $pageTitle = 'Input Batch Sampul Buku - Perpustakaan Aksara';
}

$stmt = db()->prepare($queryStr);
$stmt->execute($params);
$result = $stmt->fetchAll();

require_once 'partials/header.php';
require_once 'partials/sidebar.php';
?>

<?php if ($viewMode === 'input_manual'): ?>
<main id="main" class="main-content p-4">
    <div class="container-fluid">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h2 class="text-maroon mb-1">Input Arsip Buku Manual</h2>
                <p class="text-muted mb-0">Tambahkan koleksi buku baru ke katalog secara manual beserta gambar sampulnya.</p>
            </div>
            <a href="arsip_buku.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Kembali ke Katalog
            </a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <form method="POST" action="arsip_buku.php" enctype="multipart/form-data">
                    <input type="hidden" name="add_manual" value="1">

                    <div class="mb-4 p-3 border rounded bg-body-tertiary">
                        <label class="form-label fw-semibold mb-2">Gambar Sampul Buku (Opsional)</label>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="position-relative flex-shrink-0">
                                <img id="manualCoverPreview" src="" alt="Preview Sampul" class="rounded border d-none" style="height: 112px; width: 84px; object-fit: cover;">
                                <div id="manualCoverPlaceholder" class="rounded border bg-body d-flex flex-column align-items-center justify-content-center text-muted small" style="height: 112px; width: 84px;">
                                    <i class="fa fa-image fa-lg mb-1 opacity-50"></i>
                                    <span style="font-size: 0.68rem;">Kosong</span>
                                </div>
                            </div>
                            <div class="flex-grow-1">
                                <input type="file" name="cover_image" id="manualCoverInput" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                <div class="form-text small">Format JPG, PNG, atau WEBP (maks. 5 MB).</div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">No. Induk / Inventaris <span class="text-danger">*</span></label>
                            <input type="text" name="no_induk" class="form-control" placeholder="Contoh: 00412/PUST/2026" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">ISBN <span class="text-danger">*</span></label>
                            <input type="text" name="isbn" class="form-control" placeholder="978-602-..." required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Jenis Buku</label>
                            <select name="category" class="form-select">
                                <?php foreach (get_book_categories() as $catOpt): ?>
                                    <option value="<?= esc($catOpt); ?>"><?= esc($catOpt); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Judul Lengkap Buku <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Nama Pengarang</label>
                            <input type="text" name="author" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Penerbit</label>
                            <input type="text" name="publisher" class="form-control">
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Tahun Terbit</label>
                            <input type="text" name="publish_year" value="<?= date('Y'); ?>" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Kode DDC (e-DDC)</label>
                            <input type="text" name="dewey_no" list="ddcList" class="form-control" placeholder="Ketik kode / subjek...">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Nomor Panggil</label>
                            <input type="text" name="call_number" class="form-control" placeholder="510 BUD m">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Jumlah Eksemplar</label>
                            <input type="number" name="total_count" value="1" min="1" class="form-control">
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary px-4">
                            <i class="bi bi-save me-1"></i> Simpan Koleksi
                        </button>
                        <a href="arsip_buku.php" class="btn btn-light border px-4">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</main>

<?php elseif ($viewMode === 'auto_cover'): ?>
<main id="main" class="main-content p-4">
    <div class="container-fluid">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h2 class="text-maroon mb-1">Auto-Sampul OCR</h2>
                <p class="text-muted mb-0">Pencocokan otomatis foto sampul buku dengan koleksi katalog menggunakan Cloud Vision OCR &amp; Levenshtein Distance.</p>
            </div>
            <a href="arsip_buku.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Kembali ke Katalog
            </a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <div id="autoCoverAlert" class="alert py-2 small d-none mb-3"></div>
                <div class="row g-4">
                    <div class="col-md-4 text-center">
                        <div class="border rounded p-3 mb-3 d-flex align-items-center justify-content-center bg-body-tertiary" style="height: 280px; overflow: hidden;">
                            <img id="autoCoverPreview" src="" alt="Preview Sampul" class="img-fluid rounded d-none" style="max-height: 260px; object-fit: contain;">
                            <div id="autoCoverEmpty" class="text-muted small">
                                <i class="fa fa-camera fa-2x mb-2 d-block opacity-50"></i>
                                Pilih / foto sampul depan buku
                            </div>
                        </div>
                        <label for="autoCoverFile" class="btn btn-primary w-100 mb-2">
                            <i class="fa fa-upload me-1"></i> Pilih / Foto Sampul
                        </label>
                        <input type="file" id="autoCoverFile" accept="image/jpeg,image/png,image/webp" capture="environment" class="d-none">
                        <div class="small text-muted">Otomatis membaca judul &amp; mencari buku paling mirip</div>
                    </div>

                    <div class="col-md-8">
                        <div id="autoCoverLoading" class="text-center py-5 d-none">
                            <div class="spinner-border text-primary mb-2"></div>
                            <div class="small fw-semibold">Membaca judul sampul &amp; menghitung kemiripan...</div>
                        </div>

                        <div id="autoCoverResultWrap" class="d-none">
                            <div class="small text-muted mb-3 p-2 px-3 border rounded bg-body-tertiary">
                                <strong>Teks Terbaca di Sampul:</strong>
                                <span id="autoCoverOcrText"></span>
                            </div>

                            <label class="form-label small fw-bold mb-2">Rekomendasi Buku Paling Mirip (Pilih 1):</label>
                            <div id="autoCoverList" class="list-group mb-3"></div>

                            <div class="border-top pt-3">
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

                        <div id="autoCoverIdleHint" class="text-muted small py-5 text-center border rounded bg-body-tertiary">
                            <i class="fa fa-wand-magic-sparkles fa-2x mb-2 d-block opacity-50"></i>
                            Unggah foto sampul buku di sebelah kiri untuk melihat rekomendasi judul buku yang cocok secara otomatis.
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                    <a href="arsip_buku.php" class="btn btn-light border px-4">Kembali</a>
                    <button type="button" id="btnAssignAutoCover" class="btn btn-success px-4 fw-semibold" disabled>
                        <i class="fa fa-check me-1"></i> Pasang Sampul ke Buku Terpilih
                    </button>
                </div>
            </div>
        </div>
    </div>
</main>

<?php elseif ($viewMode === 'batch_cover'): ?>
<main id="main" class="main-content p-4">
    <div class="container-fluid">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h2 class="text-maroon mb-1">Input Batch Buku dari Foto Sampul</h2>
                <p class="text-muted mb-0">Unggah banyak foto sampul sekaligus untuk mengekstrak Judul, Pengarang, Penerbit, dan ISBN secara otomatis (OCR + Levenshtein).</p>
            </div>
            <a href="arsip_buku.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Kembali ke Katalog
            </a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <div id="batchCoverAlert" class="alert py-2 small d-none mb-3"></div>

                <!-- Area Upload & Ketentuan Default Bersama -->
                <div class="row g-2 align-items-end p-3 border rounded bg-body-tertiary mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1">Pilih Foto Sampul (Bisa Banyak Sekaligus)</label>
                        <input type="file" id="batchCoverFiles" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" multiple>
                    </div>
                    <div class="col-md-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold mb-0">Kategori Default</label>
                            <a class="small text-decoration-none" data-bs-toggle="collapse" href="#batchCategoryGuide" role="button" aria-expanded="false" title="Lihat panduan perbedaan kategori buku">
                                <i class="fa fa-circle-question"></i> Panduan
                            </a>
                        </div>
                        <select id="batchCoverDefaultCat" class="form-select form-select-sm">
                            <?php foreach (get_book_categories() as $catOpt): ?>
                                <option value="<?= esc($catOpt); ?>" <?= $catOpt === 'Koleksi Umum' ? 'selected' : ''; ?>><?= esc($catOpt); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small fw-semibold mb-1">Tahun Default</label>
                        <input type="text" id="batchCoverDefaultYear" class="form-control form-control-sm" value="<?= date('Y'); ?>">
                    </div>
                    <div class="col-md-1 col-6">
                        <label class="form-label small fw-semibold mb-1">Eks</label>
                        <input type="number" id="batchCoverDefaultStok" class="form-control form-control-sm" value="1" min="1">
                    </div>
                    <div class="col-md-2 d-grid">
                        <button type="button" id="btnApplyCoverDefaults" class="btn btn-outline-primary btn-sm" title="Terapkan Kategori, Tahun, & Jumlah Eksemplar ke seluruh baris di tabel">
                            <i class="fa fa-check-double me-1"></i> Terapkan Semua
                        </button>
                    </div>
                </div>

                <!-- Panduan Ringkas Kategori (Bisa Dilipat) -->
                <div class="collapse mb-3" id="batchCategoryGuide">
                    <div class="p-2 px-3 border rounded bg-body-tertiary small" style="font-size: 0.78rem;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <strong class="text-primary"><i class="fa fa-book-open me-1"></i> Panduan Singkat Kategori Buku</strong>
                            <button type="button" class="btn-close" style="font-size: 0.6rem;" data-bs-toggle="collapse" data-bs-target="#batchCategoryGuide" aria-label="Tutup"></button>
                        </div>
                        <div class="row g-1">
                            <div class="col-md-6"><strong>Buku Paket:</strong> Buku teks pelajaran wajib siswa.</div>
                            <div class="col-md-6"><strong>Buku Guru:</strong> Buku panduan mengajar khusus guru.</div>
                            <div class="col-md-6"><strong>Buku Modul:</strong> LKS / modul latihan semesteran.</div>
                            <div class="col-md-6"><strong>Ensiklopedia:</strong> Kumpulan pengetahuan tematik/berjilid.</div>
                            <div class="col-md-6"><strong>Referensi:</strong> Kamus, atlas, almanak (rujukan cepat).</div>
                            <div class="col-md-6"><strong>Fiksi:</strong> Cerita rekaan (novel, cerpen, dongeng).</div>
                            <div class="col-md-6"><strong>Non-Fiksi:</strong> Buku literasi/pengayaan berbasis fakta &amp; wawasan.</div>
                            <div class="col-md-6"><strong>Koleksi Umum:</strong> Campuran / di luar 7 kategori di atas.</div>
                        </div>
                    </div>
                </div>

                <!-- Indikator Progres Antrean OCR -->
                <div id="batchCoverProgressWrap" class="mb-3 d-none">
                    <div class="d-flex justify-content-between small mb-1">
                        <span id="batchCoverProgressText" class="fw-semibold text-primary">Memproses foto...</span>
                        <span id="batchCoverProgressPct" class="text-muted">0%</span>
                    </div>
                    <div class="progress" style="height: 6px;">
                        <div id="batchCoverProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%;"></div>
                    </div>
                </div>

                <!-- Toolbar Kapitalisasi & Tabel Pratinjau -->
                <div id="batchCoverTableWrap" class="d-none">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <span class="small text-muted">
                            Periksa hasil ekstraksi tiap sampul di bawah ini. <strong>No. Induk, Kode DDC, &amp; Sampul</strong> terpasang otomatis saat disimpan.
                        </span>
                        <div class="d-flex align-items-center gap-2">
                            <div class="btn-group btn-group-sm" role="group" aria-label="Ubah Kapitalisasi">
                                <button type="button" class="btn btn-outline-secondary py-0 px-2 btn-bc-case" data-case="upper" title="HURUF BESAR SEMUA">AA</button>
                                <button type="button" class="btn btn-outline-secondary py-0 px-2 btn-bc-case" data-case="lower" title="huruf kecil semua">aa</button>
                                <button type="button" class="btn btn-outline-secondary py-0 px-2 btn-bc-case" data-case="title" title="Huruf Besar Awal Kata">Aa</button>
                            </div>
                            <button type="button" id="btnClearBatchCover" class="btn btn-outline-danger btn-sm py-0 px-2">
                                <i class="fa fa-trash-can me-1"></i> Bersihkan
                            </button>
                        </div>
                    </div>
                    <div class="table-responsive border rounded" style="max-height: 55vh; overflow: auto;">
                        <table class="table table-sm table-bordered align-middle mb-0" style="font-size: 0.8rem; min-width: 960px;">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th style="width: 58px;" class="text-center">Sampul</th>
                                    <th style="min-width: 220px;">Judul Buku</th>
                                    <th style="min-width: 155px;">Pengarang</th>
                                    <th style="min-width: 155px;">Penerbit</th>
                                    <th style="min-width: 130px;">Kategori</th>
                                    <th style="width: 75px;">Tahun</th>
                                    <th style="min-width: 120px;">ISBN</th>
                                    <th style="width: 68px;">Eks</th>
                                    <th style="width: 38px;"></th>
                                </tr>
                            </thead>
                            <tbody id="batchCoverBody"></tbody>
                        </table>
                    </div>
                </div>

                <div id="batchCoverEmptyHint" class="text-center text-muted small py-5 border rounded bg-body-tertiary">
                    <i class="fa fa-images fa-2x mb-2 d-block opacity-50"></i>
                    Pilih satu atau beberapa foto sampul buku di atas untuk mengekstrak Judul, Pengarang, dan Penerbit secara otomatis.
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 pt-3 border-top">
                    <span class="small text-muted" id="batchCoverCountInfo">0 buku siap disimpan</span>
                    <div class="d-flex gap-2">
                        <a href="arsip_buku.php" class="btn btn-light border px-4">Batal</a>
                        <button type="button" id="btnSaveBatchCover" class="btn btn-success px-4 fw-semibold" disabled>
                            <i class="fa fa-save me-1"></i> Simpan Semua ke Katalog
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php else: ?>
<main id="main" class="main-content">
    <nav class="top-navbar d-flex justify-content-between align-items-center">
        <div>
            <span class="fw-semibold">Data Katalog Arsip Buku Induk</span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" id="btnOpenBulkDelete" class="btn btn-sm btn-danger rounded-pill px-3 d-none" data-bs-toggle="modal" data-bs-target="#bulkDeleteModal">
                <i class="fa fa-trash-can me-1"></i> Hapus Terpilih (<span id="selectedBookCount">0</span>)
            </button>
            <?php if ($canSeeReminder): ?>
            <button type="button" id="btnOpenBulkComplete" class="btn btn-sm btn-success rounded-pill px-3 d-none" data-bs-toggle="modal" data-bs-target="#bulkCompleteModal">
                <i class="fa fa-check-double me-1"></i> Tandai Lengkap (<span id="selectedCompleteCount">0</span>)
            </button>
            <?php endif; ?>
            <a href="ajax_excel_handler.php?action=export_books_xlsx" class="btn btn-sm btn-outline-success rounded-pill px-3" title="Download Data & Template Excel">
                <i class="fa fa-file-excel me-1"></i> Download Excel
            </a>
            <button type="button" class="btn btn-sm btn-success rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalImportExcelBuku">
                <i class="fa fa-file-arrow-up me-1"></i> Upload Excel
            </button>
            <a href="cetak_label.php" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                <i class="fa fa-tags me-1"></i> Cetak Label
            </a>
            <a href="arsip_buku.php?view=auto_cover" class="btn btn-sm btn-info text-white rounded-pill px-3">
                <i class="fa fa-wand-magic-sparkles me-1"></i> Auto-Sampul OCR
            </a>
            <a href="arsip_buku.php?view=batch_cover" class="btn btn-sm btn-outline-info rounded-pill px-3">
                <i class="fa fa-images me-1"></i> Input Batch Sampul
            </a>
            <a href="arsip_buku.php?view=input_manual" class="btn btn-sm btn-primary rounded-pill px-3">
                <i class="fa fa-plus-circle me-1"></i> Input Manual
            </a>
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
        <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'batch_cover_saved'): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                <i class="fa fa-check-circle me-1"></i> Berhasil menambahkan <strong><?= (int)($_GET['count'] ?? 0); ?></strong> buku beserta sampulnya dari hasil scan sampul!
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
        <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'marked_complete'): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                <i class="fa fa-check-circle me-1"></i> Buku berhasil ditandai sebagai <strong>Lengkap (Final)</strong> dan tidak lagi muncul di pengingat.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'unmarked_complete'): ?>
            <div class="alert alert-info alert-dismissible fade show shadow-sm" role="alert">
                <i class="fa fa-rotate-left me-1"></i> Tanda <strong>Lengkap (Final)</strong> dibatalkan; status kelengkapan kembali dicek otomatis.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'bulk_marked_complete'): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                <i class="fa fa-check-double me-1"></i> Berhasil menandai <strong><?= (int)($_GET['count'] ?? 0); ?></strong> buku terpilih sebagai <strong>Lengkap (Final)</strong>.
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
                            $missingFields = [];
                            if (in_array(trim((string)$row['author']), ['', '-'], true)) $missingFields[] = 'Pengarang';
                            if (in_array(trim((string)$row['publisher']), ['', '-'], true)) $missingFields[] = 'Penerbit';
                            if (in_array(trim((string)$row['isbn']), ['', '-'], true)) $missingFields[] = 'ISBN';
                            if (in_array(trim((string)$row['dewey_no']), ['', '000'], true)) $missingFields[] = 'DDC';
                            if (!str_contains((string)($row['scan_image_path'] ?? ''), 'cover_')) $missingFields[] = 'Sampul';
                            $isMarkedComplete = in_array((int)$row['id'], $completedIds, true);
                            $isBookIncomplete = !empty($missingFields) && !$isMarkedComplete;
                            $missingShort = count($missingFields) <= 2
                                ? implode(', ', $missingFields)
                                : implode(', ', array_slice($missingFields, 0, 2)) . ' +' . (count($missingFields) - 2);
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
                                    <button type="button" class="badge bg-warning text-dark border-0 small" data-bs-toggle="modal" data-bs-target="#detailBukuModal<?= (int)$row['id']; ?>" title="Belum terisi: <?= htmlspecialchars(implode(', ', $missingFields)); ?> (Klik untuk melihat detail atau tandai selesai)">
                                        <i class="fa fa-exclamation-circle me-1"></i>Kurang: <?= htmlspecialchars($missingShort); ?>
                                    </button>
                                <?php elseif ($canSeeReminder && $isMarkedComplete): ?>
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 small" title="Data ditandai sudah final apa adanya">
                                        <i class="fa fa-check-circle me-1"></i>Final
                                    </span>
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
                                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#detailBukuModal<?= (int)$row['id']; ?>" title="Lihat Detail Buku">
                                        <i class="fa fa-eye"></i>
                                    </button>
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

<!-- Modal Detail Buku (Tampilan Rapi & Standar) -->
<?php if (count($result) > 0): ?>
    <?php foreach($result as $row): ?>
    <?php
        $dMissing = [];
        if (in_array(trim((string)$row['author']), ['', '-'], true)) $dMissing[] = 'Pengarang';
        if (in_array(trim((string)$row['publisher']), ['', '-'], true)) $dMissing[] = 'Penerbit';
        if (in_array(trim((string)$row['isbn']), ['', '-'], true)) $dMissing[] = 'ISBN';
        if (in_array(trim((string)$row['dewey_no']), ['', '000'], true)) $dMissing[] = 'DDC';
        if (!str_contains((string)($row['scan_image_path'] ?? ''), 'cover_')) $dMissing[] = 'Sampul';
        $dMarked   = in_array((int)$row['id'], $completedIds, true);
        $hasImgFile = !empty($row['scan_image_path']) && file_exists(__DIR__ . '/' . $row['scan_image_path']);
        $isCoverImg = str_contains((string)($row['scan_image_path'] ?? ''), 'cover_');
    ?>
    <div class="modal fade" id="detailBukuModal<?= (int)$row['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">
                        <i class="fa fa-book-open text-primary me-2"></i> Detail Koleksi Buku
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 align-items-start">
                        <div class="col-md-4 text-center">
                            <div class="border rounded p-2 bg-body-tertiary d-flex align-items-center justify-content-center" style="min-height: 210px;">
                                <?php if ($hasImgFile): ?>
                                    <img src="<?= htmlspecialchars($row['scan_image_path']); ?>"
                                         alt="<?= htmlspecialchars($row['title']); ?>"
                                         class="img-fluid rounded arsip-zoomable-img"
                                         data-title="<?= htmlspecialchars($row['title']); ?>"
                                         title="Klik untuk perbesar gambar"
                                         style="max-height: 240px; object-fit: contain; cursor: zoom-in;">
                                <?php else: ?>
                                    <div class="py-4 text-muted small">
                                        <i class="fa fa-book fa-3x mb-2 d-block opacity-25"></i>
                                        Belum ada gambar sampul
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if ($hasImgFile): ?>
                            <div class="small text-muted mt-1">
                                <?= $isCoverImg ? 'Sampul Buku' : 'Foto Arsip Scan'; ?>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-8">
                            <h5 class="fw-bold mb-1"><?= htmlspecialchars($row['title']); ?></h5>
                            <div class="mb-3 d-flex flex-wrap gap-1">
                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">
                                    <?= htmlspecialchars($row['category'] ?: 'Koleksi Umum'); ?>
                                </span>
                                <span class="badge <?= (int)$row['available_stock'] > 0 ? 'bg-success' : 'bg-secondary'; ?>">
                                    Stok: <?= (int)$row['available_stock']; ?> / <?= (int)$row['total_count']; ?> Eks
                                </span>
                                <?php if (!empty($row['condition_status'])): ?>
                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border">
                                        <?= htmlspecialchars($row['condition_status']); ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <table class="table table-sm table-borderless small mb-2">
                                <tbody>
                                    <tr>
                                        <td class="text-muted" style="width: 34%;">No. Induk / Kode</td>
                                        <td class="fw-semibold"><?= htmlspecialchars($row['no_induk']); ?> <span class="text-muted fw-normal">(<code><?= htmlspecialchars($row['archive_code']); ?></code>)</span></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Pengarang</td>
                                        <td><?= htmlspecialchars($row['author'] ?: '-'); ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Penerbit</td>
                                        <td><?= htmlspecialchars($row['publisher'] ?: '-'); ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Tahun / Kota Terbit</td>
                                        <td>
                                            <?= htmlspecialchars($row['publish_year'] ?: '-'); ?>
                                            <?= !empty($row['publish_location']) ? ' • ' . htmlspecialchars($row['publish_location']) : ''; ?>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">ISBN / ISSN</td>
                                        <td><?= htmlspecialchars($row['isbn'] ?: '-'); ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Klasifikasi DDC</td>
                                        <td><?= htmlspecialchars($row['dewey_no'] ?: '-'); ?><?= !empty($row['call_number']) ? ' • No. Panggil: <code>' . htmlspecialchars($row['call_number']) . '</code>' : ''; ?></td>
                                    </tr>
                                </tbody>
                            </table>

                            <?php if ($canSeeReminder && !empty($dMissing)): ?>
                                <?php if (!$dMarked): ?>
                                    <div class="border border-warning rounded p-2 bg-warning bg-opacity-10 d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                                        <div class="small">
                                            <i class="fa fa-exclamation-circle text-warning me-1"></i>
                                            <strong>Belum terisi:</strong> <?= htmlspecialchars(implode(', ', $dMissing)); ?>
                                        </div>
                                        <form method="POST" class="m-0">
                                            <input type="hidden" name="toggle_mark_complete" value="1">
                                            <input type="hidden" name="archive_id" value="<?= (int)$row['id']; ?>">
                                            <?php if ($onlyIncomp): ?><input type="hidden" name="return_incomplete" value="1"><?php endif; ?>
                                            <button type="submit" class="btn btn-sm btn-success py-0 px-2" title="Tandai data ini sudah final apa adanya agar tidak muncul di pengingat">
                                                <i class="fa fa-check me-1"></i> Tandai Sudah Lengkap
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <div class="border border-success rounded p-2 bg-success bg-opacity-10 d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                                        <div class="small text-success">
                                            <i class="fa fa-check-circle me-1"></i>
                                            Ditandai <strong>Lengkap (Final)</strong> apa adanya.
                                        </div>
                                        <form method="POST" class="m-0">
                                            <input type="hidden" name="toggle_mark_complete" value="1">
                                            <input type="hidden" name="archive_id" value="<?= (int)$row['id']; ?>">
                                            <?php if ($onlyIncomp): ?><input type="hidden" name="return_incomplete" value="1"><?php endif; ?>
                                            <button type="submit" class="btn btn-sm btn-outline-secondary py-0 px-2">
                                                <i class="fa fa-rotate-left me-1"></i> Batalkan Tanda
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="edit_buku.php?id=<?= (int)$row['id']; ?>" class="btn btn-warning btn-sm px-3">
                        <i class="fa fa-pen me-1"></i> Edit Buku
                    </a>
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php endif; ?>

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

<!-- Pop-up Lightbox Pratinjau Sampul + Zoom & Seleksi Teks OCR -->
<style>
  .lb-ocr-box {
    position: absolute;
    background: rgba(59, 130, 246, 0.16);
    border: 1px solid rgba(59, 130, 246, 0.5);
    border-radius: 2px;
    cursor: pointer;
    transition: background 120ms ease, border-color 120ms ease;
  }
  .lb-ocr-box:hover {
    background: rgba(59, 130, 246, 0.32);
    border-color: #2563eb;
  }
  .lb-ocr-box.selected {
    background: rgba(16, 185, 129, 0.36);
    border: 1.5px solid #10b981;
  }
  .lb-suggest-box {
    position: absolute;
    bottom: calc(100% + 4px);
    left: 0;
    right: 0;
    z-index: 1095;
    max-height: 195px;
    overflow-y: auto;
    font-size: 0.82rem;
  }
  .lb-suggest-item {
    padding: 5px 10px;
    cursor: pointer;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
  }
  .lb-suggest-item:hover {
    background-color: var(--bs-tertiary-bg);
  }
  .lb-suggest-item.active {
    background-color: var(--bs-primary);
    color: #fff;
  }
  .lb-suggest-item.active .lb-suggest-hint {
    color: rgba(255, 255, 255, 0.85) !important;
  }
  .lb-suggest-del {
    border: 0;
    background: transparent;
    color: var(--bs-secondary-color);
    padding: 0 4px;
    line-height: 1.2;
    border-radius: 4px;
    font-size: 0.78rem;
    cursor: pointer;
    opacity: 0.65;
    transition: opacity 120ms ease, background-color 120ms ease, color 120ms ease;
  }
  .lb-suggest-del:hover {
    opacity: 1;
    background-color: rgba(220, 53, 69, 0.14);
    color: #dc3545;
  }
  .lb-suggest-item.active .lb-suggest-del {
    color: rgba(255, 255, 255, 0.85);
  }
  .lb-suggest-item.active .lb-suggest-del:hover {
    background-color: rgba(255, 255, 255, 0.22);
    color: #fff;
  }
  .lb-modal-card {
    width: min(940px, 95vw);
    max-height: 94vh;
    border-radius: 14px;
    overflow: hidden;
  }
  .lb-side-nav {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    z-index: 10;
    width: 40px;
    height: 54px;
    border-radius: 12px;
    border: 1px solid rgba(255, 255, 255, 0.22);
    background: rgba(15, 23, 42, 0.34);
    color: rgba(255, 255, 255, 0.88);
    backdrop-filter: blur(6px);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    opacity: 0.62;
    transition: opacity 180ms ease, background-color 180ms ease, transform 180ms ease, box-shadow 180ms ease;
  }
  .lb-side-nav.lb-prev { left: 12px; }
  .lb-side-nav.lb-next { right: 12px; }
  .lb-side-nav:hover:not(:disabled) {
    opacity: 1;
    background: rgba(37, 99, 235, 0.92);
    color: #fff;
    border-color: rgba(147, 197, 253, 0.7);
    transform: translateY(-50%) scale(1.06);
    box-shadow: 0 6px 18px rgba(37, 99, 235, 0.35);
  }
  .lb-side-nav:disabled {
    opacity: 0.16;
    cursor: not-allowed;
  }
  .lb-meta-chip {
    cursor: pointer;
    border: 1px solid var(--bs-border-color);
    border-radius: 8px;
    padding: 5px 9px;
    background: var(--bs-body-bg);
    transition: border-color 150ms ease, background-color 150ms ease, box-shadow 150ms ease;
  }
  .lb-meta-chip:hover {
    border-color: rgba(var(--bs-primary-rgb), 0.5);
  }
  .lb-meta-chip.is-target {
    border-color: var(--bs-primary);
    background: rgba(var(--bs-primary-rgb), 0.08);
    box-shadow: 0 0 0 1px rgba(var(--bs-primary-rgb), 0.2);
  }
  .lb-meta-chip.is-flash {
    border-color: #10b981 !important;
    background: rgba(16, 185, 129, 0.14) !important;
  }
  .btn-lb-assign {
    border-radius: 999px;
    font-size: 0.76rem;
    font-weight: 600;
    padding: 3px 11px;
  }
  .btn-lb-assign.active {
    box-shadow: 0 2px 8px rgba(var(--bs-primary-rgb), 0.28);
  }
  #lbScrollWrap.can-pan { cursor: grab; }
  #lbScrollWrap.is-panning { cursor: grabbing; user-select: none; }
  #lbImgStage.can-select { cursor: crosshair; }
  .lb-drag-marquee {
    position: absolute;
    border: 1.5px dashed #2563eb;
    background: rgba(59, 130, 246, 0.22);
    border-radius: 3px;
    pointer-events: none;
    z-index: 8;
    display: none;
  }
</style>
<?php
$lbSuggestItems = [];
try {
    $acPdo    = db();
    $pubRows  = $acPdo->query("SELECT DISTINCT TRIM(publisher) FROM archives WHERE publisher IS NOT NULL AND TRIM(publisher) NOT IN ('', '-') ORDER BY publisher ASC LIMIT 1000")->fetchAll(PDO::FETCH_COLUMN);
    $authRows = $acPdo->query("SELECT DISTINCT TRIM(author) FROM archives WHERE author IS NOT NULL AND TRIM(author) NOT IN ('', '-') ORDER BY author ASC LIMIT 1000")->fetchAll(PDO::FETCH_COLUMN);
    $dictRows = $acPdo->query("SELECT DISTINCT TRIM(word) FROM master_dictionary WHERE field_type IN ('penerbit', 'pengarang') AND CHAR_LENGTH(TRIM(word)) >= 3 ORDER BY word ASC LIMIT 1000")->fetchAll(PDO::FETCH_COLUMN);
    $seenLow  = [];
    foreach (array_merge($pubRows, $authRows, $dictRows) as $it) {
        $cleanIt = trim(preg_replace('/\s+/', ' ', (string)$it));
        $k = mb_strtolower($cleanIt, 'UTF-8');
        if ($cleanIt !== '' && $cleanIt !== '-' && !isset($seenLow[$k])) {
            $seenLow[$k] = true;
            $lbSuggestItems[] = $cleanIt;
        }
    }
} catch (Throwable $e) {
    $lbSuggestItems = [];
}
?>
<div id="batchCoverLightbox" class="d-none position-fixed top-0 start-0 w-100 h-100 align-items-center justify-content-center p-3" style="z-index: 1080; background: rgba(15, 23, 42, 0.78); backdrop-filter: blur(4px);">
    <div class="lb-modal-card bg-body border shadow-lg d-flex flex-column">
        <!-- Header Lightbox -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 border-bottom bg-body-tertiary">
            <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary bg-opacity-10 text-primary flex-shrink-0" style="width: 28px; height: 28px;">
                    <i class="fa fa-book-open" style="font-size: 0.78rem;"></i>
                </span>
                <span id="lbCounterBadge" class="badge rounded-pill text-bg-primary bg-opacity-75 d-none flex-shrink-0" style="font-size: 0.7rem;">1 / 1</span>
                <span id="batchCoverLightboxTitle" class="small fw-bold text-truncate" style="cursor: pointer;" title="Klik untuk memilih target Judul">Pratinjau Sampul</span>
            </div>
            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                <div class="btn-group btn-group-sm shadow-sm">
                    <button type="button" id="btnLbZoomOut" class="btn btn-outline-secondary py-0 px-2" title="Perkecil"><i class="fa fa-magnifying-glass-minus"></i></button>
                    <button type="button" id="btnLbZoomReset" class="btn btn-outline-secondary py-0 px-2 fw-semibold" style="min-width: 50px; font-size: 0.74rem;">100%</button>
                    <button type="button" id="btnLbZoomIn" class="btn btn-outline-secondary py-0 px-2" title="Perbesar"><i class="fa fa-magnifying-glass-plus"></i></button>
                </div>
                <button type="button" id="btnLbRotateBoxes" class="btn btn-sm btn-outline-secondary py-0 px-2 d-none" title="Putar Orientasi Kotak OCR 90° jika tidak sejajar">
                    <i class="fa fa-rotate-right"></i>
                </button>
                <button type="button" id="btnLbToggleBoxes" class="btn btn-sm btn-outline-primary py-0 px-2 d-none active" title="Tampilkan / Sembunyikan Kotak Teks OCR">
                    <i class="fa fa-vector-square"></i>
                </button>
                <button type="button" id="btnCloseCoverLightbox" class="btn-close ms-2" aria-label="Tutup"></button>
            </div>
        </div>

        <!-- Area Pratinjau Gambar + Tombol Navigasi Sisi Kiri & Kanan -->
        <div class="position-relative flex-grow-1 bg-body-tertiary">
            <button type="button" id="btnLbPrev" class="lb-side-nav lb-prev d-none" title="Buku Sebelumnya">
                <i class="fa fa-chevron-left fa-lg"></i>
            </button>
            <button type="button" id="btnLbNext" class="lb-side-nav lb-next d-none" title="Buku Berikutnya">
                <i class="fa fa-chevron-right fa-lg"></i>
            </button>

            <div id="lbScrollWrap" class="text-center overflow-auto p-3" style="max-height: 62vh;">
                <div id="lbImgStage" class="position-relative d-inline-block text-start shadow-sm rounded">
                    <img id="batchCoverLightboxImg" src="" alt="Pratinjau Sampul Besar" draggable="false" class="rounded d-block" style="height: 56vh; width: auto; max-width: none; user-select: none;">
                    <div id="batchCoverOcrLayer" class="position-absolute top-0 start-0 w-100 h-100"></div>
                    <div id="lbDragMarquee" class="lb-drag-marquee"></div>
                </div>
            </div>
        </div>

        <!-- Panel Metadata & Input Cepat OCR -->
        <div id="lbOcrActionBar" class="d-none px-3 py-2 border-top bg-body">
            <div class="row g-2 mb-2" style="font-size: 0.76rem;">
                <div class="col-md-4">
                    <div class="lb-meta-chip text-truncate" id="lbPrevAuthorWrap" data-target=".bc-author">
                        <i class="fa fa-user-pen text-info me-1"></i><span class="text-muted">Pengarang:</span> <strong id="lbPrevAuthor">-</strong>
                    </div>
                </div>
                <div class="col-md-5">
                    <div class="lb-meta-chip text-truncate" id="lbPrevPublisherWrap" data-target=".bc-publisher">
                        <i class="fa fa-building text-success me-1"></i><span class="text-muted">Penerbit:</span> <strong id="lbPrevPublisher">-</strong>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="lb-meta-chip text-truncate" id="lbPrevIsbnWrap" data-target=".bc-isbn">
                        <i class="fa fa-barcode text-secondary me-1"></i><span class="text-muted">ISBN:</span> <strong id="lbPrevIsbn">-</strong>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="d-flex flex-wrap gap-1 flex-shrink-0">
                    <button type="button" class="btn btn-sm btn-outline-primary btn-lb-assign" data-target=".bc-title" data-label="Judul">Judul</button>
                    <button type="button" class="btn btn-sm btn-outline-info btn-lb-assign" data-target=".bc-author" data-label="Pengarang">Pengarang</button>
                    <button type="button" class="btn btn-sm btn-outline-success btn-lb-assign" data-target=".bc-publisher" data-label="Penerbit">Penerbit</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-lb-assign" data-target=".bc-isbn" data-label="ISBN">ISBN</button>
                </div>
                <div class="position-relative flex-grow-1" style="min-width: 240px;">
                    <div id="lbSuggestBox" class="lb-suggest-box d-none bg-body border rounded-3 shadow py-1"></div>
                    <div class="input-group input-group-sm">
                        <span id="lbTargetBadge" class="input-group-text fw-semibold text-primary bg-primary bg-opacity-10 border-primary border-opacity-25">Pengarang</span>
                        <input type="text" id="lbSelectedTextInput" class="form-control form-control-sm" autocomplete="off" placeholder="Klik kata di sampul atau ketik, lalu Enter...">
                        <button type="button" class="btn btn-outline-secondary px-2 btn-lb-case" data-case="upper" title="HURUF BESAR SEMUA (UPPERCASE)">AA</button>
                        <button type="button" class="btn btn-outline-secondary px-2 btn-lb-case" data-case="lower" title="huruf kecil semua (lowercase)">aa</button>
                        <button type="button" class="btn btn-outline-secondary px-2 btn-lb-case" data-case="title" title="Huruf Besar Awal Kata (Proper Case)">Aa</button>
                        <button type="button" id="btnLbApplyTarget" class="btn btn-primary px-2" title="Isi ke target aktif (Enter)"><i class="fa fa-turn-down fa-rotate-90"></i></button>
                        <button type="button" id="btnLbClearSel" class="btn btn-outline-secondary" title="Bersihkan"><i class="fa fa-eraser"></i></button>
                        <button type="button" id="btnLbCopySel" class="btn btn-outline-secondary" title="Salin"><i class="fa fa-copy"></i></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const filesInput   = document.getElementById('batchCoverFiles');
    const defCat       = document.getElementById('batchCoverDefaultCat');
    const defYear      = document.getElementById('batchCoverDefaultYear');
    const defStok      = document.getElementById('batchCoverDefaultStok');
    const btnApplyDef  = document.getElementById('btnApplyCoverDefaults');
    const progWrap     = document.getElementById('batchCoverProgressWrap');
    const progText     = document.getElementById('batchCoverProgressText');
    const progPct      = document.getElementById('batchCoverProgressPct');
    const progBar      = document.getElementById('batchCoverProgressBar');
    const tableWrap    = document.getElementById('batchCoverTableWrap');
    const emptyHint    = document.getElementById('batchCoverEmptyHint');
    const tbody        = document.getElementById('batchCoverBody');
    const alertEl      = document.getElementById('batchCoverAlert');
    const btnSave      = document.getElementById('btnSaveBatchCover');
    const btnClear     = document.getElementById('btnClearBatchCover');
    const countInfo    = document.getElementById('batchCoverCountInfo');

    const categoryOptionsHtml = defCat
        ? Array.from(defCat.options)
            .map(o => `<option value="${o.value.replace(/"/g, '&quot;')}">${o.textContent}</option>`)
            .join('')
        : '';

    function escBc(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }

    function updateBatchCoverState() {
        const count = tbody.querySelectorAll('tr').length;
        countInfo.textContent = count + ' buku siap disimpan';
        btnSave.disabled = count === 0;
        tableWrap.classList.toggle('d-none', count === 0);
        emptyHint.classList.toggle('d-none', count > 0);
    }

    function appendCoverRow(item) {
        const tr = document.createElement('tr');
        tr.dataset.coverPath = item.cover_path || '';
        tr.dataset.rawText = item.raw_text || '';
        tr.dataset.correctedText = item.corrected_text || '';
        tr.dataset.avgSimilarity = item.avg_similarity ?? 100;
        tr._ocrBoxes = Array.isArray(item.ocr_boxes) ? item.ocr_boxes : [];

        tr.innerHTML = `
            <td class="text-center p-1">
                <img src="${escBc(item.cover_path)}" alt="Sampul" class="rounded border bc-thumb-preview" title="Klik untuk perbesar sampul" style="width: 44px; height: 58px; object-fit: cover; cursor: zoom-in;">
            </td>
            <td><input type="text" class="form-control form-control-sm bc-title fw-semibold" value="${escBc(item.title)}"></td>
            <td><input type="text" class="form-control form-control-sm bc-author" value="${escBc(item.author)}"></td>
            <td><input type="text" class="form-control form-control-sm bc-publisher" value="${escBc(item.publisher)}"></td>
            <td><select class="form-select form-select-sm bc-category">${categoryOptionsHtml}</select></td>
            <td><input type="text" class="form-control form-control-sm bc-year" value="${escBc(item.publish_year || defYear.value)}"></td>
            <td><input type="text" class="form-control form-control-sm bc-isbn" maxlength="30" value="${escBc(item.isbn || '-')}"></td>
            <td><input type="number" min="1" class="form-control form-control-sm bc-stok" value="${Math.max(1, parseInt(defStok.value, 10) || 1)}"></td>
            <td class="text-center">
                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 bc-del" title="Hapus Baris"><i class="fa fa-times"></i></button>
            </td>
        `;
        tr.querySelector('.bc-category').value = defCat.value;
        tr.querySelector('.bc-thumb-preview').addEventListener('click', () => {
            const titleNow = tr.querySelector('.bc-title').value.trim() || 'Pratinjau Sampul';
            openCoverLightbox(item.cover_path, titleNow, tr);
        });
        tr.querySelector('.bc-del').addEventListener('click', () => {
            if (window.AksaraMotion) {
                window.AksaraMotion.exitAndRemove(tr, updateBatchCoverState);
            } else {
                tr.remove();
                updateBatchCoverState();
            }
        });
        tr.classList.add('motion-stagger-in');
        tbody.appendChild(tr);
        updateBatchCoverState();
    }

    const lightboxEl       = document.getElementById('batchCoverLightbox');
    const lightboxImg      = document.getElementById('batchCoverLightboxImg');
    const lightboxTitle    = document.getElementById('batchCoverLightboxTitle');
    const btnCloseLb       = document.getElementById('btnCloseCoverLightbox');
    const lbOcrLayer       = document.getElementById('batchCoverOcrLayer');
    const lbActionBar      = document.getElementById('lbOcrActionBar');
    const lbSelectedInput  = document.getElementById('lbSelectedTextInput');
    const btnLbZoomIn      = document.getElementById('btnLbZoomIn');
    const btnLbZoomOut     = document.getElementById('btnLbZoomOut');
    const btnLbZoomReset   = document.getElementById('btnLbZoomReset');
    const btnLbToggleBoxes = document.getElementById('btnLbToggleBoxes');
    const btnLbClearSel    = document.getElementById('btnLbClearSel');
    const btnLbCopySel     = document.getElementById('btnLbCopySel');
    const lbCounterBadge   = document.getElementById('lbCounterBadge');
    const btnLbPrev        = document.getElementById('btnLbPrev');
    const btnLbNext        = document.getElementById('btnLbNext');
    const lbPrevAuthor     = document.getElementById('lbPrevAuthor');
    const lbPrevPublisher  = document.getElementById('lbPrevPublisher');
    const lbPrevIsbn       = document.getElementById('lbPrevIsbn');
    const lbTargetBadge    = document.getElementById('lbTargetBadge');
    const btnLbApplyTarget = document.getElementById('btnLbApplyTarget');

    let lbActiveRow = null;
    let lbZoom = 1.0;
    let lbSelectedWords = [];
    let lbManualEdited = false;
    let lbActiveTarget = '.bc-author';
    const lbTargetLabels = {
        '.bc-title': 'Judul',
        '.bc-author': 'Pengarang',
        '.bc-publisher': 'Penerbit',
        '.bc-isbn': 'ISBN'
    };

    const lbSuggestBox = document.getElementById('lbSuggestBox');
    const LB_SUGGEST_STORAGE_KEY = 'aksara_lb_suggest_pool';
    const LB_SUGGEST_HIDDEN_KEY  = 'aksara_lb_suggest_hidden';
    const lbDbSuggestItems = <?php echo json_encode($lbSuggestItems, JSON_UNESCAPED_UNICODE); ?>;
    let lbLocalSuggestItems = [];
    let lbHiddenSuggestSet = new Set();
    try {
        const savedRaw = localStorage.getItem(LB_SUGGEST_STORAGE_KEY);
        const parsed = savedRaw ? JSON.parse(savedRaw) : [];
        if (Array.isArray(parsed)) lbLocalSuggestItems = parsed;

        const hiddenRaw = localStorage.getItem(LB_SUGGEST_HIDDEN_KEY);
        const parsedHidden = hiddenRaw ? JSON.parse(hiddenRaw) : [];
        if (Array.isArray(parsedHidden)) {
            parsedHidden.forEach(w => lbHiddenSuggestSet.add(String(w).toLowerCase()));
        }
    } catch (e) {
        lbLocalSuggestItems = [];
        lbHiddenSuggestSet = new Set();
    }

    const lbSuggestPool = [];
    (function initLbSuggestPool() {
        const seen = new Set();
        [...lbLocalSuggestItems, ...lbDbSuggestItems].forEach(it => {
            const clean = String(it || '').trim().replace(/\s+/g, ' ');
            const low = clean.toLowerCase();
            if (clean.length >= 3 && clean !== '-' && !seen.has(low) && !lbHiddenSuggestSet.has(low)) {
                seen.add(low);
                lbSuggestPool.push(clean);
            }
        });
    })();

    let lbSuggestMatches = [];
    let lbSuggestActiveIdx = -1;

    function saveLbHiddenSuggest() {
        try {
            localStorage.setItem(LB_SUGGEST_HIDDEN_KEY, JSON.stringify(Array.from(lbHiddenSuggestSet)));
        } catch (e) {}
    }

    function removeFromLbSuggestPool(val) {
        const low = String(val || '').trim().replace(/\s+/g, ' ').toLowerCase();
        if (!low) return;

        for (let i = lbSuggestPool.length - 1; i >= 0; i--) {
            if (lbSuggestPool[i].toLowerCase() === low) lbSuggestPool.splice(i, 1);
        }
        lbLocalSuggestItems = lbLocalSuggestItems.filter(item => String(item).trim().replace(/\s+/g, ' ').toLowerCase() !== low);
        try {
            localStorage.setItem(LB_SUGGEST_STORAGE_KEY, JSON.stringify(lbLocalSuggestItems));
        } catch (e) {}

        lbHiddenSuggestSet.add(low);
        saveLbHiddenSuggest();
        renderLbSuggest(lbSelectedInput?.value || '');
    }

    function addToLbSuggestPool(val) {
        const clean = String(val || '').trim().replace(/\s+/g, ' ');
        if (clean.length < 3 || clean === '-') return;
        const low = clean.toLowerCase();
        if (lbHiddenSuggestSet.has(low)) {
            lbHiddenSuggestSet.delete(low);
            saveLbHiddenSuggest();
        }
        if (!lbSuggestPool.some(item => item.toLowerCase() === low)) {
            lbSuggestPool.unshift(clean);
        }
        if (!lbLocalSuggestItems.some(item => String(item).toLowerCase() === low)) {
            lbLocalSuggestItems.unshift(clean);
            if (lbLocalSuggestItems.length > 500) lbLocalSuggestItems.length = 500;
            try {
                localStorage.setItem(LB_SUGGEST_STORAGE_KEY, JSON.stringify(lbLocalSuggestItems));
            } catch (e) {}
        }
    }

    function hideLbSuggest() {
        lbSuggestMatches = [];
        lbSuggestActiveIdx = -1;
        if (lbSuggestBox) {
            lbSuggestBox.classList.add('d-none');
            lbSuggestBox.innerHTML = '';
        }
    }

    function applyLbSuggest(idx) {
        if (idx < 0 || idx >= lbSuggestMatches.length) return;
        lbSelectedInput.value = lbSuggestMatches[idx];
        lbManualEdited = true;
        hideLbSuggest();
        lbSelectedInput.focus();
    }

    function renderLbSuggest(query) {
        if (!lbSuggestBox) return;
        const q = String(query || '').trim().toLowerCase();
        if (q.length < 2) { hideLbSuggest(); return; }

        const starts = [];
        const contains = [];
        for (const item of lbSuggestPool) {
            const low = item.toLowerCase();
            if (low === q) continue;
            if (low.startsWith(q)) starts.push(item);
            else if (low.includes(q)) contains.push(item);
        }

        lbSuggestMatches = starts.concat(contains).slice(0, 8);
        if (!lbSuggestMatches.length) { hideLbSuggest(); return; }

        lbSuggestActiveIdx = 0;
        lbSuggestBox.innerHTML = '';
        lbSuggestMatches.forEach((text, idx) => {
            const row = document.createElement('div');
            row.className = 'lb-suggest-item' + (idx === 0 ? ' active' : '');
            const spanTxt = document.createElement('span');
            spanTxt.className = 'text-truncate';
            spanTxt.textContent = text;
            const rightWrap = document.createElement('span');
            rightWrap.className = 'd-flex align-items-center gap-1 flex-shrink-0';

            const spanHint = document.createElement('span');
            spanHint.className = 'lb-suggest-hint small text-muted';
            spanHint.style.fontSize = '0.7rem';
            spanHint.textContent = idx === 0 ? 'Tab' : '';

            const btnDel = document.createElement('button');
            btnDel.type = 'button';
            btnDel.className = 'lb-suggest-del';
            btnDel.title = 'Hapus dari daftar saran autofill';
            btnDel.innerHTML = '<i class="fa fa-xmark"></i>';
            btnDel.addEventListener('mousedown', function (ev) {
                ev.preventDefault();
                ev.stopPropagation();
                removeFromLbSuggestPool(text);
            });

            rightWrap.appendChild(spanHint);
            rightWrap.appendChild(btnDel);

            row.appendChild(spanTxt);
            row.appendChild(rightWrap);

            row.addEventListener('mousedown', function (ev) {
                ev.preventDefault();
                applyLbSuggest(idx);
            });
            lbSuggestBox.appendChild(row);
        });
        lbSuggestBox.classList.remove('d-none');
    }

    function updateLbSuggestHighlight() {
        const items = lbSuggestBox?.querySelectorAll('.lb-suggest-item') || [];
        items.forEach((el, i) => {
            const isAct = i === lbSuggestActiveIdx;
            el.classList.toggle('active', isAct);
            const hint = el.querySelector('.lb-suggest-hint');
            if (hint) hint.textContent = isAct ? 'Tab' : '';
            if (isAct) el.scrollIntoView({ block: 'nearest' });
        });
    }

    lightboxEl?.addEventListener('focusin', function (e) {
        e.stopPropagation();
    });
    lbSelectedInput?.addEventListener('input', function () {
        lbManualEdited = true;
        renderLbSuggest(this.value);
    });
    function setLbActiveTarget(targetSel, focusInput = true) {
        if (!lbTargetLabels[targetSel]) return;
        lbActiveTarget = targetSel;
        if (lbTargetBadge) lbTargetBadge.textContent = lbTargetLabels[targetSel];
        document.querySelectorAll('.btn-lb-assign').forEach(b => {
            b.classList.toggle('active', b.dataset.target === targetSel);
        });
        document.querySelectorAll('.lb-meta-chip').forEach(chip => {
            chip.classList.toggle('is-target', chip.dataset.target === targetSel);
        });
        if (focusInput && lbSelectedInput) {
            lbSelectedInput.focus();
        }
    }

    function applyToLbTarget(targetSel = lbActiveTarget) {
        const val = lbSelectedInput.value.trim();
        if (!val || !lbActiveRow) return false;
        const targetInput = lbActiveRow.querySelector(targetSel);
        if (!targetInput) return false;

        targetInput.value = val;
        if (targetSel === '.bc-author' || targetSel === '.bc-publisher') {
            addToLbSuggestPool(val);
        }
        hideLbSuggest();
        syncLbMetaPreview();
        clearLbSelection();

        const chip = document.querySelector('.lb-meta-chip[data-target="' + targetSel + '"]');
        if (chip) {
            chip.classList.add('is-flash');
            setTimeout(() => chip.classList.remove('is-flash'), 650);
        }
        if (btnLbApplyTarget) {
            const oldHtml = btnLbApplyTarget.innerHTML;
            btnLbApplyTarget.classList.replace('btn-primary', 'btn-success');
            btnLbApplyTarget.innerHTML = '<i class="fa fa-check"></i>';
            setTimeout(() => {
                btnLbApplyTarget.classList.replace('btn-success', 'btn-primary');
                btnLbApplyTarget.innerHTML = oldHtml;
            }, 650);
        }
        return true;
    }

    lbSelectedInput?.addEventListener('keydown', function (e) {
        if (lbSuggestMatches.length) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                lbSuggestActiveIdx = (lbSuggestActiveIdx + 1) % lbSuggestMatches.length;
                updateLbSuggestHighlight();
                return;
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                lbSuggestActiveIdx = (lbSuggestActiveIdx - 1 + lbSuggestMatches.length) % lbSuggestMatches.length;
                updateLbSuggestHighlight();
                return;
            } else if (e.key === 'Tab' || e.key === 'Enter') {
                e.preventDefault();
                applyLbSuggest(lbSuggestActiveIdx >= 0 ? lbSuggestActiveIdx : 0);
                return;
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                hideLbSuggest();
                return;
            }
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            applyToLbTarget();
        }
    });
    lbSelectedInput?.addEventListener('blur', function () {
        setTimeout(hideLbSuggest, 120);
    });

    const lbScrollWrap = document.getElementById('lbScrollWrap');

    function applyLbZoom() {
        lightboxImg.style.height = (56 * lbZoom) + 'vh';
        btnLbZoomReset.textContent = Math.round(lbZoom * 100) + '%';
        lbScrollWrap?.classList.toggle('can-pan', lbZoom > 1.0);
    }

    function syncLbMetaPreview() {
        if (!lbActiveRow) return;
        const tVal = lbActiveRow.querySelector('.bc-title')?.value.trim() || 'Pratinjau Sampul';
        const aVal = lbActiveRow.querySelector('.bc-author')?.value.trim() || '-';
        const pVal = lbActiveRow.querySelector('.bc-publisher')?.value.trim() || '-';
        const iVal = lbActiveRow.querySelector('.bc-isbn')?.value.trim() || '-';

        lightboxTitle.textContent = tVal;
        if (lbPrevAuthor) { lbPrevAuthor.textContent = aVal; lbPrevAuthor.parentElement.title = 'Pengarang: ' + aVal; }
        if (lbPrevPublisher) { lbPrevPublisher.textContent = pVal; lbPrevPublisher.parentElement.title = 'Penerbit: ' + pVal; }
        if (lbPrevIsbn) { lbPrevIsbn.textContent = iVal; lbPrevIsbn.parentElement.title = 'ISBN: ' + iVal; }
    }

    function clearLbSelection() {
        lbSelectedWords = [];
        lbManualEdited = false;
        lbSelectedInput.value = '';
        lbOcrLayer.querySelectorAll('.lb-ocr-box.selected').forEach(b => b.classList.remove('selected'));
    }

    function renderLbOcrBoxes(boxes) {
        lbOcrLayer.innerHTML = '';
        clearLbSelection();
        if (!Array.isArray(boxes) || !boxes.length) return;
        boxes.forEach((b, idx) => {
            const div = document.createElement('div');
            div.className = 'lb-ocr-box';
            div.style.left = b.x + '%';
            div.style.top = b.y + '%';
            div.style.width = b.w + '%';
            div.style.height = b.h + '%';
            div.title = b.text;
            div.dataset.idx = idx;
            div.addEventListener('click', function (ev) {
                ev.stopPropagation();
                const existingPos = lbSelectedWords.findIndex(item => item.idx === idx);
                if (existingPos !== -1) {
                    lbSelectedWords.splice(existingPos, 1);
                    div.classList.remove('selected');
                    if (!lbManualEdited) {
                        lbSelectedInput.value = lbSelectedWords.map(item => item.text).join(' ');
                    }
                } else {
                    lbSelectedWords.push({ idx, text: b.text });
                    div.classList.add('selected');
                    if (lbManualEdited) {
                        const cur = lbSelectedInput.value.trim();
                        lbSelectedInput.value = cur ? (cur + ' ' + b.text) : b.text;
                    } else {
                        lbSelectedInput.value = lbSelectedWords.map(item => item.text).join(' ');
                    }
                }
            });
            lbOcrLayer.appendChild(div);
        });
    }

    function openCoverLightbox(src, title, rowEl = null) {
        if (!lightboxEl || !src) return;
        lbActiveRow = rowEl;
        lbZoom = 1.0;
        applyLbZoom();

        lightboxImg.src = src;
        lightboxTitle.textContent = title || 'Pratinjau Sampul';
        syncLbMetaPreview();

        const boxes = rowEl && Array.isArray(rowEl._ocrBoxes) ? rowEl._ocrBoxes : [];
        const hasBoxes = boxes.length > 0;
        renderLbOcrBoxes(boxes);
        lbOcrLayer.classList.toggle('d-none', !hasBoxes);
        document.getElementById('lbImgStage')?.classList.toggle('can-select', hasBoxes);
        btnLbToggleBoxes.classList.toggle('d-none', !hasBoxes);
        btnLbToggleBoxes.classList.toggle('active', hasBoxes);
        document.getElementById('btnLbRotateBoxes')?.classList.toggle('d-none', !hasBoxes);
        lbActionBar.classList.toggle('d-none', !rowEl);
        btnLbPrev.classList.toggle('d-none', !rowEl);
        btnLbNext.classList.toggle('d-none', !rowEl);
        lbCounterBadge?.classList.toggle('d-none', !rowEl);

        if (rowEl) {
            const allRows = Array.from(tbody.querySelectorAll('tr'));
            const curIdx = allRows.indexOf(rowEl);
            btnLbPrev.disabled = curIdx <= 0;
            btnLbNext.disabled = curIdx === -1 || curIdx >= allRows.length - 1;
            if (lbCounterBadge) lbCounterBadge.textContent = (curIdx + 1) + ' / ' + allRows.length;
            setLbActiveTarget(lbActiveTarget, false);
        }

        lightboxEl.classList.remove('d-none', 'motion-exit');
        lightboxEl.classList.add('d-flex');
        const box = lightboxEl.firstElementChild;
        if (box) {
            box.classList.remove('motion-stagger-in');
            void box.offsetWidth;
            box.classList.add('motion-stagger-in');
        }
    }

    function closeCoverLightbox() {
        if (!lightboxEl || lightboxEl.classList.contains('d-none')) return;
        lbActiveRow = null;
        if (window.AksaraMotion && !window.AksaraMotion.prefersReduced) {
            lightboxEl.classList.add('motion-exit');
            setTimeout(() => {
                lightboxEl.classList.add('d-none');
                lightboxEl.classList.remove('d-flex', 'motion-exit');
                lightboxImg.src = '';
            }, 180);
        } else {
            lightboxEl.classList.add('d-none');
            lightboxEl.classList.remove('d-flex');
            lightboxImg.src = '';
        }
    }

    btnLbZoomIn?.addEventListener('click', () => { lbZoom = Math.min(3.0, +(lbZoom + 0.5).toFixed(2)); applyLbZoom(); });
    btnLbZoomOut?.addEventListener('click', () => { lbZoom = Math.max(1.0, +(lbZoom - 0.5).toFixed(2)); applyLbZoom(); });
    btnLbZoomReset?.addEventListener('click', () => { lbZoom = (lbZoom < 3.0) ? 3.0 : 1.0; applyLbZoom(); });

    // Scroll biasa = geser atas/bawah/kiri/kanan; Pinch-to-zoom touchpad (ctrlKey) = zoom
    lbScrollWrap?.addEventListener('wheel', function (e) {
        if (lightboxEl.classList.contains('d-none') || !e.ctrlKey) return;
        e.preventDefault();
        const delta = e.deltaY < 0 ? 0.2 : -0.2;
        const nextZoom = Math.min(3.0, Math.max(1.0, +(lbZoom + delta).toFixed(2)));
        if (nextZoom !== lbZoom) {
            lbZoom = nextZoom;
            applyLbZoom();
        }
    }, { passive: false });

    // Drag-Box Seleksi Teks OCR (klik kiri tarik di atas gambar) + Pan (Shift+Drag / Klik Tengah / saat kotak OCR mati)
    const lbImgStage    = document.getElementById('lbImgStage');
    const lbDragMarquee = document.getElementById('lbDragMarquee');
    let lbSelecting = false, lbDidSelectDrag = false, lbSelStartX = 0, lbSelStartY = 0;
    let lbPanning = false, lbDidPan = false, lbPanStartX = 0, lbPanStartY = 0, lbPanScrollL = 0, lbPanScrollT = 0;

    lbScrollWrap?.addEventListener('mousedown', function (e) {
        if (lightboxEl.classList.contains('d-none')) return;

        const ocrVisible = lbOcrLayer && !lbOcrLayer.classList.contains('d-none') && lbOcrLayer.children.length > 0;
        const clickedInStage = lbImgStage && lbImgStage.contains(e.target);

        // Mode Drag-Box Seleksi Teks (Klik kiri normal di area gambar saat kotak OCR aktif)
        if (e.button === 0 && !e.shiftKey && ocrVisible && clickedInStage) {
            e.preventDefault();
            const rect = lbImgStage.getBoundingClientRect();
            lbSelecting = true;
            lbDidSelectDrag = false;
            lbSelStartX = e.clientX - rect.left;
            lbSelStartY = e.clientY - rect.top;
            return;
        }

        // Mode Geser Gambar / Pan (Shift + Klik Kiri, Klik Tengah, atau saat kotak OCR dimatikan)
        if ((e.button === 1 || (e.button === 0 && (e.shiftKey || !ocrVisible || !clickedInStage))) && lbZoom > 1.0) {
            if (e.button === 1) e.preventDefault();
            lbPanning = true;
            lbDidPan = false;
            lbPanStartX = e.clientX;
            lbPanStartY = e.clientY;
            lbPanScrollL = lbScrollWrap.scrollLeft;
            lbPanScrollT = lbScrollWrap.scrollTop;
        }
    });

    window.addEventListener('mousemove', function (e) {
        if (lbSelecting && lbImgStage && lbDragMarquee) {
            const rect = lbImgStage.getBoundingClientRect();
            const curX = Math.max(0, Math.min(rect.width, e.clientX - rect.left));
            const curY = Math.max(0, Math.min(rect.height, e.clientY - rect.top));
            const dx = curX - lbSelStartX;
            const dy = curY - lbSelStartY;

            if (!lbDidSelectDrag && (Math.abs(dx) > 6 || Math.abs(dy) > 6)) {
                lbDidSelectDrag = true;
                lbDragMarquee.style.display = 'block';
            }
            if (lbDidSelectDrag) {
                lbDragMarquee.style.left   = Math.min(lbSelStartX, curX) + 'px';
                lbDragMarquee.style.top    = Math.min(lbSelStartY, curY) + 'px';
                lbDragMarquee.style.width  = Math.abs(dx) + 'px';
                lbDragMarquee.style.height = Math.abs(dy) + 'px';
            }
            return;
        }

        if (!lbPanning || !lbScrollWrap) return;
        const dx = e.clientX - lbPanStartX;
        const dy = e.clientY - lbPanStartY;
        if (!lbDidPan && (Math.abs(dx) > 5 || Math.abs(dy) > 5)) {
            lbDidPan = true;
            lbScrollWrap.classList.add('is-panning');
        }
        if (lbDidPan) {
            lbScrollWrap.scrollLeft = lbPanScrollL - dx;
            lbScrollWrap.scrollTop = lbPanScrollT - dy;
        }
    });

    window.addEventListener('mouseup', function (e) {
        if (lbSelecting) {
            lbSelecting = false;
            if (lbDidSelectDrag && lbDragMarquee && lbActiveRow) {
                const selRect = lbDragMarquee.getBoundingClientRect();
                lbDragMarquee.style.display = 'none';

                const boxesData = Array.isArray(lbActiveRow._ocrBoxes) ? lbActiveRow._ocrBoxes : [];
                const matched = [];
                lbOcrLayer.querySelectorAll('.lb-ocr-box').forEach(boxEl => {
                    const r = boxEl.getBoundingClientRect();
                    const intersects = !(r.right < selRect.left || r.left > selRect.right || r.bottom < selRect.top || r.top > selRect.bottom);
                    if (intersects) {
                        const idx = parseInt(boxEl.dataset.idx, 10);
                        const meta = boxesData[idx] || { x: 0, y: 0, h: 1, text: boxEl.title || '' };
                        matched.push({ idx, el: boxEl, text: meta.text, x: meta.x, y: meta.y, h: meta.h });
                    }
                });

                if (matched.length > 0) {
                    // Urutkan sesuai urutan baca (baris atas ke bawah, lalu kiri ke kanan)
                    matched.sort((a, b) => {
                        const lineTol = Math.max(a.h, b.h) * 0.6;
                        if (Math.abs(a.y - b.y) <= lineTol) return a.x - b.x;
                        return a.y - b.y;
                    });

                    if (!e.ctrlKey) clearLbSelection();
                    matched.forEach(item => {
                        if (!lbSelectedWords.some(w => w.idx === item.idx)) {
                            lbSelectedWords.push({ idx: item.idx, text: item.text });
                            item.el.classList.add('selected');
                        }
                    });
                    lbSelectedInput.value = lbSelectedWords.map(w => w.text).join(' ');
                    lbManualEdited = false;
                    lbSelectedInput.focus();
                }
                setTimeout(() => { lbDidSelectDrag = false; }, 0);
            } else if (lbDragMarquee) {
                lbDragMarquee.style.display = 'none';
            }
            return;
        }

        if (!lbPanning) return;
        lbPanning = false;
        lbScrollWrap?.classList.remove('is-panning');
        if (lbDidPan) setTimeout(() => { lbDidPan = false; }, 0);
    });

    lbScrollWrap?.addEventListener('click', function (e) {
        if (lbDidPan || lbDidSelectDrag) {
            e.preventDefault();
            e.stopPropagation();
        }
    }, true);
    btnLbToggleBoxes?.addEventListener('click', function () {
        const hidden = lbOcrLayer.classList.toggle('d-none');
        this.classList.toggle('active', !hidden);
        document.getElementById('lbImgStage')?.classList.toggle('can-select', !hidden);
    });
    document.getElementById('btnLbRotateBoxes')?.addEventListener('click', function () {
        if (!lbActiveRow || !Array.isArray(lbActiveRow._ocrBoxes) || !lbActiveRow._ocrBoxes.length) return;
        lbActiveRow._ocrBoxes = lbActiveRow._ocrBoxes.map(b => ({
            text: b.text,
            x: +(100 - b.y - b.h).toFixed(2),
            y: +b.x.toFixed(2),
            w: +b.h.toFixed(2),
            h: +b.w.toFixed(2)
        }));
        renderLbOcrBoxes(lbActiveRow._ocrBoxes);
    });
    btnLbClearSel?.addEventListener('click', clearLbSelection);
    btnLbCopySel?.addEventListener('click', function () {
        const val = lbSelectedInput.value.trim();
        if (!val) return;
        navigator.clipboard?.writeText(val);
        const oldHtml = this.innerHTML;
        this.innerHTML = '<i class="fa fa-check text-success"></i>';
        setTimeout(() => { this.innerHTML = oldHtml; }, 900);
    });

    document.querySelectorAll('.btn-lb-case').forEach(btn => {
        btn.addEventListener('click', function () {
            const mode = this.dataset.case;
            const convertCase = (s) => {
                if (mode === 'upper') return s.toUpperCase();
                if (mode === 'lower') return s.toLowerCase();
                return s.toLowerCase().replace(/(^|[\s(\["'\/.-])([a-z\u00C0-\u024F])/g, (_, sep, ch) => sep + ch.toUpperCase());
            };

            if (lbSelectedInput && lbSelectedInput.value.trim() !== '') {
                lbSelectedInput.value = convertCase(lbSelectedInput.value);
                lbManualEdited = true;
                lbSelectedInput.focus();
            } else if (lbActiveRow) {
                const targetInput = lbActiveRow.querySelector(lbActiveTarget);
                if (targetInput && targetInput.value && targetInput.value !== '-') {
                    targetInput.value = convertCase(targetInput.value);
                    syncLbMetaPreview();
                }
            }
        });
    });

    document.querySelectorAll('.btn-lb-assign').forEach(btn => {
        btn.addEventListener('click', function () {
            const targetSel = this.dataset.target;
            setLbActiveTarget(targetSel, true);
            if (lbSelectedInput.value.trim() !== '') {
                applyToLbTarget(targetSel);
            }
        });
    });

    document.querySelectorAll('.lb-meta-chip').forEach(chip => {
        chip.addEventListener('click', function () {
            setLbActiveTarget(this.dataset.target, true);
        });
    });

    lightboxTitle?.addEventListener('click', function () {
        if (lbActiveRow) setLbActiveTarget('.bc-title', true);
    });

    btnLbApplyTarget?.addEventListener('click', function () {
        applyToLbTarget();
        lbSelectedInput?.focus();
    });

    function navigateLbRow(delta) {
        if (!lbActiveRow) return;
        const allRows = Array.from(tbody.querySelectorAll('tr'));
        const nextRow = allRows[allRows.indexOf(lbActiveRow) + delta];
        if (!nextRow) return;
        const nextTitle = nextRow.querySelector('.bc-title').value.trim() || 'Pratinjau Sampul';
        openCoverLightbox(nextRow.dataset.coverPath, nextTitle, nextRow);
    }
    btnLbPrev?.addEventListener('click', () => navigateLbRow(-1));
    btnLbNext?.addEventListener('click', () => navigateLbRow(1));

    // Navigasi antar buku menggunakan Keyboard (Panah Kiri/Kanan, Alt+Panah, atau PageUp/PageDown)
    document.addEventListener('keydown', function (e) {
        if (!lightboxEl || lightboxEl.classList.contains('d-none') || !lbActiveRow) return;
        const activeTag = document.activeElement?.tagName;
        const inTextField = activeTag === 'INPUT' || activeTag === 'TEXTAREA';
        const isEmptyInput = (document.activeElement === lbSelectedInput && lbSelectedInput.value.trim() === '');

        if (e.key === 'PageUp' || (e.key === 'ArrowLeft' && (!inTextField || isEmptyInput || e.altKey))) {
            e.preventDefault();
            navigateLbRow(-1);
        } else if (e.key === 'PageDown' || (e.key === 'ArrowRight' && (!inTextField || isEmptyInput || e.altKey))) {
            e.preventDefault();
            navigateLbRow(1);
        }
    });

    document.querySelectorAll('.arsip-zoomable-img').forEach(img => {
        img.addEventListener('click', () => {
            openCoverLightbox(img.getAttribute('src'), img.dataset.title || 'Pratinjau Gambar');
        });
    });

    btnCloseLb?.addEventListener('click', closeCoverLightbox);
    lightboxEl?.addEventListener('click', function (e) {
        if (e.target === lightboxEl) closeCoverLightbox();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && lightboxEl && !lightboxEl.classList.contains('d-none')) {
            e.preventDefault();
            e.stopPropagation();
            closeCoverLightbox();
        }
    }, true);

    if (!filesInput) return;

    filesInput.addEventListener('change', async function () {
        const files = Array.from(this.files || []);
        if (!files.length) return;

        alertEl.classList.add('d-none');
        progWrap.classList.remove('d-none');
        filesInput.disabled = true;
        btnSave.disabled = true;

        let okCount = 0;
        let failMessages = [];

        for (let i = 0; i < files.length; i++) {
            const pct = Math.round(((i) / files.length) * 100);
            progText.textContent = `Memproses sampul ${i + 1} dari ${files.length}: ${files[i].name}`;
            progPct.textContent = pct + '%';
            progBar.style.width = pct + '%';

            const fd = new FormData();
            fd.append('action', 'extract_cover_batch_ocr');
            fd.append('cover_photo', files[i]);

            try {
                const resp = await fetch('ajax_excel_handler.php', { method: 'POST', body: fd });
                const res = await resp.json();
                if (res.success) {
                    appendCoverRow(res);
                    okCount++;
                } else {
                    failMessages.push(`${files[i].name}: ${res.message || 'Gagal diproses'}`);
                }
            } catch (err) {
                failMessages.push(`${files[i].name}: Gangguan koneksi server`);
            }
        }

        progBar.style.width = '100%';
        progPct.textContent = '100%';
        progText.textContent = `Selesai memproses ${files.length} foto.`;
        setTimeout(() => progWrap.classList.add('d-none'), 900);

        filesInput.value = '';
        filesInput.disabled = false;
        updateBatchCoverState();

        if (failMessages.length) {
            alertEl.className = 'alert alert-warning py-2 small mb-3';
            alertEl.innerHTML = `Berhasil mengekstrak <strong>${okCount}</strong> sampul. Sebagian gagal:<br>${failMessages.map(m => escBc(m)).join('<br>')}`;
        } else if (okCount > 0) {
            alertEl.className = 'alert alert-info py-2 small mb-3';
            alertEl.innerHTML = `<i class="fa fa-check-circle me-1"></i> Berhasil mengekstrak <strong>${okCount} sampul buku</strong>. Silakan periksa atau sesuaikan eksemplar sebelum menyimpan.`;
        }
    });

    btnApplyDef.addEventListener('click', function () {
        const rows = tbody.querySelectorAll('tr');
        if (!rows.length) return;
        const catVal  = defCat.value;
        const yearVal = defYear.value.trim();
        const stokVal = Math.max(1, parseInt(defStok.value, 10) || 1);
        rows.forEach(tr => {
            tr.querySelector('.bc-category').value = catVal;
            if (yearVal !== '') tr.querySelector('.bc-year').value = yearVal;
            tr.querySelector('.bc-stok').value = stokVal;
        });
        alertEl.className = 'alert alert-success py-2 small mb-3';
        alertEl.textContent = `Kategori (${catVal}), Tahun (${yearVal || '-'}), dan Stok (${stokVal} eks) diterapkan ke seluruh ${rows.length} baris.`;
    });

    document.querySelectorAll('.btn-bc-case').forEach(btn => {
        btn.addEventListener('click', function () {
            const mode = this.dataset.case;
            const convert = (s) => {
                if (mode === 'upper') return s.toUpperCase();
                if (mode === 'lower') return s.toLowerCase();
                return s.toLowerCase().replace(/(^|[\s(\["'\/.-])([a-z\u00C0-\u024F])/g, (_, sep, ch) => sep + ch.toUpperCase());
            };
            tbody.querySelectorAll('.bc-title, .bc-author, .bc-publisher').forEach(el => {
                if (el.value && el.value !== '-') el.value = convert(el.value);
            });
        });
    });

    btnClear.addEventListener('click', function () {
        tbody.innerHTML = '';
        alertEl.classList.add('d-none');
        updateBatchCoverState();
    });

    btnSave.addEventListener('click', async function () {
        const rows = [];
        tbody.querySelectorAll('tr').forEach(tr => {
            const title = tr.querySelector('.bc-title').value.trim();
            if (!title) return;
            rows.push({
                title: title,
                author: tr.querySelector('.bc-author').value.trim() || '-',
                publisher: tr.querySelector('.bc-publisher').value.trim() || '-',
                category: tr.querySelector('.bc-category').value || 'Koleksi Umum',
                publish_year: tr.querySelector('.bc-year').value.trim() || defYear.value.trim(),
                isbn: tr.querySelector('.bc-isbn').value.trim() || '-',
                total_count: Math.max(1, parseInt(tr.querySelector('.bc-stok').value, 10) || 1),
                cover_path: tr.dataset.coverPath || '',
                raw_text: tr.dataset.rawText || '',
                corrected_text: tr.dataset.correctedText || '',
                avg_similarity: parseFloat(tr.dataset.avgSimilarity || '100')
            });
        });
        if (!rows.length) return;

        const oldHtml = btnSave.innerHTML;
        btnSave.disabled = true;
        btnSave.innerHTML = '<i class="fa fa-spinner fa-spin me-1"></i> Menyimpan...';

        const fd = new FormData();
        fd.append('action', 'save_cover_batch_books');
        fd.append('rows_json', JSON.stringify(rows));

        try {
            const resp = await fetch('ajax_excel_handler.php', { method: 'POST', body: fd });
            const res = await resp.json();
            if (res.success) {
                window.location.href = 'arsip_buku.php?msg=batch_cover_saved&count=' + encodeURIComponent(res.saved_count || rows.length);
            } else {
                btnSave.disabled = false;
                btnSave.innerHTML = oldHtml;
                alertEl.className = 'alert alert-danger py-2 small mb-3';
                alertEl.textContent = res.message || 'Gagal menyimpan data buku.';
            }
        } catch (err) {
            btnSave.disabled = false;
            btnSave.innerHTML = oldHtml;
            alertEl.className = 'alert alert-danger py-2 small mb-3';
            alertEl.textContent = 'Gagal menghubungi server saat menyimpan.';
        }
    });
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

<?php if ($canSeeReminder): ?>
<div class="modal fade" id="bulkCompleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form method="POST" id="bulkCompleteForm" class="modal-content border-0 shadow">
            <input type="hidden" name="bulk_mark_complete" value="1">
            <?php if ($onlyIncomp): ?><input type="hidden" name="return_incomplete" value="1"><?php endif; ?>
            <div id="bulkCompleteInputs"></div>
            <div class="modal-body text-center p-4">
                <i class="fa fa-check-double fa-3x text-success mb-3"></i>
                <h6 class="fw-bold mb-2">Tandai Lengkap Sekaligus?</h6>
                <p class="small text-muted mb-3">
                    Sebanyak <strong id="bulkCompleteCountText">0</strong> buku terpilih akan ditandai <strong>Lengkap (Final)</strong> dan tidak muncul lagi di pengingat.
                </p>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm px-3 fw-semibold">Ya, Tandai Semua</button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const checkAll = document.getElementById('checkAllBooks');
    const boxes = document.querySelectorAll('.book-checkbox');
    const btnBulk = document.getElementById('btnOpenBulkDelete');
    const countSpan = document.getElementById('selectedBookCount');
    const countModal = document.getElementById('bulkDeleteCountText');
    const inputsWrap = document.getElementById('bulkDeleteInputs');

    const btnBulkComplete = document.getElementById('btnOpenBulkComplete');
    const countCompleteSpan = document.getElementById('selectedCompleteCount');
    const countCompleteModal = document.getElementById('bulkCompleteCountText');
    const inputsCompleteWrap = document.getElementById('bulkCompleteInputs');

    function updateBulkState() {
        const checked = Array.from(boxes).filter(b => b.checked);
        countSpan.textContent = checked.length;
        countModal.textContent = checked.length;
        btnBulk.classList.toggle('d-none', checked.length === 0);
        inputsWrap.innerHTML = '';

        if (btnBulkComplete) {
            countCompleteSpan.textContent = checked.length;
            countCompleteModal.textContent = checked.length;
            btnBulkComplete.classList.toggle('d-none', checked.length === 0);
            inputsCompleteWrap.innerHTML = '';
        }

        checked.forEach(b => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'selected_ids[]';
            inp.value = b.value;
            inputsWrap.appendChild(inp);

            if (inputsCompleteWrap) {
                const inpComp = document.createElement('input');
                inpComp.type = 'hidden';
                inpComp.name = 'selected_ids[]';
                inpComp.value = b.value;
                inputsCompleteWrap.appendChild(inpComp);
            }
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