<?php
session_start();
require_once 'includes/init.php'; // Menggunakan PDO dan db() dari struktur init.php Anda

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

// Proses Update Data
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_buku'])) {
    try {
        $no_induk = trim($_POST['no_induk']);
        $title = trim($_POST['judul']);
        $author = trim($_POST['pengarang']);
        $publisher = trim($_POST['penerbit']);
        $publish_year = trim($_POST['tahun']);

        $updateStmt = db()->prepare("UPDATE archives SET no_induk = ?, title = ?, author = ?, publisher = ?, publish_year = ? WHERE id = ?");
        $updateStmt->execute([$no_induk, $title, $author, $publisher, $publish_year, $id]);

        // Redirect kembali ke katalog dengan pesan sukses
        header("Location: arsip_buku.php?msg=updated");
        exit;
    } catch (PDOException $e) {
        $error_msg = "Gagal memperbarui data: " . $e->getMessage();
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
                <form method="POST">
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

                    <div class="row mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Pengarang</label>
                            <input type="text" name="pengarang" class="form-control" value="<?= htmlspecialchars($buku['author']); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Penerbit</label>
                            <input type="text" name="penerbit" class="form-control" value="<?= htmlspecialchars($buku['publisher']); ?>">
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