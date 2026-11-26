<?php
require_once __DIR__ . '/includes/init.php';
require_role(['admin', 'petugas']);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verify_csrf()) {
        header("Location: kamus_master.php?msg=csrf_error");
        exit;
    }
    try {
        if (isset($_POST['add_word'])) {
            $stmt = db()->prepare("INSERT INTO master_dictionary (word, field_type) VALUES (?, ?)");
            $stmt->execute([trim($_POST['word']), $_POST['field_type']]);
            header("Location: kamus_master.php?msg=added");
            exit;
        } elseif (isset($_POST['edit_word'])) {
            $stmt = db()->prepare("UPDATE master_dictionary SET word=?, field_type=? WHERE id=?");
            $stmt->execute([trim($_POST['word']), $_POST['field_type'], $_POST['id']]);
            header("Location: kamus_master.php?msg=updated");
            exit;
        } elseif (isset($_POST['delete_word'])) {
            $stmt = db()->prepare("DELETE FROM master_dictionary WHERE id=?");
            $stmt->execute([$_POST['id']]);
            header("Location: kamus_master.php?msg=deleted");
            exit;
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            header("Location: kamus_master.php?msg=duplicate");
            exit;
        }
        error_log('Error kamus_master: ' . $e->getMessage());
        header("Location: kamus_master.php?msg=error");
        exit;
    }
}

$stmt = db()->query("SELECT * FROM master_dictionary ORDER BY field_type, word ASC");
$result = $stmt->fetchAll();

$pageTitle = 'Manajemen Kamus Master - Arsip Pustaka';
$active = 'kamus_master';
require_once 'partials/header.php';
require_once 'partials/sidebar.php';
?>

<main id="main" class="main-content p-4">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="text-maroon">Manajemen Kamus Master</h2>
            <button class="btn btn-primary" style="background-color: #800000; border-color: #800000;" data-bs-toggle="modal" data-bs-target="#addModal">
                <i class="bi bi-plus-circle"></i> Tambah Kata
            </button>
        </div>

        <?php if(isset($_GET['msg'])): ?>
            <?php if($_GET['msg'] == 'duplicate'): ?>
                <div class="alert alert-warning alert-dismissible fade show shadow-sm border-warning" role="alert">
                    <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>
                    <strong>Gagal menyimpan!</strong> Kata dengan tipe kolom tersebut sudah terdaftar di dalam kamus. Silakan gunakan kata lain.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif($_GET['msg'] == 'csrf_error'): ?>
                <div class="alert alert-danger alert-dismissible fade show shadow-sm border-danger" role="alert">
                    <i class="bi bi-shield-exclamation text-danger me-2"></i>
                    <strong>Permintaan ditolak:</strong> Sesi formulir tidak valid. Silakan coba lagi.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif($_GET['msg'] == 'error'): ?>
                <div class="alert alert-danger alert-dismissible fade show shadow-sm border-danger" role="alert">
                    <i class="bi bi-x-circle-fill text-danger me-2"></i>
                    <strong>Terjadi kesalahan sistem:</strong> Data gagal diproses. Silakan coba kembali.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif($_GET['msg'] == 'deleted'): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm border-success" role="alert">
                    <i class="bi bi-check-circle-fill text-success me-2"></i>
                    Data berhasil dihapus secara permanen!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php else: ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm border-success" role="alert">
                    <i class="bi bi-check-circle-fill text-success me-2"></i>
                    Data berhasil disimpan!
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="card shadow-sm border-0">
            <div class="card-body p-0">
                <table class="table table-hover table-striped mb-0">
                    <thead class="table-light">
                        <tr>
                            <th width="5%">No</th>
                            <th width="45%">Kata (Word)</th>
                            <th width="30%">Tipe Kolom (Field Type)</th>
                            <th width="20%" class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $no = 1;
                        foreach($result as $row): 
                        ?>
                        <tr>
                            <td><?= $no++; ?></td>
                            <td><?= htmlspecialchars($row['word']); ?></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($row['field_type']); ?></span></td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editModal<?= $row['id']; ?>">Edit</button>
                                <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deleteModal<?= $row['id']; ?>">Hapus</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- Looping Modal Edit & Hapus (Diletakkan di luar tabel agar HTML valid & layout rapi) -->
<?php foreach($result as $row): ?>
    <!-- Edit Modal Profesional -->
    <div class="modal fade" id="editModal<?= $row['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 shadow">
                <?= csrf_field(); ?>
                <div class="modal-header bg-light">
                    <h5 class="modal-title text-maroon fw-bold"><i class="bi bi-pencil-square"></i> Edit Kata Kamus</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="id" value="<?= $row['id']; ?>">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kata (Word)</label>
                        <input type="text" name="word" class="form-control" value="<?= htmlspecialchars($row['word']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Tipe Kolom (Field Type)</label>
                        <select name="field_type" class="form-select" required>
                            <option value="judul" <?= $row['field_type'] == 'judul' ? 'selected' : ''; ?>>Judul Buku</option>
                            <option value="pengarang" <?= $row['field_type'] == 'pengarang' ? 'selected' : ''; ?>>Pengarang</option>
                            <option value="penerbit" <?= $row['field_type'] == 'penerbit' ? 'selected' : ''; ?>>Penerbit</option>
                            <option value="kota" <?= $row['field_type'] == 'kota' ? 'selected' : ''; ?>>Kota Terbit</option>
                            <option value="kategori" <?= $row['field_type'] == 'kategori' ? 'selected' : ''; ?>>Kategori</option>
                            <option value="umum" <?= $row['field_type'] == 'umum' ? 'selected' : ''; ?>>Kosakata Umum</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="edit_word" class="btn btn-primary" style="background-color: #800000; border-color: #800000;">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Modal Profesional -->
    <div class="modal fade" id="deleteModal<?= $row['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <form method="POST" class="modal-content border-0 shadow">
                <?= csrf_field(); ?>
                <div class="modal-body text-center p-4">
                    <input type="hidden" name="id" value="<?= $row['id']; ?>">
                    <i class="bi bi-exclamation-circle text-danger mb-3" style="font-size: 3.5rem;"></i>
                    <h4 class="fw-bold mb-2">Hapus Data?</h4>
                    <p class="text-muted mb-4">Kata <strong>"<?= htmlspecialchars($row['word']); ?>"</strong> akan dihapus permanen dari sistem.</p>
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="delete_word" class="btn btn-danger px-4">Ya, Hapus</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <?= csrf_field(); ?>
            <div class="modal-header">
                <h5 class="modal-title">Tambah Kamus Master</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label>Kata</label>
                    <input type="text" name="word" class="form-control" placeholder="Contoh: Erlangga" required>
                </div>
                <div class="mb-3">
                    <label>Tipe Kolom</label>
                    <select name="field_type" class="form-select" required>
                        <option value="">-- Pilih Tipe --</option>
                        <option value="judul">Judul Buku</option>
                        <option value="pengarang">Pengarang</option>
                        <option value="penerbit">Penerbit</option>
                        <option value="kota">Kota Terbit</option>
                        <option value="kategori">Kategori</option>
                        <option value="umum">Kosakata Umum</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" name="add_word" class="btn btn-primary" style="background-color: #800000;">Tambah Data</button>
            </div>
        </form>
    </div>
</div>

<?php require_once 'partials/footer.php'; ?>