<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/backup_restore.php';

function render_fatal_db_page(string $detail = ''): void
{
    http_response_code(500);
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Koneksi Database Bermasalah · PinjamAlat</title>
        <link rel="stylesheet" href="assets/style.css">
    </head>
    <body>
        <main class="error-screen">
            <section class="panel error-card">
                <div class="stat-icon pink" style="margin:0 auto 14px"><?= svg_icon('alert') ?></div>
                <span class="eyebrow">GANGGUAN KONEKSI</span>
                <h1>Database belum terhubung</h1>
                <p>Pastikan layanan <strong>MySQL</strong> di XAMPP Control Panel sudah aktif dan konfigurasi pada <code>config/db.php</code> sesuai.</p>
                <?php if ($detail !== ''): ?>
                    <div class="hint" style="text-align:left;margin-bottom:18px"><?= e($detail) ?></div>
                <?php endif; ?>
                <a class="button" href="index.php">Muat ulang halaman</a>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

function handle_post(): void
{
    verify_csrf();
    $action = post_value('action');
    $user = current_user();
    $userId = $user ? (int) $user['id_user'] : null;

    try {
        if ($action === 'login') {
            require_fields(['username' => 'Username', 'password' => 'Password']);
            $account = attempt_login(post_value('username'), post_value('password'));
            flash('Selamat datang, ' . $account['nama_lengkap'] . '!');
            redirect('index.php?page=dashboard');
        }

        if ($action === 'logout') {
            perform_logout();
            redirect('index.php?page=login');
        }

        $user = require_login();
        $userId = (int) $user['id_user'];

        if (handle_backup_restore_post($action, $userId)) {
            return;
        }

        if ($action === 'pay_fine') {
            require_role(['petugas', 'admin']);
            $returnId = filter_var(post_value('id_pengembalian'), FILTER_VALIDATE_INT);
            $method = post_value('metode_pembayaran');
            if (!$returnId || !in_array($method, ['tunai', 'transfer', 'qris'], true)) {
                throw new RuntimeException('Data pembayaran tidak valid.');
            }
            $pdo = db();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT id_pengembalian, denda, status_pembayaran FROM pengembalian WHERE id_pengembalian = ? FOR UPDATE');
            $stmt->execute([$returnId]);
            $payment = $stmt->fetch();
            if (!$payment || (float) $payment['denda'] <= 0) {
                throw new RuntimeException('Transaksi tidak memiliki denda yang perlu dibayar.');
            }
            if ($payment['status_pembayaran'] === 'lunas') {
                throw new RuntimeException('Denda untuk transaksi ini sudah lunas.');
            }
            $pdo->prepare(
                "UPDATE pengembalian SET status_pembayaran = 'lunas', metode_pembayaran = ?, dibayar_pada = NOW(), id_penerima = ? WHERE id_pengembalian = ?"
            )->execute([$method, $userId, $returnId]);
            $pdo->commit();
            log_activity($userId, 'Mencatat pembayaran denda', 'Pengembalian #' . $returnId . '; ' . format_rupiah($payment['denda']) . '; ' . strtoupper($method));
            if ($user['role'] === 'petugas') {
                flash('Pembayaran denda berhasil dicatat. Struk siap dicetak.');
                redirect('index.php?page=struk_denda&id=' . $returnId);
            }
            flash('Pembayaran denda berhasil dicatat.');
            redirect('index.php?page=pengembalian');
        }

        if ($action === 'apply') {
            require_role(['peminjam']);
            require_fields([
                'id_alat' => 'Alat',
                'jumlah' => 'Jumlah',
                'tgl_pinjam' => 'Tanggal pinjam',
                'tgl_kembali_rencana' => 'Tanggal rencana kembali',
            ]);
            $toolId = filter_var(post_value('id_alat'), FILTER_VALIDATE_INT);
            $quantity = filter_var(post_value('jumlah'), FILTER_VALIDATE_INT);
            $start = post_value('tgl_pinjam');
            $due = post_value('tgl_kembali_rencana');
            if (!$toolId || !$quantity || $quantity < 1) {
                throw new RuntimeException('Alat dan jumlah peminjaman harus valid (jumlah minimal 1).');
            }
            if (!valid_date($start) || !valid_date($due) || $due < $start) {
                throw new RuntimeException('Tanggal kembali harus sama atau setelah tanggal pinjam.');
            }
            $borrowedCount = borrowed_transaction_count(db(), $userId);
            if ($borrowedCount >= MAX_BORROWING_TRANSACTIONS) {
                throw new RuntimeException('Batas peminjaman Anda sudah tercapai: maksimal ' . MAX_BORROWING_TRANSACTIONS . ' kali peminjaman.');
            }

            $stmt = db()->prepare("SELECT nama_alat, stok, kondisi FROM alat WHERE id_alat = ?");
            $stmt->execute([$toolId]);
            $tool = $stmt->fetch();
            if (!$tool || $tool['kondisi'] !== 'baik' || $quantity > (int) $tool['stok']) {
                throw new RuntimeException('Stok tidak mencukupi atau alat sedang dalam kondisi tidak baik.');
            }
            $stmt = db()->prepare(
                "INSERT INTO peminjaman (id_user, id_alat, jumlah, tgl_pengajuan, tgl_pinjam, tgl_kembali_rencana, status, catatan)
                 VALUES (?, ?, ?, CURDATE(), ?, ?, 'menunggu', ?)"
            );
            $stmt->execute([$userId, $toolId, $quantity, $start, $due, post_value('catatan') ?: null]);
            log_activity($userId, 'Pengajuan peminjaman', $tool['nama_alat'] . ' x ' . $quantity);
            flash('Pengajuan peminjaman berhasil dikirim dan menunggu persetujuan.');
            redirect('index.php?page=riwayat');
        }

        if ($action === 'decision') {
            require_role(['petugas', 'admin']);
            $loanId = filter_var(post_value('id_peminjaman'), FILTER_VALIDATE_INT);
            $decision = post_value('keputusan');
            if (!$loanId || !in_array($decision, ['disetujui', 'ditolak'], true)) {
                throw new RuntimeException('Data keputusan tidak valid.');
            }
            $pdo = db();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT p.*, a.nama_alat, a.stok, a.kondisi, a.id_alat
                 FROM peminjaman p JOIN alat a ON a.id_alat = p.id_alat
                 WHERE p.id_peminjaman = ? FOR UPDATE"
            );
            $stmt->execute([$loanId]);
            $loan = $stmt->fetch();
            if (!$loan || $loan['status'] !== 'menunggu') {
                throw new RuntimeException('Pengajuan tidak ditemukan atau sudah diproses.');
            }
            if ($decision === 'disetujui') {
                $pdo->prepare('SELECT id_user FROM users WHERE id_user = ? FOR UPDATE')->execute([(int) $loan['id_user']]);
                $borrowedCount = borrowed_transaction_count($pdo, (int) $loan['id_user']);
                if ($borrowedCount >= MAX_BORROWING_TRANSACTIONS) {
                    throw new RuntimeException('Peminjaman tidak dapat disetujui karena peminjam sudah mencapai batas ' . MAX_BORROWING_TRANSACTIONS . ' kali peminjaman.');
                }
                if ($loan['kondisi'] !== 'baik' || (int) $loan['stok'] < (int) $loan['jumlah']) {
                    throw new RuntimeException('Stok saat ini tidak mencukupi atau kondisi alat tidak baik.');
                }
                $pdo->prepare('UPDATE alat SET stok = stok - ? WHERE id_alat = ?')
                    ->execute([(int) $loan['jumlah'], (int) $loan['id_alat']]);
            }
            $pdo->prepare('UPDATE peminjaman SET status = ?, id_petugas = ? WHERE id_peminjaman = ?')
                ->execute([$decision, $userId, $loanId]);
            $pdo->commit();
            log_activity($userId, $decision === 'disetujui' ? 'Menyetujui peminjaman' : 'Menolak peminjaman',
                $loan['nama_alat'] . ' (transaksi #' . $loanId . ')');
            flash('Pengajuan berhasil ' . $decision . '.');
            redirect('index.php?page=peminjaman');
        }

        if ($action === 'report_return') {
            require_role(['peminjam']);
            $loanId = filter_var(post_value('id_peminjaman'), FILTER_VALIDATE_INT);
            $condition = post_value('kondisi_laporan');
            $returnDate = post_value('tgl_laporan');
            if (!$loanId || !in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true) || !valid_date($returnDate)) {
                throw new RuntimeException('Data laporan pengembalian tidak valid.');
            }
            if ($returnDate > date('Y-m-d')) {
                throw new RuntimeException('Tanggal laporan pengembalian tidak boleh di masa depan.');
            }
            $pdo = db();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM peminjaman WHERE id_peminjaman = ? AND id_user = ? FOR UPDATE');
            $stmt->execute([$loanId, $userId]);
            $loan = $stmt->fetch();
            if (!$loan || $loan['status'] !== 'disetujui') {
                throw new RuntimeException('Peminjaman aktif tidak ditemukan atau sudah tidak dapat dilaporkan.');
            }
            if ($returnDate < $loan['tgl_pinjam']) {
                throw new RuntimeException('Tanggal pengembalian tidak boleh sebelum tanggal pinjam.');
            }
            $stmt = $pdo->prepare('SELECT status FROM laporan_pengembalian WHERE id_peminjaman = ? FOR UPDATE');
            $stmt->execute([$loanId]);
            $existingReport = $stmt->fetch();
            if ($existingReport && $existingReport['status'] === 'menunggu') {
                throw new RuntimeException('Laporan pengembalian Anda masih menunggu pemeriksaan petugas.');
            }
            $pdo->prepare(
                "INSERT INTO laporan_pengembalian (id_peminjaman, id_user, tgl_laporan, kondisi_laporan, catatan, status)
                 VALUES (?, ?, ?, ?, ?, 'menunggu')
                 ON DUPLICATE KEY UPDATE id_user = VALUES(id_user), tgl_laporan = VALUES(tgl_laporan),
                    kondisi_laporan = VALUES(kondisi_laporan), catatan = VALUES(catatan), status = 'menunggu',
                    id_petugas = NULL, diverifikasi_pada = NULL"
            )->execute([$loanId, $userId, $returnDate, $condition, post_value('catatan') ?: null]);
            $pdo->commit();
            log_activity($userId, 'Melaporkan pengembalian', 'Transaksi peminjaman #' . $loanId);
            flash('Laporan pengembalian berhasil dikirim. Barang akan ditandai kembali setelah disetujui petugas.');
            redirect('index.php?page=riwayat');
        }

        if ($action === 'verify_return_report') {
            require_role(['petugas']);
            $reportId = filter_var(post_value('id_laporan'), FILTER_VALIDATE_INT);
            $decision = post_value('keputusan');
            if (!$reportId || !in_array($decision, ['disetujui', 'ditolak'], true)) {
                throw new RuntimeException('Keputusan laporan pengembalian tidak valid.');
            }
            $pdo = db();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT lr.*, p.status AS status_peminjaman, p.jumlah, p.id_alat,
                        p.tgl_pinjam, p.tgl_kembali_rencana,
                        u.nama_lengkap AS peminjam, a.nama_alat
                 FROM laporan_pengembalian lr
                 JOIN peminjaman p ON p.id_peminjaman = lr.id_peminjaman
                 JOIN users u ON u.id_user = lr.id_user
                 JOIN alat a ON a.id_alat = p.id_alat
                 WHERE lr.id_laporan = ? FOR UPDATE"
            );
            $stmt->execute([$reportId]);
            $report = $stmt->fetch();
            if (!$report || $report['status'] !== 'menunggu' || $report['status_peminjaman'] !== 'disetujui') {
                throw new RuntimeException('Laporan tidak ditemukan atau sudah diproses.');
            }
            if ($decision === 'disetujui') {
                $dueDate = new DateTime($report['tgl_kembali_rencana']);
                $actualDate = new DateTime($report['tgl_laporan']);
                $lateDays = max(0, (int) $dueDate->diff($actualDate)->format('%r%a'));
                $fine = $lateDays * DENDA_PER_HARI;
                $pdo->prepare(
                    'INSERT INTO pengembalian (id_peminjaman, id_petugas, tgl_kembali, kondisi_kembali, hari_terlambat, denda, catatan)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([$report['id_peminjaman'], $userId, $report['tgl_laporan'], $report['kondisi_laporan'], $lateDays, $fine, $report['catatan']]);
                $pdo->prepare('UPDATE alat SET stok = stok + ?, kondisi = ? WHERE id_alat = ?')
                    ->execute([(int) $report['jumlah'], $report['kondisi_laporan'], (int) $report['id_alat']]);
                $pdo->prepare("UPDATE peminjaman SET status = 'dikembalikan' WHERE id_peminjaman = ?")
                    ->execute([(int) $report['id_peminjaman']]);
            }
            $pdo->prepare('UPDATE laporan_pengembalian SET status = ?, id_petugas = ?, diverifikasi_pada = NOW() WHERE id_laporan = ?')
                ->execute([$decision, $userId, $reportId]);
            $pdo->commit();
            log_activity($userId, $decision === 'disetujui' ? 'Menyetujui laporan pengembalian' : 'Menolak laporan pengembalian',
                $report['nama_alat'] . ' - ' . $report['peminjam'] . ' (transaksi #' . $report['id_peminjaman'] . ')');
            flash($decision === 'disetujui' ? 'Laporan disetujui dan pengembalian berhasil dicatat.' : 'Laporan ditolak. Peminjam dapat mengirim laporan kembali.');
            redirect('index.php?page=pengembalian');
        }

        if ($action === 'save_user') {
            require_role(['admin']);
            require_fields(['nama_lengkap' => 'Nama lengkap', 'username' => 'Username', 'role' => 'Peran']);
            $id = filter_var(post_value('id_user'), FILTER_VALIDATE_INT);
            $role = post_value('role');
            $status = post_value('status', 'aktif');
            if (!in_array($role, ['admin', 'petugas', 'peminjam'], true) ||
                !in_array($status, ['aktif', 'nonaktif'], true)) {
                throw new RuntimeException('Peran atau status pengguna tidak valid.');
            }
            if ($id && $id === $userId && $status === 'nonaktif') {
                throw new RuntimeException('Anda tidak dapat menonaktifkan akun yang sedang digunakan.');
            }
            if ($id) {
                $sql = 'UPDATE users SET nama_lengkap = ?, username = ?, role = ?, no_telp = ?, status = ?';
                $values = [post_value('nama_lengkap'), post_value('username'), $role, post_value('no_telp') ?: null, $status];
                if (post_value('password') !== '') {
                    $sql .= ', password = ?';
                    $values[] = password_hash(post_value('password'), PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id_user = ?';
                $values[] = $id;
                db()->prepare($sql)->execute($values);
            } else {
                require_fields(['password' => 'Password']);
                db()->prepare(
                    'INSERT INTO users (nama_lengkap, username, password, role, no_telp, status) VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([
                    post_value('nama_lengkap'), post_value('username'), password_hash(post_value('password'), PASSWORD_DEFAULT),
                    $role, post_value('no_telp') ?: null, $status,
                ]);
            }
            log_activity($userId, 'Mengubah data pengguna', post_value('username'));
            flash('Data pengguna tersimpan.');
            redirect('index.php?page=users');
        }

        if ($action === 'save_category') {
            require_role(['admin']);
            require_fields(['nama_kategori' => 'Nama kategori']);
            $id = filter_var(post_value('id_kategori'), FILTER_VALIDATE_INT);
            if ($id) {
                db()->prepare('UPDATE kategori SET nama_kategori = ?, deskripsi = ? WHERE id_kategori = ?')
                    ->execute([post_value('nama_kategori'), post_value('deskripsi') ?: null, $id]);
            } else {
                db()->prepare('INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)')
                    ->execute([post_value('nama_kategori'), post_value('deskripsi') ?: null]);
            }
            log_activity($userId, 'Mengubah data kategori', post_value('nama_kategori'));
            flash('Kategori tersimpan.');
            redirect('index.php?page=kategori');
        }

        if ($action === 'delete_category') {
            require_role(['admin']);
            $id = filter_var(post_value('id_kategori'), FILTER_VALIDATE_INT);
            if (!$id) {
                throw new RuntimeException('Kategori tidak valid.');
            }
            $stmt = db()->prepare('SELECT nama_kategori FROM kategori WHERE id_kategori = ?');
            $stmt->execute([$id]);
            $categoryName = $stmt->fetchColumn();
            if ($categoryName === false) {
                throw new RuntimeException('Kategori tidak ditemukan.');
            }
            db()->prepare('DELETE FROM kategori WHERE id_kategori = ?')->execute([$id]);
            log_activity($userId, 'Menghapus kategori', (string) $categoryName);
            flash('Kategori berhasil dihapus.');
            redirect('index.php?page=kategori');
        }

        if ($action === 'save_tool') {
            require_role(['admin']);
            require_fields(['id_kategori' => 'Kategori', 'kode_alat' => 'Kode alat', 'nama_alat' => 'Nama alat', 'stok' => 'Stok', 'kondisi' => 'Kondisi']);
            $id = filter_var(post_value('id_alat'), FILTER_VALIDATE_INT);
            $categoryId = filter_var(post_value('id_kategori'), FILTER_VALIDATE_INT);
            $stock = filter_var(post_value('stok'), FILTER_VALIDATE_INT);
            $condition = post_value('kondisi');
            if (!$categoryId || $stock === false || $stock < 0 ||
                !in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                throw new RuntimeException('Kategori, stok, atau kondisi alat tidak valid.');
            }
            if ($id) {
                db()->prepare('UPDATE alat SET id_kategori = ?, kode_alat = ?, nama_alat = ?, stok = ?, kondisi = ?, keterangan = ? WHERE id_alat = ?')
                    ->execute([$categoryId, post_value('kode_alat'), post_value('nama_alat'), $stock, $condition, post_value('keterangan') ?: null, $id]);
            } else {
                db()->prepare('INSERT INTO alat (id_kategori, kode_alat, nama_alat, stok, kondisi, keterangan) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$categoryId, post_value('kode_alat'), post_value('nama_alat'), $stock, $condition, post_value('keterangan') ?: null]);
            }
            log_activity($userId, 'Mengubah data alat', post_value('kode_alat') . ' - ' . post_value('nama_alat'));
            flash('Data alat tersimpan.');
            redirect('index.php?page=alat');
        }

        if ($action === 'delete_tool') {
            require_role(['admin']);
            $id = filter_var(post_value('id_alat'), FILTER_VALIDATE_INT);
            if (!$id) {
                throw new RuntimeException('Alat tidak valid.');
            }
            $stmt = db()->prepare('SELECT kode_alat, nama_alat FROM alat WHERE id_alat = ?');
            $stmt->execute([$id]);
            $tool = $stmt->fetch();
            if (!$tool) {
                throw new RuntimeException('Alat tidak ditemukan.');
            }
            db()->prepare('DELETE FROM alat WHERE id_alat = ?')->execute([$id]);
            log_activity($userId, 'Menghapus data alat', $tool['kode_alat'] . ' - ' . $tool['nama_alat']);
            flash('Data alat berhasil dihapus.');
            redirect('index.php?page=alat');
        }

        throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $exception) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException && (string) $exception->getCode() === '23000') {
            flash('Data tidak dapat disimpan atau dihapus. Nilai unik mungkin sudah digunakan atau data masih memiliki transaksi terkait.', 'error');
        } elseif ($exception instanceof PDOException) {
            error_log('[PinjamAlat] DB error on POST: ' . $exception->getMessage());
            flash('Koneksi ke database bermasalah. Pastikan layanan MySQL aktif di XAMPP.', 'error');
        } elseif ($exception instanceof RuntimeException) {
            flash($exception->getMessage(), 'error');
        } else {
            error_log('[PinjamAlat] ' . $exception);
            flash('Terjadi kesalahan internal. Silakan coba kembali.', 'error');
        }
        $fallbackPage = $action === 'login' ? 'login' : ((string) ($_GET['page'] ?? 'dashboard'));
        redirect('index.php?page=' . urlencode($fallbackPage));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handle_post();
}

