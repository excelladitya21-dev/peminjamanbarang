<?php
declare(strict_types=1);

function excel_xml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
}

function excel_column_name(int $number): string
{
    $name = '';
    while ($number > 0) {
        $remainder = ($number - 1) % 26;
        $name = chr(65 + $remainder) . $name;
        $number = intdiv($number - 1, 26);
    }
    return $name;
}

function excel_cell_xml(string $reference, $value, bool $numeric = false, int $style = 0): string
{
    if ($value === null || $value === '') {
        return '<c r="' . $reference . '" s="' . $style . '"/>';
    }
    if ($numeric && is_numeric($value)) {
        return '<c r="' . $reference . '" s="' . $style . '" t="n"><v>' . excel_xml((string) $value) . '</v></c>';
    }
    $text = (string) $value;
    if (preg_match('/^[=+@\-\t\r]/', $text)) {
        $text = "'" . $text;
    }
    return '<c r="' . $reference . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . excel_xml($text) . '</t></is></c>';
}

function send_excel_export(PDO $pdo, string $type): void
{
    $exports = [
        'alat' => [
            'title' => 'Data Inventaris Alat', 'file' => 'inventaris', 'roles' => ['admin'],
            'sql' => 'SELECT a.kode_alat, a.nama_alat, k.nama_kategori, a.stok, a.kondisi, a.keterangan
                     FROM alat a JOIN kategori k ON k.id_kategori = a.id_kategori ORDER BY a.nama_alat',
            'columns' => [
                ['kode_alat', 'Kode alat', 18], ['nama_alat', 'Nama alat', 30], ['nama_kategori', 'Kategori', 22],
                ['stok', 'Stok unit', 12, true], ['kondisi', 'Kondisi', 18], ['keterangan', 'Keterangan', 38],
            ],
        ],
        'users' => [
            'title' => 'Data Pengguna', 'file' => 'pengguna', 'roles' => ['admin'],
            'sql' => 'SELECT nama_lengkap, username, role, no_telp, status, created_at FROM users ORDER BY nama_lengkap',
            'columns' => [
                ['nama_lengkap', 'Nama lengkap', 28], ['username', 'Username', 20], ['role', 'Role', 16],
                ['no_telp', 'Nomor telepon', 20], ['status', 'Status akun', 16], ['created_at', 'Dibuat pada', 22],
            ],
        ],
        'peminjaman' => [
            'title' => 'Data Peminjaman', 'file' => 'peminjaman', 'roles' => ['admin', 'petugas'],
            'sql' => "SELECT p.id_peminjaman, u.nama_lengkap AS peminjam, u.username, a.nama_alat, a.kode_alat,
                             p.jumlah, p.tgl_pengajuan, p.tgl_pinjam, p.tgl_kembali_rencana, p.status,
                             COALESCE(pet.nama_lengkap, '-') AS petugas,
                             COALESCE(lr.status, '-') AS status_laporan_kembali, lr.tgl_laporan
                      FROM peminjaman p
                      JOIN users u ON u.id_user = p.id_user
                      JOIN alat a ON a.id_alat = p.id_alat
                      LEFT JOIN users pet ON pet.id_user = p.id_petugas
                      LEFT JOIN laporan_pengembalian lr ON lr.id_peminjaman = p.id_peminjaman
                      ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC",
            'columns' => [
                ['id_peminjaman', 'ID transaksi', 14, true], ['peminjam', 'Peminjam', 26], ['username', 'Username', 18],
                ['nama_alat', 'Nama alat', 28], ['kode_alat', 'Kode alat', 18], ['jumlah', 'Jumlah unit', 13, true],
                ['tgl_pengajuan', 'Tanggal pengajuan', 20], ['tgl_pinjam', 'Tanggal pinjam', 18],
                ['tgl_kembali_rencana', 'Rencana kembali', 20], ['status', 'Status pinjaman', 18],
                ['petugas', 'Petugas pemroses', 24], ['status_laporan_kembali', 'Status laporan kembali', 24],
                ['tgl_laporan', 'Tanggal laporan kembali', 23],
            ],
        ],
        'laporan_pengembalian' => [
            'title' => 'Laporan Pengembalian Peminjam', 'file' => 'laporan-pengembalian', 'roles' => ['admin', 'petugas'],
            'sql' => "SELECT lr.id_laporan, p.id_peminjaman, u.nama_lengkap AS peminjam,
                             a.nama_alat, a.kode_alat, p.jumlah, lr.tgl_laporan, lr.kondisi_laporan,
                             lr.status, COALESCE(pet.nama_lengkap, '-') AS petugas_verifikasi,
                             lr.dibuat_pada, lr.diverifikasi_pada, lr.catatan
                      FROM laporan_pengembalian lr
                      JOIN peminjaman p ON p.id_peminjaman = lr.id_peminjaman
                      JOIN users u ON u.id_user = lr.id_user
                      JOIN alat a ON a.id_alat = p.id_alat
                      LEFT JOIN users pet ON pet.id_user = lr.id_petugas
                      ORDER BY lr.dibuat_pada DESC, lr.id_laporan DESC",
            'columns' => [
                ['id_laporan', 'ID laporan', 13, true], ['id_peminjaman', 'ID peminjaman', 16, true],
                ['peminjam', 'Peminjam', 26], ['nama_alat', 'Nama alat', 28], ['kode_alat', 'Kode alat', 18],
                ['jumlah', 'Jumlah unit', 13, true], ['tgl_laporan', 'Tanggal kembali dilaporkan', 25],
                ['kondisi_laporan', 'Kondisi dilaporkan', 20], ['status', 'Status laporan', 18],
                ['petugas_verifikasi', 'Petugas verifikasi', 24], ['dibuat_pada', 'Waktu laporan', 22],
                ['diverifikasi_pada', 'Waktu verifikasi', 22], ['catatan', 'Catatan', 38],
            ],
        ],
        'pengembalian' => [
            'title' => 'Riwayat Pengembalian', 'file' => 'riwayat-pengembalian', 'roles' => ['admin', 'petugas'],
            'sql' => 'SELECT pg.id_pengembalian, p.id_peminjaman, u.nama_lengkap AS peminjam,
                             a.nama_alat, a.kode_alat, p.jumlah, p.tgl_kembali, pg.kondisi_kembali,
                             pg.hari_terlambat, pg.denda, pg.status_pembayaran, pg.metode_pembayaran,
                             pg.dibayar_pada, pet.nama_lengkap AS petugas_pengembali
                      FROM pengembalian pg
                      JOIN peminjaman p ON p.id_peminjaman = pg.id_peminjaman
                      JOIN users u ON u.id_user = p.id_user
                      JOIN alat a ON a.id_alat = p.id_alat
                      JOIN users pet ON pet.id_user = pg.id_petugas
                      ORDER BY pg.tgl_kembali DESC, pg.id_pengembalian DESC',
            'columns' => [
                ['id_pengembalian', 'ID pengembalian', 17, true], ['id_peminjaman', 'ID peminjaman', 16, true],
                ['peminjam', 'Peminjam', 26], ['nama_alat', 'Nama alat', 28], ['kode_alat', 'Kode alat', 18],
                ['jumlah', 'Jumlah unit', 13, true], ['tgl_kembali', 'Tanggal kembali', 19],
                ['kondisi_kembali', 'Kondisi barang', 19], ['hari_terlambat', 'Hari terlambat', 16, true],
                ['denda', 'Denda (Rp)', 18, true], ['status_pembayaran', 'Status pembayaran', 20],
                ['metode_pembayaran', 'Metode pembayaran', 21], ['dibayar_pada', 'Waktu pembayaran', 22],
                ['petugas_pengembali', 'Petugas', 24],
            ],
        ],
    ];

    if (!isset($exports[$type])) {
        http_response_code(404);
        exit('Jenis ekspor tidak tersedia.');
    }
    $config = $exports[$type];
    if (!in_array(current_user()['role'] ?? '', $config['roles'], true)) {
        http_response_code(403);
        exit('Anda tidak memiliki akses untuk mengekspor data ini.');
    }

    $rows = $pdo->query($config['sql'])->fetchAll(PDO::FETCH_ASSOC);
    $columnCount = count($config['columns']);
    $lastColumn = excel_column_name($columnCount);
    $worksheetRows = [];
    $worksheetRows[] = '<row r="1" ht="30" customHeight="1">' . excel_cell_xml('A1', $config['title'], false, 1) . '</row>';
    $worksheetRows[] = '<row r="2" ht="22" customHeight="1">' . excel_cell_xml('A2', 'PinjamAlat · Diekspor ' . date('d/m/Y H:i'), false, 2) . '</row>';

    $headerCells = '';
    foreach ($config['columns'] as $index => $column) {
        $headerCells .= excel_cell_xml(excel_column_name($index + 1) . '3', $column[1], false, 3);
    }
    $worksheetRows[] = '<row r="3" ht="26" customHeight="1">' . $headerCells . '</row>';

    foreach ($rows as $rowIndex => $row) {
        $excelRow = $rowIndex + 4;
        $cells = '';
        foreach ($config['columns'] as $columnIndex => $column) {
            $value = $row[$column[0]] ?? '';
            $style = $rowIndex % 2 === 0 ? 4 : 5;
            $cells .= excel_cell_xml(excel_column_name($columnIndex + 1) . $excelRow, $value, !empty($column[3]), $style);
        }
        $worksheetRows[] = '<row r="' . $excelRow . '">' . $cells . '</row>';
    }

    $columnXml = '';
    foreach ($config['columns'] as $index => $column) {
        $width = max(10, (int) $column[2]);
        $columnXml .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="' . $width . '" customWidth="1"/>';
    }
    $lastRow = max(3, count($rows) + 3);
    $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="3" topLeftCell="A4" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols>' . $columnXml . '</cols><sheetData>' . implode('', $worksheetRows) . '</sheetData>'
        . '<autoFilter ref="A3:' . $lastColumn . $lastRow . '"/>'
        . '<mergeCells count="1"><mergeCell ref="A1:' . $lastColumn . '1"/></mergeCells>'
        . '<pageMargins left="0.3" right="0.3" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
        . '</worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3"><font><sz val="11"/><name val="Aptos"/></font><font><b/><sz val="18"/><color rgb="FFFFFFFF"/><name val="Aptos Display"/></font><font><i/><sz val="10"/><color rgb="FF64748B"/><name val="Aptos"/></font></fonts>'
        . '<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF173B67"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF1F6FC"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFD8E2EE"/></left><right style="thin"><color rgb="FFD8E2EE"/></right><top style="thin"><color rgb="FFD8E2EE"/></top><bottom style="thin"><color rgb="FFD8E2EE"/></bottom><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="0" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1"/><xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyFill="1" applyBorder="1"/></cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . excel_xml($config['title']) . '" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>';
    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>';
    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $createdAt = gmdate('Y-m-d\TH:i:s\Z');
    $coreProps = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>' . excel_xml($config['title']) . '</dc:title><dc:creator>PinjamAlat</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">' . $createdAt . '</dcterms:created></cp:coreProperties>';
    $appProps = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>PinjamAlat</Application></Properties>';

    $tempFile = tempnam(sys_get_temp_dir(), 'pinjam_excel_');
    if ($tempFile === false) {
        throw new RuntimeException('Tidak dapat menyiapkan file Excel sementara.');
    }
    $zip = new ZipArchive();
    if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($tempFile);
        throw new RuntimeException('Gagal membuat file Excel.');
    }
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rootRels);
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
    $zip->addFromString('xl/worksheets/sheet1.xml', $worksheet);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->addFromString('docProps/core.xml', $coreProps);
    $zip->addFromString('docProps/app.xml', $appProps);
    $zip->close();

    $filename = $config['file'] . '_' . date('Ymd_His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tempFile));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    readfile($tempFile);
    @unlink($tempFile);
    exit;
}
