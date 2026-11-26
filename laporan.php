<?php
require_once __DIR__ . '/includes/init.php';
require_login();

// 1. Mengambil Data Ringkasan (Statistik)
$totalArsip = 0;
$totalUji = 0;
$avgSim = 0;
$avgDist = 0;
$avgTime = 0;

try {
    // Total Arsip di Katalog
    $stmtArsipCount = db()->query("SELECT COUNT(*) as total FROM archives");
    $totalArsip = $stmtArsipCount->fetchColumn();

    // Rata-rata dari Log Pengujian (Tabel ocr_levenshtein_logs)
    $stmtStats = db()->query("
        SELECT 
            COUNT(*) as total_uji, 
            AVG(avg_similarity) as avg_sim, 
            AVG(avg_distance) as avg_dist, 
            AVG(processing_time_ms) as avg_time 
        FROM ocr_levenshtein_logs
    ");
    $stats = $stmtStats->fetch();
    if ($stats) {
        $totalUji = $stats['total_uji'] ?? 0;
        $avgSim = round($stats['avg_sim'] ?? 0, 2);
        $avgDist = round($stats['avg_dist'] ?? 0, 2);
        $avgTime = round($stats['avg_time'] ?? 0, 2);
    }
} catch (PDOException $e) {
    $error_stats = "Gagal memuat statistik: " . $e->getMessage();
}

// 2. Mengambil Data untuk Tabel Laporan
$arsipData = [];
$ujiData = [];
try {
    // Data Katalog Arsip
    $stmtArsip = db()->query("SELECT * FROM archives ORDER BY created_at DESC");
    $arsipData = $stmtArsip->fetchAll();

    // Data Pengujian Algoritma
    $stmtUji = db()->query("SELECT * FROM ocr_levenshtein_logs ORDER BY created_at DESC");
    $ujiData = $stmtUji->fetchAll();
} catch (PDOException $e) {
    // Menangkap error jika tabel ocr_levenshtein_logs belum terbuat di database
    $error_data = "Beberapa tabel belum tersedia atau terjadi kesalahan: " . $e->getMessage();
}

$rekapYear  = (int)($_GET['rekap_tahun'] ?? date('Y'));
$rekapMonth = (int)($_GET['rekap_bulan'] ?? 0);
$monthlyTotals = array_fill(1, 12, 0);
$classRecap = [];
try {
    $stmtM = db()->prepare("SELECT MONTH(loan_date) AS bln, COUNT(*) AS jml FROM loans WHERE YEAR(loan_date) = ? GROUP BY MONTH(loan_date)");
    $stmtM->execute([$rekapYear]);
    foreach ($stmtM->fetchAll() as $mr) {
        $monthlyTotals[(int)$mr['bln']] = (int)$mr['jml'];
    }

    $sqlClass = "SELECT COALESCE(NULLIF(TRIM(class_name), ''), borrower_role) AS kelas, COUNT(*) AS total_pinjam,
                 SUM(CASE WHEN status = 'Kembali' THEN 1 ELSE 0 END) AS kembali,
                 SUM(CASE WHEN status IN ('Dipinjam', 'Terlambat') THEN 1 ELSE 0 END) AS belum_kembali
                 FROM loans WHERE YEAR(loan_date) = ?";
    $pClass = [$rekapYear];
    if ($rekapMonth >= 1 && $rekapMonth <= 12) {
        $sqlClass .= " AND MONTH(loan_date) = ?";
        $pClass[] = $rekapMonth;
    }
    $sqlClass .= " GROUP BY kelas ORDER BY total_pinjam DESC, kelas ASC";
    $stmtC = db()->prepare($sqlClass);
    $stmtC->execute($pClass);
    $classRecap = $stmtC->fetchAll();
} catch (PDOException $e) {}

$pageTitle = 'Laporan & Rekapitulasi - Perpustakaan Aksara';
require_once 'partials/header.php';
require_once 'partials/sidebar.php';
?>

<style>
/* CSS khusus untuk mode cetak laporan */
@media print {
    body { background-color: #fff; }
    .no-print, .sidebar, .top-navbar, .btn { display: none !important; }
    .main-content { margin-left: 0 !important; padding: 0 !important; }
    .card { border: none !important; box-shadow: none !important; }
    .nav-tabs { display: none !important; }
    .tab-content > .tab-pane { display: block !important; opacity: 1 !important; }
    /* Hanya tampilkan tab yang sedang aktif saat dicetak */
    .tab-content > .tab-pane:not(.active) { display: none !important; }
    .table { width: 100% !important; font-size: 12px; }
    .print-header { display: block !important; text-align: center; margin-bottom: 20px; }
}
.print-header { display: none; }
</style>

<main id="main" class="main-content p-4">
    <div class="container-fluid no-print">
        <h2 class="text-maroon mb-1"><i class="bi bi-file-earmark-bar-graph"></i> Laporan & Pengujian Sistem</h2>
        <p class="text-muted mb-4">Modul cetak data inventaris perpustakaan dan riwayat akurasi koreksi OCR.</p>

        <?php if (isset($error_data)): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($error_data); ?>
                <br><small>Abaikan pesan ini jika Anda belum melakukan pemindaian OCR (karena tabel log otomatis dibuat setelah scan pertama).</small>
            </div>
        <?php endif; ?>

        <!-- Kartu Statistik -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card bg-white border-0 shadow-sm border-start border-primary border-4 h-100">
                    <div class="card-body">
                        <h6 class="text-muted fw-semibold mb-1">Total Arsip Buku</h6>
                        <h3 class="fw-bold mb-0 text-dark"><?= $totalArsip; ?> <span class="fs-6 text-muted fw-normal">Buku</span></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-0 shadow-sm border-start border-success border-4 h-100">
                    <div class="card-body">
                        <h6 class="text-muted fw-semibold mb-1">Rata-rata Akurasi (Similarity)</h6>
                        <h3 class="fw-bold mb-0 text-success"><?= $avgSim; ?>%</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-0 shadow-sm border-start border-warning border-4 h-100">
                    <div class="card-body">
                        <h6 class="text-muted fw-semibold mb-1">Rata-rata Edit Distance</h6>
                        <h3 class="fw-bold mb-0 text-warning"><?= $avgDist; ?> <span class="fs-6 text-muted fw-normal">Karakter</span></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-0 shadow-sm border-start border-info border-4 h-100">
                    <div class="card-body">
                        <h6 class="text-muted fw-semibold mb-1">Rata-rata Waktu Proses</h6>
                        <h3 class="fw-bold mb-0 text-info"><?= $avgTime; ?> <span class="fs-6 text-muted fw-normal">ms</span></h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Navigasi Tabs -->
        <ul class="nav nav-tabs border-bottom-0 mb-3" id="laporanTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active fw-bold text-dark border-0 border-bottom border-3 border-primary bg-transparent" id="arsip-tab" data-bs-toggle="tab" data-bs-target="#arsip" type="button" role="tab" aria-selected="true">
                    Laporan Arsip BPKAD
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-bold text-muted border-0 bg-transparent" id="uji-tab" data-bs-toggle="tab" data-bs-target="#uji" type="button" role="tab" aria-selected="false" onclick="changeTabStyle(this)">
                    Riwayat & Akurasi OCR (Levenshtein)
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-bold text-muted border-0 bg-transparent" id="rekap-tab" data-bs-toggle="tab" data-bs-target="#rekapPinjam" type="button" role="tab" aria-selected="false" onclick="changeTabStyle(this)">
                    Rekap Peminjaman Bulanan (Per Kelas)
                </button>
            </li>
        </ul>
    </div> <!-- End container-fluid no-print -->

    <!-- Konten Tabs -->
    <div class="container-fluid">
        <div class="tab-content bg-white shadow-sm rounded border p-4" id="laporanTabsContent">
            
            <!-- TAB 1: Laporan Arsip BPKAD -->
            <div class="tab-pane fade show active" id="arsip" role="tabpanel" aria-labelledby="arsip-tab">
                <!-- Header khusus saat di print -->
                <div class="print-header">
                    <h4>LAPORAN INVENTARIS ARSIP BUKU INDUK</h4>
                    <h5>SMP NEGERI 3 GUNUNGSINDUR</h5>
                    <p>Dicetak pada: <?= date('d-m-Y H:i'); ?></p>
                    <hr>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3 no-print">
                    <h5 class="fw-bold mb-0">Tabel Keseluruhan Arsip</h5>
                    <div>
                        <button onclick="window.print()" class="btn btn-sm btn-outline-secondary me-2"><i class="bi bi-printer"></i> Cetak PDF</button>
                        <a href="export_file.php?type=arsip" class="btn btn-sm btn-success"><i class="bi bi-file-earmark-excel"></i> Export Excel</a>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover mb-0" id="tabelArsip">
                        <thead class="table-dark">
                            <tr>
                                <th>No</th>
                                <th>Kode Arsip (Sistem)</th>
                                <th>No. Induk</th>
                                <th>Judul Buku</th>
                                <th>Pengarang</th>
                                <th>Penerbit</th>
                                <th>Tahun</th>
                                <th>Tgl Digitalisasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($arsipData) > 0): ?>
                                <?php $no = 1; foreach($arsipData as $row): ?>
                                <tr>
                                    <td><?= $no++; ?></td>
                                    <td><?= htmlspecialchars($row['archive_code'] ?? '-'); ?></td>
                                    <td><?= htmlspecialchars($row['no_induk']); ?></td>
                                    <td><?= htmlspecialchars($row['title']); ?></td>
                                    <td><?= htmlspecialchars($row['author']); ?></td>
                                    <td><?= htmlspecialchars($row['publisher']); ?></td>
                                    <td><?= htmlspecialchars($row['publish_year']); ?></td>
                                    <td><?= date('d/m/Y', strtotime($row['created_at'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="8" class="text-center">Belum ada data arsip.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 2: Pengujian Bab 4 -->
            <div class="tab-pane fade" id="uji" role="tabpanel" aria-labelledby="uji-tab">
                <!-- Header khusus saat di print -->
                <div class="print-header">
                    <h4>MATRIKS PENGUJIAN ALGORITMA LEVENSHTEIN DISTANCE</h4>
                    <h5>SMP NEGERI 3 GUNUNGSINDUR</h5>
                    <p>Dicetak pada: <?= date('d-m-Y H:i'); ?></p>
                    <hr>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3 no-print">
                    <h5 class="fw-bold mb-0">Log Hasil Pemrosesan OCR & Koreksi Teks</h5>
                    <div>
                        <button onclick="window.print()" class="btn btn-sm btn-outline-secondary me-2"><i class="bi bi-printer"></i> Cetak PDF</button>
                        <a href="export_file.php?type=uji" class="btn btn-sm btn-success"><i class="bi bi-file-earmark-excel"></i> Export Excel</a>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover mb-0" id="tabelUji" style="font-size: 0.85rem;">
                        <thead class="table-primary">
                            <tr>
                                <th>ID Uji</th>
                                <th>Waktu Eksekusi</th>
                                <th>Kata Typo / Dikoreksi</th>
                                <th>Avg. Distance</th>
                                <th>Avg. Similarity</th>
                                <th>Waktu Proses (ms)</th>
                                <th>Tgl Uji</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($ujiData) > 0): ?>
                                <?php foreach($ujiData as $uji): ?>
                                <tr>
                                    <td class="fw-bold text-center">UJI-<?= str_pad($uji['id'], 3, '0', STR_PAD_LEFT); ?></td>
                                    <td>
                                        <button type="button" class="btn btn-xs btn-outline-info w-100 text-start border-0" data-bs-toggle="collapse" data-bs-target="#detailUji<?= $uji['id']; ?>">
                                            Lihat Teks Mentah & Hasil <i class="bi bi-chevron-down float-end"></i>
                                        </button>
                                        <div class="collapse mt-2" id="detailUji<?= $uji['id']; ?>">
                                            <div class="bg-light p-2 border rounded">
                                                <strong>Teks OCR (Mentah):</strong><br>
                                                <span class="text-danger"><?= nl2br(htmlspecialchars($uji['raw_text'])); ?></span>
                                                <hr class="my-1">
                                                <strong>Teks Koreksi:</strong><br>
                                                <span class="text-success"><?= nl2br(htmlspecialchars($uji['corrected_text'])); ?></span>
                                                <?php
                                                $wordDetails = !empty($uji['word_details_json']) ? json_decode($uji['word_details_json'], true) : [];
                                                if (is_array($wordDetails) && count($wordDetails) > 0):
                                                ?>
                                                <hr class="my-2">
                                                <strong>Matriks Perhitungan Kata (Levenshtein):</strong>
                                                <table class="table table-sm table-bordered mt-1 mb-0" style="font-size:0.75rem;">
                                                    <thead>
                                                        <tr>
                                                            <th>Kata Typo (OCR)</th>
                                                            <th>Kamus Master</th>
                                                            <th class="text-center">Distance</th>
                                                            <th class="text-center">Similarity</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($wordDetails as $wd): ?>
                                                        <tr>
                                                            <td class="text-danger"><s><?= htmlspecialchars($wd['original'] ?? ''); ?></s></td>
                                                            <td class="text-success fw-bold"><?= htmlspecialchars($wd['corrected'] ?? ''); ?></td>
                                                            <td class="text-center"><?= htmlspecialchars((string)($wd['distance'] ?? '0')); ?></td>
                                                            <td class="text-center"><?= htmlspecialchars((string)($wd['similarity'] ?? '100')); ?>%</td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-center"><?= $uji['corrected_words_count']; ?> dari <?= $uji['total_words']; ?></td>
                                    <td class="text-center text-warning fw-bold"><?= $uji['avg_distance']; ?></td>
                                    <td class="text-center text-success fw-bold"><?= $uji['avg_similarity']; ?>%</td>
                                    <td class="text-center text-info fw-bold"><?= $uji['processing_time_ms']; ?> ms</td>
                                    <td><?= date('d/m/Y H:i', strtotime($uji['created_at'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="7" class="text-center">Belum ada data log pengujian. Silakan lakukan proses Scan OCR terlebih dahulu.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="tab-pane fade" id="rekapPinjam" role="tabpanel" aria-labelledby="rekap-tab">
                <div class="print-header">
                    <h4>REKAPITULASI PEMINJAMAN BULANAN PER KELAS</h4>
                    <h5>PERPUSTAKAAN AKSARA SMP NEGERI 3 GUNUNGSINDUR (TAHUN <?= $rekapYear; ?>)</h5>
                    <hr>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
                    <h5 class="fw-bold mb-0">Grafik & Rekap Peminjaman Per Kelas</h5>
                    <form method="get" class="d-flex flex-wrap align-items-center gap-2">
                        <input type="hidden" name="tab" value="rekap">
                        <select name="rekap_bulan" class="form-select form-select-sm" style="width: auto;">
                            <option value="0">Semua Bulan</option>
                            <?php
                            $namaBulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
                            foreach ($namaBulan as $num => $nm): ?>
                                <option value="<?= $num; ?>" <?= $rekapMonth === $num ? 'selected' : ''; ?>><?= $nm; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="rekap_tahun" class="form-select form-select-sm" style="width: auto;">
                            <?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 4; $y--): ?>
                                <option value="<?= $y; ?>" <?= $rekapYear === $y ? 'selected' : ''; ?>><?= $y; ?></option>
                            <?php endfor; ?>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
                        <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i> Cetak</button>
                    </form>
                </div>

                <div class="row g-4 mb-4">
                    <div class="col-lg-6">
                        <div class="border rounded p-3 h-100">
                            <h6 class="fw-bold small mb-2">Tren Peminjaman per Bulan (<?= $rekapYear; ?>)</h6>
                            <canvas id="chartPinjamBulan" height="190"></canvas>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="border rounded p-3 h-100">
                            <h6 class="fw-bold small mb-2">Total Peminjaman per Kelas <?= $rekapMonth > 0 ? '(' . $namaBulan[$rekapMonth] . ' ' . $rekapYear . ')' : '(' . $rekapYear . ')'; ?></h6>
                            <canvas id="chartPinjamKelas" height="190"></canvas>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th style="width: 6%;">No</th>
                                <th>Kelas / Jabatan</th>
                                <th class="text-center">Total Peminjaman</th>
                                <th class="text-center">Sudah Kembali</th>
                                <th class="text-center">Belum Kembali</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($classRecap)): ?>
                                <?php $no = 1; foreach ($classRecap as $cr): ?>
                                <tr>
                                    <td><?= $no++; ?></td>
                                    <td class="fw-semibold"><?= htmlspecialchars($cr['kelas']); ?></td>
                                    <td class="text-center fw-bold"><?= (int)$cr['total_pinjam']; ?></td>
                                    <td class="text-center text-success"><?= (int)$cr['kembali']; ?></td>
                                    <td class="text-center text-danger fw-semibold"><?= (int)$cr['belum_kembali']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="text-center text-muted">Belum ada transaksi peminjaman pada periode ini.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</main>

<script>
// Animasi garis bawah tab Bootstrap
function changeTabStyle(clickedTab) {
    const tabs = document.querySelectorAll('#laporanTabs .nav-link');
    tabs.forEach(tab => {
        tab.classList.remove('text-dark', 'border-bottom', 'border-3', 'border-primary');
        tab.classList.add('text-muted', 'border-0');
    });
    clickedTab.classList.remove('text-muted', 'border-0');
    clickedTab.classList.add('text-dark', 'border-bottom', 'border-3', 'border-primary');
}
// Tambahkan event listener untuk tab pertama (Laporan Arsip) jika di klik kembali
document.getElementById('arsip-tab').addEventListener('click', function() {
    changeTabStyle(this);
});

// Fungsi Export ke Excel (Diperbarui menggunakan Blob URL)
function exportTableToExcel(tableID, filename = ''){
    var tableSelect = document.getElementById(tableID);
    var tableClone = tableSelect.cloneNode(true);
    
    // Hapus tombol-tombol agar tidak ikut terekspor
    var buttons = tableClone.querySelectorAll('button');
    buttons.forEach(btn => btn.remove()); 

    // Bungkus HTML dengan tag XML Microsoft Excel dan charset UTF-8 agar format rapi
    var tableHTML = tableClone.outerHTML;
    var html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel">';
    html += '<head><meta charset="UTF-8"></head>';
    html += '<body>' + tableHTML + '</body></html>';
    
    filename = filename ? filename + '.xls' : 'Laporan.xls';
    
    // Buat objek Blob untuk mengatasi blokir "Insecure download" di peramban modern
    var blob = new Blob([html], { type: 'application/vnd.ms-excel' });
    var url = window.URL.createObjectURL(blob);
    
    var downloadLink = document.createElement("a");
    document.body.appendChild(downloadLink);
    downloadLink.href = url;
    downloadLink.download = filename;
    downloadLink.click();
    
    // Bersihkan memori setelah file terunduh
    setTimeout(function() {
        document.body.removeChild(downloadLink);
        window.URL.revokeObjectURL(url);
    }, 100);
}
</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const params = new URLSearchParams(window.location.search);
    if (params.get('tab') === 'rekap') {
        const rekapTabBtn = document.getElementById('rekap-tab');
        if (rekapTabBtn) {
            new bootstrap.Tab(rekapTabBtn).show();
            changeTabStyle(rekapTabBtn);
        }
    }

    const monthlyData = <?= json_encode(array_values($monthlyTotals)); ?>;
    const classLabels = <?= json_encode(array_column($classRecap, 'kelas')); ?>;
    const classCounts = <?= json_encode(array_map('intval', array_column($classRecap, 'total_pinjam'))); ?>;

    const ctxMonth = document.getElementById('chartPinjamBulan');
    if (ctxMonth && window.Chart) {
        new Chart(ctxMonth, {
            type: 'line',
            data: {
                labels: ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'],
                datasets: [{
                    label: 'Jumlah Peminjaman',
                    data: monthlyData,
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37,99,235,0.15)',
                    fill: true,
                    tension: 0.3
                }]
            },
            options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }

    const ctxClass = document.getElementById('chartPinjamKelas');
    if (ctxClass && window.Chart) {
        new Chart(ctxClass, {
            type: 'bar',
            data: {
                labels: classLabels.length ? classLabels : ['Belum ada data'],
                datasets: [{
                    label: 'Total Pinjam',
                    data: classCounts.length ? classCounts : [0],
                    backgroundColor: '#10b981',
                    borderRadius: 6
                }]
            },
            options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }
});
</script>
<?php require_once 'partials/footer.php'; ?>