<?php
session_start();
require_once 'includes/init.php';

// Tentukan jenis laporan yang ingin diekspor (arsip atau uji)
$type = $_GET['type'] ?? 'arsip';

// Set Header agar browser otomatis mengunduhnya sebagai file Excel
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Pragma: no-cache");
header("Expires: 0");

echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel">';
echo '<head><meta charset="UTF-8"></head>';
echo '<body>';

if ($type === 'arsip') {
    $filename = "Laporan_Arsip_SMPN3_" . date('Ymd') . ".xls";
    header("Content-Disposition: attachment; filename=\"$filename\"");
    
    // Ambil data arsip
    $stmt = db()->query("SELECT * FROM archives ORDER BY created_at DESC");
    $arsipData = $stmt->fetchAll();
    
    echo '<h3 style="text-align:center;">LAPORAN INVENTARIS ARSIP BUKU INDUK<br>SMP NEGERI 3 GUNUNGSINDUR</h3>';
    echo '<table border="1" cellpadding="5">';
    echo '<thead style="background-color: #343a40; color: #ffffff;">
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
          </thead><tbody>';
          
    $no = 1;
    foreach($arsipData as $row) {
        echo '<tr>';
        echo '<td>' . $no++ . '</td>';
        echo '<td>' . htmlspecialchars($row['archive_code'] ?? '-') . '</td>';
        echo '<td>' . htmlspecialchars($row['no_induk']) . '</td>';
        echo '<td>' . htmlspecialchars($row['title']) . '</td>';
        echo '<td>' . htmlspecialchars($row['author']) . '</td>';
        echo '<td>' . htmlspecialchars($row['publisher']) . '</td>';
        echo '<td>' . htmlspecialchars($row['publish_year']) . '</td>';
        echo '<td>' . date('d/m/Y', strtotime($row['created_at'])) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';

} elseif ($type === 'uji') {
    $filename = "Matriks_Uji_Bab4_" . date('Ymd') . ".xls";
    header("Content-Disposition: attachment; filename=\"$filename\"");
    
    // Ambil data uji
    $stmt = db()->query("SELECT * FROM ocr_levenshtein_logs ORDER BY created_at DESC");
    $ujiData = $stmt->fetchAll();
    
    echo '<h3 style="text-align:center;">MATRIKS PENGUJIAN ALGORITMA LEVENSHTEIN DISTANCE<br>SKRIPSI DIGITALISASI ARSIP (BAB 4)</h3>';
    echo '<table border="1" cellpadding="5">';
    echo '<thead style="background-color: #0d6efd; color: #ffffff;">
            <tr>
                <th>ID Uji</th>
                <th>Kata Dikoreksi</th>
                <th>Total Kata</th>
                <th>Avg. Distance</th>
                <th>Avg. Similarity (%)</th>
                <th>Waktu Proses (ms)</th>
                <th>Teks Mentah (OCR)</th>
                <th>Teks Hasil Koreksi</th>
                <th>Tgl Uji</th>
            </tr>
          </thead><tbody>';
          
    foreach($ujiData as $uji) {
        echo '<tr>';
        echo '<td>UJI-' . str_pad($uji['id'], 3, '0', STR_PAD_LEFT) . '</td>';
        echo '<td>' . $uji['corrected_words_count'] . '</td>';
        echo '<td>' . $uji['total_words'] . '</td>';
        echo '<td>' . $uji['avg_distance'] . '</td>';
        echo '<td>' . $uji['avg_similarity'] . '%</td>';
        echo '<td>' . $uji['processing_time_ms'] . '</td>';
        echo '<td>' . htmlspecialchars($uji['raw_text']) . '</td>';
        echo '<td>' . htmlspecialchars($uji['corrected_text']) . '</td>';
        echo '<td>' . date('d/m/Y H:i', strtotime($uji['created_at'])) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
}

echo '</body></html>';
exit;