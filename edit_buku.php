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
                    <?php
                        $hasEditImg = !empty($buku['scan_image_path']) && file_exists(__DIR__ . '/' . $buku['scan_image_path']);
                    ?>
                    <div class="mb-4 p-3 border rounded bg-body-tertiary">
                        <label class="form-label fw-semibold mb-2">Gambar Sampul Buku / Arsip Fisik</label>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="position-relative flex-shrink-0">
                                <img id="editCoverPreview"
                                     src="<?= $hasEditImg ? htmlspecialchars($buku['scan_image_path']) : ''; ?>"
                                     alt="Sampul Buku"
                                     class="rounded border <?= $hasEditImg ? '' : 'd-none'; ?>"
                                     style="height: 112px; width: 84px; object-fit: cover; cursor: zoom-in;">
                                <div id="editCoverPlaceholder"
                                     class="rounded border bg-body d-flex flex-column align-items-center justify-content-center text-muted small <?= $hasEditImg ? 'd-none' : ''; ?>"
                                     style="height: 112px; width: 84px;">
                                    <i class="fa fa-image fa-lg mb-1 opacity-50"></i>
                                    <span style="font-size: 0.68rem;">Kosong</span>
                                </div>
                            </div>
                            <div class="flex-grow-1">
                                <input type="file" name="cover_image" id="editCoverInput" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                <div class="form-text small">Format JPG, PNG, atau WEBP (maks. 5 MB).</div>
                            </div>
                        </div>
                    </div>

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
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label fw-semibold mb-0">Klasifikasi DDC (e-DDC)</label>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="modal" data-bs-target="#modalPanduanKategoriDdc" title="Lihat Panduan Kode DDC & Kategori">
                                    <i class="fa fa-circle-question"></i>
                                </button>
                            </div>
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
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label fw-semibold mb-0">Kategori</label>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="modal" data-bs-target="#modalPanduanKategoriDdc" title="Lihat Panduan Perbedaan Kategori Buku">
                                    <i class="fa fa-circle-question"></i>
                                </button>
                            </div>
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

<!-- Pop-up Lightbox Pratinjau Gambar Besar -->
<div id="editCoverLightbox" class="d-none position-fixed top-0 start-0 w-100 h-100 align-items-center justify-content-center p-3" style="z-index: 1080; background: rgba(0, 0, 0, 0.78);">
    <div class="bg-body border rounded-3 shadow-lg p-2 d-flex flex-column" style="max-width: 92vw; max-height: 92vh;">
        <div class="d-flex justify-content-between align-items-center gap-3 px-2 pb-2 mb-2 border-bottom">
            <span class="small fw-bold text-truncate" style="max-width: 72vw;"><?= htmlspecialchars($buku['title']); ?></span>
            <button type="button" id="btnCloseEditLightbox" class="btn-close" aria-label="Tutup"></button>
        </div>
        <div class="text-center overflow-auto">
            <img id="editCoverLightboxImg" src="" alt="Pratinjau Gambar Besar" class="img-fluid rounded" style="max-height: 82vh; width: auto; object-fit: contain;">
        </div>
    </div>
</div>