$page = (string) ($_GET['page'] ?? (current_user() ? 'dashboard' : 'login'));
$user = current_user();
$excelExportRequested = (string) ($_GET['export'] ?? '') === 'excel';
if ($excelExportRequested) {
    if (!$user) {
        redirect('index.php?page=login');
    }
    $page = 'dashboard';
}
$publicPages = ['login'];
$allowedPages = [
    'dashboard', 'katalog', 'ajukan', 'riwayat',
    'peminjaman', 'pengembalian', 'cetak_barcode', 'struk_denda', 'struk_transaksi',
    'users', 'kategori', 'alat', 'log', 'backup_restore',
];
$pdo = null;
if ($page !== 'login') {
    try {
        $pdo = db();
    } catch (Throwable $exception) {
        error_log('[PinjamAlat] Database connection failed: ' . $exception->getMessage());
        render_fatal_db_page($exception->getMessage());
    }
}
if (!in_array($page, $publicPages, true)) {
    $user = require_login();
}
if (!in_array($page, $allowedPages, true) && !in_array($page, $publicPages, true)) {
    $page = 'dashboard';
}

$adminPages = ['users', 'kategori', 'alat', 'log', 'backup_restore'];
$staffPages = ['peminjaman', 'pengembalian', 'cetak_barcode'];
if (in_array($page, $adminPages, true) && $user && $user['role'] !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}
if (in_array($page, $staffPages, true) && $user && !in_array($user['role'], ['admin', 'petugas'], true)) {
    http_response_code(403);
    exit('Akses ditolak.');
}
if (in_array($page, ['struk_denda', 'struk_transaksi'], true) && $user && $user['role'] !== 'petugas') {
    http_response_code(403);
    exit('Akses cetak bukti hanya tersedia untuk petugas.');
}
if ($excelExportRequested) {
    require_once __DIR__ . '/includes/excel_export.php';
    send_excel_export($pdo, (string) ($_GET['jenis'] ?? ''));
}
if (in_array($page, ['ajukan', 'riwayat'], true) && $user && $user['role'] !== 'peminjam') {
    $page = 'dashboard';
}

