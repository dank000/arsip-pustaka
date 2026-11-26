<?php
$pageTitle = 'Edit Arsip Buku - Perpustakaan Aksara';
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/ddc_data.php';
require_login();

// Pastikan ada parameter ID yang dikirim
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: arsip_buku.php");
    exit;
}

$id = (int)$_GET['id'];
$error_msg = '';

// Ambil data buku saat ini
$stmt = db()->prepare("SELECT * FROM archives WHERE id = ?");
$stmt->execute([$id]);
$buku = $stmt->fetch();

// Jika data tidak ditemukan di database
if (!$buku) {
    header("Location: arsip_buku.php?msg=notfound");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_buku'])) {
    try {
        $no_induk         = trim($_POST['no_induk']);
        $title            = trim($_POST['judul']);
        $author           = trim($_POST['pengarang']);
        $publisher        = trim($_POST['penerbit']);
        $publish_location = trim($_POST['publish_location'] ?? '');
        $publish_year     = trim($_POST['tahun']);
        $dewey_no         = trim($_POST['dewey_no'] ?? '');
        $call_number      = trim($_POST['call_number'] ?? '');
        $isbn             = substr(trim($_POST['isbn'] ?? ''), 0, 30);
        $category         = trim($_POST['category'] ?? 'Buku Paket');
        $total_count      = max(1, (int)($_POST['total_count'] ?? 1));
        $available_stock  = max(0, min($total_count, (int)($_POST['available_stock'] ?? 1)));
        $condition_status = $_POST['condition_status'] ?? 'Tersedia';
        $scan_image_path  = $buku['scan_image_path'] ?? '';

        if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === UPLOAD_ERR_OK) {
            if ($_FILES['cover_image']['size'] > 5 * 1024 * 1024) {
                throw new Exception('Ukuran gambar sampul maksimal 5 MB.');
            }
            $rawBytes = file_get_contents($_FILES['cover_image']['tmp_name']);
            $imgInfo  = @getimagesizefromstring($rawBytes);
            $allowed  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime     = $imgInfo['mime'] ?? '';
            if ($imgInfo === false || !isset($allowed[$mime])) {
                throw new Exception('Format sampul harus berupa gambar JPG, PNG, atau WEBP.');
            }
            $uploadDir = __DIR__ . '/uploads/arsip_scan/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $newFile = 'cover_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
            file_put_contents($uploadDir . $newFile, $rawBytes);
            $scan_image_path = 'uploads/arsip_scan/' . $newFile;
        }

        $updateStmt = db()->prepare("
            UPDATE archives 
            SET no_induk = ?, title = ?, author = ?, publisher = ?, publish_location = ?, publish_year = ?,
                dewey_no = ?, call_number = ?, isbn = ?, category = ?, total_count = ?, available_stock = ?, condition_status = ?, scan_image_path = ?
            WHERE id = ?
        ");
        $updateStmt->execute([
            $no_induk, $title, $author, $publisher, $publish_location, $publish_year,
            $dewey_no, $call_number, $isbn, $category, $total_count, $available_stock, $condition_status, $scan_image_path, $id
        ]);

        header("Location: arsip_buku.php?msg=updated");
        exit;
    } catch (Exception $e) {
        error_log('Error update_buku: ' . $e->getMessage());
        $error_msg = ($e instanceof PDOException)
            ? 'Gagal memperbarui data buku. Periksa kembali isian Anda.'
            : $e->getMessage();
    }
}

require_once 'partials/header.php';
require_once 'partials/sidebar.php';
?>

