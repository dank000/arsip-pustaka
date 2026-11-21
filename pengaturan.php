<?php
// pengaturan.php - Pengaturan Parameter (OCR & Levenshtein) & Manajemen Akun
require_once __DIR__ . '/includes/init.php';
require_role(['admin']);

$pdo = db();
$msg = '';
$err = '';

// 1. Simpan Pengaturan Sistem & Parameter Algoritma
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
    $school_name = trim($_POST['school_name'] ?? 'SMP Negeri 3 Gunungsindur');
    $theme       = ($_POST['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
    $threshold   = max(1, min(10, (int)($_POST['levenshtein_threshold'] ?? 3)));
    $api_key     = trim($_POST['google_vision_api_key'] ?? '');

    set_setting('school_name', $school_name);
    set_setting('theme', $theme);
    set_setting('levenshtein_threshold', (string)$threshold);
    set_setting('google_vision_api_key', $api_key);

    header('Location: pengaturan.php?msg=settings_saved');
    exit;
}

// 2. Tambah Akun Pengguna Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    $username = trim($_POST['username'] ?? '');
    $fullname = trim($_POST['fullname'] ?? '');
    $nip      = trim($_POST['nip'] ?? '');
    $role     = $_POST['role'] ?? 'petugas';
    $password = $_POST['password'] ?? '';

    if ($username === '' || $fullname === '' || $password === '') {
        $err = 'Username, Nama Lengkap, dan Password wajib diisi.';
    } elseif (!in_array($role, ['admin', 'petugas', 'kepala'], true)) {
        $err = 'Role pengguna tidak valid.';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, fullname, nip, role, is_active) VALUES (?, ?, ?, ?, ?, 1)");
            $stmt->execute([$username, $hash, $fullname, $nip, $role]);
            header('Location: pengaturan.php?msg=user_added');
            exit;
        } catch (PDOException $e) {
            $err = 'Gagal menambah akun: Username mungkin sudah digunakan.';
        }
    }
}

// 3. Reset Password / Ubah Status Aktif Pengguna
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_user') {
    $user_id      = (int)($_POST['user_id'] ?? 0);
    $fullname     = trim($_POST['fullname'] ?? '');
    $nip          = trim($_POST['nip'] ?? '');
    $role         = $_POST['role'] ?? 'petugas';
    $is_active    = isset($_POST['is_active']) ? 1 : 0;
    $new_password = $_POST['new_password'] ?? '';

    // Cegah admin menonaktifkan dirinya sendiri
    if ($user_id === (int)current_user()['id']) {
        $is_active = 1;
        $role = 'admin';
    }

    if ($user_id > 0 && $fullname !== '') {
        if ($new_password !== '') {
            $hash = password_hash($new_password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("UPDATE users SET fullname = ?, nip = ?, role = ?, is_active = ?, password_hash = ? WHERE id = ?");
            $stmt->execute([$fullname, $nip, $role, $is_active, $hash, $user_id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET fullname = ?, nip = ?, role = ?, is_active = ? WHERE id = ?");
            $stmt->execute([$fullname, $nip, $role, $is_active, $user_id]);
        }

        // Perbarui session jika mengedit diri sendiri
        if ($user_id === (int)current_user()['id']) {
            $_SESSION['user']['fullname'] = $fullname;
        }

        header('Location: pengaturan.php?msg=user_updated');
        exit;
    }
}

// 4. Hapus Pengguna
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_user') {
    $user_id = (int)($_POST['user_id'] ?? 0);
    if ($user_id === (int)current_user()['id']) {
        $err = 'Anda tidak dapat menghapus akun Administrator yang sedang Anda gunakan.';
    } else {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$user_id]);
        header('Location: pengaturan.php?msg=user_deleted');
        exit;
    }
}

// Ambil nilai pengaturan saat ini
$cfgSchool    = get_setting('school_name', 'SMP Negeri 3 Gunungsindur');
$cfgTheme     = get_setting('theme', 'light');
$cfgThreshold = get_setting('levenshtein_threshold', '3');
$cfgApiKey    = get_setting('google_vision_api_key', '');

// Ambil daftar seluruh pengguna
$users = $pdo->query("SELECT * FROM users ORDER BY id ASC")->fetchAll();

$pageTitle = 'Pengaturan Sistem & Akun - SMPN 3 Gunungsindur';
$active = 'pengaturan';
include __DIR__ . '/partials/header.php';
include __DIR__ . '/partials/sidebar.php';
?>

