<?php
// partials/sidebar.php
$current = isset($active) && is_string($active) ? $active : pathinfo($_SERVER['PHP_SELF'], PATHINFO_FILENAME);
if (!function_exists('_is_active')) {
    function _is_active($key, $current) { return $key === $current ? 'active' : ''; }
}

$logoUrl = get_school_logo();

$userRole = current_user()['role'] ?? 'petugas';
$roleBadge = [
    'admin'   => ['label' => 'Administrator IT', 'class' => 'bg-info text-dark'],
    'petugas' => ['label' => 'Petugas Pustaka', 'class' => 'bg-success'],
    'kepala'  => ['label' => 'Kepala Pustaka', 'class' => 'bg-warning text-dark'],
][$userRole] ?? ['label' => 'User', 'class' => 'bg-secondary'];
?>
<div class="sidebar" id="appSidebar">
  <div class="sidebar-header p-3 border-bottom border-secondary border-opacity-25 d-flex align-items-center">
    <?php if ($logoUrl): ?>
      <img src="<?php echo esc($logoUrl); ?>" alt="Logo SMPN 3" class="me-3" style="height:56px;width:56px;object-fit:contain;">
    <?php else: ?>
      <div class="rounded-3 bg-primary text-white d-flex align-items-center justify-content-center me-3" style="height:52px;width:52px;flex-shrink:0;">
        <i class="fa fa-book-open"></i>
      </div>
    <?php endif; ?>
    <div>
      <h6 class="fw-bold mb-0 text-white">PERPUSTAKAAN AKSARA</h6>
      <small class="text-info d-block" style="font-size:0.74rem;">SMPN 3 GUNUNGSINDUR</small>
      <span class="badge <?php echo $roleBadge['class']; ?> mt-1" style="font-size:0.68rem;">
        <?php echo esc($roleBadge['label']); ?>
      </span>
    </div>
  </div>

  <div class="list-group list-group-flush flex-grow-1 py-2">
    <div class="px-3 py-1 text-uppercase text-secondary fw-semibold" style="font-size:0.7rem;">Menu Utama</div>
    <a href="dashboard.php" class="list-group-item list-group-item-action <?php echo _is_active('dashboard', $current); ?>">
      <i class="fa fa-compass sidebar-icon"></i> Portal & Dashboard
    </a>

    <?php if (in_array($userRole, ['admin', 'petugas'], true)): ?>
    <div class="px-3 pt-3 pb-1 text-uppercase text-secondary fw-semibold" style="font-size:0.7rem;">DIGITALISASI ARSIP</div>
    <a href="scan_ocr.php" class="list-group-item list-group-item-action <?php echo _is_active('scan_ocr', $current); ?>">
      <i class="fa fa-camera-retro sidebar-icon"></i> Scan OCR & Levenshtein
    </a>
    <a href="kamus_master.php" class="list-group-item list-group-item-action <?php echo _is_active('kamus_master', $current); ?>">
      <i class="fa fa-spell-check sidebar-icon"></i> Kamus Kata Master
    </a>
    <?php endif; ?>

    <div class="px-3 pt-3 pb-1 text-uppercase text-secondary fw-semibold" style="font-size:0.7rem;">Koleksi & Sirkulasi</div>
    <a href="arsip_buku.php" class="list-group-item list-group-item-action <?php echo _is_active('arsip_buku', $current); ?>">
      <i class="fa fa-book-atlas sidebar-icon"></i> Data Arsip Buku Induk
    </a>
    <a href="sirkulasi.php" class="list-group-item list-group-item-action <?php echo _is_active('sirkulasi', $current); ?>">
      <i class="fa fa-hand-holding-hand sidebar-icon"></i> Sirkulasi Peminjaman
    </a>
    <a href="laporan.php" class="list-group-item list-group-item-action <?php echo _is_active('laporan', $current); ?>">
      <i class="fa fa-flask sidebar-icon"></i> Laporan & Rekapitulasi
    </a>

    <div class="px-3 pt-3 pb-1 text-uppercase text-secondary fw-semibold" style="font-size:0.7rem;">Sistem & Publik</div>
    <a href="index.php" class="list-group-item list-group-item-action">
      <i class="fa fa-globe sidebar-icon"></i> Katalog Publik (OPAC)
    </a>
    <?php if ($userRole === 'admin'): ?>
    <a href="pengaturan.php" class="list-group-item list-group-item-action <?php echo _is_active('pengaturan', $current); ?>">
      <i class="fa fa-sliders sidebar-icon"></i> Pengaturan & Akun
    </a>
    <?php endif; ?>
  </div>

  <div class="p-3 border-top border-secondary border-opacity-25">
    <button class="btn btn-outline-light btn-sm w-100 rounded-pill" data-bs-toggle="modal" data-bs-target="#logoutModal" title="Keluar Sesi">
      <i class="fa fa-sign-out-alt"></i> <span class="btn-logout-text ms-1">Keluar Sesi</span>
    </button>
  </div>
