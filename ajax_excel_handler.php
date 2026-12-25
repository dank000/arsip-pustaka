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

    // Normalisasi orientasi EXIF JPEG agar piksel gambar & koordinat OCR selalu tegak seragam
    if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagecreatefromstring')) {
        $exif = @exif_read_data($_FILES['cover_photo']['tmp_name']);
        $ori  = (int)($exif['Orientation'] ?? 1);
        if (in_array($ori, [3, 6, 8], true)) {
            $srcImg = @imagecreatefromstring($rawBytes);
            if ($srcImg !== false) {
                $angle  = ($ori === 6) ? -90 : (($ori === 8) ? 90 : 180);
                $rotImg = @imagerotate($srcImg, $angle, 0);
                imagedestroy($srcImg);
                if ($rotImg !== false) {
                    ob_start();
                    imagejpeg($rotImg, null, 92);
                    $rawBytes = ob_get_clean();
                    imagedestroy($rotImg);
                    $imgInfo = @getimagesizefromstring($rawBytes);
                }
            }
        }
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

if ($action === 'extract_cover_batch_ocr' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (!in_array(current_user()['role'] ?? '', ['admin', 'petugas'], true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak.']);
        exit;
    }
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
    $allowed  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime     = $imgInfo['mime'] ?? '';
    if ($imgInfo === false || !isset($allowed[$mime])) {
        echo json_encode(['success' => false, 'message' => 'Format sampul harus JPG, PNG, atau WEBP.']);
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
            'features' => [['type' => 'DOCUMENT_TEXT_DETECTION']]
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
        echo json_encode(['success' => false, 'message' => 'Gagal menghubungi Google Cloud Vision API (HTTP ' . $httpCode . ').']);
        exit;
    }

    $visionData = json_decode($resp, true);
    $rawText    = trim($visionData['responses'][0]['fullTextAnnotation']['text'] ?? '');
    if ($rawText === '') {
        echo json_encode(['success' => false, 'message' => 'Teks tidak terbaca pada foto sampul.']);
        exit;
    }

    require_once __DIR__ . '/includes/levenshtein_helper.php';
    $levRes  = process_levenshtein_correction($pdo, $rawText);
    $corrMap = [];
    foreach ($levRes['matrix_details'] as $md) {
        $corrMap[strtolower($md['original'])] = $md['corrected'];
    }

    // Simpan foto sampul dengan awalan cover_ agar otomatis tampil di Portal Publik
    $uploadDir = __DIR__ . '/uploads/arsip_scan/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
    $newFile   = 'cover_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
    file_put_contents($uploadDir . $newFile, $rawBytes);
    $coverPath = 'uploads/arsip_scan/' . $newFile;

    // Kelompokkan boundingPoly menjadi baris teks beserta tinggi huruf & posisi vertikal
    $page = $visionData['responses'][0]['fullTextAnnotation']['pages'][0] ?? null;
    $imgW = (int)($page['width'] ?? ($imgInfo[0] ?? 1000));
    $imgH = (int)($page['height'] ?? ($imgInfo[1] ?? 1000));
    if ($imgW <= 0) $imgW = 1000;
    if ($imgH <= 0) $imgH = 1000;

    $words = [];
    $annotations = $visionData['responses'][0]['textAnnotations'] ?? [];
    for ($i = 1; $i < count($annotations); $i++) {
        $wText = trim($annotations[$i]['description'] ?? '');
        $verts = $annotations[$i]['boundingPoly']['vertices'] ?? [];
        if ($wText === '' || count($verts) < 4) continue;
        $xs = array_map(fn($v) => (int)($v['x'] ?? 0), $verts);
        $ys = array_map(fn($v) => (int)($v['y'] ?? 0), $verts);
        $minX = max(0, min($xs));
        $maxX = min($imgW, max($xs));
        $minY = max(0, min($ys));
        $maxY = min($imgH, max($ys));
        $cleanKey = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $wText));
        $display  = $corrMap[strtolower($wText)] ?? ($corrMap[$cleanKey] ?? $wText);
        $words[]  = [
            'text' => $display,
            'x'    => round(($minX / $imgW) * 100, 2),
            'y'    => round(($minY / $imgH) * 100, 2),
            'w'    => round((max(1, $maxX - $minX) / $imgW) * 100, 2),
            'h'    => round((max(1, $maxY - $minY) / $imgH) * 100, 2)
        ];
    }

    usort($words, fn($a, $b) => $a['y'] <=> $b['y']);
    $lines = [];
    foreach ($words as $w) {
        $cy = $w['y'] + ($w['h'] / 2);
        $placed = false;
        foreach ($lines as &$ln) {
            if (abs($cy - $ln['cy']) <= max($w['h'], $ln['avgH']) * 0.65) {
                $ln['items'][] = $w;
                $ln['avgH'] = array_sum(array_column($ln['items'], 'h')) / count($ln['items']);
                $ln['minY'] = min($ln['minY'], $w['y']);
                $placed = true;
                break;
            }
        }
        unset($ln);
        if (!$placed) {
            $lines[] = ['cy' => $cy, 'minY' => $w['y'], 'avgH' => $w['h'], 'items' => [$w], 'role' => null];
        }
    }

    $maxOverallH = 0.0;
    foreach ($lines as &$ln) {
        usort($ln['items'], fn($a, $b) => $a['x'] <=> $b['x']);
        $ln['text'] = trim(preg_replace('/\s+/', ' ', implode(' ', array_column($ln['items'], 'text'))));
        if ($ln['avgH'] > $maxOverallH) $maxOverallH = $ln['avgH'];
    }
    unset($ln);

    $dictPenerbit = $pdo->query("SELECT word FROM master_dictionary WHERE field_type = 'penerbit' AND CHAR_LENGTH(word) >= 4")->fetchAll(PDO::FETCH_COLUMN);
    $pubPattern   = '/\b(cv\.?|pt\.?|ud\.?|pustaka|penerbit|press|media|grafika|erlangga|gramedia|yudhistira|balai|intan|pariwara|grafindo|masmedia|serangkai|arya\s+duta|kementerian|perbukuan)\b/i';
    $noisePattern = '/^(buku|buku\s+pengayaan|pengayaan|pengetahuan|tingkat\s+smp.*|smp\/mts.*|kurikulum.*|edisi\s+revisi|cetakan|isbn|issn|buku\s+paket|buku\s+siswa|buku\s+guru|modul\s+ajar|kelas\s+[0-9ivx]+)$/i';

    // 1. Deteksi Penerbit
    $publisher = '';
    foreach ($lines as &$ln) {
        $t = $ln['text'];
        $matchedDict = false;
        foreach ($dictPenerbit as $dp) {
            if (stripos($t, $dp) !== false) { $matchedDict = true; break; }
        }
        if ($matchedDict || preg_match($pubPattern, $t)) {
            $cleanPub = preg_replace('/^[A-Z]{2,4}\s+(?=(?:CV|PT|UD)\b)/i', '', $t);
            $publisher = trim($cleanPub);
            $ln['role'] = 'publisher';
            break;
        }
    }
    unset($ln);

    if ($publisher === '') {
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if ($lines[$i]['cy'] >= 78 && strlen(preg_replace('/[^a-zA-Z]/', '', $lines[$i]['text'])) >= 5) {
                $publisher = $lines[$i]['text'];
                $lines[$i]['role'] = 'publisher';
                break;
            }
        }
    }

    // 2. Tandai badge/label dekoratif kecil agar tidak masuk ke Judul atau Pengarang
    foreach ($lines as &$ln) {
        if ($ln['role'] !== null) continue;
        $t = $ln['text'];
        if ($ln['avgH'] < $maxOverallH * 0.45 && (preg_match($noisePattern, $t) || preg_match('/tingkat\s+smp|buku\s+pengayaan|kurikulum\s+merdeka/i', $t))) {
            $ln['role'] = 'noise';
        }
    }
    unset($ln);

    // 3. Deteksi Judul (baris dengan ukuran huruf terbesar)
    $maxTitleH = 0.0;
    foreach ($lines as $ln) {
        if ($ln['role'] === null && $ln['cy'] < 80 && strlen(preg_replace('/[^a-zA-Z0-9]/', '', $ln['text'])) >= 3) {
            if ($ln['avgH'] > $maxTitleH) $maxTitleH = $ln['avgH'];
        }
    }
    $titleParts = [];
    $titleMinY  = 100.0;
    foreach ($lines as &$ln) {
        if ($ln['role'] !== null || $ln['cy'] >= 80) continue;
        if ($maxTitleH > 0 && $ln['avgH'] >= $maxTitleH * 0.50 && strlen(preg_replace('/[^a-zA-Z0-9]/', '', $ln['text'])) >= 2) {
            $titleParts[] = $ln['text'];
            $titleMinY = min($titleMinY, $ln['minY']);
            $ln['role'] = 'title';
        }
    }
    unset($ln);
    $title = trim(implode(' ', $titleParts));
    if ($title === '') {
        $fallbackLines = array_values(array_filter(array_map('trim', explode("\n", $levRes['corrected_text']))));
        $title = mb_strimwidth($fallbackLines[0] ?? 'Tanpa Judul', 0, 150, '');
    }

    // 4. Deteksi Pengarang (teks tersisa di bagian atas/tengah, dominan huruf)
    $author = '';
    foreach ($lines as $ln) {
        if ($ln['role'] !== null || $ln['cy'] >= 75) continue;
        $t = trim($ln['text']);
        $alphaCount = strlen(preg_replace('/[^a-zA-Z]/', '', $t));
        $digitCount = strlen(preg_replace('/[^0-9]/', '', $t));
        $wordCount  = str_word_count($t);
        if ($alphaCount >= 4 && $digitCount === 0 && $wordCount >= 1 && $wordCount <= 6 && strlen($t) <= 60) {
            $author = $t;
            break;
        }
    }

    // 5. Deteksi Tahun & ISBN jika tercantum di sampul
    $year = '';
    $maxYAllowed = (int)date('Y') + 1;
    if (preg_match_all('/\b(19\d{2}|20\d{2})\b/', $rawText, $ym)) {
        foreach ($ym[1] as $candY) {
            if ((int)$candY >= 1950 && (int)$candY <= $maxYAllowed) {
                $year = $candY;
                break;
            }
        }
    }
    $isbn = '';
    $normRaw = preg_replace('/\s*[-–—]\s*/', '-', $rawText);
    if (preg_match('/\b(97[89][-\s]?\d{1,5}[-\s]?\d{1,7}[-\s]?\d{1,7}[-\s]?\d|\d{9}[\dXx])\b/', $normRaw, $im)) {
        $isbn = preg_replace('/\s+/', '-', $im[1]);
    }

    echo json_encode([
        'success'        => true,
        'cover_path'     => $coverPath,
        'title'          => $title,
        'author'         => $author ?: '-',
        'publisher'      => $publisher ?: '-',
        'publish_year'   => $year,
        'isbn'           => $isbn ?: '-',
        'raw_text'       => $levRes['raw_text'],
        'corrected_text' => $levRes['corrected_text'],
        'avg_similarity' => $levRes['avg_similarity'],
        'ocr_boxes'      => $words
    ]);
    exit;
}

