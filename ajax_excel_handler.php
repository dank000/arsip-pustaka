<?php
// ajax_excel_handler.php - Engine Terpusat Live-Search (JSON) & Import/Export Excel (.xlsx)
require_once __DIR__ . '/includes/init.php';
require_login();

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Protection;

$pdo = db();
$action = $_REQUEST['action'] ?? '';

// 1. LIVE SEARCH BUKU UNTUK MODAL PEMINJAMAN (JSON)
if ($action === 'search_books') {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    $sql = "SELECT id, archive_code, no_induk, title, author, category, total_count, available_stock 
            FROM archives 
            WHERE available_stock > 0 AND condition_status = 'Tersedia'";
    $params = [];
    if ($q !== '') {
        $sql .= " AND (title LIKE ? OR no_induk LIKE ? OR author LIKE ? OR archive_code LIKE ?)";
        $like = "%$q%";
        $params = [$like, $like, $like, $like];
    }
    $sql .= " ORDER BY title ASC LIMIT 15";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    echo json_encode($stmt->fetchAll());
    exit;
}

// 2. LIVE SEARCH ANGGOTA SISWA / GURU DARI DATA TU (JSON)
if ($action === 'search_members') {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    if ($q === '') {
        $stmt = $pdo->query("SELECT * FROM members ORDER BY fullname ASC LIMIT 10");
        echo json_encode($stmt->fetchAll());
        exit;
    }
    $stmt = $pdo->prepare("
        SELECT * FROM members 
        WHERE fullname LIKE ? OR nis_nip LIKE ? OR nisn LIKE ? OR class_name LIKE ?
        ORDER BY fullname ASC LIMIT 12
    ");
    $like = "%$q%";
    $stmt->execute([$like, $like, $like, $like]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// 3. DOWNLOAD TEMPLATE MURNI DATA BUKU (.XLSX)
if ($action === 'export_books_xlsx') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Template Buku');

    // Baris 1: Banner Petunjuk Kuning (Gaya Template Jeopardy)
    $sheet->mergeCells('A1:M1');
    $sheet->setCellValue('A1', '⚠ PENTING: Jangan ubah Baris 1–2. Baris 3 hanya contoh (otomatis dilewati sistem). Isi data buku mulai dari Baris 4!');
    $sheet->getStyle('A1:M1')->getFont()->setBold(true)->getColor()->setARGB('FF991B1B');
    $sheet->getStyle('A1:M1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEF3C7');
    $sheet->getStyle('A1:M1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
    $sheet->getRowDimension(1)->setRowHeight(26);

    // Baris 2: Header Gelap
    $headers = [
        'A2' => 'No Induk',
        'B2' => 'Judul Buku',
        'C2' => 'Jenis Buku (Buku Paket / Referensi / Fiksi / Koleksi Umum)',
        'D2' => 'Pengarang',
        'E2' => 'Penerbit',
        'F2' => 'Kota Terbit',
        'G2' => 'Tahun Terbit',
        'H2' => 'Kode DDC',
        'I2' => 'Nomor Panggil',
        'J2' => 'ISBN',
        'K2' => 'Total Buku',
        'L2' => 'Stok Tersedia',
        'M2' => 'Tgl / Tahun Datang (Opsional: YYYY-MM-DD atau YYYY)'
    ];
    foreach ($headers as $cell => $val) {
        $sheet->setCellValue($cell, $val);
    }
    $sheet->getStyle('A2:M2')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A2:M2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F172A');
    $sheet->getStyle('A2:M2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
    $sheet->getRowDimension(2)->setRowHeight(28);

    // Baris 3: Baris Contoh (Italic)
    $sheet->fromArray([
        '00145/PUST/2026', 'Bahasa Sunda Gapura Basa Kelas 8', 'Buku Paket',
        'Tim MGMP', 'Erlangga', 'Bandung', '2025', '400', '400 TIM b',
        '978-602-01', 35, 35, '2026-07-15'
    ], null, 'A3');
    $sheet->getStyle('A3:M3')->getFont()->setItalic(true)->getColor()->setARGB('FF64748B');
    $sheet->getStyle('A3:M3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8FAFC');

    // Format Text untuk No Induk, Tahun, DDC, ISBN, Tanggal Datang
    foreach (['A', 'G', 'H', 'J', 'M'] as $colText) {
        $sheet->getStyle($colText . '3:' . $colText . '500')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
    }
    foreach (range('A', 'M') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // Freeze Panes (Baris 1-3 tetap terlihat saat scroll) & Strict Protection
    $sheet->freezePane('A4');
    $sheet->getProtection()->setSheet(true);
    $sheet->getProtection()->setPassword('smpn3gs');
    $sheet->getStyle('A4:M1000')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Template_Input_Buku_SMPN3GS.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// 4. UPLOAD / IMPORT MASSAL DATA BUKU (.XLSX)
if ($action === 'import_books_xlsx' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        header('Location: arsip_buku.php?msg=import_err');
        exit;
    }
    try {
        $spreadsheet = IOFactory::load($_FILES['excel_file']['tmp_name']);
        $rows = $spreadsheet->getActiveSheet()->toArray();
        $imported = 0;
        $userId = current_user()['id'] ?? null;

        $stmtCheck = $pdo->prepare("SELECT id FROM archives WHERE no_induk = ? LIMIT 1");
        $stmtUpd   = $pdo->prepare("UPDATE archives SET title=?, category=?, author=?, publisher=?, publish_location=?, publish_year=?, dewey_no=?, call_number=?, isbn=?, total_count=?, available_stock=?, created_at=? WHERE id=?");
        $stmtIns   = $pdo->prepare("INSERT INTO archives (archive_code, no_induk, title, category, author, publisher, publish_location, publish_year, dewey_no, call_number, isbn, total_count, available_stock, digitized_by, verified_by, verification_status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Terverifikasi', ?)");

        foreach ($rows as $idx => $r) {
            if ($idx < 3) continue; // Lewati Baris 1 (Banner), Baris 2 (Header), Baris 3 (Contoh)
            $no_induk = trim((string)($r[0] ?? ''));
            $title    = trim((string)($r[1] ?? ''));
            if ($no_induk === '' || $title === '') continue;

            $category = trim((string)($r[2] ?? 'Koleksi Umum')) ?: 'Koleksi Umum';
            $author   = trim((string)($r[3] ?? '-')) ?: '-';
            $pub      = trim((string)($r[4] ?? '-')) ?: '-';
            $loc      = trim((string)($r[5] ?? ''));
            $year     = trim((string)($r[6] ?? date('Y'))) ?: date('Y');
            $ddc      = trim((string)($r[7] ?? ''));
            $call     = trim((string)($r[8] ?? ''));
            $isbn     = trim((string)($r[9] ?? ''));
            $total    = max(1, (int)($r[10] ?? 1));
            $avail    = isset($r[11]) && $r[11] !== '' ? max(0, min($total, (int)$r[11])) : $total;

            // Parse Tanggal / Tahun Datang Buku (Kolom M -> masuk ke created_at)
            $rawDate = trim((string)($r[12] ?? ''));
            if (preg_match('/^\d{4}$/', $rawDate)) {
                $createdAt = $rawDate . '-01-01 08:00:00';
            } elseif ($rawDate !== '' && strtotime($rawDate) !== false) {
                $createdAt = date('Y-m-d H:i:s', strtotime($rawDate));
            } else {
                $createdAt = date('Y-m-d H:i:s');
            }

            $stmtCheck->execute([$no_induk]);
            $existingId = $stmtCheck->fetchColumn();
            if ($existingId) {
                $stmtUpd->execute([$title, $category, $author, $pub, $loc, $year, $ddc, $call, $isbn, $total, $avail, $createdAt, $existingId]);
            } else {
                $code = generate_archive_code($pdo) . '-' . substr(uniqid(), -3);
                $stmtIns->execute([$code, $no_induk, $title, $category, $author, $pub, $loc, $year, $ddc, $call, $isbn, $total, $avail, $userId, $userId, $createdAt]);
            }
            $imported++;
        }
        header("Location: arsip_buku.php?msg=imported&count=$imported");
        exit;
    } catch (Exception $e) {
        header('Location: arsip_buku.php?msg=import_err');
        exit;
    }
}

// 5. DOWNLOAD TEMPLATE MURNI DATA ANGGOTA (.XLSX) - 4 KOLOM RINGKAS
if ($action === 'export_members_xlsx') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Template Anggota');

    // Baris 1: Banner Petunjuk Kuning
    $sheet->mergeCells('A1:D1');
    $sheet->setCellValue('A1', '⚠ PENTING: Jangan ubah Baris 1–4. Isi data mulai Baris 5. Kolom NIS/NISN/NIP boleh dikosongkan (sistem buat kode otomatis) atau diisi kode urut (misal: HON-01).');
    $sheet->getStyle('A1:D1')->getFont()->setBold(true)->getColor()->setARGB('FF991B1B');
    $sheet->getStyle('A1:D1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEF3C7');
    $sheet->getStyle('A1:D1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
    $sheet->getRowDimension(1)->setRowHeight(26);

    // Baris 2: Header Gelap
    $headers = [
        'A2' => 'NIS / NISN / NIP / Kode Unik (Opsional)',
        'B2' => 'Nama Lengkap (Wajib)',
        'C2' => 'Kategori (Siswa / Guru)',
        'D2' => 'Kelas / Jabatan (Contoh: Kelas 7.1 / Staf TU)'
    ];
    foreach ($headers as $cell => $val) {
        $sheet->setCellValue($cell, $val);
    }
    $sheet->getStyle('A2:D2')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A2:D2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F172A');
    $sheet->getStyle('A2:D2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
    $sheet->getRowDimension(2)->setRowHeight(28);

    // Baris 3 & 4: Contoh Siswa & Guru/Staf Honor (Italic)
    $sheet->fromArray(['242507001', 'Contoh: Ahmad Fauzan Ramadhan', 'Siswa', 'Kelas 8.1'], null, 'A3');
    $sheet->fromArray(['HON-01', 'Contoh: Gabriel Othmar Danken Saskara', 'Guru', 'Staf Tata Usaha'], null, 'A4');
    $sheet->getStyle('A3:D4')->getFont()->setItalic(true)->getColor()->setARGB('FF64748B');
    $sheet->getStyle('A3:D4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8FAFC');

    // Format Text (@) pada Kolom A agar angka panjang tidak jadi 1,99E+11
    $sheet->getStyle('A3:A1000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
    foreach (range('A', 'D') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // Freeze Panes & Strict Protection
    $sheet->freezePane('A5');
    $sheet->getProtection()->setSheet(true);
    $sheet->getProtection()->setPassword('smpn3gs');
    $sheet->getStyle('A5:D1000')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Template_Input_Anggota_SMPN3GS.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// 6. UPLOAD / IMPORT MASSAL DATA ANGGOTA (.XLSX)
if ($action === 'import_members_xlsx' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['member_excel']) || $_FILES['member_excel']['error'] !== UPLOAD_ERR_OK) {
        header('Location: sirkulasi.php?msg=member_err');
        exit;
    }
    try {
        $spreadsheet = IOFactory::load($_FILES['member_excel']['tmp_name']);
        $rows = $spreadsheet->getActiveSheet()->toArray();
        $count = 0;

        $stmt = $pdo->prepare("
            INSERT INTO members (nis_nip, nisn, fullname, member_type, class_name)
            VALUES (?, '-', ?, ?, ?)
            ON DUPLICATE KEY UPDATE fullname = VALUES(fullname), member_type = VALUES(member_type), class_name = VALUES(class_name)
        ");

        foreach ($rows as $idx => $r) {
            if ($idx < 4) continue; // Lewati Baris 1-4
            $nis_nip  = trim((string)($r[0] ?? ''));
            $fullname = trim((string)($r[1] ?? ''));
            $rawType  = strtolower(trim((string)($r[2] ?? 'siswa')));
            $type     = ($rawType === 'guru' || $rawType === 'staf' || $rawType === 'staff' || $rawType === 'tu') ? 'Guru' : 'Siswa';
            $class    = trim((string)($r[3] ?? ''));

            if ($fullname === '') continue;

            if ($nis_nip === '' || $nis_nip === '-') {
                $prefix  = ($type === 'Guru') ? 'PEG-' : 'SIS-';
                $nis_nip = $prefix . strtoupper(substr(md5(strtolower($fullname . '|' . $class)), 0, 6));
            }

            $stmt->execute([$nis_nip, $fullname, $type, $class]);
            $count++;
        }
        header("Location: sirkulasi.php?msg=member_imported&count=$count");
        exit;
    } catch (Exception $e) {
        header('Location: sirkulasi.php?msg=member_err');
        exit;
    }
}