</div>

<style>
  #appSidebar .list-group-item {
    background: transparent;
    color: #cbd5e1;
    border: none;
    padding: 0.65rem 1.25rem;
    font-size: 0.88rem;
  }
  #appSidebar .sidebar-icon {
    width: 24px;
    text-align: center;
    margin-right: 8px;
    color: #64748b;
  }
  #appSidebar .list-group-item:hover {
    background: rgba(255,255,255,0.06);
    color: #ffffff;
  }
  #appSidebar .list-group-item.active {
    background: #2563eb;
    color: #ffffff;
    font-weight: 600;
  }
  #appSidebar .list-group-item.active .sidebar-icon {
    color: #ffffff !important;
  }
  body.app-layout, .main-content {
    overflow-x: clip !important;
  }
  .main-content {
    transition: margin-left 0.28s cubic-bezier(0.4, 0, 0.2, 1), width 0.28s cubic-bezier(0.4, 0, 0.2, 1);
  }
  #appSidebar {
    transition: width 0.28s cubic-bezier(0.4, 0, 0.2, 1), transform 0.28s cubic-bezier(0.4, 0, 0.2, 1);
    overflow-x: hidden;
  }
  #appSidebar .list-group {
    overflow-y: auto;
    overflow-x: hidden;
    min-height: 0;
    scrollbar-width: thin;
  }
  #appSidebar .list-group-item {
    flex-shrink: 0;
    line-height: 1.45;
    padding: 0.56rem 1.15rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    transition: padding 0.28s cubic-bezier(0.4, 0, 0.2, 1), background-color 0.2s ease, color 0.2s ease;
  }
  #appSidebar .sidebar-header img {
    transition: width 0.28s cubic-bezier(0.4, 0, 0.2, 1), height 0.28s cubic-bezier(0.4, 0, 0.2, 1), margin 0.28s cubic-bezier(0.4, 0, 0.2, 1);
  }
  body.sidebar-no-transition #appSidebar,
  body.sidebar-no-transition .main-content,
  body.sidebar-no-transition #appSidebar .list-group-item,
  body.sidebar-no-transition #appSidebar .sidebar-header img {
    transition: none !important;
  }
  @media (min-width: 992px) {
    body.sidebar-collapsed #appSidebar {
      width: 74px !important;
      transform: none !important;
    }
    body.sidebar-collapsed .main-content {
      margin-left: 74px !important;
      width: calc(100% - 74px) !important;
    }
    body.sidebar-collapsed #appSidebar .sidebar-header {
      justify-content: center;
      padding: 0.75rem 0.5rem !important;
    }
    body.sidebar-collapsed #appSidebar .sidebar-header img {
      margin-right: 0 !important;
      width: 40px !important;
      height: 40px !important;
    }
    body.sidebar-collapsed #appSidebar .sidebar-header > div,
    body.sidebar-collapsed #appSidebar .text-uppercase,
    body.sidebar-collapsed #appSidebar .btn-logout-text {
      display: none !important;
    }
    body.sidebar-collapsed #appSidebar .list-group-item {
      text-align: center;
      padding: 0.75rem 0 !important;
      font-size: 0 !important;
    }
    body.sidebar-collapsed #appSidebar .list-group-item .sidebar-icon {
      font-size: 1.1rem;
      margin-right: 0 !important;
      width: auto;
    }
  }
  #sidebarToggleBtn {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    border: 1px solid transparent;
    background: transparent;
    color: inherit;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    flex-shrink: 0;
    transition: background-color 0.2s ease, color 0.2s ease;
  }
  #sidebarToggleBtn:hover {
    background-color: rgba(148, 163, 184, 0.18);
    color: #2563eb;
  }
</style>

<script>
(function () {
  if (window.innerWidth >= 992 && localStorage.getItem('sidebar_collapsed') === '1') {
    document.body.classList.add('sidebar-no-transition', 'sidebar-collapsed');
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        document.body.classList.remove('sidebar-no-transition');
      });
    });
  }
})();
</script>