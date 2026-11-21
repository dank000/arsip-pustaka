<?php
// ajax_excel_handler.php - Engine Terpusat Live-Search (JSON) & Import/Export Excel (.xlsx)
require_once __DIR__ . '/includes/init.php';
require_login();

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;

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

// 3. DOWNLOAD TEMPLATE / DATA BUKU (.XLSX)
if ($action === 'export_books_xlsx') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Data Arsip Buku');

    $headers = [
        'A1' => 'No Induk',
        'B1' => 'Judul Buku',
        'C1' => 'Jenis Buku (Buku Paket Siswa / Buku Guru / Buku Non-Pelajaran / Referensi)',
        'D1' => 'Pengarang',
        'E1' => 'Penerbit',
        'F1' => 'Kota Terbit',
        'G1' => 'Tahun Terbit',
        'H1' => 'Kode DDC',
        'I1' => 'Nomor Panggil',
        'J1' => 'ISBN',
        'K1' => 'Total Buku',
        'L1' => 'Stok Tersedia'
    ];
    foreach ($headers as $cell => $val) {
        $sheet->setCellValue($cell, $val);
    }
    $sheet->getStyle('A1:L1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A1:L1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1E3A8A');

    $books = $pdo->query("SELECT * FROM archives ORDER BY id ASC")->fetchAll();
    $rowNum = 2;
    if (empty($books)) {
        // Berikan 1 baris contoh jika tabel masih kosong
        $sheet->fromArray(['00145/PUST/2026', 'Bahasa Sunda Gapura Basa Kelas 8', 'Buku Paket Siswa', 'tim MGMP', 'Erlangga', 'Bandung', '2025', '400', '400 TIM b', '978-602-01', 35, 35], null, 'A2');
    } else {
        foreach ($books as $b) {
            $sheet->fromArray([
                $b['no_induk'],
                $b['title'],
                $b['category'] ?: 'Buku Paket Siswa',
                $b['author'],
                $b['publisher'],
                $b['publish_location'],
                $b['publish_year'],
                $b['dewey_no'],
                $b['call_number'],
                $b['isbn'],
                (int)$b['total_count'],
                (int)$b['available_stock']
            ], null, 'A' . $rowNum++);
        }
    }

    foreach (range('A', 'L') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Template_Data_Buku_SMPN3GS_' . date('Ymd') . '.xlsx"');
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
        $stmtUpd   = $pdo->prepare("UPDATE archives SET title=?, category=?, author=?, publisher=?, publish_location=?, publish_year=?, dewey_no=?, call_number=?, isbn=?, total_count=?, available_stock=? WHERE id=?");
        $stmtIns   = $pdo->prepare("INSERT INTO archives (archive_code, no_induk, title, category, author, publisher, publish_location, publish_year, dewey_no, call_number, isbn, total_count, available_stock, digitized_by, verified_by, verification_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Terverifikasi')");

        foreach ($rows as $idx => $r) {
            if ($idx === 0) continue; // Lewati baris header
            $no_induk = trim((string)($r[0] ?? ''));
            $title    = trim((string)($r[1] ?? ''));
            if ($no_induk === '' || $title === '') continue;

            $category = trim((string)($r[2] ?? 'Buku Paket Siswa')) ?: 'Buku Paket Siswa';
            $author   = trim((string)($r[3] ?? '-'));
            $pub      = trim((string)($r[4] ?? '-'));
            $loc      = trim((string)($r[5] ?? ''));
            $year     = trim((string)($r[6] ?? date('Y')));
            $ddc      = trim((string)($r[7] ?? ''));
            $call     = trim((string)($r[8] ?? ''));
            $isbn     = trim((string)($r[9] ?? ''));
            $total    = max(1, (int)($r[10] ?? 1));
            $avail    = isset($r[11]) && $r[11] !== '' ? max(0, min($total, (int)$r[11])) : $total;

            $stmtCheck->execute([$no_induk]);
            $existingId = $stmtCheck->fetchColumn();
            if ($existingId) {
                $stmtUpd->execute([$title, $category, $author, $pub, $loc, $year, $ddc, $call, $isbn, $total, $avail, $existingId]);
            } else {
                $code = generate_archive_code($pdo) . '-' . substr(uniqid(), -3);
                $stmtIns->execute([$code, $no_induk, $title, $category, $author, $pub, $loc, $year, $ddc, $call, $isbn, $total, $avail, $userId, $userId]);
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

// 5. DOWNLOAD TEMPLATE / DATA SISWA & GURU TU (.XLSX)
if ($action === 'export_members_xlsx') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Data Siswa & Guru');

    $headers = [
        'A1' => 'NIS / NIP (Wajib & Unik)',
        'B1' => 'NISN (Opsional)',
        'C1' => 'Nama Lengkap Siswa / Guru',
        'D1' => 'Kategori (Siswa / Guru)',
        'E1' => 'Kelas / Jabatan (Contoh: Kelas 8.3)'
    ];
    foreach ($headers as $cell => $val) {
        $sheet->setCellValue($cell, $val);
    }
    $sheet->getStyle('A1:E1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A1:E1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F766E');

    $members = $pdo->query("SELECT * FROM members ORDER BY member_type, class_name, fullname ASC")->fetchAll();
    $rowNum = 2;
    foreach ($members as $m) {
        $sheet->fromArray([$m['nis_nip'], $m['nisn'], $m['fullname'], $m['member_type'], $m['class_name']], null, 'A' . $rowNum++);
    }
    foreach (range('A', 'E') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Data_Anggota_TU_SMPN3GS_' . date('Ymd') . '.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// 6. UPLOAD / IMPORT MASSAL DATA SISWA & GURU TU (.XLSX)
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
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE nisn = VALUES(nisn), fullname = VALUES(fullname), member_type = VALUES(member_type), class_name = VALUES(class_name)
        ");

        foreach ($rows as $idx => $r) {
            if ($idx === 0) continue;
            $nis_nip  = trim((string)($r[0] ?? ''));
            $nisn     = trim((string)($r[1] ?? ''));
            $fullname = trim((string)($r[2] ?? ''));
            $type     = trim((string)($r[3] ?? 'Siswa')) === 'Guru' ? 'Guru' : 'Siswa';
            $class    = trim((string)($r[4] ?? ''));
            if ($nis_nip === '' || $fullname === '') continue;

            $stmt->execute([$nis_nip, $nisn, $fullname, $type, $class]);
            $count++;
        }
        header("Location: sirkulasi.php?msg=member_imported&count=$count");
        exit;
    } catch (Exception $e) {
        header('Location: sirkulasi.php?msg=member_err');
        exit;
    }
}