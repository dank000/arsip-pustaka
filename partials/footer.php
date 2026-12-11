<?php
// partials/footer.php
?>
  <footer id="appMainFooter" class="mt-auto py-3 px-4 border-top text-muted small d-flex flex-wrap justify-content-between align-items-center gap-2 no-print" style="background: var(--bg-card);">
    <div>
      &copy; <?php echo date('Y'); ?> <strong>Perpustakaan Aksara</strong> • SMP Negeri 3 Gunungsindur
    </div>
    <div>
      <span>Sistem Informasi Perpustakaan Sekolah</span>
    </div>
  </footer>
</div>

<div class="modal fade" id="logoutModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content border-0 shadow-lg rounded-4">
      <div class="modal-body text-center p-4">
        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-danger bg-opacity-10 text-danger mb-3" style="width: 60px; height: 60px;">
          <i class="fa fa-right-from-bracket fa-2x"></i>
        </div>
        <h6 class="fw-bold mb-1">Keluar dari Sesi?</h6>
        <p class="small text-muted mb-4">
          Anda akan keluar dari sistem Perpustakaan Aksara dan perlu login kembali untuk mengakses dashboard.
        </p>
        <div class="d-flex justify-content-center gap-2">
          <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
          <a href="logout.php" class="btn btn-danger btn-sm rounded-pill px-4 fw-semibold">
            <i class="fa fa-sign-out-alt me-1"></i> Ya, Keluar
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const sidebar = document.getElementById('appSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const mainContent = document.querySelector('.main-content');
  const appFooter = document.getElementById('appMainFooter');

  if (mainContent && appFooter && !mainContent.contains(appFooter)) {
    mainContent.appendChild(appFooter);
  }

  // Jika halaman belum punya .top-navbar, buatkan otomatis agar konsisten
  if (mainContent && !mainContent.querySelector('.top-navbar')) {
    const autoNav = document.createElement('nav');
    autoNav.className = 'top-navbar d-flex justify-content-between align-items-center mb-3 no-print';
    autoNav.innerHTML = '<div><span class="fw-semibold">' + document.title + '</span></div><div class="d-flex align-items-center gap-2"></div>';
    mainContent.prepend(autoNav);
  }

  const topNav = document.querySelector('.main-content .top-navbar');
  if (topNav) {
    let firstDiv = topNav.querySelector(':scope > div:first-child');
    if (!firstDiv) {
      const span = topNav.querySelector(':scope > span');
      firstDiv = document.createElement('div');
      if (span) firstDiv.appendChild(span);
      topNav.prepend(firstDiv);
    }
    firstDiv.classList.add('d-flex', 'align-items-center', 'gap-2');

    let rightDiv = topNav.querySelector(':scope > div:last-child');
    if (!rightDiv || rightDiv === firstDiv) {
      rightDiv = document.createElement('div');
      rightDiv.className = 'd-flex align-items-center gap-2';
      topNav.appendChild(rightDiv);
    }

    if (sidebar && !document.getElementById('sidebarToggleBtn')) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.id = 'sidebarToggleBtn';
      btn.title = 'Tampilkan / Sembunyikan Menu Samping';
      btn.innerHTML = '<i class="fa fa-bars-staggered"></i>';
      btn.addEventListener('click', function () {
        if (window.innerWidth >= 992) {
          const isCollapsed = document.body.classList.toggle('sidebar-collapsed');
          localStorage.setItem('sidebar_collapsed', isCollapsed ? '1' : '0');
        } else {
          document.body.classList.toggle('sidebar-open');
        }
      });
      firstDiv.prepend(btn);
    }

    }

  if (backdrop) {
    backdrop.addEventListener('click', function () {
      document.body.classList.remove('sidebar-open');
    });
  }

  // Animasi Stagger Card & Tabel ala motion.dev / anime.js
  if (window.anime) {
    anime({
      targets: '.card, .europeana-hero',
      translateY: [14, 0],
      opacity: [0, 1],
      delay: anime.stagger(55, { start: 40 }),
      duration: 520,
      easing: 'easeOutCubic'
    });
  }
});
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/animejs/3.2.1/anime.min.js"></script>
</body>
</html>