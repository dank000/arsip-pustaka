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

if ($action === 'search_books') {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    $cleanDigits = preg_replace('/[^0-9Xx]/', '', $q);
    $sql = "SELECT id, archive_code, no_induk, isbn, title, author, category, total_count, available_stock
            FROM archives
            WHERE available_stock > 0 AND condition_status = 'Tersedia'";
    $params = [];
    if ($q !== '') {
        $sql .= " AND (title LIKE ? OR no_induk LIKE ? OR author LIKE ? OR archive_code LIKE ? OR isbn LIKE ?";
        $like = "%$q%";
        $params = [$like, $like, $like, $like, $like];
        if (strlen($cleanDigits) >= 4) {
            $sql .= " OR REPLACE(REPLACE(COALESCE(isbn, ''), '-', ''), ' ', '') LIKE ?";
            $params[] = "%$cleanDigits%";
        }
        $sql .= ")";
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

if ($action === 'export_unreturned_xlsx') {
    $pdo->query("UPDATE loans SET status = 'Terlambat' WHERE status = 'Dipinjam' AND due_date < CURDATE()");
    $rows = $pdo->query("
        SELECT l.loan_code, l.borrower_name, l.borrower_id, l.borrower_role, l.class_name,
               a.title, a.no_induk, l.loan_date, l.due_date, l.status
        FROM loans l
        JOIN archives a ON a.id = l.archive_id
        WHERE l.status IN ('Dipinjam', 'Terlambat')
        ORDER BY l.class_name ASC, l.borrower_name ASC, l.loan_date ASC
    ")->fetchAll();

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Belum Kembali');

    $sheet->mergeCells('A1:K1');
    $sheet->setCellValue('A1', 'LAPORAN PEMINJAMAN BELUM KEMBALI - PERPUSTAKAAN AKSARA SMPN 3 GUNUNGSINDUR (' . date('d/m/Y') . ')');
    $sheet->getStyle('A1:K1')->getFont()->setBold(true)->setSize(12);
    $sheet->getStyle('A1:K1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getRowDimension(1)->setRowHeight(26);

    $headers = [
        'A2' => 'No', 'B2' => 'Kode Pinjam', 'C2' => 'Nama Peminjam', 'D2' => 'NIS / NIP',
        'E2' => 'Kategori', 'F2' => 'Kelas / Jabatan', 'G2' => 'Judul Buku',
        'H2' => 'No. Induk', 'I2' => 'Tgl Pinjam', 'J2' => 'Batas Kembali', 'K2' => 'Status'
    ];
    foreach ($headers as $cell => $val) {
        $sheet->setCellValue($cell, $val);
    }
    $sheet->getStyle('A2:K2')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A2:K2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F172A');
    $sheet->getStyle('A2:K2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $rowNum = 3;
    foreach ($rows as $idx => $r) {
        $sheet->fromArray([
            $idx + 1,
            $r['loan_code'],
            $r['borrower_name'],
            $r['borrower_id'] ?: '-',
            $r['borrower_role'],
            $r['class_name'] ?: '-',
            $r['title'],
            $r['no_induk'],
            date('d/m/Y', strtotime($r['loan_date'])),
            date('d/m/Y', strtotime($r['due_date'])),
            $r['status']
        ], null, 'A' . $rowNum);
        $rowNum++;
    }

    $sheet->getStyle('D3:D' . max(3, $rowNum))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
    foreach (range('A', 'K') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
    $sheet->freezePane('A3');

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Laporan_Belum_Kembali_' . date('Ymd') . '.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

if ($action === 'export_promotion_template_xlsx') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Kenaikan Kelas');

    $sheet->mergeCells('A1:B1');
    $sheet->setCellValue('A1', 'Isi Nama Lengkap (harus sama dengan Database Anggota) dan Kelas Baru mulai Baris 4.');
    $sheet->getStyle('A1:B1')->getFont()->setBold(true)->getColor()->setARGB('FF991B1B');
    $sheet->getStyle('A1:B1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFEF3C7');
    $sheet->getRowDimension(1)->setRowHeight(24);

    $sheet->setCellValue('A2', 'Nama Lengkap Siswa');
    $sheet->setCellValue('B2', 'Kelas Baru');
    $sheet->getStyle('A2:B2')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A2:B2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F172A');

    $sheet->fromArray(['Contoh: Ahmad Fauzan Ramadhan', '8.1'], null, 'A3');
    $sheet->getStyle('A3:B3')->getFont()->setItalic(true)->getColor()->setARGB('FF64748B');
    foreach (['A', 'B'] as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
    $sheet->freezePane('A4');

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Template_Kenaikan_Kelas_Perpustakaan_Aksara.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

if ($action === 'import_promotion_xlsx' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['promotion_excel']) || $_FILES['promotion_excel']['error'] !== UPLOAD_ERR_OK) {
        header('Location: sirkulasi.php?msg=promote_err');
        exit;
    }
    try {
        $spreadsheet = IOFactory::load($_FILES['promotion_excel']['tmp_name']);
        $rows = $spreadsheet->getActiveSheet()->toArray();
        $updated = 0;

        $stmtUpd = $pdo->prepare("UPDATE members SET class_name = ? WHERE LOWER(TRIM(fullname)) = LOWER(TRIM(?)) AND member_type = 'Siswa'");
        foreach ($rows as $idx => $r) {
            if ($idx < 3) continue;
            $name = trim((string)($r[0] ?? ''));
            $newClass = trim((string)($r[1] ?? ''));
            if ($name === '' || $newClass === '') continue;
            $stmtUpd->execute([$newClass, $name]);
            if ($stmtUpd->rowCount() > 0) {
                $updated++;
            }
        }
        header("Location: sirkulasi.php?msg=promoted&count=$updated");
        exit;
    } catch (Exception $e) {
        header('Location: sirkulasi.php?msg=promote_err');
        exit;
    }
}

if ($action === 'scan_isbn_photo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (!isset($_FILES['isbn_photo']) || $_FILES['isbn_photo']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Foto barcode ISBN tidak ditemukan.']);
        exit;
    }

    $rawBytes = file_get_contents($_FILES['isbn_photo']['tmp_name']);
    if (@getimagesizefromstring($rawBytes) === false) {
        echo json_encode(['success' => false, 'message' => 'File bukan gambar yang valid.']);
        exit;
    }

    $apiKey = get_setting('google_vision_api_key', '');
    if ($apiKey === '') {
        echo json_encode(['success' => false, 'message' => 'API Key Google Cloud Vision belum diatur di Pengaturan.']);
        exit;
    }

    $payload = json_encode([
        'requests' => [[
            'image' => ['content' => base64_encode($rawBytes)],
            'features' => [['type' => 'TEXT_DETECTION']]
        ]]
    ]);

    $ch = curl_init('https://vision.googleapis.com/v1/images:annotate?key=' . urlencode($apiKey));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $isLocalEnv = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', 'arsip-pustaka.test'], true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, !$isLocalEnv);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $isLocalEnv ? 0 : 2);
    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        echo json_encode(['success' => false, 'message' => 'Gagal membaca foto ISBN dari server OCR.']);
        exit;
    }

    $data = json_decode($resp, true);
    $text = $data['responses'][0]['fullTextAnnotation']['text'] ?? '';
    $isbnFound = '';

    if (preg_match('/(97[89][\d\-\s]{10,16})/', $text, $m)) {
        $digits = preg_replace('/[^0-9]/', '', $m[1]);
        if (strlen($digits) >= 13) {
            $isbnFound = substr($digits, 0, 13);
        }
    }
    if ($isbnFound === '' && preg_match('/\b(\d{9}[\dXx])\b/', preg_replace('/[\-\s]/', '', $text), $m)) {
        $isbnFound = strtoupper($m[1]);
    }

    if ($isbnFound === '') {
        echo json_encode(['success' => false, 'message' => 'Angka ISBN tidak terbaca jelas. Coba foto lebih dekat ke barcode ISBN.']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT id, archive_code, no_induk, isbn, title, author, category, total_count, available_stock
        FROM archives
        WHERE available_stock > 0 AND condition_status = 'Tersedia'
          AND REPLACE(REPLACE(COALESCE(isbn, ''), '-', ''), ' ', '') LIKE ?
        ORDER BY title ASC LIMIT 10
    ");
    $stmt->execute(['%' . $isbnFound . '%']);
    echo json_encode([
        'success' => true,
        'isbn'    => $isbnFound,
        'books'   => $stmt->fetchAll()
    ]);
    exit;
}

if ($action === 'match_cover_ocr' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (!isset($_FILES['cover_photo']) || $_FILES['cover_photo']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Foto sampul buku tidak ditemukan.']);
        exit;
    }
    if ($_FILES['cover_photo']['size'] > 5 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'Ukuran foto maksimal 5 MB.']);
        exit;
    }

    $rawBytes = file_get_contents($_FILES['cover_photo']['tmp_name']);
    $imgInfo  = @getimagesizefromstring($rawBytes);
    $allowed  = ['image/jpeg', 'image/png', 'image/webp'];
    if ($imgInfo === false || !in_array($imgInfo['mime'] ?? '', $allowed, true)) {
        echo json_encode(['success' => false, 'message' => 'Format file harus JPG, PNG, atau WEBP.']);
        exit;
    }

    $apiKey = get_setting('google_vision_api_key', '');
    if ($apiKey === '') {
        echo json_encode(['success' => false, 'message' => 'API Key Google Cloud Vision belum diatur di Pengaturan.']);
        exit;
    }

    $payload = json_encode([
        'requests' => [[
            'image'    => ['content' => base64_encode($rawBytes)],
            'features' => [['type' => 'TEXT_DETECTION']]
        ]]
    ]);

    $ch = curl_init('https://vision.googleapis.com/v1/images:annotate?key=' . urlencode($apiKey));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $isLocalEnv = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', 'arsip-pustaka.test'], true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, !$isLocalEnv);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $isLocalEnv ? 0 : 2);
    $resp     = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        echo json_encode(['success' => false, 'message' => 'Gagal membaca teks sampul dari Google Cloud Vision API.']);
        exit;
    }

    $data    = json_decode($resp, true);
    $ocrText = trim($data['responses'][0]['fullTextAnnotation']['text'] ?? '');
    if ($ocrText === '') {
        echo json_encode(['success' => false, 'message' => 'Teks judul tidak terbaca pada foto sampul. Coba foto lebih jelas.']);
        exit;
    }

    $stopWords = ['dan', 'di', 'ke', 'dari', 'yang', 'untuk', 'pada', 'dengan', 'atau', 'the', 'of', 'for'];
    $tokenize  = function (string $str) use ($stopWords): array {
        $clean = strtolower(preg_replace('/[^a-z0-9\s]/i', ' ', $str));
        $parts = preg_split('/\s+/', trim($clean));
        $out   = [];
        foreach ($parts as $p) {
            if (strlen($p) >= 2 && !in_array($p, $stopWords, true)) {
                $out[] = $p;
            }
        }
        return array_values(array_unique($out));
    };

    $ocrTokens = $tokenize($ocrText);
    $ocrDigits = preg_replace('/[^0-9Xx]/', '', $ocrText);

    $books  = $pdo->query("SELECT id, no_induk, title, author, isbn, category, scan_image_path FROM archives ORDER BY id DESC")->fetchAll();
    $scored = [];

    foreach ($books as $b) {
        $titleTokens = $tokenize((string)$b['title']);
        if (empty($titleTokens)) continue;

        $isbnClean = preg_replace('/[^0-9Xx]/', '', (string)($b['isbn'] ?? ''));
        $isbnMatch = (strlen($isbnClean) >= 10 && stripos($ocrDigits, $isbnClean) !== false);

        if ($isbnMatch) {
            $finalScore = 100.0;
        } else {
            $sumSim = 0.0;
            foreach ($titleTokens as $tw) {
                $bestWordSim = 0.0;
                $twLen = strlen($tw);
                foreach ($ocrTokens as $ow) {
                    $maxLen = max($twLen, strlen($ow));
                    if ($maxLen === 0) continue;
                    $dist = levenshtein($tw, $ow);
                    $sim  = 1.0 - ($dist / $maxLen);
                    if ($sim > $bestWordSim) {
                        $bestWordSim = $sim;
                        if ($bestWordSim >= 1.0) break;
                    }
                }
                if ($bestWordSim >= 0.65) {
                    $sumSim += $bestWordSim;
                }
            }
            $finalScore = round(($sumSim / count($titleTokens)) * 100, 1);
        }

        $scored[] = [
            'id'        => (int)$b['id'],
            'no_induk'  => $b['no_induk'],
            'title'     => $b['title'],
            'author'    => $b['author'] ?: '-',
            'category'  => $b['category'] ?: 'Koleksi Umum',
            'has_cover' => str_contains((string)($b['scan_image_path'] ?? ''), 'cover_'),
            'score'     => $finalScore
        ];
    }

    usort($scored, function ($a, $b) {
        if ($b['score'] !== $a['score']) return $b['score'] <=> $a['score'];
        return (int)$a['has_cover'] <=> (int)$b['has_cover'];
    });

    echo json_encode([
        'success'         => true,
        'ocr_text'        => mb_strimwidth(preg_replace('/\s+/', ' ', $ocrText), 0, 180, '...'),
        'recommendations' => array_slice($scored, 0, 5)
    ]);
    exit;
}

if ($action === 'assign_cover_photo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $archiveId = (int)($_POST['archive_id'] ?? 0);
    if ($archiveId <= 0 || !isset($_FILES['cover_photo']) || $_FILES['cover_photo']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Pilih buku tujuan dan foto sampul terlebih dahulu.']);
        exit;
    }
    if ($_FILES['cover_photo']['size'] > 5 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'Ukuran foto maksimal 5 MB.']);
        exit;
    }

    $rawBytes = file_get_contents($_FILES['cover_photo']['tmp_name']);
    $imgInfo  = @getimagesizefromstring($rawBytes);
    $allowed  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime     = $imgInfo['mime'] ?? '';
    if ($imgInfo === false || !isset($allowed[$mime])) {
        echo json_encode(['success' => false, 'message' => 'Format sampul harus JPG, PNG, atau WEBP.']);
        exit;
    }

    $stmtBook = $pdo->prepare("SELECT id, title FROM archives WHERE id = ?");
    $stmtBook->execute([$archiveId]);
    $book = $stmtBook->fetch();
    if (!$book) {
        echo json_encode(['success' => false, 'message' => 'Data buku tidak ditemukan.']);
        exit;
    }

    $uploadDir = __DIR__ . '/uploads/arsip_scan/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
    $newFile   = 'cover_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
    file_put_contents($uploadDir . $newFile, $rawBytes);
    $coverPath = 'uploads/arsip_scan/' . $newFile;

    $pdo->prepare("UPDATE archives SET scan_image_path = ? WHERE id = ?")->execute([$coverPath, $archiveId]);
    echo json_encode([
        'success' => true,
        'title'   => $book['title'],
        'path'    => $coverPath
    ]);
    exit;
}