$pendingBadgeCount = 0;
$activeLoanBadgeCount = 0;
if ($pdo && $user && in_array($user['role'], ['admin', 'petugas'], true)) {
    $pendingBadgeCount = (int) $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu'")->fetchColumn();
    $activeLoanBadgeCount = (int) $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'disetujui'")->fetchColumn();
}

$flashMessage = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pageLabels = [
    'login' => 'Masuk',
    'dashboard' => 'Ringkasan',
    'katalog' => 'Katalog Alat',
    'ajukan' => 'Ajukan Pinjaman',
    'riwayat' => 'Riwayat Saya',
    'peminjaman' => 'Transaksi Peminjaman',
    'pengembalian' => 'Pengembalian',
    'cetak_barcode' => 'Cetak Barcode',
    'struk_denda' => 'Struk Pembayaran',
    'struk_transaksi' => 'Bukti Peminjaman & Pengembalian',
    'users' => 'Pengguna',
    'kategori' => 'Kategori Alat',
    'alat' => 'Data Alat',
    'log' => 'Log Aktivitas',
    'backup_restore' => 'Backup & Restore',
];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageLabels[$page] ?? ucfirst($page)) ?> · PinjamAlat</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?= $page === 'login' ? 'login-page' : ($page === 'struk_transaksi' ? 'receipt-print-page' : '') ?>">
<?php if ($page === 'login'): ?>
    <main class="login-layout">
        <section class="login-visual">
            <a class="brand" href="index.php">
                <span class="brand-mark">P</span>
                <span>Pinjam<span class="brand-accent">Alat</span></span>
            </a>
            <div class="visual-copy">
                <span class="eyebrow">MANAJEMEN INVENTARIS TERPADU</span>
                <h1 class="walking-title">Semua alat,<br>siap dipakai.</h1>
                <p>Kelola katalog inventaris, cetak barcode, persetujuan peminjaman, pengembalian, serta backup &amp; restore database dalam satu workspace modern.</p>
                <div class="feature-cards">
                    <div class="feature-card">
                        <?= svg_icon('box', 'icon') ?>
                        <strong>Pantau Stok Real-time</strong>
                        <span>Ketersediaan &amp; kondisi alat terkunci aman saat transaksi.</span>
                    </div>
                    <div class="feature-card">
                        <?= svg_icon('clock', 'icon') ?>
                        <strong>Denda Otomatis</strong>
                        <span>Hitung keterlambatan <?= format_rupiah(DENDA_PER_HARI) ?>/hari secara presisi.</span>
                    </div>
                    <div class="feature-card">
                        <?= svg_icon('shield', 'icon') ?>
                        <strong>Audit &amp; Backup</strong>
                        <span>Log aktivitas lengkap serta cadangan SQL kapan saja.</span>
                    </div>
                </div>
            </div>
            <div class="visual-footer">PinjamAlat • Sistem Peminjaman dan Pengembalian Barang</div>
        </section>
        <section class="login-panel">
            <div class="login-card">
                <a class="brand mobile-brand" href="index.php">
                    <span class="brand-mark">P</span>
                    <span>Pinjam<span class="brand-accent">Alat</span></span>
                </a>
                <span class="eyebrow">SELAMAT DATANG</span>
                <h2>Masuk ke akun Anda</h2>
                <p class="subtle">Gunakan username dan password yang terdaftar untuk mengakses workspace.</p>
                <?php if ($flashMessage): ?>
                    <div class="alert <?= e($flashMessage['type']) ?>">
                        <?= svg_icon($flashMessage['type'] === 'error' ? 'alert' : 'check', 'icon icon-sm') ?>
                        <span><?= e($flashMessage['message']) ?></span>
                    </div>
                <?php endif; ?>
                <form method="post" action="index.php?page=login" class="stack-form">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="login">
                    <label>Username
                        <input id="login-username" name="username" autocomplete="username" placeholder="Masukkan username" required autofocus>
                    </label>
                    <label>Password
                        <div class="input-wrap">
                            <input id="login-password" type="password" name="password" class="has-toggle" autocomplete="current-password" placeholder="Masukkan password" required>
                            <button type="button" class="toggle-pass" onclick="togglePasswordVisibility()" aria-label="Tampilkan atau sembunyikan password">
                                <?= svg_icon('eye', 'icon icon-sm') ?>
                            </button>
                        </div>
                    </label>
                    <button class="button full" type="submit" style="margin-top:4px;padding:12px">
                        <span>Masuk ke Workspace</span>
                        <?= svg_icon('arrow-right', 'icon icon-sm') ?>
                    </button>
                </form>
                <div class="demo-accounts">
                    <span class="demo-accounts-title">Klik akun demo untuk mengisi otomatis:</span>
                    <div class="demo-pills">
                        <button type="button" class="demo-pill" onclick="fillDemo('admin', 'password')">
                            <strong>Admin</strong>
                            <span>admin</span>
                        </button>
                        <button type="button" class="demo-pill" onclick="fillDemo('petugas', 'password')">
                            <strong>Petugas</strong>
                            <span>petugas</span>
                        </button>
                        <button type="button" class="demo-pill" onclick="fillDemo('peminjam', 'password')">
                            <strong>Peminjam</strong>
                            <span>peminjam</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>
    </main>
