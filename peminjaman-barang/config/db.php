<?php
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_NAME = 'db_peminjaman_alat';
const DB_USER = 'root';
const DB_PASS = '';
const DENDA_PER_HARI = 5000;
const MAX_BORROWING_TRANSACTIONS = 3;

function ensure_payment_receipt_schema(PDO $pdo): void
{
    $columns = [
        'status_pembayaran' => "ALTER TABLE pengembalian ADD COLUMN status_pembayaran ENUM('belum_bayar','lunas') NOT NULL DEFAULT 'belum_bayar' AFTER denda",
        'metode_pembayaran' => "ALTER TABLE pengembalian ADD COLUMN metode_pembayaran ENUM('tunai','transfer','qris') NULL AFTER status_pembayaran",
        'dibayar_pada' => 'ALTER TABLE pengembalian ADD COLUMN dibayar_pada DATETIME NULL AFTER metode_pembayaran',
        'id_penerima' => 'ALTER TABLE pengembalian ADD COLUMN id_penerima INT UNSIGNED NULL AFTER dibayar_pada',
    ];
    $check = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    foreach ($columns as $column => $alterSql) {
        $check->execute(['pengembalian', $column]);
        if ((int) $check->fetchColumn() === 0) {
            $pdo->exec($alterSql);
        }
    }

    $foreignKey = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.table_constraints
         WHERE constraint_schema = DATABASE() AND table_name = 'pengembalian'
           AND constraint_name = 'fk_pengembalian_penerima' AND constraint_type = 'FOREIGN KEY'"
    );
    if ((int) $foreignKey->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE pengembalian ADD CONSTRAINT fk_pengembalian_penerima
             FOREIGN KEY (id_penerima) REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE SET NULL'
        );
    }
}

function ensure_return_report_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS laporan_pengembalian (
            id_laporan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            id_peminjaman INT UNSIGNED NOT NULL UNIQUE,
            id_user INT UNSIGNED NOT NULL,
            tgl_laporan DATE NOT NULL,
            kondisi_laporan ENUM('baik','rusak ringan','rusak berat') NOT NULL,
            catatan TEXT NULL,
            status ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
            id_petugas INT UNSIGNED NULL,
            dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            diverifikasi_pada DATETIME NULL,
            CONSTRAINT fk_laporan_kembali_peminjaman FOREIGN KEY (id_peminjaman)
                REFERENCES peminjaman(id_peminjaman) ON UPDATE CASCADE ON DELETE RESTRICT,
            CONSTRAINT fk_laporan_kembali_user FOREIGN KEY (id_user)
                REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE RESTRICT,
            CONSTRAINT fk_laporan_kembali_petugas FOREIGN KEY (id_petugas)
                REFERENCES users(id_user) ON UPDATE CASCADE ON DELETE SET NULL,
            INDEX idx_laporan_kembali_status (status)
        ) ENGINE=InnoDB"
    );
}

function initialize_database_from_schema(): void
{
    $schemaPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'schema.sql';
    if (!is_file($schemaPath)) {
        return;
    }
    $sql = file_get_contents($schemaPath);
    if ($sql === false) {
        return;
    }

    $serverPdo = new PDO(
        'mysql:host=' . DB_HOST . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $lines = preg_split('/\R/', $sql) ?: [];
    $cleanLines = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $cleanLines[] = $line;
    }
    $statements = array_filter(array_map('trim', explode(';', implode("\n", $cleanLines))));
    foreach ($statements as $statement) {
        $serverPdo->exec($statement);
    }
}

function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                $options
            );
        } catch (PDOException $exception) {
            $mysqlCode = $exception->errorInfo[1] ?? null;
            if ($mysqlCode === 1049 || str_contains($exception->getMessage(), 'Unknown database')) {
                initialize_database_from_schema();
                $pdo = new PDO(
                    'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                    DB_USER,
                    DB_PASS,
                    $options
                );
            } else {
                throw $exception;
            }
        }
        ensure_payment_receipt_schema($pdo);
        ensure_return_report_schema($pdo);
    }

    return $pdo;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function format_rupiah(int|float|string $amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function format_date_id(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $dt = DateTime::createFromFormat('Y-m-d', substr($date, 0, 10));
    if (!$dt) {
        return e($date);
    }
    $months = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
    return $dt->format('d') . ' ' . ($months[(int) $dt->format('n')] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}
