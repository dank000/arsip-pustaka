<?php
require_once __DIR__ . '/includes/init.php';
require_login();

// Pastikan PhpSpreadsheet sudah diload
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;

$type = $_GET['type'] ?? 'arsip';

// Inisialisasi Spreadsheet baru
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Style dasar untuk Header Tabel
$headerStyle = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => '343A40'] // Warna abu-abu gelap
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER,
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => '000000']
        ]
    ]
];

if ($type === 'arsip') {
    $filename = "Laporan_Arsip_SMPN3_" . date('Ymd_His') . ".xlsx";
    
    // Judul Laporan
    $sheet->setCellValue('A1', 'LAPORAN INVENTARIS ARSIP BUKU INDUK');
    $sheet->setCellValue('A2', 'SMP NEGERI 3 GUNUNGSINDUR');
    $sheet->mergeCells('A1:H1');
    $sheet->mergeCells('A2:H2');
    $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(14);
    $sheet->getStyle('A1:A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    // Header Tabel
    $headers = ['No', 'Kode Arsip (Sistem)', 'No. Induk', 'Judul Buku', 'Pengarang', 'Penerbit', 'Tahun', 'Tgl Digitalisasi'];
    $col = 'A';
    foreach ($headers as $header) {
        $sheet->setCellValue($col . '4', $header);
        $col++;
    }
    $sheet->getStyle('A4:H4')->applyFromArray($headerStyle);

    // Isi Data
    $stmt = db()->query("SELECT * FROM archives ORDER BY created_at DESC");
    $arsipData = $stmt->fetchAll();
    
    $row = 5;
    $no = 1;
    foreach ($arsipData as $data) {
        $sheet->setCellValue('A' . $row, $no++);
        $sheet->setCellValue('B' . $row, $data['archive_code'] ?? '-');
        $sheet->setCellValueExplicit('C' . $row, $data['no_induk'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('D' . $row, $data['title']);
        $sheet->setCellValue('E' . $row, $data['author']);
        $sheet->setCellValue('F' . $row, $data['publisher']);
        $sheet->setCellValue('G' . $row, $data['publish_year']);
        $sheet->setCellValue('H' . $row, date('d/m/Y', strtotime($data['created_at'])));
        $row++;
    }

    // Auto-size kolom
    foreach (range('A', 'H') as $columnID) {
        $sheet->getColumnDimension($columnID)->setAutoSize(true);
    }

} elseif ($type === 'uji') {
    $filename = "Laporan_Akurasi_OCR_" . date('Ymd_His') . ".xlsx";
    
    // Judul Laporan
    $sheet->setCellValue('A1', 'MATRIKS PENGUJIAN ALGORITMA LEVENSHTEIN DISTANCE');
    $sheet->setCellValue('A2', 'SMP NEGERI 3 GUNUNGSINDUR');
    $sheet->mergeCells('A1:I1');
    $sheet->mergeCells('A2:I2');
    $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(14);
    $sheet->getStyle('A1:A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    // Header Tabel (Warna Biru)
    $headerStyle['fill']['startColor']['rgb'] = '0D6EFD';
    $headers = ['ID Uji', 'Kata Dikoreksi', 'Total Kata', 'Avg. Distance', 'Avg. Similarity (%)', 'Waktu Proses (ms)', 'Teks Mentah (OCR)', 'Teks Hasil Koreksi', 'Tgl Uji'];
    
    $col = 'A';
    foreach ($headers as $header) {
        $sheet->setCellValue($col . '4', $header);
        $col++;
    }
    $sheet->getStyle('A4:I4')->applyFromArray($headerStyle);

    // Isi Data
    $stmt = db()->query("SELECT * FROM ocr_levenshtein_logs ORDER BY created_at DESC");
    $ujiData = $stmt->fetchAll();
    
    $row = 5;
    foreach ($ujiData as $uji) {
        $sheet->setCellValue('A' . $row, 'UJI-' . str_pad($uji['id'], 3, '0', STR_PAD_LEFT));
        $sheet->setCellValue('B' . $row, $uji['corrected_words_count']);
        $sheet->setCellValue('C' . $row, $uji['total_words']);
        $sheet->setCellValue('D' . $row, $uji['avg_distance']);
        $sheet->setCellValue('E' . $row, $uji['avg_similarity']);
        $sheet->setCellValue('F' . $row, $uji['processing_time_ms']);
        $sheet->setCellValue('G' . $row, $uji['raw_text']);
        $sheet->setCellValue('H' . $row, $uji['corrected_text']);
        $sheet->setCellValue('I' . $row, date('d/m/Y H:i', strtotime($uji['created_at'])));
        
        // Wrap text untuk teks panjang
        $sheet->getStyle('G'.$row.':H'.$row)->getAlignment()->setWrapText(true);
        $row++;
    }

    // Auto-size kolom tertentu, atur lebar statis untuk teks panjang
    foreach (range('A', 'F') as $columnID) {
        $sheet->getColumnDimension($columnID)->setAutoSize(true);
    }
    $sheet->getColumnDimension('G')->setWidth(40);
    $sheet->getColumnDimension('H')->setWidth(40);
    $sheet->getColumnDimension('I')->setAutoSize(true);
}

// Tambahkan Border ke semua data sel
if ($row > 5) {
    $sheet->getStyle('A4:' . $sheet->getHighestColumn() . ($row - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
}

// Redirect output ke browser klien untuk langsung di-download
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;