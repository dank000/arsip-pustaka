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
  const topNavFirstDiv = document.querySelector('.main-content .top-navbar > div:first-child');

  if (sidebar && topNavFirstDiv && !document.getElementById('sidebarToggleBtn')) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'sidebarToggleBtn';
    btn.className = 'btn btn-sm btn-outline-secondary d-lg-none me-2';
    btn.innerHTML = '<i class="fa fa-bars"></i>';
    btn.addEventListener('click', function () {
      document.body.classList.toggle('sidebar-open');
    });
    topNavFirstDiv.prepend(btn);
  }

  if (backdrop) {
    backdrop.addEventListener('click', function () {
      document.body.classList.remove('sidebar-open');
    });
  }
});
</script>
</body>
</html>