<div class="main-content">
  <nav class="top-navbar d-flex justify-content-between align-items-center">
    <div>
      <span class="fw-semibold">Pengaturan Sistem & Manajemen Akun</span>
      <span class="text-muted small ms-2 d-none d-md-inline">| Konfigurasi Parameter OCR, Levenshtein & Hak Akses</span>
    </div>
    <div>
      <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalTambahUser">
        <i class="fa fa-user-plus me-1"></i> Tambah Pengguna
      </button>
    </div>
  </nav>

  <div class="container-fluid py-4 px-4">
    <?php if (isset($_GET['msg'])): ?>
      <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
        <i class="fa fa-check-circle me-1"></i>
        <?php
          if ($_GET['msg'] === 'settings_saved') echo 'Konfigurasi sistem dan parameter algoritma berhasil disimpan.';
          elseif ($_GET['msg'] === 'user_added') echo 'Akun pengguna baru berhasil ditambahkan.';
          elseif ($_GET['msg'] === 'user_updated') echo 'Data pengguna berhasil diperbarui.';
          elseif ($_GET['msg'] === 'user_deleted') echo 'Akun pengguna berhasil dihapus.';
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

    <div class="row g-4">
      <!-- Kolom Kiri: Parameter Sistem & Algoritma -->
      <div class="col-lg-5">
        <div class="card shadow-sm p-4 h-100">
          <h5 class="fw-bold mb-1"><i class="fa fa-sliders text-primary me-2"></i> Parameter OCR & Sistem</h5>
          <p class="small text-muted mb-3">Konfigurasi ambang batas (threshold) algoritma Levenshtein Distance, Cloud Vision API, dan tampilan aplikasi.</p>

          <form method="post">
            <input type="hidden" name="action" value="save_settings">

            <div class="mb-3">
              <label class="form-label fw-semibold small">Nama Instansi / Sekolah</label>
              <input type="text" name="school_name" value="<?php echo esc($cfgSchool); ?>" class="form-control" required>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small d-block">Tema Antarmuka (Mode Terang / Gelap)</label>
              <div class="d-flex align-items-center justify-content-between p-2 border rounded-3">
                <span class="small">
                  <?php echo $cfgTheme === 'dark' ? '🌙 <strong>Dark Mode</strong> Aktif' : '☀️ <strong>Light Mode</strong> Aktif'; ?>
                </span>
                <a href="pengaturan.php?toggle_theme=1" class="theme-swipe-switch" title="Geser untuk mengganti tema secara instan">
                  <span class="swipe-icon text-warning"><i class="fa fa-sun"></i></span>
                  <span class="swipe-icon text-info"><i class="fa fa-moon"></i></span>
                  <span class="swipe-thumb"></span>
                </a>
              </div>
              <input type="hidden" name="theme" value="<?php echo esc($cfgTheme); ?>">
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small">
                Threshold Levenshtein Distance (Maksimal Jarak Edit)
              </label>
              <div class="input-group">
                <input type="number" name="levenshtein_threshold" value="<?php echo esc($cfgThreshold); ?>" min="1" max="10" class="form-control" required>
                <span class="input-group-text small">Karakter</span>
              </div>
              <small class="text-muted d-block mt-1" style="font-size:0.76rem;">
                Rekomendasi Sistem: <strong>2 atau 3</strong>. Jika jarak edit kata hasil OCR terhadap Kamus Master &le; nilai ini, kata akan dikoreksi otomatis.
              </small>
            </div>

            <div class="mb-4">
              <label class="form-label fw-semibold small">Google Cloud Vision API Key (Opsional / Mode Hybrid)</label>
              <input type="password" name="google_vision_api_key" value="<?php echo esc($cfgApiKey); ?>" class="form-control" placeholder="Kosongkan jika menggunakan mode simulasi lokal">
              <small class="text-muted d-block mt-1" style="font-size:0.76rem;">
                Disimpan secara aman di tabel <code>settings</code> untuk autentifikasi endpoint REST Google Vision.
              </small>
            </div>

            <button type="submit" class="btn btn-primary w-100 fw-semibold">
              <i class="fa fa-save me-1"></i> Simpan Konfigurasi Sistem
            </button>
          </form>
        </div>
      </div>

      <!-- Kolom Kanan: Manajemen Pengguna Multi-Role -->
      <div class="col-lg-7">
        <div class="card shadow-sm p-4 h-100">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
              <h5 class="fw-bold mb-1"><i class="fa fa-users-gear text-primary me-2"></i> Daftar Akun Pengguna</h5>
              <p class="small text-muted mb-0">Manajemen hak akses Administrator IT, Petugas Perpustakaan, dan Kepala Perpustakaan.</p>
            </div>
            <span class="badge bg-secondary"><?php echo count($users); ?> Akun</span>
          </div>

          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Nama & NIP</th>
                  <th>Username</th>
                  <th>Role</th>
                  <th class="text-center">Status</th>
                  <th class="text-center">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($users as $u): ?>
                  <?php
                    $rBadge = [
                      'admin'   => 'bg-info text-dark',
                      'petugas' => 'bg-success',
                      'kepala'  => 'bg-warning text-dark'
                    ][$u['role']] ?? 'bg-secondary';
                  ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?php echo esc($u['fullname']); ?></div>
                      <small class="text-muted">NIP/ID: <?php echo esc($u['nip'] ?: '-'); ?></small>
                    </td>
                    <td><code><?php echo esc($u['username']); ?></code></td>
                    <td><span class="badge <?php echo $rBadge; ?>"><?php echo strtoupper(esc($u['role'])); ?></span></td>
                    <td class="text-center">
                      <?php if ((int)$u['is_active'] === 1): ?>
                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Aktif</span>
                      <?php else: ?>
                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Nonaktif</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-center">
                      <div class="d-flex justify-content-center gap-1">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalEditUser<?php echo (int)$u['id']; ?>" title="Edit / Reset Password">
                          <i class="fa fa-pen-to-square"></i>
                        </button>
                        <?php if ((int)$u['id'] !== (int)current_user()['id']): ?>
                          <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalHapusUser<?php echo (int)$u['id']; ?>" title="Hapus Akun">
                            <i class="fa fa-trash"></i>
                          </button>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>

