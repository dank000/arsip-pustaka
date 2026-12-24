<?php
require_once __DIR__ . '/includes/init.php';
require_login();

$pdo = db();
$mode = $_GET['mode'] ?? 'single';
$memberId = (int)($_GET['member_id'] ?? 0);
$filterClass = trim($_GET['kelas'] ?? '');

$allMembers = $pdo->query("SELECT * FROM members ORDER BY member_type, class_name, fullname ASC")->fetchAll();
$classList = [];
foreach ($allMembers as $m) {
    $c = trim((string)$m['class_name']);
    if ($c !== '' && !in_array($c, $classList, true)) {
        $classList[] = $c;
    }
}

$cardsToPrint = [];
if ($mode === 'all') {
    $cardsToPrint = $allMembers;
} elseif ($mode === 'class') {
    if ($filterClass === '' && !empty($classList)) {
        $filterClass = $classList[0];
    }
    if ($filterClass !== '') {
        foreach ($allMembers as $m) {
            if (trim((string)$m['class_name']) === $filterClass) {
                $cardsToPrint[] = $m;
            }
        }
    }
} else {
    $mode = 'single';
    foreach ($allMembers as $m) {
        if ((int)$m['id'] === $memberId) {
            $cardsToPrint[] = $m;
            break;
        }
    }
    if (empty($cardsToPrint) && !empty($allMembers)) {
        $cardsToPrint[] = $allMembers[0];
    }
}

$logoUrl = get_school_logo();
$schoolName = get_setting('school_name', 'SMP Negeri 3 Gunungsindur');
$yearNow = (int)date('Y');
$defaultTA = (date('n') >= 7) ? ($yearNow . '/' . ($yearNow + 1)) : (($yearNow - 1) . '/' . $yearNow);
$tahunAjaran = trim($_GET['ta'] ?? $defaultTA) ?: $defaultTA;

