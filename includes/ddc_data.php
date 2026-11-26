<?php
function get_ddc_divisions(): array {
    return [
        '000' => 'Ilmu Komputer, Informasi & Karya Umum', '010' => 'Bibliografi', '020' => 'Ilmu Perpustakaan & Informasi',
        '030' => 'Ensiklopedia Umum', '050' => 'Terbitan Berseri & Majalah', '060' => 'Organisasi Umum & Museum',
        '070' => 'Jurnalisme, Media & Penerbitan', '080' => 'Kumpulan Karya Umum', '090' => 'Manuskrip & Buku Langka',
        '100' => 'Filsafat & Psikologi', '110' => 'Metafisika', '120' => 'Epistemologi & Kemanusiaan',
        '130' => 'Parapsikologi & Okultisme', '140' => 'Aliran Filsafat Khusus', '150' => 'Psikologi',
        '160' => 'Logika', '170' => 'Etika & Filsafat Moral', '180' => 'Filsafat Kuno & Timur', '190' => 'Filsafat Modern',
        '200' => 'Agama', '210' => 'Filsafat & Teori Agama', '220' => 'Alkitab', '230' => 'Teologi Kristen',
        '240' => 'Moral & Devosi Kristen', '270' => 'Sejarah Gereja', '290' => 'Agama Lainnya',
        '297' => 'Agama Islam (PAI)', '297.1' => 'Al-Quran & Hadis', '297.3' => 'Aqidah & Akhlak', '297.4' => 'Fiqih Islam',
        '300' => 'Ilmu-ilmu Sosial (IPS)', '310' => 'Statistik Umum', '320' => 'Ilmu Politik & Kewarganegaraan (PPKn)',
        '330' => 'Ilmu Ekonomi', '340' => 'Ilmu Hukum', '350' => 'Administrasi Publik & Pemerintahan',
        '360' => 'Layanan & Masalah Sosial', '370' => 'Pendidikan', '380' => 'Perdagangan, Komunikasi & Transportasi',
        '390' => 'Adat Istiadat, Etiket & Folklor',
        '400' => 'Bahasa', '410' => 'Linguistik', '420' => 'Bahasa Inggris', '430' => 'Bahasa Jerman',
        '440' => 'Bahasa Prancis', '490' => 'Bahasa Lainnya', '492' => 'Bahasa Arab',
        '499' => 'Bahasa Austronesia & Daerah', '499.221' => 'Bahasa Indonesia', '499.222' => 'Bahasa Sunda',
        '500' => 'Ilmu Pengetahuan Alam (IPA) & Matematika', '510' => 'Matematika', '520' => 'Astronomi',
        '530' => 'Fisika', '540' => 'Kimia', '550' => 'Ilmu Bumi & Geologi', '560' => 'Paleontologi',
        '570' => 'Biologi & Ilmu Hayat', '580' => 'Botani (Tumbuhan)', '590' => 'Zoologi (Hewan)',
        '600' => 'Teknologi & Ilmu Terapan', '610' => 'Kedokteran & Kesehatan', '620' => 'Teknik & Rekayasa',
        '630' => 'Pertanian & Peternakan', '640' => 'Kesejahteraan Keluarga & Tata Boga', '650' => 'Manajemen & Bisnis',
        '660' => 'Teknik Kimia', '670' => 'Manufaktur', '680' => 'Kerajinan & Prakarya', '690' => 'Bangunan',
        '700' => 'Kesenian, Hiburan & Olahraga', '710' => 'Seni Perkotaan & Pertamanan', '720' => 'Arsitektur',
        '730' => 'Seni Patung & Keramik', '740' => 'Menggambar & Seni Dekoratif', '750' => 'Seni Lukis',
        '760' => 'Seni Grafis', '770' => 'Fotografi', '780' => 'Seni Musik', '790' => 'Olahraga & Rekreasi (PJOK)',
        '800' => 'Kesusastraan', '810' => 'Sastra Amerika', '820' => 'Sastra Inggris',
        '899' => 'Sastra Indonesia & Daerah (Novel/Cerpen)',
        '900' => 'Sejarah & Geografi', '910' => 'Geografi & Perjalanan', '920' => 'Biografi & Silsilah',
        '930' => 'Sejarah Dunia Kuno', '940' => 'Sejarah Eropa', '950' => 'Sejarah Asia',
        '959.8' => 'Sejarah Indonesia', '960' => 'Sejarah Afrika', '970' => 'Sejarah Amerika Utara', '990' => 'Sejarah Wilayah Lain'
    ];
}

function get_book_categories(): array {
    return [
        'Buku Paket', 'Buku Guru', 'Buku Modul', 'Ensiklopedia',
        'Referensi', 'Fiksi', 'Non-Fiksi', 'Koleksi Umum'
    ];
}

function render_ddc_datalist(string $id = 'ddcList'): void {
    echo '<datalist id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '">';
    foreach (get_ddc_divisions() as $code => $label) {
        echo '<option value="' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($code . ' - ' . $label, ENT_QUOTES, 'UTF-8') . '</option>';
    }
    echo '</datalist>';
}