<!-- Modal Edit Pengguna -->
<?php foreach ($users as $u): ?>
<div class="modal fade" id="modalEditUser<?php echo (int)$u['id']; ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <input type="hidden" name="action" value="update_user">
      <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
      <div class="modal-header">
        <h6 class="modal-title fw-bold">Edit Akun: <?php echo esc($u['username']); ?></h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nama Lengkap</label>
          <input type="text" name="fullname" value="<?php echo esc($u['fullname']); ?>" class="form-control" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">NIP / ID Pegawai</label>
          <input type="text" name="nip" value="<?php echo esc($u['nip']); ?>" class="form-control">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Role Hak Akses</label>
          <select name="role" class="form-select" <?php echo (int)$u['id'] === (int)current_user()['id'] ? 'disabled' : ''; ?>>
            <option value="admin" <?php echo $u['role'] === 'admin' ? 'selected' : ''; ?>>Administrator IT (Full Akses)</option>
            <option value="petugas" <?php echo $u['role'] === 'petugas' ? 'selected' : ''; ?>>Petugas Perpustakaan (Scan & Katalog)</option>
            <option value="kepala" <?php echo $u['role'] === 'kepala' ? 'selected' : ''; ?>>Kepala Perpustakaan (Verifikasi & Laporan)</option>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Reset Password Baru (Opsional)</label>
          <input type="password" name="new_password" class="form-control" placeholder="Kosongkan jika tidak ingin mengubah password">
        </div>
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="is_active" id="activeSwitch<?php echo (int)$u['id']; ?>" value="1" <?php echo (int)$u['is_active'] === 1 ? 'checked' : ''; ?> <?php echo (int)$u['id'] === (int)current_user()['id'] ? 'disabled' : ''; ?>>
          <label class="form-check-label small" for="activeSwitch<?php echo (int)$u['id']; ?>">Akun Aktif (Diizinkan Login)</label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm px-3">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<?php if ((int)$u['id'] !== (int)current_user()['id']): ?>
<div class="modal fade" id="modalHapusUser<?php echo (int)$u['id']; ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <form method="post" class="modal-content border-0 shadow">
      <input type="hidden" name="action" value="delete_user">
      <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
      <div class="modal-body text-center p-4">
        <i class="fa fa-user-xmark fa-3x text-danger mb-3"></i>
        <h6 class="fw-bold mb-2">Hapus Akun?</h6>
        <p class="small text-muted mb-3">Akun <strong><?php echo esc($u['fullname']); ?></strong> (<code><?php echo esc($u['username']); ?></code>) akan dihapus permanen.</p>
        <div class="d-flex justify-content-center gap-2">
          <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-danger btn-sm px-3 fw-semibold"><i class="fa fa-trash me-1"></i> Ya, Hapus</button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php endforeach; ?>

<!-- Modal Tambah Pengguna Baru -->
<div class="modal fade" id="modalTambahUser" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <input type="hidden" name="action" value="add_user">
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="fa fa-user-plus text-primary me-2"></i> Tambah Pengguna Baru</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Username Login</label>
          <input type="text" name="username" class="form-control" placeholder="Contoh: petugas2" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nama Lengkap & Gelar</label>
          <input type="text" name="fullname" class="form-control" placeholder="Nama lengkap petugas" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">NIP / Nomor Identitas</label>
          <input type="text" name="nip" class="form-control" placeholder="Opsional">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Role Hak Akses</label>
          <select name="role" class="form-select">
            <option value="petugas">Petugas Perpustakaan</option>
            <option value="kepala">Kepala Perpustakaan</option>
            <option value="admin">Administrator IT</option>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Password Awal</label>
          <input type="password" name="password" class="form-control" placeholder="Minimal 6 karakter" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm px-3">Buat Akun</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/partials/footer.php'; ?>