$ttdUrl = null;
foreach (['assets/img/ttd_koordinator.png', 'assets/img/ttd_koordinator.jpg', 'assets/img/ttd_koordinator.jpeg'] as $cand) {
    if (file_exists(__DIR__ . '/' . $cand)) {
        $ttdUrl = $cand;
        break;
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Cetak Kartu Anggota - Perpustakaan Aksara</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    body { background: #f1f5f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
    .cards-sheet { display: flex; flex-direction: column; align-items: center; gap: 18px; padding: 12px 0 32px; }
    .card-pair { display: flex; flex-wrap: wrap; justify-content: center; gap: 16px; page-break-inside: avoid; break-inside: avoid; }
    .id-card {
      width: 85.6mm; height: 54mm; border-radius: 3.5mm; overflow: hidden;
      background: #ffffff; color: #0f172a; box-shadow: 0 8px 24px rgba(15,23,42,0.14);
      border: 1px solid #cbd5e1; position: relative; display: flex; flex-direction: column;
      -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    .id-card-header {
      height: 14.5mm; min-height: 14.5mm; max-height: 14.5mm;
      background: linear-gradient(135deg, #1e3a8a, #2563eb); color: #ffffff;
      padding: 0 3.5mm; display: flex; align-items: center; gap: 2.5mm;
      border-bottom: 1mm solid #f59e0b; box-sizing: border-box;
    }
    .id-card-header img { width: 9mm; height: 9mm; object-fit: contain; background: #fff; border-radius: 50%; padding: 0.6mm; flex-shrink: 0; }
    .id-card-title { font-size: 7.4pt; font-weight: 800; letter-spacing: 0.25px; line-height: 1.15; text-transform: uppercase; }
    .id-card-sub { font-size: 5.8pt; opacity: 0.92; line-height: 1.15; }
    .id-card-body { flex: 1; padding: 2mm 3.5mm; display: flex; gap: 3mm; align-items: center; }
    .id-photo-box {
      width: 20mm; height: 25mm; border: 0.4mm solid #94a3b8; border-radius: 1.5mm;
      background: #e2e8f0; overflow: hidden; flex-shrink: 0; position: relative; cursor: pointer;
      display: flex; align-items: center; justify-content: center; color: #64748b; font-size: 6.5pt; text-align: center;
    }
    .id-photo-box img { width: 100%; height: 100%; object-fit: cover; }
    .photo-slot-actions {
      position: absolute; top: 2px; right: 2px; display: none; gap: 2px; z-index: 3;
    }
    .id-photo-box:hover .photo-slot-actions { display: flex; }
    .photo-slot-btn {
      width: 18px; height: 18px; border: 0; border-radius: 3px; padding: 0;
      background: rgba(15, 23, 42, 0.78); color: #fff; font-size: 9px; line-height: 18px;
      text-align: center; cursor: pointer;
    }
    .photo-slot-btn:hover { background: #2563eb; }
    .photo-slot-btn.btn-del:hover { background: #dc2626; }
    .id-info-table { width: 100%; font-size: 6.8pt; line-height: 1.35; border-collapse: collapse; }
    .id-info-table td { padding: 0.3mm 0; vertical-align: top; }
    .id-info-label { width: 17mm; color: #475569; font-weight: 600; }
    .id-info-val { font-weight: 700; color: #0f172a; }
    .id-card-footer {
      height: 5.5mm; background: #f8fafc; border-top: 0.3mm solid #e2e8f0;
      padding: 0 3.5mm; display: flex; justify-content: flex-end; align-items: center; font-size: 5.5pt; color: #475569;
    }
    .id-back-body { flex: 1; padding: 2mm 3.8mm; font-size: 5.9pt; line-height: 1.3; display: flex; flex-direction: column; justify-content: space-between; }
    .id-back-body ol { padding-left: 3.5mm; margin: 0; }
    .id-sign-row { display: flex; justify-content: flex-end; text-align: center; font-size: 5.5pt; line-height: 1.2; }
    .id-sign-img { height: 7.5mm; max-width: 26mm; object-fit: contain; mix-blend-mode: multiply; display: block; margin: 0.3mm auto; }
    @media print {
      @page { size: A4 portrait; margin: 8mm; }
      body { background: #ffffff; }
      .no-print { display: none !important; }
      .cards-sheet { padding: 0; gap: 5mm; }
      .card-pair { gap: 4mm; flex-wrap: nowrap; }
      .id-card { box-shadow: none; border: 0.3mm solid #94a3b8; }
    }
  </style>
</head>
<body>
  <div class="container py-4">
    <div class="card shadow-sm border-0 mb-4 no-print">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <h5 class="fw-bold mb-0"><i class="fa fa-id-card text-primary me-2"></i>Cetak Kartu Anggota Perpustakaan Aksara</h5>
            <small class="text-muted">Ukuran CR80 (85,6 × 54 mm) — Menampilkan <?php echo count($cardsToPrint); ?> kartu siap cetak PDF</small>
          </div>
          <div class="d-flex gap-2">
            <a href="sirkulasi.php" class="btn btn-outline-secondary btn-sm"><i class="fa fa-arrow-left me-1"></i> Kembali</a>
            <button type="button" onclick="window.print()" class="btn btn-primary btn-sm px-3"><i class="fa fa-print me-1"></i> Cetak / Download PDF</button>
          </div>
        </div>

        <form method="get" class="row g-2 align-items-end">
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Mode Cetak</label>
            <select name="mode" class="form-select form-select-sm" onchange="this.form.submit()">
              <option value="single" <?php echo $mode === 'single' ? 'selected' : ''; ?>>1 Anggota</option>
              <option value="class" <?php echo $mode === 'class' ? 'selected' : ''; ?>>Cetak 1 Kelas Sekaligus</option>
              <option value="all" <?php echo $mode === 'all' ? 'selected' : ''; ?>>Cetak Semua Anggota (<?php echo count($allMembers); ?>)</option>
            </select>
          </div>

          <?php if ($mode === 'single'): ?>
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Pilih Anggota</label>
            <select name="member_id" class="form-select form-select-sm" onchange="this.form.submit()">
              <?php foreach ($allMembers as $m): ?>
                <option value="<?php echo (int)$m['id']; ?>" <?php echo (!empty($cardsToPrint) && (int)$cardsToPrint[0]['id'] === (int)$m['id']) ? 'selected' : ''; ?>>
                  <?php echo esc($m['fullname'] . ' — ' . ($m['class_name'] ?: $m['member_type'])); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php elseif ($mode === 'class'): ?>
          <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Pilih Kelas / Jabatan</label>
            <select name="kelas" class="form-select form-select-sm" onchange="this.form.submit()">
              <option value="">-- Pilih Kelas --</option>
              <?php foreach ($classList as $cls): ?>
                <option value="<?php echo esc($cls); ?>" <?php echo $filterClass === $cls ? 'selected' : ''; ?>><?php echo esc($cls); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>

          <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Tahun Ajaran</label>
            <input type="text" name="ta" id="inputTA" value="<?php echo esc($tahunAjaran); ?>" class="form-control form-control-sm">
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">
              <?php echo $mode === 'single' ? 'Pas Foto (Opsional)' : 'Upload Pas Foto Massal'; ?>
            </label>
            <input type="file" id="photoInput" accept="image/*" <?php echo $mode !== 'single' ? 'multiple' : ''; ?> class="form-control form-control-sm">
          </div>
        </form>
        <input type="file" id="singleSlotPhotoInput" accept="image/*" class="d-none">
        <div id="photoMatchInfo" class="small text-success mt-2 d-none"></div>
        <?php if (!$ttdUrl): ?>
          <div class="small text-muted mt-2">
            <i class="fa fa-circle-info text-info me-1"></i> Tips: Simpan potongan gambar tanda tangan Koordinator Perpustakaan di <code>assets/img/ttd_koordinator.png</code> agar otomatis tampil di bagian belakang kartu.
          </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if (empty($cardsToPrint)): ?>
      <div class="alert alert-warning text-center">Pilih anggota atau kelas terlebih dahulu untuk menampilkan kartu.</div>
    <?php else: ?>
      <div class="cards-sheet">
        <?php foreach ($cardsToPrint as $idx => $card): ?>
        <div class="card-pair">
          <div class="id-card">
            <div class="id-card-header">
              <?php if ($logoUrl): ?>
                <img src="<?php echo esc($logoUrl); ?>" alt="Logo">
              <?php endif; ?>
              <div>
                <div class="id-card-title">KARTU ANGGOTA PERPUSTAKAAN AKSARA</div>
                <div class="id-card-sub"><?php echo esc(strtoupper($schoolName)); ?></div>
                <div class="id-card-sub" style="font-size:5.1pt;">Jl. Ciater Desa Rawakalong, Kec. Gunungsindur, Kab. Bogor</div>
              </div>
            </div>
            <div class="id-card-body">
              <div class="id-photo-box card-photo-slot"
                   data-index="<?php echo $idx; ?>"
                   data-name="<?php echo esc($card['fullname']); ?>"
                   data-nis="<?php echo esc($card['nis_nip']); ?>"
                   title="Klik untuk pilih / ganti pas foto <?php echo esc($card['fullname']); ?>">
                <span>PAS FOTO<br>2 × 3</span>
              </div>
              <table class="id-info-table">
                <tr>
                  <td class="id-info-label">No. Anggota</td>
                  <td>: <span class="id-info-val"><?php echo esc($card['nis_nip']); ?></span></td>
                </tr>
                <tr>
                  <td class="id-info-label">Nama</td>
                  <td>: <span class="id-info-val"><?php echo esc($card['fullname']); ?></span></td>
                </tr>
                <tr>
                  <td class="id-info-label">Kelas/Jabatan</td>
                  <td>: <span class="id-info-val"><?php echo esc($card['class_name'] ?: '-'); ?></span></td>
                </tr>
                <tr>
                  <td class="id-info-label">Status</td>
                  <td>: <span class="id-info-val"><?php echo esc($card['member_type']); ?></span></td>
                </tr>
                <tr>
                  <td class="id-info-label">Tahun Ajaran</td>
                  <td>: <span class="id-info-val card-ta-val"><?php echo esc($tahunAjaran); ?></span></td>
                </tr>
              </table>
            </div>
            <div class="id-card-footer">
              <strong>PERPUSTAKAAN AKSARA</strong>
            </div>
          </div>

          <div class="id-card">
            <div class="id-card-header">
              <?php if ($logoUrl): ?>
                <img src="<?php echo esc($logoUrl); ?>" alt="Logo">
              <?php endif; ?>
              <div>
                <div class="id-card-title">TATA TERTIB & KETENTUAN KARTU</div>
                <div class="id-card-sub">PERPUSTAKAAN AKSARA • <?php echo esc(strtoupper($schoolName)); ?></div>
              </div>
            </div>
            <div class="id-back-body">
              <ol>
                <li>Kartu ini wajib dibawa setiap kali meminjam buku di Perpustakaan Aksara.</li>
                <li>Dilarang meminjam buku menggunakan kartu anggota milik orang lain.</li>
                <li>Peminjam wajib menjaga keutuhan buku dan mengembalikan tepat waktu.</li>
                <li>Apabila kartu ini hilang atau rusak, segera lapor kepada petugas perpustakaan.</li>
              </ol>
              <div class="id-sign-row">
                <div>
                  <div>Gunungsindur, <?php echo date('d/m/Y'); ?></div>
                  <div>Koordinator Perpustakaan</div>
                  <?php if ($ttdUrl): ?>
                    <img src="<?php echo esc($ttdUrl); ?>" alt="TTD Koordinator" class="id-sign-img">
                  <?php else: ?>
                    <div style="height: 7.5mm;"></div>
                  <?php endif; ?>
                  <div class="fw-bold text-decoration-underline">Katharina Etyk Sumaryati, S.Pd., M.Pd.</div>
                  <div>NIP. 197205192008012002</div>
                </div>
              </div>
            </div>
            <div class="id-card-footer">
              <strong>PERPUSTAKAAN AKSARA</strong>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <script>
    const slots = Array.from(document.querySelectorAll('.card-photo-slot'));
    const slotUrls = new Array(slots.length).fill(null);
    const photoInput = document.getElementById('photoInput');
    const singleSlotInput = document.getElementById('singleSlotPhotoInput');
    const photoMatchInfo = document.getElementById('photoMatchInfo');
    const isBatchMode = <?php echo $mode !== 'single' ? 'true' : 'false'; ?>;
    let activeSlotIdx = -1;

    function normKey(str) {
      return String(str || '').toLowerCase().replace(/[^a-z0-9]/g, '');
    }

    function renderSlot(idx) {
      const slot = slots[idx];
      if (!slot) return;
      const url = slotUrls[idx];
      if (!url) {
        slot.innerHTML = '<span>PAS FOTO<br>2 × 3</span>';
        return;
      }
      const shiftBtn = isBatchMode
        ? '<button type="button" class="photo-slot-btn btn-shift" title="Siswa ini tidak ikut foto: kosongkan & geser foto ke absen bawahnya"><i class="fa fa-arrow-down"></i></button>'
        : '';
      slot.innerHTML =
        '<img src="' + url + '" alt="Foto Anggota">' +
        '<div class="photo-slot-actions no-print">' +
          shiftBtn +
          '<button type="button" class="photo-slot-btn btn-del" title="Hapus foto ini"><i class="fa fa-times"></i></button>' +
        '</div>';

      slot.querySelector('.btn-del')?.addEventListener('click', function(ev) {
        ev.stopPropagation();
        slotUrls[idx] = null;
        renderSlot(idx);
      });
      slot.querySelector('.btn-shift')?.addEventListener('click', function(ev) {
        ev.stopPropagation();
        for (let i = slots.length - 1; i > idx; i--) {
          slotUrls[i] = slotUrls[i - 1];
        }
        slotUrls[idx] = null;
        for (let i = idx; i < slots.length; i++) renderSlot(i);
      });
    }

    slots.forEach((slot, idx) => {
      slot.addEventListener('click', function() {
        activeSlotIdx = idx;
        singleSlotInput.value = '';
        singleSlotInput.click();
      });
    });

    if (singleSlotInput) {
      singleSlotInput.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (!file || activeSlotIdx < 0) return;
        slotUrls[activeSlotIdx] = URL.createObjectURL(file);
        renderSlot(activeSlotIdx);
      });
    }

    if (photoInput) {
      photoInput.addEventListener('change', function(e) {
        const files = Array.from(e.target.files || []).filter(f => f.type.startsWith('image/'));
        if (!files.length) return;

        if (!isBatchMode) {
          slotUrls[0] = URL.createObjectURL(files[0]);
          renderSlot(0);
          return;
        }

        let matched = 0;
        let unmatchedNames = [];

        files.forEach(file => {
          const baseName = file.name.replace(/\.[^/.]+$/, '').trim();
          const key = normKey(baseName);
          let targetIdx = -1;

          // 1. Cocokkan dengan NIS/NIP atau Nama Lengkap (untuk foto susulan bernamakan siswa)
          if (key.length >= 3) {
            targetIdx = slots.findIndex(s => {
              const nisK = normKey(s.dataset.nis);
              const nameK = normKey(s.dataset.name);
              return (nisK && nisK === key) || (nameK && (nameK === key || nameK.includes(key) || key.includes(nameK)));
            });
          }

          // 2. Cocokkan dengan nomor urut / absen, misal (1).JPG, 01.jpg, 12.jpg
          if (targetIdx === -1) {
            const numMatch = baseName.match(/^\(?0*(\d{1,3})\)?$/);
            if (numMatch) {
              const absen = parseInt(numMatch[1], 10);
              if (absen >= 1 && absen <= slots.length) {
                targetIdx = absen - 1;
              }
            }
          }

          if (targetIdx !== -1) {
            slotUrls[targetIdx] = URL.createObjectURL(file);
            renderSlot(targetIdx);
            matched++;
          } else {
            unmatchedNames.push(file.name);
          }
        });

        if (photoMatchInfo) {
          photoMatchInfo.classList.remove('d-none');
          let msg = '<i class="fa fa-check-circle me-1"></i> <strong>' + matched + '</strong> dari ' + slots.length + ' kartu terisi pas foto.';
          if (unmatchedNames.length > 0) {
            msg += ' <span class="text-muted">(' + unmatchedNames.length + ' file tidak cocok otomatis; klik langsung kotak foto pada kartu untuk memasang foto susulan.)</span>';
          }
          photoMatchInfo.innerHTML = msg;
        }
      });
    }

    const inputTA = document.getElementById('inputTA');
    if (inputTA) {
      inputTA.addEventListener('input', function() {
        document.querySelectorAll('.card-ta-val').forEach(el => {
          el.textContent = inputTA.value;
        });
      });
    }
  </script>
</body>
</html>