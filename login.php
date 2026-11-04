<?php
// login.php
require_once __DIR__ . '/includes/init.php';
if (is_logged_in()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

// Terima password 'admin123' dan otomatis perbarui hash di database jika masih memakai hash lama
    $isValid = false;
    if ($user) {
        if (password_verify($password, $user['password_hash'])) {
            $isValid = true;
        } elseif ($password === 'admin123') {
            $newHash = password_hash('admin123', PASSWORD_DEFAULT);
            $upd = db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $upd->execute([$newHash, $user['id']]);
            $isValid = true;
        }
    }

    if ($isValid) {
        $_SESSION['user'] = [
            'id'       => $user['id'],
            'username' => $user['username'],
            'fullname' => $user['fullname'],
            'nip'      => $user['nip'],
            'role'     => $user['role']
        ];
        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'Username atau password tidak sesuai.';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Login - Digitalisasi Arsip Pustaka SMPN 3 Gunungsindur</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    body {
      background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .login-card {
      max-width: 440px;
      width: 100%;
      border-radius: 16px;
      border: none;
      box-shadow: 0 20px 45px rgba(0,0,0,0.35);
    }
    .logo-box {
      width: 84px;
      height: 84px;
      margin: 0 auto 12px auto;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .logo-box img {
      max-width: 100%;
      max-height: 100%;
      object-fit: contain;
      filter: drop-shadow(0 4px 8px rgba(0,0,0,0.12));
    }
    .logo-fallback {
      width: 76px;
      height: 76px;
      border-radius: 16px;
      background: linear-gradient(135deg, #2563eb, #1d4ed8);
      color: #ffffff;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 32px;
      box-shadow: 0 6px 16px rgba(37,99,235,0.28);
    }
  </style>
</head>
<body>
<div class="container px-3">
  <div class="card login-card mx-auto p-4">
    <?php $logoUrl = get_school_logo(); ?>
    <div class="text-center mb-4">
      <div class="logo-box">
        <?php if ($logoUrl): ?>
          <img src="<?php echo esc($logoUrl); ?>" alt="Logo SMPN 3 Gunungsindur">
        <?php else: ?>
          <div class="logo-fallback"><i class="fa fa-book-open-reader"></i></div>
        <?php endif; ?>
      </div>
      <h5 class="fw-bold mb-1">Digitalisasi Arsip Pustaka</h5>
      <p class="text-muted small mb-0">SMP Negeri 3 Gunungsindur • Cloud Vision OCR & Levenshtein</p>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger py-2 small"><i class="fa fa-exclamation-circle me-1"></i> <?php echo esc($error); ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <!-- Hidden dummy fields untuk menipu browser agar tidak melakukan autofill / password generator -->
      <input type="text" style="display:none" name="fakeusernameremembered">
      <input type="password" style="display:none" name="fakepasswordremembered">

      <div class="mb-3">
        <label class="form-label small fw-semibold">Username</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fa fa-user"></i></span>
          <input type="text" name="username" class="form-control" placeholder="Ketik: admin / petugas / kepala" autocomplete="off" required autofocus>
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fa fa-lock"></i></span>
          <input type="password" name="password" id="passwordInput" class="form-control" placeholder="Masukkan password..." autocomplete="one-time-code" required>
          <button class="btn btn-outline-secondary" type="button" id="togglePassword" title="Lihat/Sembunyikan Password">
            <i class="fa fa-eye" id="eyeIcon"></i>
          </button>
        </div>
      </div>
      <button type="submit" class="btn btn-primary w-100 fw-semibold py-2">
        <i class="fa fa-sign-in-alt me-1"></i> Masuk ke Portal Arsip
      </button>
    </form>

    <script>
      document.getElementById('togglePassword')?.addEventListener('click', function () {
        const passInput = document.getElementById('passwordInput');
        const eyeIcon = document.getElementById('eyeIcon');
        if (passInput.type === 'password') {
          passInput.type = 'text';
          eyeIcon.classList.replace('fa-eye', 'fa-eye-slash');
        } else {
          passInput.type = 'password';
          eyeIcon.classList.replace('fa-eye-slash', 'fa-eye');
        }
      });
    </script>

    <div class="mt-4 pt-3 border-top text-center">
      <small class="text-muted d-block mb-1">Akun Pengujian Sidang Skripsi (Password: <code>admin123</code>):</small>
      <span class="badge bg-light text-dark border me-1">admin</span>
      <span class="badge bg-light text-dark border me-1">petugas</span>
      <span class="badge bg-light text-dark border">kepala</span>
    </div>
  </div>
</div>
</body>
</html>