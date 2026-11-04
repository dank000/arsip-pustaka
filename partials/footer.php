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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>