if ($action === 'save_cover_batch_books' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (!in_array(current_user()['role'] ?? '', ['admin', 'petugas'], true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak.']);
        exit;
    }

    $rows = json_decode($_POST['rows_json'] ?? '[]', true);
    if (!is_array($rows) || empty($rows)) {
        echo json_encode(['success' => false, 'message' => 'Tidak ada data buku yang akan disimpan.']);
        exit;
    }

    try {
        $pdo->beginTransaction();
        $userId      = current_user()['id'] ?? null;
        $yearNow     = date('Y');
        $seqCounter  = (int)$pdo->query("SELECT COUNT(*) FROM archives")->fetchColumn() + 1;
        $stmtCheckNo = $pdo->prepare("SELECT 1 FROM archives WHERE no_induk = ? LIMIT 1");
        $stmtIns     = $pdo->prepare("
            INSERT INTO archives
            (archive_code, no_induk, isbn, call_number, dewey_no, title, author, publisher, publish_location, publish_year, category, total_count, available_stock, scan_image_path, ocr_raw_text, ocr_corrected_text, avg_similarity, digitized_by, verified_by, verification_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Terverifikasi')
        ");

        $detectDdc = function (string $title): string {
            $j = strtolower($title);
            if (preg_match('/psikologi|karakter|moral|etika|bullying|perilaku|motivasi|kepribadian|filsafat/', $j)) return '100';
            if (preg_match('/agama|islam|ramadhan|alquran|akhlak|ibadah|nabi|rasul/', $j)) return '200';
            if (preg_match('/pancasila|kewarganegaraan|sosial|ips|ekonomi|hukum|pengusaha|entrepreneur|ecopreneur|bisnis|wirausaha|polisi|pendidikan|masyarakat/', $j)) return '300';
            if (preg_match('/bahasa|kamus|inggris|english|sunda|sastra indonesia/', $j)) return '400';
            if (preg_match('/matematika|alam|ipa|sains|fisika|biologi|kimia|batuan|bumi|hewan|tumbuhan|cuaca|iklim|laut|bencana|lingkungan|ekosistem|energi|planet/', $j)) return '500';
            if (preg_match('/teknologi|kesehatan|pertanian|memasak|komputer|informatika|kuliner|kedokteran|gizi|budidaya|ternak/', $j)) return '600';
            if (preg_match('/seni|musik|olahraga|prakarya|melukis|tari|budaya|kerajinan|fotografi/', $j)) return '700';
            if (preg_match('/sastra|novel|puisi|cerita|dongeng|fiksi|kisah|asyiknya|petualangan|komik/', $j)) return '800';
            if (preg_match('/sejarah|geografi|nusantara|biografi|pahlawan|kerajaan|wisata|dunia/', $j)) return '900';
            return '000';
        };

        $saved = 0;
        foreach ($rows as $r) {
            $title = trim((string)($r['title'] ?? ''));
            if ($title === '') continue;

            do {
                $noInduk = str_pad((string)$seqCounter, 4, '0', STR_PAD_LEFT) . '/PUST/' . $yearNow;
                $seqCounter++;
                $stmtCheckNo->execute([$noInduk]);
            } while ($stmtCheckNo->fetchColumn());

            $code      = generate_archive_code($pdo) . '-' . str_pad((string)($saved + 1), 2, '0', STR_PAD_LEFT);
            $author    = trim((string)($r['author'] ?? '-')) ?: '-';
            $publisher = trim((string)($r['publisher'] ?? '-')) ?: '-';
            $year      = trim((string)($r['publish_year'] ?? $yearNow)) ?: $yearNow;
            $isbn      = substr(trim((string)($r['isbn'] ?? '-')) ?: '-', 0, 30);
            $category  = trim((string)($r['category'] ?? 'Koleksi Umum')) ?: 'Koleksi Umum';
            $stok      = max(1, (int)($r['total_count'] ?? 1));
            $ddc       = $detectDdc($title);
            $aInit     = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $author) ?: 'PUS', 0, 3));
            $tInit     = strtolower(substr(preg_replace('/[^a-zA-Z]/', '', $title) ?: 'a', 0, 1));
            $callNo    = $ddc . ' ' . $aInit . ' ' . $tInit;

            $coverPath = trim((string)($r['cover_path'] ?? ''));
            if (!preg_match('#^uploads/arsip_scan/cover_[a-zA-Z0-9_]+\.(jpg|png|webp)$#', $coverPath)) {
                $coverPath = '';
            }

            $rawText  = trim((string)($r['raw_text'] ?? ''));
            $corrText = trim((string)($r['corrected_text'] ?? ''));
            $avgSim   = (float)($r['avg_similarity'] ?? 100);

            $stmtIns->execute([
                $code, $noInduk, $isbn, $callNo, $ddc, $title, $author, $publisher, $year,
                $category, $stok, $stok, $coverPath, $rawText, $corrText, $avgSim, $userId, $userId
            ]);
            $saved++;
        }

        $pdo->commit();
        echo json_encode(['success' => true, 'saved_count' => $saved]);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Batch cover save error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Gagal menyimpan koleksi buku batch ke database.']);
        exit;
    }
}