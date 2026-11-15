<?php
session_start();
require_once 'includes/init.php'; // Menyesuaikan path koneksi dengan struktur folder Anda

/** @var mysqli $conn */

// Proses Hapus Data Buku menggunakan PDO
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_buku'])) {
    $stmt = db()->prepare("DELETE FROM archives WHERE id=?");
    $stmt->execute([$_POST['id']]);
    header("Location: arsip_buku.php?msg=deleted");
    exit;
}

// Fitur Pencarian menggunakan PDO
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$queryStr = "SELECT * FROM archives";
$params = [];

if ($search != '') {
    $queryStr .= " WHERE title LIKE ? OR author LIKE ? OR no_induk LIKE ?";
    $searchTerm = "%$search%";
    $params = [$searchTerm, $searchTerm, $searchTerm];
}
$queryStr .= " ORDER BY created_at DESC";

$stmt = db()->prepare($queryStr);
$stmt->execute($params);
$result = $stmt->fetchAll();

require_once 'partials/header.php';
require_once 'partials/sidebar.php';
?>

<main id="main" class="main-content p-4">
    <div class="container-fluid">
        <h2 class="text-maroon mb-4">Katalog Arsip Buku Induk</h2>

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
                            <th>No. Induk</th>
                            <th>Judul Buku</th>
                            <th>Pengarang</th>
                            <th>Penerbit</th>
                            <th>Tahun</th>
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
                            <td><strong><?= htmlspecialchars($row['no_induk']); ?></strong></td>
                            <td><?= htmlspecialchars($row['title']); ?></td>
                            <td><?= htmlspecialchars($row['author']); ?></td>
                            <td><?= htmlspecialchars($row['publisher']); ?></td>
                            <td><?= htmlspecialchars($row['publish_year']); ?></td>
                            <td class="text-center">
                                <!-- Tombol Edit disiapkan mengarah ke halaman form terpisah -->
                                <a href="edit_buku.php?id=<?= $row['id']; ?>" class="btn btn-sm btn-warning">Edit</a>
                                <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deleteBukuModal<?= $row['id']; ?>">Hapus</button>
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

<<<<
</main>

<?php require_once 'partials/footer.php'; ?>
====
</main>

<!-- Looping Modal Delete Arsip Buku -->
<?php if (count($result) > 0): ?>
    <?php foreach($result as $row): ?>
    <div class="modal fade" id="deleteBukuModal<?= $row['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-trash3-fill"></i> Konfirmasi Hapus Arsip</h5>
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

<?php require_once 'partials/footer.php'; ?>
>>>>    