<?php else: ?>
    <div class="app-shell">
        <div class="sidebar-backdrop" id="sidebar-backdrop" onclick="toggleSidebar(false)"></div>
        <aside class="sidebar" id="sidebar">
            <a class="brand" href="index.php?page=dashboard">
                <span class="brand-mark">P</span>
                <span>Pinjam<span class="brand-accent">Alat</span></span>
            </a>
            <div class="nav-scroll">
                <div class="nav-caption">Menu Utama</div>
                <?= nav_link('dashboard', 'Ringkasan', $page, 'dashboard') ?>
                <?= nav_link('katalog', 'Katalog Alat', $page, 'box') ?>
                <?php if ($user['role'] === 'peminjam'): ?>
                    <?= nav_link('ajukan', 'Ajukan Pinjaman', $page, 'plus') ?>
                    <?= nav_link('riwayat', 'Riwayat Saya', $page, 'history') ?>
                <?php else: ?>
                    <?= nav_link('peminjaman', 'Peminjaman', $page, 'clipboard', $pendingBadgeCount) ?>
                    <?= nav_link('pengembalian', 'Pengembalian', $page, 'return', $activeLoanBadgeCount) ?>
                    <?php if ($user['role'] === 'petugas'): ?>
                        <?= nav_link('cetak_barcode', 'Cetak Barcode', $page, 'barcode') ?>
                        <?= nav_link('struk_denda', 'Struk Pembayaran', $page, 'printer') ?>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($user['role'] === 'admin'): ?>
                    <div class="nav-caption nav-gap">Pengelolaan</div>
                    <?= nav_link('alat', 'Data Alat', $page, 'wrench') ?>
                    <?= nav_link('cetak_barcode', 'Cetak Barcode', $page, 'barcode') ?>
                    <?= nav_link('kategori', 'Kategori', $page, 'tag') ?>
                    <?= nav_link('users', 'Pengguna', $page, 'users') ?>
                    <?= nav_link('log', 'Log Aktivitas', $page, 'activity') ?>
                    <?= nav_link('backup_restore', 'Backup & Restore', $page, 'database') ?>
                <?php endif; ?>
            </div>
            <div class="sidebar-bottom">
                <div class="profile">
                    <div class="avatar"><?= e(strtoupper(substr($user['nama_lengkap'], 0, 1))) ?></div>
                    <div class="profile-info">
                        <strong><?= e($user['nama_lengkap']) ?></strong>
                        <small><?= e(ucfirst($user['role'])) ?> · @<?= e($user['username']) ?></small>
                    </div>
                </div>
                <form method="post" action="index.php?page=<?= e($page) ?>">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="logout">
                    <button class="logout-button" type="submit">
                        <span>Keluar</span>
                        <?= svg_icon('logout', 'icon icon-sm') ?>
                    </button>
                </form>
            </div>
        </aside>
        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button class="menu-toggle" onclick="toggleSidebar()" aria-label="Buka menu">
                        <?= svg_icon('menu') ?>
                    </button>
                    <div class="breadcrumb">
                        <span>Workspace</span>
                        <span class="breadcrumb-sep">/</span>
                        <strong><?= e($pageLabels[$page] ?? ucfirst($page)) ?></strong>
                    </div>
                </div>
                <div class="topbar-right">
                    <span class="date-chip">
                        <?= svg_icon('calendar', 'icon icon-sm') ?>
                        <?= format_date_id(date('Y-m-d')) ?>
                    </span>
                    <div class="top-user">
                        <span class="role-pill <?= e($user['role']) ?>"><?= e($user['role']) ?></span>
                        <span class="user-name-text"><?= e($user['nama_lengkap']) ?></span>
                        <div class="avatar small"><?= e(strtoupper(substr($user['nama_lengkap'], 0, 1))) ?></div>
                    </div>
                </div>
            </header>
            <div class="content">
                <?php if ($flashMessage): ?>
                    <div class="alert <?= e($flashMessage['type']) ?>" role="alert">
                        <?= svg_icon($flashMessage['type'] === 'error' ? 'alert' : 'check', 'icon icon-sm') ?>
                        <span><?= e($flashMessage['message']) ?></span>
                        <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Tutup">×</button>
                    </div>
                <?php endif; ?>

                <?php if ($page === 'dashboard'):
                    require __DIR__ . '/pages/dashboard.php';
                elseif ($page === 'alat'):
                    require __DIR__ . '/pages/alat.php';
                elseif ($page === 'cetak_barcode'):
                    require __DIR__ . '/pages/cetak_barcode.php';
                elseif ($page === 'peminjaman'):
                    require __DIR__ . '/pages/peminjaman.php';
                elseif ($page === 'pengembalian'):
                    require __DIR__ . '/pages/pengembalian.php';
                elseif ($page === 'struk_denda'):
                    require __DIR__ . '/pages/struk_denda.php';
                elseif ($page === 'struk_transaksi'):
                    require __DIR__ . '/pages/struk_transaksi.php';
                elseif ($page === 'backup_restore'):
                    require __DIR__ . '/pages/backup_restore.php';
                elseif ($page === 'katalog'):
                    $search = trim((string) ($_GET['q'] ?? ''));
                    $catFilter = filter_var($_GET['kategori'] ?? '', FILTER_VALIDATE_INT) ?: 0;
                    $onlyReady = ($_GET['tersedia'] ?? '') === '1';
                    $sql = 'SELECT a.*, k.nama_kategori FROM alat a JOIN kategori k ON k.id_kategori = a.id_kategori WHERE 1=1';
                    $params = [];
                    if ($search !== '') {
                        $sql .= ' AND (a.nama_alat LIKE ? OR a.kode_alat LIKE ? OR k.nama_kategori LIKE ?)';
                        $needle = '%' . $search . '%';
                        array_push($params, $needle, $needle, $needle);
                    }
                    if ($catFilter > 0) {
                        $sql .= ' AND a.id_kategori = ?';
                        $params[] = $catFilter;
                    }
                    if ($onlyReady) {
                        $sql .= " AND a.stok > 0 AND a.kondisi = 'baik'";
                    }
                    $sql .= ' ORDER BY a.nama_alat';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    $tools = $stmt->fetchAll();
                    $categories = $pdo->query('SELECT * FROM kategori ORDER BY nama_kategori')->fetchAll();
                    ?>
                    <div class="page-heading">
                        <div>
                            <span class="eyebrow">INVENTARIS</span>
                            <h1>Katalog alat</h1>
                            <p>Telusuri ketersediaan stok, kondisi barang, dan ajukan peminjaman dengan cepat.</p>
                        </div>
                        <?php if ($user['role'] === 'peminjam'): ?>
                            <a class="button" href="index.php?page=ajukan"><?= svg_icon('plus', 'icon icon-sm') ?> Ajukan pinjaman</a>
                        <?php endif; ?>
                    </div>
                    <form class="filters standalone" method="get">
                        <input type="hidden" name="page" value="katalog">
                        <div class="search-box">
                            <?= svg_icon('search', 'icon icon-sm') ?>
                            <input name="q" value="<?= e($search) ?>" placeholder="Cari nama alat, kode, atau kategori...">
                        </div>
                        <select name="kategori">
                            <option value="">Semua kategori</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id_kategori'] ?>" <?= $catFilter === (int) $cat['id_kategori'] ? 'selected' : '' ?>>
                                    <?= e($cat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <select name="tersedia">
                            <option value="">Semua status stok</option>
                            <option value="1" <?= $onlyReady ? 'selected' : '' ?>>Siap dipinjam saja</option>
                        </select>
                        <button class="button secondary" type="submit">Filter</button>
                        <?php if ($search !== '' || $catFilter > 0 || $onlyReady): ?>
                            <a class="button secondary" href="index.php?page=katalog">Reset</a>
                        <?php endif; ?>
                    </form>
                    <?php if (!$tools): ?>
                        <section class="panel">
                            <div class="empty-state">
                                <?= svg_icon('box') ?>
                                <strong>Alat tidak ditemukan</strong>
                                <span>Tidak ada inventaris yang cocok dengan filter pencarian Anda.</span>
                            </div>
                        </section>
                    <?php else: ?>
                        <div class="catalog-grid">
                            <?php foreach ($tools as $tool):
                                $canBorrow = $tool['kondisi'] === 'baik' && (int) $tool['stok'] > 0;
                                ?>
                                <article class="tool-card">
                                    <div class="tool-card-top">
                                        <span class="tool-cat"><?= e($tool['nama_kategori']) ?></span>
                                        <span class="code"><?= e($tool['kode_alat']) ?></span>
                                    </div>
                                    <div>
                                        <h3><?= e($tool['nama_alat']) ?></h3>
                                        <p class="tool-desc"><?= e($tool['keterangan'] ?: 'Tidak ada keterangan tambahan untuk alat ini.') ?></p>
                                    </div>
                                    <div><?= status_badge($tool['kondisi']) ?></div>
                                    <div class="tool-meta">
                                        <div class="tool-stock-label <?= (int) $tool['stok'] < 1 ? 'out' : '' ?>">
                                            <span>Stok tersedia</span>
                                            <strong><?= (int) $tool['stok'] ?> unit</strong>
                                        </div>
                                        <?php if ($user['role'] === 'peminjam'): ?>
                                            <?php if ($canBorrow): ?>
                                                <a class="button tiny" href="index.php?page=ajukan&id_alat=<?= (int) $tool['id_alat'] ?>">
                                                    Pinjam <?= svg_icon('arrow-right', 'icon-sm') ?>
                                                </a>
                                            <?php else: ?>
                                                <button class="button tiny secondary" type="button" disabled>Tidak tersedia</button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                <?php elseif ($page === 'ajukan'):
                    $tools = $pdo->query("SELECT a.*, k.nama_kategori FROM alat a JOIN kategori k ON k.id_kategori = a.id_kategori WHERE a.stok > 0 AND a.kondisi = 'baik' ORDER BY a.nama_alat")->fetchAll();
                    $preselectedToolId = filter_var($_GET['id_alat'] ?? '', FILTER_VALIDATE_INT) ?: 0;
                    $borrowedTransactionCount = borrowed_transaction_count($pdo, (int) $user['id_user']);
                    $canBorrowAgain = $borrowedTransactionCount < MAX_BORROWING_TRANSACTIONS;
                    ?>
                    <div class="page-heading">
                        <div>
                            <span class="eyebrow">PEMINJAMAN</span>
                            <h1>Ajukan pinjaman</h1>
                            <p>Lengkapi detail alat, jumlah unit, dan jadwal penggunaan Anda.</p>
                        </div>
                    </div>
                    <div class="apply-layout">
                        <section class="panel form-panel">
                            <form method="post" action="index.php?page=ajukan" class="stack-form">
                                <?= csrf_input() ?>
                                <input type="hidden" name="action" value="apply">
                                <label>Pilih alat
                                    <select name="id_alat" id="apply-tool" required <?= !$canBorrowAgain ? 'disabled' : '' ?> onchange="updateApplySummary()">
                                        <option value="" data-stok="0" data-kategori="-" data-kode="-">Pilih alat yang tersedia</option>
                                        <?php foreach ($tools as $tool): ?>
                                            <option value="<?= (int) $tool['id_alat'] ?>"
                                                data-stok="<?= (int) $tool['stok'] ?>"
                                                data-kategori="<?= e($tool['nama_kategori']) ?>"
                                                data-kode="<?= e($tool['kode_alat']) ?>"
                                                data-nama="<?= e($tool['nama_alat']) ?>"
                                                <?= $preselectedToolId === (int) $tool['id_alat'] ? 'selected' : '' ?>>
                                                <?= e($tool['nama_alat']) ?> (<?= e($tool['kode_alat']) ?>) — stok <?= (int) $tool['stok'] ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label>Jumlah unit
                                    <input type="number" name="jumlah" id="apply-qty" min="1" value="1" required <?= !$canBorrowAgain ? 'disabled' : '' ?> oninput="updateApplySummary()">
                                    <small id="apply-qty-hint">Pilih alat terlebih dahulu untuk melihat batas stok tersedia.</small>
                                </label>
                                <div class="form-row">
                                    <label>Tanggal pinjam
                                        <input type="date" name="tgl_pinjam" id="apply-start" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required onchange="updateApplySummary()">
                                    </label>
                                    <label>Rencana kembali
                                        <input type="date" name="tgl_kembali_rencana" id="apply-due" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required onchange="updateApplySummary()">
                                    </label>
                                </div>
                                <label>Catatan untuk petugas
                                    <textarea name="catatan" rows="4" placeholder="Tujuan penggunaan atau keterangan tambahan (opsional)"></textarea>
                                </label>
                                <div class="hint">
                                    <?= svg_icon('info', 'icon icon-sm') ?>
                                    <span>Batas peminjaman <?= MAX_BORROWING_TRANSACTIONS ?> kali. Anda sudah menggunakan <?= $borrowedTransactionCount ?> kali. Hanya peminjaman yang disetujui petugas yang dihitung, termasuk yang sudah dikembalikan. <?php if (!$canBorrowAgain): ?><strong>Batas tercapai, Anda tidak dapat mengajukan pinjaman lagi.</strong><?php else: ?>Pengajuan ini menunggu persetujuan petugas.<?php endif; ?></span>
                                </div>
                                <button class="button" type="submit" <?= !$tools || !$canBorrowAgain ? 'disabled' : '' ?>>
                                    <span>Kirim pengajuan</span>
                                    <?= svg_icon('arrow-right', 'icon icon-sm') ?>
                                </button>
                            </form>
                        </section>

                        <aside class="panel summary-card">
                            <span class="eyebrow">PRATINJAU</span>
                            <h3>Ringkasan pengajuan</h3>
                            <div class="summary-rows">
                                <div class="summary-row"><span>Alat dipilih</span><strong id="sum-tool">Belum dipilih</strong></div>
                                <div class="summary-row"><span>Kategori</span><strong id="sum-cat">—</strong></div>
                                <div class="summary-row"><span>Stok tersedia</span><strong id="sum-stock">—</strong></div>
                                <div class="summary-row"><span>Jumlah pinjam</span><strong id="sum-qty">1 unit</strong></div>
                                <div class="summary-row"><span>Kesempatan terpakai</span><strong><?= $borrowedTransactionCount ?>/<?= MAX_BORROWING_TRANSACTIONS ?> kali</strong></div>
                                <div class="summary-row"><span>Durasi pinjam</span><strong id="sum-days">1 hari</strong></div>
                                <div class="summary-row" style="border-bottom:0;padding-bottom:0"><span>Tarif denda terlambat</span><strong><?= format_rupiah(DENDA_PER_HARI) ?> / hari</strong></div>
                            </div>
                        </aside>
                    </div>

                <?php elseif ($page === 'riwayat'):
                    require_once __DIR__ . '/pages/peminjaman.php';
                    ?>
                    <div class="page-heading">
                        <div>
                            <span class="eyebrow">PEMINJAMAN</span>
                            <h1>Riwayat saya</h1>
                            <p>Pantau status pengajuan, jadwal pengembalian, dan rincian denda Anda.</p>
                        </div>
                        <a class="button" href="index.php?page=ajukan"><?= svg_icon('plus', 'icon icon-sm') ?> Ajukan baru</a>
                    </div>
                    <section class="panel"><?php render_loans($pdo, true); ?></section>

                <?php elseif ($page === 'users'):
                    $users = $pdo->query('SELECT id_user, nama_lengkap, username, role, no_telp, status, created_at FROM users ORDER BY created_at DESC')->fetchAll(); ?>
                    <div class="page-heading">
                        <div>
                            <span class="eyebrow">MASTER DATA</span>
                            <h1>Pengguna</h1>
                            <p>Kelola akses, peran, dan status keaktifan akun pengguna.</p>
                        </div>
                        <div class="actions">
                            <a class="button secondary" href="index.php?export=excel&amp;jenis=users"><?= svg_icon('download', 'icon icon-sm') ?> Export Excel</a>
                            <button class="button" type="button" onclick="openUser()"><?= svg_icon('plus', 'icon icon-sm') ?> Tambah pengguna</button>
                        </div>
                    </div>
                    <section class="panel"><div class="table-wrap"><table>
                        <thead><tr><th>Pengguna</th><th>Username</th><th>Telepon</th><th>Peran</th><th>Status</th><th>Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($users as $account): ?>
                            <tr>
                                <td>
                                    <div class="user-cell">
                                        <div class="avatar small"><?= e(strtoupper(substr($account['nama_lengkap'], 0, 1))) ?></div>
                                        <div>
                                            <strong><?= e($account['nama_lengkap']) ?></strong>
                                            <small>Bergabung <?= format_date_id($account['created_at']) ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="code">@<?= e($account['username']) ?></span></td>
                                <td><?= e($account['no_telp'] ?: '—') ?></td>
                                <td><span class="role-pill <?= e($account['role']) ?>"><?= e(ucfirst($account['role'])) ?></span></td>
                                <td><?= status_badge($account['status']) ?></td>
                                <td><button class="button tiny secondary" type="button" onclick='editUser(<?= json_encode($account, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Ubah</button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div></section>
                    <dialog id="user-dialog">
                        <form method="post" action="index.php?page=users" class="modal-form">
                            <div class="modal-head">
                                <h2 id="user-title">Tambah pengguna</h2>
                                <button type="button" class="icon-button" onclick="document.getElementById('user-dialog').close()" aria-label="Tutup">×</button>
                            </div>
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="save_user">
                            <input type="hidden" name="id_user" id="user-id">
                            <label>Nama lengkap<input name="nama_lengkap" id="user-name" required></label>
                            <label>Username<input name="username" id="user-username" required></label>
                            <label>Password<input type="password" name="password" id="user-password"><small id="password-hint">Wajib diisi untuk akun baru.</small></label>
                            <label>Nomor telepon<input name="no_telp" id="user-phone" placeholder="08xxxxxxxxxx"></label>
                            <div class="form-row">
                                <label>Peran
                                    <select name="role" id="user-role">
                                        <option value="peminjam">Peminjam</option>
                                        <option value="petugas">Petugas</option>
                                        <option value="admin">Admin</option>
                                    </select>
                                </label>
                                <label>Status
                                    <select name="status" id="user-status">
                                        <option value="aktif">Aktif</option>
                                        <option value="nonaktif">Nonaktif</option>
                                    </select>
                                </label>
                            </div>
                            <button class="button" type="submit">Simpan pengguna</button>
                        </form>
                    </dialog>

                <?php elseif ($page === 'kategori'):
                    $categories = $pdo->query('SELECT k.*, COUNT(a.id_alat) jumlah_alat FROM kategori k LEFT JOIN alat a ON a.id_kategori = k.id_kategori GROUP BY k.id_kategori ORDER BY k.nama_kategori')->fetchAll(); ?>
                    <div class="page-heading">
                        <div>
                            <span class="eyebrow">MASTER DATA</span>
                            <h1>Kategori alat</h1>
                            <p>Kelompokkan inventaris agar pencarian dan pelaporan lebih terstruktur.</p>
                        </div>
                        <button class="button" type="button" onclick="openCategory()"><?= svg_icon('plus', 'icon icon-sm') ?> Tambah kategori</button>
                    </div>
                    <section class="panel"><div class="table-wrap"><table>
                        <thead><tr><th>Nama Kategori</th><th>Deskripsi</th><th>Jumlah Jenis Alat</th><th>Aksi</th></tr></thead>
                        <tbody>
                        <?php if (!$categories): ?>
                            <tr><td colspan="4">
                                <div class="empty-state">
                                    <?= svg_icon('tag') ?>
                                    <strong>Belum ada kategori</strong>
                                    <span>Tambahkan kategori pertama untuk mengelompokkan alat.</span>
                                </div>
                            </td></tr>
                        <?php endif; ?>
                        <?php foreach ($categories as $category): ?>
                            <tr>
                                <td><strong><?= e($category['nama_kategori']) ?></strong></td>
                                <td><?= e($category['deskripsi'] ?: '—') ?></td>
                                <td><span class="badge info"><?= (int) $category['jumlah_alat'] ?> jenis</span></td>
                                <td>
                                    <div class="actions">
                                        <button class="button tiny secondary" type="button" onclick='editCategory(<?= json_encode($category, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Ubah</button>
                                        <form method="post" action="index.php?page=kategori" class="inline-form" onsubmit="return confirm('Hapus kategori ini? Kategori yang digunakan alat tidak dapat dihapus.')">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="action" value="delete_category">
                                            <input type="hidden" name="id_kategori" value="<?= (int) $category['id_kategori'] ?>">
                                            <button class="button tiny danger-button" type="submit">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div></section>
                    <dialog id="category-dialog">
                        <form method="post" action="index.php?page=kategori" class="modal-form">
                            <div class="modal-head">
                                <h2 id="category-title">Tambah kategori</h2>
                                <button type="button" class="icon-button" onclick="document.getElementById('category-dialog').close()" aria-label="Tutup">×</button>
                            </div>
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="save_category">
                            <input type="hidden" name="id_kategori" id="category-id">
                            <label>Nama kategori<input name="nama_kategori" id="category-name" required></label>
                            <label>Deskripsi<textarea name="deskripsi" id="category-description" rows="4" placeholder="Keterangan singkat kategori"></textarea></label>
                            <button class="button" type="submit">Simpan kategori</button>
                        </form>
                    </dialog>

                <?php elseif ($page === 'log'):
                    $logSearch = trim((string) ($_GET['q'] ?? ''));
                    $sql = 'SELECT l.*, u.nama_lengkap, u.username FROM log_aktivitas l LEFT JOIN users u ON u.id_user = l.id_user';
                    $params = [];
                    if ($logSearch !== '') {
                        $sql .= ' WHERE u.nama_lengkap LIKE ? OR u.username LIKE ? OR l.aktivitas LIKE ? OR l.keterangan LIKE ?';
                        $needle = '%' . $logSearch . '%';
                        array_push($params, $needle, $needle, $needle, $needle);
                    }
                    $sql .= ' ORDER BY l.waktu DESC LIMIT 300';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    $logs = $stmt->fetchAll();
                    ?>
                    <div class="page-heading">
                        <div>
                            <span class="eyebrow">AUDIT SISTEM</span>
                            <h1>Log aktivitas</h1>
                            <p>Rekaman kronologis aktivitas penting pengguna dan transaksi (maks. 300 entri terbaru).</p>
                        </div>
                    </div>
                    <form class="filters standalone" method="get">
                        <input type="hidden" name="page" value="log">
                        <div class="search-box">
                            <?= svg_icon('search', 'icon icon-sm') ?>
                            <input name="q" value="<?= e($logSearch) ?>" placeholder="Cari pengguna, aktivitas, atau keterangan...">
                        </div>
                        <button class="button secondary" type="submit">Cari log</button>
                        <?php if ($logSearch !== ''): ?>
                            <a class="button secondary" href="index.php?page=log">Reset</a>
                        <?php endif; ?>
                    </form>
                    <section class="panel"><div class="table-wrap"><table>
                        <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Keterangan</th></tr></thead>
                        <tbody>
                        <?php if (!$logs): ?>
                            <tr><td colspan="4">
                                <div class="empty-state">
                                    <?= svg_icon('activity') ?>
                                    <strong>Belum ada log aktivitas</strong>
                                    <span>Aktivitas login, pengajuan, dan perubahan data akan tercatat di sini.</span>
                                </div>
                            </td></tr>
                        <?php endif; ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><span class="code"><?= e($log['waktu']) ?></span></td>
                                <td>
                                    <strong><?= e($log['nama_lengkap'] ?: 'Sistem') ?></strong>
                                    <?php if (!empty($log['username'])): ?><small>@<?= e($log['username']) ?></small><?php endif; ?>
                                </td>
                                <td><span class="badge info"><?= e($log['aktivitas']) ?></span></td>
                                <td><?= e($log['keterangan'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div></section>
                <?php endif; ?>

                <footer class="footer">PinjamAlat <span>•</span> Sistem Peminjaman dan Pengembalian Barang</footer>
            </div>
        </main>
    </div>
<?php endif; ?>

<?php if ($page === 'alat' || $page === 'cetak_barcode'): ?>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<?php endif; ?>

<script>
const DENDA_PER_HARI = <?= (int) DENDA_PER_HARI ?>;

function toggleSidebar(force) {
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    if (!sidebar || !backdrop) return;
    const shouldOpen = typeof force === 'boolean' ? force : !sidebar.classList.contains('open');
    sidebar.classList.toggle('open', shouldOpen);
    backdrop.classList.toggle('show', shouldOpen);
}

function fillDemo(username, password) {
    const u = document.getElementById('login-username');
    const p = document.getElementById('login-password');
    if (u && p) {
        u.value = username;
        p.value = password;
        u.focus();
    }
}

function togglePasswordVisibility() {
    const input = document.getElementById('login-password');
    if (!input) return;
    input.type = input.type === 'password' ? 'text' : 'password';
}

document.querySelectorAll('dialog').forEach(dialog => {
    dialog.addEventListener('click', event => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
});

// Borrower return report dialog
function openBorrowerReturn(loan) {
    document.getElementById('report-loan-id').value = loan.id;
    document.getElementById('report-tool-name').textContent = loan.alat;
    document.getElementById('report-due-badge').textContent = 'Batas kembali: ' + loan.tgl_rencana;
    const dateInput = document.getElementById('report-return-date');
    dateInput.min = loan.tgl_pinjam;
    document.getElementById('borrower-return-dialog').showModal();
}

// Apply loan live summary
function updateApplySummary() {
    const select = document.getElementById('apply-tool');
    if (!select) return;
    const option = select.options[select.selectedIndex];
    const stock = Number.parseInt(option?.dataset.stok || '0', 10);
    const qtyInput = document.getElementById('apply-qty');
    const qtyHint = document.getElementById('apply-qty-hint');
    if (stock > 0) {
        qtyInput.max = String(stock);
        if (Number.parseInt(qtyInput.value || '1', 10) > stock) {
            qtyInput.value = String(stock);
        }
        qtyHint.textContent = `Maksimal ${stock} unit sesuai stok yang tersedia saat ini.`;
    } else {
        qtyInput.removeAttribute('max');
        qtyHint.textContent = 'Pilih alat terlebih dahulu untuk melihat batas stok tersedia.';
    }
    const startVal = document.getElementById('apply-start')?.value;
    const dueInput = document.getElementById('apply-due');
    if (startVal && dueInput) {
        dueInput.min = startVal;
        if (dueInput.value < startVal) {
            dueInput.value = startVal;
        }
    }
    let days = 1;
    if (startVal && dueInput?.value) {
        const s = new Date(startVal + 'T00:00:00');
        const d = new Date(dueInput.value + 'T00:00:00');
        days = Math.max(1, Math.round((d - s) / 86400000) + 1);
    }
    document.getElementById('sum-tool').textContent = option?.dataset.nama || 'Belum dipilih';
    document.getElementById('sum-cat').textContent = option?.dataset.kategori || '—';
    document.getElementById('sum-stock').textContent = stock > 0 ? stock + ' unit' : '—';
    document.getElementById('sum-qty').textContent = (qtyInput.value || 1) + ' unit';
    document.getElementById('sum-days').textContent = days + ' hari';
}
if (document.getElementById('apply-tool')) {
    updateApplySummary();
}

// Render barcodes on cetak_barcode page
document.querySelectorAll('.barcode-svg').forEach(svg => {
    const code = svg.dataset.code || '';
    if (code && typeof JsBarcode !== 'undefined') {
        try {
            JsBarcode(svg, code, { format: 'CODE128', displayValue: false, height: 48, margin: 4, background: '#ffffff', lineColor: '#0f172a' });
        } catch (err) {}
    }
});

// Tool CRUD modals
function openTool() {
    document.getElementById('tool-title').textContent = 'Tambah alat';
    document.getElementById('tool-id').value = '';
    document.getElementById('tool-code').value = '';
    document.getElementById('tool-name').value = '';
    document.getElementById('tool-stock').value = '1';
    document.getElementById('tool-condition').value = 'baik';
    document.getElementById('tool-note').value = '';
    document.getElementById('tool-dialog').showModal();
}
function openToolForHardwareScanner() {
    openTool();
    setTimeout(() => document.getElementById('tool-code').focus(), 50);
}
document.getElementById('tool-code')?.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
        event.preventDefault();
        document.getElementById('tool-name').focus();
    }
});
function editTool(item) {
    openTool();
    document.getElementById('tool-title').textContent = 'Ubah alat';
    document.getElementById('tool-id').value = item.id_alat;
    document.getElementById('tool-code').value = item.kode_alat;
    document.getElementById('tool-name').value = item.nama_alat;
    document.getElementById('tool-stock').value = item.stok;
    document.getElementById('tool-condition').value = item.kondisi;
    document.getElementById('tool-note').value = item.keterangan || '';
    document.getElementById('tool-category').value = item.id_kategori;
}

// Barcode camera scanner
let barcodeStream = null, barcodeFrame = null;
async function openBarcodeScanner() {
    const dialog = document.getElementById('barcode-dialog');
    dialog.showModal();
    const status = document.getElementById('barcode-status');
    const video = document.getElementById('barcode-video');
    document.getElementById('barcode-manual-code').value = '';
    if (!('BarcodeDetector' in window)) {
        status.textContent = 'Pemindaian kamera belum didukung browser ini. Masukkan kode barang secara manual.';
        return;
    }
    if (!navigator.mediaDevices?.getUserMedia) {
        status.textContent = 'Kamera tidak tersedia. Masukkan kode barang secara manual.';
        return;
    }
    try {
        const detector = new BarcodeDetector();
        barcodeStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        video.srcObject = barcodeStream;
        await video.play();
        status.textContent = 'Kamera aktif. Arahkan barcode ke dalam tampilan kamera.';
        const scan = async () => {
            if (!dialog.open || !barcodeStream) return;
            try {
                const codes = await detector.detect(video);
                if (codes.length && codes[0].rawValue) {
                    document.getElementById('barcode-manual-code').value = codes[0].rawValue;
                    status.textContent = 'Barcode terbaca: ' + codes[0].rawValue;
                    searchScannedCode();
                    return;
                }
            } catch (error) {}
            barcodeFrame = requestAnimationFrame(scan);
        };
        scan();
    } catch (error) {
        status.textContent = 'Kamera tidak dapat dibuka. Izinkan akses kamera atau masukkan kode barang secara manual.';
    }
}
function stopBarcodeScanner() {
    if (barcodeFrame) cancelAnimationFrame(barcodeFrame);
    barcodeFrame = null;
    if (barcodeStream) barcodeStream.getTracks().forEach(track => track.stop());
    barcodeStream = null;
    const video = document.getElementById('barcode-video');
    if (video) video.srcObject = null;
}
function searchScannedCode(event) {
    if (event) event.preventDefault();
    const code = document.getElementById('barcode-manual-code').value.trim();
    if (!code) return;
    document.getElementById('tool-search').value = code;
    stopBarcodeScanner();
    document.getElementById('barcode-dialog').close();
    document.getElementById('tool-search-form').requestSubmit();
}

// User & Category modals
function openUser() {
    document.getElementById('user-title').textContent = 'Tambah pengguna';
    document.getElementById('user-id').value = '';
    document.getElementById('user-name').value = '';
    document.getElementById('user-username').value = '';
    document.getElementById('user-password').value = '';
    document.getElementById('user-password').required = true;
    document.getElementById('password-hint').textContent = 'Wajib diisi untuk akun baru.';
    document.getElementById('user-phone').value = '';
    document.getElementById('user-role').value = 'peminjam';
    document.getElementById('user-status').value = 'aktif';
    document.getElementById('user-dialog').showModal();
}
function editUser(item) {
    openUser();
    document.getElementById('user-title').textContent = 'Ubah pengguna';
    document.getElementById('user-id').value = item.id_user;
    document.getElementById('user-name').value = item.nama_lengkap;
    document.getElementById('user-username').value = item.username;
    document.getElementById('user-password').required = false;
    document.getElementById('password-hint').textContent = 'Kosongkan jika password tidak ingin diubah.';
    document.getElementById('user-phone').value = item.no_telp || '';
    document.getElementById('user-role').value = item.role;
    document.getElementById('user-status').value = item.status;
}
function openCategory() {
    document.getElementById('category-title').textContent = 'Tambah kategori';
    document.getElementById('category-id').value = '';
    document.getElementById('category-name').value = '';
    document.getElementById('category-description').value = '';
    document.getElementById('category-dialog').showModal();
}
function editCategory(item) {
    openCategory();
    document.getElementById('category-title').textContent = 'Ubah kategori';
    document.getElementById('category-id').value = item.id_kategori;
    document.getElementById('category-name').value = item.nama_kategori;
    document.getElementById('category-description').value = item.deskripsi || '';
}
</script>
</body>
</html>
