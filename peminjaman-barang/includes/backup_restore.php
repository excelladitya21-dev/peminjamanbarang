<?php
declare(strict_types=1);

function backup_directory(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function generate_sql_backup(PDO $pdo): string
{
    $tables = ['users', 'kategori', 'alat', 'peminjaman', 'pengembalian', 'log_aktivitas'];
    $existing = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $orderedTables = array_values(array_intersect($tables, $existing));
    foreach ($existing as $tableName) {
        if (!in_array($tableName, $orderedTables, true)) {
            $orderedTables[] = $tableName;
        }
    }

    $lines = [
        '-- PinjamAlat Database Backup',
        '-- Database: ' . DB_NAME,
        '-- Generated at: ' . date('Y-m-d H:i:s'),
        '',
        'SET FOREIGN_KEY_CHECKS=0;',
        'SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";',
        '',
    ];

    foreach ($orderedTables as $table) {
        $safeTable = str_replace('`', '``', $table);
        $createRow = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(PDO::FETCH_NUM);
        if (!$createRow || empty($createRow[1])) {
            continue;
        }

        $lines[] = "-- Struktur tabel `{$table}`";
        $lines[] = "DROP TABLE IF EXISTS `{$safeTable}`;";
        $lines[] = $createRow[1] . ';';
        $lines[] = '';

        $rows = $pdo->query("SELECT * FROM `{$safeTable}`")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) {
            $columns = array_map(
                static fn(string $col): string => '`' . str_replace('`', '``', $col) . '`',
                array_keys($rows[0])
            );
            $colList = implode(', ', $columns);
            $lines[] = "-- Data tabel `{$table}` (" . count($rows) . ' baris)';
            foreach ($rows as $row) {
                $vals = [];
                foreach ($row as $value) {
                    if ($value === null) {
                        $vals[] = 'NULL';
                    } else {
                        $vals[] = $pdo->quote((string) $value);
                    }
                }
                $lines[] = "INSERT INTO `{$safeTable}` ({$colList}) VALUES (" . implode(', ', $vals) . ');';
            }
            $lines[] = '';
        }
    }

    $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';
    $lines[] = '';
    return implode("\n", $lines);
}

function split_sql_statements(string $sql): array
{
    $statements = [];
    $buffer = '';
    $inSingle = false;
    $inDouble = false;
    $inLineComment = false;
    $inBlockComment = false;
    $len = strlen($sql);

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($inLineComment) {
            if ($ch === "\n") {
                $inLineComment = false;
            }
            continue;
        }
        if ($inBlockComment) {
            if ($ch === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }

        if (!$inSingle && !$inDouble) {
            if ($ch === '-' && $next === '-') {
                $inLineComment = true;
                $i++;
                continue;
            }
            if ($ch === '#') {
                $inLineComment = true;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }
        }

        if ($ch === "'" && !$inDouble) {
            $escaped = ($i > 0 && $sql[$i - 1] === '\\');
            if (!$escaped) {
                $inSingle = !$inSingle;
            }
        } elseif ($ch === '"' && !$inSingle) {
            $escaped = ($i > 0 && $sql[$i - 1] === '\\');
            if (!$escaped) {
                $inDouble = !$inDouble;
            }
        }

        if ($ch === ';' && !$inSingle && !$inDouble) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
        } else {
            $buffer .= $ch;
        }
    }

    $tail = trim($buffer);
    if ($tail !== '') {
        $statements[] = $tail;
    }

    return $statements;
}