<main id="main" class="main-content p-4">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-maroon mb-1">Edit Arsip Buku Induk</h2>
                <p class="text-muted mb-0">Perbaiki metadata arsip jika hasil scan OCR kurang tepat.</p>
            </div>
            <a href="arsip_buku.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Kembali ke Katalog
            </a>
        </div>

        <?php if ($error_msg != ''): ?>
            <div class="alert alert-danger alert-dismissible fade show shadow-sm border-danger" role="alert">
                <i class="bi bi-x-circle-fill text-danger me-2"></i>
                <strong>Terjadi kesalahan:</strong> <?= htmlspecialchars($error_msg); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <form method="POST" enctype="multipart/form-data">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">No. Induk Buku</label>
                            <input type="text" name="no_induk" class="form-control" value="<?= htmlspecialchars($buku['no_induk']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Tahun Buku</label>
                            <input type="text" name="tahun" class="form-control" value="<?= htmlspecialchars($buku['publish_year']); ?>">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Judul Buku</label>
                        <textarea name="judul" class="form-control" rows="2" required><?= htmlspecialchars($buku['title']); ?></textarea>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Pengarang</label>
                            <input type="text" name="pengarang" class="form-control" value="<?= htmlspecialchars($buku['author']); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Penerbit</label>
                            <input type="text" name="penerbit" class="form-control" value="<?= htmlspecialchars($buku['publisher']); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Kota Terbit</label>
                            <input type="text" name="publish_location" class="form-control" value="<?= htmlspecialchars($buku['publish_location'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Klasifikasi DDC (e-DDC)</label>
                            <input type="text" name="dewey_no" list="ddcList" class="form-control" placeholder="Ketik kode / subjek..." value="<?= htmlspecialchars($buku['dewey_no'] ?? ''); ?>">
                            <?php render_ddc_datalist(); ?>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Nomor Panggil</label>
                            <input type="text" name="call_number" class="form-control" placeholder="Misal: 510 BUD m" value="<?= htmlspecialchars($buku['call_number'] ?? ''); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">ISBN <span class="text-danger">*</span></label>
                            <input type="text" name="isbn" class="form-control" value="<?= htmlspecialchars($buku['isbn'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Kategori</label>
                            <select name="category" class="form-select">
                                <?php foreach (get_book_categories() as $catOpt): ?>
                                    <option value="<?= esc($catOpt); ?>" <?= ($buku['category'] ?? '') === $catOpt ? 'selected' : ''; ?>><?= esc($catOpt); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row mb-4">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Total Eksemplar</label>
                            <input type="number" name="total_count" min="1" class="form-control" value="<?= (int)($buku['total_count'] ?? 1); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Stok Tersedia di Rak</label>
                            <input type="number" name="available_stock" min="0" class="form-control" value="<?= (int)($buku['available_stock'] ?? 1); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Status Kondisi</label>
                            <select name="condition_status" class="form-select">
                                <?php foreach (['Tersedia', 'Rusak', 'Hilang', 'Tandon'] as $condOpt): ?>
                                    <option value="<?= $condOpt; ?>" <?= ($buku['condition_status'] ?? 'Tersedia') === $condOpt ? 'selected' : ''; ?>><?= $condOpt; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-4 p-3 border rounded">
                        <label class="form-label fw-semibold">Gambar Sampul Buku / Arsip Fisik (Opsional)</label>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <?php if (!empty($buku['scan_image_path']) && file_exists(__DIR__ . '/' . $buku['scan_image_path'])): ?>
                                <img src="<?= htmlspecialchars($buku['scan_image_path']); ?>" alt="Sampul Buku" class="rounded border" style="height: 84px; width: 64px; object-fit: cover;">
                            <?php endif; ?>
                            <div class="flex-grow-1">
                                <input type="file" name="cover_image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                <div class="form-text small">Format JPG, PNG, atau WEBP (maks. 5 MB). Gambar akan tampil otomatis di Katalog Publik.</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" name="update_buku" class="btn btn-primary px-4" style="background-color: #800000; border-color: #800000;">
                            <i class="bi bi-save me-1"></i> Simpan Perubahan
                        </button>
                        <a href="arsip_buku.php" class="btn btn-light border px-4">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</main>

<?php require_once 'partials/footer.php'; ?>