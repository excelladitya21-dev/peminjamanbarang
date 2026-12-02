<?php
declare(strict_types=1);

function post_value(string $key, string $default = ''): string
{
    return trim((string) ($_POST[$key] ?? $default));
}

function require_fields(array $fields): void
{
    foreach ($fields as $field => $label) {
        if (post_value($field) === '') {
            throw new RuntimeException($label . ' wajib diisi.');
        }
    }
}

function valid_date(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

function svg_icon(string $name, string $class = 'icon'): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/>',
        'box' => '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
        'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        'clipboard' => '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M9 12h6"/><path d="M9 16h6"/>',
        'return' => '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5a5.5 5.5 0 0 1-5.5 5.5H11"/>',
        'barcode' => '<path d="M3 5v14"/><path d="M8 5v14"/><path d="M12 5v14"/><path d="M17 5v14"/><path d="M21 5v14"/>',
        'database' => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'tag' => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
        'wrench' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'scan' => '<path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/>',
        'printer' => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'check' => '<polyline points="20 6 9 17 4 12"/>',
        'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'alert' => '<circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/>',
        'calendar' => '<rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'eye' => '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>',
        'menu' => '<line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
    ];
    $body = $paths[$name] ?? '';
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

function nav_link(string $target, string $label, string $current, string $icon, int $badge = 0): string
{
    $badgeHtml = $badge > 0 ? '<span class="nav-badge">' . $badge . '</span>' : '';
    return '<a class="nav-link ' . ($target === $current ? 'active' : '') . '" href="index.php?page=' . e($target) . '">'
        . svg_icon($icon, 'icon icon-sm')
        . '<span>' . e($label) . '</span>'
        . $badgeHtml
        . '</a>';
}

function status_badge(string $status): string
{
    $class = [
        'menunggu' => 'warning',
        'disetujui' => 'info',
        'ditolak' => 'danger',
        'dikembalikan' => 'success',
        'aktif' => 'success',
        'nonaktif' => 'muted',
        'baik' => 'success',
        'rusak ringan' => 'warning',
        'rusak berat' => 'danger',
    ][$status] ?? 'muted';
    return '<span class="badge ' . $class . '">' . e(ucfirst($status)) . '</span>';
}

function loan_rows(PDO $pdo, bool $mine, string $status, string $search): array
{
    $sql = 'SELECT p.*, u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat,
                   pet.nama_lengkap AS petugas,
                   pg.id_pengembalian, pg.tgl_kembali, pg.kondisi_kembali, pg.hari_terlambat,
                   pg.denda, pg.status_pembayaran, pg.catatan AS catatan_kembali,
                   lr.id_laporan AS id_laporan_kembali, lr.status AS status_laporan_kembali,
                   lr.tgl_laporan, lr.kondisi_laporan
            FROM peminjaman p
            JOIN users u ON u.id_user = p.id_user
            JOIN alat a ON a.id_alat = p.id_alat
            LEFT JOIN users pet ON pet.id_user = p.id_petugas
            LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
            LEFT JOIN laporan_pengembalian lr ON lr.id_peminjaman = p.id_peminjaman
            WHERE 1=1';
    $params = [];
    if ($mine) {
        $sql .= ' AND p.id_user = ?';
        $params[] = (int) current_user()['id_user'];
    }
    if ($status !== '') {
        $sql .= ' AND p.status = ?';
        $params[] = $status;
    }
    if ($search !== '') {
        $sql .= ' AND (u.nama_lengkap LIKE ? OR a.nama_alat LIKE ? OR a.kode_alat LIKE ?)';
        $needle = '%' . $search . '%';
        array_push($params, $needle, $needle, $needle);
    }
    $sql .= ' ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function borrowed_transaction_count(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM peminjaman WHERE id_user = ? AND status IN ('disetujui', 'dikembalikan')");
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function loan_status_counts(PDO $pdo, bool $mine): array
{
    $sql = 'SELECT status, COUNT(*) total FROM peminjaman';
    $params = [];
    if ($mine) {
        $sql .= ' WHERE id_user = ?';
        $params[] = (int) current_user()['id_user'];
    }
    $sql .= ' GROUP BY status';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $counts = ['all' => 0, 'menunggu' => 0, 'disetujui' => 0, 'dikembalikan' => 0, 'ditolak' => 0];
    foreach ($stmt->fetchAll() as $row) {
        $counts[$row['status']] = (int) $row['total'];
        $counts['all'] += (int) $row['total'];
    }
    return $counts;
}