function restore_sql_content(PDO $pdo, string $sqlContent): int
{
    $statements = split_sql_statements($sqlContent);
    if (!$statements) {
        throw new RuntimeException('File SQL kosong atau tidak berisi perintah yang valid.');
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $executed = 0;
    try {
        foreach ($statements as $statement) {
            if (preg_match('/^\s*(CREATE\s+DATABASE|USE\s+)/i', $statement)) {
                continue;
            }
            $pdo->exec($statement);
            $executed++;
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    return $executed;
}

function safe_backup_filename(string $name): string
{
    $base = basename($name);
    if (!preg_match('/^[a-zA-Z0-9._-]+\.sql$/', $base)) {
        throw new RuntimeException('Nama file backup tidak valid.');
    }
    return $base;
}

function handle_backup_restore_post(string $action, int $userId): bool
{
    $backupActions = ['backup_download', 'backup_save', 'backup_snapshot_download', 'restore_upload', 'restore_snapshot', 'delete_snapshot'];
    if (!in_array($action, $backupActions, true)) {
        return false;
    }

    require_role(['admin']);
    $pdo = db();
    $dir = backup_directory();

    if ($action === 'backup_download') {
        $sql = generate_sql_backup($pdo);
        $filename = 'backup_' . DB_NAME . '_' . date('Ymd_His') . '.sql';
        log_activity($userId, 'Backup database', 'Mengunduh file ' . $filename);
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($sql));
        echo $sql;
        exit;
    }

    if ($action === 'backup_save') {
        $sql = generate_sql_backup($pdo);
        $filename = 'backup_' . DB_NAME . '_' . date('Ymd_His') . '.sql';
        $target = $dir . DIRECTORY_SEPARATOR . $filename;
        if (file_put_contents($target, $sql) === false) {
            throw new RuntimeException('Gagal menyimpan snapshot backup ke server.');
        }
        log_activity($userId, 'Backup database', 'Menyimpan snapshot ' . $filename);
        flash('Snapshot backup berhasil disimpan: ' . $filename);
        redirect('index.php?page=backup_restore');
    }

    if ($action === 'backup_snapshot_download') {
        $file = safe_backup_filename(post_value('filename'));
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        if (!is_file($path)) {
            throw new RuntimeException('File snapshot tidak ditemukan.');
        }
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    if ($action === 'restore_upload') {
        if (empty($_FILES['sql_file']) || ($_FILES['sql_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Pilih file .sql yang valid untuk diunggah.');
        }
        $origName = (string) ($_FILES['sql_file']['name'] ?? '');
        if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'sql') {
            throw new RuntimeException('Format file harus berekstensi .sql.');
        }
        if ((int) ($_FILES['sql_file']['size'] ?? 0) > 10 * 1024 * 1024) {
            throw new RuntimeException('Ukuran file SQL maksimal 10 MB.');
        }
        $content = file_get_contents((string) $_FILES['sql_file']['tmp_name']);
        if ($content === false) {
            throw new RuntimeException('Gagal membaca file SQL yang diunggah.');
        }
        $count = restore_sql_content($pdo, $content);
        log_activity($userId, 'Restore database', 'Restore dari upload ' . basename($origName) . ' (' . $count . ' query)');
        flash('Database berhasil dipulihkan dari file ' . basename($origName) . ' (' . $count . ' perintah dijalankan).');
        redirect('index.php?page=backup_restore');
    }

    if ($action === 'restore_snapshot') {
        $file = safe_backup_filename(post_value('filename'));
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        if (!is_file($path)) {
            throw new RuntimeException('File snapshot tidak ditemukan.');
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Gagal membaca file snapshot.');
        }
        $count = restore_sql_content($pdo, $content);
        log_activity($userId, 'Restore database', 'Restore dari snapshot ' . $file . ' (' . $count . ' query)');
        flash('Database berhasil dipulihkan dari snapshot ' . $file . ' (' . $count . ' perintah).');
        redirect('index.php?page=backup_restore');
    }

    if ($action === 'delete_snapshot') {
        $file = safe_backup_filename(post_value('filename'));
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        if (!is_file($path)) {
            throw new RuntimeException('File snapshot tidak ditemukan.');
        }
        if (!@unlink($path)) {
            throw new RuntimeException('Gagal menghapus file snapshot.');
        }
        log_activity($userId, 'Hapus backup', $file);
        flash('Snapshot ' . $file . ' berhasil dihapus.');
        redirect('index.php?page=backup_restore');
    }

    return true;
}

