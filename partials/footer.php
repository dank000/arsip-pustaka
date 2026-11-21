<?php
// partials/footer.php
?>
  <footer class="mt-auto py-3 px-4 border-top text-muted small d-flex justify-content-between align-items-center" style="background: var(--bg-card);">
    <div>
      &copy; <?php echo date('Y'); ?> <strong>SMP Negeri 3 Gunungsindur</strong> • Sistem Digitalisasi Arsip Pustaka
    </div>
    <div>
      <span class="badge bg-secondary bg-opacity-10 text-secondary border">Cloud Vision API + Levenshtein Distance</span>
    </div>
  </footer>
</div><!-- /.main-content -->

<div class="modal fade" id="logoutModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title fw-bold">Konfirmasi Logout</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body small">
        Apakah Anda yakin ingin keluar dari sistem Arsip Pustaka?
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <a href="logout.php" class="btn btn-danger btn-sm">Ya, Logout</a>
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

    let rightDiv = topNav.querySelector(':scope > div:last-child');
    if (!rightDiv || rightDiv === firstDiv) {
      rightDiv = document.createElement('div');
      rightDiv.className = 'd-flex align-items-center gap-2';
      topNav.appendChild(rightDiv);
    }

    // 1. Tombol Hamburger Mobile
    if (sidebar && !document.getElementById('sidebarToggleBtn')) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.id = 'sidebarToggleBtn';
      btn.className = 'btn btn-sm btn-outline-secondary d-lg-none me-2';
      btn.innerHTML = '<i class="fa fa-bars"></i>';
      btn.addEventListener('click', function () {
        document.body.classList.toggle('sidebar-open');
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