<!-- Modal Panduan Kategori & Klasifikasi DDC -->
<div class="modal fade" id="modalPanduanKategoriDdc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">
                    <i class="fa fa-circle-question text-primary me-2"></i> Panduan Memilih Kategori Buku &amp; Kode DDC
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <h6 class="fw-bold mb-2">1. Perbedaan 8 Kategori Buku</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 24%;">Kategori</th>
                                <th>Ciri Utama &amp; Contoh</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td class="fw-semibold">Buku Paket</td><td>Buku teks pelajaran wajib siswa (contoh: <em>Matematika SMP Kelas IX</em>, <em>Bahasa Indonesia VII</em>).</td></tr>
                            <tr><td class="fw-semibold">Buku Guru</td><td>Buku pegangan khusus guru (tertulis <em>Buku Panduan Guru</em>).</td></tr>
                            <tr><td class="fw-semibold">Buku Modul</td><td>LKS, lembar aktivitas, atau modul pendamping semester (contoh: <em>Modul Cerdas Siswa / MCS</em>).</td></tr>
                            <tr><td class="fw-semibold">Ensiklopedia</td><td>Kumpulan informasi ringkas berbagai topik disusun menurut abjad/tema (biasanya berjilid).</td></tr>
                            <tr><td class="fw-semibold">Referensi</td><td>Buku rujukan cepat dibaca di tempat (contoh: <em>KBBI</em>, <em>Kamus Inggris-Indonesia</em>, <em>Atlas</em>).</td></tr>
                            <tr><td class="fw-semibold">Fiksi</td><td>Buku cerita rekaan/imajinasi (contoh: novel, cerpen, dongeng, cerita rakyat, komik cerita).</td></tr>
                            <tr><td class="fw-semibold">Non-Fiksi</td><td>Buku literasi/pengayaan berbasis fakta &amp; pengetahuan (contoh: <em>Ecopreneur</em>, <em>Aneka Batuan di Alam</em>, <em>Cuaca dan Iklim</em>).</td></tr>
                            <tr><td class="fw-semibold">Koleksi Umum</td><td>Kategori cadangan jika bersifat campuran atau tidak masuk 7 kategori di atas.</td></tr>
                        </tbody>
                    </table>
                </div>

                <h6 class="fw-bold mb-2">2. Ringkasan 10 Kelas Utama DDC</h6>
                <div class="row g-2">
                    <div class="col-sm-6">
                        <ul class="list-group list-group-flush border rounded">
                            <li class="list-group-item py-1"><code>000</code> — Karya Umum, Komputer, Informatika</li>
                            <li class="list-group-item py-1"><code>100</code> — Filsafat, Psikologi, Karakter</li>
                            <li class="list-group-item py-1"><code>200</code> — Agama</li>
                            <li class="list-group-item py-1"><code>300</code> — Ilmu Sosial, IPS, PPKn, Ekonomi/Bisnis</li>
                            <li class="list-group-item py-1"><code>400</code> — Bahasa &amp; Kamus</li>
                        </ul>
                    </div>
                    <div class="col-sm-6">
                        <ul class="list-group list-group-flush border rounded">
                            <li class="list-group-item py-1"><code>500</code> — Sains, Matematika, IPA, Alam/Cuaca</li>
                            <li class="list-group-item py-1"><code>600</code> — Teknologi, Kesehatan, Pertanian, Terapan</li>
                            <li class="list-group-item py-1"><code>700</code> — Kesenian, Musik, Olahraga, Prakarya</li>
                            <li class="list-group-item py-1"><code>800</code> — Kesusastraan, Novel, Puisi, Cerita</li>
                            <li class="list-group-item py-1"><code>900</code> — Sejarah, Geografi, Biografi</li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const fileInput   = document.getElementById('editCoverInput');
    const previewImg  = document.getElementById('editCoverPreview');
    const placeholder = document.getElementById('editCoverPlaceholder');
    const lightboxEl  = document.getElementById('editCoverLightbox');
    const lightboxImg = document.getElementById('editCoverLightboxImg');
    const btnCloseLb  = document.getElementById('btnCloseEditLightbox');

    function openEditLightbox() {
        const src = previewImg?.getAttribute('src');
        if (!src || !lightboxEl) return;
        lightboxImg.src = src;
        lightboxEl.classList.remove('d-none', 'motion-exit');
        lightboxEl.classList.add('d-flex');
        const box = lightboxEl.firstElementChild;
        if (box) {
            box.classList.remove('motion-stagger-in');
            void box.offsetWidth;
            box.classList.add('motion-stagger-in');
        }
    }

    function closeEditLightbox() {
        if (!lightboxEl || lightboxEl.classList.contains('d-none')) return;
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

    previewImg?.addEventListener('click', openEditLightbox);
    btnCloseLb?.addEventListener('click', closeEditLightbox);
    lightboxEl?.addEventListener('click', function (e) {
        if (e.target === lightboxEl) closeEditLightbox();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && lightboxEl && !lightboxEl.classList.contains('d-none')) {
            closeEditLightbox();
        }
    });

    fileInput?.addEventListener('change', function (e) {
        const file = e.target.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = function (ev) {
            previewImg.src = ev.target.result;
            previewImg.classList.remove('d-none');
            placeholder?.classList.add('d-none');
        };
        reader.readAsDataURL(file);
    });
});
</script>

<?php require_once 'partials/footer.php'; ?>